<?php
declare(strict_types=1);

namespace App;

/** Orders: creation with an immutable plan snapshot, and the single atomic "mark paid" path. */
final class Orders
{
    public static function create(array $user, array $plan, string $purpose, ?int $subscriptionId, string $gateway, string $nickname = '', ?array $promo = null, array $extra = []): array
    {
        do {
            $number = 'ORD-' . random_code(8);
        } while (DB::val('SELECT id FROM orders WHERE number = ?', [$number]));
        $snapshot = [
            'plan_id'     => (int) $plan['id'],
            'name'        => $plan['name'],
            'months'      => (int) $plan['months'],
            'price'       => (string) $plan['price'],
            'package_id'  => (string) $plan['package_id'],
            'connections' => (int) $plan['connections'],
            'nickname'    => mb_substr($nickname, 0, 80),
            'coupon'      => $promo ? $promo['coupon']['code'] : null,
            'discount'    => $promo ? (string) $promo['discount'] : '0',
            'captured_at' => now(),
        ] + $extra;
        $id = DB::insert('orders', [
            'number'          => $number,
            'user_id'         => (int) $user['id'],
            'plan_id'         => (int) $plan['id'],
            'plan_snapshot'   => json_encode($snapshot),
            'purpose'         => $purpose,
            'subscription_id' => $subscriptionId,
            'amount'          => $promo ? $promo['amount'] : $plan['price'],
            'coupon_code'     => $promo ? $promo['coupon']['code'] : null,
            'discount'        => $promo ? $promo['discount'] : 0,
            'currency'        => strtoupper((string) setting('currency', 'USD')),
            'status'          => 'pending',
            'gateway'         => $gateway,
            'source'          => mb_substr((string) ($_SESSION['first_src'] ?? ''), 0, 80),
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
        return DB::one('SELECT * FROM orders WHERE id = ?', [$id]);
    }

    public static function byNumber(string $number): ?array
    {
        return DB::one('SELECT * FROM orders WHERE number = ?', [$number]);
    }

    /**
     * Mark paid exactly once (conditional UPDATE), then queue provisioning.
     * Thank-you pages / return URLs never call this — only verified webhooks or staff.
     */
    public static function markPaid(array $order, string $source): bool
    {
        $n = DB::update('orders', ['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()], "id = ? AND status IN ('pending','awaiting_review','partially_paid')", [$order['id']]);
        if ($n !== 1) {
            return false;
        }
        Audit::log('order_paid', $order['number'], ['source' => $source], 0);
        Coupons::redeemed($order['coupon_code'] ?? null);
        if ($order['gateway'] !== 'gift' && (float) $order['amount'] > 0) {
            self::creditReferrer((int) $order['user_id']);
        }
        $fresh = DB::one('SELECT * FROM orders WHERE id = ?', [$order['id']]);
        if ($fresh['purpose'] === 'gift') {
            Gifts::issue($fresh);
        } else {
            Fulfillment::enqueue($fresh);
        }
        return true;
    }

    public static function statusLabel(string $s): string
    {
        return [
            'pending' => 'Awaiting payment', 'awaiting_review' => 'Payment being verified', 'paid' => 'Paid',
            'partially_paid' => 'Partially paid', 'cancelled' => 'Cancelled', 'expired' => 'Expired', 'refunded' => 'Refunded',
        ][$s] ?? ucfirst($s);
    }

    /** One-time referral credit on the referred customer's first paid order (atomic flag). */
    private static function creditReferrer(int $userId): void
    {
        $days = (int) setting('referral_days', '30');
        $u = DB::one('SELECT id, referred_by FROM users WHERE id = ?', [$userId]);
        if ($days <= 0 || !$u || !$u['referred_by'] || (int) $u['referred_by'] === $userId) {
            return;
        }
        if (DB::q('UPDATE users SET ref_rewarded = 1 WHERE id = ? AND ref_rewarded = 0', [$userId])->rowCount() !== 1) {
            return;
        }
        DB::q('UPDATE users SET reward_days = reward_days + ? WHERE id = ?', [$days, $u['referred_by']]);
        Audit::log('referral_credited', 'user#' . $u['referred_by'], ['days' => $days, 'from' => $userId], 0);
        Notify::user((int) $u['referred_by'], 'You earned ' . $days . ' reward days', 'A friend you invited made their first purchase. Contact support to apply your reward days to an account.', 'ref:' . $userId);
    }
}
