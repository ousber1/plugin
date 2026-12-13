<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;
use App\Services\NotificationService;

/**
 * Contacts et conversations : rattachement aux fiches clients, visibilité par agent,
 * attribution, statut, priorité, étiquettes, notes, relances et historique.
 */
final class WaInbox
{
    public const STATUSES = ['open' => 'Ouverte', 'pending' => 'En attente', 'closed' => 'Fermée'];
    public const PRIORITIES = ['low' => 'Basse', 'normal' => 'Normale', 'high' => 'Haute', 'urgent' => 'Urgente'];

    /* ------------------------------------------------------------------ Contacts */

    /** Contact (créé au besoin) et sa conversation. */
    public static function contact(int $accountId, string $waId, ?string $profileName = null): array
    {
        $db = Database::instance();
        $waId = preg_replace('/\D+/', '', $waId) ?? '';
        if ($waId === '' || strlen($waId) > 20) {
            throw new \DomainException('Numéro WhatsApp invalide.');
        }
        $c = $db->fetch('SELECT * FROM wa_contacts WHERE account_id = ? AND wa_id = ?', [$accountId, $waId]);
        if (!$c) {
            $db->query('INSERT IGNORE INTO wa_contacts (account_id, wa_id, profile_name, customer_id) VALUES (?,?,?,?)',
                [$accountId, $waId, $profileName ? mb_substr($profileName, 0, 150) : null, self::matchCustomer($waId)]);
            $c = $db->fetch('SELECT * FROM wa_contacts WHERE account_id = ? AND wa_id = ?', [$accountId, $waId]);
            $c['_new'] = true;
        } elseif ($profileName && $profileName !== $c['profile_name']) {
            $db->query('UPDATE wa_contacts SET profile_name = ? WHERE id = ?', [mb_substr($profileName, 0, 150), $c['id']]);
            $c['profile_name'] = $profileName;
        }
        return $c;
    }

