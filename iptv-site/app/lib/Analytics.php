<?php
declare(strict_types=1);

namespace App;

/**
 * First-party visitor analytics, stored in your own database (no third-party service).
 * - Visitor id: random first-party cookie (no personal data), or a daily-rotating hash when cookies are off.
 * - Sessions end after 30 minutes without a page view.
 * - Admins, bots, link-preview/prefetch requests, excluded IPs and (optionally) Do-Not-Track/GPC are skipped.
 * - Time on page comes from a signed beacon sent when the visitor leaves the page.
 */
final class Analytics
{
    public static ?int $pv = null;

    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview|headless|lighthouse|pagespeed|curl|wget|python|java\/|go-http|httpclient|okhttp|axios|monitor|uptime|pingdom|semrush|ahrefs|mj12|petalbot|yandex|baidu|bytespider|gptbot|claude|ccbot|scrapy|phantom|selenium|playwright/i';

    public static function enabled(): bool
    {
        return setting('analytics_enabled', '1') === '1';
    }

    /** Record one page view for the current public request. Never throws. */
    public static function track(): void
    {
        try {
            self::record();
        } catch (\Throwable $e) {
            Log::error('Analytics: ' . $e->getMessage());
        }
    }

    private static function record(): void
    {
        if (!self::enabled() || PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || http_response_code() !== 200) {
            return;
        }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua === '' || preg_match(self::BOTS, $ua)) {
            return;
        }
        $purpose = strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? $_SERVER['HTTP_X_PURPOSE'] ?? ''));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'preview') || isset($_GET['builder_preview']) || isset($_GET['_hm'])) {
            return;
        }
        if (setting('analytics_dnt', '1') === '1' && (($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1')) {
            return;
        }
        $user = Auth::user();
        if ($user && $user['role'] === 'admin') {
            return;
        }
        $ip = client_ip();
        foreach (preg_split('/[\s,]+/', (string) setting('analytics_exclude_ips', '')) as $x) {
            if ($x !== '' && $x === $ip) {
                return;
            }
        }

        $now     = time();
        $secure  = Http::isHttps();
        $cookies = setting('analytics_cookies', '1') === '1';
        $isNew   = 0;
        $isEntry = 0;
        if ($cookies) {
            $vid = preg_match('/^[a-f0-9]{16}$/', (string) ($_COOKIE['_av'] ?? '')) ? $_COOKIE['_av'] : '';
            if ($vid === '') {
                $vid   = bin2hex(random_bytes(8));
                $isNew = 1;
            }
            $sid = preg_match('/^[a-f0-9]{16}$/', (string) ($_COOKIE['_as'] ?? '')) ? $_COOKIE['_as'] : '';
            if ($sid === '') {
                $sid     = bin2hex(random_bytes(8));
                $isEntry = 1;
            }
            $opt = ['path' => base_path() . '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'];
            setcookie('_av', $vid, $opt + ['expires' => $now + 400 * 86400]);
            setcookie('_as', $sid, $opt + ['expires' => $now + 1800]);
        } else {
            $salt = hash_hmac('sha256', gmdate('Y-m-d'), (string) CONFIG['app_key']);
            $vid  = substr(hash('sha256', $salt . $ip . $ua), 0, 16);
            $last = DB::one('SELECT sid, ts FROM visits WHERE vid = ? ORDER BY id DESC LIMIT 1', [$vid]);
            if ($last && strtotime($last['ts'] . ' UTC') > $now - 1800) {
                $sid = $last['sid'];
            } else {
                $sid     = substr(hash('sha256', $vid . $now), 0, 16);
                $isEntry = 1;
                $isNew   = $last ? 0 : 1;
            }
        }

        $path = '/' . trim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/');
        [$refHost, $source, $medium, $campaign] = ['', '', '', ''];
        $refUrl = '';
        if ($isEntry) {
            $r = (string) ($_SERVER['HTTP_REFERER'] ?? '');
            $rh = strtolower((string) parse_url($r, PHP_URL_HOST));
            if ($rh !== '' && $rh !== strtolower((string) parse_url(abs_url('/'), PHP_URL_HOST)) && preg_match('#^https?://#i', $r)) {
                $refUrl = mb_substr((string) strtok($r, '#'), 0, 255);
            }
            [$refHost, $source, $medium, $campaign] = self::source();
            $_SESSION['first_src'] = $_SESSION['first_src'] ?? mb_substr($source . ($medium && $medium !== 'direct' ? ' / ' . $medium : ''), 0, 80);
        }
        [$device, $browser, $os] = self::parseUa($ua);
        $country = strtoupper(substr((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? $_SERVER['GEOIP_COUNTRY_CODE'] ?? $_SERVER['HTTP_X_COUNTRY_CODE'] ?? ''), 0, 2));
        if (!preg_match('/^[A-Z]{2}$/', $country) || $country === 'XX' || $country === 'T1') {
            $country = '';
        }
        $lang = '';
        if (preg_match('/^\s*([a-zA-Z]{2,3})(?:-([a-zA-Z]{2}))?/', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), $m)) {
            $lang = strtolower($m[1]) . (isset($m[2]) ? '-' . strtoupper($m[2]) : '');
        }
        self::$pv = DB::insert('visits', [
            'ts' => gmdate('Y-m-d H:i:s', $now), 'vid' => $vid, 'sid' => $sid, 'is_entry' => $isEntry, 'is_new' => $isNew,
            'path' => mb_substr($path, 0, 255), 'title' => mb_substr(Seo::title(), 0, 190),
            'ref_host' => $refHost, 'ref_url' => $refUrl, 'ip' => setting('analytics_ip', '1') === '1' ? anon_ip($ip) : '', 'source' => $source, 'medium' => $medium, 'campaign' => $campaign,
            'device' => $device, 'browser' => $browser, 'os' => $os, 'country' => $country, 'lang' => $lang,
            'user_id' => $user ? (int) $user['id'] : null,
        ]);
    }

    /** [ref_host, source, medium, campaign] for the first page of a session. */
    private static function source(): array
    {
        $clean = static fn(string $v, int $n) => mb_substr(trim(preg_replace('/[^\p{L}\p{N} ._\-\/]/u', '', $v)), 0, $n);
        $ref   = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host  = strtolower((string) parse_url($ref, PHP_URL_HOST));
        $own   = strtolower((string) parse_url(abs_url('/'), PHP_URL_HOST));
        $host  = preg_replace('/^www\./', '', $host);
        if ($host === preg_replace('/^www\./', '', $own)) {
            $host = '';
        }
        $host = mb_substr((string) $host, 0, 120);
        $utmS = $clean((string) ($_GET['utm_source'] ?? $_GET['ref'] ?? ''), 80);
        if ($utmS !== '') {
            return [$host, $utmS, $clean((string) ($_GET['utm_medium'] ?? 'campaign'), 40) ?: 'campaign', $clean((string) ($_GET['utm_campaign'] ?? ''), 80)];
        }
        if (isset($_GET['gclid'])) {
            return [$host, 'Google Ads', 'paid', ''];
        }
        if (isset($_GET['fbclid']) && $host === '') {
            return [$host, 'Facebook', 'social', ''];
        }
        if ($host === '') {
            return ['', 'Direct', 'direct', ''];
        }
        $search = ['google.' => 'Google', 'bing.com' => 'Bing', 'duckduckgo.com' => 'DuckDuckGo', 'yahoo.' => 'Yahoo', 'yandex.' => 'Yandex', 'baidu.com' => 'Baidu', 'ecosia.org' => 'Ecosia', 'search.brave.com' => 'Brave Search', 'qwant.com' => 'Qwant'];
        foreach ($search as $k => $name) {
            if (str_contains($host, $k)) {
                return [$host, $name, 'organic', ''];
            }
        }
        $social = ['facebook.com' => 'Facebook', 'fb.com' => 'Facebook', 'instagram.com' => 'Instagram', 't.co' => 'X / Twitter', 'x.com' => 'X / Twitter', 'twitter.com' => 'X / Twitter', 'youtube.com' => 'YouTube', 'youtu.be' => 'YouTube', 'tiktok.com' => 'TikTok', 'reddit.com' => 'Reddit', 'linkedin.com' => 'LinkedIn', 'lnkd.in' => 'LinkedIn', 'pinterest.' => 'Pinterest', 't.me' => 'Telegram', 'telegram.' => 'Telegram', 'whatsapp.com' => 'WhatsApp', 'wa.me' => 'WhatsApp', 'snapchat.com' => 'Snapchat', 'discord.' => 'Discord', 'quora.com' => 'Quora'];
        foreach ($social as $k => $name) {
            if ($host === $k || str_ends_with($host, '.' . $k) || str_starts_with($host, $k)) {
                return [$host, $name, 'social', ''];
            }
        }
        if (str_contains($host, 'chatgpt') || str_contains($host, 'perplexity') || str_contains($host, 'claude.ai') || str_contains($host, 'gemini.google')) {
            return [$host, 'AI assistant', 'referral', ''];
        }
        return [$host, $host, 'referral', ''];
    }

    /** @return array{0:string,1:string,2:string} device, browser, OS */
    public static function parseUa(string $ua): array
    {
        $device = preg_match('/iPad|Tablet|PlayBook|Silk|(Android(?!.*Mobile))/i', $ua) ? 'tablet' : (preg_match('/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone/i', $ua) ? 'mobile' : 'desktop');
        if (preg_match('/SmartTV|SMART-TV|Tizen|Web0S|webOS|HbbTV|AFT[A-Z]|BRAVIA|Roku|CrKey|Android TV|GoogleTV/i', $ua)) {
            $device = 'tv';
        }
        $browser = match (true) {
            (bool) preg_match('/Edg\//', $ua)                  => 'Edge',
            (bool) preg_match('/OPR\/|Opera/', $ua)           => 'Opera',
            (bool) preg_match('/SamsungBrowser/', $ua)        => 'Samsung Internet',
            (bool) preg_match('/YaBrowser/', $ua)             => 'Yandex',
            (bool) preg_match('/UCBrowser/', $ua)             => 'UC Browser',
            (bool) preg_match('/FBAN|FBAV|Instagram/', $ua)   => 'In-app (Meta)',
            (bool) preg_match('/Firefox|FxiOS/', $ua)         => 'Firefox',
            (bool) preg_match('/Chrome|CriOS|Chromium/', $ua) => 'Chrome',
            (bool) preg_match('/Safari/', $ua)                => 'Safari',
            default                                           => 'Other',
        };
        $os = match (true) {
            (bool) preg_match('/Windows/', $ua)              => 'Windows',
            (bool) preg_match('/iPhone|iPad|iPod/', $ua)     => 'iOS',
            (bool) preg_match('/Mac OS X|Macintosh/', $ua)   => 'macOS',
            (bool) preg_match('/Tizen/', $ua)                => 'Tizen',
            (bool) preg_match('/Web0S|webOS/', $ua)          => 'webOS',
            (bool) preg_match('/AFT[A-Z]/', $ua)             => 'Fire OS',
            (bool) preg_match('/Android/', $ua)              => 'Android',
            (bool) preg_match('/CrOS/', $ua)                 => 'ChromeOS',
            (bool) preg_match('/Linux/', $ua)                => 'Linux',
            default                                          => 'Other',
        };
        return [$device, $browser, $os];
    }

    public static function sig(int $pv): string
    {
        return substr(hash_hmac('sha256', 'pv' . $pv, (string) CONFIG['app_key']), 0, 20);
    }

    /** Beacon endpoint: time spent on a page. Signed per page view; no CSRF token needed. */
    public static function ping(): void
    {
        $pv = (int) ($_POST['pv'] ?? 0);
        $t  = (int) ($_POST['t'] ?? 0);
        if ($pv > 0 && $t > 0 && hash_equals(self::sig($pv), (string) ($_POST['s'] ?? ''))) {
            DB::q('UPDATE visits SET dur = GREATEST(dur, ?) WHERE id = ? AND ts > ?', [min($t, 3600), $pv, gmdate('Y-m-d H:i:s', time() - 7200)]);
        }
        http_response_code(204);
    }

    /**
     * Beacon endpoint for in-page events: outbound links, downloads, clicks (heatmaps), popup
     * views/clicks, screen size and scroll depth. Signed per page view; max 150 events per view.
     */
    public static function event(): void
    {
        http_response_code(204);
        $pv = (int) ($_POST['pv'] ?? 0);
        if ($pv <= 0 || !hash_equals(self::sig($pv), (string) ($_POST['s'] ?? ''))) {
            return;
        }
        $v = DB::one('SELECT id, vid, path, device, screen FROM visits WHERE id = ? AND ts > ?', [$pv, gmdate('Y-m-d H:i:s', time() - 7200)]);
        if (!$v) {
            return;
        }
        $sc = (string) ($_POST['sc'] ?? '');
        $sd = (int) ($_POST['sd'] ?? 0);
        if (($v['screen'] === '' && preg_match('/^\d{3,5}x\d{3,5}$/', $sc)) || $sd > 0) {
            DB::q('UPDATE visits SET screen = IF(screen = "" AND ? <> "", ?, screen), scroll = GREATEST(scroll, ?) WHERE id = ?', [$sc, preg_match('/^\d{3,5}x\d{3,5}$/', $sc) ? $sc : '', max(0, min(100, $sd)), $pv]);
        }
        $list = json_decode((string) ($_POST['e'] ?? '[]'), true);
        if (!is_array($list) || !$list) {
            return;
        }
        $have = (int) DB::val('SELECT COUNT(*) FROM events WHERE pv = ?', [$pv]);
        $now  = now();
        foreach (array_slice($list, 0, max(0, 150 - $have)) as $e) {
            $type = (string) ($e['t'] ?? '');
            if (!in_array($type, ['out', 'dl', 'clk', 'pv_pop', 'pc_pop', 'px_pop'], true)) {
                continue;
            }
            $target = mb_substr(trim((string) ($e['h'] ?? '')), 0, 255);
            if (in_array($type, ['out', 'dl'], true) && !preg_match('#^(https?://|/)#i', $target)) {
                continue;
            }
            $dev = in_array($e['d'] ?? '', ['m', 't', 'd'], true) ? $e['d'] : 'd';
            DB::insert('events', ['ts' => $now, 'pv' => $pv, 'vid' => $v['vid'], 'type' => $type, 'path' => $v['path'], 'target' => $target,
                'x' => max(0, min(1000, (int) ($e['x'] ?? 0))), 'y' => max(0, min(100000, (int) ($e['y'] ?? 0))), 'device' => $dev]);
        }
    }

    /** Delete raw visits older than the retention period (cron). */
    public static function purge(): int
    {
        $days = max(30, (int) setting('analytics_retention', '395'));
        $cut = gmdate('Y-m-d H:i:s', time() - $days * 86400);
        try {
            DB::q('DELETE FROM events WHERE ts < ? LIMIT 20000', [$cut]);
        } catch (\Throwable $e) {
        }
        return DB::q('DELETE FROM visits WHERE ts < ? LIMIT 20000', [$cut])->rowCount();
    }
}
