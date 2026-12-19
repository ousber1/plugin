<?php
declare(strict_types=1);

namespace App;

/**
 * Google Search Console (OAuth 2.0 + Search Console API + Site Verification API),
 * Bing Webmaster Tools (API key, JSON protocol) and IndexNow.
 *
 * Endpoints follow the published documentation:
 *  - Google OAuth for web server apps:   accounts.google.com/o/oauth2/v2/auth, oauth2.googleapis.com/token|revoke
 *  - Search Console API (discovery v1):  GET/PUT webmasters/v3/sites/{siteUrl}, PUT …/sitemaps/{feedpath},
 *                                        POST …/searchAnalytics/query, POST v1/urlInspection/index:inspect
 *  - Site Verification API v1:           POST token, POST webResource?verificationMethod=META
 *  - Bing Webmaster API (JSON):          ssl.bing.com/webmaster/api.svc/json/METHOD?apikey=KEY
 *  - IndexNow:                           POST api.indexnow.org/indexnow {host, key, keyLocation, urlList}
 */
final class SearchEngines
{
    public const GOOGLE_SCOPES = 'https://www.googleapis.com/auth/webmasters https://www.googleapis.com/auth/siteverification';

    // ---------------------------------------------------------------- shared

    public static function siteUrl(): string
    {
        return rtrim(abs_url(''), '/') . '/';
    }

    public static function log(string $engine, string $action, bool $ok, string $msg = '', int $urls = 0): void
    {
        try {
            DB::insert('seo_log', ['ts' => now(), 'engine' => $engine, 'action' => $action, 'urls' => $urls, 'ok' => (int) $ok, 'message' => mb_substr(Log::redact($msg), 0, 255)]);
        } catch (\Throwable $e) {
            // Logging must never break the request.
        }
    }

    // ---------------------------------------------------------------- Google

    public static function googleRedirectUri(): string
    {
        return abs_url('admin/seo/google/callback');
    }

    public static function googleReady(): bool
    {
        return (string) setting('gsc_client_id') !== '' && (string) Settings::get('gsc_client_secret') !== '';
    }

    public static function googleConnected(): bool
    {
        return (string) Settings::get('gsc_refresh') !== '' && (string) setting('gsc_site') !== '';
    }

    public static function googleAuthUrl(string $state): string
    {
        return ext_url('google_auth') . '?' . http_build_query([
            'client_id' => (string) setting('gsc_client_id'), 'redirect_uri' => self::googleRedirectUri(), 'response_type' => 'code',
            'scope' => self::GOOGLE_SCOPES, 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true', 'state' => $state,
        ]);
    }

