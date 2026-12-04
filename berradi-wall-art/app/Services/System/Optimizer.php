<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Core\Database;
use App\Services\ActivityLogger;
use App\Services\ImageUploadService;
use App\Services\SettingsService;

/**
 * Système → Optimisation: site speed and catalogue quality checks with one-click fixes
 * (image compression, caches, database, clean-up, missing image descriptions and Google descriptions).
 * Every action only touches public files and catalogue data; customer photos are never read here.
 */
final class Optimizer
{
    /** Public upload folders whose images may be compressed. */
    public const IMAGE_DIRS = ['products', 'categories', 'collections', 'banners', 'gallery', 'pages', 'popups', 'logos', 'settings'];
    public const HEAVY_BYTES = 350 * 1024;

    /**
     * Server & speed checks.
     *
     * @return list<array{key:string,state:string,detail:string}>
     */
    public static function serverChecks(): array
    {
        $c = [];
        $add = function (string $key, string $state, string $detail = '') use (&$c): void {
            $c[] = ['key' => $key, 'state' => $state, 'detail' => $detail];
        };
        $add('php', version_compare(PHP_VERSION, '8.2.0', '>=') ? 'ok' : 'fail', PHP_VERSION);
        $opcache = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $add('opcache', is_array($opcache) && !empty($opcache['opcache_enabled']) ? 'ok' : 'warn');
        $gd = extension_loaded('gd') ? gd_info() : [];
        $add('gd', extension_loaded('gd') ? 'ok' : 'fail');
        $add('webp', !empty($gd['WebP Support']) ? 'ok' : 'warn');
        $add('intl', extension_loaded('intl') ? 'ok' : 'warn');
        $add('debug', (bool) config('app.debug') ? 'fail' : 'ok');
        $add('https', str_starts_with((string) config('app.url', ''), 'https://') ? 'ok' : 'warn', (string) config('app.url', ''));
        $pending = 0;
        try {
            $pending = count((new \App\Core\Migrator(Database::instance(), base_path('database/migrations')))->pending());
        } catch (\Throwable) {
            $pending = 0;
        }
        $add('migrations', $pending === 0 ? 'ok' : 'fail', (string) $pending);
        $backups = BackupService::list();
        $last = $backups[0]['time'] ?? null;
        $age = $last !== null ? (int) floor((time() - (int) $last) / 86400) : null;
        $add('backup', $age !== null && $age <= 7 ? 'ok' : 'warn', $age === null ? '' : (string) $age);
        $writable = is_writable(storage_path('cache')) && is_writable(public_path('uploads'));
        $add('writable', $writable ? 'ok' : 'fail');
        $add('memory', self::bytes((string) ini_get('memory_limit')) >= 128 * 1024 * 1024 || (string) ini_get('memory_limit') === '-1' ? 'ok' : 'warn', (string) ini_get('memory_limit'));
        $add('upload_size', self::bytes((string) ini_get('upload_max_filesize')) >= 8 * 1024 * 1024 ? 'ok' : 'warn', (string) ini_get('upload_max_filesize'));
        return $c;
    }

    /**
     * Catalogue quality (what Google and customers see).
     *
     * @return list<array{key:string,count:int,total:int,fix:?string,link:?string}>
     */
    public static function catalogueChecks(): array
    {
        $db = Database::instance();
        $active = "is_active = 1 AND deleted_at IS NULL";
        $total = (int) $db->value("SELECT COUNT(*) FROM products WHERE {$active}");
        $q = fn (string $sql) => (int) $db->value($sql);
        $imgTotal = $q("SELECT COUNT(*) FROM product_images i JOIN products p ON p.id = i.product_id WHERE p.{$active}");
        $out = [
            ['key' => 'no_image', 'count' => $q("SELECT COUNT(*) FROM products p WHERE {$active} AND (main_image IS NULL OR main_image = '') AND NOT EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id)"), 'total' => $total, 'fix' => null, 'link' => 'admin.products.index'],
            ['key' => 'one_image', 'count' => $q("SELECT COUNT(*) FROM products p WHERE {$active} AND (SELECT COUNT(*) FROM product_images i WHERE i.product_id = p.id) < 2"), 'total' => $total, 'fix' => null, 'link' => 'admin.products.index'],
            ['key' => 'short_description', 'count' => $q("SELECT COUNT(*) FROM products WHERE {$active} AND CHAR_LENGTH(COALESCE(description, '')) < 80"), 'total' => $total, 'fix' => null, 'link' => 'admin.products.index'],
            ['key' => 'no_seo', 'count' => $q("SELECT COUNT(*) FROM products WHERE {$active} AND (seo_description IS NULL OR seo_description = '')"), 'total' => $total, 'fix' => 'fill_seo', 'link' => null],
            ['key' => 'no_alt', 'count' => $q("SELECT COUNT(*) FROM product_images i JOIN products p ON p.id = i.product_id WHERE p.{$active} AND (i.alt IS NULL OR i.alt = '')"), 'total' => $imgTotal, 'fix' => 'fill_alt', 'link' => null],
            ['key' => 'no_category', 'count' => $q("SELECT COUNT(*) FROM products WHERE {$active} AND category_id IS NULL"), 'total' => $total, 'fix' => null, 'link' => 'admin.products.index'],
            ['key' => 'no_arabic', 'count' => $q("SELECT COUNT(*) FROM products p WHERE p.{$active} AND NOT EXISTS (SELECT 1 FROM translations t WHERE t.entity_type = 'product' AND t.entity_id = p.id AND t.locale = 'ar' AND t.field = 'title' AND t.value <> '')"), 'total' => $total, 'fix' => null, 'link' => 'admin.products.index'],
            ['key' => 'category_image', 'count' => $q("SELECT COUNT(*) FROM categories WHERE is_active = 1 AND (image IS NULL OR image = '')"), 'total' => $q('SELECT COUNT(*) FROM categories WHERE is_active = 1'), 'fix' => null, 'link' => 'admin.categories.index'],
        ];
        [$heavy, $bytes] = self::heavyImages(5000);
        $out[] = ['key' => 'heavy_images', 'count' => count($heavy), 'total' => $bytes, 'fix' => 'optimize_images', 'link' => null];
        return $out;
    }

