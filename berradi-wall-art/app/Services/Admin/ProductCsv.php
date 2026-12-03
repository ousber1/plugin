<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Core\Database;
use App\Helpers\Money;
use App\Services\ActivityLogger;
use App\Services\CatalogService;
use App\Services\TranslationService;

/**
 * Products and variants as CSV (Excel friendly: UTF-8 with BOM, ";" separator, decimal comma accepted).
 *
 *  - Export: one row per product, or one row per variant.
 *  - Import: products are matched by SKU (updated) or created hidden when the SKU is new; variants are only updated
 *    (matched by their SKU). Only the columns present in the file change. Nothing is written before the owner has
 *    seen the preview (lines to create / update / refuse with the reason).
 */
final class ProductCsv
{
    public const PRODUCT_COLUMNS = [
        'sku', 'title', 'title_ar', 'product_type', 'category', 'collection', 'selling_price', 'promo_price', 'cost_price',
        'track_stock', 'stock_quantity', 'is_active', 'is_featured', 'short_description', 'short_description_ar', 'description', 'description_ar',
        'seo_title', 'seo_description',
    ];
    public const VARIANT_COLUMNS = ['product_sku', 'variant_sku', 'name', 'price', 'promo_price', 'cost_price', 'stock_quantity', 'is_active'];
    public const MAX_ROWS = 5000;

    // ------------------------------------------------------------------ export

