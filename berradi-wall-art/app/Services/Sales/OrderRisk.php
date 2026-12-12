<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Core\Database;

/**
 * v3.3 cash-on-delivery risk of an order, from the shop's own history only (no outside service, no guess):
 * blocked number, earlier cancelled / returned orders of the same phone, another open order of the same phone in
 * the last 48 h, phone that is not a Moroccan number, high first order, many unanswered calls. Customers who already
 * received an order are trusted. Score 0–100: low < 20 ≤ medium < 50 ≤ high.
 */
final class OrderRisk
{
    public const LEVELS = ['low', 'medium', 'high'];

    /** Same key for "0662 11 22 33", "+212662112233" and "00212 662-112233". */
    public static function phoneKey(string $raw): string
    {
        return mb_substr(WhatsappMessages::phone($raw), 0, 20);
    }

    /** SQL expression giving the last 9 digits of orders.customer_phone (works on MySQL 5.7 / MariaDB 10.3). */
    private static function last9Sql(string $col = 'customer_phone'): string
    {
        $e = $col;
        foreach ([' ', '-', '.', '+', '(', ')', '/'] as $c) {
            $e = "REPLACE({$e}, '{$c}', '')";
        }
        return "RIGHT({$e}, 9)";
    }

    private static function last9(string $raw): string
    {
        return substr(preg_replace('/\D+/', '', $raw) ?? '', -9);
    }

    public static function isBlocked(string $phone): bool
    {
        $k = self::phoneKey($phone);
        if ($k === '') {
            return false;
        }
        try {
            return Database::instance()->value('SELECT phone FROM blocked_phones WHERE phone = ?', [$k]) !== null;
        } catch (\Throwable) {
            return false; // before the v3.3 migration
        }
    }

    public static function block(string $phone, ?string $reason, ?int $orderId, ?int $userId): bool
    {
        $k = self::phoneKey($phone);
        if (strlen($k) < 8) {
            return false;
        }
        Database::instance()->query('INSERT INTO blocked_phones (phone, reason, order_id, created_by) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE reason = VALUES(reason)', [$k, $reason !== null ? mb_substr($reason, 0, 255) : null, $orderId, $userId]);
        return true;
    }

    public static function unblock(string $phone): void
    {
        Database::instance()->query('DELETE FROM blocked_phones WHERE phone = ?', [self::phoneKey($phone)]);
    }

    /**
     * @param array<string,mixed> $order needs id, customer_phone, grand_total, shipping_country
     * @return array{score:int,level:string,signals:list<array{key:string,points:int,n?:int}>}
     */
    public static function assess(array $order): array
    {
        $db = Database::instance();
        $id = (int) ($order['id'] ?? 0);
        $phone = (string) ($order['customer_phone'] ?? '');
        $l9 = self::last9($phone);
        $signals = [];
        if (self::isBlocked($phone)) {
            $signals[] = ['key' => 'blocked', 'points' => 100];
        }
        $history = ['bad' => 0, 'delivered' => 0, 'open' => 0];
        if (strlen($l9) === 9) {
            $row = $db->fetch('SELECT SUM(status IN (\'cancelled\', \'returned\')) AS bad, SUM(status = \'delivered\') AS delivered,
                    SUM(status IN (\'new\', \'awaiting_confirmation\') AND created_at >= NOW() - INTERVAL 48 HOUR) AS open
                FROM orders WHERE id <> ? AND ' . self::last9Sql() . ' = ?', [$id, $l9]);
            $history = ['bad' => (int) ($row['bad'] ?? 0), 'delivered' => (int) ($row['delivered'] ?? 0), 'open' => (int) ($row['open'] ?? 0)];
        }
        if ($history['bad'] > 0) {
            $signals[] = ['key' => 'past_refused', 'points' => min(75, 25 * $history['bad']), 'n' => $history['bad']];
        }
        if ($history['open'] > 0) {
            $signals[] = ['key' => 'duplicate', 'points' => 30, 'n' => $history['open']];
        }
        $country = (string) ($order['shipping_country'] ?? 'MA');
        if ($country === 'MA' && !preg_match('/^212[5-7]\d{8}$/', WhatsappMessages::phone($phone))) {
            $signals[] = ['key' => 'phone_format', 'points' => 20];
        }
        $high = (string) setting('risk_high_amount', '1500.00');
        if ($history['delivered'] === 0 && $high !== '' && \App\Helpers\Money::toCents($high) > 0
            && \App\Helpers\Money::toCents((string) ($order['grand_total'] ?? '0')) >= \App\Helpers\Money::toCents($high)) {
            $signals[] = ['key' => 'high_amount', 'points' => 15];
        }
        if ($id > 0) {
            try {
                $noAnswer = (int) $db->value("SELECT COUNT(*) FROM order_calls WHERE order_id = ? AND outcome = 'no_answer'", [$id]);
            } catch (\Throwable) {
                $noAnswer = 0;
            }
            if ($noAnswer >= 3) {
                $signals[] = ['key' => 'no_answer', 'points' => 20, 'n' => $noAnswer];
            }
        }
        if ($history['delivered'] > 0) {
            $signals[] = ['key' => 'trusted', 'points' => -30, 'n' => $history['delivered']];
        }
        $score = max(0, min(100, array_sum(array_column($signals, 'points'))));
        return ['score' => $score, 'level' => $score >= 50 ? 'high' : ($score >= 20 ? 'medium' : 'low'), 'signals' => $signals];
    }
}
