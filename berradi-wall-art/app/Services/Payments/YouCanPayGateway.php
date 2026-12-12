<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\Logger;
use App\Core\Request;
use App\Helpers\Money;
use App\Services\Http\HttpClient;
use App\Services\Http\HttpException;

/**
 * YouCan Pay — hosted ("standalone") payment form.
 *
 * Flow (same calls as the official PHP SDK youcanpay/payment-sdk):
 *  1. start(): server-to-server POST {base}/tokenize with the private key, the amount in minor units (centimes),
 *     MAD, our order number, the customer's IP and the return URLs → token id;
 *     the browser is sent to https://youcanpay.com/[sandbox/]payment-form/{token}?lang=fr|ar (card data never
 *     touches this site);
 *  2. webhook "transaction.paid" (header X-YouCanPay-Signature = HMAC-SHA256 of the body with the private key)
 *     → verifyCallback() records the payment;
 *  3. back on success_url, confirmReturn() asks GET {base}/transactions/{id} with the private key (only when the
 *     return carries a transaction id): the payment is recorded only if YouCan Pay itself says it is paid,
 *     for this order, in MAD.
 * Sandbox: base https://youcanpay.com/sandbox/api/ and pri_sandbox_ / pub_sandbox_ keys.
 */
final class YouCanPayGateway implements PaymentGatewayInterface, ConfirmsOnReturn
{
    public const APP_URL = 'https://youcanpay.com/';

    /** @param array{private_key?:string,public_key?:string}|null $config */
    public function __construct(private ?array $config = null, private ?bool $testMode = null)
    {
        if ($this->config === null) {
            $method = PaymentRegistry::methodRow('youcanpay');
            $this->config = $method !== null ? PaymentRegistry::decryptConfig($method['config'] ?? null) : [];
            $this->testMode = $method !== null ? (bool) (int) $method['test_mode'] : true;
        }
        $this->testMode ??= true;
    }

    public function code(): string
    {
        return 'youcanpay';
    }

    public static function fields(): array
    {
        return [
            ['key' => 'private_key', 'label' => 'payment_methods.ycp_private_key', 'secret' => true, 'pattern' => '/^pri_[A-Za-z0-9_\-]{8,120}$/'],
            ['key' => 'public_key', 'label' => 'payment_methods.ycp_public_key', 'secret' => false, 'pattern' => '/^pub_[A-Za-z0-9_\-]{8,120}$/'],
        ];
    }

    public function isConfigured(): bool
    {
        $pri = (string) ($this->config['private_key'] ?? '');
        if (preg_match('/^pri_[A-Za-z0-9_\-]{8,120}$/', $pri) !== 1) {
            return false;
        }
        // sandbox keys only work in test mode and live keys only in live mode
        return str_starts_with($pri, 'pri_sandbox_') === $this->testMode;
    }

    /** Base of the provider (overridable with the YOUCAN_PAY_URL environment variable, like the official SDK). */
    private function appUrl(): string
    {
        $env = getenv('YOUCAN_PAY_URL');
        return is_string($env) && $env !== '' ? rtrim($env, '/') . '/' : self::APP_URL;
    }

    public function apiUrl(string $endpoint): string
    {
        return $this->appUrl() . ($this->testMode ? 'sandbox/api/' : 'api/') . $endpoint;
    }

    public function paymentFormUrl(string $token): string
    {
        return $this->appUrl() . ($this->testMode ? 'sandbox/' : '') . 'payment-form/' . rawurlencode($token);
    }

