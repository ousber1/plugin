<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Core\Database;
use App\Services\CatalogService;
use App\Services\TranslationService;

/**
 * Gallery wall composer ("Composer mon mur"): ready-made compositions of 2 to 7 frames; the customer chooses an
 * artwork of the catalogue for each spot, sees the wall, and adds everything to the cart in one click.
 * For each spot the closest size of the artwork is used (same orientation first).
 */
final class GalleryWall
{
    /** layout => list of spots [x, y, w, h] in cm on a 240 × 150 cm wall area */
    public const LAYOUTS = [
        'duo' => [[50, 30, 50, 70], [120, 30, 50, 70]],
        'trio' => [[30, 35, 40, 60], [90, 35, 40, 60], [150, 35, 40, 60]],
        'quintet' => [[20, 20, 30, 40], [20, 70, 30, 40], [65, 20, 70, 100], [150, 20, 30, 40], [150, 70, 30, 40]],
        'septet' => [[10, 30, 30, 40], [50, 15, 40, 60], [50, 85, 40, 30], [100, 15, 60, 90], [170, 15, 30, 40], [170, 65, 30, 40], [10, 80, 30, 40]],
        'stairs' => [[20, 70, 40, 30], [70, 45, 40, 60], [120, 20, 60, 90]],
    ];
    public const WALL = [240, 150];

    /**
     * Wall art that can go on a gallery wall: active, sold in fixed sizes, no customer photo needed.
     *
     * @return list<array{id:int,slug:string,title:string,image:?string,variants:list<array{id:int,w:float,h:float,price:string,name:string}>}>
     */
    public static function artworks(int $limit = 60): array
    {
        $db = Database::instance();
        $types = ProductFamily::FAMILIES['wall'];
        $rows = $db->fetchAll(
            'SELECT p.id, p.slug, p.title, p.main_image FROM products p
             WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND p.product_type IN (' . implode(',', array_fill(0, count($types), '?')) . ')
               AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id AND f.is_required = 1)
             ORDER BY p.is_best_seller DESC, p.is_featured DESC, p.id DESC LIMIT ' . $limit,
            $types
        );
        $rows = TranslationService::apply('product', $rows, ['title']);
        $out = [];
        foreach ($rows as $p) {
            $variants = [];
            foreach ($db->fetchAll('SELECT id, name, width_cm, height_cm, price, promo_price FROM product_variants WHERE product_id = ? AND is_active = 1 AND width_cm > 0 AND height_cm > 0 ORDER BY sort_order, id', [(int) $p['id']]) as $v) {
                $variants[] = ['id' => (int) $v['id'], 'w' => (float) $v['width_cm'], 'h' => (float) $v['height_cm'], 'name' => (string) $v['name'],
                    'price' => (string) ($v['promo_price'] !== null && (float) $v['promo_price'] > 0 && (float) $v['promo_price'] < (float) $v['price'] ? $v['promo_price'] : $v['price'])];
            }
            if ($variants !== []) {
                $out[] = ['id' => (int) $p['id'], 'slug' => (string) $p['slug'], 'title' => (string) $p['title'], 'image' => $p['main_image'] ? upload_url((string) $p['main_image']) : null, 'variants' => $variants];
            }
        }
        return $out;
    }

    /** Variant of an artwork closest to a spot (same orientation first, then the nearest surface). */
    public static function bestVariant(array $variants, float $w, float $h): ?array
    {
        $best = null;
        $score = PHP_FLOAT_MAX;
        $orient = $w <=> $h;
        foreach ($variants as $v) {
            $s = abs($v['w'] * $v['h'] - $w * $h) + (($v['w'] <=> $v['h']) === $orient ? 0 : 1e6);
            if ($s < $score) {
                $score = $s;
                $best = $v;
            }
        }
        return $best;
    }

    /**
     * Check a composition sent by the browser and add it to the cart.
     *
     * @param list<array{product_id:int,variant_id:int}> $items
     * @return array{added:int,errors:list<string>}
     */
    public static function addToCart(array $items): array
    {
        $db = Database::instance();
        $types = ProductFamily::FAMILIES['wall'];
        $added = 0;
        $errors = [];
        foreach (array_slice($items, 0, 7) as $it) {
            $pid = (int) ($it['product_id'] ?? 0);
            $vid = (int) ($it['variant_id'] ?? 0);
            $ok = $db->value(
                'SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id = v.product_id
                 WHERE v.id = ? AND p.id = ? AND v.is_active = 1 AND p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0
                   AND p.product_type IN (' . implode(',', array_fill(0, count($types), '?')) . ')',
                array_merge([$vid, $pid], $types)
            );
            if ((int) $ok !== 1) {
                $errors[] = __('gallery.err_item');
                continue;
            }
            $r = \App\Services\Sales\CartService::addProduct($pid, $vid, 1);
            if ($r['ok']) {
                $added++;
            } else {
                $errors[] = (string) ($r['error'] ?? __('gallery.err_item'));
            }
        }
        return ['added' => $added, 'errors' => $errors];
    }
}
