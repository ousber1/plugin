<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Audit, Auth, Settings};
use App\Payments\NowPayments;

/**
 * "Connect NOWPayments". NOWPayments has no OAuth/authorize flow: the API key and IPN secret are created
 * in its dashboard. This verifies the pasted key live (GET /merchant/coins), then saves both encrypted
 * and enables the method. The IPN URL is sent with every invoice (ipn_callback_url), so nothing else
 * has to be configured in the dashboard.
 */
final class NowPaymentsConnect
{
    private const BACK = 'admin/settings?tab=payments';

    public static function connect(): void
    {
        Auth::requireAdmin();
        $key    = trim((string) ($_POST['nowp_api_key'] ?? '')) ?: (string) setting('nowp_api_key');
        $secret = trim((string) ($_POST['nowp_ipn_secret'] ?? '')) ?: (string) setting('nowp_ipn_secret');
        if ($key === '' || $secret === '') {
            flash('error', 'Paste both the API key and the IPN secret from your NOWPayments dashboard.');
            redirect(self::BACK);
        }
        if (!preg_match('/^[A-Za-z0-9-]{10,100}$/', $key) || strlen($secret) < 8 || strlen($secret) > 200) {
            flash('error', 'That does not look like a NOWPayments API key / IPN secret. Copy them again.');
            redirect(self::BACK);
        }
        $coins = NowPayments::checkKey($key);
        if (is_string($coins)) {
            flash('error', $coins);
            redirect(self::BACK);
        }
        Settings::set(['nowp_api_key' => $key, 'nowp_ipn_secret' => $secret, 'pay_nowpayments' => '1', 'nowp_coins' => implode(',', array_slice($coins, 0, 60)), 'nowp_checked_at' => now()]);
        Audit::log('nowpayments_connected', '', ['coins' => count($coins)]);
        flash('success', 'NOWPayments is connected and enabled' . ($coins ? ' — ' . count($coins) . ' coins available.' : '.'));
        redirect(self::BACK);
    }

    public static function test(): void
    {
        Auth::requireAdmin();
        $coins = NowPayments::checkKey((string) setting('nowp_api_key'));
        if (is_string($coins)) {
            flash('error', $coins);
        } else {
            Settings::set(['nowp_coins' => implode(',', array_slice($coins, 0, 60)), 'nowp_checked_at' => now()]);
            flash('success', 'NOWPayments connection works — ' . count($coins) . ' coins available.');
        }
        redirect(self::BACK);
    }

    public static function disconnect(): void
    {
        Auth::requireAdmin();
        Settings::set(['nowp_api_key' => '', 'nowp_ipn_secret' => '', 'pay_nowpayments' => '0', 'nowp_coins' => '', 'nowp_checked_at' => '']);
        Audit::log('nowpayments_disconnected', '');
        flash('success', 'NOWPayments disconnected. Delete the API key in your NOWPayments dashboard too if you no longer need it.');
        redirect(self::BACK);
    }
}
