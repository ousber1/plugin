<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Core\Auth;
use App\Core\Database;

/**
 * Logos et documents du module QR.
 *  - Logos : PNG / JPEG / WEBP uniquement (pas de SVG : il peut contenir du script). L'image est
 *    décodée puis ré-encodée en PNG par GD : tout contenu caché dans le fichier d'origine est éliminé.
 *  - Documents : PDF uniquement (signature %PDF vérifiée), servis par un lien public non devinable.
 * Fichiers rangés hors du dossier public (storage/uploads/qr), noms aléatoires, chemins jamais exposés.
 */
final class QrAssets
{
    private const DIR = '/storage/uploads/';

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function get(int $id): ?array
    {
        return $id > 0 ? self::db()->fetch('SELECT * FROM qr_code_assets WHERE id = ? AND deleted_at IS NULL', [$id]) : null;
    }

    public static function byToken(string $token): ?array
    {
        return preg_match('/^[a-f0-9]{32}$/', $token)
            ? self::db()->fetch("SELECT * FROM qr_code_assets WHERE public_token = ? AND kind = 'document' AND deleted_at IS NULL", [$token]) : null;
    }

    public static function path(?array $a): ?string
    {
        if (!$a) {
            return null;
        }
        $p = BASE_PATH . self::DIR . $a['stored_name'];
        return is_file($p) ? $p : null;
    }

    public static function logos(?int $customerId = null): array
    {
        return self::db()->fetchAll("SELECT a.*, c.full_name AS customer_name FROM qr_code_assets a LEFT JOIN customers c ON c.id = a.customer_id
            WHERE a.kind = 'logo' AND a.deleted_at IS NULL" . ($customerId ? ' AND (a.customer_id = ' . (int) $customerId . ' OR a.customer_id IS NULL)' : '') . ' ORDER BY a.id DESC LIMIT 200');
    }

    public static function documents(): array
    {
        return self::db()->fetchAll("SELECT a.*, c.full_name AS customer_name FROM qr_code_assets a LEFT JOIN customers c ON c.id = a.customer_id
            WHERE a.kind = 'document' AND a.deleted_at IS NULL ORDER BY a.id DESC LIMIT 200");
    }

    /** @param array $file entrée de $_FILES */
    public static function uploadLogo(array $file, ?int $customerId): int
    {
        $tmp = self::check($file, (int) QrSettings::num('logo_max_kb'));
        $info = @getimagesize($tmp);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new \DomainException(t('qr.err.logo_type'));
        }
        if ($info[0] < 32 || $info[1] < 32 || $info[0] * $info[1] > 25_000_000) {
            throw new \DomainException(t('qr.err.logo_dims'));
        }
        $src = @imagecreatefromstring((string) file_get_contents($tmp));
        if (!$src) {
            throw new \DomainException(t('qr.err.logo_type'));
        }
        // Ré-encodage PNG, côté max 1200 px, transparence conservée
        $w = imagesx($src);
        $h = imagesy($src);
        $k = min(1.0, 1200 / max($w, $h));
        $dw = max(1, (int) round($w * $k));
        $dh = max(1, (int) round($h * $k));
        $dst = imagecreatetruecolor($dw, $dh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefilledrectangle($dst, 0, 0, $dw - 1, $dh - 1, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $w, $h);
        ob_start();
        imagepng($dst, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);
        return self::store('logo', $png, (string) ($file['name'] ?? 'logo.png'), 'image/png', $customerId, $dw, $dh, null);
    }

    public static function uploadDocument(array $file, ?int $customerId): int
    {
        $tmp = self::check($file, (int) QrSettings::num('document_max_kb'));
        $head = (string) file_get_contents($tmp, false, null, 0, 5);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if ($head !== '%PDF-' || $mime !== 'application/pdf' || strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'pdf') {
            throw new \DomainException(t('qr.err.document_type'));
        }
        return self::store('document', (string) file_get_contents($tmp), (string) $file['name'], 'application/pdf', $customerId, null, null, bin2hex(random_bytes(16)));
    }

    private static function check(array $file, int $maxKb): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            throw new \DomainException(t('qr.err.upload'));
        }
        $tmp = (string) $file['tmp_name'];
        if (!is_uploaded_file($tmp) && !defined('HOC_TESTING')) {
            throw new \DomainException(t('qr.err.upload'));
        }
        $size = (int) ($file['size'] ?? filesize($tmp));
        if ($size <= 0 || $size > $maxKb * 1024) {
            throw new \DomainException(t('qr.err.file_size', ['kb' => $maxKb]));
        }
        return $tmp;
    }

    /** Enregistre un contenu déjà validé (utilisé aussi par les tests et les modèles système). */
    public static function store(string $kind, string $content, string $original, string $mime, ?int $customerId, ?int $w, ?int $h, ?string $token): int
    {
        $folder = 'qr/' . $kind . 's/' . date('Y/m');
        $dir = BASE_PATH . self::DIR . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Dossier de stockage QR non accessible en écriture.');
        }
        $name = bin2hex(random_bytes(16)) . ($kind === 'logo' ? '.png' : '.pdf');
        file_put_contents($dir . '/' . $name, $content);
        $clean = mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]+/u', '_', basename($original)) ?: 'fichier', 0, 200);
        $id = self::db()->insert('qr_code_assets', ['kind' => $kind, 'customer_id' => $customerId ?: null, 'original_name' => $clean,
            'stored_name' => $folder . '/' . $name, 'mime_type' => $mime, 'file_size' => strlen($content), 'width_px' => $w, 'height_px' => $h,
            'sha256' => hash('sha256', $content), 'public_token' => $token, 'created_by' => Auth::id()]);
        QrLog::log('asset_' . $kind, ($kind === 'logo' ? 'Logo' : 'Document') . ' ajouté : ' . $clean);
        return $id;
    }

    public static function delete(int $id): void
    {
        $used = (int) self::db()->fetchColumn('SELECT COUNT(*) FROM qr_codes WHERE logo_asset_id = ? AND status <> \'archived\'', [$id]);
        if ($used > 0) {
            throw new \DomainException(t('qr.err.asset_used', ['n' => $used]));
        }
        self::db()->update('qr_code_assets', ['deleted_at' => date('Y-m-d H:i:s'), 'public_token' => null], 'id = :id', ['id' => $id]);
        QrLog::log('asset_delete', 'Fichier QR retiré #' . $id);
    }
}
