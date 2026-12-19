<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Auth, Audit, DB, Redirects, SearchEngines, SeoTools, Settings};

/** Admin: SEO dashboard & audit, titles & meta editor with live analysis, redirects & 404s, broken links, SEO settings, Search Console / Bing / IndexNow. */
final class AdminSeo
{
    public static function dashboard(): void
    {
        Auth::requireAdmin();
        $audit = cache_get('seo-audit', 0);
        $gsc   = SearchEngines::googleConnected() ? cache_get('gsc-perf-28', 0) : null;
        $bing  = SearchEngines::bingConnected() ? cache_get('bing-stats', 0) : null;
        $content = SeoTools::content();
        $scored  = array_filter(array_column($content, 'score'), static fn($s) => $s !== null);
        Admin::render('seo-dashboard', 'seo', [
            'audit' => $audit, 'gsc' => $gsc, 'bing' => $bing, 'content' => $content,
            'avgScore' => $scored ? (int) round(array_sum($scored) / count($scored)) : null,
            'noKw' => count(array_filter($content, static fn($c) => $c['focus_kw'] === '')),
            'redirects' => (int) DB::val('SELECT COUNT(*) FROM redirects WHERE active = 1'),
            'notFound' => (int) DB::val('SELECT COUNT(*) FROM not_found WHERE is_bot = 0'),
            'brokenExt' => (int) DB::val('SELECT COUNT(*) FROM link_checks WHERE is_external = 1 AND (status >= 400 OR (status = 0 AND checked_at IS NOT NULL))'),
            'log' => DB::all('SELECT * FROM seo_log ORDER BY id DESC LIMIT 6'),
        ]);
    }

    public static function runAudit(): void
    {
        Auth::requireAdmin();
        $r = SeoTools::audit();
        Audit::log('seo.audit', '', ['score' => $r['score'], 'pages' => $r['counts']['pages']]);
        flash('success', 'Site audit finished: score ' . $r['score'] . '/100, ' . $r['counts']['bad'] . ' problem(s) and ' . $r['counts']['warn'] . ' warning(s) on ' . $r['counts']['pages'] . ' pages.');
        redirect('admin/seo');
    }

    // ------------------------------------------------------------ Titles & meta

    public static function meta(): void
    {
        Auth::requireAdmin();
        $type = query('type');
        $rows = array_values(array_filter(SeoTools::content(), static fn($c) => $type === '' || $c['type'] === $type || ($type === 'missing' && ($c['description'] === '' || $c['focus_kw'] === ''))));
        Admin::render('seo-meta', 'seo-meta', ['rows' => $rows, 'type' => $type]);
    }

    public static function edit(): void
    {
        Auth::requireAdmin();
        $item = SeoTools::find(query('type'), query('ref'));
        if (!$item) {
            flash('error', 'Page not found.');
            redirect('admin/seo/meta');
        }
        $cap = SeoTools::capture($item['path']);
        $an  = SeoTools::analyze($cap['html'], $item['path'], $item['focus_kw']);
        $d   = SeoTools::parse($cap['html']);
        Admin::render('seo-edit', 'seo-meta', ['item' => $item, 'analysis' => $an, 'live' => $d]);
    }

    public static function editSave(): void
    {
        Auth::requireAdmin();
        $type = post('type');
        $ref  = post('ref');
        $item = SeoTools::find($type, $ref);
        if (!$item) {
            flash('error', 'Page not found.');
            redirect('admin/seo/meta');
        }
        $f = ['title' => post('title'), 'description' => post('description'), 'focus_kw' => post('focus_kw'), 'image' => post('image'), 'noindex' => post('noindex')];
        SeoTools::saveMeta($type, $ref, $f);
        $cap = SeoTools::capture($item['path']);
        $an  = SeoTools::analyze($cap['html'], $item['path'], $f['focus_kw']);
        SeoTools::saveMeta($type, $ref, $f, $an['score']);
        if (!$f['noindex']) {
            SearchEngines::queue($item['path']);
        }
        Audit::log('seo.meta', $type . ':' . $ref, ['path' => $item['path']]);
        flash('success', 'SEO saved for ' . $item['label'] . ' — score ' . $an['score'] . '/100.');
        redirect('admin/seo/edit?type=' . rawurlencode($type) . '&ref=' . rawurlencode($ref));
    }

