<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Core\Database;
use App\Helpers\Money;
use App\Services\Auth;

/**
 * Order totals, identical for the cart page, the checkout page and order creation.
 *
 *   subtotal  = Σ line totals (current prices)
 *   discount  = complete product packs + pro account % + best automatic promotion + coupon (re-validated every time) + referral welcome discount + loyalty points,
 *               each on what is left of the goods amount (never below zero)
 *   shipping  = ShippingService (city, threshold on subtotal − discount, free-shipping coupon)
 *   tax (TVA) = on (subtotal − discount + shipping)
 *               prices entered TTC (default): tax is the included part, grand total unchanged
 *               prices entered HT: tax is added on top
 *   gift card = a payment on the grand total (to_pay = grand_total − gift card), not a discount
 *   payment   = v2.5 the chosen payment method may give a discount (last one, on the goods) or add a charge
 *               (on goods + gift wrap + shipping, taxed like them)
 */
final class CheckoutCalculator
{
    /**
     * @param list<array<string,mixed>> $lines
     * @return array{subtotal:string,discount:string,shipping:array<string,mixed>|null,shipping_total:string,tax_rate:string,tax_total:string,
     *               tax_included:bool,grand_total:string,coupon:?array<string,mixed>,coupon_error:?string,item_count:int,has_unavailable:bool}
     * @param array<string,mixed>|null $payment v2.5 chosen payment method row (PaymentRegistry::available()), for its charge / discount
     */
    public static function totals(array $cart, array $lines, ?string $city = null, ?string $email = null, ?array $payment = null): array
    {
        $available = array_values(array_filter($lines, fn ($l) => $l['available']));
        $subtotal = Money::add('0', ...array_map(fn ($l) => $l['line_total'], $available));
        $customer = Auth::customer();
        $email ??= $customer['email'] ?? $cart['email'] ?? null;
        $discounts = [];
        $left = Money::toCents($subtotal); // goods amount still to discount
        $freeShip = false;

        // 0. v2.3 product packs (complete packs in the cart) and the pro account discount
        foreach (\App\Services\Marketing\Bundles::discounts($available) as $bd) {
            $cents = min($left, $bd['cents']);
            if ($cents > 0) {
                $discounts[] = ['kind' => 'bundle', 'label' => (string) $bd['bundle']['name'] . ($bd['sets'] > 1 ? ' × ' . $bd['sets'] : ''), 'amount' => Money::fromCents($cents), 'id' => (int) $bd['bundle']['id']];
                $left -= $cents;
            }
        }
        $pro = \App\Services\Sales\Business::discountPercent($customer);
        if ($pro > 0 && $left > 0) {
            $cents = min($left, (int) floor($left * $pro / 100));
            if ($cents > 0) {
                $discounts[] = ['kind' => 'business', 'label' => rtrim(rtrim(number_format($pro, 2, '.', ''), '0'), '.'), 'amount' => Money::fromCents($cents)];
                $left -= $cents;
            }
        }

        // 1. automatic promotion (best one)
        $promo = \App\Services\Marketing\Promotions::best($available);
        if ($promo['promotion'] !== null && Money::toCents($promo['discount']) > 0) {
            $cents = min($left, Money::toCents($promo['discount']));
            $discounts[] = ['kind' => 'promotion', 'label' => (string) $promo['promotion']['name'], 'amount' => Money::fromCents($cents), 'id' => (int) $promo['promotion']['id']];
            $left -= $cents;
        }
        if ($promo['free_shipping']) {
            $freeShip = true;
        }

        // 2. coupon (re-validated every time)
        $coupon = null;
        $couponError = null;
        if (!empty($cart['coupon_id'])) {
            $code = (string) Database::instance()->value('SELECT code FROM coupons WHERE id = ?', [(int) $cart['coupon_id']]);
            $r = CouponService::evaluate($code, $available, Money::fromCents($left), $customer['id'] ?? null, $email);
            if ($r['ok']) {
                $coupon = $r['coupon'];
                $cents = min($left, Money::toCents($r['discount']));
                if ($cents > 0) {
                    $discounts[] = ['kind' => 'coupon', 'label' => (string) $coupon['code'], 'amount' => Money::fromCents($cents), 'id' => (int) $coupon['id']];
                }
                $left -= $cents;
                $freeShip = $freeShip || $r['free_shipping'];
            } else {
                $couponError = $r['error'];
            }
        }

        // 3. referral welcome discount (first order of a new customer)
        $referral = null;
        $referrer = \App\Services\Marketing\Loyalty::referrerOf($cart['referral_code'] ?? null);
        if ($referrer !== null && $left > 0 && \App\Services\Marketing\Loyalty::canUseReferral($referrer, isset($customer['id']) ? (int) $customer['id'] : null, $email)) {
            $cents = min($left, (int) floor($left * max(0, min(100, (int) setting('referral_discount_percent', 10))) / 100));
            $referral = ['referrer_id' => $referrer, 'code' => (string) $cart['referral_code']];
            if ($cents > 0) {
                $discounts[] = ['kind' => 'referral', 'label' => (string) $cart['referral_code'], 'amount' => Money::fromCents($cents)];
                $left -= $cents;
            }
        }

        // 4. loyalty points chosen by the customer
        $pointsUsed = 0;
        if (!empty($cart['use_points']) && $customer !== null && $left > 0) {
            $r = \App\Services\Marketing\Loyalty::redeemable((int) $customer['id'], $left);
            if ($r['points'] > 0) {
                $pointsUsed = $r['points'];
                $discounts[] = ['kind' => 'points', 'label' => (string) $r['points'], 'amount' => $r['discount']];
                $left -= Money::toCents($r['discount']);
            }
        }
        // 5. v2.5 discount of the payment method (e.g. −5 % by bank transfer)
        $pay = \App\Services\Payments\PaymentRegistry::adjustment($payment, max(0, $left), 0);
        if ($pay['discount'] > 0) {
            $discounts[] = ['kind' => 'payment', 'label' => (string) $payment['name'], 'amount' => Money::fromCents($pay['discount'])];
            $left -= $pay['discount'];
        }
        $discount = Money::sub($subtotal, Money::fromCents(max(0, $left)));
        $afterDiscount = Money::sub($subtotal, $discount);
        // v2.2 gift wrap (an extra line of the order, taxed like the goods)
        $wrap = !empty($cart['gift_wrap']) && (bool) setting('gift_wrap_enabled', false) && $available !== []
            ? Money::normalize((string) setting('gift_wrap_price', '0')) : '0.00';
        $shipping = $city !== null && trim($city) !== '' ? ShippingService::quote($city, $afterDiscount, $freeShip) : null;
        $shippingTotal = $shipping['price'] ?? '0.00';
        // v2.5 charge of the payment method (e.g. +15 DH cash on delivery)
        $fee = Money::fromCents(\App\Services\Payments\PaymentRegistry::adjustment($payment, 0, Money::toCents(Money::add($afterDiscount, $wrap, $shippingTotal)))['fee']);
        $base = Money::add($afterDiscount, $wrap, $shippingTotal, $fee);

        $taxEnabled = (bool) setting('tax_enabled', true);
        $rate = $taxEnabled ? (string) setting('tax_default_rate', '20') : '0';
        $included = (bool) setting('tax_prices_include_tax', true);
        if (!$taxEnabled || Money::toCents($base) === 0) {
            $tax = '0.00';
            $grand = $base;
        } elseif ($included) {
            $tax = Money::sub($base, Money::htFromTtc($base, $rate));
            $grand = $base;
        } else {
            $tax = Money::percent($base, $rate);
            $grand = Money::add($base, $tax);
        }
        // gift card: a means of payment (the total and its VAT do not change)
        $card = \App\Services\Marketing\GiftCards::usable(isset($cart['gift_card_id']) ? (int) $cart['gift_card_id'] : null);
        $cardAmount = $card !== null ? Money::fromCents(min(Money::toCents((string) $card['balance']), Money::toCents($grand))) : '0.00';
        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'discounts' => $discounts,
            'gift_wrap' => $wrap,
            'payment_fee' => $fee,
            'payment_method' => $payment,
            'promotion' => $promo['promotion'],
            'shipping_promotion' => $promo['shipping_promotion'],
            'points_used' => $pointsUsed,
            'referral' => $referral,
            'gift_card' => $card,
            'gift_card_amount' => $cardAmount,
            'to_pay' => Money::sub($grand, $cardAmount),
            'shipping' => $shipping,
            'shipping_total' => $shippingTotal,
            'tax_rate' => $rate,
            'tax_total' => $tax,
            'tax_included' => $included,
            'grand_total' => $grand,
            'coupon' => $coupon,
            'coupon_error' => $couponError,
            'item_count' => array_sum(array_map(fn ($l) => (int) $l['quantity'], $available)),
            'has_unavailable' => count($available) !== count($lines),
        ];
    }
}
