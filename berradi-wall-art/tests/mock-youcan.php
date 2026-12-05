<?php

/*
 * Local stand-in for the YouCan Pay and YouCan Ship APIs, used ONLY by the automated HTTP tests
 * (tests/e2e.sh starts it and points YOUCAN_PAY_URL / YOUCAN_SHIP_URL to it). It answers with the
 * shapes documented by YouCan; nothing here is used by the shop itself.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$stateFile = sys_get_temp_dir() . '/bwa-mock-youcan-' . ($_SERVER['SERVER_PORT'] ?? '0') . '.json';
$state = is_file($stateFile) ? (array) json_decode((string) file_get_contents($stateFile), true) : [];
$body = (array) json_decode((string) file_get_contents('php://input'), true);
$save = function () use (&$state, $stateFile): void { file_put_contents($stateFile, json_encode($state)); };
$json = function (int $status, array $data): bool { http_response_code($status); header('Content-Type: application/json'); echo json_encode($data); return true; };

// test helpers: read the last requests, choose the next parcel status
if ($path === '/__state') {
    return $json(200, $state);
}
if ($path === '/__set') {
    $state['delivery_status'] = (int) ($_GET['delivery_status'] ?? 1);
    $save();
    return $json(200, ['ok' => true]);
}

// ---- YouCan Pay (sandbox) ----
if ($method === 'POST' && $path === '/sandbox/api/tokenize') {
    if (!str_starts_with((string) ($body['pri_key'] ?? ''), 'pri_sandbox_')) {
        return $json(422, ['success' => false, 'message' => 'invalid private key']);
    }
    $state['tokenize'] = $body;
    $save();
    return $json(200, ['transaction_id' => 'tx-pending', 'token' => ['id' => 'tok_e2e_' . preg_replace('/\W/', '', (string) $body['order_id'])]]);
}
if ($method === 'GET' && preg_match('#^/sandbox/payment-form/([\w\-]+)$#', $path, $m)) {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><title>YouCan Pay (test)</title><p>Formulaire de paiement de test ' . htmlspecialchars($m[1]) . ' — ' . htmlspecialchars((string) ($_GET['lang'] ?? '')) . '</p>';
    return true;
}
if ($method === 'GET' && preg_match('#^/sandbox/api/transactions/([\w\-]+)$#', $path, $m)) {
    if (!str_starts_with((string) ($_GET['pri_key'] ?? ''), 'pri_sandbox_') || empty($state['tokenize'])) {
        return $json(404, ['message' => 'not found']);
    }
    return $json(200, ['id' => $m[1], 'order_id' => $state['tokenize']['order_id'], 'status' => 1, 'amount' => $state['tokenize']['amount'],
        'currency' => 'MAD', 'base_currency' => null, 'base_amount' => null, 'created_at' => date('c')]);
}

// ---- YouCan Ship ----
if (str_starts_with($path, '/api/')) {
    $p = substr($path, 5);
    if ($p === 'auth/login') {
        return ($body['email'] ?? '') === 'atelier@exemple.ma' && ($body['password'] ?? '') === 'Ship2026!'
            ? $json(200, ['token' => 'jwt-e2e', 'as' => 'seller']) : $json(401, ['message' => 'Unauthorized']);
    }
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer jwt-e2e') {
        return $json(401, ['message' => 'Unauthenticated.']);
    }
    if ($p === 'addresses') {
        return $json(200, ['data' => [['id' => 31, 'full_name' => 'Atelier Berradi', 'address' => '7 rue des Artisans', 'city' => 'Casablanca']], 'meta' => []]);
    }
    if ($p === 'shipping-companies') {
        return $json(200, ['data' => [['id' => 4, 'name' => 'Livraison Express', 'shipping_price' => 30, 'return_price' => 10, 'is_enabled' => true]]]);
    }
    if ($p === 'cities') {
        return $json(200, ['data' => [['id' => '1', 'name' => 'Casablanca', 'zip_code' => '20000'], ['id' => '2', 'name' => 'Rabat', 'zip_code' => '10000'], ['id' => '3', 'name' => 'Marrakech', 'zip_code' => '40000']]]);
    }
    if ($method === 'POST' && $p === 'packages') {
        foreach (['pickup_address_id', 'money_collect_type', 'payment_method', 'shipping_company_id', 'customer_first_name', 'customer_last_name', 'customer_phone', 'customer_city', 'customer_address', 'package_value', 'collect_money'] as $f) {
            if (!isset($body[$f]) || $body[$f] === '') {
                return $json(422, ['message' => 'The given data was invalid.', 'errors' => [$f => ['The ' . $f . ' field is required.']]]);
            }
        }
        $state['package'] = $body;
        $state['delivery_status'] = 1;
        $save();
        return $json(201, ['data' => ['id' => 7001, 'ref' => $body['ref'] ?? null, 'delivery_status' => 1, 'delivery_price' => 30] + $body]);
    }
    if ($method === 'GET' && $p === 'packages/7001') {
        return $json(200, ['data' => ['id' => 7001, 'delivery_status' => (int) ($state['delivery_status'] ?? 1)]]);
    }
}
return $json(404, ['message' => 'Not Found']);
