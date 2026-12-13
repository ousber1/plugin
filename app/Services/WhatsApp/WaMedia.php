<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;

/**
 * Pièces jointes : stockage privé (storage/whatsapp, inaccessible depuis le web),
 * téléchargement des médias reçus, contrôle des types envoyés.
 */
final class WaMedia
{
    /** Types acceptés par WhatsApp Cloud (envoi) : mime => [type de message, taille max en Mo]. */
    public const SEND_TYPES = [
        'image/jpeg' => ['image', 5], 'image/png' => ['image', 5], 'image/webp' => ['sticker', 1],
        'video/mp4' => ['video', 16], 'video/3gpp' => ['video', 16],
        'audio/aac' => ['audio', 16], 'audio/mp4' => ['audio', 16], 'audio/mpeg' => ['audio', 16], 'audio/amr' => ['audio', 16], 'audio/ogg' => ['audio', 16],
        'application/pdf' => ['document', 100], 'text/plain' => ['document', 100],
        'application/msword' => ['document', 100], 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['document', 100],
        'application/vnd.ms-excel' => ['document', 100], 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['document', 100],
        'application/vnd.ms-powerpoint' => ['document', 100], 'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['document', 100],
    ];

    private const EXT = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/3gpp' => '3gp',
        'audio/aac' => 'aac', 'audio/mp4' => 'm4a', 'audio/mpeg' => 'mp3', 'audio/amr' => 'amr', 'audio/ogg' => 'ogg',
        'application/pdf' => 'pdf', 'text/plain' => 'txt', 'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    ];

    public static function dir(): string
    {
        $d = BASE_PATH . '/storage/whatsapp' . (defined('HOC_TESTING') ? '/tests' : '');
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        if (!is_file($d . '/.htaccess')) {
            @file_put_contents($d . '/.htaccess', "Require all denied\n");
            @file_put_contents($d . '/index.html', '');
        }
        return $d;
    }

    public static function absolute(?string $rel): ?string
    {
        if ($rel === null || $rel === '' || str_contains($rel, '..') || !preg_match('#^[0-9]{4}/[0-9]{2}/[a-f0-9]{32}\.[a-z0-9]{2,5}$#', $rel)) {
            return null;
        }
        $p = self::dir() . '/' . $rel;
        return is_file($p) ? $p : null;
    }

    /** Écrit un contenu ; retourne le chemin relatif. */
    public static function store(string $content, string $mime): string
    {
        $sub = date('Y/m');
        $dir = self::dir() . '/' . $sub;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Dossier des pièces jointes WhatsApp non accessible en écriture.');
        }
        $rel = $sub . '/' . bin2hex(random_bytes(16)) . '.' . (self::EXT[$mime] ?? 'bin');
        if (@file_put_contents(self::dir() . '/' . $rel, $content) === false) {
            throw new \RuntimeException('Écriture de la pièce jointe impossible.');
        }
        return $rel;
    }

    /** Fichier envoyé par un agent : type réel détecté (finfo), taille contrôlée. */
    public static function validateUpload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new \DomainException('Fichier non reçu (taille maximale du serveur dépassée ?).');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
        if ($mime === 'audio/x-m4a') {
            $mime = 'audio/mp4';
        }
        if (!isset(self::SEND_TYPES[$mime])) {
            throw new \DomainException('Type de fichier non accepté par WhatsApp (' . $mime . ').');
        }
        $max = min(self::SEND_TYPES[$mime][1], max(1, (int) Settings::get('wa_media_max_mb', 16)) * ($mime === 'application/pdf' ? 6 : 1));
        if ((int) $file['size'] > $max * 1024 * 1024) {
            throw new \DomainException('Fichier trop volumineux pour WhatsApp (' . $max . ' Mo maximum pour ce type).');
        }
        $name = preg_replace('/[^\w.\- ()À-ÿ]+/u', '_', basename((string) $file['name'])) ?: ('fichier.' . (self::EXT[$mime] ?? 'bin'));
        return ['mime' => $mime, 'type' => self::SEND_TYPES[$mime][0], 'name' => mb_substr($name, 0, 150), 'content' => (string) file_get_contents((string) $file['tmp_name'])];
    }

    /** Télécharge les médias reçus en attente (après la réponse au webhook, puis par la tâche planifiée). */
    public static function downloadPending(int $limit = 10): string
    {
        $db = Database::instance();
        $rows = $db->fetchAll("SELECT a.*, v.account_id FROM wa_attachments a JOIN wa_messages m ON m.id = a.message_id JOIN wa_conversations v ON v.id = m.conversation_id
                                WHERE a.download_status = 'pending' AND a.attempts < 5 AND a.media_id IS NOT NULL ORDER BY a.id LIMIT " . max(1, $limit));
        $ok = 0;
        foreach ($rows as $a) {
            $ok += self::download($a) ? 1 : 0;
        }
        return $ok . '/' . count($rows) . ' média(s)';
    }

    public static function download(array $a): bool
    {
        $db = Database::instance();
        $acc = WaAccounts::find((int) $a['account_id']);
        $db->query('UPDATE wa_attachments SET attempts = attempts + 1 WHERE id = ?', [$a['id']]);
        try {
            if (!$acc) {
                throw new WaException('Compte supprimé.', 'config');
            }
            $api = WaAccounts::api($acc);
            $info = $api->mediaInfo((string) $a['media_id']);
            $maxBytes = 100 * 1024 * 1024;
            $content = $api->download($info['url'], $maxBytes);
            if ($info['sha256'] !== '' && !hash_equals(strtolower($info['sha256']), hash('sha256', $content))) {
                throw new WaException('Empreinte du média incorrecte.', 'integrity');
            }
            $mime = $info['mime_type'] ?: (string) $a['mime_type'];
            $mime = trim(explode(';', $mime)[0]);
            $rel = self::store($content, $mime);
            $db->update('wa_attachments', ['path' => $rel, 'mime_type' => mb_substr($mime, 0, 100), 'file_size' => strlen($content),
                'sha256' => hash('sha256', $content), 'download_status' => 'done', 'error' => null], 'id = :id', ['id' => $a['id']]);
            return true;
        } catch (\Throwable $e) {
            $final = (int) $a['attempts'] + 1 >= 5 || ($e instanceof WaException && !$e->retryable());
            $db->update('wa_attachments', ['download_status' => $final ? 'failed' : 'pending', 'error' => mb_substr($e->getMessage(), 0, 255)], 'id = :id', ['id' => $a['id']]);
            Logger::warning('Média WhatsApp ' . $a['id'] . ' non téléchargé : ' . $e->getMessage());
            return false;
        }
    }
}
