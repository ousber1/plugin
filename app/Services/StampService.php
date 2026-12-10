<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;

/**
 * Registre des cachets : chaque cachet fabriqué est rattaché à un client
 * identifié et aux justificatifs légaux présentés (RC, carte d'auto-entrepreneur,
 * CIN…). Un cachet ne peut être livré qu'une fois les justificatifs validés,
 * et la remise est tracée (nom et CIN de la personne qui le récupère).
 * Objectif : protection juridique de l'agence en cas d'usage frauduleux.
 */
final class StampService
{
    /** Types de justificatifs légaux (customer_files.doc_type). */
    public const DOC_TYPES = [
        'rc'           => 'Registre de commerce (modèle J / modèle 7)',
        'ae'           => 'Carte d\'auto-entrepreneur',
        'cin'          => 'CIN du titulaire / représentant',
        'ice'          => 'Attestation ICE',
        'if'           => 'Attestation d\'identifiant fiscal',
        'patente'      => 'Taxe professionnelle (patente)',
        'statuts'      => 'Statuts de la société',
        'pv'           => 'PV de nomination du gérant',
        'association'  => 'Récépissé de dépôt (association)',
        'autorisation' => 'Autorisation d\'exercice / inscription à l\'ordre',
        'procuration'  => 'Procuration / mandat',
        'commande'     => 'Bon de commande officiel (administration)',
        'autre'        => 'Autre justificatif',
    ];

    /**
     * Types de cachet : libellé, justificatifs dont AU MOINS UN est obligatoire, justificatifs conseillés.
     * Liste vide = aucun justificatif imposé (tampon dateur, formule, etc.).
     */
    public const STAMP_TYPES = [
        'societe'      => ['Société (SARL, SA, SNC…)', ['rc'], ['cin', 'ice', 'statuts', 'pv']],
        'auto_entrepreneur' => ['Auto-entrepreneur', ['ae'], ['cin']],
        'commercant'   => ['Commerçant / personne physique', ['rc', 'patente'], ['cin']],
        'liberale'     => ['Profession libérale (médecin, avocat, architecte…)', ['autorisation'], ['cin', 'patente']],
        'association'  => ['Association / coopérative', ['association', 'statuts'], ['cin', 'pv']],
        'administration' => ['Administration / établissement public', ['commande'], ['cin']],
        'personnel'    => ['Personnel (nom, signature)', ['cin'], []],
        'divers'       => ['Divers (dateur, formule « Payé », « Copie conforme »…)', [], []],
    ];

    public const STATUSES = [
        'pending_docs' => ['En attente des justificatifs', 'warning'],
        'verified'     => ['Justificatifs validés', 'info'],
        'delivered'    => ['Livré', 'success'],
        'cancelled'    => ['Annulé', 'secondary'],
    ];

    public static function typeLabel(string $type): string
    {
        return self::STAMP_TYPES[$type][0] ?? $type;
    }

    public static function docLabel(?string $type): string
    {
        return $type ? (self::DOC_TYPES[$type] ?? $type) : 'Fichier';
    }

    /** Justificatifs légaux du client (fichiers typés), les plus récents d'abord. */
    public static function customerDocuments(int $customerId): array
    {
        return Database::instance()->fetchAll(
            'SELECT f.*, u.full_name AS uploader FROM customer_files f LEFT JOIN users u ON u.id = f.uploaded_by
              WHERE f.customer_id = ? AND f.doc_type IS NOT NULL ORDER BY f.created_at DESC, f.id DESC',
            [$customerId]
        );
    }

    public static function isExpired(array $doc): bool
    {
        return !empty($doc['expires_at']) && $doc['expires_at'] < date('Y-m-d');
    }

