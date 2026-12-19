<?php
/**
 * Test-only mock of the documented NOWPayments, BTCPay Greenfield and MegaOTT endpoints.
 * Run: php -S 127.0.0.1:8091 tests/mock-server.php   State: sys_get_temp_dir()/iptv-mock.json
 * Behaviour switches (POST /_ctl {"megaott":"ok|ambiguous_create|ambiguous_extend|error401"}).
 */
$f = sys_get_temp_dir() . '/iptv-mock.json';
$st = is_file($f) ? json_decode(file_get_contents($f), true) : ['subs' => [], 'next' => 1000, 'np' => [], 'bt' => [], 'megaott' => 'ok', 'log' => []];
$save = function () use (&$st, $f) { file_put_contents($f, json_encode($st)); };
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$m = $_SERVER['REQUEST_METHOD'];
$raw = file_get_contents('php://input');
$in = json_decode($raw, true) ?: [];
if ($m === 'POST' && !$in) { parse_str($raw, $in); }
$st["log"][] = "$m $path " . ($_SERVER["HTTP_AUTHORIZATION"] ?? "-");
$out = function ($code, $data) use ($save) { $save(); http_response_code($code); header('Content-Type: application/json'); echo json_encode($data); exit; };
if ($path === '/_ctl') { foreach ($in as $k => $v) { $st[$k] = $v; } $out(200, ['ok' => true]); }
if ($path === '/_state') { $out(200, $st); }

