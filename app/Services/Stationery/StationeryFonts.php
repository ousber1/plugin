<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Services\BonDesigner\Pdf\TtfFont;

/**
 * Polices personnalisées (TrueType). Stockées hors du web, servies au studio par l'application,
 * incorporées en sous-ensemble dans les PDF. Une police sans glyphes arabes retombe sur DejaVu Sans pour l'arabe.
 */
final class StationeryFonts
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public static function dir(): string
    {
        $d = BASE_PATH . '/storage/stationery' . (defined('HOC_TESTING') ? '/tests' : '') . '/fonts';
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

    public static function all(): array
    {
        try {
            return Database::instance()->fetchAll('SELECT * FROM stationery_fonts ORDER BY name');
        } catch (\Throwable) {
            return [];
        }
    }

    public static function path(array $f): string
    {
        return self::dir() . '/' . basename((string) $f['file_name']);
    }

    public static function find(int $id): ?array
    {
        return Database::instance()->fetch('SELECT * FROM stationery_fonts WHERE id = ?', [$id]);
    }

    /** Ajoute une police (contrôle de la signature TrueType et de la lisibilité des tables). */
    public static function store(string $tmp, int $size, string $name): int
    {
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new \DomainException(t('st.err.font_size'));
        }
        $sig = (string) file_get_contents($tmp, false, null, 0, 4);
        if (!in_array($sig, ["\x00\x01\x00\x00", 'true'], true)) {
            throw new \DomainException(t('st.err.font_type'));
        }
        $file = bin2hex(random_bytes(16)) . '.ttf';
        $dest = self::dir() . '/' . $file;
        if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : copy($tmp, $dest))) {
            throw new \RuntimeException(t('st.err.save_failed'));
        }
        try {
            $font = TtfFont::load($dest);
            $ar = $font->has(0x0627) && $font->has(0x0644);
            if (!$font->has(0x0041)) {
                throw new \DomainException(t('st.err.font_type'));
            }
        } catch (\Throwable $e) {
            @unlink($dest);
            throw $e instanceof \DomainException ? $e : new \DomainException(t('st.err.font_type'));
        }
        $name = mb_substr(trim($name), 0, 100) ?: 'Police';
        $id = (int) Database::instance()->insert('stationery_fonts', ['name' => $name, 'file_name' => $file, 'supports_ar' => $ar ? 1 : 0, 'created_by' => Auth::id()]);
        AuditLog::log('create', 'stationery', 'stationery_font', $id, 'Police ajoutée : ' . $name);
        return $id;
    }

    public static function delete(int $id): void
    {
        $f = self::find($id) ?? throw new \DomainException(t('st.err.not_found'));
        Database::instance()->query('DELETE FROM stationery_fonts WHERE id = ?', [$id]);
        @unlink(self::path($f));
        AuditLog::log('delete', 'stationery', 'stationery_font', $id, 'Police supprimée : ' . $f['name']);
    }
}
