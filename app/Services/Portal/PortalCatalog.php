<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Settings;
use App\Services\PricingService;

/**
 * Catalogue en ligne et configurateur. Les prix viennent du moteur de prix du POS
 * (PricingService : prix catalogue, grille tarifaire et remise du client, TVA du produit)
 * dès que le produit en ligne est lié à un produit POS ; les options ajoutent leurs suppléments.
 */
final class PortalCatalog
{
    public const PRICE_MODES = ['none', 'fixed', 'per_unit', 'per_m2', 'percent'];
    public const FIELD_TYPES = ['select', 'radio', 'checkbox', 'number', 'text', 'textarea'];

    public static function categories(bool $activeOnly = true): array
    {
        return Portal::db()->fetchAll('SELECT c.*, (SELECT COUNT(*) FROM portal_products p WHERE p.category_id = c.id' . ($activeOnly ? ' AND p.is_active = 1' : '') . ') AS products
            FROM portal_categories c' . ($activeOnly ? ' WHERE c.is_active = 1' : '') . ' ORDER BY c.sort_order, c.id');
    }

    public static function category(string $slug): ?array
    {
        return Portal::db()->fetch('SELECT * FROM portal_categories WHERE slug = ? AND is_active = 1', [$slug]) ?: null;
    }

    public static function products(?int $categoryId = null, string $search = '', bool $featuredOnly = false, bool $activeOnly = true): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($activeOnly) {
            $where[] = 'p.is_active = 1 AND c.is_active = 1';
        }
        if ($categoryId) {
            $where[] = 'p.category_id = ?';
            $params[] = $categoryId;
        }
        if ($featuredOnly) {
            $where[] = 'p.is_featured = 1';
        }
        if ($search !== '') {
            $where[] = '(p.name_fr LIKE ? OR p.name_ar LIKE ? OR p.summary_fr LIKE ?)';
            array_push($params, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
        }
        $rows = Portal::db()->fetchAll('SELECT p.*, c.slug AS category_slug, c.name_fr AS category_fr, c.name_ar AS category_ar
            FROM portal_products p JOIN portal_categories c ON c.id = p.category_id WHERE ' . implode(' AND ', $where) . ' ORDER BY c.sort_order, p.sort_order, p.id', $params);
        return array_map([self::class, 'hydrate'], $rows);
    }

    private static function hydrate(array $p): array
    {
        $p['images'] = array_values(array_filter((array) json_decode((string) ($p['images'] ?? ''), true), 'is_string'));
        return $p;
    }

    public static function product(string $slug, bool $activeOnly = true): ?array
    {
        $p = Portal::db()->fetch('SELECT p.*, c.slug AS category_slug, c.name_fr AS category_fr, c.name_ar AS category_ar FROM portal_products p
            JOIN portal_categories c ON c.id = p.category_id WHERE p.slug = ?' . ($activeOnly ? ' AND p.is_active = 1 AND c.is_active = 1' : ''), [$slug]);
        return $p ? self::hydrate($p) : null;
    }

    public static function productById(int $id): ?array
    {
        $p = Portal::db()->fetch('SELECT p.*, c.slug AS category_slug, c.name_fr AS category_fr, c.name_ar AS category_ar FROM portal_products p
            JOIN portal_categories c ON c.id = p.category_id WHERE p.id = ?', [$id]);
        return $p ? self::hydrate($p) : null;
    }

    /** Champs actifs d'un produit avec leurs choix. */
    public static function fields(int $productId, bool $activeOnly = true): array
    {
        $db = Portal::db();
        $fields = $db->fetchAll('SELECT * FROM portal_configurator_fields WHERE portal_product_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY sort_order, id', [$productId]);
        if (!$fields) {
            return [];
        }
        $ids = array_column($fields, 'id');
        $opts = $db->fetchAll('SELECT * FROM portal_product_options WHERE field_id IN (' . implode(',', array_map('intval', $ids)) . ')' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY sort_order, id');
        $by = [];
        foreach ($opts as $o) {
            $by[(int) $o['field_id']][] = $o;
        }
        foreach ($fields as &$f) {
            $f['options'] = $by[(int) $f['id']] ?? [];
        }
        return $fields;
    }

    /** Prix de départ affiché sur la fiche (HT, quantité minimale, options par défaut). */
    public static function startingPrice(array $p, int $customerId = 0): ?float
    {
        if ($p['pricing_mode'] === 'quote') {
            return null;
        }
        $in = ['qty' => (int) $p['min_qty'], 'width' => $p['min_width_cm'] ?: 100, 'height' => $p['min_height_cm'] ?: 100, 'f' => []];
        $e = self::estimate($p, $in, $customerId, false);
        return $e['quote_only'] ? null : $e['ttc'];
    }

    /** Prix de base POS (HT), TVA et base de calcul d'un produit en ligne. */
    public static function basePrice(array $p, int $customerId): array
    {
        if ($p['product_id']) {
            $pos = Portal::db()->fetch('SELECT p.id, u.is_area FROM products p LEFT JOIN units u ON u.id = p.unit_id WHERE p.id = ? AND p.is_active = 1 AND p.deleted_at IS NULL', [$p['product_id']]);
            if ($pos) {
                $pr = PricingService::forProducts([(int) $pos['id']], $customerId)[(int) $pos['id']] ?? null;
                if ($pr) {
                    $price = (float) $pr['price'] * (1 - (float) $pr['discount_percent'] / 100);
                    return ['price' => round($price, 4), 'tax_rate' => (float) $pr['tax_rate'], 'basis' => (int) $pos['is_area'] === 1 ? 'm2' : 'unit', 'source' => 'pos'];
                }
            }
        }
        $rate = (bool) Settings::get('tax_enabled', true) ? (float) $p['tax_rate'] : 0.0;
        return ['price' => (float) $p['base_price'], 'tax_rate' => $rate, 'basis' => (string) $p['price_basis'], 'source' => 'portal'];
    }

    /**
     * Estimation d'une ligne configurée.
     * $in = ['qty' => int, 'width' => cm, 'height' => cm, 'f' => [field_id => valeur | option_id | [option_id…]], 'instructions' => string]
     */
    public static function estimate(array $p, array $in, int $customerId, bool $validate = true): array
    {
        $errors = [];
        $qty = max(0, (int) ($in['qty'] ?? 0));
        if ($qty < (int) $p['min_qty']) {
            $errors[] = t('op.err.min_qty', ['n' => (int) $p['min_qty']]);
            $qty = max($qty, (int) $p['min_qty']);
        }
        $w = $h = null;
        $area = 0.0;
        if ((int) $p['has_dimensions'] === 1) {
            $w = round((float) str_replace(',', '.', (string) ($in['width'] ?? 0)), 1);
            $h = round((float) str_replace(',', '.', (string) ($in['height'] ?? 0)), 1);
            foreach ([[$w, 'min_width_cm', 'max_width_cm', 'op.f.width'], [$h, 'min_height_cm', 'max_height_cm', 'op.f.height']] as [$v, $min, $max, $lbl]) {
                if ($v <= 0 || ($p[$min] !== null && $v < (float) $p[$min]) || ($p[$max] !== null && $v > (float) $p[$max])) {
                    $errors[] = t('op.err.dimension', ['f' => t($lbl), 'min' => $p[$min] !== null ? (float) $p[$min] : 1, 'max' => $p[$max] !== null ? (float) $p[$max] : 10000]);
                }
            }
            $area = max(0, $w) * max(0, $h) / 10000 * $qty;
        }
        $base = self::basePrice($p, $customerId);
        $quoteOnly = $p['pricing_mode'] === 'quote';
        $baseTotal = $quoteOnly ? 0.0 : ($base['basis'] === 'm2' && $area > 0 ? $base['price'] * $area : $base['price'] * $qty);
        $lines = [];
        $optTotal = 0.0;
        $values = (array) ($in['f'] ?? []);
        foreach (self::fields((int) $p['id']) as $f) {
            $raw = $values[$f['id']] ?? $values[(string) $f['id']] ?? null;
            $label = Portal::localized(['x_fr' => $f['label_fr'], 'x_ar' => $f['label_ar']], 'x');
            $optsById = [];
            foreach ($f['options'] as $o) {
                $optsById[(int) $o['id']] = $o;
            }
            $picked = [];
            $text = '';
            switch ($f['field_type']) {
                case 'select':
                case 'radio':
                    if ($raw !== null && $raw !== '' && isset($optsById[(int) $raw])) {
                        $picked[] = $optsById[(int) $raw];
                    } elseif ($raw === null && !$validate) {
                        foreach ($f['options'] as $o) {
                            if ((int) $o['is_default'] === 1) {
                                $picked[] = $o;
                                break;
                            }
                        }
                    }
                    break;
                case 'checkbox':
                    foreach ((array) $raw as $oid) {
                        if (isset($optsById[(int) $oid])) {
                            $picked[] = $optsById[(int) $oid];
                        }
                    }
                    break;
                case 'number':
                    if ($raw !== null && $raw !== '') {
                        $n = (float) str_replace(',', '.', (string) $raw);
                        if (($f['min_value'] !== null && $n < (float) $f['min_value']) || ($f['max_value'] !== null && $n > (float) $f['max_value'])) {
                            $errors[] = t('op.err.field_range', ['f' => $label, 'min' => (float) $f['min_value'], 'max' => (float) $f['max_value']]);
                        }
                        $text = rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
                    }
                    break;
                default:
                    $text = mb_substr(trim((string) $raw), 0, 500);
            }
            if ((int) $f['is_required'] === 1 && !$picked && $text === '') {
                $errors[] = t('op.err.required', ['f' => $label]);
                continue;
            }
            foreach ($picked as $o) {
                $v = (float) $o['price_value'];
                $effect = $quoteOnly ? 0.0 : match ($o['price_mode']) {
                    'fixed' => $v,
                    'per_unit' => $v * $qty,
                    'per_m2' => $v * $area,
                    'percent' => $baseTotal * $v / 100,
                    default => 0.0,
                };
                $effect = round($effect, 2);
                $optTotal += $effect;
                $lines[] = ['field_id' => (int) $f['id'], 'option_id' => (int) $o['id'], 'label' => $label,
                    'value' => Portal::localized(['x_fr' => $o['label_fr'], 'x_ar' => $o['label_ar']], 'x'), 'value_fr' => (string) $o['label_fr'], 'label_fr' => (string) $f['label_fr'], 'effect' => $effect];
            }
            if ($text !== '') {
                $lines[] = ['field_id' => (int) $f['id'], 'option_id' => null, 'label' => $label, 'value' => $text, 'value_fr' => $text, 'label_fr' => (string) $f['label_fr'], 'effect' => 0.0];
            }
        }
        $ht = round($baseTotal + $optTotal, 2);
        $tax = round($ht * $base['tax_rate'] / 100, 2);
        return [
            'ok' => !$errors, 'errors' => $errors, 'quote_only' => $quoteOnly, 'qty' => $qty, 'width' => $w, 'height' => $h,
            'area_m2' => round($area, 3), 'basis' => $base['basis'], 'base_unit' => round($base['price'], 2), 'base_total' => round($baseTotal, 2),
            'options' => $lines, 'options_total' => round($optTotal, 2), 'ht' => $ht, 'tax_rate' => $base['tax_rate'], 'tax' => $tax, 'ttc' => round($ht + $tax, 2),
            'production_days' => (int) $p['production_days'], 'price_source' => $base['source'],
        ];
    }

    // ------------------------------------------------------------------ administration

    public static function slugify(string $s): string
    {
        $s = strtr(mb_strtolower(trim($s)), ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', '&' => '-']);
        $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
        $s = $s !== '' ? $s : 'item-' . bin2hex(random_bytes(3));
        return mb_substr(ctype_digit(str_replace('-', '', $s)) ? 'p-' . $s : $s, 0, 80);
    }

    private static function uniqueSlug(string $table, string $slug, ?int $id): string
    {
        $base = $slug;
        $i = 2;
        while (Portal::db()->fetchColumn("SELECT id FROM {$table} WHERE slug = ? AND id <> ?", [$slug, (int) $id])) {
            $slug = mb_substr($base, 0, 74) . '-' . $i++;
        }
        return $slug;
    }

    public static function saveCategory(?int $id, array $in): int
    {
        $name = trim((string) ($in['name_fr'] ?? ''));
        if (mb_strlen($name) < 2) {
            throw new \DomainException(t('op.err.name_required'));
        }
        $data = [
            'name_fr' => mb_substr($name, 0, 120), 'name_ar' => mb_substr(trim((string) ($in['name_ar'] ?? '')), 0, 120) ?: null,
            'description_fr' => mb_substr(trim((string) ($in['description_fr'] ?? '')), 0, 500) ?: null,
            'description_ar' => mb_substr(trim((string) ($in['description_ar'] ?? '')), 0, 500) ?: null,
            'icon' => preg_match('/^bi-[a-z0-9-]{1,36}$/', (string) ($in['icon'] ?? '')) ? $in['icon'] : 'bi-grid',
            'is_active' => !empty($in['is_active']) ? 1 : 0,
        ];
        $data['slug'] = self::uniqueSlug('portal_categories', self::slugify((string) (($in['slug'] ?? '') ?: $name)), $id);
        $db = Portal::db();
        if ($id) {
            $db->update('portal_categories', $data, 'id = :id', ['id' => $id]);
            return $id;
        }
        $data['sort_order'] = (int) $db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM portal_categories');
        return $db->insert('portal_categories', $data);
    }

    public static function saveProduct(?int $id, array $in): int
    {
        $db = Portal::db();
        $name = trim((string) ($in['name_fr'] ?? ''));
        if (mb_strlen($name) < 2) {
            throw new \DomainException(t('op.err.name_required'));
        }
        $cat = (int) ($in['category_id'] ?? 0);
        if (!$db->fetchColumn('SELECT id FROM portal_categories WHERE id = ?', [$cat])) {
            throw new \DomainException(t('op.err.category'));
        }
        $posId = (int) ($in['product_id'] ?? 0) ?: null;
        if ($posId && !$db->fetchColumn('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL', [$posId])) {
            throw new \DomainException(t('op.err.pos_product'));
        }
        $dec = static fn($k) => isset($in[$k]) && $in[$k] !== '' ? round((float) str_replace(',', '.', (string) $in[$k]), 2) : null;
        $txt = static fn($k, $n) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $n) ?: null;
        $data = [
            'category_id' => $cat, 'product_id' => $posId, 'name_fr' => mb_substr($name, 0, 150), 'name_ar' => $txt('name_ar', 150),
            'summary_fr' => $txt('summary_fr', 255), 'summary_ar' => $txt('summary_ar', 255),
            'description_fr' => $txt('description_fr', 5000), 'description_ar' => $txt('description_ar', 5000),
            'pricing_mode' => ($in['pricing_mode'] ?? 'auto') === 'quote' ? 'quote' : 'auto',
            'price_basis' => ($in['price_basis'] ?? 'unit') === 'm2' ? 'm2' : 'unit',
            'base_price' => max(0, (float) $dec('base_price')), 'tax_rate' => min(100, max(0, (float) ($dec('tax_rate') ?? 20))),
            'has_dimensions' => !empty($in['has_dimensions']) ? 1 : 0,
            'min_width_cm' => $dec('min_width_cm'), 'max_width_cm' => $dec('max_width_cm'), 'min_height_cm' => $dec('min_height_cm'), 'max_height_cm' => $dec('max_height_cm'),
            'min_qty' => max(1, (int) ($in['min_qty'] ?? 1)), 'qty_step' => max(1, (int) ($in['qty_step'] ?? 1)),
            'production_days' => min(365, max(0, (int) ($in['production_days'] ?? 3))),
            'artwork_specs_fr' => $txt('artwork_specs_fr', 500), 'artwork_specs_ar' => $txt('artwork_specs_ar', 500),
            'requires_artwork' => !empty($in['requires_artwork']) ? 1 : 0, 'requires_proof' => !empty($in['requires_proof']) ? 1 : 0,
            'preflight_profile_id' => (int) ($in['preflight_profile_id'] ?? 0) ?: null,
            'is_featured' => !empty($in['is_featured']) ? 1 : 0, 'is_active' => !empty($in['is_active']) ? 1 : 0,
        ];
        if ($data['price_basis'] === 'm2' && !$data['has_dimensions']) {
            throw new \DomainException(t('op.err.m2_needs_dims'));
        }
        $data['slug'] = self::uniqueSlug('portal_products', self::slugify((string) (($in['slug'] ?? '') ?: $name)), $id);
        if ($id) {
            $db->update('portal_products', $data, 'id = :id', ['id' => $id]);
            return $id;
        }
        $data['sort_order'] = (int) $db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM portal_products WHERE category_id = ?', [$cat]);
        return $db->insert('portal_products', $data);
    }

    public static function setImages(int $productId, array $images): void
    {
        $images = array_values(array_filter($images, static fn($i) => is_string($i) && preg_match('#^uploads/[a-z0-9_\-/]+\.(png|jpg|webp)$#', $i)));
        Portal::db()->update('portal_products', ['images' => json_encode(array_slice($images, 0, 8))], 'id = :id', ['id' => $productId]);
    }

    public static function saveField(int $productId, ?int $id, array $in): int
    {
        $label = trim((string) ($in['label_fr'] ?? ''));
        if (mb_strlen($label) < 2) {
            throw new \DomainException(t('op.err.name_required'));
        }
        $type = in_array($in['field_type'] ?? '', self::FIELD_TYPES, true) ? $in['field_type'] : 'select';
        $db = Portal::db();
        $code = preg_replace('/[^a-z0-9_]/', '_', mb_strtolower(trim((string) (($in['code'] ?? '') ?: self::slugify($label)))));
        $code = mb_substr(trim(str_replace('-', '_', $code), '_') ?: 'field', 0, 40);
        if ($db->fetchColumn('SELECT id FROM portal_configurator_fields WHERE portal_product_id = ? AND code = ? AND id <> ?', [$productId, $code, (int) $id])) {
            $code = mb_substr($code, 0, 34) . '_' . bin2hex(random_bytes(2));
        }
        $data = [
            'code' => $code, 'label_fr' => mb_substr($label, 0, 120), 'label_ar' => mb_substr(trim((string) ($in['label_ar'] ?? '')), 0, 120) ?: null,
            'field_type' => $type, 'is_required' => !empty($in['is_required']) ? 1 : 0,
            'help_fr' => mb_substr(trim((string) ($in['help_fr'] ?? '')), 0, 255) ?: null, 'help_ar' => mb_substr(trim((string) ($in['help_ar'] ?? '')), 0, 255) ?: null,
            'min_value' => ($in['min_value'] ?? '') !== '' ? (float) $in['min_value'] : null, 'max_value' => ($in['max_value'] ?? '') !== '' ? (float) $in['max_value'] : null,
            'is_active' => isset($in['is_active']) ? (!empty($in['is_active']) ? 1 : 0) : 1,
        ];
        if ($id) {
            $db->update('portal_configurator_fields', $data, 'id = :id AND portal_product_id = :p', ['id' => $id, 'p' => $productId]);
            return $id;
        }
        $data['portal_product_id'] = $productId;
        $data['sort_order'] = (int) $db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM portal_configurator_fields WHERE portal_product_id = ?', [$productId]);
        return $db->insert('portal_configurator_fields', $data);
    }

    public static function saveOption(int $fieldId, ?int $id, array $in): int
    {
        $label = trim((string) ($in['label_fr'] ?? ''));
        if ($label === '') {
            throw new \DomainException(t('op.err.name_required'));
        }
        $db = Portal::db();
        $data = [
            'label_fr' => mb_substr($label, 0, 120), 'label_ar' => mb_substr(trim((string) ($in['label_ar'] ?? '')), 0, 120) ?: null,
            'price_mode' => in_array($in['price_mode'] ?? '', self::PRICE_MODES, true) ? $in['price_mode'] : 'none',
            'price_value' => round((float) str_replace(',', '.', (string) ($in['price_value'] ?? 0)), 2),
            'is_default' => !empty($in['is_default']) ? 1 : 0, 'is_active' => isset($in['is_active']) ? (!empty($in['is_active']) ? 1 : 0) : 1,
        ];
        if ($data['price_mode'] === 'percent' && ($data['price_value'] < -90 || $data['price_value'] > 500)) {
            throw new \DomainException(t('op.err.percent'));
        }
        if ($data['is_default']) {
            $db->query('UPDATE portal_product_options SET is_default = 0 WHERE field_id = ?', [$fieldId]);
        }
        if ($id) {
            $db->update('portal_product_options', $data, 'id = :id AND field_id = :f', ['id' => $id, 'f' => $fieldId]);
            return $id;
        }
        $data['field_id'] = $fieldId;
        $data['sort_order'] = (int) $db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM portal_product_options WHERE field_id = ?', [$fieldId]);
        return $db->insert('portal_product_options', $data);
    }

    /** Déplace un élément d'un cran (haut / bas) dans son groupe. */
    public static function move(string $kind, int $id, int $dir): void
    {
        [$table, $group] = match ($kind) {
            'category' => ['portal_categories', null],
            'product' => ['portal_products', 'category_id'],
            'field' => ['portal_configurator_fields', 'portal_product_id'],
            'option' => ['portal_product_options', 'field_id'],
            default => throw new \DomainException('Type inconnu.'),
        };
        $db = Portal::db();
        $row = $db->fetch("SELECT * FROM {$table} WHERE id = ?", [$id]);
        if (!$row) {
            return;
        }
        $rows = $group ? $db->fetchAll("SELECT id FROM {$table} WHERE {$group} = ? ORDER BY sort_order, id", [$row[$group]]) : $db->fetchAll("SELECT id FROM {$table} ORDER BY sort_order, id");
        $ids = array_map('intval', array_column($rows, 'id'));
        $i = array_search($id, $ids, true);
        $j = $i + ($dir < 0 ? -1 : 1);
        if ($i === false || $j < 0 || $j >= count($ids)) {
            return;
        }
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        foreach ($ids as $k => $rid) {
            $db->query("UPDATE {$table} SET sort_order = ? WHERE id = ?", [$k + 1, $rid]);
        }
    }

    public static function delete(string $kind, int $id): void
    {
        $db = Portal::db();
        match ($kind) {
            'category' => $db->fetchColumn('SELECT COUNT(*) FROM portal_products WHERE category_id = ?', [$id])
                ? throw new \DomainException(t('op.err.category_not_empty')) : $db->query('DELETE FROM portal_categories WHERE id = ?', [$id]),
            // Un produit déjà commandé est désactivé (les demandes gardent leur copie), sinon supprimé
            'product' => $db->fetchColumn('SELECT COUNT(*) FROM portal_order_items WHERE portal_product_id = ?', [$id])
                ? $db->query('UPDATE portal_products SET is_active = 0 WHERE id = ?', [$id]) : $db->query('DELETE FROM portal_products WHERE id = ?', [$id]),
            'field' => $db->query('DELETE FROM portal_configurator_fields WHERE id = ?', [$id]),
            'option' => $db->query('DELETE FROM portal_product_options WHERE id = ?', [$id]),
            default => throw new \DomainException('Type inconnu.'),
        };
    }

    public static function toggleFavorite(int $pcId, int $productId): bool
    {
        $db = Portal::db();
        if ($db->fetchColumn('SELECT 1 FROM portal_favorites WHERE portal_customer_id = ? AND portal_product_id = ?', [$pcId, $productId])) {
            $db->query('DELETE FROM portal_favorites WHERE portal_customer_id = ? AND portal_product_id = ?', [$pcId, $productId]);
            return false;
        }
        $db->query('INSERT IGNORE INTO portal_favorites (portal_customer_id, portal_product_id) VALUES (?, ?)', [$pcId, $productId]);
        return true;
    }

    public static function favorites(int $pcId): array
    {
        return array_map([self::class, 'hydrate'], Portal::db()->fetchAll('SELECT p.*, c.slug AS category_slug, c.name_fr AS category_fr, c.name_ar AS category_ar
            FROM portal_favorites f JOIN portal_products p ON p.id = f.portal_product_id JOIN portal_categories c ON c.id = p.category_id
            WHERE f.portal_customer_id = ? AND p.is_active = 1 ORDER BY f.created_at DESC', [$pcId]));
    }

    public static function favoriteIds(int $pcId): array
    {
        return array_map('intval', array_column(Portal::db()->fetchAll('SELECT portal_product_id FROM portal_favorites WHERE portal_customer_id = ?', [$pcId]), 'portal_product_id'));
    }
}