    public function start(array $order, string $accessToken): array
    {
        $amount = Money::normalize((string) ($order['balance_due'] ?? $order['grand_total']));
        $number = (string) $order['order_number'];
        $back = fn (string $result) => absolute_url('payment-return/youcanpay/' . $result . '/' . rawurlencode($number) . '/' . $accessToken);
        $body = [
            'pri_key' => (string) $this->config['private_key'],
            'amount' => (string) Money::toCents($amount),
            'currency' => 'MAD',
            'order_id' => $number,
            'success_url' => $back('ok'),
            'error_url' => $back('fail'),
            'customer_ip' => Request::current()?->ip() ?? '0.0.0.0',
            'customer' => array_filter([
                'name' => mb_substr((string) ($order['customer_name'] ?? ''), 0, 120),
                'address' => mb_substr((string) ($order['shipping_address'] ?? ''), 0, 190),
                'city' => mb_substr((string) ($order['shipping_city'] ?? ''), 0, 80),
                'country_code' => 'MA',
                'phone' => (string) ($order['customer_phone'] ?? ''),
                'email' => (string) ($order['customer_email'] ?? ''),
            ], fn ($v) => $v !== ''),
            'metadata' => ['order_number' => $number],
        ];
        try {
            $res = HttpClient::request('POST', $this->apiUrl('tokenize'), [], $body);
        } catch (HttpException $e) {
            Logger::warning('YouCan Pay unreachable', ['order' => $number, 'error' => $e->getMessage()]);
            throw new PaymentGatewayException(__('payment.gateway_down'));
        }
        $token = self::tokenId($res['json']);
        if ($res['status'] !== 200 || $token === null) {
            Logger::warning('YouCan Pay tokenize refused', ['order' => $number, 'status' => $res['status'], 'message' => is_array($res['json']) ? (string) ($res['json']['message'] ?? '') : '']);
            throw new PaymentGatewayException(__('payment.gateway_down'));
        }
        return [
            'action' => $this->paymentFormUrl($token),
            'method' => 'get',
            'fields' => ['lang' => locale() === 'ar' ? 'ar' : 'fr'],
            'amount' => $amount,
        ];
    }

    /** The token id: {"token":{"id":"..."}} (SDK) or {"token":"..."} (older docs). */
    public static function tokenId(mixed $json): ?string
    {
        if (!is_array($json)) {
            return null;
        }
        $t = $json['token'] ?? null;
        $id = is_array($t) ? ($t['id'] ?? null) : $t;
        return is_string($id) && preg_match('/^[A-Za-z0-9_\-]{4,120}$/', $id) ? $id : null;
    }

    /**
     * Amount from YouCan Pay in cents. A money object {"amount":"100.00"} or a decimal string is in dirhams; a bare
     * integer is in minor units (centimes), as sent to tokenize. When the order's expected amount is known and a
     * bare integer matches it in dirhams instead, that reading wins (format not stated everywhere in the docs).
     */
    public static function amountCents(mixed $v, ?int $expectedCents = null): ?int
    {
        if (is_array($v)) {
            $v = $v['amount'] ?? null;
        }
        if (is_int($v) || (is_string($v) && preg_match('/^\d{1,12}$/', $v))) {
            $minor = (int) $v;
            if ($expectedCents !== null && $minor !== $expectedCents && $minor * 100 === $expectedCents) {
                return $minor * 100;
            }
            return $minor;
        }
        if ((is_string($v) && preg_match('/^\d{1,10}[.,]\d{1,2}$/', $v)) || is_float($v)) {
            return Money::toCents(str_replace(',', '.', (string) $v));
        }
        return null;
    }

    /** paid = 1 (webhook / v1) or "paid" (v2). */
    public static function isPaid(mixed $status): bool
    {
        return $status === 1 || $status === '1' || (is_string($status) && strtolower($status) === 'paid');
    }

    /** Expected amount of an order (what was tokenized: the balance due). */
    private static function expectedCents(string $orderNumber): ?int
    {
        $due = \App\Core\Database::instance()->value('SELECT balance_due FROM orders WHERE order_number = ?', [$orderNumber]);
        return $due !== null ? Money::toCents((string) $due) : null;
    }

