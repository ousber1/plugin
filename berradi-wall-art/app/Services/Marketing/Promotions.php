<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Core\Database;
use App\Helpers\Money;
use App\Services\Catalog\ProductFamily;

/**
 * Automatic promotions (no code to type): percent or fixed amount off, "buy X get Y free", free shipping, on the
 * whole shop, a category, a product or a family (wall art / gifts / laser), with a minimum amount or quantity and
 * dates. The best discount applies (never two automatic promotions at once); a coupon can still be added on top.
 */
final class Promotions
{
    public const TYPES = ['percent', 'fixed', 'buy_x_get_y', 'free_shipping'];
    public const SCOPES = ['all', 'category', 'product', 'family'];

    /** @var list<array<string,mixed>>|null */
    private static ?array $active = null;

    /** @return list<array<string,mixed>> */
    public static function active(): array
    {
        if (self::$active !== null) {
            return self::$active;
        }
        try {
            return self::$active = Database::instance()->fetchAll(
                'SELECT * FROM promotions WHERE is_active = 1 AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW()) ORDER BY id'
            );
        } catch (\PDOException) {
            return self::$active = []; // before the v2.0 update
        }
    }

    public static function forget(): void
    {
        self::$active = null;
    }

    /** Does the promotion cover this product (category id, product id, product type)? */
    public static function covers(array $promo, ?int $productId, ?int $categoryId, ?string $productType): bool
    {
        return match ($promo['scope']) {
            'category' => $categoryId !== null && $categoryId === (int) $promo['scope_id'],
            'product' => $productId !== null && $productId === (int) $promo['scope_id'],
            'family' => $productType !== null && ProductFamily::of($productType) === (string) $promo['scope_family'],
            default => true,
        };
    }

    private static function lineType(array $l): ?string
    {
        if (($l['kind'] ?? '') === 'design') {
            return 'canvas'; // photo builder: wall art
        }
        return isset($l['snapshot']['product_type']) ? (string) $l['snapshot']['product_type'] : null;
    }

    /**
     * Discount of one promotion on the cart lines (cents) and whether it gives free shipping.
     *
     * @param list<array<string,mixed>> $lines
     * @return array{discount:int,free_shipping:bool,eligible:int}
     */
    public static function evaluate(array $promo, array $lines): array
    {
        $amount = 0;
        $qty = 0;
        $units = [];
        foreach ($lines as $l) {
            if (empty($l['available']) || !self::covers($promo, isset($l['product_id']) ? (int) $l['product_id'] : null, isset($l['category_id']) ? (int) $l['category_id'] : null, self::lineType($l))) {
                continue;
            }
            $amount += Money::toCents((string) $l['line_total']);
            $qty += (int) $l['quantity'];
            for ($i = 0; $i < (int) $l['quantity']; $i++) {
                $units[] = Money::toCents((string) $l['unit_price']);
            }
        }
        $none = ['discount' => 0, 'free_shipping' => false, 'eligible' => $amount];
        if ($amount === 0) {
            return $none;
        }
        if ($promo['min_amount'] !== null && $amount < Money::toCents((string) $promo['min_amount'])) {
            return $none;
        }
        if ($promo['min_qty'] !== null && $qty < (int) $promo['min_qty']) {
            return $none;
        }
        $discount = match ($promo['promo_type']) {
            'percent' => Money::toCents(Money::percent(Money::fromCents($amount), (string) $promo['value'])),
            'fixed' => Money::toCents((string) $promo['value']),
            'buy_x_get_y' => self::buyXGetY($units, (int) $promo['buy_qty'], (int) $promo['get_qty']),
            default => 0,
        };
        return ['discount' => max(0, min($discount, $amount)), 'free_shipping' => $promo['promo_type'] === 'free_shipping', 'eligible' => $amount];
    }

    /** "Buy 2, get 1 free": in each group of X + Y items (most expensive first), the Y cheapest are free. */
    public static function buyXGetY(array $unitCents, int $buy, int $get): int
    {
        if ($buy < 1 || $get < 1) {
            return 0;
        }
        rsort($unitCents);
        $free = 0;
        foreach (array_chunk($unitCents, $buy + $get) as $group) {
            if (count($group) === $buy + $get) {
                $free += array_sum(array_slice($group, $buy));
            }
        }
        return $free;
    }

    /**
     * The best automatic promotion for these lines.
     *
     * @return array{promotion:?array<string,mixed>,discount:string,free_shipping:bool,shipping_promotion:?array<string,mixed>}
     */
    public static function best(array $lines): array
    {
        $best = null;
        $bestCents = 0;
        $ship = null;
        foreach (self::active() as $p) {
            if ($p['promo_type'] === 'free_shipping') {
                if ($ship === null && self::qualifies($p, $lines)) {
                    $ship = $p;
                }
                continue;
            }
            $r = self::evaluate($p, $lines);
            if ($r['discount'] > $bestCents) {
                $best = $p;
                $bestCents = $r['discount'];
            }
        }
        return ['promotion' => $best, 'discount' => Money::fromCents($bestCents), 'free_shipping' => $ship !== null, 'shipping_promotion' => $ship];
    }

    private static function qualifies(array $p, array $lines): bool
    {
        $amount = 0;
        $qty = 0;
        foreach ($lines as $l) {
            if (!empty($l['available']) && self::covers($p, isset($l['product_id']) ? (int) $l['product_id'] : null, isset($l['category_id']) ? (int) $l['category_id'] : null, self::lineType($l))) {
                $amount += Money::toCents((string) $l['line_total']);
                $qty += (int) $l['quantity'];
            }
        }
        return $amount > 0
            && ($p['min_amount'] === null || $amount >= Money::toCents((string) $p['min_amount']))
            && ($p['min_qty'] === null || $qty >= (int) $p['min_qty']);
    }

    /** Badge shown on product cards / product page ("−20 %", "2 achetés = 1 offert"), or null. */
    public static function badgeFor(array $product): ?string
    {
        foreach (self::active() as $p) {
            if ((string) $p['badge_text'] !== '' && self::covers($p, (int) $product['id'], isset($product['category_id']) ? (int) $product['category_id'] : null, (string) ($product['product_type'] ?? ''))) {
                return (string) $p['badge_text'];
            }
        }
        return null;
    }

    /** Human description of a promotion ("−15 % dès 300 DH", "2 achetés + 1 offert"). */
    public static function describe(array $p): string
    {
        $what = match ($p['promo_type']) {
            'percent' => __('promo.d_percent', ['value' => rtrim(rtrim((string) $p['value'], '0'), '.')]),
            'fixed' => __('promo.d_fixed', ['value' => money((string) $p['value'])]),
            'buy_x_get_y' => __('promo.d_bxgy', ['buy' => (int) $p['buy_qty'], 'get' => (int) $p['get_qty']]),
            default => __('promo.d_free_shipping'),
        };
        if ($p['min_amount'] !== null) {
            $what .= ' ' . __('promo.d_min_amount', ['amount' => money((string) $p['min_amount'])]);
        }
        if ($p['min_qty'] !== null) {
            $what .= ' ' . __('promo.d_min_qty', ['n' => (int) $p['min_qty']]);
        }
        return $what;
    }
}
