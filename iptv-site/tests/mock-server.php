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
$out(404, ['message' => 'mock: no route ' . $path]);
