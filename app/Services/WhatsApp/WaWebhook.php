<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;

/**
 * Webhook de Meta : vérification (GET hub.challenge), signature X-Hub-Signature-256,
 * idempotence (empreinte du corps + wamid unique), messages entrants et statuts.
 */
final class WaWebhook
{
    public const MAX_BODY = 3 * 1024 * 1024;
    private const OPT_OUT = ['stop', 'arret', 'arrêt', 'stopper', 'desabonner', 'désabonner', 'unsubscribe', 'توقف', 'الغاء', 'إلغاء'];
    private const OPT_IN = ['start', 'oui notifications', 'abonner', "s'abonner"];

    /** Vérification de l'abonnement : retourne le challenge si le jeton correspond à un compte. */
    public static function verify(string $mode, string $token, string $challenge): ?string
    {
        if ($mode !== 'subscribe' || $token === '' || !preg_match('/^[A-Za-z0-9_\-]{1,128}$/', $challenge)) {
            return null;
        }
        foreach (Database::instance()->fetchAll('SELECT verify_token FROM wa_accounts') as $a) {
            if (hash_equals((string) $a['verify_token'], $token)) {
                return $challenge;
            }
        }
        return null;
    }

    /** Compte dont le secret d'application signe ce corps ; null = signature absente ou invalide. */
    public static function signedBy(string $raw, string $header): ?array
    {
        if (!preg_match('/^sha256=([a-f0-9]{64})$/i', trim($header), $m)) {
            return null;
        }
        foreach (Database::instance()->fetchAll('SELECT * FROM wa_accounts WHERE app_secret IS NOT NULL') as $a) {
            $secret = WaAccounts::secret($a['app_secret']);
            if ($secret !== '' && hash_equals(hash_hmac('sha256', $raw, $secret), strtolower($m[1]))) {
                return $a;
            }
        }
        return null;
    }

    /** Enregistre l'évènement ; retourne son id, ou null si déjà reçu (renvoi de Meta). */
    public static function store(string $raw, ?int $accountId): ?int
    {
        $db = Database::instance();
        $n = $db->query('INSERT IGNORE INTO wa_webhook_events (event_hash, account_id, payload) VALUES (?, ?, ?)', [hash('sha256', $raw), $accountId, $raw])->rowCount();
        if ($n === 0) {
            return null;
        }
        $id = (int) $db->pdo()->lastInsertId();
        if ($accountId) {
            $db->query('UPDATE wa_accounts SET last_webhook_at = NOW() WHERE id = ?', [$accountId]);
        }
        return $id;
    }