    /** Justificatifs rattachés à une commande de cachet. */
    public static function attachedDocuments(int $orderId): array
    {
        return Database::instance()->fetchAll(
            'SELECT f.*, d.attached_at, u.full_name AS attached_by_name FROM stamp_order_documents d
               JOIN customer_files f ON f.id = d.customer_file_id LEFT JOIN users u ON u.id = d.attached_by
              WHERE d.stamp_order_id = ? ORDER BY d.attached_at',
            [$orderId]
        );
    }

    /**
     * Contrôle des justificatifs : [ok, manquants (libellés), message].
     * Un justificatif expiré ne compte pas.
     */
    public static function checkDocuments(array $order, ?array $attached = null): array
    {
        $attached ??= self::attachedDocuments((int) $order['id']);
        $valid = array_filter($attached, static fn($d) => !self::isExpired($d));
        $types = array_unique(array_column($valid, 'doc_type'));
        $required = self::STAMP_TYPES[$order['stamp_type']][1] ?? [];
        $problems = [];
        if ($required && !array_intersect($required, $types)) {
            $problems[] = 'Justificatif obligatoire : ' . implode(' ou ', array_map([self::class, 'docLabel'], $required));
        }
        if (!$required && !$valid && Settings::get('stamp_require_docs', true)) {
            // Cachet « divers » : au moins une pièce d'identité du demandeur reste exigée
            $problems[] = 'Joignez au moins une pièce (CIN du demandeur par exemple)';
        }
        if (Settings::get('stamp_require_requester_cin', true) && (trim((string) $order['requester_name']) === '' || trim((string) $order['requester_cin']) === '')) {
            $problems[] = 'Nom et CIN de la personne qui commande le cachet';
        }
        return [!$problems, $problems];
    }

    /* ==================================================================
       Enregistrement
       ================================================================== */

    /** Valide et normalise les champs d'une commande de cachet. */
    public static function clean(array $in): array
    {
        $s = static fn(string $k, int $max) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        $type = (string) ($in['stamp_type'] ?? 'societe');
        if (!isset(self::STAMP_TYPES[$type])) {
            throw new \DomainException('Type de cachet invalide.');
        }
        $row = [
            'stamp_type' => $type,
            'quantity' => max(1, min(999, (int) ($in['quantity'] ?? 1))),
            'stamp_text' => $s('stamp_text', 2000) ?: null,
            'legal_name' => $s('legal_name', 190),
            'ice' => preg_replace('/\D/', '', $s('ice', 20)) ?: null,
            'rc' => $s('rc', 30) ?: null,
            'if_number' => $s('if_number', 20) ?: null,
            'ae_number' => $s('ae_number', 30) ?: null,
            'requester_name' => $s('requester_name', 150) ?: null,
            'requester_cin' => mb_strtoupper(str_replace(' ', '', $s('requester_cin', 20))) ?: null,
            'requester_quality' => $s('requester_quality', 80) ?: null,
            'notes' => $s('notes', 2000) ?: null,
        ];
        if ($row['legal_name'] === '') {
            throw new \DomainException('Indiquez le nom ou la raison sociale qui figurera sur le cachet.');
        }
        if ($row['ice'] !== null && strlen($row['ice']) !== 15) {
            throw new \DomainException('L\'ICE doit comporter 15 chiffres.');
        }
        if ($row['requester_cin'] !== null && !preg_match('/^[A-Z]{1,2}\d{1,8}$/', $row['requester_cin'])) {
            throw new \DomainException('Numéro de CIN invalide (ex. : AB123456).');
        }
        return $row;
    }

