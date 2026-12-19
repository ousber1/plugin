<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Auth, Audit, Coupons, DB, Orders, RateLimit, Seo, View};
use App\Payments\{Gateway, NowPayments, BtcPay, ManualWallet};

/** Checkout → gateway redirect → order status page. Activation only after a verified payment. */
final class Checkout
{
    public static function show(string $slug): void
    {
        $u    = Auth::requireLogin();
        $plan = DB::one('SELECT * FROM plans WHERE slug = ? AND active = 1', [$slug]);
        if (!$plan) {
            redirect('pricing');
        }
        Seo::noindex('Checkout');
        $renewable = DB::all("SELECT * FROM subscriptions WHERE user_id = ? AND status IN ('active','expired') AND provider_id IS NOT NULL ORDER BY expires_at", [$u['id']]);
        $code  = strtoupper(mb_substr(query('coupon'), 0, 40));
        $promo = $code !== '' ? Coupons::check($code, $u, $plan, query('renew') !== '' ? 'renew' : (query('gift') === '1' ? 'gift' : 'new')) : null;
        View::render('account/checkout', ['user' => $u, 'active' => 'pricing', 'plan' => $plan, 'renewable' => $renewable, 'gateways' => Gateway::enabled(), 'target' => query('gift') === '1' ? 'gift' : query('renew'), 'code' => $code, 'promo' => $promo, 'notes' => [], 'unread' => 0], 'account');
    }

    public static function create(string $slug): void
    {
        $u    = Auth::requireLogin();
        $plan = DB::one('SELECT * FROM plans WHERE slug = ? AND active = 1', [$slug]);
        $gws  = Gateway::enabled();
        $gw   = post('gateway');
        if (!$plan || !isset($gws[$gw])) {
            flash('error', 'Please choose a payment method.');
            redirect('checkout/' . $slug);
        }
        if (!RateLimit::hit('checkout', 15, 600, 'u' . $u['id'])) {
            flash('error', 'Too many attempts. Please wait a few minutes.');
            redirect('checkout/' . $slug);
        }
        $target = post('target', 'new');
        $subId  = null;
        $purpose = 'new';
        $extra  = [];
        if ($target === 'gift') {
            $purpose = 'gift';
            $email   = trim(post('gift_email'));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash('error', 'Enter a valid email for the gift, or leave it empty.');
                redirect('checkout/' . $slug . '?gift=1');
            }
            $extra = ['gift_email' => mb_substr($email, 0, 190)];
        } elseif ($target !== 'new') {
            $sub = DB::one("SELECT * FROM subscriptions WHERE id = ? AND user_id = ? AND status IN ('active','expired')", [(int) $target, $u['id']]);
            if (!$sub) {
                flash('error', 'That account cannot be renewed.');
                redirect('checkout/' . $slug);
            }
            if (DB::val("SELECT id FROM jobs WHERE subscription_id = ? AND state IN ('pending','working','needs_review')", [$sub['id']])) {
                flash('error', 'This account already has an operation in progress.');
                redirect('checkout/' . $slug);
            }
            $subId   = (int) $sub['id'];
            $purpose = 'renew';
        }
        $promo = null;
        if (($code = strtoupper(trim(post('coupon')))) !== '') {
            $promo = Coupons::check($code, $u, $plan, $purpose);
            if (is_string($promo)) {
                flash('error', $promo);
                redirect('checkout/' . $slug);
            }
        }
        $order = Orders::create($u, $plan, $purpose, $subId, $gw, $purpose === 'gift' ? '' : post('nickname'), $promo, $extra);
        Audit::log('order_created', $order['number'], ['gateway' => $gw, 'purpose' => $purpose]);
        self::startPayment($order);
    }

    private static function startPayment(array $order): never
    {
        if ($order['gateway'] === 'manual') {
            redirect('order/' . $order['number']);
        }
        $r = $order['gateway'] === 'btcpay' ? BtcPay::createInvoice($order) : NowPayments::createInvoice($order);
        if (is_string($r)) {
            flash('error', $r);
            redirect('order/' . $order['number']);
        }
        DB::update('orders', ['gateway_ref' => $r['ref'], 'pay_url' => $r['url'], 'updated_at' => now()], 'id = ?', [$order['id']]);
        redirect($r['url']);
    }

    private static function owned(string $number): array
    {
        $u = Auth::requireLogin();
        $o = Orders::byNumber($number);
        if (!$o || ((int) $o['user_id'] !== (int) $u['id'] && $u['role'] !== 'admin')) {
            http_response_code(404);
            exit('Order not found');
        }
        return [$u, $o];
    }

    public static function order(string $number): void
    {
        [$u, $o] = self::owned($number);
        Seo::noindex('Order ' . $number);
        $sub = $o['subscription_id'] ? DB::one('SELECT * FROM subscriptions WHERE id = ?', [$o['subscription_id']]) : null;
        $job = DB::one('SELECT * FROM jobs WHERE order_id = ?', [$o['id']]);
        View::render('account/order', ['user' => $u, 'active' => 'orders', 'order' => $o, 'sub' => $sub, 'job' => $job, 'wallets' => ManualWallet::wallets(), 'notes' => [], 'unread' => 0], 'account');
    }

    /** JSON status for polling on the order page. */
    public static function status(string $number): void
    {
        [, $o] = self::owned($number);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $job = DB::one('SELECT state FROM jobs WHERE order_id = ?', [$o['id']]);
        echo json_encode(['status' => $o['status'], 'job' => $job['state'] ?? null]);
    }

    public static function txid(string $number): void
    {
        [, $o] = self::owned($number);
        $tx   = preg_replace('/[^A-Za-z0-9]/', '', post('txid'));
        $coin = mb_substr(post('coin'), 0, 60);
        if ($o['gateway'] !== 'manual' || $o['status'] !== 'pending' || strlen((string) $tx) < 10) {
            flash('error', 'Enter a valid transaction ID.');
            redirect('order/' . $number);
        }
        DB::update('orders', ['txid' => $tx, 'manual_coin' => $coin, 'status' => 'awaiting_review', 'updated_at' => now()], "id = ? AND status = 'pending'", [$o['id']]);
        Audit::log('txid_submitted', $number, ['coin' => $coin]);
        if ($to = (string) setting('support_email')) {
            \App\Mailer::send($to, 'Payment to verify: ' . $number, "Order $number — {$o['amount']} {$o['currency']} via $coin\nTXID: $tx\n\n" . abs_url('admin/orders/' . $number));
        }
        flash('success', 'Thanks! We are verifying your payment. Your account activates as soon as it is confirmed.');
        redirect('order/' . $number);
    }

    public static function payAgain(string $number): void
    {
        [, $o] = self::owned($number);
        if ($o['status'] !== 'pending') {
            redirect('order/' . $number);
        }
        if ($o['pay_url']) {
            redirect($o['pay_url']);
        }
        self::startPayment($o);
    }
}
