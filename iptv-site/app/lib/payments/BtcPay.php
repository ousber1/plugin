<?php
declare(strict_types=1);

namespace App\Payments;

use App\Http;
use App\Log;

/**
 * BTCPay Server Greenfield API (verified against the official swagger.json, 2026-12):
 *  POST {server}/api/v1/stores/{storeId}/invoices  Authorization: token {key}
 *       body { amount, currency, metadata: { orderId }, checkout: { redirectURL } } → { id, checkoutLink, status }
 *  GET  {server}/api/v1/invoices/{invoiceId}  (older servers: /api/v1/stores/{storeId}/invoices/{invoiceId})
 *  status ∈ New, Processing, Settled, Expired, Invalid ; additionalStatus ∈ None, PaidLate, PaidPartial, Marked, Invalid, PaidOver
 *  Connect flow: browser → GET {server}/api-keys/authorize?applicationName&permissions=…&strict=true&redirect=URL
 *       → BTCPay form-POSTs apiKey, userId, permissions[] to URL. Then GET /api/v1/stores (canviewstoresettings)
 *       and POST /api/v1/stores/{storeId}/webhooks { url, enabled, automaticRedelivery, authorizedEvents } → { id, secret }
 *       (btcpay.store.webhooks.canmodifywebhooks). DELETE /api/v1/api-keys/current revokes the key.
 *  Webhook: header BTCPay-Sig = "sha256=" + hex HMAC-SHA256(webhook secret, raw body); body { deliveryId, type, invoiceId, storeId, metadata }
 */
final class BtcPay
{
    private static function server(): string
    {
        return rtrim((string) setting('btcpay_url'), '/');
    }

    private static function headers(?string $key = null): array
    {
        return ['Authorization: token ' . ($key ?? setting('btcpay_api_key')), 'Content-Type: application/json'];
    }

    public const PERMISSIONS = ['btcpay.store.canviewstoresettings', 'btcpay.store.cancreateinvoice', 'btcpay.store.canviewinvoices', 'btcpay.store.webhooks.canmodifywebhooks'];
    public const EVENTS = ['InvoiceReceivedPayment', 'InvoiceProcessing', 'InvoiceSettled', 'InvoiceExpired', 'InvoiceInvalid'];

    /** Server URL check: HTTPS only (plain HTTP only for hosts allowed in test config). */
    public static function validServer(string $url): ?string
    {
        $url = rtrim(trim($url), '/');
        $p   = parse_url($url);
        $ok  = $p && isset($p['host']) && !isset($p['user']) && !isset($p['query']) && !isset($p['fragment'])
            && (($p['scheme'] ?? '') === 'https' || (($p['scheme'] ?? '') === 'http' && in_array($p['host'], (array) (CONFIG['http_test_hosts'] ?? []), true)));
        return $ok ? $url : null;
    }

    /** Link that opens BTCPay's own "Authorize application" page. */
    public static function authorizeUrl(string $server, string $redirect): string
    {
        $q = 'applicationName=' . rawurlencode((string) setting('site_name')) . '&strict=true&selectiveStores=false&redirect=' . rawurlencode($redirect);
        foreach (self::PERMISSIONS as $perm) {
            $q .= '&permissions=' . rawurlencode($perm);
        }
        return $server . '/api-keys/authorize?' . $q;
    }

    /** @return array<string,string>|string  storeId => name, or an error */
    public static function stores(string $server, string $key): array|string
    {
        $r = Http::request('GET', $server . '/api/v1/stores', self::headers($key));
        if ($r['code'] !== 200 || !is_array($r['json'])) {
            return 'BTCPay did not accept the key (HTTP ' . $r['code'] . ($r['error'] ? ', ' . $r['error'] : '') . ').';
        }
        $out = [];
        foreach ($r['json'] as $st) {
            if (isset($st['id'])) {
                $out[(string) $st['id']] = (string) ($st['name'] ?? $st['id']);
            }
        }
        return $out ?: 'No store is available for this key. Create a store in BTCPay first.';
    }

    /** @return array{id:string, secret:string}|string */
    public static function createWebhook(string $server, string $key, string $store, string $url): array|string
    {
        $r = Http::request('POST', $server . '/api/v1/stores/' . rawurlencode($store) . '/webhooks', self::headers($key), (string) json_encode([
            'enabled' => true, 'automaticRedelivery' => true, 'url' => $url,
            'authorizedEvents' => ['everything' => false, 'specificEvents' => self::EVENTS],
        ]));
        if ($r['code'] === 200 && !empty($r['json']['id']) && !empty($r['json']['secret'])) {
            return ['id' => (string) $r['json']['id'], 'secret' => (string) $r['json']['secret']];
        }
        return 'Could not create the webhook (HTTP ' . $r['code'] . '). ' . mb_substr((string) ($r['json']['message'] ?? $r['json'][0]['message'] ?? ''), 0, 200);
    }

    public static function revokeKey(string $server, string $key): void
    {
        Http::request('DELETE', $server . '/api/v1/api-keys/current', self::headers($key));
    }

    /** @return array{url:string, ref:string}|string */
    public static function createInvoice(array $order): array|string
    {
        $store = rawurlencode((string) setting('btcpay_store'));
        $r     = Http::request('POST', self::server() . '/api/v1/stores/' . $store . '/invoices', self::headers(), json_encode([
            'amount'   => number_format((float) $order['amount'], 2, '.', ''),
            'currency' => strtoupper($order['currency']),
            'metadata' => ['orderId' => $order['number'], 'itemDesc' => json_decode($order['plan_snapshot'], true)['name'] ?? 'Subscription'],
            'checkout' => ['redirectURL' => abs_url('order/' . $order['number'])],
        ]));
        if ($r['code'] >= 200 && $r['code'] < 300 && !empty($r['json']['checkoutLink']) && !empty($r['json']['id'])) {
            return ['url' => (string) $r['json']['checkoutLink'], 'ref' => (string) $r['json']['id']];
        }
        Log::error('BTCPay invoice failed: HTTP ' . $r['code'] . ' ' . $r['error'] . ' ' . substr($r['body'], 0, 300));
        return 'The Bitcoin checkout is temporarily unavailable. Please try again or choose another method.';
    }

    public static function verifySignature(string $raw, string $header): bool
    {
        $secret = (string) setting('btcpay_webhook_secret');
        if ($secret === '' || !str_starts_with($header, 'sha256=')) {
            return false;
        }
        return hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), strtolower(trim($header)));
    }

    public static function fetchInvoice(string $invoiceId): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{6,64}$/', $invoiceId)) {
            return null;
        }
        $r = Http::request('GET', self::server() . '/api/v1/invoices/' . $invoiceId, self::headers());
        if ($r['code'] === 404) {
            $r = Http::request('GET', self::server() . '/api/v1/stores/' . rawurlencode((string) setting('btcpay_store')) . '/invoices/' . $invoiceId, self::headers());
        }
        return ($r['code'] === 200 && is_array($r['json'])) ? $r['json'] : null;
    }
}
