<?php
declare(strict_types=1);

namespace App;

/** Site tools: maintenance mode, speed tests (PageSpeed Insights + own server test) and database cleanup. */
final class Tools
{
    /** Maintenance mode: visitors get a 503 page; admins, sign-in and payment callbacks keep working. */
    public static function maintenance(string $path): bool
    {
        if (setting('maint_on', '0') !== '1') {
            return false;
        }
        foreach (['/admin', '/login', '/logout', '/forgot', '/reset', '/a/', '/webhook', '/btcpay-connect', '/robots.txt'] as $p) {
            if ($path === rtrim($p, '/') || str_starts_with($path, rtrim($p, '/') . '/')) {
                return false;
            }
        }
        $u = Auth::user();
        if ($u && $u['role'] === 'admin') {
            header('X-Maintenance: bypassed-for-admin');
            return false;
        }
        foreach (preg_split('/[\s,]+/', (string) setting('maint_ips', '')) as $ip) {
            if ($ip !== '' && $ip === client_ip()) {
                return false;
            }
        }
        http_response_code(503);
        header('Retry-After: 3600');
        Seo::noindex((string) setting('maint_title', 'We will be back soon'));
        View::render('pages/maintenance', [], 'auth');
        return true;
    }

    /**
     * Google PageSpeed Insights (Lighthouse) for one URL.
     * @return array|string result or error message
     */
    public static function pageSpeed(string $url, string $strategy = 'mobile'): array|string
    {
        $strategy = $strategy === 'desktop' ? 'DESKTOP' : 'MOBILE';
        $q = 'url=' . rawurlencode($url) . '&strategy=' . $strategy;
        foreach (['PERFORMANCE', 'ACCESSIBILITY', 'BEST_PRACTICES', 'SEO'] as $c) {
            $q .= '&category=' . $c;
        }
        if ($key = (string) Settings::get('psi_key')) {
            $q .= '&key=' . rawurlencode($key);
        }
        $r = Http::request('GET', ext_url('psi') . '?' . $q, [], null, 90, 30 * 1024 * 1024);
        if ($r['code'] !== 200 || !$r['json']) {
            $msg = (string) ($r['json']['error']['message'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
            if ($r['code'] === 429) {
                $msg = 'Google limits free tests without a key. Add a free PageSpeed API key below, or try again in a few minutes.';
            }
            return 'PageSpeed Insights: ' . mb_substr($msg, 0, 300);
        }
        $j   = $r['json'];
        $lh  = $j['lighthouseResult'] ?? [];
        $cat = [];
        foreach (['performance' => 'Performance', 'accessibility' => 'Accessibility', 'best-practices' => 'Best practices', 'seo' => 'SEO'] as $k => $l) {
            if (isset($lh['categories'][$k]['score'])) {
                $cat[$l] = (int) round($lh['categories'][$k]['score'] * 100);
            }
        }
        $lab = [];
        foreach (['first-contentful-paint' => 'First Contentful Paint', 'largest-contentful-paint' => 'Largest Contentful Paint', 'total-blocking-time' => 'Total Blocking Time', 'cumulative-layout-shift' => 'Cumulative Layout Shift', 'speed-index' => 'Speed Index'] as $k => $l) {
            if (isset($lh['audits'][$k])) {
                $a = $lh['audits'][$k];
                $lab[] = [$l, (string) ($a['displayValue'] ?? ''), isset($a['score']) ? (float) $a['score'] : null];
            }
        }
        $field = [];
        foreach (['LARGEST_CONTENTFUL_PAINT_MS' => ['LCP', 'ms'], 'INTERACTION_TO_NEXT_PAINT' => ['INP', 'ms'], 'CUMULATIVE_LAYOUT_SHIFT_SCORE' => ['CLS', 'cls'], 'FIRST_CONTENTFUL_PAINT_MS' => ['FCP', 'ms'], 'EXPERIMENTAL_TIME_TO_FIRST_BYTE' => ['TTFB', 'ms']] as $k => [$l, $u]) {
            $m = $j['loadingExperience']['metrics'][$k] ?? null;
            if ($m) {
                $p = (float) ($m['percentile'] ?? 0);
                $field[] = [$l, $u === 'cls' ? number_format($p / 100, 2) : number_format($p / 1000, 1) . ' s', (string) ($m['category'] ?? '')];
            }
        }
        $opps = [];
        foreach ((array) ($lh['audits'] ?? []) as $id => $a) {
            $t = (string) ($a['details']['type'] ?? '');
            if (($t === 'opportunity' || !empty($a['metricSavings'])) && isset($a['score']) && $a['score'] !== null && $a['score'] < 0.9 && ($a['scoreDisplayMode'] ?? '') !== 'informative') {
                $opps[] = ['id' => (string) $id, 'title' => (string) ($a['title'] ?? $id), 'value' => (string) ($a['displayValue'] ?? ''), 'score' => (float) $a['score']];
            }
        }
        usort($opps, static fn($a, $b) => $a['score'] <=> $b['score']);
        $res = ['ts' => time(), 'url' => $url, 'strategy' => strtolower($strategy), 'categories' => $cat, 'lab' => $lab, 'field' => $field, 'field_overall' => (string) ($j['loadingExperience']['overall_category'] ?? ''), 'opportunities' => array_slice($opps, 0, 12)];
        $hist = cache_get('psi-history', 0) ?: [];
        array_unshift($hist, ['ts' => $res['ts'], 'url' => $url, 'strategy' => $res['strategy'], 'categories' => $cat]);
        cache_put('psi-history', array_slice($hist, 0, 30));
        cache_put('psi-last-' . $res['strategy'], $res);
        return $res;
    }

    /**
     * Quick test from your own server: response time, compression, caching, page weight.
     * Only ever requests your own site address.
     */
    public static function selfTest(string $path = '/'): array|string
    {
        $url  = abs_url(ltrim($path, '/'));
        $own  = (string) parse_url(abs_url(''), PHP_URL_HOST);
        if ((string) parse_url($url, PHP_URL_HOST) !== $own) {
            return 'Only pages on this site can be tested.';
        }
        $fetch = static function (string $u, bool $head = false): array {
            $ch = curl_init($u);
            $hdrs = [];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_NOBODY => $head, CURLOPT_ENCODING => '', CURLOPT_HTTPHEADER => ['Accept-Encoding: gzip, br', 'User-Agent: Mozilla/5.0 (SiteSpeedTest)'],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
                CURLOPT_HEADERFUNCTION => static function ($c, $line) use (&$hdrs) {
                    $p = strpos($line, ':');
                    if ($p) {
                        $hdrs[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                    }
                    return strlen($line);
                },
            ]);
            $body = (string) curl_exec($ch);
            $info = curl_getinfo($ch);
            $err  = curl_error($ch);
            curl_close($ch);
            return ['body' => $body, 'info' => $info, 'headers' => $hdrs, 'error' => $err];
        };
        $r = $fetch($url);
        if ($r['error'] !== '' || (int) $r['info']['http_code'] === 0) {
            return 'Your server could not load its own page (' . ($r['error'] ?: 'no response') . '). Some shared hosts block this; use the PageSpeed test instead.';
        }
        $html = $r['body'];
        $d    = SeoTools::parse($html);
        preg_match_all('#<link[^>]+rel=["\']stylesheet["\'][^>]*href=["\']([^"\']+)#i', $html, $css);
        preg_match_all('#<script[^>]+src=["\']([^"\']+)["\'][^>]*>#i', $html, $js);
        $blocking = 0;
        foreach ($js[0] as $tag) {
            if (!preg_match('/\b(defer|async|type=["\']module)/i', $tag)) {
                $blocking++;
            }
        }
        $imgBytes = 0;
        $bigImgs  = [];
        foreach ($d['images'] as $img) {
            $p = SeoTools::internalPath($img['src']) === null ? (string) parse_url($img['src'], PHP_URL_PATH) : '';
            $local = $p !== '' ? APP_ROOT . '/' . ltrim(substr($p, strlen(base_path())), '/') : '';
            if ($local !== '' && is_file($local)) {
                $sz = (int) filesize($local);
                $imgBytes += $sz;
                if ($sz > 250 * 1024) {
                    $bigImgs[] = basename($local) . ' (' . number_format($sz / 1024) . ' KB)';
                }
            }
        }
        $asset = $css[1][0] ?? '';
        $assetHeaders = [];
        if ($asset !== '') {
            $assetUrl = preg_match('#^https?://#', $asset) ? $asset : abs_url(ltrim(substr((string) parse_url($asset, PHP_URL_PATH), strlen(base_path())), '/'));
            if ((string) parse_url($assetUrl, PHP_URL_HOST) === $own) {
                $assetHeaders = $fetch($assetUrl, true)['headers'];
            }
        }
        $ttfb  = (float) ($r['info']['starttransfer_time'] ?? 0);
        $total = (float) ($r['info']['total_time'] ?? 0);
        $size  = (int) ($r['info']['size_download'] ?? strlen($html));
        $gzip  = isset($r['headers']['content-encoding']);
        $cacheAsset = isset($assetHeaders['cache-control']) || isset($assetHeaders['expires']);
        $checks = [
            [$ttfb < 0.6 ? 'ok' : ($ttfb < 1.5 ? 'warn' : 'bad'), 'Server response time (TTFB)', number_format($ttfb * 1000) . ' ms', 'Turn on the page cache below. If it stays slow, ask your host for a faster PHP version (8.2+) and OPcache.'],
            [$gzip ? 'ok' : 'warn', 'Compression (gzip / brotli)', $gzip ? 'On (' . $r['headers']['content-encoding'] . ')' : 'Off', 'Enable mod_deflate on Apache or compression in the LiteSpeed settings; the .htaccess file already asks for it.'],
            [$cacheAsset ? 'ok' : 'warn', 'Browser caching for CSS, JS and images', $cacheAsset ? ($assetHeaders['cache-control'] ?? 'Expires header') : 'No cache headers', 'mod_expires/mod_headers must be enabled on your host.'],
            [$size < 100 * 1024 ? 'ok' : 'warn', 'HTML size', number_format($size / 1024, 1) . ' KB', 'Turn on "Minify HTML".'],
            [count($css[1]) <= 4 ? 'ok' : 'warn', 'Stylesheets', count($css[1]) . ' file(s)', ''],
            [$blocking === 0 ? 'ok' : 'warn', 'Render-blocking scripts', $blocking . ' script(s) without defer/async', 'Move third-party scripts to the footer code box or add defer.'],
            [$imgBytes < 1500 * 1024 ? 'ok' : 'warn', 'Image weight (this site\'s images)', number_format($imgBytes / 1024) . ' KB' . ($bigImgs ? ' — large: ' . implode(', ', array_slice($bigImgs, 0, 4)) : ''), 'Run the image optimiser below.'],
            [($r['headers']['x-page-cache'] ?? '') !== '' || PageCache::enabled() ? 'ok' : 'warn', 'Page cache', PageCache::enabled() ? 'On' : 'Off', 'Turn on the page cache below.'],
            [str_starts_with($url, 'https://') ? 'ok' : 'bad', 'HTTPS', str_starts_with($url, 'https://') ? 'Yes' : 'No', 'Install an SSL certificate (cPanel AutoSSL is free).'],
        ];
        $score = 0;
        foreach ($checks as [$s]) {
            $score += $s === 'ok' ? 2 : ($s === 'warn' ? 1 : 0);
        }
        $res = ['ts' => time(), 'url' => $url, 'code' => (int) $r['info']['http_code'], 'ttfb' => $ttfb, 'total' => $total, 'size' => $size, 'score' => (int) round($score / (count($checks) * 2) * 100), 'checks' => $checks, 'counts' => ['css' => count($css[1]), 'js' => count($js[1]), 'img' => count($d['images'])]];
        cache_put('selftest-last', $res);
        return $res;
    }

    /** Table sizes for the database cleanup panel. */
    public static function tables(): array
    {
        return DB::all('SELECT TABLE_NAME name, TABLE_ROWS n, (DATA_LENGTH + INDEX_LENGTH) bytes, DATA_FREE free FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY bytes DESC');
    }

    /** @return array<string,int> rows deleted per task */
    public static function cleanup(array $tasks, int $days): array
    {
        $days = max(7, $days);
        $cut  = gmdate('Y-m-d H:i:s', time() - $days * 86400);
        $out  = [];
        $map  = [
            'visits'     => ['DELETE FROM visits WHERE ts < ?', [$cut]],
            'events'     => ['DELETE FROM events WHERE ts < ?', [$cut]],
            'notfound'   => ['DELETE FROM not_found WHERE last_seen < ?', [$cut]],
            'audit'      => ['DELETE FROM audit WHERE created_at < ?', [$cut]],
            'ratelimits' => ['DELETE FROM rate_limits WHERE reset_at < ?', [time()]],
            'resets'     => ['DELETE FROM password_resets WHERE expires_at < ?', [now()]],
            'notifications' => ['DELETE FROM notifications WHERE read_at IS NOT NULL AND created_at < ?', [$cut]],
            'seolog'     => ['DELETE FROM seo_log WHERE ts < ?', [$cut]],
            'revisions'  => ['DELETE r FROM page_revisions r JOIN (SELECT page_id, MAX(id) keep_from FROM page_revisions GROUP BY page_id) k ON k.page_id = r.page_id WHERE r.created_at < ? AND r.id < k.keep_from - 20', [$cut]],
        ];
        foreach ($tasks as $t) {
            if (isset($map[$t])) {
                try {
                    $out[$t] = DB::q($map[$t][0], $map[$t][1])->rowCount();
                } catch (\Throwable $e) {
                    $out[$t] = 0;
                    Log::error('Cleanup ' . $t . ': ' . $e->getMessage());
                }
            }
        }
        if (in_array('optimize', $tasks, true)) {
            foreach (self::tables() as $tb) {
                if (preg_match('/^[a-z_]+$/', $tb['name'])) {
                    DB::all('OPTIMIZE TABLE `' . $tb['name'] . '`');
                }
            }
            $out['optimize'] = 1;
        }
        return $out;
    }
}