    /** Fiche client dont le téléphone ou le WhatsApp correspond (9 derniers chiffres). */
    public static function matchCustomer(string $waId): ?int
    {
        $tail = WaPhone::tail($waId);
        if (strlen($tail) < 9) {
            return null;
        }
        $id = Database::instance()->fetchColumn(
            'SELECT id FROM customers WHERE deleted_at IS NULL AND is_walk_in = 0 AND (' . WaPhone::sqlDigits('whatsapp') . ' LIKE ? OR ' . WaPhone::sqlDigits('phone') . ' LIKE ?)
              ORDER BY (' . WaPhone::sqlDigits('whatsapp') . ' LIKE ?) DESC, id LIMIT 1', ['%' . $tail, '%' . $tail, '%' . $tail]);
        return $id ? (int) $id : null;
    }

    /** Conversation (unique par contact), créée au besoin. */
    public static function conversationFor(array $contact): array
    {
        $db = Database::instance();
        $conv = $db->fetch('SELECT * FROM wa_conversations WHERE contact_id = ?', [$contact['id']]);
        if (!$conv) {
            $db->query('INSERT IGNORE INTO wa_conversations (account_id, contact_id) VALUES (?, ?)', [$contact['account_id'], $contact['id']]);
            $conv = $db->fetch('SELECT * FROM wa_conversations WHERE contact_id = ?', [$contact['id']]);
            $conv['_new'] = true;
        }
        return $conv;
    }

    /** Conversation vers un client du POS (pour un envoi à l'initiative de l'agence). */
    public static function conversationForCustomer(int $customerId, ?int $accountId = null): ?array
    {
        $db = Database::instance();
        $acc = $accountId ? WaAccounts::find($accountId) : WaAccounts::default();
        if (!$acc) {
            return null;
        }
        $linked = $db->fetch('SELECT * FROM wa_contacts WHERE account_id = ? AND customer_id = ? ORDER BY last_inbound_at DESC LIMIT 1', [$acc['id'], $customerId]);
        if ($linked) {
            return self::conversationFor($linked);
        }
        $cust = $db->fetch('SELECT whatsapp, phone FROM customers WHERE id = ? AND deleted_at IS NULL AND is_walk_in = 0', [$customerId]);
        $waId = $cust ? (WaPhone::normalize($cust['whatsapp']) ?: WaPhone::normalize($cust['phone'])) : '';
        if ($waId === '') {
            return null;
        }
        $contact = self::contact((int) $acc['id'], $waId);
        if (!$contact['customer_id']) {
            $db->query('UPDATE wa_contacts SET customer_id = ? WHERE id = ?', [$customerId, $contact['id']]);
        }
        return self::conversationFor($contact);
    }

    /** Conversation complète (contact, client, agent) ou null. */
    public static function find(int $id): ?array
    {
        return Database::instance()->fetch(
            "SELECT v.*, c.wa_id, c.profile_name, c.customer_id, c.consent, c.consent_at, c.last_inbound_at, c.id AS contact_id,
                    cu.full_name, cu.company_name, cu.code AS customer_code, u.full_name AS agent_name, a.name AS account_name
               FROM wa_conversations v JOIN wa_contacts c ON c.id = v.contact_id JOIN wa_accounts a ON a.id = v.account_id
               LEFT JOIN customers cu ON cu.id = c.customer_id AND cu.deleted_at IS NULL LEFT JOIN users u ON u.id = v.assigned_to
              WHERE v.id = ?", [$id]) ?: null;
    }

    /** Fenêtre de service de 24 h ouverte (dernier message du client il y a moins de 24 h). */
    public static function inWindow(array $conv): bool
    {
        return !empty($conv['last_inbound_at']) && strtotime((string) $conv['last_inbound_at']) > time() - 86400;
    }

    public static function displayName(array $conv): string
    {
        $n = trim((string) ($conv['company_name'] ?? '')) ?: trim((string) ($conv['full_name'] ?? '')) ?: trim((string) ($conv['profile_name'] ?? ''));
        return $n !== '' ? $n : WaPhone::format((string) $conv['wa_id']);
    }

    /* ------------------------------------------------------------------ Visibilité */

    /** Les agents sans « whatsapp.assign » ne voient que les conversations non attribuées et les leurs. */
    public static function canSeeAll(): bool
    {
        return Auth::can('whatsapp.assign');
    }

    public static function visibilitySql(string $alias = 'v'): array
    {
        if (self::canSeeAll()) {
            return ['1=1', []];
        }
        return ["({$alias}.assigned_to IS NULL OR {$alias}.assigned_to = ?)", [Auth::id()]];
    }

    public static function require(int $id): array
    {
        $c = self::find($id);
        if (!$c) {
            throw new \DomainException('Conversation introuvable.');
        }
        if (!self::canSeeAll() && $c['assigned_to'] && (int) $c['assigned_to'] !== Auth::id()) {
            throw new \DomainException('Cette conversation est attribuée à un autre agent.');
        }
        return $c;
    }

    /** Liste filtrée (colonne de gauche). */
    public static function list(array $f, int $limit = 60): array
    {
        $db = Database::instance();
        [$vis, $params] = self::visibilitySql();
        $where = [$vis];
        $status = (string) ($f['status'] ?? 'active');
        if ($status === 'active') {
            $where[] = "v.status <> 'closed'";
        } elseif (isset(self::STATUSES[$status])) {
            $where[] = 'v.status = ?';
            $params[] = $status;
        }
        $box = (string) ($f['box'] ?? '');
        if ($box === 'mine') {
            $where[] = 'v.assigned_to = ?';
            $params[] = Auth::id();
        } elseif ($box === 'unassigned') {
            $where[] = 'v.assigned_to IS NULL';
        } elseif ($box === 'unread') {
            $where[] = 'v.unread_count > 0';
        } elseif ($box === 'followup') {
            $where[] = "EXISTS (SELECT 1 FROM wa_followups f WHERE f.conversation_id = v.id AND f.status = 'pending')";
        }
        if (isset(self::PRIORITIES[$f['priority'] ?? ''])) {
            $where[] = 'v.priority = ?';
            $params[] = $f['priority'];
        }
        if (($agent = (int) ($f['agent'] ?? 0)) > 0) {
            $where[] = 'v.assigned_to = ?';
            $params[] = $agent;
        }
        if (($tag = (int) ($f['tag'] ?? 0)) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM wa_conversation_tags t WHERE t.conversation_id = v.id AND t.tag_id = ?)';
            $params[] = $tag;
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $digits = preg_replace('/\D+/', '', $q) ?? '';
            $where[] = '(c.profile_name LIKE ? OR cu.full_name LIKE ? OR cu.company_name LIKE ? OR cu.code LIKE ?'
                . ($digits !== '' && strlen($digits) >= 3 ? ' OR c.wa_id LIKE ?' : '')
                . ' OR EXISTS (SELECT 1 FROM wa_messages m WHERE m.conversation_id = v.id AND m.body LIKE ?))';
            array_push($params, $like, $like, $like, $like);
            if ($digits !== '' && strlen($digits) >= 3) {
                $params[] = '%' . $digits . '%';
            }
            $params[] = $like;
        }
        $rows = $db->fetchAll(
            'SELECT v.id, v.status, v.priority, v.assigned_to, v.unread_count, v.last_message_at, v.last_message_preview, v.last_direction,
                    c.wa_id, c.profile_name, c.customer_id, c.last_inbound_at, cu.full_name, cu.company_name, u.full_name AS agent_name
               FROM wa_conversations v JOIN wa_contacts c ON c.id = v.contact_id
               LEFT JOIN customers cu ON cu.id = c.customer_id AND cu.deleted_at IS NULL LEFT JOIN users u ON u.id = v.assigned_to
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY (v.priority = \'urgent\') DESC, v.last_message_at DESC, v.id DESC LIMIT ' . max(1, min(200, $limit)), $params);
        $tags = self::tagsFor(array_column($rows, 'id'));
        foreach ($rows as &$r) {
            $r['name'] = self::displayName($r);
            $r['phone'] = WaPhone::format((string) $r['wa_id']);
            $r['in_window'] = self::inWindow($r);
            $r['tags'] = $tags[$r['id']] ?? [];
        }
        return $rows;
    }

    /** @return array<int, list<array{id:int,name:string,color:string}>> */
    public static function tagsFor(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (Database::instance()->fetchAll('SELECT ct.conversation_id, t.id, t.name, t.color FROM wa_conversation_tags ct JOIN wa_tags t ON t.id = ct.tag_id
                WHERE ct.conversation_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY t.name') as $t) {
            $out[(int) $t['conversation_id']][] = ['id' => (int) $t['id'], 'name' => $t['name'], 'color' => $t['color']];
        }
        return $out;
    }

    /** Total des messages non lus visibles par l'utilisateur (badge du menu). */
    public static function unreadTotal(): int
    {
        [$vis, $params] = self::visibilitySql();
        return (int) Database::instance()->fetchColumn("SELECT COALESCE(SUM(v.unread_count), 0) FROM wa_conversations v WHERE v.status <> 'closed' AND {$vis}", $params);
    }

    /** Badge du menu : jamais d'erreur bloquante (tables absentes avant la migration). */
    public static function safeUnreadTotal(): int
    {
        try {
            return self::unreadTotal();
        } catch (\Throwable) {
            return 0;
        }
    }

    /* ------------------------------------------------------------------ Gestion */

    public static function event(int $convId, string $action, ?string $details = null, ?int $userId = null): void
    {
        Database::instance()->insert('wa_conversation_events', ['conversation_id' => $convId, 'user_id' => $userId ?? Auth::id(),
            'action' => $action, 'details' => $details !== null ? mb_substr($details, 0, 255) : null]);
    }

    public static function markRead(int $convId): void
    {
        $db = Database::instance();
        $conv = $db->fetch('SELECT v.unread_count, v.account_id FROM wa_conversations v WHERE v.id = ?', [$convId]);
        if (!$conv || (int) $conv['unread_count'] === 0) {
            return;
        }
        $db->query('UPDATE wa_conversations SET unread_count = 0 WHERE id = ?', [$convId]);
        // Accusé de lecture côté client (coches bleues) : best effort
        $last = $db->fetchColumn("SELECT wamid FROM wa_messages WHERE conversation_id = ? AND direction = 'in' AND wamid IS NOT NULL ORDER BY id DESC LIMIT 1", [$convId]);
        $acc = WaAccounts::find((int) $conv['account_id']);
        if ($last && $acc && $acc['is_active']) {
            try {
                WaAccounts::api($acc)->markRead((string) $last);
            } catch (\Throwable) {
                // sans incidence pour l'agent
            }
        }
    }

    public static function markUnread(int $convId): void
    {
        Database::instance()->query('UPDATE wa_conversations SET unread_count = GREATEST(unread_count, 1) WHERE id = ?', [$convId]);
        self::event($convId, 'unread', 'Marquée comme non lue');
    }

    public static function assign(int $convId, ?int $userId, bool $transfer = false): void
    {
        $db = Database::instance();
        $conv = self::find($convId) ?? throw new \DomainException('Conversation introuvable.');
        if ($userId) {
            $u = $db->fetch('SELECT id, full_name FROM users WHERE id = ? AND is_active = 1 AND deleted_at IS NULL', [$userId]);
            if (!$u) {
                throw new \DomainException('Agent introuvable ou inactif.');
            }
        }
        $db->query('UPDATE wa_conversations SET assigned_to = ? WHERE id = ?', [$userId, $convId]);
        $label = $userId ? ($transfer ? 'Transférée à ' : 'Attribuée à ') . $u['full_name'] : 'Attribution retirée';
        self::event($convId, $transfer ? 'transfer' : 'assign', $label);
        AuditLog::log('assign', 'whatsapp', 'wa_conversation', $convId, $label);
        if ($userId && $userId !== Auth::id()) {
            NotificationService::create('wa_assigned', 'WhatsApp : ' . self::displayName($conv), $label . ($transfer ? ' par ' . (Auth::user()['full_name'] ?? '') : ''),
                'whatsapp?c=' . $convId, 'info', $userId, null, null, 'wa_conversation', $convId);
        }
    }

    /** Attribution automatique (tourniquet) parmi les agents disponibles. */
    public static function autoAssign(int $convId): ?int
    {
        if (!(bool) Settings::get('wa_auto_assign', true)) {
            return null;
        }
        $db = Database::instance();
        $agent = $db->fetch(
            "SELECT a.user_id FROM wa_agents a JOIN users u ON u.id = a.user_id AND u.is_active = 1 AND u.deleted_at IS NULL
              WHERE a.is_available = 1 AND a.auto_assign = 1
                AND (SELECT COUNT(*) FROM wa_conversations v WHERE v.assigned_to = a.user_id AND v.status <> 'closed') < a.max_open
              ORDER BY a.last_assigned_at IS NOT NULL, a.last_assigned_at, a.user_id LIMIT 1");
        if (!$agent) {
            return null;
        }
        $uid = (int) $agent['user_id'];
        $db->query('UPDATE wa_conversations SET assigned_to = ? WHERE id = ? AND assigned_to IS NULL', [$uid, $convId]);
        $db->query('UPDATE wa_agents SET last_assigned_at = NOW() WHERE user_id = ?', [$uid]);
        self::event($convId, 'assign', 'Attribution automatique', null);
        NotificationService::create('wa_assigned', 'Nouvelle conversation WhatsApp', 'Une conversation vous a été attribuée automatiquement.',
            'whatsapp?c=' . $convId, 'info', $uid, null, null, 'wa_conversation', $convId);
        return $uid;
    }

    public static function setStatus(int $convId, string $status): void
    {
        if (!isset(self::STATUSES[$status])) {
            throw new \DomainException('Statut inconnu.');
        }
        $db = Database::instance();
        $cur = (string) $db->fetchColumn('SELECT status FROM wa_conversations WHERE id = ?', [$convId]);
        if ($cur === $status) {
            return;
        }
        $db->update('wa_conversations', ['status' => $status, 'closed_at' => $status === 'closed' ? date('Y-m-d H:i:s') : null,
            'closed_by' => $status === 'closed' ? Auth::id() : null] + ($status === 'closed' ? ['unread_count' => 0] : []), 'id = :id', ['id' => $convId]);
        if ($status === 'closed') {
            $db->query("UPDATE wa_followups SET status = 'cancelled' WHERE conversation_id = ? AND status = 'pending'", [$convId]);
        }
        self::event($convId, $status === 'closed' ? 'close' : ($cur === 'closed' ? 'reopen' : 'status'),
            $cur === 'closed' ? 'Rouverte' : 'Statut : ' . self::STATUSES[$status]);
    }

    public static function setPriority(int $convId, string $p): void
    {
        if (!isset(self::PRIORITIES[$p])) {
            throw new \DomainException('Priorité inconnue.');
        }
        Database::instance()->query('UPDATE wa_conversations SET priority = ? WHERE id = ?', [$p, $convId]);
        self::event($convId, 'priority', 'Priorité : ' . self::PRIORITIES[$p]);
    }

    /** Remplace les étiquettes ; crée les nouvelles (droit whatsapp.manage non requis pour étiqueter). */
    public static function setTags(int $convId, array $tagIds): void
    {
        $db = Database::instance();
        $ids = array_values(array_unique(array_filter(array_map('intval', $tagIds))));
        $valid = $ids ? array_map('intval', array_column($db->fetchAll('SELECT id FROM wa_tags WHERE id IN (' . implode(',', $ids) . ')'), 'id')) : [];
        $db->transaction(function (Database $db) use ($convId, $valid): void {
            $db->query('DELETE FROM wa_conversation_tags WHERE conversation_id = ?', [$convId]);
            foreach ($valid as $t) {
                $db->query('INSERT INTO wa_conversation_tags (conversation_id, tag_id) VALUES (?, ?)', [$convId, $t]);
            }
        });
        $names = $valid ? implode(', ', array_column($db->fetchAll('SELECT name FROM wa_tags WHERE id IN (' . implode(',', $valid) . ') ORDER BY name'), 'name')) : 'aucune';
        self::event($convId, 'tags', 'Étiquettes : ' . $names);
    }

    public static function addNote(int $convId, string $body): int
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 3000) {
            throw new \DomainException('Note vide ou trop longue (3 000 caractères maximum).');
        }
        $id = Database::instance()->insert('wa_notes', ['conversation_id' => $convId, 'user_id' => Auth::id(), 'body' => $body]);
        self::event($convId, 'note', 'Note interne ajoutée');
        return $id;
    }

    public static function deleteNote(int $convId, int $noteId): void
    {
        $db = Database::instance();
        $n = $db->fetch('SELECT * FROM wa_notes WHERE id = ? AND conversation_id = ?', [$noteId, $convId]);
        if (!$n) {
            throw new \DomainException('Note introuvable.');
        }
        if ((int) $n['user_id'] !== Auth::id() && !Auth::can('whatsapp.manage')) {
            throw new \DomainException('Seul l\'auteur (ou un responsable) peut supprimer cette note.');
        }
        $db->query('DELETE FROM wa_notes WHERE id = ?', [$noteId]);
        self::event($convId, 'note', 'Note interne supprimée');
    }

    public static function addFollowup(int $convId, string $dueAt, ?string $note): int
    {
        $ts = strtotime($dueAt);
        if ($ts === false || $ts < time() - 60) {
            throw new \DomainException('Choisissez une date de relance future.');
        }
        $id = Database::instance()->insert('wa_followups', ['conversation_id' => $convId, 'user_id' => Auth::id(), 'due_at' => date('Y-m-d H:i:s', $ts),
            'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null]);
        self::event($convId, 'followup', 'Relance programmée le ' . date('d/m/Y H:i', $ts));
        return $id;
    }

    public static function closeFollowup(int $convId, int $id, string $status = 'done'): void
    {
        $n = Database::instance()->query("UPDATE wa_followups SET status = ?, done_at = NOW() WHERE id = ? AND conversation_id = ? AND status = 'pending'",
            [$status === 'cancelled' ? 'cancelled' : 'done', $id, $convId])->rowCount();
        if ($n === 0) {
            throw new \DomainException('Relance introuvable ou déjà traitée.');
        }
        self::event($convId, 'followup', $status === 'cancelled' ? 'Relance annulée' : 'Relance effectuée');
    }

    /** Relances arrivées à échéance : notification à l'agent (tâche planifiée). */
    public static function notifyDueFollowups(): string
    {
        $db = Database::instance();
        $rows = $db->fetchAll("SELECT f.*, v.assigned_to FROM wa_followups f JOIN wa_conversations v ON v.id = f.conversation_id
                                WHERE f.status = 'pending' AND f.notified_at IS NULL AND f.due_at <= NOW() LIMIT 200");
        foreach ($rows as $f) {
            $conv = self::find((int) $f['conversation_id']);
            NotificationService::create('wa_followup_due', 'Relance WhatsApp : ' . ($conv ? self::displayName($conv) : ''), (string) ($f['note'] ?? 'Relance programmée.'),
                'whatsapp?c=' . $f['conversation_id'], 'warning', (int) ($f['user_id'] ?: $f['assigned_to']) ?: null, null, 'wa_fu_' . $f['id'], 'wa_conversation', (int) $f['conversation_id']);
            $db->query('UPDATE wa_followups SET notified_at = NOW() WHERE id = ?', [$f['id']]);
        }
        return count($rows) . ' relance(s)';
    }

    /** Consentement aux messages de service (notifications automatiques). */
    public static function setConsent(int $convId, string $consent, string $source): void
    {
        if (!in_array($consent, ['unknown', 'opted_in', 'opted_out'], true)) {
            throw new \DomainException('Valeur de consentement inconnue.');
        }
        $db = Database::instance();
        $contactId = (int) $db->fetchColumn('SELECT contact_id FROM wa_conversations WHERE id = ?', [$convId]);
        $db->query('UPDATE wa_contacts SET consent = ?, consent_at = NOW(), consent_source = ? WHERE id = ?', [$consent, mb_substr($source, 0, 100), $contactId]);
        self::event($convId, 'consent', ['unknown' => 'Consentement : non renseigné', 'opted_in' => 'Consentement aux notifications accordé', 'opted_out' => 'Désinscrit des notifications'][$consent] . ' (' . $source . ')');
    }

    /* ------------------------------------------------------------------ Clients du POS */

    public static function linkCustomer(int $convId, ?int $customerId): void
    {
        $db = Database::instance();
        if ($customerId) {
            $c = $db->fetch('SELECT id, code FROM customers WHERE id = ? AND deleted_at IS NULL AND is_walk_in = 0', [$customerId]);
            if (!$c) {
                throw new \DomainException('Client introuvable.');
            }
        }
        $contactId = (int) $db->fetchColumn('SELECT contact_id FROM wa_conversations WHERE id = ?', [$convId]);
        $db->query('UPDATE wa_contacts SET customer_id = ? WHERE id = ?', [$customerId, $contactId]);
        self::event($convId, 'customer', $customerId ? 'Rattachée au client ' . $c['code'] : 'Fiche client détachée');
    }

    /** Crée la fiche client depuis la conversation (numéro WhatsApp repris). */
    public static function createCustomer(int $convId, array $in): int
    {
        $db = Database::instance();
        $conv = self::find($convId) ?? throw new \DomainException('Conversation introuvable.');
        if ($conv['customer_id']) {
            throw new \DomainException('Cette conversation est déjà rattachée à une fiche client.');
        }
        $name = mb_substr(trim((string) ($in['full_name'] ?? '')), 0, 150) ?: mb_substr(trim((string) $conv['profile_name']), 0, 150);
        if ($name === '') {
            throw new \DomainException('Indiquez le nom du client.');
        }
        $email = trim((string) ($in['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException('Adresse e-mail invalide.');
        }
        $phone = '+' . $conv['wa_id'];
        $id = $db->transaction(fn(Database $db): int => $db->insert('customers', [
            'code' => DocumentNumber::next('customer'), 'type' => trim((string) ($in['company_name'] ?? '')) !== '' ? 'entreprise' : 'particulier',
            'full_name' => $name, 'company_name' => mb_substr(trim((string) ($in['company_name'] ?? '')), 0, 190) ?: null,
            'phone' => $phone, 'whatsapp' => $phone, 'email' => $email ?: null, 'city' => mb_substr(trim((string) ($in['city'] ?? '')), 0, 100) ?: null,
            'notes' => 'Créé depuis la messagerie WhatsApp.', 'created_by' => Auth::id(),
        ]));
        $db->query('UPDATE wa_contacts SET customer_id = ? WHERE id = ?', [$id, $conv['contact_id']]);
        AuditLog::log('create', 'customers', 'customer', $id, 'Client créé depuis WhatsApp : ' . $name);
        self::event($convId, 'customer', 'Fiche client créée : ' . $name);
        return $id;
    }

    /** Lie un document du POS à la conversation (statistiques). */
    public static function linkDocument(int $convId, string $type, int $id): void
    {
        Database::instance()->query('INSERT IGNORE INTO wa_conversation_documents (conversation_id, entity_type, entity_id, created_by) VALUES (?,?,?,?)',
            [$convId, $type, $id, Auth::id()]);
    }

    /** Historique (événements) de la conversation. */
    public static function history(int $convId, int $limit = 100): array
    {
        return Database::instance()->fetchAll('SELECT e.*, u.full_name FROM wa_conversation_events e LEFT JOIN users u ON u.id = e.user_id
            WHERE e.conversation_id = ? ORDER BY e.id DESC LIMIT ' . max(1, min(500, $limit)), [$convId]);
    }

    /** Démarre une conversation avec un numéro (modèle obligatoire ensuite si hors fenêtre). */
    public static function start(string $phone, ?int $customerId = null): int
    {
        $acc = WaAccounts::default() ?? throw new \DomainException('Aucun compte WhatsApp actif.');
        $waId = WaPhone::normalize($phone);
        if ($waId === '') {
            throw new \DomainException('Numéro invalide : indiquez-le au format international (ex. +212 6 12 34 56 78).');
        }
        $contact = self::contact((int) $acc['id'], $waId);
        if ($customerId && !$contact['customer_id']) {
            Database::instance()->query('UPDATE wa_contacts SET customer_id = ? WHERE id = ?', [$customerId, $contact['id']]);
        }
        $conv = self::conversationFor($contact);
        if (!empty($conv['_new'])) {
            self::event((int) $conv['id'], 'create', 'Conversation démarrée par l\'agence');
            Database::instance()->query('UPDATE wa_conversations SET assigned_to = COALESCE(assigned_to, ?), last_message_at = COALESCE(last_message_at, NOW()) WHERE id = ?', [Auth::id(), $conv['id']]);
        }
        return (int) $conv['id'];
    }
}
