<?php
declare(strict_types=1);

namespace App;

/** Promo codes: percent or fixed discounts, limits, dates, plan restrictions. */
final class Coupons
{
    /** @return array{coupon:array,discount:float,amount:float}|string */
    public static function check(string $code, array $user, array $plan, string $purpose = 'new'): array|string
    {
        $code = strtoupper(trim($code));
        if ($code === '' || !preg_match('/^[A-Z0-9_-]{2,40}$/', $code)) {
            return 'This promo code is not valid.';
        }
        $c = DB::one('SELECT * FROM coupons WHERE code = ? AND active = 1', [$code]);
        $now = now();
        if (!$c || ($c['starts_at'] && $c['starts_at'] > $now) || ($c['ends_at'] && $c['ends_at'] < $now)) {
            return 'This promo code is not valid or has expired.';
        }
        if ($c['max_uses'] !== null && (int) $c['used'] >= (int) $c['max_uses']) {
            return 'This promo code has been fully used.';
        }
        if ($c['plan_ids'] !== '' && !in_array((string) $plan['id'], explode(',', $c['plan_ids']), true)) {
            return 'This promo code does not apply to the ' . $plan['name'] . ' plan.';
        }
        if ($c['new_only'] && $purpose !== 'new') {
            return 'This promo code is for new accounts only.';
        }
        if ($c['once_per_user'] && DB::val("SELECT id FROM orders WHERE user_id = ? AND coupon_code = ? AND status = 'paid'", [$user['id'], $code])) {
            return 'You have already used this promo code.';
        }
        $price    = (float) $plan['price'];
        $discount = $c['type'] === 'percent' ? round($price * min(90, (float) $c['value']) / 100, 2) : min((float) $c['value'], $price);
        $amount   = round(max(1.0, $price - $discount), 2);
        return ['coupon' => $c, 'discount' => round($price - $amount, 2), 'amount' => $amount];
    }

    /** Count a use once the order is paid. */
    public static function redeemed(?string $code): void
    {
        if ($code) {
            DB::q('UPDATE coupons SET used = used + 1 WHERE code = ?', [$code]);
        }
    }
}