    /** @return array{0:list<string>,1:int} heavy public images and their total size */
    public static function heavyImages(int $max = 500): array
    {
        $list = [];
        $bytes = 0;
        foreach (self::IMAGE_DIRS as $dir) {
            $root = public_path('uploads/' . $dir);
            if (!is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (count($list) >= $max) {
                    break 2;
                }
                if ($f->isFile() && preg_match('/\.(jpe?g|png|webp)$/i', $f->getFilename()) && $f->getSize() > self::HEAVY_BYTES) {
                    $list[] = $f->getPathname();
                    $bytes += $f->getSize();
                }
            }
        }
        return [$list, $bytes];
    }

    /** Overall score (0–100) from the two check lists. */
    public static function score(array $server, array $catalogue): int
    {
        $points = 0;
        $max = 0;
        foreach ($server as $c) {
            $max += 2;
            $points += $c['state'] === 'ok' ? 2 : ($c['state'] === 'warn' ? 1 : 0);
        }
        foreach ($catalogue as $c) {
            $max += 2;
            $ratio = $c['key'] === 'heavy_images' ? ($c['count'] === 0 ? 0 : min(1, $c['count'] / 20)) : ($c['total'] > 0 ? $c['count'] / $c['total'] : 0);
            $points += $ratio === 0 ? 2 : ($ratio <= .25 ? 1 : 0);
        }
        return $max > 0 ? (int) round($points * 100 / $max) : 100;
    }

    // ------------------------------------------------------------------ actions