    /** Live analysis while typing (JSON). */
    public static function analyze(): void
    {
        Auth::requireAdmin();
        header('Content-Type: application/json');
        $item = SeoTools::find(post('type'), post('ref'));
        if (!$item) {
            http_response_code(404);
            exit(json_encode(['error' => 'Not found']));
        }
        $cap = SeoTools::capture($item['path']);
        header('Content-Type: application/json');
        $an  = SeoTools::analyze($cap['html'], $item['path'], post('focus_kw'), ['title' => self::fullTitle(post('title'), $item), 'description' => post('description')]);
        echo json_encode($an, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** The title as it will appear in Google (template applied). */
    public static function fullTitle(string $t, array $item): string
    {
        $site = (string) setting('site_name');
        if ($item['path'] === '/') {
            return $t !== '' ? $t : ((string) setting('seo_title') ?: $site . ' — ' . setting('tagline'));
        }
        if ($t === '') {
            return '';
        }
        return trim(str_replace(['%title%', '%sep%', '%site%'], [$t, (string) setting('seo_sep', '|'), $site], (string) setting('seo_title_tpl', '%title% %sep% %site%')));
    }

    // ------------------------------------------------------------ Redirects & 404

    public static function redirects(): void
    {
        Auth::requireAdmin();
        $tab  = query('tab') === '404' ? '404' : 'rules';
        $q    = trim(query('q'));
        $edit = (int) query('edit') ? DB::one('SELECT * FROM redirects WHERE id = ?', [(int) query('edit')]) : null;
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        Admin::render('seo-redirects', 'redirects', [
            'tab' => $tab, 'q' => $q, 'edit' => $edit, 'prefill' => query('from'),
            'rules' => DB::all('SELECT * FROM redirects' . ($q !== '' ? ' WHERE source LIKE ? OR target LIKE ?' : '') . ' ORDER BY id DESC LIMIT 500', $q !== '' ? [$like, $like] : []),
            'missing' => DB::all('SELECT * FROM not_found' . (query('bots') ? '' : ' WHERE is_bot = 0') . ' ORDER BY hits DESC, last_seen DESC LIMIT 300'),
            'missingTotal' => (int) DB::val('SELECT COUNT(*) FROM not_found'),
        ]);
    }

    public static function redirectsAction(): void
    {
        Auth::requireAdmin();
        $do = post('do');
        if ($do === 'save') {
            $err = Redirects::save((int) post('id'), post('source'), post('target'), (int) post('code'), (bool) post('is_regex'), (bool) post('active', '0'), post('note'));
            if ($err !== '') {
                flash('error', $err);
                redirect('admin/seo/redirects' . ((int) post('id') ? '?edit=' . (int) post('id') : '?from=' . rawurlencode(post('source'))));
            }
            Audit::log('seo.redirect_save', post('source'), ['target' => post('target'), 'code' => (int) post('code')]);
            flash('success', 'Redirect saved.');
        } elseif ($do === 'delete') {
            DB::q('DELETE FROM redirects WHERE id = ?', [(int) post('id')]);
            Audit::log('seo.redirect_delete', post('id'));
            flash('success', 'Redirect deleted.');
        } elseif ($do === 'toggle') {
            DB::q('UPDATE redirects SET active = 1 - active WHERE id = ?', [(int) post('id')]);
        } elseif ($do === 'nf_delete') {
            DB::q('DELETE FROM not_found WHERE id = ?', [(int) post('id')]);
            redirect('admin/seo/redirects?tab=404');
        } elseif ($do === 'nf_clear') {
            DB::q('DELETE FROM not_found');
            flash('success', '404 log cleared.');
            redirect('admin/seo/redirects?tab=404');
        } elseif ($do === 'import') {
            $n = 0;
            $errs = 0;
            foreach (preg_split('/\r?\n/', (string) ($_POST['csv'] ?? '')) as $line) {
                $c = str_getcsv(trim($line));
                if (count($c) < 2 || stripos((string) $c[0], 'source') === 0) {
                    continue;
                }
                Redirects::save(0, (string) $c[0], (string) $c[1], (int) ($c[2] ?? 301), false, true, 'Imported') === '' ? $n++ : $errs++;
            }
            Audit::log('seo.redirect_import', '', ['added' => $n, 'skipped' => $errs]);
            flash($n ? 'success' : 'error', $n . ' redirect(s) imported' . ($errs ? ', ' . $errs . ' skipped (invalid or duplicate)' : '') . '.');
        }
        redirect('admin/seo/redirects');
    }

    // ------------------------------------------------------------ Broken links

    public static function links(): void
    {
        Auth::requireAdmin();
        Admin::render('seo-links', 'seo-links', [
            'audit' => cache_get('seo-audit', 0),
            'external' => DB::all('SELECT * FROM link_checks WHERE is_external = 1 ORDER BY (status >= 400 OR (status = 0 AND checked_at IS NOT NULL)) DESC, checked_at IS NULL, status DESC, id DESC LIMIT 400'),
            'pending' => (int) DB::val('SELECT COUNT(*) FROM link_checks WHERE checked_at IS NULL'),
        ]);
    }

    public static function linksAction(): void
    {
        Auth::requireAdmin();
        if (post('do') === 'check') {
            $n = self::checkExternal(15);
            flash('success', $n . ' external link(s) checked.');
        } elseif (post('do') === 'recheck') {
            DB::q('UPDATE link_checks SET checked_at = NULL, status = 0, error = ""');
            flash('success', 'All external links will be checked again (a few each minute by the cron job, or click "Check now").');
        } elseif (post('do') === 'forget') {
            DB::q('DELETE FROM link_checks WHERE id = ?', [(int) post('id')]);
        }
        redirect('admin/seo/links');
    }

    /** Check pending external links (public hosts only, HEAD then GET, no redirects followed). */
    public static function checkExternal(int $limit): int
    {
        $rows = DB::all('SELECT * FROM link_checks WHERE is_external = 1 AND checked_at IS NULL ORDER BY id LIMIT ' . max(1, min(50, $limit)));
        foreach ($rows as $r) {
            [$code, $err] = self::probe((string) $r['url']);
            DB::update('link_checks', ['status' => $code, 'error' => mb_substr($err, 0, 190), 'checked_at' => now()], 'id = ?', [$r['id']]);
        }
        return count($rows);
    }

    /** @return array{0:int,1:string} */
    private static function probe(string $url): array
    {
        $p = parse_url($url);
        $host = (string) ($p['host'] ?? '');
        if (!in_array(strtolower((string) ($p['scheme'] ?? '')), ['http', 'https'], true) || $host === '' || isset($p['user'])) {
            return [0, 'Not an http(s) link'];
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) {
            return [0, 'Domain does not exist (DNS)'];
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return [0, 'Private address — not checked'];
            }
        }
        $port = (int) ($p['port'] ?? (strtolower((string) $p['scheme']) === 'https' ? 443 : 80));
        foreach ([true, false] as $head) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_NOBODY => $head, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ips[0]], CURLOPT_RANGE => $head ? null : '0-1023',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; LinkChecker/1.0)', CURLOPT_MAXFILESIZE => 1048576]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            if ($code && !in_array($code, [405, 403, 400, 501], true) || !$head) {
                return [$code, $code ? '' : ($err ?: 'No response')];
            }
        }
        return [0, 'No response'];
    }

    // ------------------------------------------------------------ Settings

    public const SETTINGS = [
        'general' => ['seo_title_tpl', 'seo_sep', 'seo_title', 'seo_description', 'seo_keywords', 'seo_locale'],
        'social'  => ['og_image', 'seo_twitter', 'social_facebook', 'social_instagram', 'social_x', 'social_youtube', 'social_tiktok'],
        'verify'  => ['google_verify', 'bing_verify', 'yandex_verify', 'pinterest_verify', 'baidu_verify'],
        'sitemap' => ['sitemap_pages', 'sitemap_posts', 'sitemap_legal', 'robots_extra', 'robots_block_ai', 'log_404'],
        'indexnow'=> ['indexnow_on'],
    ];

    public static function settings(): void
    {
        Auth::requireAdmin();
        $tab = array_key_exists(query('tab'), self::SETTINGS) ? query('tab') : 'general';
        Admin::render('seo-settings', 'seo-settings', ['tab' => $tab, 'robots' => SeoTools::capture('/robots.txt')['html']]);
    }

    public static function settingsSave(): void
    {
        Auth::requireAdmin();
        $tab = array_key_exists(post('tab'), self::SETTINGS) ? post('tab') : 'general';
        $checks = ['sitemap_pages', 'sitemap_posts', 'sitemap_legal', 'robots_block_ai', 'log_404', 'indexnow_on'];
        $vals = [];
        foreach (self::SETTINGS[$tab] as $f) {
            if (in_array($f, $checks, true)) {
                $vals[$f] = post($f) ? '1' : '0';
                continue;
            }
            $v = trim((string) ($_POST[$f] ?? ''));
            if (str_ends_with($f, '_verify')) {
                if (preg_match('/content=["\']([^"\']+)/', $v, $m)) {
                    $v = $m[1]; // A whole <meta> tag was pasted.
                }
                if ($v !== '' && !preg_match('/^[A-Za-z0-9_\-.=:]{4,120}$/', $v)) {
                    flash('error', 'That verification code does not look right — paste only the content="…" value.');
                    redirect('admin/seo/settings?tab=' . $tab);
                }
            }
            if (str_starts_with($f, 'social_') && $v !== '' && !preg_match('#^https://[^\s"<>]+$#', $v)) {
                continue;
            }
            if ($f === 'seo_twitter') {
                $v = preg_match('/^@?[A-Za-z0-9_]{1,15}$/', $v) ? '@' . ltrim($v, '@') : '';
            }
            if ($f === 'seo_locale') {
                $v = preg_match('/^[a-z]{2}_[A-Z]{2}$/', $v) ? $v : 'en_US';
            }
            if ($f === 'robots_extra') {
                $v = mb_substr(str_replace("\r", '', $v), 0, 5000);
                if (preg_match('#^\s*Disallow:\s*/\s*$#mi', $v) && !post('robots_confirm')) {
                    flash('error', 'Those rules would hide your whole site from Google. Tick the confirmation box if you really want that.');
                    redirect('admin/seo/settings?tab=sitemap');
                }
            }
            if ($f === 'seo_title_tpl' && !str_contains($v, '%title%')) {
                $v = '%title% %sep% %site%';
            }
            $vals[$f] = mb_substr($v, 0, $f === 'robots_extra' ? 5000 : 500);
        }
        Settings::set($vals);
        if ($tab === 'indexnow') {
            SearchEngines::indexNowKey();
        }
        Audit::log('seo.settings', $tab);
        flash('success', 'SEO settings saved.');
        redirect('admin/seo/settings?tab=' . $tab);
    }

    // ------------------------------------------------------------ Search Console hub

    public static function search(): void
    {
        Auth::requireAdmin();
        $engine = query('engine') === 'bing' ? 'bing' : 'google';
        $gPerf = null;
        $bPerf = null;
        if (SearchEngines::googleConnected() && $engine === 'google') {
            $gPerf = SearchEngines::googlePerformance((int) (query('days') ?: 28) === 90 ? 90 : 28);
        }
        if (SearchEngines::bingConnected() && $engine === 'bing') {
            $bPerf = SearchEngines::bingStats();
        }
        Admin::render('seo-search', 'searchconsole', [
            'engine' => $engine, 'gPerf' => $gPerf, 'bPerf' => $bPerf, 'steps' => $_SESSION['se_steps'] ?? null,
            'inspect' => $_SESSION['se_inspect'] ?? null, 'log' => DB::all('SELECT * FROM seo_log ORDER BY id DESC LIMIT 25'),
            'urls' => array_map(static fn($c) => abs_url(ltrim($c['path'], '/')), array_filter(SeoTools::content(), static fn($c) => !$c['noindex'])),
        ]);
        unset($_SESSION['se_steps'], $_SESSION['se_inspect']);
    }

    public static function googleClient(): void
    {
        Auth::requireAdmin();
        $id  = trim(post('gsc_client_id'));
        $sec = trim(post('gsc_client_secret'));
        if (!preg_match('/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', $id)) {
            flash('error', 'The Client ID should look like 1234567890-abc123.apps.googleusercontent.com.');
            redirect('admin/seo/search');
        }
        $vals = ['gsc_client_id' => $id];
        if ($sec !== '') {
            $vals['gsc_client_secret'] = $sec;
        }
        Settings::set($vals);
        Audit::log('seo.google_client', '', ['client_id' => $id]);
        if (Settings::get('gsc_client_secret') === '') {
            flash('error', 'Paste the Client secret too.');
            redirect('admin/seo/search');
        }
        self::googleConnect();
    }

    public static function googleConnect(): void
    {
        Auth::requireAdmin();
        if (!SearchEngines::googleReady()) {
            flash('error', 'Save your Google Client ID and Client secret first.');
            redirect('admin/seo/search');
        }
        $state = bin2hex(random_bytes(16));
        $_SESSION['gsc_state'] = ['v' => $state, 't' => time()];
        redirect(SearchEngines::googleAuthUrl($state));
    }

    public static function googleCallback(): void
    {
        Auth::requireAdmin();
        $st = $_SESSION['gsc_state'] ?? null;
        unset($_SESSION['gsc_state']);
        if (!$st || !hash_equals((string) $st['v'], query('state')) || time() - (int) $st['t'] > 900) {
            flash('error', 'The Google sign-in link expired or was not started here. Click "Connect with Google" again.');
            redirect('admin/seo/search');
        }
        if (query('error') !== '') {
            flash('error', query('error') === 'access_denied' ? 'You cancelled the Google sign-in.' : 'Google returned: ' . query('error'));
            redirect('admin/seo/search');
        }
        $err = SearchEngines::googleExchange(query('code'));
        if ($err !== '') {
            SearchEngines::log('google', 'connect', false, $err);
            flash('error', $err);
            redirect('admin/seo/search');
        }
        $_SESSION['se_steps'] = ['engine' => 'Google', 'steps' => SearchEngines::googleSetup()];
        Audit::log('seo.google_connect', (string) setting('gsc_site'));
        redirect('admin/seo/search');
    }

    public static function googleAction(): void
    {
        Auth::requireAdmin();
        switch (post('do')) {
            case 'setup':
                $_SESSION['se_steps'] = ['engine' => 'Google', 'steps' => SearchEngines::googleSetup()];
                break;
            case 'sitemap':
                $e = SearchEngines::googleSubmitSitemap();
                flash($e === '' ? 'success' : 'error', $e === '' ? 'Sitemap submitted to Google.' : $e);
                break;
            case 'refresh':
                $r = SearchEngines::googlePerformance(28, true);
                SearchEngines::googlePerformance(90, true);
                flash(is_array($r) ? 'success' : 'error', is_array($r) ? 'Search Console data refreshed.' : $r);
                break;
            case 'inspect':
                $url = trim(post('url'));
                if ((string) parse_url($url, PHP_URL_HOST) !== (string) parse_url(abs_url(''), PHP_URL_HOST)) {
                    flash('error', 'Enter an address on your own site.');
                    break;
                }
                $r = SearchEngines::googleInspect($url);
                is_array($r) ? $_SESSION['se_inspect'] = ['url' => $url, 'r' => $r] : flash('error', $r);
                break;
            case 'disconnect':
                SearchEngines::googleDisconnect();
                Audit::log('seo.google_disconnect');
                flash('success', 'Google Search Console disconnected and access revoked.');
                break;
        }
        redirect('admin/seo/search');
    }

    public static function bingAction(): void
    {
        Auth::requireAdmin();
        switch (post('do')) {
            case 'connect':
                $key = preg_replace('/\s+/', '', post('bing_api_key'));
                if (!preg_match('/^[A-Za-z0-9]{16,64}$/', (string) $key)) {
                    flash('error', 'Paste the API key from Bing Webmaster Tools → Settings → API access.');
                    break;
                }
                $_SESSION['se_steps'] = ['engine' => 'Bing', 'steps' => SearchEngines::bingConnect((string) $key)];
                Audit::log('seo.bing_connect', (string) setting('bing_site'));
                break;
            case 'verify':
                $_SESSION['se_steps'] = ['engine' => 'Bing', 'steps' => SearchEngines::bingVerify()];
                break;
            case 'refresh':
                $r = SearchEngines::bingStats(true);
                flash(is_array($r) ? 'success' : 'error', is_array($r) ? 'Bing data refreshed.' : $r);
                redirect('admin/seo/search?engine=bing');
            case 'disconnect':
                SearchEngines::bingDisconnect();
                Audit::log('seo.bing_disconnect');
                flash('success', 'Bing Webmaster Tools disconnected. Delete the API key in Bing if you no longer use it.');
                break;
        }
        redirect('admin/seo/search?engine=bing');
    }

    public static function indexNowAction(): void
    {
        Auth::requireAdmin();
        $own  = (string) parse_url(abs_url(''), PHP_URL_HOST);
        $urls = post('all') ? array_map(static fn($c) => abs_url(ltrim($c['path'], '/')), array_filter(SeoTools::content(), static fn($c) => !$c['noindex'])) : array_filter(array_map('trim', preg_split('/\s+/', post('urls'))), static fn($u) => (string) parse_url($u, PHP_URL_HOST) === $own);
        $urls = array_values(array_unique($urls));
        if (!$urls) {
            flash('error', 'Enter one or more full addresses on your site, one per line.');
            redirect('admin/seo/search#instant');
        }
        $msgs = [];
        $e = SearchEngines::indexNow($urls);
        $msgs[] = 'IndexNow: ' . ($e === '' ? 'sent ' . count($urls) . ' URL(s)' : $e);
        if (SearchEngines::bingConnected() && post('bing')) {
            $b = SearchEngines::bingSubmitUrls(array_slice($urls, 0, 100));
            $msgs[] = 'Bing URL submission: ' . ($b === '' ? 'sent' : $b);
        }
        Audit::log('seo.submit_urls', '', ['count' => count($urls)]);
        flash($e === '' ? 'success' : 'error', implode(' · ', $msgs));
        redirect('admin/seo/search#instant');
    }
}
