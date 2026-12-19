<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{DB, Log, Orders};
use App\Payments\{NowPayments, BtcPay};

/**
 * Payment webhooks. Signatures are verified on the raw body, the payment is re-read from the
 * provider API, amounts/currency/order id are matched, and each event is stored once.
 */
final class Webhooks
{
    private static function reply(int $code, string $msg = 'ok'): never
    {
        http_response_code($code);
        header('Content-Type: text/plain');
        echo $msg;
        exit;
    }

    private static function record(string $gateway, string $key, ?int $orderId, string $status, bool $verified, string $payload): bool
    {
        return DB::q('INSERT IGNORE INTO payment_events (order_id, gateway, event_key, status, verified, payload, created_at) VALUES (?,?,?,?,?,?,?)', [$orderId, $gateway, mb_substr($key, 0, 120), mb_substr($status, 0, 40), $verified ? 1 : 0, mb_substr($payload, 0, 20000), now()])->rowCount() === 1;
    }

    public static function nowpayments(): void
    {
        $raw  = (string) file_get_contents('php://input');
        $data = NowPayments::verifySignature($raw, (string) ($_SERVER['HTTP_X_NOWPAYMENTS_SIG'] ?? ''));
        if ($data === null) {
            Log::error('NOWPayments IPN rejected: bad signature');
            self::reply(401, 'bad signature');
        }
        $paymentId = (string) ($data['payment_id'] ?? '');
        $fetched   = NowPayments::fetchPayment($paymentId);
        $api       = $fetched ?? $data; // Prefer the API's view; the HMAC-signed body is the fallback.
        $status    = (string) ($api['payment_status'] ?? '');
        $order     = Orders::byNumber((string) ($api['order_id'] ?? $data['order_id'] ?? ''));
        if (!$order || $order['gateway'] !== 'nowpayments') {
            self::reply(200, 'unknown order');
        }
        self::record('nowpayments', 'nowp:' . $paymentId . ':' . $status, (int) $order['id'], $status, $fetched !== null, $raw);
        $amountOk = abs((float) ($api['price_amount'] ?? 0) - (float) $order['amount']) < 0.01 && strtolower((string) ($api['price_currency'] ?? '')) === strtolower($order['currency']);
        if (in_array($status, NowPayments::paidStatuses(), true)) {
            if ($amountOk) {
                DB::update('orders', ['gateway_ref' => (string) ($api['invoice_id'] ?? $order['gateway_ref'])], 'id = ?', [$order['id']]);
                Orders::markPaid($order, 'nowpayments:' . $paymentId);
            } else {
                DB::update('orders', ['status' => 'partially_paid', 'updated_at' => now()], "id = ? AND status = 'pending'", [$order['id']]);
                Log::error('NOWPayments amount/currency mismatch for ' . $order['number']);
            }
        } elseif ($status === 'partially_paid') {
            DB::update('orders', ['status' => 'partially_paid', 'updated_at' => now()], "id = ? AND status = 'pending'", [$order['id']]);
        } elseif (in_array($status, ['expired', 'failed'], true)) {
            DB::update('orders', ['status' => 'expired', 'updated_at' => now()], "id = ? AND status = 'pending'", [$order['id']]);
        } elseif ($status === 'refunded') {
            DB::update('orders', ['status' => 'refunded', 'updated_at' => now()], 'id = ?', [$order['id']]);
            \App\Gifts::onRefund((int) $order['id']);
        }
        self::reply(200);
    }

    public static function btcpay(): void
    {
        $raw = (string) file_get_contents('php://input');
        if (!BtcPay::verifySignature($raw, (string) ($_SERVER['HTTP_BTCPAY_SIG'] ?? ''))) {
            Log::error('BTCPay webhook rejected: bad signature');
            self::reply(401, 'bad signature');
        }
        $evt     = json_decode($raw, true) ?: [];
        $invoice = BtcPay::fetchInvoice((string) ($evt['invoiceId'] ?? ''));
        if (!$invoice) {
            self::reply(200, 'invoice not found');
        }
        $order = Orders::byNumber((string) ($invoice['metadata']['orderId'] ?? ''));
        if (!$order || $order['gateway'] !== 'btcpay' || $order['gateway_ref'] !== (string) $invoice['id']) {
            self::reply(200, 'unknown order');
        }
        $status = (string) ($invoice['status'] ?? '');
        self::record('btcpay', 'btcpay:' . ($evt['deliveryId'] ?? sha1($raw)), (int) $order['id'], $status, true, $raw);
        $amountOk = abs((float) ($invoice['amount'] ?? 0) - (float) $order['amount']) < 0.01 && strtoupper((string) ($invoice['currency'] ?? '')) === strtoupper($order['currency']);
        if ($status === 'Settled' && $amountOk) {
            Orders::markPaid($order, 'btcpay:' . $invoice['id']);
        } elseif ($status === 'Settled' || (($invoice['additionalStatus'] ?? '') === 'PaidPartial')) {
            DB::update('orders', ['status' => 'partially_paid', 'updated_at' => now()], "id = ? AND status = 'pending'", [$order['id']]);
        } elseif (in_array($status, ['Expired', 'Invalid'], true)) {
            DB::update('orders', ['status' => 'expired', 'updated_at' => now()], "id = ? AND status = 'pending'", [$order['id']]);
        }
        self::reply(200);
    }
}