    /** Traite un évènement enregistré. */
    public static function process(int $eventId): void
    {
        $db = Database::instance();
        $ev = $db->fetch('SELECT * FROM wa_webhook_events WHERE id = ?', [$eventId]);
        if (!$ev || $ev['status'] === 'processed') {
            return;
        }
        $db->query('UPDATE wa_webhook_events SET attempts = attempts + 1 WHERE id = ?', [$eventId]);
        try {
            $data = json_decode((string) $ev['payload'], true, 64, JSON_THROW_ON_ERROR);
            if (($data['object'] ?? '') !== 'whatsapp_business_account' || !is_array($data['entry'] ?? null)) {
                $db->update('wa_webhook_events', ['status' => 'ignored', 'error' => 'Objet non WhatsApp', 'processed_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $eventId]);
                return;
            }
            $handled = 0;
            foreach ($data['entry'] as $entry) {
                foreach ((array) ($entry['changes'] ?? []) as $change) {
                    if (($change['field'] ?? '') !== 'messages' || !is_array($change['value'] ?? null)) {
                        continue;
                    }
                    $value = $change['value'];
                    $pnid = (string) ($value['metadata']['phone_number_id'] ?? '');
                    $acc = $db->fetch('SELECT * FROM wa_accounts WHERE phone_number_id = ?', [$pnid]);
                    if (!$acc) {
                        continue;
                    }
                    // Le compte doit être celui dont le secret a signé l'évènement
                    if ($ev['account_id'] && (int) $ev['account_id'] !== (int) $acc['id']
                        && WaAccounts::secret($db->fetchColumn('SELECT app_secret FROM wa_accounts WHERE id = ?', [$ev['account_id']])) !== WaAccounts::secret($acc['app_secret'])) {
                        continue;
                    }
                    $names = [];
                    foreach ((array) ($value['contacts'] ?? []) as $c) {
                        $names[(string) ($c['wa_id'] ?? '')] = (string) ($c['profile']['name'] ?? '');
                    }
                    foreach ((array) ($value['messages'] ?? []) as $msg) {
                        if (is_array($msg)) {
                            self::inbound($acc, $msg, $names[(string) ($msg['from'] ?? '')] ?? null);
                            $handled++;
                        }
                    }
                    foreach ((array) ($value['statuses'] ?? []) as $st) {
                        if (is_array($st)) {
                            self::status($st);
                            $handled++;
                        }
                    }
                }
            }
            $db->update('wa_webhook_events', ['status' => $handled ? 'processed' : 'ignored', 'error' => $handled ? null : 'Aucun message ni statut',
                'processed_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $eventId]);
        } catch (\Throwable $e) {
            $db->update('wa_webhook_events', ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)], 'id = :id', ['id' => $eventId]);
            Logger::error('Webhook WhatsApp ' . $eventId . ' : ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        }
    }

    /** Nouveaux essais des évènements en échec (tâche planifiée) et purge des anciens. */
    public static function retryFailed(): string
    {
        $db = Database::instance();
        $ids = $db->fetchAll("SELECT id FROM wa_webhook_events WHERE status IN ('failed','received') AND attempts < 5 AND created_at < NOW() - INTERVAL 1 MINUTE ORDER BY id LIMIT 50");
        foreach ($ids as $r) {
            self::process((int) $r['id']);
        }
        $days = max(3, (int) Settings::get('wa_event_retention_days', 30));
        $db->query("DELETE FROM wa_webhook_events WHERE status IN ('processed','ignored') AND created_at < NOW() - INTERVAL {$days} DAY");
        return count($ids) . ' évènement(s) repris';
    }

    /* ------------------------------------------------------------------ Messages entrants */

    private static function inbound(array $acc, array $msg, ?string $profileName): void
    {
        $db = Database::instance();
        $wamid = (string) ($msg['id'] ?? '');
        $from = preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')) ?? '';
        if ($wamid === '' || $from === '') {
            return;
        }
        if ($db->fetchColumn('SELECT id FROM wa_messages WHERE wamid = ?', [$wamid])) {
            return; // déjà reçu
        }
        $type = (string) ($msg['type'] ?? 'unsupported');
        $ts = isset($msg['timestamp']) && ctype_digit((string) $msg['timestamp']) ? (int) $msg['timestamp'] : time();
        $at = date('Y-m-d H:i:s', min($ts, time() + 60));

        [$body, $media] = self::content($type, $msg);
        $contact = WaInbox::contact((int) $acc['id'], $from, $profileName);
        $conv = WaInbox::conversationFor($contact);
        $convId = (int) $conv['id'];

        // Réaction : rattachée au message visé, sans compter comme nouveau message à traiter
        $replyWamid = (string) ($msg['context']['id'] ?? ($type === 'reaction' ? ($msg['reaction']['message_id'] ?? '') : ''));
        $replyId = $replyWamid !== '' ? $db->fetchColumn('SELECT id FROM wa_messages WHERE wamid = ?', [$replyWamid]) : null;
        $n = $db->query('INSERT IGNORE INTO wa_messages (conversation_id, wamid, direction, type, body, reply_to_id, reply_to_wamid, is_forwarded, status, sent_at, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$convId, $wamid, 'in', mb_substr($type, 0, 20), $body, $replyId ?: null, $replyWamid ?: null,
             !empty($msg['context']['forwarded']) || !empty($msg['context']['frequently_forwarded']) ? 1 : 0, 'received', $at, $at])->rowCount();
        if ($n === 0) {
            return;
        }
        $msgId = (int) $db->pdo()->lastInsertId();
        if ($media) {
            $db->insert('wa_attachments', ['message_id' => $msgId, 'media_id' => mb_substr((string) $media['id'], 0, 100), 'mime_type' => mb_substr((string) ($media['mime_type'] ?? ''), 0, 100) ?: null,
                'filename' => isset($media['filename']) ? mb_substr(basename((string) $media['filename']), 0, 190) : null, 'sha256' => null]);
        }
        $db->query('UPDATE wa_contacts SET last_inbound_at = GREATEST(COALESCE(last_inbound_at, ?), ?) WHERE id = ?', [$at, $at, $contact['id']]);
        if ($type !== 'reaction') {
            $wasClosed = $conv['status'] === 'closed';
            $db->query("UPDATE wa_conversations SET unread_count = unread_count + 1, last_message_at = ?, last_message_preview = ?, last_direction = 'in',
                               awaiting_reply_since = COALESCE(awaiting_reply_since, ?), status = IF(status = 'closed', 'open', status), closed_at = IF(status = 'closed', NULL, closed_at)
                         WHERE id = ?", [$at, WaSender::preview($type, $body), $at, $convId]);
            if ($wasClosed) {
                WaInbox::event($convId, 'reopen', 'Rouverte par un message du client', null);
            }
        }
        if (!empty($conv['_new'])) {
            WaInbox::event($convId, 'create', 'Premier message du client', null);
        }

        // Consentement : mots-clés STOP / START, ou message entrant considéré comme consentement (réglage)
        $kw = mb_strtolower(trim((string) $body));
        if ($type === 'text' && in_array($kw, self::OPT_OUT, true)) {
            $db->query("UPDATE wa_contacts SET consent = 'opted_out', consent_at = NOW(), consent_source = 'Mot-clé STOP' WHERE id = ?", [$contact['id']]);
            WaInbox::event($convId, 'consent', 'Le client s\'est désinscrit des notifications (STOP)', null);
        } elseif ($type === 'text' && in_array($kw, self::OPT_IN, true)) {
            $db->query("UPDATE wa_contacts SET consent = 'opted_in', consent_at = NOW(), consent_source = 'Mot-clé START' WHERE id = ?", [$contact['id']]);
            WaInbox::event($convId, 'consent', 'Le client a accepté les notifications (START)', null);
        } elseif ($contact['consent'] === 'unknown' && (bool) Settings::get('wa_inbound_consent', false)) {
            $db->query("UPDATE wa_contacts SET consent = 'opted_in', consent_at = NOW(), consent_source = 'Message entrant' WHERE id = ? AND consent = 'unknown'", [$contact['id']]);
        }

        if ($type === 'reaction') {
            return;
        }
        $fresh = WaInbox::find($convId);
        if ($fresh && !$fresh['assigned_to']) {
            WaInbox::autoAssign($convId);
        }
        try {
            WaAutomation::onInbound($convId, !empty($contact['_new']), $msgId);
        } catch (\Throwable $e) {
            Logger::error('Automatisation WhatsApp (message ' . $msgId . ') : ' . $e->getMessage());
        }
    }

    /** Texte lisible et média éventuel d'un message entrant. @return array{0:?string,1:?array} */
    private static function content(string $type, array $msg): array
    {
        $cut = static fn($s) => $s === null ? null : mb_substr((string) $s, 0, 4096);
        switch ($type) {
            case 'text':
                return [$cut($msg['text']['body'] ?? ''), null];
            case 'image': case 'video': case 'audio': case 'document': case 'sticker':
                $m = (array) ($msg[$type] ?? []);
                return [$cut($m['caption'] ?? ($type === 'document' ? ($m['filename'] ?? null) : null)), isset($m['id']) ? $m : null];
            case 'location':
                $l = (array) ($msg['location'] ?? []);
                $txt = trim(($l['name'] ?? '') . ' ' . ($l['address'] ?? ''));
                return [$cut(($txt !== '' ? $txt . ' — ' : '') . 'https://maps.google.com/?q=' . (float) ($l['latitude'] ?? 0) . ',' . (float) ($l['longitude'] ?? 0)), null];
            case 'contacts':
                $parts = [];
                foreach ((array) ($msg['contacts'] ?? []) as $c) {
                    $parts[] = trim(($c['name']['formatted_name'] ?? '') . ' ' . implode(', ', array_column((array) ($c['phones'] ?? []), 'phone')));
                }
                return [$cut(implode("\n", $parts)), null];
            case 'interactive':
                $i = (array) ($msg['interactive'] ?? []);
                return [$cut($i['button_reply']['title'] ?? $i['list_reply']['title'] ?? $i['nfm_reply']['body'] ?? 'Réponse interactive'), null];
            case 'button':
                return [$cut($msg['button']['text'] ?? ''), null];
            case 'reaction':
                return [$cut($msg['reaction']['emoji'] ?? ''), null];
            case 'order':
                return [$cut('Commande catalogue : ' . count((array) ($msg['order']['product_items'] ?? [])) . ' article(s)'), null];
            default:
                $err = $msg['errors'][0]['title'] ?? $msg['errors'][0]['message'] ?? '';
                return [$cut('Message non pris en charge' . ($err ? ' (' . $err . ')' : '')), null];
        }
    }

    /* ------------------------------------------------------------------ Statuts d'envoi */

    private const RANK = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    private static function status(array $st): void
    {
        $db = Database::instance();
        $wamid = (string) ($st['id'] ?? '');
        $status = (string) ($st['status'] ?? '');
        if ($wamid === '' || !in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }
        $m = $db->fetch("SELECT id, status FROM wa_messages WHERE wamid = ? AND direction = 'out'", [$wamid]);
        if (!$m) {
            return;
        }
        $ts = isset($st['timestamp']) && ctype_digit((string) $st['timestamp']) ? date('Y-m-d H:i:s', (int) $st['timestamp']) : date('Y-m-d H:i:s');
        $err = (array) ($st['errors'][0] ?? []);
        $db->query('INSERT IGNORE INTO wa_message_status (message_id, status, error_code, error_title, occurred_at) VALUES (?,?,?,?,?)',
            [$m['id'], $status, isset($err['code']) ? mb_substr((string) $err['code'], 0, 20) : null, isset($err['title']) ? mb_substr((string) ($err['error_data']['details'] ?? $err['title']), 0, 255) : null, $ts]);
        if ($status === 'failed') {
            if ($m['status'] !== 'read') {
                WaSender::fail((int) $m['id'], (string) ($err['code'] ?? 'failed'), WaApi::explain((string) ($err['code'] ?? ''), (string) ($err['error_data']['details'] ?? $err['title'] ?? 'Échec de distribution')));
            }
            return;
        }
        // Les statuts peuvent arriver dans le désordre : on ne recule jamais
        if (($m['status'] === 'failed') || (self::RANK[$status] ?? 0) <= (self::RANK[$m['status']] ?? 0)) {
            if ($status === 'delivered' || $status === 'read') {
                $db->query('UPDATE wa_messages SET ' . $status . '_at = COALESCE(' . $status . '_at, ?) WHERE id = ?', [$ts, $m['id']]);
            }
            return;
        }
        $set = ['status' => $status];
        if ($status === 'delivered' || $status === 'read') {
            $set[$status . '_at'] = $ts;
        }
        if ($status === 'read') {
            $db->query('UPDATE wa_messages SET delivered_at = COALESCE(delivered_at, ?) WHERE id = ?', [$ts, $m['id']]);
        }
        $db->update('wa_messages', $set, 'id = :id', ['id' => $m['id']]);
    }
}
