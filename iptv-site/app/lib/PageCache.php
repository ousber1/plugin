<?php
declare(strict_types=1);

namespace App;

/**
 * Full-page cache for public pages viewed by signed-out visitors.
 * - Never caches signed-in users, pages with forms (CSRF token), flash messages, the admin or
 *   customer areas, checkout, or URLs with query strings other than campaign tags.
 * - Visitor analytics still run on every cache hit: the per-view beacon is re-inserted.
 * - Cleared automatically after any change made in the admin area.
 */
final class PageCache
{
    private const SKIP = ['/admin', '/account', '/checkout', '/order', '/login', '/register', '/forgot', '/reset', '/logout', '/a/', '/webhook', '/btcpay-connect', '/install', '/sw.js', '/offline'];
    private const BEACON_RE = '#<!--bcn-->.*?<!--/bcn-->#s';

    public static function enabled(): bool
    {
        return setting('cache_on', '0') === '1';
    }

    private static function dir(): string
    {
        return APP_ROOT . '/storage/cache/pages';
    }

    /** Cache key, or null when this request must not use the cache. */
    public static function key(string $path): ?string
    {
        if (!self::enabled() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || Auth::user() || !empty($_SESSION['flash'])) {
            return null;
        }
        foreach (self::SKIP as $p) {
            if ($path === rtrim($p, '/') || str_starts_with($path, rtrim($p, '/') . '/')) {
                return null;
            }
        }
        foreach (preg_split('/\r?\n/', (string) setting('cache_exclude', '')) as $x) {
            $x = trim($x);
            if ($x !== '' && ($path === $x || (str_ends_with($x, '*') && str_starts_with($path, rtrim($x, '*'))))) {
                return null;
            }
        }
        foreach (array_keys($_GET) as $q) {
            if (!preg_match('/^(utm_[a-z]+|gclid|fbclid|msclkid)$/', (string) $q)) {
                return null;
            }
        }
        return sha1((string) ($_SERVER['HTTP_HOST'] ?? '') . '|' . $path);
    }

    /** Serve a fresh cached copy. Returns true when the response was sent. */
    public static function serve(string $path): bool
    {
        $key = self::key($path);
        if ($key === null) {
            return false;
        }
        $file = self::dir() . '/' . $key . '.html';
        $ttl  = max(60, (int) setting('cache_ttl', '3600'));
        if (!is_file($file) || filemtime($file) < time() - $ttl) {
            return false;
        }
        $raw = (string) file_get_contents($file);
        $nl  = strpos($raw, "\n");
        $meta = json_decode(substr($raw, 0, (int) $nl), true) ?: [];
        $html = substr($raw, (int) $nl + 1);
        Seo::set((string) ($meta['title'] ?? ''), '');
        Analytics::track();
        $beacon = View::partial('partials/beacon', []); // Emits its own <!--bcn--> markers.
        $html   = str_replace('<!--bcn--><!--/bcn-->', $beacon, $html);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Page-Cache: HIT');
        echo $html;
        return true;
    }

    /** Store a rendered page if it is safe to share between visitors. */
    public static function store(string $path, string $html): void
    {
        $key = self::key($path);
        if ($key === null || http_response_code() !== 200 || str_contains($html, 'name="_csrf"') || !str_contains($html, '</html>')) {
            return;
        }
        foreach (headers_list() as $h) {
            if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) {
                return;
            }
        }
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0775, true);
        }
        if (count(glob(self::dir() . '/*.html') ?: []) > 2000) {
            self::clear();
        }
        $html = (string) preg_replace(self::BEACON_RE, '<!--bcn--><!--/bcn-->', $html);
        @file_put_contents(self::dir() . '/' . $key . '.html', json_encode(['title' => Seo::title(), 'path' => $path, 't' => time()]) . "\n" . $html, LOCK_EX);
        header('X-Page-Cache: MISS');
    }

    public static function clear(): int
    {
        $n = 0;
        foreach (glob(self::dir() . '/*.html') ?: [] as $f) {
            $n += (int) @unlink($f);
        }
        return $n;
    }

    /** @return array{files:int, bytes:int} */
    public static function stats(): array
    {
        $files = glob(self::dir() . '/*.html') ?: [];
        return ['files' => count($files), 'bytes' => array_sum(array_map('filesize', $files))];
    }
}
