<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Services\NotificationService;

/**
 * Envoi des messages : file d'attente (wa_messages), règles de la fenêtre de 24 h,
 * nouveaux essais automatiques pour les erreurs temporaires (limite de débit, réseau).
 */
final class WaSender
{
    public const MAX_ATTEMPTS = 4;
    private static bool $flushRegistered = false;

    /** Texte libre (uniquement dans la fenêtre de 24 h). */
    public static function sendText(int $convId, string $text, array $opt = []): array
    {
        $text = trim($text);
        if ($text === '') {
            throw new \DomainException('Message vide.');
        }
        if (mb_strlen($text) > 4096) {
            throw new \DomainException('Message trop long (4 096 caractères maximum).');
        }
        $conv = self::conversation($convId);
        self::requireWindow($conv);
        if (empty($opt['automation_code']) && ($uid = $opt['user_id'] ?? Auth::id())) {
            $sig = Database::instance()->fetchColumn('SELECT signature FROM wa_agents WHERE user_id = ?', [$uid]);
            if ($sig && empty($opt['no_signature'])) {
                $text .= "\n\n— " . $sig;
            }
        }
        return self::queueAndSend($conv, 'text', $text, ['kind' => 'text', 'text' => $text], $opt);
    }

    /** Fichier (image, vidéo, audio, document) ; $content = octets du fichier. */
    public static function sendFile(int $convId, string $content, string $mime, string $filename, ?string $caption = null, array $opt = []): array
    {
        if (!isset(WaMedia::SEND_TYPES[$mime])) {
            throw new \DomainException('Type de fichier non accepté par WhatsApp.');
        }
        $conv = self::conversation($convId);
        self::requireWindow($conv);
        $type = WaMedia::SEND_TYPES[$mime][0];
        $caption = $caption !== null ? mb_substr(trim($caption), 0, 1024) : null;
        $rel = WaMedia::store($content, $mime);
        $opt['attachment'] = ['path' => $rel, 'mime_type' => $mime, 'filename' => mb_substr($filename, 0, 190), 'file_size' => strlen($content),
            'sha256' => hash('sha256', $content), 'download_status' => 'local'];
        return self::queueAndSend($conv, $type, $caption ?: null, ['kind' => 'media', 'media_type' => $type, 'caption' => $caption, 'filename' => $filename], $opt);
    }

    /** Modèle approuvé (seul envoi possible hors fenêtre de 24 h). */
    public static function sendTemplate(int $convId, int $templateId, array $params, array $opt = []): array
    {
        $db = Database::instance();
        $conv = self::conversation($convId);
        $tpl = $db->fetch("SELECT * FROM wa_templates WHERE id = ? AND account_id = ? AND status = 'APPROVED'", [$templateId, $conv['account_id']]);
        if (!$tpl) {
            throw new \DomainException('Modèle introuvable ou non approuvé par Meta.');
        }
        $params = array_values(array_map(static fn($p) => mb_substr(trim((string) $p), 0, 1000), $params));
        if (count($params) < (int) $tpl['param_count']) {
            throw new \DomainException('Ce modèle attend ' . $tpl['param_count'] . ' variable(s).');
        }
        $params = array_slice($params, 0, (int) $tpl['param_count']);
        foreach ($params as $p) {
            if ($p === '' || preg_match('/[\n\t]| {5,}/', $p)) {
                throw new \DomainException('Variable de modèle vide ou invalide (pas de retour à la ligne).');
            }
        }
        $body = (string) $tpl['body_text'];
        foreach ($params as $i => $p) {
            $body = str_replace('{{' . ($i + 1) . '}}', $p, $body);
        }
        $opt['template_name'] = $tpl['name'];
        return self::queueAndSend($conv, 'template', $body !== '' ? $body : $tpl['name'],
            ['kind' => 'template', 'name' => $tpl['name'], 'language' => $tpl['language'], 'params' => $params], $opt);
    }

