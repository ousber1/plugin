<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Core\Database;
use App\Helpers\Money;
use App\Services\CatalogService;

/**
 * v2.3 product feed for Google Merchant Center (free listings in Google Shopping) and the Facebook / Instagram
 * catalogue: RSS 2.0 with the g: namespace, one item per size of each active product, real prices and stock,
 * French titles (main language of the shop). Address: /feed/products.xml (on/off in SEO → Flux produits).
 * Personalised products have no barcode: identifier_exists = no.
 */
final class ProductFeed
{
    public static function enabled(): bool
    {
        return (bool) setting('product_feed_enabled', false);
    }

    public static function xml(int $limit = 5000): string
    {
        $db = Database::instance();
        $currency = (string) setting('currency_code', 'MAD');
        $brand = brand();
        $products = $db->fetchAll(
            'SELECT p.id, p.slug, p.sku, p.title, p.short_description, p.description, p.main_image, p.product_type, p.track_stock, p.stock_quantity,
                    p.is_customizable, c.name AS category_name
             FROM products p LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.is_active = 1 AND p.deleted_at IS NULL ORDER BY p.id LIMIT ' . $limit
        );
        $x = new \XMLWriter();
        $x->openMemory();
        $x->startDocument('1.0', 'UTF-8');
        $x->startElement('rss');
        $x->writeAttribute('version', '2.0');
        $x->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $x->startElement('channel');
        $x->writeElement('title', $brand);
        $x->writeElement('link', absolute_url(''));
        $x->writeElement('description', (string) setting('seo_default_description', $brand));
        foreach ($products as $p) {
            $variants = $db->fetchAll('SELECT id, sku, name FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY sort_order, id', [(int) $p['id']]);
            $images = array_column($db->fetchAll('SELECT path FROM product_images WHERE product_id = ? ORDER BY sort_order, id LIMIT 10', [(int) $p['id']]), 'path');
            $main = $p['main_image'] ?: ($images[0] ?? null);
            if ($main === null) {
                continue; // Google refuses items without an image
            }
            $desc = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) ($p['description'] ?: $p['short_description'] ?: $p['title']))));
            foreach ($variants === [] ? [null] : $variants as $v) {
                $info = CatalogService::purchasable((int) $p['id'], $v !== null ? (int) $v['id'] : null);
                if ($info === null) {
                    continue;
                }
                $inStock = !$info['track_stock'] || $info['stock'] > 0;
                $x->startElement('item');
                $x->writeElement('g:id', $v !== null ? ($v['sku'] ?: 'P' . $p['id'] . '-V' . $v['id']) : ($p['sku'] ?: 'P' . $p['id']));
                if ($v !== null) {
                    $x->writeElement('g:item_group_id', $p['sku'] ?: 'P' . $p['id']);
                    $x->writeElement('g:size', (string) $v['name']);
                }
                $x->writeElement('g:title', mb_substr($p['title'] . ($v !== null && count($variants) > 1 ? ' — ' . $v['name'] : ''), 0, 150));
                $x->writeElement('g:description', mb_substr($desc, 0, 5000));
                $x->writeElement('g:link', absolute_url('product/' . $p['slug']));
                $x->writeElement('g:image_link', absolute_url('uploads/' . $main));
                foreach (array_slice(array_values(array_diff($images, [$main])), 0, 9) as $img) {
                    $x->writeElement('g:additional_image_link', absolute_url('uploads/' . $img));
                }
                $x->writeElement('g:availability', $inStock ? 'in_stock' : 'out_of_stock');
                $x->writeElement('g:price', Money::normalize($info['regular_price']) . ' ' . $currency);
                if (Money::compare($info['unit_price'], $info['regular_price']) < 0) {
                    $x->writeElement('g:sale_price', Money::normalize($info['unit_price']) . ' ' . $currency);
                }
                $x->writeElement('g:condition', 'new');
                $x->writeElement('g:brand', $brand);
                $x->writeElement('g:identifier_exists', 'no');
                if (!empty($p['category_name'])) {
                    $x->writeElement('g:product_type', (string) $p['category_name']);
                }
                $x->writeElement('g:custom_label_0', (string) $p['product_type']);
                if ((int) $p['is_customizable'] === 1) {
                    $x->writeElement('g:custom_label_1', 'personnalisable');
                }
                $x->endElement();
            }
        }
        $x->endElement();
        $x->endElement();
        $x->endDocument();
        return $x->outputMemory();
    }
}
