<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Core\Database;
use App\Helpers\Money;
use App\Services\ActivityLogger;

/**
 * Loyalty points and referrals.
 *
 *  - Customers with an account earn points when an order is DELIVERED (1 point per X DH of goods after discounts);
 *    they are taken back if the order is later cancelled or returned.
 *  - Points can be spent at checkout as a discount (value per point, minimum, at most N % of the goods).
 *    Points spent on a cancelled order are given back.
 *  - Referral: each customer has a code / link. A new customer (no previous order) using it gets a discount on the
 *    first order; when that order is delivered the referrer receives bonus points.
 *  Every movement is a signed row in loyalty_ledger: the balance is their sum.
 */
final class Loyalty
{
    public static function enabled(): bool
    {
        return (bool) setting('loyalty_enabled', false);
    }

    public static function referralEnabled(): bool
    {
        return (bool) setting('referral_enabled', false);
    }

    public static function balance(int $customerId): int
    {
        return (int) Database::instance()->value('SELECT COALESCE(SUM(points), 0) FROM loyalty_ledger WHERE customer_id = ?', [$customerId]);
    }

    /** DH value of N points (string money). */
    public static function value(int $points): string
    {
        return Money::fromCents((int) floor($points * Money::toCents((string) setting('loyalty_point_value', '0.10'))));
    }

    /** Points earned for an amount of goods (DH). */
    public static function pointsFor(string $goods): int
    {
        $per = max(1, (int) setting('loyalty_dh_per_point', 10));
        return max(0, intdiv(Money::toCents($goods), $per * 100));
    }

    /**
     * What a customer can spend now on goods worth $goodsCents.
     *
     * @return array{points:int,discount:string}
     */
    public static function redeemable(int $customerId, int $goodsCents): array
    {
        $none = ['points' => 0, 'discount' => '0.00'];
        $pointCents = Money::toCents((string) setting('loyalty_point_value', '0.10'));
        if (!self::enabled() || $pointCents <= 0 || $goodsCents <= 0) {
            return $none;
        }
        $balance = self::balance($customerId);
        if ($balance < max(1, (int) setting('loyalty_min_redeem', 100))) {
            return $none;
        }
        $capCents = (int) floor($goodsCents * max(0, min(100, (int) setting('loyalty_max_percent', 50))) / 100);
        $points = min($balance, intdiv($capCents, $pointCents));
        return $points > 0 ? ['points' => $points, 'discount' => Money::fromCents($points * $pointCents)] : $none;
    }

    public static function add(Database $db, int $customerId, int $points, string $kind, ?int $orderId = null, ?string $note = null, ?int $userId = null): void
    {
        if ($points === 0) {
            return;
        }
        $db->insert('loyalty_ledger', ['customer_id' => $customerId, 'points' => $points, 'kind' => $kind, 'order_id' => $orderId, 'note' => $note !== null ? mb_substr($note, 0, 255) : null, 'created_by' => $userId]);
    }

    private static function has(Database $db, int $orderId, string $kind): bool
    {
        return (int) $db->value('SELECT COUNT(*) FROM loyalty_ledger WHERE order_id = ? AND kind = ?', [$orderId, $kind]) > 0;
    }

    /** Order delivered: points for the customer, bonus for the referrer. Inside the caller's transaction; idempotent. */
    public static function onDelivered(Database $db, int $orderId): void
    {
        $o = $db->fetch('SELECT o.id, o.customer_id, o.subtotal, o.discount_total, c.is_guest FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.id = ?', [$orderId]);
        if ($o === null) {
            return;
        }
        if (self::enabled() && $o['customer_id'] !== null && (int) $o['is_guest'] === 0 && !self::has($db, $orderId, 'earn')) {
            self::add($db, (int) $o['customer_id'], self::pointsFor(Money::sub((string) $o['subtotal'], (string) $o['discount_total'])), 'earn', $orderId);
        }
        $ref = $db->fetch("SELECT * FROM referrals WHERE order_id = ? AND status = 'pending'", [$orderId]);
        if ($ref !== null) {
            $points = self::enabled() ? max(0, (int) setting('referral_reward_points', 200)) : 0;
            self::add($db, (int) $ref['referrer_id'], $points, 'referral', $orderId, 'Parrainage');
            $db->update('referrals', ['status' => 'rewarded', 'reward_points' => $points, 'rewarded_at' => date('Y-m-d H:i:s')], ['id' => (int) $ref['id']]);
        }
    }

