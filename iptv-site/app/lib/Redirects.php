<?php
declare(strict_types=1);

namespace App;

/**
 * Redirect manager (301/302/307/410/451) and 404 monitor.
 * Rules never apply to the admin area, the customer area, sign-in pages or payment callbacks,
 * so a bad rule cannot lock you out.
 */
final class Redirects
{
    public const CODES = [301 => '301 Moved permanently', 302 => '302 Found (temporary)', 307 => '307 Temporary redirect', 410 => '410 Gone (deleted)', 451 => '451 Unavailable for legal reasons'];

    private const PROTECTED = ['/admin', '/account', '/login', '/register', '/forgot', '/reset', '/logout', '/checkout', '/order', '/a/', '/webhook', '/btcpay-connect', '/install', '/cron.php'];

    public static function isProtected(string $path): bool
    {
        foreach (self::PROTECTED as $p) {
            if ($path === rtrim($p, '/') || str_starts_with($path, rtrim($p, '/') . '/')) {
                return true;
            }
        }
        return false;
    }

    /** "/Old-Page/?x" → "/Old-Page". Paths are compared case-sensitively, like the router. */
    public static function normalise(string $p): string
    {
        $p = trim($p);
        if (preg_match('#^https?://#i', $p)) {
            $p = (string) parse_url($p, PHP_URL_PATH);
            $b = base_path();
            if ($b !== '' && str_starts_with($p, $b)) {
                $p = substr($p, strlen($b));
            }
        }
        $p = (string) strtok($p, '?#');
        return '/' . trim($p, '/');
    }

    /** Matching rule for a path: [rule row, resolved target] or null. */
    public static function find(string $path): ?array
    {
        if (self::isProtected($path)) {
            return null;
        }
        try {
            $rule = DB::one('SELECT * FROM redirects WHERE active = 1 AND is_regex = 0 AND source = ? LIMIT 1', [$path]);
            if ($rule) {
                return [$rule, (string) $rule['target']];
            }
            foreach (DB::all('SELECT * FROM redirects WHERE active = 1 AND is_regex = 1 ORDER BY id LIMIT 200') as $r) {
                if (@preg_match('~' . str_replace('~', '\~', $r['source']) . '~', $path, $m) === 1) {
                    return [$r, (string) preg_replace_callback('/\$(\d)/', static fn($x) => $m[(int) $x[1]] ?? '', (string) $r['target'])];
                }
            }
        } catch (\Throwable $e) {
            // Table missing during an upgrade.
        }
        return null;
    }

    /** Called by the router for GET/HEAD before routing. Sends the redirect and exits when a rule matches. */
    public static function handle(string $path): void
    {
        $hit = self::find($path);
        if (!$hit) {
            return;
        }
        [$rule, $target] = $hit;
        DB::q('UPDATE redirects SET hits = hits + 1, last_hit = ? WHERE id = ?', [now(), $rule['id']]);
        $code = (int) $rule['code'];
        if ($code === 410 || $code === 451) {
            http_response_code($code);
            Seo::noindex($code === 410 ? 'This page was removed' : 'Unavailable');
            View::render('pages/404', ['gone' => $code]);
            exit;
        }
        $dest = self::targetUrl((string) $target);
        if ($dest === '' || self::normalise($dest) === $path && !preg_match('#^https?://#i', (string) $target)) {
            return; // Empty or self-redirect: ignore instead of looping.
        }
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        if ($qs !== '' && !str_contains($dest, '?')) {
            $dest .= '?' . $qs;
        }
        header('Cache-Control: no-cache');
        header('Location: ' . $dest, true, in_array($code, [301, 302, 307], true) ? $code : 301);
        exit;
    }

    /** "/new-page" → site URL, absolute http(s) URL kept, anything else rejected. */
    public static function targetUrl(string $t): string
    {
        $t = trim($t);
        if ($t === '') {
            return '';
        }
        if (preg_match('#^https?://[^\s<>"]+$#i', $t)) {
            return $t;
        }
        if (str_starts_with($t, '/') && !str_starts_with($t, '//')) {
            return url(ltrim($t, '/'));
        }
        return '';
    }

    /** Record a 404 (deduplicated per path, capped table size). */
    public static function log404(string $path): void
    {
        if (setting('log_404', '1') !== '1' || self::isProtected($path) || preg_match('#\.(php|env|git|sql|bak|zip|ini|asp)#i', $path) || in_array($path, ['/manifest.webmanifest', '/BingSiteAuth.xml', '/sw.js'], true)) {
            return;
        }
        try {
            $ua  = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
            $bot = (int) (bool) preg_match('/bot|crawl|spider|slurp|curl|wget|python|scan/i', $ua);
            $ref = mb_substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 255);
            if ((int) DB::val('SELECT COUNT(*) FROM not_found') >= 5000 && !DB::val('SELECT id FROM not_found WHERE path = ?', [$path])) {
                return;
            }
            DB::q('INSERT INTO not_found (path, hits, referrer, is_bot, first_seen, last_seen) VALUES (?, 1, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = IF(VALUES(referrer) <> "", VALUES(referrer), referrer), is_bot = LEAST(is_bot, VALUES(is_bot))',
                [mb_substr($path, 0, 255), $ref, $bot, now(), now()]);
        } catch (\Throwable $e) {
            // Never break the 404 page.
        }
    }

    /** Validate and save a rule. Returns an error message or ''. */
    public static function save(int $id, string $source, string $target, int $code, bool $regex, bool $active, string $note): string
    {
        $code = array_key_exists($code, self::CODES) ? $code : 301;
        $src  = $regex ? trim($source) : self::normalise($source);
        if ($src === '' || $src === '/' && !$regex) {
            return 'Enter the old address to redirect from.';
        }
        if ($regex && @preg_match('~' . str_replace('~', '\~', $src) . '~', '') === false) {
            return 'That pattern is not a valid regular expression.';
        }
        if (!$regex && self::isProtected($src)) {
            return 'Admin, account, sign-in and payment addresses cannot be redirected.';
        }
        if ($code < 400) {
            if (self::targetUrl($target) === '') {
                return 'The new address must start with / (a page on this site) or https://.';
            }
            if (!$regex && !preg_match('#^https?://#i', trim($target)) && self::normalise($target) === $src) {
                return 'A page cannot redirect to itself.';
            }
        } else {
            $target = '';
        }
        $row = ['source' => mb_substr($src, 0, 255), 'target' => mb_substr(trim($target), 0, 255), 'code' => $code, 'is_regex' => (int) $regex, 'active' => (int) $active, 'note' => mb_substr($note, 0, 190)];
        $dup = DB::val('SELECT id FROM redirects WHERE source = ? AND id <> ?', [$row['source'], $id]);
        if ($dup) {
            return 'A rule for that address already exists.';
        }
        if ($id) {
            DB::update('redirects', $row, 'id = ?', [$id]);
        } else {
            DB::insert('redirects', $row + ['created_at' => now()]);
        }
        if (!$regex) {
            DB::q('DELETE FROM not_found WHERE path = ?', [$row['source']]);
        }
        return '';
    }
}
