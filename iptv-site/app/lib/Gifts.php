<?php
declare(strict_types=1);

namespace App;

/**
 * Gift subscriptions.
 *  - A paid order with purpose "gift" issues exactly one random, expiring, single-use code (UNIQUE order_id).
 *  - Redemption claims the code with one conditional UPDATE, so concurrent requests cannot both win.
 *  - The redeemer gets a zero-amount internal order that goes through the normal provisioning queue.
 */
final class Gifts
{
    public static function format(string $raw): string
    {
        return implode('-', str_split($raw, 4));
    }

    public static function normalise(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function issue(array $order): ?array
    {
        if (DB::val('SELECT id FROM gift_codes WHERE order_id = ?', [$order['id']])) {
            return null;
        }
        $snap  = json_decode((string) $order['plan_snapshot'], true) ?: [];
        $days  = (int) (Portal::get('gift_days_valid') ?: 365);
        for ($i = 0; $i < 5; $i++) {
            $code = random_code(12);
            try {
                DB::insert('gift_codes', [
                    'code' => $code, 'order_id' => $order['id'], 'buyer_id' => $order['user_id'], 'plan_id' => $order['plan_id'],
                    'plan_snapshot' => $order['plan_snapshot'], 'status' => 'issued', 'recipient_email' => (string) ($snap['gift_email'] ?? ''),
                    'expires_at' => gmdate('Y-m-d H:i:s', time() + $days * 86400), 'created_at' => now(),
                ]);
                break;
            } catch (\PDOException $e) {
                if (DB::val('SELECT id FROM gift_codes WHERE order_id = ?', [$order['id']])) {
                    return null; // another request issued it
                }
            }
        }
        $g = DB::one('SELECT * FROM gift_codes WHERE order_id = ?', [$order['id']]);
        if (!$g) {
            return null;
        }
        Audit::log('gift_issued', $order['number'], ['gift' => $g['id']], 0);
        Notify::user((int) $order['user_id'], 'Your gift code is ready', 'Find it in Referrals & Gifts. Share it with the person you are gifting.', 'gift:' . $g['id']);
        $to = (string) $g['recipient_email'];
        if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $site = (string) setting('site_name', 'Our service');
            Mailer::send($to, 'You received a gift from ' . $site, "Someone sent you a {$snap['name']} subscription ({$snap['months']} month(s)) to $site.\n\nYour gift code: " . self::format($g['code']) . "\nRedeem it here: " . abs_url('account/referrals#redeem') . "\n\nThe code expires on " . fmt_date($g['expires_at']) . '.');
        }
        return $g;
    }

    /**
     * Redeem for a new account ($target = 'new') or to renew one of the user's accounts (its id).
     * Returns the new order, or an error message.
     */
    public static function redeem(string $code, array $user, string $target): array|string
    {
        $code = self::normalise($code);
        $g    = strlen($code) >= 8 ? DB::one('SELECT * FROM gift_codes WHERE code = ?', [$code]) : null;
        if (!$g || $g['status'] === 'void') {
            return 'This gift code is not valid.';
        }
        if ($g['status'] === 'redeemed') {
            return 'This gift code has already been used.';
        }
        if (strtotime($g['expires_at'] . ' UTC') < time()) {
            return 'This gift code has expired.';
        }
        $subId = null;
        $purpose = 'new';
        if ($target !== 'new') {
            $sub = DB::one("SELECT * FROM subscriptions WHERE id = ? AND user_id = ? AND status IN ('active','expired') AND provider_id IS NOT NULL", [(int) $target, $user['id']]);
            if (!$sub) {
                return 'That account cannot be renewed.';
            }
            if (DB::val("SELECT id FROM jobs WHERE subscription_id = ? AND state IN ('pending','working','needs_review')", [$sub['id']])) {
                return 'This account already has an operation in progress.';
            }
            $subId = (int) $sub['id'];
            $purpose = 'renew';
        }
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $won = DB::update('gift_codes', ['status' => 'redeemed', 'redeemed_by' => $user['id'], 'redeemed_at' => now()], "id = ? AND status = 'issued' AND expires_at > ?", [$g['id'], now()]);
            if ($won !== 1) {
                $pdo->rollBack();
                return 'This gift code has already been used.';
            }
            $snap = json_decode((string) $g['plan_snapshot'], true) ?: [];
            $plan = ['id' => $g['plan_id'], 'name' => $snap['name'] ?? 'Gift', 'months' => $snap['months'] ?? 1, 'price' => '0.00', 'package_id' => $snap['package_id'] ?? '', 'connections' => $snap['connections'] ?? 1];
            $order = Orders::create($user, $plan, $purpose, $subId, 'gift', 'Gift', null);
            $s2 = json_decode($order['plan_snapshot'], true);
            $s2['gift_code_id'] = (int) $g['id'];
            DB::update('orders', ['plan_snapshot' => json_encode($s2), 'source' => 'gift'], 'id = ?', [$order['id']]);
            DB::update('gift_codes', ['redeemed_order_id' => $order['id']], 'id = ?', [$g['id']]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Log::error('Gift redemption failed: ' . Log::redact($e->getMessage()));
            return 'Something went wrong. Please try again.';
        }
        Audit::log('gift_redeemed', $order['number'], ['gift' => $g['id'], 'purpose' => $purpose], (int) $user['id']);
        Orders::markPaid(DB::one('SELECT * FROM orders WHERE id = ?', [$order['id']]), 'gift');
        if ((int) $g['buyer_id'] !== (int) $user['id']) {
            Notify::user((int) $g['buyer_id'], 'Your gift was redeemed', 'The gift code you bought has just been used.', 'giftr:' . $g['id'], false);
        }
        return DB::one('SELECT * FROM orders WHERE id = ?', [$order['id']]);
    }

    /** Refunded gift order: void the code if unused; a redeemed one is flagged for staff. */
    public static function onRefund(int $orderId): void
    {
        $g = DB::one('SELECT * FROM gift_codes WHERE order_id = ?', [$orderId]);
        if (!$g) {
            return;
        }
        if (DB::update('gift_codes', ['status' => 'void'], "id = ? AND status = 'issued'", [$g['id']]) === 1) {
            Audit::log('gift_voided', 'gift#' . $g['id'], ['reason' => 'order refunded'], 0);
        } elseif ($g['status'] === 'redeemed') {
            Audit::log('gift_refund_after_redeem', 'gift#' . $g['id'], ['order' => $g['redeemed_order_id']], 0);
            Log::info("Gift #{$g['id']} was refunded after it was redeemed — review the recipient's account.");
        }
    }
}