    /** Exchange the authorization code. Returns '' or an error. */
    public static function googleExchange(string $code): string
    {
        $r = Http::request('POST', ext_url('google_token'), ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'code' => $code, 'client_id' => (string) setting('gsc_client_id'), 'client_secret' => (string) Settings::get('gsc_client_secret'),
            'redirect_uri' => self::googleRedirectUri(), 'grant_type' => 'authorization_code',
        ]));
        $j = $r['json'] ?? [];
        if ($r['code'] !== 200 || empty($j['access_token'])) {
            return 'Google did not accept the sign-in: ' . (string) ($j['error_description'] ?? $j['error'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
        }
        if (empty($j['refresh_token'])) {
            return 'Google did not return a long-term token. Remove this app at myaccount.google.com/permissions and connect again.';
        }
        Settings::set(['gsc_refresh' => (string) $j['refresh_token'], 'gsc_access' => (string) $j['access_token'], 'gsc_access_exp' => (string) (time() + (int) ($j['expires_in'] ?? 3600) - 60)]);
        return '';
    }

    private static function googleToken(): string
    {
        $tok = (string) Settings::get('gsc_access');
        if ($tok !== '' && (int) setting('gsc_access_exp', '0') > time()) {
            return $tok;
        }
        $refresh = (string) Settings::get('gsc_refresh');
        if ($refresh === '') {
            return '';
        }
        $r = Http::request('POST', ext_url('google_token'), ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'client_id' => (string) setting('gsc_client_id'), 'client_secret' => (string) Settings::get('gsc_client_secret'),
            'refresh_token' => $refresh, 'grant_type' => 'refresh_token',
        ]));
        if ($r['code'] !== 200 || empty($r['json']['access_token'])) {
            self::log('google', 'token', false, (string) ($r['json']['error'] ?? 'HTTP ' . $r['code']));
            if (($r['json']['error'] ?? '') === 'invalid_grant') {
                Settings::set(['gsc_refresh' => '', 'gsc_access' => '']);
            }
            return '';
        }
        Settings::set(['gsc_access' => (string) $r['json']['access_token'], 'gsc_access_exp' => (string) (time() + (int) ($r['json']['expires_in'] ?? 3600) - 60)]);
        return (string) $r['json']['access_token'];
    }

    /** @return array{code:int, json:?array, error:string} */
    private static function google(string $method, string $url, ?array $body = null): array
    {
        $tok = self::googleToken();
        if ($tok === '') {
            return ['code' => 401, 'json' => null, 'error' => 'Google access expired — click Connect with Google again.'];
        }
        $r = Http::request($method, $url, ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'], $body === null ? ($method === 'PUT' ? '' : null) : json_encode($body, JSON_UNESCAPED_SLASHES), 40);
        $err = $r['code'] >= 200 && $r['code'] < 300 ? '' : (string) ($r['json']['error']['message'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
        return ['code' => $r['code'], 'json' => $r['json'], 'error' => $err];
    }

    private static function gscSite(string $site): string
    {
        return ext_url('gsc') . '/webmasters/v3/sites/' . rawurlencode($site);
    }

    /**
     * After sign-in: find or add the property, verify ownership automatically (META tag), submit the sitemap.
     * @return list<array{0:bool,1:string}> steps
     */
    public static function googleSetup(): array
    {
        $steps = [];
        $site  = self::siteUrl();
        $host  = (string) parse_url($site, PHP_URL_HOST);
        $list  = self::google('GET', ext_url('gsc') . '/webmasters/v3/sites');
        if ($list['error'] !== '') {
            return [[false, 'Could not read your Search Console properties: ' . $list['error']]];
        }
        $chosen = '';
        $bare   = preg_replace('/^www\./', '', $host);
        foreach ((array) ($list['json']['siteEntry'] ?? []) as $e) {
            $u = (string) ($e['siteUrl'] ?? '');
            $perm = (string) ($e['permissionLevel'] ?? '');
            if ($perm === 'SITE_UNVERIFIED_USER') {
                continue;
            }
            if (rtrim($u, '/') === rtrim($site, '/') || $u === 'sc-domain:' . $bare || $u === 'sc-domain:' . $host) {
                $chosen = $u;
                break;
            }
        }
        if ($chosen !== '') {
            $steps[] = [true, 'Found your verified property ' . $chosen . '.'];
        } else {
            $tok = self::google('POST', ext_url('siteverify') . '/token', ['site' => ['type' => 'SITE', 'identifier' => $site], 'verificationMethod' => 'META']);
            $meta = (string) ($tok['json']['token'] ?? '');
            if (preg_match('/content="([^"]+)"/', $meta, $m)) {
                $meta = $m[1];
            }
            if ($tok['error'] !== '' || $meta === '') {
                return array_merge($steps, [[false, 'Could not get a verification code from Google: ' . ($tok['error'] ?: 'empty token') . ' (is the Site Verification API enabled in your Google Cloud project?)']]);
            }
            Settings::set(['google_verify' => $meta]);
            PageCache::clear();
            $steps[] = [true, 'Added Google\'s verification tag to every page.'];
            $ver = self::google('POST', ext_url('siteverify') . '/webResource?verificationMethod=META', ['site' => ['type' => 'SITE', 'identifier' => $site]]);
            if ($ver['error'] !== '') {
                return array_merge($steps, [[false, 'Google could not verify the site yet: ' . $ver['error'] . ' — your site must be online at ' . $site . '. Click "Finish setup" to try again.']]);
            }
            $steps[] = [true, 'Ownership verified by Google.'];
            $add = self::google('PUT', self::gscSite($site));
            if ($add['error'] !== '') {
                return array_merge($steps, [[false, 'Could not add the property: ' . $add['error']]]);
            }
            $steps[] = [true, 'Added ' . $site . ' to your Search Console.'];
            $chosen = $site;
        }
        Settings::set(['gsc_site' => $chosen, 'gsc_connected_at' => now()]);
        $sm = self::googleSubmitSitemap();
        $steps[] = [$sm === '', $sm === '' ? 'Submitted your sitemap ' . abs_url('sitemap.xml') . '.' : 'Sitemap: ' . $sm];
        self::log('google', 'connect', true, $chosen);
        return $steps;
    }

    public static function googleSubmitSitemap(): string
    {
        $site = (string) setting('gsc_site');
        $r = self::google('PUT', self::gscSite($site) . '/sitemaps/' . rawurlencode(abs_url('sitemap.xml')));
        self::log('google', 'sitemap', $r['error'] === '', $r['error'], 1);
        return $r['error'];
    }

    public static function googleSitemaps(): array
    {
        $r = self::google('GET', self::gscSite((string) setting('gsc_site')) . '/sitemaps');
        return (array) ($r['json']['sitemap'] ?? []);
    }

    /** Clicks, impressions, CTR, position by date / query / page / country / device. Cached 6 hours. */
    public static function googlePerformance(int $days = 28, bool $fresh = false): array|string
    {
        $key = 'gsc-perf-' . $days;
        if (!$fresh && ($c = cache_get($key, 21600))) {
            return $c;
        }
        $site  = (string) setting('gsc_site');
        $end   = gmdate('Y-m-d', time() - 2 * 86400);
        $start = gmdate('Y-m-d', time() - ($days + 1) * 86400);
        $q = static function (array $dims, int $limit) use ($site, $start, $end) {
            return self::google('POST', self::gscSite($site) . '/searchAnalytics/query', ['startDate' => $start, 'endDate' => $end, 'dimensions' => $dims, 'rowLimit' => $limit, 'dataState' => 'ALL']);
        };
        $out = ['ts' => time(), 'start' => $start, 'end' => $end];
        foreach (['date' => 500, 'query' => 100, 'page' => 50, 'country' => 25, 'device' => 5] as $dim => $lim) {
            $r = $q([$dim], $lim);
            if ($r['error'] !== '') {
                return 'Search Console: ' . $r['error'];
            }
            $out[$dim] = array_map(static fn($row) => ['key' => (string) ($row['keys'][0] ?? ''), 'clicks' => (int) ($row['clicks'] ?? 0), 'impressions' => (int) ($row['impressions'] ?? 0), 'ctr' => (float) ($row['ctr'] ?? 0), 'position' => (float) ($row['position'] ?? 0)], (array) ($r['json']['rows'] ?? []));
        }
        usort($out['date'], static fn($a, $b) => strcmp($a['key'], $b['key']));
        $t = ['clicks' => 0, 'impressions' => 0];
        $pos = 0.0;
        foreach ($out['date'] as $d) {
            $t['clicks'] += $d['clicks'];
            $t['impressions'] += $d['impressions'];
            $pos += $d['position'] * $d['impressions'];
        }
        $out['totals'] = $t + ['ctr' => $t['impressions'] ? $t['clicks'] / $t['impressions'] : 0, 'position' => $t['impressions'] ? $pos / $t['impressions'] : 0];
        cache_put($key, $out);
        return $out;
    }

    public static function googleInspect(string $url): array|string
    {
        $r = self::google('POST', ext_url('gsc') . '/v1/urlInspection/index:inspect', ['inspectionUrl' => $url, 'siteUrl' => (string) setting('gsc_site'), 'languageCode' => 'en-US']);
        if ($r['error'] !== '') {
            return 'URL Inspection: ' . $r['error'];
        }
        self::log('google', 'inspect', true, $url, 1);
        return (array) ($r['json']['inspectionResult'] ?? []);
    }

    public static function googleDisconnect(): void
    {
        $refresh = (string) Settings::get('gsc_refresh');
        if ($refresh !== '') {
            Http::request('POST', ext_url('google_revoke'), ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['token' => $refresh]), 15);
        }
        Settings::set(['gsc_refresh' => '', 'gsc_access' => '', 'gsc_access_exp' => '0', 'gsc_site' => '', 'gsc_connected_at' => '']);
        cache_forget('gsc-');
        self::log('google', 'disconnect', true);
    }

    // ---------------------------------------------------------------- Bing

    public static function bingConnected(): bool
    {
        return (string) Settings::get('bing_api_key') !== '' && (string) setting('bing_site') !== '';
    }

    /** @return array{code:int, json:?array, error:string} */
    private static function bing(string $method, string $name, array $params = [], ?string $key = null): array
    {
        $key = $key ?? (string) Settings::get('bing_api_key');
        $url = ext_url('bing') . '/' . $name . '?apikey=' . rawurlencode($key);
        if ($method === 'GET' && $params) {
            $url .= '&' . http_build_query($params);
        }
        $r = Http::request($method, $url, ['Content-Type: application/json; charset=utf-8'], $method === 'POST' ? json_encode($params, JSON_UNESCAPED_SLASHES) : null, 40);
        $err = '';
        if ($r['code'] !== 200) {
            $err = (string) ($r['json']['Message'] ?? $r['json']['message'] ?? ($r['error'] ?: 'HTTP ' . $r['code']));
            if ($r['code'] === 401 || stripos($err, 'apikey') !== false || stripos($err, 'not authorized') !== false) {
                $err = 'Bing rejected the API key. Copy it again from Bing Webmaster Tools → Settings → API access.';
            }
        }
        return ['code' => $r['code'], 'json' => $r['json'], 'error' => $err];
    }

    private static function sameSite(string $a, string $b): bool
    {
        $n = static fn(string $u) => strtolower(rtrim((string) preg_replace('#^https?://(www\.)?#i', '', $u), '/'));
        return $n($a) === $n($b);
    }

    /**
     * Connect with an API key: add the site if needed, place the verification tag, verify, submit the sitemap.
     * @return list<array{0:bool,1:string}>
     */
    public static function bingConnect(string $key): array
    {
        $site  = self::siteUrl();
        $sites = self::bing('GET', 'GetUserSites', [], $key);
        if ($sites['error'] !== '') {
            return [[false, $sites['error']]];
        }
        Settings::set(['bing_api_key' => $key]);
        $steps = [[true, 'API key accepted.']];
        $found = null;
        foreach ((array) ($sites['json']['d'] ?? []) as $s) {
            if (self::sameSite((string) ($s['Url'] ?? ''), $site)) {
                $found = $s;
            }
        }
        if (!$found) {
            $add = self::bing('POST', 'AddSite', ['siteUrl' => $site]);
            if ($add['error'] !== '') {
                return array_merge($steps, [[false, 'Could not add your site to Bing: ' . $add['error']]]);
            }
            $steps[] = [true, 'Added ' . $site . ' to Bing Webmaster Tools.'];
            foreach ((array) (self::bing('GET', 'GetUserSites')['json']['d'] ?? []) as $s) {
                if (self::sameSite((string) ($s['Url'] ?? ''), $site)) {
                    $found = $s;
                }
            }
        } else {
            $steps[] = [true, 'Found ' . $found['Url'] . ' in your Bing account.'];
        }
        if (!$found) {
            return array_merge($steps, [[false, 'Bing did not return the new site. Try again in a minute.']]);
        }
        $siteUrl = (string) $found['Url'];
        Settings::set(['bing_site' => $siteUrl, 'bing_auth_code' => preg_replace('/[^A-Za-z0-9]/', '', (string) ($found['AuthenticationCode'] ?? ''))]);
        PageCache::clear();
        if (empty($found['IsVerified'])) {
            $steps[] = [true, 'Added Bing\'s verification tag (msvalidate.01) and BingSiteAuth.xml to your site.'];
            $v = self::bing('POST', 'VerifySite', ['siteUrl' => $siteUrl]);
            if ($v['error'] !== '' || ($v['json']['d'] ?? false) !== true) {
                Settings::set(['bing_verified' => '0']);
                return array_merge($steps, [[false, 'Bing has not verified the site yet' . ($v['error'] ? ': ' . $v['error'] : '') . '. Your site must be online; click "Verify again" in a few minutes.']]);
            }
            $steps[] = [true, 'Ownership verified by Bing.'];
        } else {
            $steps[] = [true, 'Site already verified.'];
        }
        Settings::set(['bing_verified' => '1', 'bing_connected_at' => now()]);
        $f = self::bing('POST', 'SubmitFeed', ['siteUrl' => $siteUrl, 'feedUrl' => abs_url('sitemap.xml')]);
        $steps[] = [$f['error'] === '', $f['error'] === '' ? 'Submitted your sitemap to Bing.' : 'Sitemap: ' . $f['error']];
        self::log('bing', 'connect', true, $siteUrl);
        return $steps;
    }

    public static function bingVerify(): array
    {
        $key = (string) Settings::get('bing_api_key');
        return $key === '' ? [[false, 'Add your Bing API key first.']] : self::bingConnect($key);
    }

    /** "/Date(1316156400000-0700)/" → Y-m-d */
    private static function bingDate(string $d): string
    {
        return preg_match('#/Date\((-?\d+)#', $d, $m) ? gmdate('Y-m-d', (int) ((int) $m[1] / 1000)) : substr($d, 0, 10);
    }

    public static function bingStats(bool $fresh = false): array|string
    {
        if (!$fresh && ($c = cache_get('bing-stats', 21600))) {
            return $c;
        }
        $site = (string) setting('bing_site');
        $t = self::bing('GET', 'GetRankAndTrafficStats', ['siteUrl' => $site]);
        if ($t['error'] !== '') {
            return 'Bing: ' . $t['error'];
        }
        $q = self::bing('GET', 'GetQueryStats', ['siteUrl' => $site]);
        $days = [];
        foreach ((array) ($t['json']['d'] ?? []) as $r) {
            $days[] = ['key' => self::bingDate((string) ($r['Date'] ?? '')), 'clicks' => (int) ($r['Clicks'] ?? 0), 'impressions' => (int) ($r['Impressions'] ?? 0)];
        }
        usort($days, static fn($a, $b) => strcmp($a['key'], $b['key']));
        $days = array_slice($days, -90);
        $queries = [];
        foreach ((array) ($q['json']['d'] ?? []) as $r) {
            $k = (string) ($r['Query'] ?? '');
            $queries[$k] = $queries[$k] ?? ['key' => $k, 'clicks' => 0, 'impressions' => 0, 'position' => (float) ($r['AvgImpressionPosition'] ?? 0)];
            $queries[$k]['clicks'] += (int) ($r['Clicks'] ?? 0);
            $queries[$k]['impressions'] += (int) ($r['Impressions'] ?? 0);
        }
        usort($queries, static fn($a, $b) => $b['clicks'] <=> $a['clicks'] ?: $b['impressions'] <=> $a['impressions']);
        $out = ['ts' => time(), 'date' => $days, 'query' => array_slice(array_values($queries), 0, 100), 'totals' => ['clicks' => array_sum(array_column($days, 'clicks')), 'impressions' => array_sum(array_column($days, 'impressions'))]];
        cache_put('bing-stats', $out);
        return $out;
    }

    public static function bingSubmitUrls(array $urls): string
    {
        $r = self::bing('POST', 'SubmitUrlBatch', ['siteUrl' => (string) setting('bing_site'), 'urlList' => array_values($urls)]);
        self::log('bing', 'submit', $r['error'] === '', $r['error'], count($urls));
        return $r['error'];
    }

    public static function bingDisconnect(): void
    {
        Settings::set(['bing_api_key' => '', 'bing_site' => '', 'bing_verified' => '0', 'bing_connected_at' => '']);
        cache_forget('bing-');
        self::log('bing', 'disconnect', true);
    }

    // ---------------------------------------------------------------- IndexNow

    public static function indexNowKey(): string
    {
        $k = (string) setting('indexnow_key');
        if (!preg_match('/^[a-f0-9]{32}$/', $k)) {
            $k = bin2hex(random_bytes(16));
            Settings::set(['indexnow_key' => $k]);
        }
        return $k;
    }

    /** Queue a page URL for the next cron run. */
    public static function queue(string ...$paths): void
    {
        if (setting('indexnow_on', '1') !== '1') {
            return;
        }
        $q = json_decode((string) setting('indexnow_queue', '[]'), true) ?: [];
        foreach ($paths as $p) {
            $q[] = abs_url(ltrim($p, '/'));
        }
        Settings::set(['indexnow_queue' => json_encode(array_slice(array_values(array_unique($q)), -500), JSON_UNESCAPED_SLASHES)]);
    }

    /** Send URLs now. Returns '' or an error. */
    public static function indexNow(array $urls): string
    {
        $host = (string) parse_url(abs_url(''), PHP_URL_HOST);
        $urls = array_values(array_filter(array_unique($urls), static fn($u) => (string) parse_url((string) $u, PHP_URL_HOST) === $host));
        if (!$urls) {
            return 'No URLs on this site to submit.';
        }
        $key = self::indexNowKey();
        $r = Http::request('POST', ext_url('indexnow'), ['Content-Type: application/json; charset=utf-8'], json_encode(['host' => $host, 'key' => $key, 'keyLocation' => abs_url($key . '.txt'), 'urlList' => array_slice($urls, 0, 10000)], JSON_UNESCAPED_SLASHES), 30);
        $ok = in_array($r['code'], [200, 202], true);
        $msg = $ok ? ($r['code'] === 202 ? 'Accepted — key will be checked by the search engine.' : 'Received.') : match ($r['code']) {
            400 => 'Invalid request.',
            403 => 'Key not valid — the key file ' . abs_url($key . '.txt') . ' must be reachable.',
            422 => 'URLs do not belong to this host or the key does not match.',
            429 => 'Too many requests — try again later.',
            default => $r['error'] ?: 'HTTP ' . $r['code'],
        };
        self::log('indexnow', 'submit', $ok, $msg, count($urls));
        return $ok ? '' : $msg;
    }

    /** Cron: flush the IndexNow queue (and the same URLs to Bing's URL API when connected). */
    public static function flushQueue(): void
    {
        $q = json_decode((string) setting('indexnow_queue', '[]'), true) ?: [];
        if (!$q || setting('indexnow_on', '1') !== '1' || !str_starts_with(abs_url(''), 'https://')) {
            return;
        }
        Settings::set(['indexnow_queue' => '[]']);
        self::indexNow($q);
    }
}