    /**
     * Compress heavy public images in place (max 1800 px, JPEG / WebP quality 82). A file is replaced only when
     * the new one is smaller. Works in batches so it never times out on shared hosting.
     *
     * @return array{files:int,saved:int,left:int}
     */
    public static function optimizeImages(int $batch = 40, int $seconds = 20): array
    {
        $start = microtime(true);
        [$heavy] = self::heavyImages(5000);
        $logFile = storage_path('cache/optimized-images.json');
        $seen = is_file($logFile) ? (array) json_decode((string) file_get_contents($logFile), true) : [];
        // files already processed (and not changed since) that could not get any smaller
        $heavy = array_values(array_filter($heavy, fn ($p) => ($seen[$p] ?? null) !== @filemtime($p)));
        $done = 0;
        $saved = 0;
        foreach ($heavy as $path) {
            if ($done >= $batch || microtime(true) - $start > $seconds) {
                break;
            }
            $real = realpath($path);
            $uploads = realpath(public_path('uploads'));
            if ($real === false || $uploads === false || !str_starts_with($real, $uploads . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $mime = (string) (getimagesize($real)['mime'] ?? '');
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }
            $before = (int) filesize($real);
            $tmp = $real . '.opt';
            $ok = ImageUploadService::reencode($real, $tmp, $mime, 1800, 82);
            clearstatcache(true, $tmp);
            if ($ok && is_file($tmp) && filesize($tmp) > 0 && filesize($tmp) < $before) {
                $saved += $before - (int) filesize($tmp);
                rename($tmp, $real);
            } elseif (is_file($tmp)) {
                unlink($tmp);
            }
            clearstatcache(true, $real);
            $seen[$path] = @filemtime($real); // processed: not tried again unless the file changes
            $done++;
        }
        @file_put_contents($logFile, (string) json_encode($seen));
        $left = array_filter(self::heavyImages(5000)[0], fn ($p) => ($seen[$p] ?? null) !== @filemtime($p));
        ActivityLogger::log('optimize.images', null, null, $done . ' / ' . $saved);
        return ['files' => $done, 'saved' => $saved, 'left' => max(0, count($left) - 0)];
    }

    /**
     * v2.3 create the WebP copies of the catalogue images (in batches, so shared hosting time limits are respected)
     * and turn on their use.
     *
     * @return array{files:int,left:int}
     */
    public static function makeWebp(int $batch = 60, int $seconds = 20): array
    {
        if (!function_exists('imagewebp')) {
            throw new \RuntimeException(__('admin2.webp_unsupported'));
        }
        $start = microtime(true);
        $root = realpath(public_path('uploads'));
        $todo = [];
        if ($root !== false) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $p = $f->getPathname();
                if ($f->isFile() && preg_match('/\.(jpe?g|png)$/i', $p) && !is_file($p . '.webp') && !is_file($p . '.nowebp')) {
                    $todo[] = $p;
                }
            }
        }
        $done = 0;
        foreach ($todo as $p) {
            if ($done >= $batch || microtime(true) - $start > $seconds) {
                break;
            }
            if (!ImageUploadService::webpCopy($p)) {
                @touch($p . '.nowebp'); // no gain for this file: not tried again
            }
            $done++;
        }
        SettingsService::set('images_webp', '1', 'performance', 'bool');
        ActivityLogger::log('optimize.webp', null, null, (string) $done);
        return ['files' => $done, 'left' => max(0, count($todo) - $done)];
    }

    /** Empty the caches (settings, menus, sitemap, compiled files). @return int files removed */
    public static function clearCaches(): int
    {
        $n = 0;
        foreach (glob(storage_path('cache') . '/*.cache') ?: [] as $f) {
            if (is_file($f) && unlink($f)) {
                $n++;
            }
        }
        \App\Services\SettingsService::flush();
        \App\Services\Seo\SitemapService::forget();
        \App\Services\Catalog\Navigation::forget();
        \App\Services\PageBuilder\Pages::forget();
        \App\Services\Theme::forget();
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        ActivityLogger::log('optimize.cache', null, null, (string) $n);
        return $n;
    }

    /** OPTIMIZE / ANALYZE every table of the shop. @return int tables processed */
    public static function optimizeDatabase(): int
    {
        $db = Database::instance();
        $n = 0;
        foreach ($db->fetchAll('SHOW TABLES') as $row) {
            $table = (string) array_values($row)[0];
            if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                continue;
            }
            try {
                $db->fetchAll('OPTIMIZE TABLE `' . $table . '`');
                $n++;
            } catch (\PDOException) {
                // some hosts forbid OPTIMIZE: ignore that table
            }
        }
        ActivityLogger::log('optimize.database', null, null, (string) $n);
        return $n;
    }

    /** Image descriptions (alt) from the product name — good for Google Images and screen readers. */
    public static function fillAlt(): int
    {
        $n = Database::instance()->query(
            "UPDATE product_images i JOIN products p ON p.id = i.product_id SET i.alt = LEFT(p.title, 191) WHERE i.alt IS NULL OR i.alt = ''"
        )->rowCount();
        ActivityLogger::log('optimize.alt', null, null, (string) $n);
        return $n;
    }

    /** Google descriptions from the short description (or the start of the description). */
    public static function fillSeo(): int
    {
        $db = Database::instance();
        $n = 0;
        foreach ($db->fetchAll("SELECT id, short_description, description FROM products WHERE deleted_at IS NULL AND (seo_description IS NULL OR seo_description = '')") as $p) {
            $src = trim(preg_replace('/\s+/u', ' ', (string) ($p['short_description'] ?: $p['description'])) ?? '');
            if ($src === '') {
                continue;
            }
            $db->update('products', ['seo_description' => \App\Helpers\Str::limit($src, 155)], ['id' => (int) $p['id']]);
            $n++;
        }
        \App\Services\Seo\SitemapService::forget();
        ActivityLogger::log('optimize.seo', null, null, (string) $n);
        return $n;
    }

    /** Clean-up with the shop's retention rules (old carts, logs, read alerts, old backups). @return array<string,int> */
    public static function cleanup(): array
    {
        $out = RetentionService::run();
        $out['login_attempts'] = Database::instance()->query('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 30 DAY')->rowCount();
        return $out;
    }

    public static function bytes(string $v): int
    {
        $v = trim($v);
        if ($v === '' || $v === '-1') {
            return PHP_INT_MAX;
        }
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }
}