    /** Transfert d'un message existant vers une autre conversation. */
    public static function forward(int $messageId, int $toConvId): array
    {
        $db = Database::instance();
        $m = $db->fetch('SELECT * FROM wa_messages WHERE id = ?', [$messageId]) ?: throw new \DomainException('Message introuvable.');
        WaInbox::require((int) $m['conversation_id']);
        $att = $db->fetch("SELECT * FROM wa_attachments WHERE message_id = ? AND download_status IN ('done','local') LIMIT 1", [$messageId]);
        if ($att && ($abs = WaMedia::absolute($att['path']))) {
            return self::sendFile($toConvId, (string) file_get_contents($abs), (string) $att['mime_type'], (string) ($att['filename'] ?: basename($abs)),
                $m['type'] !== 'template' ? $m['body'] : null, ['forwarded' => true]);
        }
        if (trim((string) $m['body']) === '') {
            throw new \DomainException('Ce message ne peut pas être transféré (média non disponible).');
        }
        return self::sendText($toConvId, (string) $m['body'], ['forwarded' => true, 'no_signature' => true]);
    }

    /* ------------------------------------------------------------------ */

    private static function conversation(int $convId): array
    {
        $conv = WaInbox::find($convId) ?? throw new \DomainException('Conversation introuvable.');
        $acc = WaAccounts::find((int) $conv['account_id']);
        if (!$acc || !$acc['is_active']) {
            throw new \DomainException('Le compte WhatsApp de cette conversation est désactivé.');
        }
        return $conv;
    }

    private static function requireWindow(array $conv): void
    {
        if (!WaInbox::inWindow($conv)) {
            throw new \DomainException('Plus de 24 h depuis le dernier message du client : envoyez un modèle approuvé (règle de WhatsApp).');
        }
    }

