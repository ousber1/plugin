<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Core\Database;
use App\Helpers\Money;
use App\Services\CatalogService;
use App\Services\TranslationService;

/**
 * v2.3 product packs ("Lot Maman : mug + coussin + cadre, −15 %") and upsells.
 *
 * A pack is a list of products (optionally one size), each with a quantity. When the cart holds a complete pack,
 * the pack discount is applied on the price of those items (several complete sets = several discounts).
 * Each cart unit counts in one pack only. Personalised items count too: the customer adds them one by one with
 * their photo / text, the discount appears as soon as the pack is complete.
 *
 * Upsells:
 *   - "Souvent achetés ensemble" on the product page: the packs of the product, else the products most often
 *     ordered with it (real orders of the last 12 months), else its related products;
 *   - "Complétez votre commande" in the cart: the missing items of a started pack, then the add-ons chosen by the
 *     owner (Marketing → Packs & ventes additionnelles: gift box, extra print…).
 */
final class Bundles
{
    public const MAX_ITEMS = 6;
    private static ?array $active = null;

    /** @return list<array<string,mixed>> active packs with their items */
    public static function active(): array
    {
        if (self::$active !== null) {
            return self::$active;
        }
        $db = Database::instance();
        $rows = $db->fetchAll(
            'SELECT * FROM bundles WHERE is_active = 1 AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW())
             ORDER BY discount_percent DESC, id'
        );
        $rows = TranslationService::apply('bundle', $rows, ['name', 'description']);
        foreach ($rows as &$b) {
            $b['items'] = $db->fetchAll('SELECT product_id, product_variant_id, quantity FROM bundle_items WHERE bundle_id = ? ORDER BY sort_order, id', [(int) $b['id']]);
        }
        unset($b);
        return self::$active = array_values(array_filter($rows, fn ($b) => count($b['items']) >= 2));
    }

    public static function forget(): void
    {
        self::$active = null;
    }

    private static function matches(array $item, array $line): bool
    {
        return ($line['kind'] ?? '') === 'product' && !empty($line['available'])
            && (int) $line['product_id'] === (int) $item['product_id']
            && ($item['product_variant_id'] === null || (int) ($line['variant_id'] ?? 0) === (int) $item['product_variant_id']);
    }

    /**
     * Pack discounts on the cart lines.
     *
     * @param list<array<string,mixed>> $lines
     * @return list<array{bundle:array<string,mixed>,sets:int,cents:int}>
     */
    public static function discounts(array $lines): array
    {
        $left = []; // units of each line not yet used by a pack
        foreach ($lines as $i => $l) {
            $left[$i] = (int) ($l['quantity'] ?? 0);
        }
        $out = [];
        foreach (self::active() as $b) {
            // how many complete sets
            $sets = PHP_INT_MAX;
            foreach ($b['items'] as $it) {
                $have = 0;
                foreach ($lines as $i => $l) {
                    if (self::matches($it, $l)) {
                        $have += $left[$i];
                    }
                }
                $sets = min($sets, intdiv($have, max(1, (int) $it['quantity'])));
            }
            if ($sets < 1 || $sets === PHP_INT_MAX) {
                continue;
            }
            // price of the units used (the cheapest matching units first, so the discount is never overstated)
            $cents = 0;
            foreach ($b['items'] as $it) {
                $need = $sets * max(1, (int) $it['quantity']);
                $cand = [];
                foreach ($lines as $i => $l) {
                    if (self::matches($it, $l) && $left[$i] > 0) {
                        $cand[$i] = Money::toCents((string) $l['unit_price']);
                    }
                }
                asort($cand);
                foreach ($cand as $i => $unit) {
                    $take = min($need, $left[$i]);
                    $cents += $take * $unit;
                    $left[$i] -= $take;
                    $need -= $take;
                    if ($need === 0) {
                        break;
                    }
                }
            }
            $disc = (int) round($cents * (float) $b['discount_percent'] / 100);
            if ($disc > 0) {
                $out[] = ['bundle' => $b, 'sets' => $sets, 'cents' => $disc];
            }
        }
        return $out;
    }

