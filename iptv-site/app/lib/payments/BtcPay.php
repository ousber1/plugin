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
 *  Webhook: header BTCPay-Sig = "sha256=" + hex HMAC-SHA256(webhook secret, raw body); body { deliveryId, type, invoiceId, storeId, metadata }
 */
final class BtcPay
{
    private static function server(): string
    {
        return rtrim((string) setting('btcpay_url'), '/');
    }

    private static function headers(): array
    {
        return ['Authorization: token ' . setting('btcpay_api_key'), 'Content-Type: application/json'];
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