    public static function create(int $customerId, array $in, ?int $saleId = null, ?int $productId = null): int
    {
        $db = Database::instance();
        $customer = $db->fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]);
        if (!$customer) {
            throw new \DomainException('Client introuvable.');
        }
        if ((int) $customer['is_walk_in'] === 1) {
            throw new \DomainException('Un cachet doit être rattaché à un client identifié (pas au client comptoir) : créez sa fiche.');
        }
        $row = self::clean($in) + ['customer_id' => $customerId, 'sale_id' => $saleId, 'product_id' => $productId,
            'status' => 'pending_docs', 'created_by' => Auth::id()];
        $id = $db->transaction(static function (Database $db) use ($row): int {
            $row['number'] = DocumentNumber::next('stamp');
            return $db->insert('stamp_orders', $row);
        });
        $number = (string) $db->fetchColumn('SELECT number FROM stamp_orders WHERE id = ?', [$id]);
        AuditLog::log('create', 'stamps', 'stamp_order', $id, 'Commande de cachet ' . $number . ' — ' . $row['legal_name'], null, $row);
        return $id;
    }

    public static function update(int $id, array $in): void
    {
        $o = self::find($id);
        if (in_array($o['status'], ['delivered', 'cancelled'], true)) {
            throw new \DomainException('Ce cachet est ' . ($o['status'] === 'delivered' ? 'livré' : 'annulé') . ' : il ne peut plus être modifié.');
        }
        $row = self::clean($in);
        // Toute modification du contenu ou de l'identité impose une nouvelle validation
        $sensitive = ['stamp_type', 'stamp_text', 'legal_name', 'ice', 'rc', 'if_number', 'ae_number', 'requester_name', 'requester_cin'];
        $changed = array_filter($sensitive, static fn($k) => (string) ($o[$k] ?? '') !== (string) ($row[$k] ?? ''));
        if ($changed && $o['status'] === 'verified') {
            $row += ['status' => 'pending_docs', 'verified_by' => null, 'verified_at' => null, 'verification_note' => null];
        }
        Database::instance()->update('stamp_orders', $row, 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'stamps', 'stamp_order', $id, 'Cachet ' . $o['number'] . ' modifié' . ($changed && $o['status'] === 'verified' ? ' (validation annulée)' : ''),
            array_intersect_key($o, $row), $row);
    }

    public static function find(int $id): array
    {
        $o = Database::instance()->fetch('SELECT * FROM stamp_orders WHERE id = ?', [$id]);
        if (!$o) {
            throw new \DomainException('Commande de cachet introuvable.');
        }
        return $o;
    }

    /** Enregistre un justificatif dans les fichiers du client. */
    public static function addCustomerDocument(int $customerId, string $docType, ?string $docNumber, ?string $expiresAt, array $stored, ?string $description = null): int
    {
        if (!isset(self::DOC_TYPES[$docType])) {
            throw new \DomainException('Type de justificatif invalide.');
        }
        if ($expiresAt !== null && $expiresAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresAt)) {
            throw new \DomainException('Date d\'expiration invalide.');
        }
        [$path, $mime, $size, $original] = $stored;
        $id = Database::instance()->insert('customer_files', [
            'customer_id' => $customerId, 'doc_type' => $docType, 'doc_number' => $docNumber !== null ? (mb_substr(trim($docNumber), 0, 60) ?: null) : null,
            'expires_at' => $expiresAt ?: null, 'original_name' => $original, 'stored_name' => $path, 'mime_type' => $mime,
            'file_size' => $size, 'description' => $description ? mb_substr($description, 0, 255) : self::docLabel($docType), 'uploaded_by' => Auth::id(),
        ]);
        AuditLog::log('upload', 'customers', 'customer_file', $id, 'Justificatif « ' . self::docLabel($docType) . ' » ajouté au client #' . $customerId);
        return $id;
    }

    /** Rattache des justificatifs du client à la commande. */
    public static function attach(int $orderId, array $fileIds): int
    {
        $o = self::find($orderId);
        if (in_array($o['status'], ['delivered', 'cancelled'], true)) {
            throw new \DomainException('Ce cachet est clôturé : ses justificatifs ne peuvent plus être modifiés.');
        }
        $db = Database::instance();
        $n = 0;
        foreach (array_unique(array_map('intval', $fileIds)) as $fid) {
            $ok = $db->fetchColumn('SELECT COUNT(*) FROM customer_files WHERE id = ? AND customer_id = ? AND doc_type IS NOT NULL', [$fid, $o['customer_id']]);
            if ($ok) {
                $n += $db->query('INSERT IGNORE INTO stamp_order_documents (stamp_order_id, customer_file_id, attached_by) VALUES (?, ?, ?)', [$orderId, $fid, Auth::id()])->rowCount();
            }
        }
        if ($n) {
            AuditLog::log('update', 'stamps', 'stamp_order', $orderId, $n . ' justificatif(s) rattaché(s) au cachet ' . $o['number']);
        }
        return $n;
    }

    public static function detach(int $orderId, int $fileId): void
    {
        $o = self::find($orderId);
        if ($o['status'] !== 'pending_docs') {
            throw new \DomainException('Les justificatifs d\'un cachet validé ne peuvent plus être retirés.');
        }
        Database::instance()->query('DELETE FROM stamp_order_documents WHERE stamp_order_id = ? AND customer_file_id = ?', [$orderId, $fileId]);
        AuditLog::log('update', 'stamps', 'stamp_order', $orderId, 'Justificatif retiré du cachet ' . $o['number']);
    }

    /**
     * Validation des justificatifs. Sans justificatif suffisant, seule la permission
     * « stamps.override » permet de valider, avec un motif obligatoire.
     */
    public static function verify(int $id, string $overrideReason = ''): void
    {
        $o = self::find($id);
        if ($o['status'] !== 'pending_docs') {
            throw new \DomainException('Ce cachet n\'est pas en attente de validation.');
        }
        [$ok, $problems] = self::checkDocuments($o);
        $note = null;
        if (!$ok) {
            if (!Auth::can('stamps.override')) {
                throw new \DomainException('Validation impossible : ' . implode(' ; ', $problems) . '.');
            }
            $overrideReason = mb_substr(trim($overrideReason), 0, 255);
            if (mb_strlen($overrideReason) < 5) {
                throw new \DomainException('Justificatifs incomplets (' . implode(' ; ', $problems) . ') : indiquez le motif de la dérogation.');
            }
            $note = 'Dérogation : ' . $overrideReason;
        }
        Database::instance()->update('stamp_orders', ['status' => 'verified', 'verified_by' => Auth::id(), 'verified_at' => date('Y-m-d H:i:s'), 'verification_note' => $note],
            'id = :id', ['id' => $id]);
        AuditLog::log('verify', 'stamps', 'stamp_order', $id, 'Justificatifs validés pour le cachet ' . $o['number'] . ($note ? ' — ' . $note : ''));
    }

    public static function deliver(int $id, string $to, string $cin): void
    {
        $o = self::find($id);
        if ($o['status'] === 'delivered') {
            throw new \DomainException('Ce cachet est déjà livré.');
        }
        if ($o['status'] === 'cancelled') {
            throw new \DomainException('Ce cachet est annulé.');
        }
        if ($o['status'] !== 'verified' && Settings::get('stamp_require_docs', true)) {
            throw new \DomainException('Livraison impossible : les justificatifs légaux doivent d\'abord être validés.');
        }
        $to = mb_substr(trim($to), 0, 150);
        $cin = mb_strtoupper(str_replace(' ', '', mb_substr(trim($cin), 0, 20)));
        if ($to === '' || !preg_match('/^[A-Z]{1,2}\d{1,8}$/', $cin)) {
            throw new \DomainException('Indiquez le nom et un numéro de CIN valide de la personne qui récupère le cachet.');
        }
        Database::instance()->update('stamp_orders', ['status' => 'delivered', 'delivered_to' => $to, 'delivered_cin' => $cin,
            'delivered_at' => date('Y-m-d H:i:s'), 'delivered_by' => Auth::id()], 'id = :id', ['id' => $id]);
        AuditLog::log('deliver', 'stamps', 'stamp_order', $id, 'Cachet ' . $o['number'] . ' remis à ' . $to . ' (CIN ' . $cin . ')');
    }

    public static function cancel(int $id, string $reason): void
    {
        $o = self::find($id);
        if (in_array($o['status'], ['delivered', 'cancelled'], true)) {
            throw new \DomainException('Ce cachet ne peut plus être annulé.');
        }
        $reason = mb_substr(trim($reason), 0, 255);
        if (mb_strlen($reason) < 3) {
            throw new \DomainException('Indiquez le motif de l\'annulation.');
        }
        Database::instance()->update('stamp_orders', ['status' => 'cancelled', 'cancel_reason' => $reason], 'id = :id', ['id' => $id]);
        AuditLog::log('cancel', 'stamps', 'stamp_order', $id, 'Cachet ' . $o['number'] . ' annulé : ' . $reason);
    }

    /* ==================================================================
       Point de vente
       ================================================================== */

    /** Lignes du panier qui sont des cachets (produits marqués « justificatifs obligatoires »). */
    public static function stampLines(array $lines): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn($l) => (int) ($l['product_id'] ?? 0), $lines))));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $flagged = array_map('intval', array_column(
            Database::instance()->fetchAll("SELECT id FROM products WHERE requires_legal_docs = 1 AND id IN ({$in})", $ids), 'id'));
        return array_values(array_filter($lines, static fn($l) => in_array((int) ($l['product_id'] ?? 0), $flagged, true)));
    }

    /** Refuse la vente d'un cachet au client comptoir (client non identifié). */
    public static function assertSellable(array $lines, array $customer): void
    {
        if ((int) $customer['is_walk_in'] === 1 && Settings::get('stamp_block_walk_in', true) && self::stampLines($lines)) {
            throw new \DomainException('Ce panier contient un cachet : sélectionnez ou créez la fiche du client. Les justificatifs légaux (RC, carte d\'auto-entrepreneur, CIN…) sont obligatoires pour la fabrication d\'un cachet.');
        }
    }

    /**
     * Crée une commande de cachet par ligne « cachet » d'une vente (appelé dans la transaction de vente).
     * Le texte du cachet reprend la note de la ligne ; l'identité légale reprend la fiche client.
     * @return array<int, array{id:int, number:string}>
     */
    public static function fromSale(int $saleId, array $lines, array $customer): array
    {
        if ((int) $customer['is_walk_in'] === 1) {
            return [];
        }
        $db = Database::instance();
        $type = !empty($customer['company_name']) || !empty($customer['rc']) ? 'societe' : 'personnel';
        $created = [];
        foreach (self::stampLines($lines) as $l) {
            $id = $db->insert('stamp_orders', [
                'number' => DocumentNumber::next('stamp'), 'customer_id' => (int) $customer['id'], 'sale_id' => $saleId,
                'product_id' => (int) $l['product_id'], 'stamp_type' => $type, 'quantity' => max(1, min(999, (int) ceil((float) $l['quantity']))),
                'stamp_text' => $l['notes'] ?? null, 'legal_name' => mb_substr(CustomerService::displayName($customer), 0, 190),
                'ice' => $customer['ice'] ?: null, 'rc' => $customer['rc'] ?: null, 'if_number' => $customer['if_number'] ?: null,
                'requester_name' => mb_substr((string) $customer['full_name'], 0, 150) ?: null, 'requester_cin' => $customer['cin'] ?: null,
                'status' => 'pending_docs', 'created_by' => Auth::id(),
            ]);
            $created[] = ['id' => $id, 'number' => (string) $db->fetchColumn('SELECT number FROM stamp_orders WHERE id = ?', [$id])];
            AuditLog::log('create', 'stamps', 'stamp_order', $id, 'Commande de cachet créée depuis la vente #' . $saleId);
        }
        return $created;
    }

    /** Compteurs pour le tableau de bord / la liste. */
    public static function counts(): array
    {
        $rows = Database::instance()->fetchAll('SELECT status, COUNT(*) AS n FROM stamp_orders GROUP BY status');
        $out = array_fill_keys(array_keys(self::STATUSES), 0);
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }
}
