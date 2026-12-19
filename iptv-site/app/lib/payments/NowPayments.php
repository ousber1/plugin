<?php
declare(strict_types=1);

namespace App\Payments;

use App\Http;
use App\Log;

/**
 * NOWPayments (verified against the official Postman collection, 2026-12):
 *  POST {base}/invoice  header x-api-key  → { id, invoice_url, ... }
 *  GET  {base}/payment/{payment_id}       → { payment_status, order_id, price_amount, price_currency, actually_paid, ... }
 *  IPN: POST JSON, header x-nowpayments-sig = HMAC-SHA512(IPN secret, JSON of body with keys sorted recursively).
 *  Statuses: waiting, confirming, confirmed, sending, partially_paid, finished, failed, refunded, expired.
 */
final class NowPayments
{
    public static function base(): string
    {
        return rtrim((string) (CONFIG['nowpayments_api'] ?? 'https://api.nowpayments.io/v1'), '/');
    }

    /** @return array{url:string, ref:string}|string */
    public static function createInvoice(array $order): array|string
    {
        $r = Http::request('POST', self::base() . '/invoice', ['x-api-key: ' . setting('nowp_api_key'), 'Content-Type: application/json'], json_encode([
            'price_amount'       => (float) $order['amount'],
            'price_currency'     => strtolower($order['currency']),
            'order_id'           => $order['number'],
            'order_description'  => mb_substr(json_decode($order['plan_snapshot'], true)['name'] ?? 'Subscription', 0, 100),
            'ipn_callback_url'   => abs_url('webhook/nowpayments'),
            'success_url'        => abs_url('order/' . $order['number']),
            'cancel_url'         => abs_url('order/' . $order['number']),
            'is_fixed_rate'      => true,
            'is_fee_paid_by_user'=> false,
        ]));
        if ($r['code'] >= 200 && $r['code'] < 300 && !empty($r['json']['invoice_url']) && !empty($r['json']['id'])) {
            return ['url' => (string) $r['json']['invoice_url'], 'ref' => (string) $r['json']['id']];
        }
        Log::error('NOWPayments invoice failed: HTTP ' . $r['code'] . ' ' . $r['error'] . ' ' . substr($r['body'], 0, 300));
        return 'The crypto checkout is temporarily unavailable. Please try again or choose another method.';
    }

    /** Recursive key sort, as in the official PHP example. */
    private static function ksortRecursive(array &$a): void
    {
        ksort($a);
        foreach ($a as &$v) {
            if (is_array($v)) {
                self::ksortRecursive($v);
            }
        }
    }

    public static function verifySignature(string $raw, string $sig): ?array
    {
        $data = json_decode($raw, true);
        $secret = (string) setting('nowp_ipn_secret');
        if (!is_array($data) || $sig === '' || $secret === '') {
            return null;
        }
        self::ksortRecursive($data);
        $calc = hash_hmac('sha512', (string) json_encode($data, JSON_UNESCAPED_SLASHES), $secret);
        return hash_equals($calc, strtolower(trim($sig))) ? $data : null;
    }

    /** Re-read the payment from the API (never trust the callback body alone). */
    public static function fetchPayment(string $paymentId): ?array
    {
        if (!preg_match('/^\d{1,20}$/', $paymentId)) {
            return null;
        }
        $r = Http::request('GET', self::base() . '/payment/' . $paymentId, ['x-api-key: ' . setting('nowp_api_key')]);
        return ($r['code'] === 200 && is_array($r['json'])) ? $r['json'] : null;
    }

    /**
     * Checks an API key with GET /merchant/coins (read-only, x-api-key; lists the coins enabled in the account).
     * @return string[]|string coin tickers, or an error message
     */
    public static function checkKey(string $key): array|string
    {
        $r = Http::request('GET', self::base() . '/merchant/coins', ['x-api-key: ' . $key]);
        if ($r['code'] === 200 && is_array($r['json'])) {
            $list = $r['json']['selectedCurrencies'] ?? $r['json']['currencies'] ?? [];
            return array_values(array_filter(array_map(static fn($c) => is_array($c) ? (string) ($c['code'] ?? $c['currency'] ?? '') : (string) $c, (array) $list)));
        }
        if (in_array($r['code'], [401, 403], true)) {
            return 'NOWPayments rejected this API key. Copy it again from Settings → Payments → API keys.';
        }
        return 'Could not reach NOWPayments (HTTP ' . $r['code'] . ($r['error'] ? ', ' . $r['error'] : '') . '). Try again in a minute.';
    }

    /** Statuses that count as paid, per the admin setting ("finished" by default). */
    public static function paidStatuses(): array
    {
        return setting('nowp_accept') === 'confirmed' ? ['confirmed', 'sending', 'finished'] : ['finished'];
    }
}