    /**
     * Pack with its products for display (title, image, price of the chosen or default size, link, can be added in one click).
     *
     * @return array<string,mixed>|null
     */
    public static function present(array $b): ?array
    {
        $items = [];
        $full = 0;
        foreach ($b['items'] as $it) {
            $p = self::buyable((int) $it['product_id'], $it['product_variant_id'] !== null ? (int) $it['product_variant_id'] : null);
            if ($p === null) {
                return null; // a product of the pack is not sold any more: the pack is not shown
            }
            $p['quantity'] = (int) $it['quantity'];
            $full += Money::toCents($p['unit_price']) * $p['quantity'];
            $items[] = $p;
        }
        $price = $full - (int) round($full * (float) $b['discount_percent'] / 100);
        return [
            'id' => (int) $b['id'], 'name' => (string) $b['name'], 'description' => (string) ($b['description'] ?? ''),
            'percent' => rtrim(rtrim(number_format((float) $b['discount_percent'], 2, '.', ''), '0'), '.'),
            'items' => $items, 'full' => Money::fromCents($full), 'price' => Money::fromCents($price), 'saving' => Money::fromCents($full - $price),
            'one_click' => !in_array(false, array_column($items, 'one_click'), true),
        ];
    }

    /**
     * A product as it can be suggested: price of the given (or default) size, whether it can go in the cart without
     * choosing anything (no photo / text to give, no size to choose).
     *
     * @return array<string,mixed>|null
     */
    public static function buyable(int $productId, ?int $variantId = null): ?array
    {
        $db = Database::instance();
        if ($variantId === null) {
            $hasVariants = (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND is_active = 1', [$productId]);
            if ($hasVariants > 0) {
                $variantId = (int) $db->value('SELECT id FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY is_default DESC, sort_order, id LIMIT 1', [$productId]);
            }
            $fixed = $hasVariants <= 1;
        } else {
            $fixed = true;
        }
        $info = CatalogService::purchasable($productId, $variantId ?: null);
        if ($info === null) {
            return null;
        }
        $needsInput = $info['is_customizable'] || (int) $db->value('SELECT COUNT(*) FROM product_personalization_fields WHERE product_id = ? AND is_required = 1', [$productId]) > 0;
        $out = !$info['track_stock'] || $info['stock'] > 0;
        return [
            'product_id' => $productId, 'variant_id' => $info['variant_id'], 'title' => $info['title'], 'variant_name' => (string) ($info['variant_name'] ?? ''),
            'image' => $info['image'] ? upload_url((string) $info['image']) : null, 'url' => route('product.show', ['slug' => $info['slug']]),
            'unit_price' => $info['unit_price'], 'regular_price' => $info['regular_price'], 'in_stock' => $out,
            'one_click' => $fixed && !$needsInput && $out && $info['min_qty'] <= 1,
        ];
    }

    /** @return list<array<string,mixed>> packs that contain this product, ready to show */
    public static function forProduct(int $productId): array
    {
        $out = [];
        foreach (self::active() as $b) {
            if (in_array($productId, array_map('intval', array_column($b['items'], 'product_id')), true) && ($p = self::present($b)) !== null) {
                $out[] = $p;
            }
        }
        return $out;
    }

    /**
     * "Souvent achetés ensemble": products most often in the same orders as this one (last 12 months, cancelled
     * orders excluded), completed with the related products. At most $limit products.
     *
     * @return list<array<string,mixed>>
     */
    public static function boughtTogether(array $product, int $limit = 3): array
    {
        $db = Database::instance();
        $ids = array_map('intval', array_column($db->fetchAll(
            "SELECT b.product_id, COUNT(DISTINCT b.order_id) AS n FROM order_items a
             JOIN order_items b ON b.order_id = a.order_id AND b.product_id IS NOT NULL AND b.product_id <> a.product_id
             JOIN orders o ON o.id = a.order_id AND o.status <> 'cancelled' AND o.placed_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
             JOIN products p ON p.id = b.product_id AND p.is_active = 1 AND p.deleted_at IS NULL
             WHERE a.product_id = ? GROUP BY b.product_id HAVING n >= 2 ORDER BY n DESC LIMIT " . (int) $limit,
            [(int) $product['id']]
        ), 'product_id'));
        if (count($ids) < $limit) {
            foreach (CatalogService::related($product, $limit + 2) as $r) {
                if (!in_array((int) $r['id'], $ids, true) && count($ids) < $limit) {
                    $ids[] = (int) $r['id'];
                }
            }
        }
        $out = [];
        foreach ($ids as $id) {
            if (($b = self::buyable($id)) !== null && $b['in_stock']) {
                $out[] = $b;
            }
        }
        return $out;
    }

    /**
     * Suggestions for the cart page: missing items of a started pack, then the add-ons chosen by the owner,
     * never a product already in the cart.
     *
     * @param list<array<string,mixed>> $lines
     * @return array{packs:list<array<string,mixed>>,addons:list<array<string,mixed>>}
     */
    public static function cartSuggestions(array $lines): array
    {
        $inCart = array_map('intval', array_filter(array_column($lines, 'product_id')));
        $packs = [];
        $applied = array_map(fn ($d) => (int) $d['bundle']['id'], self::discounts($lines));
        foreach (self::active() as $b) {
            if (in_array((int) $b['id'], $applied, true)) {
                continue;
            }
            $ids = array_map('intval', array_column($b['items'], 'product_id'));
            $has = array_intersect($ids, $inCart);
            if ($has === [] || count($has) === count($ids)) {
                continue;
            }
            $p = self::present($b);
            if ($p === null) {
                continue;
            }
            $p['missing'] = array_values(array_filter($p['items'], fn ($it) => !in_array((int) $it['product_id'], $inCart, true)));
            $packs[] = $p;
            if (count($packs) >= 2) {
                break;
            }
        }
        $addons = [];
        if ($lines !== []) {
            foreach (array_slice(array_filter(array_map('intval', explode(',', (string) setting('upsell_cart_products', '')))), 0, 8) as $id) {
                if (!in_array($id, $inCart, true) && ($b = self::buyable($id)) !== null && $b['in_stock']) {
                    $addons[] = $b;
                }
                if (count($addons) >= 4) {
                    break;
                }
            }
        }
        return ['packs' => $packs, 'addons' => $addons];
    }

    /**
     * Add several products in one click (pack, "bought together" selection, cart add-ons). Products needing a photo,
     * a text or a size are refused (the customer opens them).
     *
     * @param list<array{product_id:int,variant_id:?int,quantity:int}> $items
     * @return array{added:int,errors:list<string>}
     */
    public static function addMany(array $items): array
    {
        $added = 0;
        $errors = [];
        foreach (array_slice($items, 0, self::MAX_ITEMS) as $it) {
            $b = self::buyable((int) $it['product_id'], !empty($it['variant_id']) ? (int) $it['variant_id'] : null);
            if ($b === null || !$b['one_click']) {
                $errors[] = $b !== null ? __('packs.err_open', ['title' => $b['title']]) : __('cart.unavailable');
                continue;
            }
            $r = \App\Services\Sales\CartService::addProduct($b['product_id'], $b['variant_id'], max(1, min(20, (int) ($it['quantity'] ?? 1))));
            if ($r['ok']) {
                $added++;
            } else {
                $errors[] = (string) ($r['error'] ?? __('cart.unavailable'));
            }
        }
        return ['added' => $added, 'errors' => $errors];
    }
}