    public static function export(string $kind, array $productIds = []): string
    {
        $db = Database::instance();
        $where = $productIds !== [] ? ' AND p.id IN (' . implode(',', array_map('intval', $productIds)) . ')' : '';
        $rows = [];
        if ($kind === 'variants') {
            $head = self::VARIANT_COLUMNS;
            foreach ($db->fetchAll("SELECT p.sku AS product_sku, v.sku AS variant_sku, v.name, v.price, v.promo_price, v.cost_price, v.stock_quantity, v.is_active
                 FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.deleted_at IS NULL{$where} ORDER BY p.id, v.sort_order, v.id") as $r) {
                $rows[] = $r;
            }
        } else {
            $head = self::PRODUCT_COLUMNS;
            $list = $db->fetchAll("SELECT p.*, c.slug AS category, col.slug AS collection FROM products p LEFT JOIN categories c ON c.id = p.category_id
                 LEFT JOIN collections col ON col.id = p.collection_id WHERE p.deleted_at IS NULL{$where} ORDER BY p.id");
            $ar = [];
            if ($list !== []) {
                foreach ($db->fetchAll("SELECT entity_id, field, value FROM translations WHERE entity_type = 'product' AND locale = 'ar' AND entity_id IN (" . implode(',', array_map(fn ($r) => (int) $r['id'], $list)) . ')') as $t) {
                    $ar[(int) $t['entity_id']][$t['field']] = $t['value'];
                }
            }
            foreach ($list as $p) {
                $p['title_ar'] = $ar[(int) $p['id']]['title'] ?? '';
                $p['short_description_ar'] = $ar[(int) $p['id']]['short_description'] ?? '';
                $p['description_ar'] = $ar[(int) $p['id']]['description'] ?? '';
                $rows[] = $p;
            }
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $head, ';', '"', '');
        $money = ['selling_price', 'promo_price', 'cost_price', 'price'];
        foreach ($rows as $r) {
            fputcsv($fh, array_map(function (string $col) use ($r, $money): string {
                $v = (string) ($r[$col] ?? '');
                if (in_array($col, $money, true) && $v !== '') {
                    return str_replace('.', ',', $v);
                }
                return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; // never a spreadsheet formula
            }, $head), ';', '"', '');
        }
        rewind($fh);
        $out = (string) stream_get_contents($fh);
        fclose($fh);
        return $out;
    }

    // ------------------------------------------------------------------ import

    /**
     * Read and check a CSV file. Nothing is written.
     *
     * @return array{kind:string,columns:list<string>,create:list<array>,update:list<array>,errors:list<array{line:int,message:string}>}
     */
    public static function analyse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? '';
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\n|\r/', trim($content)) ?: [];
        if (count($lines) < 2) {
            throw new \InvalidArgumentException(__('csv.err_empty'));
        }
        $sep = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, implode("\n", $lines));
        rewind($fh);
        $head = array_map(fn ($h) => strtolower(trim((string) $h)), (array) fgetcsv($fh, 0, $sep, '"', ''));
        $kind = in_array('variant_sku', $head, true) ? 'variants' : 'products';
        $allowed = $kind === 'variants' ? self::VARIANT_COLUMNS : self::PRODUCT_COLUMNS;
        $unknown = array_diff(array_filter($head), $allowed);
        if ($unknown !== []) {
            throw new \InvalidArgumentException(__('csv.err_columns', ['cols' => implode(', ', $unknown)]));
        }
        if (!in_array($kind === 'variants' ? 'variant_sku' : 'sku', $head, true)) {
            throw new \InvalidArgumentException(__('csv.err_sku'));
        }
        $db = Database::instance();
        $out = ['kind' => $kind, 'columns' => array_values(array_filter($head)), 'create' => [], 'update' => [], 'errors' => []];
        $seen = [];
        $line = 1;
        while (($cells = fgetcsv($fh, 0, $sep, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
                continue;
            }
            if ($line - 1 > self::MAX_ROWS) {
                $out['errors'][] = ['line' => $line, 'message' => __('csv.err_too_many', ['max' => self::MAX_ROWS])];
                break;
            }
            $row = [];
            foreach ($head as $i => $col) {
                if ($col !== '') {
                    $v = trim((string) ($cells[$i] ?? ''));
                    $row[$col] = str_starts_with($v, "'") && preg_match('/^\'[=+\-@]/', $v) ? substr($v, 1) : $v;
                }
            }
            try {
                $clean = $kind === 'variants' ? self::checkVariant($row) : self::checkProduct($row);
            } catch (\InvalidArgumentException $e) {
                $out['errors'][] = ['line' => $line, 'message' => $e->getMessage()];
                continue;
            }
            $key = $kind === 'variants' ? $clean['variant_sku'] : $clean['sku'];
            if (isset($seen[$key])) {
                $out['errors'][] = ['line' => $line, 'message' => __('csv.err_duplicate', ['sku' => $key, 'line' => $seen[$key]])];
                continue;
            }
            $seen[$key] = $line;
            if ($kind === 'variants') {
                $id = $db->value('SELECT v.id FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.sku = ? AND p.deleted_at IS NULL', [$key]);
                if ($id === null) {
                    $out['errors'][] = ['line' => $line, 'message' => __('csv.err_variant_unknown', ['sku' => $key])];
                    continue;
                }
                $out['update'][] = ['id' => (int) $id, 'line' => $line, 'data' => $clean];
            } else {
                $id = $db->value('SELECT id FROM products WHERE sku = ? AND deleted_at IS NULL', [$key]);
                if ($id === null && (($clean['title'] ?? '') === '' || ($clean['selling_price'] ?? null) === null)) {
                    $out['errors'][] = ['line' => $line, 'message' => __('csv.err_new_needs')];
                    continue;
                }
                $out[$id === null ? 'create' : 'update'][] = ['id' => $id !== null ? (int) $id : null, 'line' => $line, 'data' => $clean];
            }
        }
        fclose($fh);
        return $out;
    }

    private static function money(?string $v, string $col, bool $nullable = false): ?string
    {
        if ($v === null || $v === '') {
            return $nullable ? '' : null;
        }
        $n = str_replace([' ', "\u{00A0}", 'DH', 'dh', 'MAD'], '', $v);
        $n = str_contains($n, ',') && !str_contains($n, '.') ? str_replace(',', '.', $n) : str_replace(',', '', $n);
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $n)) {
            throw new \InvalidArgumentException(__('csv.err_number', ['col' => $col, 'value' => $v]));
        }
        return Money::normalize($n);
    }

    private static function bool(?string $v, string $col): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        $l = mb_strtolower($v);
        if (in_array($l, ['1', 'oui', 'yes', 'true', 'vrai', 'x'], true)) {
            return 1;
        }
        if (in_array($l, ['0', 'non', 'no', 'false', 'faux'], true)) {
            return 0;
        }
        throw new \InvalidArgumentException(__('csv.err_bool', ['col' => $col, 'value' => $v]));
    }

    private static function int(?string $v, string $col): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (!preg_match('/^-?\d{1,7}$/', $v)) {
            throw new \InvalidArgumentException(__('csv.err_number', ['col' => $col, 'value' => $v]));
        }
        return (int) $v;
    }

    /** @return array<string,mixed> only the columns of the file */
    private static function checkProduct(array $r): array
    {
        $sku = strtoupper((string) ($r['sku'] ?? ''));
        if (!preg_match('/^[A-Z0-9][A-Z0-9_.\-]{0,59}$/', $sku)) {
            throw new \InvalidArgumentException(__('csv.err_sku_format', ['sku' => (string) ($r['sku'] ?? '')]));
        }
        $c = ['sku' => $sku];
        $db = Database::instance();
        foreach ($r as $col => $v) {
            switch ($col) {
                case 'title':
                    if (mb_strlen($v) > 191) {
                        throw new \InvalidArgumentException(__('csv.err_long', ['col' => $col]));
                    }
                    $c[$col] = $v;
                    break;
                case 'title_ar': case 'short_description': case 'short_description_ar': case 'description': case 'description_ar': case 'seo_title': case 'seo_description':
                    $c[$col] = mb_substr($v, 0, in_array($col, ['description', 'description_ar'], true) ? 20000 : 500);
                    break;
                case 'product_type':
                    if ($v !== '' && !in_array($v, CatalogService::TYPES, true)) {
                        throw new \InvalidArgumentException(__('csv.err_type', ['value' => $v]));
                    }
                    if ($v !== '') {
                        $c[$col] = $v;
                    }
                    break;
                case 'category': case 'collection':
                    if ($v === '') {
                        $c[$col . '_id'] = null;
                        break;
                    }
                    $id = $db->value('SELECT id FROM ' . ($col === 'category' ? 'categories' : 'collections') . ' WHERE slug = ?', [$v]);
                    if ($id === null) {
                        throw new \InvalidArgumentException(__('csv.err_' . $col, ['value' => $v]));
                    }
                    $c[$col . '_id'] = (int) $id;
                    break;
                case 'selling_price': case 'cost_price':
                    if ($v !== '') {
                        $c[$col] = self::money($v, $col);
                    }
                    break;
                case 'promo_price':
                    $c[$col] = $v === '' ? null : self::money($v, $col);
                    break;
                case 'track_stock': case 'is_active': case 'is_featured':
                    $b = self::bool($v, $col);
                    if ($b !== null) {
                        $c[$col] = $b;
                    }
                    break;
                case 'stock_quantity':
                    $i = self::int($v, $col);
                    if ($i !== null) {
                        $c[$col] = max(0, $i);
                    }
                    break;
            }
        }
        if (isset($c['promo_price'], $c['selling_price']) && Money::compare((string) $c['promo_price'], (string) $c['selling_price']) >= 0) {
            throw new \InvalidArgumentException(__('csv.err_promo'));
        }
        return $c;
    }

    private static function checkVariant(array $r): array
    {
        $sku = trim((string) ($r['variant_sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException(__('csv.err_sku'));
        }
        $c = ['variant_sku' => $sku];
        foreach ($r as $col => $v) {
            match ($col) {
                'name' => $v !== '' ? $c['name'] = mb_substr($v, 0, 150) : null,
                'price', 'cost_price' => $v !== '' ? $c[$col] = self::money($v, $col) : null,
                'promo_price' => $c['promo_price'] = $v === '' ? null : self::money($v, $col),
                'stock_quantity' => ($i = self::int($v, $col)) !== null ? $c[$col] = max(0, $i) : null,
                'is_active' => ($b = self::bool($v, $col)) !== null ? $c[$col] = $b : null,
                default => null,
            };
        }
        if (isset($c['promo_price'], $c['price']) && Money::compare((string) $c['promo_price'], (string) $c['price']) >= 0) {
            throw new \InvalidArgumentException(__('csv.err_promo'));
        }
        return $c;
    }

    /**
     * Write an analysed import (all or nothing).
     *
     * @return array{created:int,updated:int}
     */
    public static function apply(array $a, ?int $userId): array
    {
        $db = Database::instance();
        $r = $db->transaction(function (Database $db) use ($a): array {
            $created = 0;
            $updated = 0;
            if ($a['kind'] === 'variants') {
                foreach ($a['update'] as $u) {
                    $d = $u['data'];
                    unset($d['variant_sku']);
                    if ($d !== []) {
                        $db->update('product_variants', $d, ['id' => (int) $u['id']]);
                        $updated++;
                    }
                }
                return ['created' => 0, 'updated' => $updated];
            }
            $split = function (array $d): array {
                $ar = [];
                foreach (['title_ar' => 'title', 'short_description_ar' => 'short_description', 'description_ar' => 'description'] as $k => $f) {
                    if (array_key_exists($k, $d)) {
                        $ar[$f] = (string) $d[$k];
                        unset($d[$k]);
                    }
                }
                return [$d, $ar];
            };
            foreach ($a['update'] as $u) {
                [$d, $ar] = $split($u['data']);
                unset($d['sku']);
                if ($d !== []) {
                    $db->update('products', $d, ['id' => (int) $u['id']]);
                }
                if ($ar !== []) {
                    TranslationService::save('product', (int) $u['id'], 'ar', $ar);
                }
                $updated++;
            }
            foreach ($a['create'] as $c) {
                [$d, $ar] = $split($c['data']);
                $price = (string) $d['selling_price'];
                $id = CatalogAdmin::saveProduct(null, [
                    'title' => (string) $d['title'], 'slug' => null, 'sku' => (string) $d['sku'],
                    'category_id' => $d['category_id'] ?? null, 'collection_id' => $d['collection_id'] ?? null,
                    'product_type' => $d['product_type'] ?? 'canvas', 'short_description' => $d['short_description'] ?? null, 'description' => $d['description'] ?? null,
                    'base_price' => $price, 'selling_price' => $price, 'promo_price' => $d['promo_price'] ?? null, 'promo_starts_at' => null, 'promo_ends_at' => null,
                    'cost_price' => $d['cost_price'] ?? '0.00', 'track_stock' => $d['track_stock'] ?? 0, 'stock_quantity' => $d['stock_quantity'] ?? 0,
                    'is_customizable' => 0, 'allow_custom_size' => 0, 'min_panels' => 1, 'max_panels' => 1, 'is_featured' => $d['is_featured'] ?? 0, 'is_best_seller' => 0,
                    'is_new' => 1, 'is_active' => 0, // created hidden: photos and checks first
                    'sort_order' => 0, 'seo_title' => $d['seo_title'] ?? null, 'seo_description' => $d['seo_description'] ?? null,
                    'option1_name' => null, 'option2_name' => null, 'requires_proof' => 0, 'min_qty' => 1, 'max_qty' => 50, 'production_days' => null,
                ], $ar + ['title' => null], [], [], []);
                $created += $id > 0 ? 1 : 0;
            }
            return ['created' => $created, 'updated' => $updated];
        });
        \App\Services\Seo\SitemapService::forget();
        ActivityLogger::log('product.csv_import', 'product', null, $a['kind'], $r + ['user' => $userId]);
        return $r;
    }
}
