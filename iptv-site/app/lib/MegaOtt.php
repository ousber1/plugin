<?php
declare(strict_types=1);

namespace App;

/**
 * MegaOTT API v1 client (https://megaott.net/docs/): Bearer token, Accept: application/json.
 *  GET  /user · GET /packages · POST /subscriptions · GET /subscriptions/{id}
 *  GET  /subscriptions/by-username · POST /subscriptions/{id}/extend · POST /subscriptions/{id}/(de)activate
 * Every call returns ['outcome' => success|failed|ambiguous, 'data', 'error', 'code', 'permanent'].
 */
final class MegaOtt
{
    public static function base(): string
    {
        return rtrim((string) (CONFIG['megaott_api'] ?? setting('megaott_base', 'https://megaott.net/api/v1')), '/');
    }

    public static function live(): bool
    {
        return setting('prov_mode') === 'live' && setting('megaott_verified') === '1' && setting('megaott_token') !== '';
    }

    public static function call(string $method, string $path, array $params = []): array
    {
        $token = (string) setting('megaott_token');
        if ($token === '') {
            return ['outcome' => 'failed', 'data' => [], 'error' => 'MegaOTT token not configured.', 'code' => 0, 'permanent' => true];
        }
        $write = $method === 'POST';
        $url   = self::base() . $path . (!$write && $params ? '?' . http_build_query($params) : '');
        $r     = Http::request($method, $url, ['Authorization: Bearer ' . $token, 'Content-Type: application/x-www-form-urlencoded'], $write ? http_build_query($params) : null);
        $data  = $r['json'] ?? [];
        if ($r['errno'] !== 0 || $r['code'] === 0) {
            $out = Http::notSent($r['errno']) ? 'failed' : ($write ? 'ambiguous' : 'failed');
            return ['outcome' => $out, 'data' => [], 'error' => 'Transport: ' . $r['error'], 'code' => 0, 'permanent' => false];
        }
        if ($r['code'] >= 200 && $r['code'] < 300) {
            if (!is_array($r['json'])) {
                return ['outcome' => $write ? 'ambiguous' : 'failed', 'data' => [], 'error' => 'Non-JSON response', 'code' => $r['code'], 'permanent' => false];
            }
            if (isset($data['status']) && $data['status'] === false) {
                return ['outcome' => 'failed', 'data' => $data, 'error' => (string) ($data['message'] ?? 'Provider reported failure'), 'code' => $r['code'], 'permanent' => true];
            }
            return ['outcome' => 'success', 'data' => $data, 'error' => '', 'code' => $r['code'], 'permanent' => false];
        }
        $msg = (string) ($data['message'] ?? 'HTTP ' . $r['code']);
        if (in_array($r['code'], [400, 401, 403, 404, 409, 422], true)) {
            return ['outcome' => 'failed', 'data' => $data, 'error' => $msg, 'code' => $r['code'], 'permanent' => true];
        }
        return ['outcome' => $write ? 'ambiguous' : 'failed', 'data' => $data, 'error' => $msg, 'code' => $r['code'], 'permanent' => false];
    }

    public static function expiry(?string $v): string
    {
        $t = strtotime(trim(str_replace('GMT', '', (string) $v)));
        return $t ? gmdate('Y-m-d', $t) : '';
    }

    /** Normalize a subscription object into stored credentials. */
    public static function creds(array $s): array
    {
        $c = ['username' => (string) ($s['username'] ?? ''), 'password' => (string) ($s['password'] ?? ''), 'server' => (string) ($s['dns_link'] ?? ''), 'mac' => (string) ($s['mac_address'] ?? '')];
        if ($c['server'] && $c['username'] && $c['password']) {
            $c['m3u'] = rtrim($c['server'], '/') . '/get.php?username=' . rawurlencode($c['username']) . '&password=' . rawurlencode($c['password']) . '&type=m3u_plus&output=ts';
        }
        return array_filter($c, static fn($v) => $v !== '');
    }

    public static function packages(): array|string
    {
        $out = [];
        for ($page = 1; $page <= 10; $page++) {
            $r = self::call('GET', '/packages', ['page' => $page, 'per_page' => 100]);
            if ($r['outcome'] !== 'success') {
                return $out ?: $r['error'];
            }
            foreach ((array) ($r['data']['data'] ?? []) as $p) {
                if (isset($p['id'], $p['name'])) {
                    $out[(string) $p['id']] = $p['name'] . (isset($p['period'], $p['period_type']) ? " ({$p['period']} {$p['period_type']}, max {$p['max_connections']} conn.)" : '');
                }
            }
            if (empty($r['data']['next_page_url'])) {
                break;
            }
        }
        return $out;
    }
}
