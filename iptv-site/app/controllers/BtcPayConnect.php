<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Audit, Auth, Settings};
use App\Payments\BtcPay;

/**
 * "Connect BTCPay automatically": sends the admin to BTCPay's authorize page, receives the
 * API key on a one-time callback URL, picks the store and creates the webhook with its secret.
 */
final class BtcPayConnect
{
    private const BACK = 'admin/settings?tab=payments';

    public static function start(): void
    {
        Auth::requireAdmin();
        $server = BtcPay::validServer(post('btcpay_url'));
        if (!$server) {
            flash('error', 'Enter your BTCPay Server address, starting with https:// (for example https://btcpay.yourdomain.com).');
            redirect(self::BACK);
        }
        $state = bin2hex(random_bytes(24));
        Settings::set(['btcpay_url' => $server, 'btcpay_connect_state' => hash('sha256', $state) . '|' . (time() + 900)]);
        Audit::log('btcpay_connect_started', parse_url($server, PHP_URL_HOST));
        redirect(BtcPay::authorizeUrl($server, abs_url('btcpay-connect/' . $state)));
    }

    /** BTCPay form-POSTs here (cross-site, so no session cookie): authenticated by the one-time state in the URL. */
    public static function callback(string $state): void
    {
        [$hash, $exp] = array_pad(explode('|', (string) setting('btcpay_connect_state')), 2, '0');
        if ($hash === '' || (int) $exp < time() || !hash_equals($hash, hash('sha256', $state))) {
            http_response_code(403);
            exit('This connection link has expired. Go back to Settings and click “Connect BTCPay” again.');
        }
        Settings::set(['btcpay_connect_state' => '']); // Single use.
        $key    = preg_replace('/[^A-Za-z0-9_-]/', '', mb_substr((string) ($_POST['apiKey'] ?? ''), 0, 200));
        $server = (string) setting('btcpay_url');
        if ($key === '') {
            flash('error', 'BTCPay did not send an API key (the request was cancelled).');
            redirect(self::BACK);
        }
        $stores = BtcPay::stores($server, $key);
        if (is_string($stores)) {
            flash('error', $stores);
            redirect(self::BACK);
        }
        if (count($stores) === 1) {
            self::finish($server, $key, (string) array_key_first($stores));
        }
        Settings::set(['btcpay_pending_key' => $key, 'btcpay_pending_stores' => (string) json_encode($stores)]);
        flash('success', 'Connected. Choose which BTCPay store receives the payments.');
        redirect(self::BACK);
    }

    public static function chooseStore(): void
    {
        Auth::requireAdmin();
        $stores = json_decode((string) setting('btcpay_pending_stores'), true) ?: [];
        $key    = (string) setting('btcpay_pending_key');
        if ($key === '' || !isset($stores[post('store')])) {
            flash('error', 'Please connect again.');
            redirect(self::BACK);
        }
        self::finish((string) setting('btcpay_url'), $key, post('store'));
    }

    private static function finish(string $server, string $key, string $store): never
    {
        $hook = BtcPay::createWebhook($server, $key, $store, abs_url('webhook/btcpay'));
        if (is_string($hook)) {
            Settings::set(['btcpay_pending_key' => '', 'btcpay_pending_stores' => '']);
            flash('error', $hook);
            redirect(self::BACK);
        }
        Settings::set([
            'btcpay_api_key' => $key, 'btcpay_store' => $store, 'btcpay_webhook_secret' => $hook['secret'], 'btcpay_webhook_id' => $hook['id'],
            'pay_btcpay' => '1', 'btcpay_pending_key' => '', 'btcpay_pending_stores' => '',
        ]);
        Audit::log('btcpay_connected', $store, ['host' => parse_url($server, PHP_URL_HOST), 'webhook' => $hook['id']]);
        flash('success', 'BTCPay Server is connected: API key saved, webhook created and Bitcoin payments enabled.');
        redirect(self::BACK);
    }

    public static function disconnect(): void
    {
        Auth::requireAdmin();
        if ($key = (string) setting('btcpay_api_key')) {
            BtcPay::revokeKey((string) setting('btcpay_url'), $key);
        }
        Settings::set(['btcpay_api_key' => '', 'btcpay_webhook_secret' => '', 'btcpay_webhook_id' => '', 'btcpay_store' => '', 'pay_btcpay' => '0', 'btcpay_pending_key' => '', 'btcpay_pending_stores' => '']);
        Audit::log('btcpay_disconnected', '');
        flash('success', 'BTCPay disconnected and its API key revoked.');
        redirect(self::BACK);
    }
}