    /**
     * Enregistre puis envoie. $opt : user_id, reply_to_id, forwarded, automation_code, automation_ref, attachment, defer (file d'attente seulement).
     * Retourne la ligne du message (statut sent / queued / failed).
     */
    private static function queueAndSend(array $conv, string $type, ?string $body, array $spec, array $opt): array
    {
        $db = Database::instance();
        $reply = null;
        if (!empty($opt['reply_to_id'])) {
            $reply = $db->fetch('SELECT id, wamid FROM wa_messages WHERE id = ? AND conversation_id = ?', [(int) $opt['reply_to_id'], $conv['id']]);
            if ($reply && $reply['wamid']) {
                $spec['context'] = $reply['wamid'];
            }
        }
        $automated = !empty($opt['automation_code']);
        $row = [
            'conversation_id' => $conv['id'], 'direction' => 'out', 'type' => $type, 'body' => $body,
            'reply_to_id' => $reply['id'] ?? null, 'reply_to_wamid' => $reply['wamid'] ?? null, 'is_forwarded' => !empty($opt['forwarded']) ? 1 : 0,
            'template_name' => $opt['template_name'] ?? null, 'status' => 'queued', 'payload' => json_encode($spec, JSON_UNESCAPED_UNICODE),
            'sent_by' => $automated ? null : ($opt['user_id'] ?? Auth::id()),
            'automation_code' => $opt['automation_code'] ?? null, 'automation_ref' => $opt['automation_ref'] ?? null,
        ];
        try {
            $id = $db->insert('wa_messages', $row);
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new \DomainException('Message automatique déjà envoyé pour cet événement.');
            }
            throw $e;
        }
        if (!empty($opt['attachment'])) {
            $db->insert('wa_attachments', $opt['attachment'] + ['message_id' => $id]);
        }
        $preview = self::preview($type, $body);
        $db->query('UPDATE wa_conversations SET last_message_at = NOW(), last_message_preview = ?, last_direction = \'out\''
            . ($automated ? '' : ', awaiting_reply_since = NULL, unread_count = 0')
            . ", status = IF(status = 'closed', 'open', status) WHERE id = ?", [$preview, $conv['id']]);
        if (!empty($opt['defer'])) {
            self::flushAfterResponse();
            return $db->fetch('SELECT * FROM wa_messages WHERE id = ?', [$id]);
        }
        return self::attempt($id);
    }

    public static function preview(string $type, ?string $body): string
    {
        $icons = ['image' => '📷 Photo', 'video' => '🎬 Vidéo', 'audio' => '🎤 Audio', 'document' => '📄 Document', 'sticker' => '🙂 Sticker',
            'location' => '📍 Position', 'contacts' => '👤 Contact', 'reaction' => '👍 Réaction', 'template' => '📋 Modèle'];
        $b = trim(preg_replace('/\s+/u', ' ', (string) $body) ?? '');
        $p = $type === 'text' ? $b : (($icons[$type] ?? $type) . ($b !== '' ? ' · ' . $b : ''));
        return mb_substr($p, 0, 185);
    }

    /** Une tentative d'envoi (appelée immédiatement puis par la file des nouveaux essais). */
    public static function attempt(int $messageId): array
    {
        $db = Database::instance();
        $m = $db->fetch('SELECT * FROM wa_messages WHERE id = ?', [$messageId]);
        if (!$m || $m['status'] !== 'queued') {
            return $m ?: [];
        }
        $conv = WaInbox::find((int) $m['conversation_id']);
        $spec = json_decode((string) $m['payload'], true) ?: [];
        $db->query('UPDATE wa_messages SET attempts = attempts + 1 WHERE id = ?', [$messageId]);
        try {
            $acc = WaAccounts::find((int) $conv['account_id']);
            if (!$acc || !$acc['is_active']) {
                throw new WaException('Compte WhatsApp désactivé.', 'config');
            }
            $api = WaAccounts::api($acc);
            $payload = ['to' => $conv['wa_id']];
            if (!empty($spec['context'])) {
                $payload['context'] = ['message_id' => $spec['context']];
            }
            switch ($spec['kind'] ?? '') {
                case 'text':
                    $payload += ['type' => 'text', 'text' => ['body' => $spec['text'], 'preview_url' => (bool) preg_match('#https?://#', (string) $spec['text'])]];
                    break;
                case 'media':
                    $att = $db->fetch('SELECT * FROM wa_attachments WHERE message_id = ? LIMIT 1', [$messageId]);
                    $abs = $att ? WaMedia::absolute($att['path']) : null;
                    if (!$abs) {
                        throw new WaException('Fichier à envoyer introuvable.', 'missing_file');
                    }
                    if (!$att['media_id']) {
                        $att['media_id'] = $api->uploadMedia($abs, (string) $att['mime_type'], (string) $att['filename']);
                        $db->query('UPDATE wa_attachments SET media_id = ? WHERE id = ?', [$att['media_id'], $att['id']]);
                    }
                    $media = ['id' => $att['media_id']];
                    if (!empty($spec['caption']) && in_array($spec['media_type'], ['image', 'video', 'document'], true)) {
                        $media['caption'] = $spec['caption'];
                    }
                    if ($spec['media_type'] === 'document') {
                        $media['filename'] = $att['filename'];
                    }
                    $payload += ['type' => $spec['media_type'], $spec['media_type'] => $media];
                    break;
                case 'template':
                    $tpl = ['name' => $spec['name'], 'language' => ['code' => $spec['language']]];
                    if (!empty($spec['params'])) {
                        $tpl['components'] = [['type' => 'body', 'parameters' => array_map(static fn($p) => ['type' => 'text', 'text' => (string) $p], $spec['params'])]];
                    }
                    $payload += ['type' => 'template', 'template' => $tpl];
                    break;
                default:
                    throw new WaException('Message invalide.', 'invalid');
            }
            $wamid = $api->send($payload);
            $db->update('wa_messages', ['wamid' => $wamid, 'status' => 'sent', 'sent_at' => date('Y-m-d H:i:s'), 'error_code' => null, 'error_message' => null,
                'next_attempt_at' => null], 'id = :id AND status = :st', ['id' => $messageId, 'st' => 'queued']);
            $db->query('INSERT IGNORE INTO wa_message_status (message_id, status, occurred_at) VALUES (?, ?, NOW())', [$messageId, 'sent']);
        } catch (\Throwable $e) {
            $wa = $e instanceof WaException ? $e : new WaException($e->getMessage(), 'internal');
            $attempts = (int) $m['attempts'] + 1;
            if ($wa->retryable() && $attempts < self::MAX_ATTEMPTS) {
                $db->update('wa_messages', ['error_code' => mb_substr($wa->metaCode, 0, 20), 'error_message' => mb_substr($wa->getMessage(), 0, 500),
                    'next_attempt_at' => date('Y-m-d H:i:s', time() + 60 * (2 ** $attempts))], 'id = :id', ['id' => $messageId]);
            } else {
                self::fail($messageId, $wa->metaCode, $wa->getMessage());
            }
            if (!$e instanceof WaException) {
                Logger::error('Envoi WhatsApp (message ' . $messageId . ') : ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
            }
        }
        return $db->fetch('SELECT * FROM wa_messages WHERE id = ?', [$messageId]);
    }

    public static function fail(int $messageId, string $code, string $message): void
    {
        $db = Database::instance();
        $db->update('wa_messages', ['status' => 'failed', 'error_code' => mb_substr($code, 0, 20), 'error_message' => mb_substr($message, 0, 500), 'next_attempt_at' => null],
            'id = :id', ['id' => $messageId]);
        $db->query('INSERT IGNORE INTO wa_message_status (message_id, status, error_code, error_title, occurred_at) VALUES (?, ?, ?, ?, NOW())',
            [$messageId, 'failed', mb_substr($code, 0, 20), mb_substr($message, 0, 255)]);
        $m = $db->fetch('SELECT m.conversation_id, m.sent_by, v.assigned_to FROM wa_messages m JOIN wa_conversations v ON v.id = m.conversation_id WHERE m.id = ?', [$messageId]);
        if ($m) {
            NotificationService::create('wa_send_failed', 'Message WhatsApp non envoyé', mb_substr($message, 0, 250), 'whatsapp?c=' . $m['conversation_id'], 'danger',
                (int) ($m['sent_by'] ?: $m['assigned_to']) ?: null, null, 'wa_fail_' . $messageId, 'wa_conversation', (int) $m['conversation_id']);
        }
    }

    /** Nouvel essai manuel d'un message en échec. */
    public static function retry(int $messageId): array
    {
        $db = Database::instance();
        $n = $db->query("UPDATE wa_messages SET status = 'queued', attempts = 0, next_attempt_at = NULL WHERE id = ? AND status = 'failed' AND direction = 'out'", [$messageId])->rowCount();
        if ($n === 0) {
            throw new \DomainException('Seul un message en échec peut être renvoyé.');
        }
        return self::attempt($messageId);
    }

    /** File d'attente : messages différés (automatisations) et nouveaux essais. */
    public static function processQueue(int $limit = 30): string
    {
        $db = Database::instance();
        $ids = $db->fetchAll("SELECT id FROM wa_messages WHERE status = 'queued' AND direction = 'out' AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())
                               AND created_at > NOW() - INTERVAL 2 DAY ORDER BY id LIMIT " . max(1, $limit));
        $sent = 0;
        foreach ($ids as $r) {
            $sent += (self::attempt((int) $r['id'])['status'] ?? '') === 'sent' ? 1 : 0;
        }
        // Messages restés en file plus de 2 jours : abandon
        foreach ($db->fetchAll("SELECT id FROM wa_messages WHERE status = 'queued' AND direction = 'out' AND created_at <= NOW() - INTERVAL 2 DAY LIMIT 100") as $r) {
            self::fail((int) $r['id'], 'timeout', 'Non envoyé après plusieurs essais.');
        }
        return $sent . '/' . count($ids) . ' envoyé(s)';
    }

    /** Envoi des messages différés juste après la réponse HTTP (ne ralentit pas la page). */
    public static function flushAfterResponse(): void
    {
        if (self::$flushRegistered || PHP_SAPI === 'cli') {
            return;
        }
        self::$flushRegistered = true;
        register_shutdown_function(static function (): void {
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            try {
                self::processQueue(20);
            } catch (\Throwable $e) {
                Logger::error('File WhatsApp : ' . $e->getMessage());
            }
        });
    }
}