    public function verifyCallback(Request $request): array
    {
        $raw = $request->rawBody();
        $sig = strtolower(trim((string) $request->header('X-YouCanPay-Signature', '')));
        $key = (string) ($this->config['private_key'] ?? '');
        if (!$this->isConfigured() || $sig === '' || $raw === '') {
            return ['verified' => false, 'approved' => false, 'error' => 'missing signature or configuration'];
        }
        $data = json_decode($raw, true);
        $ok = hash_equals(hash_hmac('sha256', $raw, $key), $sig)
            // the official SDK signs json_encode() of the decoded payload
            || (is_array($data) && hash_equals(hash_hmac('sha256', (string) json_encode($data), $key), $sig));
        if (!$ok || !is_array($data)) {
            return ['verified' => false, 'approved' => false, 'error' => 'bad signature'];
        }
        if (array_key_exists('sandbox', $data) && (bool) $data['sandbox'] !== $this->testMode) {
            return ['verified' => false, 'approved' => false, 'error' => 'sandbox / live mismatch'];
        }
        $event = (string) ($data['event_name'] ?? '');
        $tx = (array) ($data['payload']['transaction'] ?? []);
        $number = (string) ($tx['order_id'] ?? ($data['payload']['metadata']['order_number'] ?? ''));
        if ($event !== 'transaction.paid' || $tx === []) {
            // other events (refunds, failures): acknowledged, nothing recorded
            return ['verified' => true, 'approved' => false, 'order_number' => $number, 'raw' => ['event' => $event, 'transaction_id' => (string) ($tx['id'] ?? '')]];
        }
        return $this->result($tx, $number, $event);
    }

    public function confirmReturn(Request $request, array $order): ?array
    {
        $id = (string) ($request->query('transaction_id') ?? $request->post()['transaction_id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9\-]{4,64}$/', $id) || !$this->isConfigured()) {
            return null; // no id: the webhook will record the payment
        }
        try {
            $res = HttpClient::request('GET', $this->apiUrl('transactions/' . rawurlencode($id)) . '?' . http_build_query(['pri_key' => (string) $this->config['private_key']]));
        } catch (HttpException $e) {
            Logger::warning('YouCan Pay unreachable on return', ['order' => $order['order_number'], 'error' => $e->getMessage()]);
            return null;
        }
        if ($res['status'] !== 200 || !is_array($res['json'])) {
            return ['verified' => false, 'approved' => false, 'error' => 'transaction not found (' . $res['status'] . ')'];
        }
        $tx = isset($res['json']['data']) && is_array($res['json']['data']) && isset($res['json']['data']['id']) ? $res['json']['data'] : $res['json'];
        if ((string) ($tx['id'] ?? '') !== $id) {
            return ['verified' => false, 'approved' => false, 'error' => 'other transaction'];
        }
        return $this->result($tx, (string) ($tx['order_id'] ?? ''), 'return');
    }

    /** @param array<string,mixed> $tx */
    private function result(array $tx, string $number, string $via): array
    {
        $currency = strtoupper((string) ($tx['currency'] ?? (is_array($tx['amount'] ?? null) ? ($tx['amount']['currency'] ?? '') : '')));
        if ($currency !== '' && $currency !== 'MAD') {
            // foreign card: the amount in dirhams is the base amount
            $currency = strtoupper((string) ($tx['base_currency'] ?? ''));
            $tx['amount'] = $tx['base_amount'] ?? null;
            if ($currency !== 'MAD') {
                return ['verified' => false, 'approved' => false, 'error' => 'currency'];
            }
        }
        $cents = self::amountCents($tx['amount'] ?? null, self::expectedCents($number));
        if ($cents === null || $cents <= 0) {
            return ['verified' => false, 'approved' => false, 'error' => 'amount'];
        }
        $id = (string) ($tx['id'] ?? '');
        return [
            'verified' => true,
            'approved' => self::isPaid($tx['status'] ?? null) && $id !== '',
            'order_number' => $number,
            'amount' => Money::fromCents($cents),
            'transaction_id' => 'youcanpay:' . $id,
            'raw' => ['via' => $via, 'transaction_id' => $id, 'status' => $tx['status'] ?? null, 'amount' => is_array($tx['amount'] ?? null) ? ($tx['amount']['amount'] ?? null) : ($tx['amount'] ?? null),
                'order_id' => $number, 'created_at' => $tx['created_at'] ?? null, 'paid_at' => $tx['paid_at'] ?? null],
        ];
    }

    public function reply(bool $verified, bool $approved): string
    {
        return $verified ? 'OK' : 'FAILURE';
    }
}
