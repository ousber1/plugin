<?php
declare(strict_types=1);

namespace App\Services\BonDesigner;

/**
 * Images des modèles (logos secondaires, cachets, pictogrammes…) : stockage privé
 * storage/bon_designer/assets/<32 hex>.(png|jpg|webp), servies par l'application après contrôle des droits.
 */
final class BonAssets
{
    public const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    public const MAX_BYTES = 5 * 1024 * 1024;

    public static function dir(): string
    {
        $d = BASE_PATH . '/storage/bon_designer' . (defined('HOC_TESTING') ? '/tests' : '') . '/assets';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        $root = dirname($d);
        if (!is_file($root . '/.htaccess')) {
            @file_put_contents($root . '/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($root . '/index.html', '');
        }
        return $d;
    }

    /** "asset:<nom>" → chemin absolu, ou null si le nom est invalide / absent. */
    public static function path(string $src): ?string
    {
        if (!preg_match('/^asset:([a-f0-9]{32}\.(?:png|jpg|webp))$/', $src, $m)) {
            return null;
        }
        $p = self::dir() . '/' . $m[1];
        return is_file($p) ? $p : null;
    }

    /** Enregistre une image envoyée (contrôle du contenu réel). Retourne "asset:<nom>". */
    public static function store(string $tmp, int $size): string
    {
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new \DomainException('Image trop lourde (5 Mo maximum).');
        }
        $info = @getimagesize($tmp);
        $mime = $info['mime'] ?? '';
        if (!isset(self::TYPES[$mime]) || ($info[0] ?? 0) < 1 || ($info[0] * $info[1]) > 40_000_000) {
            throw new \DomainException('Image refusée : formats acceptés PNG, JPG ou WEBP.');
        }
        $head = (string) file_get_contents($tmp, false, null, 0, 256);
        if (str_contains($head, '<?php') || str_contains($head, '<script')) {
            throw new \DomainException('Fichier refusé.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        $dest = self::dir() . '/' . $name;
        if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : copy($tmp, $dest))) {
            throw new \RuntimeException('Impossible d\'enregistrer l\'image.');
        }
        @chmod($dest, 0644);
        return 'asset:' . $name;
    }

    /** Image encodée en base64 (export de modèle) → asset. */
    public static function fromData(string $dataUri): ?string
    {
        if (!preg_match('#^data:(image/(?:png|jpeg|webp));base64,([A-Za-z0-9+/=]+)$#', $dataUri, $m)) {
            return null;
        }
        $bin = base64_decode($m[2], true);
        if ($bin === false || strlen($bin) > self::MAX_BYTES) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'bon');
        file_put_contents($tmp, $bin);
        try {
            return self::store($tmp, strlen($bin));
        } catch (\Throwable) {
            return null;
        } finally {
            @unlink($tmp);
        }
    }

    public static function dataUri(string $src): ?string
    {
        $p = self::path($src);
        if (!$p) {
            return null;
        }
        $mime = array_search(pathinfo($p, PATHINFO_EXTENSION), self::TYPES, true) ?: 'image/png';
        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($p));
    }
}