    /** Order cancelled or returned: earned points taken back, spent points given back, referral cancelled. Idempotent. */
    public static function onCancelled(Database $db, int $orderId): void
    {
        $o = $db->fetch('SELECT customer_id, points_used FROM orders WHERE id = ?', [$orderId]);
        if ($o === null) {
            return;
        }
        foreach ($db->fetchAll("SELECT customer_id, SUM(points) AS p FROM loyalty_ledger WHERE order_id = ? AND kind IN ('earn','referral','reverse') GROUP BY customer_id", [$orderId]) as $r) {
            if ((int) $r['p'] > 0) {
                self::add($db, (int) $r['customer_id'], -(int) $r['p'], 'reverse', $orderId, 'Commande annulée / retournée');
            }
        }
        if ((int) $o['points_used'] > 0 && $o['customer_id'] !== null && !self::has($db, $orderId, 'refund')) {
            self::add($db, (int) $o['customer_id'], (int) $o['points_used'], 'refund', $orderId, 'Points rendus');
        }
        $db->query("UPDATE referrals SET status = 'cancelled' WHERE order_id = ? AND status = 'pending'", [$orderId]);
    }

    /** Manual correction by the staff. */
    public static function adjust(int $customerId, int $points, string $note, ?int $userId): void
    {
        $db = Database::instance();
        if ($points < 0 && self::balance($customerId) + $points < 0) {
            throw new \InvalidArgumentException(__('loyalty.err_negative'));
        }
        self::add($db, $customerId, $points, 'adjust', null, $note, $userId);
        ActivityLogger::log('loyalty.adjusted', 'customer', $customerId, null, ['points' => $points]);
    }

    // ------------------------------------------------------------------ referral

    /** The customer's referral code (created on first use). */
    public static function codeFor(int $customerId): string
    {
        $db = Database::instance();
        $code = $db->value('SELECT referral_code FROM customers WHERE id = ?', [$customerId]);
        if (is_string($code) && $code !== '') {
            return $code;
        }
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = 'AMI';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while ($db->value('SELECT id FROM customers WHERE referral_code = ?', [$code]) !== null);
        $db->update('customers', ['referral_code' => $code], ['id' => $customerId]);
        return $code;
    }

    /** Referrer of a code, or null. */
    public static function referrerOf(?string $code): ?int
    {
        $code = strtoupper(trim((string) $code));
        if (!preg_match('/^AMI[A-Z0-9]{6}$/', $code)) {
            return null;
        }
        $id = Database::instance()->value('SELECT id FROM customers WHERE referral_code = ? AND deleted_at IS NULL AND is_active = 1', [$code]);
        return $id !== null ? (int) $id : null;
    }

    /** Is this buyer a new customer who may use the referral code? */
    public static function canUseReferral(int $referrerId, ?int $customerId, ?string $email): bool
    {
        if (!self::referralEnabled() || $referrerId === $customerId) {
            return false;
        }
        $db = Database::instance();
        if ($email !== null && $email !== '' && mb_strtolower($email) === mb_strtolower((string) $db->value('SELECT email FROM customers WHERE id = ?', [$referrerId]))) {
            return false;
        }
        $previous = (int) $db->value(
            "SELECT COUNT(*) FROM orders WHERE status <> 'cancelled' AND (" . ($customerId !== null ? 'customer_id = ? OR ' : '') . 'LOWER(customer_email) = ?)',
            array_merge($customerId !== null ? [$customerId] : [], [mb_strtolower((string) $email)])
        );
        return $previous === 0;
    }
}