// ---- NOWPayments
if (str_starts_with($path, '/np/v1/')) {
    if (!in_array($_SERVER['HTTP_X_API_KEY'] ?? '', ['np_test_key', $st['np_key'] ?? 'np_test_key'], true)) { $out(403, ['message' => 'Invalid api key']); }
    if ($m === 'GET' && $path === '/np/v1/merchant/coins') { $out(200, ['selectedCurrencies' => ['btc', 'usdttrc20', 'eth', 'ltc', 'usdterc20']]); }
    if ($m === 'POST' && $path === '/np/v1/invoice') {
        $id = (string) random_int(4000000000, 4999999999);
        $st['np'][$id] = $in;
        $out(200, ['id' => $id, 'order_id' => $in['order_id'], 'price_amount' => (string) $in['price_amount'], 'price_currency' => $in['price_currency'], 'invoice_url' => 'https://nowpayments.io/payment/?iid=' . $id]);
    }
    if ($m === 'GET' && preg_match('#^/np/v1/payment/(\d+)$#', $path, $mm)) {
        $p = $st['np_pay'][$mm[1]] ?? null;
        $p ? $out(200, $p) : $out(404, ['message' => 'not found']);
    }
}
// ---- BTCPay authorize page (the real one asks the user to log in and click Authorize)
if ($m === 'GET' && $path === '/api-keys/authorize') {
    $st['authorize_q'] = $_SERVER['QUERY_STRING'];
    $save();
    $to = htmlspecialchars($_GET['redirect'] ?? '', ENT_QUOTES);
    header('Content-Type: text/html');
    echo '<h1>Authorize ' . htmlspecialchars($_GET['applicationName'] ?? '') . '</h1><form method="post" action="' . $to . '"><input type="hidden" name="apiKey" value="bt_test_key"><input type="hidden" name="userId" value="u1"><input type="hidden" name="permissions[]" value="btcpay.store.cancreateinvoice"><button id="authorize">Authorize app</button></form>';
    exit;
}
// ---- BTCPay Greenfield
if (str_starts_with($path, '/api/v1/')) {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'token bt_test_key') { $out(401, ['message' => 'unauthorized']); }
    if ($m === 'POST' && preg_match('#^/api/v1/stores/([^/]+)/invoices$#', $path)) {
        $id = 'Inv' . bin2hex(random_bytes(6));
        $st['bt'][$id] = ['id' => $id, 'amount' => $in['amount'], 'currency' => $in['currency'], 'metadata' => $in['metadata'], 'status' => 'New', 'additionalStatus' => 'None', 'checkoutLink' => 'https://btcpay.example/i/' . $id];
        $out(200, $st['bt'][$id]);
    }
    if ($m === 'GET' && $path === '/api/v1/stores') { $out(200, $st['stores'] ?? [['id' => 'Store1', 'name' => 'Main store']]); }
    if ($m === 'POST' && preg_match('#^/api/v1/stores/([^/]+)/webhooks$#', $path, $mm)) {
        $st['webhook'] = ['store' => $mm[1]] + $in;
        $out(200, ['id' => 'WH' . substr(md5($raw), 0, 6), 'url' => $in['url'], 'enabled' => true, 'secret' => 'bt_wh_secret']);
    }
    if ($m === 'DELETE' && $path === '/api/v1/api-keys/current') { $st['revoked'] = true; $out(200, ['apiKey' => 'bt_test_key']); }
    if ($m === 'GET' && preg_match('#^/api/v1/invoices/([A-Za-z0-9]+)$#', $path, $mm)) {
        isset($st['bt'][$mm[1]]) ? $out(200, $st['bt'][$mm[1]]) : $out(404, ['message' => 'not found']);
    }
}
// ---- MegaOTT v1
if (str_starts_with($path, '/mo/')) {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer mo_test_token' || $st['megaott'] === 'error401') { $out(401, ['message' => 'Unauthenticated.']); }
    $fmt = fn($ts) => gmdate('Y-m-d H:i:s', $ts) . ' GMT+0000';
    $view = function ($s) use ($fmt) { $s['expiring_at'] = $fmt($s['exp']); unset($s['exp']); return $s; };
    if ($m === 'GET' && $path === '/mo/user') { $out(200, ['id' => 1, 'username' => 'reseller', 'credit' => 250]); }
    if ($m === 'GET' && $path === '/mo/packages') { $out(200, ['current_page' => 1, 'data' => [['id' => 11, 'name' => 'Full 1M', 'period' => 1, 'period_type' => 'month', 'max_connections' => 1], ['id' => 13, 'name' => 'Full 3M', 'period' => 3, 'period_type' => 'month', 'max_connections' => 1], ['id' => 16, 'name' => 'Full 6M', 'period' => 6, 'period_type' => 'month', 'max_connections' => 1], ['id' => 112, 'name' => 'Full 12M', 'period' => 12, 'period_type' => 'month', 'max_connections' => 1]], 'next_page_url' => null]); }
    $months = ['11' => 1, '13' => 3, '16' => 6, '112' => 12];
    if ($m === 'POST' && $path === '/mo/subscriptions') {
        foreach ($st['subs'] as $s) { if ($s['username'] === $in['username']) { $out(422, ['message' => 'The username has already been taken.']); } }
        $id = $st['next']++;
        $st['subs'][$id] = ['id' => $id, 'username' => $in['username'], 'password' => 'pw' . substr(md5((string) $id), 0, 8), 'dns_link' => 'http://line.example-dns.test:8080', 'max_connections' => (int) $in['max_connections'], 'package_id' => (int) $in['package_id'], 'exp' => time() + ($months[$in['package_id']] ?? 1) * 30 * 86400];
        if ($st['megaott'] === 'ambiguous_create') { $st['megaott'] = 'ok'; $out(502, ['message' => 'Bad gateway']); }
        $out(201, $view($st['subs'][$id]));
    }
    if ($m === 'GET' && $path === '/mo/subscriptions/by-username') {
        foreach ($st['subs'] as $s) { if ($s['username'] === ($_GET['username'] ?? '')) { $out(200, $view($s)); } }
        $out(404, ['message' => 'Not found']);
    }
    if (preg_match('#^/mo/subscriptions/(\d+)(/extend|/activate|/deactivate)?$#', $path, $mm)) {
        if (!isset($st['subs'][$mm[1]])) { $out(404, ['message' => 'Not found']); }
        $s = &$st['subs'][$mm[1]];
        if ($m === 'GET' && empty($mm[2])) { $out(200, $view($s)); }
        if ($m === 'POST' && ($mm[2] ?? '') === '/extend') {
            $s['exp'] = max($s['exp'], time()) + ($months[$in['package_id']] ?? 1) * 30 * 86400;
            $st['extends'] = ($st['extends'] ?? 0) + 1;
            if ($st['megaott'] === 'ambiguous_extend') { $st['megaott'] = 'ok'; $out(504, ['message' => 'Gateway timeout']); }
            $out(200, $view($s));
        }
        if ($m === 'POST') { $s['enabled'] = $mm[2] === '/activate'; $out(200, $view($s)); }
    }
}
// ---- Google OAuth (consent page simulates the user clicking "Allow")
if ($m === 'GET' && $path === '/g/auth') {
    $st['g_auth_q'] = $_GET; $save();
    $to = ($_GET['redirect_uri'] ?? '') . '?' . http_build_query(($st['g_deny'] ?? false) ? ['error' => 'access_denied', 'state' => $_GET['state'] ?? ''] : ['code' => 'g_code_1', 'state' => $_GET['state'] ?? '', 'scope' => $_GET['scope'] ?? '']);
    header('Content-Type: text/html');
    echo '<h1>Sign in with Google (mock)</h1><a id="allow" href="' . htmlspecialchars($to, ENT_QUOTES) . '">Allow</a>'; exit;
}
if ($m === 'POST' && $path === '/g/token') {
    if (($in['client_id'] ?? '') === '' || ($in['client_secret'] ?? '') !== 'GOCSPX-test-secret') { $out(401, ['error' => 'invalid_client', 'error_description' => 'The OAuth client was not found.']); }
    if (($in['grant_type'] ?? '') === 'authorization_code') {
        if (($in['code'] ?? '') !== 'g_code_1') { $out(400, ['error' => 'invalid_grant', 'error_description' => 'Bad Request']); }
        $st['g_redirect_uri'] = $in['redirect_uri'] ?? '';
        $out(200, ['access_token' => 'ya29.access1', 'expires_in' => 3599, 'refresh_token' => '1//refresh1', 'scope' => 'https://www.googleapis.com/auth/webmasters https://www.googleapis.com/auth/siteverification', 'token_type' => 'Bearer']);
    }
    if (($in['grant_type'] ?? '') === 'refresh_token' && ($in['refresh_token'] ?? '') === '1//refresh1') { $out(200, ['access_token' => 'ya29.access2', 'expires_in' => 3599, 'token_type' => 'Bearer']); }
    $out(400, ['error' => 'invalid_grant']);
}
if ($m === 'POST' && $path === '/g/revoke') { $st['g_revoked'] = $in['token'] ?? ''; $out(200, []); }
$gAuth = static function () use ($out) { if (!preg_match('#^Bearer ya29\.#', $_SERVER['HTTP_AUTHORIZATION'] ?? '')) { $out(401, ['error' => ['code' => 401, 'message' => 'Request had invalid authentication credentials.']]); } };
// ---- Site Verification API
if (str_starts_with($path, '/sv/')) {
    $gAuth();
    if ($m === 'POST' && $path === '/sv/token') { $st['sv_site'] = $in['site']['identifier'] ?? ''; $out(200, ['method' => 'META', 'token' => '<meta name="google-site-verification" content="mockVerify_AbC123-xyz" />']); }
    if ($m === 'POST' && $path === '/sv/webResource') { $st['sv_verified'] = true; $out(200, ['id' => rawurlencode($in['site']['identifier'] ?? ''), 'site' => $in['site'], 'owners' => ['owner@example.test']]); }
}
// ---- Search Console API
if (str_starts_with($path, '/gsc/')) {
    $gAuth();
    $st['gsc_sites'] = $st['gsc_sites'] ?? [];
    if ($m === 'GET' && $path === '/gsc/webmasters/v3/sites') { $out(200, $st['gsc_sites'] ? ['siteEntry' => array_map(static fn($u) => ['siteUrl' => $u, 'permissionLevel' => 'siteOwner'], $st['gsc_sites'])] : []); }
    if ($m === 'POST' && $path === '/gsc/v1/urlInspection/index:inspect') { $out(200, ['inspectionResult' => ['inspectionResultLink' => 'https://search.google.com/search-console/inspect', 'indexStatusResult' => ['verdict' => 'PASS', 'coverageState' => 'Submitted and indexed', 'robotsTxtState' => 'ALLOWED', 'indexingState' => 'INDEXING_ALLOWED', 'lastCrawlTime' => '2026-12-10T08:00:00Z', 'pageFetchState' => 'SUCCESSFUL', 'googleCanonical' => $in['inspectionUrl'] ?? '', 'crawledAs' => 'MOBILE'], 'mobileUsabilityResult' => ['verdict' => 'PASS']]]); }
    if (preg_match('#^/gsc/webmasters/v3/sites/([^/]+)(/.*)?$#', $_SERVER['REQUEST_URI'], $mm)) {
        $site = rawurldecode($mm[1]); $rest = $mm[2] ?? '';
        if ($m === 'PUT' && $rest === '') { if (empty($st['sv_verified'])) { $out(403, ['error' => ['code' => 403, 'message' => 'User does not have sufficient permission for site.']]); } $st['gsc_sites'][] = $site; $out(200, []); }
        if (!in_array($site, $st['gsc_sites'], true)) { $out(403, ['error' => ['code' => 403, 'message' => "User does not have sufficient permission for site '$site'."]]); }
        if ($m === 'PUT' && str_starts_with($rest, '/sitemaps/')) { $st['gsc_sitemap'] = rawurldecode(substr($rest, 10)); $out(204, null); }
        if ($m === 'GET' && $rest === '/sitemaps') { $out(200, isset($st['gsc_sitemap']) ? ['sitemap' => [['path' => $st['gsc_sitemap'], 'lastSubmitted' => '2026-12-18T10:00:00Z', 'isPending' => false, 'lastDownloaded' => '2026-12-18T11:00:00Z', 'warnings' => '0', 'errors' => '0', 'contents' => [['type' => 'web', 'submitted' => '24']]]]] : []); }
        if ($m === 'POST' && $rest === '/searchAnalytics/query') {
            $dim = $in['dimensions'][0] ?? 'date'; $rows = [];
            if ($dim === 'date') { for ($i = 27; $i >= 0; $i--) { $rows[] = ['keys' => [gmdate('Y-m-d', time() - ($i + 2) * 86400)], 'clicks' => 10 + $i % 7, 'impressions' => 200 + $i * 3, 'ctr' => 0.05, 'position' => 8.4]; } }
            if ($dim === 'query') { $rows = [['keys' => ['iptv subscription'], 'clicks' => 120, 'impressions' => 2400, 'ctr' => 0.05, 'position' => 6.2], ['keys' => ['best iptv service'], 'clicks' => 44, 'impressions' => 1900, 'ctr' => 0.023, 'position' => 11.8]]; }
            if ($dim === 'page') { $rows = [['keys' => [$site], 'clicks' => 150, 'impressions' => 3000, 'ctr' => 0.05, 'position' => 7.1]]; }
            if ($dim === 'country') { $rows = [['keys' => ['usa'], 'clicks' => 90, 'impressions' => 1500, 'ctr' => 0.06, 'position' => 7.0]]; }
            if ($dim === 'device') { $rows = [['keys' => ['MOBILE'], 'clicks' => 200, 'impressions' => 4000, 'ctr' => 0.05, 'position' => 8.0]]; }
            $out(200, ['rows' => $rows, 'responseAggregationType' => 'byProperty']);
        }
    }
}
// ---- Bing Webmaster JSON API (responses wrapped in "d")
if (str_starts_with($path, '/bing/')) {
    if (($_GET['apikey'] ?? '') !== 'BingKey1234567890abcdef') { $out(400, ['ErrorCode' => 3, 'Message' => 'ERROR!!! InvalidApiKey']); }
    $name = substr($path, 6); $st['bing_sites'] = $st['bing_sites'] ?? [];
    if ($m === 'GET' && $name === 'GetUserSites') { $out(200, ['d' => array_values($st['bing_sites'])]); }
    if ($m === 'POST' && $name === 'AddSite') { $st['bing_sites'][$in['siteUrl']] = ['__type' => 'Site:#Microsoft.Bing.Webmaster.Api', 'AuthenticationCode' => 'B1NGAUTHCODE0123456789ABCDEF0123', 'DnsVerificationCode' => 'abc', 'IsInIndex' => false, 'IsVerified' => false, 'Url' => $in['siteUrl']]; $out(200, ['d' => null]); }
    if ($m === 'POST' && $name === 'VerifySite') { if (isset($st['bing_sites'][$in['siteUrl']])) { $st['bing_sites'][$in['siteUrl']]['IsVerified'] = true; } $out(200, ['d' => true]); }
    if ($m === 'POST' && $name === 'SubmitFeed') { $st['bing_feed'] = $in['feedUrl'] ?? ''; $out(200, ['d' => null]); }
    if ($m === 'POST' && $name === 'SubmitUrlBatch') { $st['bing_urls'] = $in['urlList'] ?? []; $out(200, ['d' => null]); }
    if ($m === 'GET' && $name === 'GetRankAndTrafficStats') { $d = []; for ($i = 13; $i >= 0; $i--) { $d[] = ['__type' => 'RankAndTrafficStats:#Microsoft.Bing.Webmaster.Api', 'Clicks' => 3 + $i % 4, 'Date' => '/Date(' . ((time() - $i * 86400) * 1000) . '-0700)/', 'Impressions' => 40 + $i]; } $out(200, ['d' => $d]); }
    if ($m === 'GET' && $name === 'GetQueryStats') { $out(200, ['d' => [['__type' => 'QueryStats:#Microsoft.Bing.Webmaster.Api', 'AvgClickPosition' => 4, 'AvgImpressionPosition' => 6, 'Clicks' => 12, 'Date' => '/Date(' . (time() * 1000) . '-0700)/', 'Impressions' => 140, 'Query' => 'iptv plans']]]); }
}
// ---- IndexNow
if ($m === 'POST' && $path === '/indexnow') { $st['indexnow'][] = $in; $out(preg_match('/^[a-f0-9]{32}$/', $in['key'] ?? '') ? 202 : 403, null); }
// ---- PageSpeed Insights v5
if ($m === 'GET' && $path === '/psi') {
    $st['psi_q'] = $_SERVER['QUERY_STRING'];
    $mob = ($_GET['strategy'] ?? '') === 'MOBILE';
    $au = static fn($t, $s, $v, $extra = []) => ['title' => $t, 'score' => $s, 'displayValue' => $v, 'scoreDisplayMode' => 'numeric'] + $extra;
    $out(200, ['id' => $_GET['url'] ?? '', 'loadingExperience' => ['overall_category' => 'AVERAGE', 'metrics' => ['LARGEST_CONTENTFUL_PAINT_MS' => ['percentile' => 2600, 'category' => 'AVERAGE'], 'INTERACTION_TO_NEXT_PAINT' => ['percentile' => 180, 'category' => 'FAST'], 'CUMULATIVE_LAYOUT_SHIFT_SCORE' => ['percentile' => 5, 'category' => 'FAST']]],
        'lighthouseResult' => ['categories' => ['performance' => ['score' => $mob ? 0.74 : 0.95], 'accessibility' => ['score' => 0.92], 'best-practices' => ['score' => 1], 'seo' => ['score' => 1]],
        'audits' => ['first-contentful-paint' => $au('First Contentful Paint', 0.8, '1.9 s'), 'largest-contentful-paint' => $au('Largest Contentful Paint', 0.55, '3.1 s'), 'total-blocking-time' => $au('Total Blocking Time', 0.9, '120 ms'), 'cumulative-layout-shift' => $au('Cumulative Layout Shift', 1, '0.01'), 'speed-index' => $au('Speed Index', 0.85, '2.4 s'),
            'render-blocking-resources' => $au('Eliminate render-blocking resources', 0.4, 'Potential savings of 450 ms', ['details' => ['type' => 'opportunity']]), 'uses-optimized-images' => $au('Efficiently encode images', 0.6, 'Potential savings of 120 KiB', ['details' => ['type' => 'opportunity']])]]]);
}
$out(404, ['message' => 'mock: no route ' . $path]);
