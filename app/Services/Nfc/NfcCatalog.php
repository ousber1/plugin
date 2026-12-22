<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\AuditLog;
use App\Core\Database;
use App\Core\Settings;

/**
 * Catalogue NFC : produits (chacun adossé à un produit POS vendu), matières de carte, finitions, modèles de puces,
 * fournisseurs (fiche fournisseur POS + infos NFC).
 */
final class NfcCatalog
{
    private static function db(): Database
    {
        return Database::instance();
    }

    private static function dec(mixed $v, float $min = 0, float $max = 1e9, int $dp = 4): float
    {
        $f = is_numeric(str_replace(',', '.', (string) $v)) ? (float) str_replace(',', '.', (string) $v) : 0.0;
        return round(max($min, min($max, $f)), $dp);
    }

    /* ================================================================== Produits */

    public static function products(bool $activeOnly = false): array
    {
        return self::db()->fetchAll('SELECT p.*, m.name AS material_name, m.kind AS material_kind, m.is_blank_card, m.requires_on_metal_chip, c.code AS chip_code, c.ic_type,
                pr.selling_price, pr.code AS pos_code
            FROM nfc_card_products p JOIN nfc_card_materials m ON m.id = p.card_material_id JOIN nfc_chip_models c ON c.id = p.chip_model_id
            JOIN products pr ON pr.id = p.product_id' . ($activeOnly ? ' WHERE p.is_active = 1' : '') . ' ORDER BY p.route, p.name');
    }

    public static function product(int $id): array
    {
        $p = self::db()->fetch('SELECT p.*, m.name AS material_name, m.kind AS material_kind, m.is_blank_card, m.requires_on_metal_chip, m.unit_cost AS material_cost,
                m.material_id AS card_stock_material_id, c.code AS chip_code, c.ic_type, c.unit_cost AS chip_cost, c.material_id AS chip_stock_material_id, pr.selling_price
            FROM nfc_card_products p JOIN nfc_card_materials m ON m.id = p.card_material_id JOIN nfc_chip_models c ON c.id = p.chip_model_id
            JOIN products pr ON pr.id = p.product_id WHERE p.id = ?', [$id]);
        if (!$p) {
            throw new \DomainException(t('nfc.err.not_found'));
        }
        $p['price_tiers'] = json_decode((string) ($p['price_tiers'] ?? '[]'), true) ?: [];
        $p['default_finishings'] = json_decode((string) ($p['default_finishings'] ?? '[]'), true) ?: [];
        return $p;
    }

    /** Crée / met à jour un produit NFC et son produit POS (prix de vente = prix unitaire de base calculé). */
    public static function saveProduct(int $id, array $in): int
    {
        $db = self::db();
        $route = in_array($in['route'] ?? '', ['ready_made', 'custom'], true) ? $in['route'] : 'ready_made';
        $mat = $db->fetch('SELECT * FROM nfc_card_materials WHERE id = ?', [(int) ($in['card_material_id'] ?? 0)]);
        $chip = $db->fetch('SELECT * FROM nfc_chip_models WHERE id = ?', [(int) ($in['chip_model_id'] ?? 0)]);
        if (!$mat || !$chip) {
            throw new \DomainException(t('nfc.err.product_material'));
        }
        if ($route === 'ready_made' && !(int) $mat['is_blank_card']) {
            throw new \DomainException(t('nfc.err.ready_needs_blank'));
        }
        if ($route === 'custom' && (int) $mat['is_blank_card']) {
            throw new \DomainException(t('nfc.err.custom_no_blank'));
        }
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 150);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['code'] ?? '')) ?? '');
        if ($name === '' || $code === '') {
            throw new \DomainException(t('nfc.err.name_code'));
        }
        if ($db->fetchColumn('SELECT id FROM nfc_card_products WHERE code = ? AND id <> ?', [$code, $id])) {
            throw new \DomainException(t('nfc.err.code_taken'));
        }
        $tiers = [];
        $raw = is_string($in['price_tiers'] ?? null) ? json_decode($in['price_tiers'], true) : ($in['price_tiers'] ?? []);
        foreach (is_array($raw) ? $raw : [] as $tr) {
            $q = (int) ($tr['min_qty'] ?? 0);
            $d = self::dec($tr['discount'] ?? 0, 0, 90, 2);
            if ($q > 1 && $d > 0) {
                $tiers[$q] = ['min_qty' => $q, 'discount' => $d];
            }
        }
        ksort($tiers);
        $fin = array_values(array_filter(array_map('strval', (array) ($in['default_finishings'] ?? [])), static fn($c) => preg_match('/^[a-z0-9_]{2,40}$/', $c)));
        $row = [
            'code' => $code, 'name' => $name, 'name_ar' => mb_substr(trim((string) ($in['name_ar'] ?? '')), 0, 150) ?: null, 'route' => $route,
            'card_material_id' => (int) $mat['id'], 'chip_model_id' => (int) $chip['id'],
            'width_mm' => self::dec($in['width_mm'] ?? 85, 30, 200, 2), 'height_mm' => self::dec($in['height_mm'] ?? 55, 20, 200, 2),
            'corner_radius_mm' => self::dec($in['corner_radius_mm'] ?? 3, 0, 20, 2), 'sides' => (int) ($in['sides'] ?? 2) === 1 ? 1 : 2,
            'print_cost_per_side' => self::dec($in['print_cost_per_side'] ?? 0), 'assembly_cost' => self::dec($in['assembly_cost'] ?? 0),
            'design_cost' => self::dec($in['design_cost'] ?? 0, 0, 1e7, 2), 'programming_minutes' => self::dec($in['programming_minutes'] ?? 0.5, 0, 60, 2),
            'qc_minutes' => self::dec($in['qc_minutes'] ?? 0.3, 0, 60, 2), 'labor_rate_hour' => self::dec($in['labor_rate_hour'] ?? 60, 0, 10000, 2),
            'packaging_cost' => self::dec($in['packaging_cost'] ?? 0), 'waste_percent' => self::dec($in['waste_percent'] ?? 5, 0, 60, 2),
            'hosting_cost_year' => self::dec($in['hosting_cost_year'] ?? 0, 0, 1e6, 2), 'other_cost' => self::dec($in['other_cost'] ?? 0),
            'margin_percent' => self::dec($in['margin_percent'] ?? 60, 0, 1000, 2), 'price_tiers' => json_encode(array_values($tiers)),
            'default_finishings' => json_encode($fin), 'description' => mb_substr(trim((string) ($in['description'] ?? '')), 0, 2000) ?: null,
            'is_active' => !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0,
        ];
        return $db->transaction(static function (Database $db) use ($id, $row, $name): int {
            $unit = (int) ($db->fetchColumn("SELECT id FROM units WHERE symbol IN ('pc','u') ORDER BY symbol = 'pc' DESC LIMIT 1") ?: 1);
            if ($id) {
                $old = $db->fetch('SELECT product_id FROM nfc_card_products WHERE id = ?', [$id]) ?? throw new \DomainException(t('nfc.err.not_found'));
                $db->update('nfc_card_products', $row, 'id = :id', ['id' => $id]);
                $pid = (int) $old['product_id'];
            } else {
                $pid = (int) $db->insert('products', ['code' => $row['code'], 'name' => $name, 'product_type' => 'finished_good', 'unit_id' => $unit,
                    'tax_id' => (int) Settings::get('default_tax_id', 1) ?: null, 'selling_price' => 0, 'track_stock' => 0, 'is_active' => 1,
                    'description' => 'Carte de visite NFC — prix calculé par le module Cartes NFC selon la quantité et les finitions.']);
                $id = (int) $db->insert('nfc_card_products', $row + ['product_id' => $pid]);
            }
            $cost = NfcCosting::compute(self::product($id), 1, [], false);
            $db->update('products', ['name' => $name, 'selling_price' => $cost['unit_price'], 'estimated_cost' => $cost['unit_cost'], 'is_active' => $row['is_active']],
                'id = :id', ['id' => $pid]);
            AuditLog::log('update', 'nfc', 'nfc_card_product', $id, 'Produit NFC ' . $row['code']);
            return $id;
        });
    }

    /* ================================================================== Matières, finitions, puces */

    public static function materials(bool $activeOnly = false): array
    {
        return self::db()->fetchAll('SELECT cm.*, m.stock_quantity, m.min_stock, m.code AS pos_code FROM nfc_card_materials cm LEFT JOIN materials m ON m.id = cm.material_id'
            . ($activeOnly ? ' WHERE cm.is_active = 1' : '') . ' ORDER BY cm.is_blank_card DESC, cm.name');
    }

    public static function saveMaterial(int $id, array $in): int
    {
        $db = self::db();
        $kind = in_array($in['kind'] ?? '', ['pvc', 'pvc_transparent', 'wood', 'paper', 'metal', 'other'], true) ? $in['kind'] : 'other';
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['code'] ?? '')) ?? '');
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
        if ($code === '' || $name === '') {
            throw new \DomainException(t('nfc.err.name_code'));
        }
        if ($db->fetchColumn('SELECT id FROM nfc_card_materials WHERE code = ? AND id <> ?', [$code, $id])) {
            throw new \DomainException(t('nfc.err.code_taken'));
        }
        $row = ['code' => $code, 'name' => $name, 'name_ar' => mb_substr(trim((string) ($in['name_ar'] ?? '')), 0, 120) ?: null, 'kind' => $kind,
            'thickness_mm' => self::dec($in['thickness_mm'] ?? 0.76, 0.1, 10, 2), 'is_blank_card' => !empty($in['is_blank_card']) ? 1 : 0,
            'requires_on_metal_chip' => $kind === 'metal' ? 1 : (!empty($in['requires_on_metal_chip']) ? 1 : 0),
            'unit_cost' => self::dec($in['unit_cost'] ?? 0), 'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500) ?: null,
            'is_active' => !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0];
        if ($id) {
            $db->update('nfc_card_materials', $row, 'id = :id', ['id' => $id]);
            $mid = (int) $db->fetchColumn('SELECT material_id FROM nfc_card_materials WHERE id = ?', [$id]);
            if ($mid) {
                $db->update('materials', ['name' => $name], 'id = :id', ['id' => $mid]);
            }
            return $id;
        }
        $unit = (int) ($db->fetchColumn("SELECT id FROM units WHERE symbol IN ('pc','u') ORDER BY symbol = 'pc' DESC LIMIT 1") ?: 1);
        $mid = (int) $db->insert('materials', ['code' => 'NFCM-' . $code, 'name' => $name, 'material_type' => 'other', 'unit_id' => $unit, 'unit_cost' => $row['unit_cost'],
            'stock_quantity' => 0, 'min_stock' => 20, 'notes' => 'Module cartes NFC', 'is_active' => 1]);
        return (int) $db->insert('nfc_card_materials', $row + ['material_id' => $mid]);
    }

    public static function finishings(bool $activeOnly = false): array
    {
        return self::db()->fetchAll('SELECT * FROM nfc_finishing_options' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, name');
    }

    public static function saveFinishing(int $id, array $in): int
    {
        $db = self::db();
        $code = strtolower(preg_replace('/[^A-Za-z0-9_]/', '', (string) ($in['code'] ?? '')) ?? '');
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
        if ($code === '' || $name === '') {
            throw new \DomainException(t('nfc.err.name_code'));
        }
        if ($db->fetchColumn('SELECT id FROM nfc_finishing_options WHERE code = ? AND id <> ?', [$code, $id])) {
            throw new \DomainException(t('nfc.err.code_taken'));
        }
        $row = ['code' => $code, 'name' => $name, 'name_ar' => mb_substr(trim((string) ($in['name_ar'] ?? '')), 0, 120) ?: null,
            'applies_to' => in_array($in['applies_to'] ?? '', ['all', 'ready_made', 'custom'], true) ? $in['applies_to'] : 'all',
            'unit_cost' => self::dec($in['unit_cost'] ?? 0), 'setup_cost' => self::dec($in['setup_cost'] ?? 0, 0, 1e7, 2),
            'minutes_per_unit' => self::dec($in['minutes_per_unit'] ?? 0, 0, 600, 2), 'is_active' => !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0];
        if ($id) {
            $db->update('nfc_finishing_options', $row, 'id = :id', ['id' => $id]);
            return $id;
        }
        return (int) $db->insert('nfc_finishing_options', $row + ['sort_order' => (int) $db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM nfc_finishing_options')]);
    }

    public static function chipModels(): array
    {
        return self::db()->fetchAll('SELECT c.*, m.stock_quantity, m.unit_cost AS avg_cost,
                (SELECT COUNT(*) FROM nfc_chips ch WHERE ch.chip_model_id = c.id AND ch.status = \'available\' AND ch.is_demo = 0) AS registered_available
            FROM nfc_chip_models c LEFT JOIN materials m ON m.id = c.material_id ORDER BY c.user_memory_bytes');
    }

    public static function saveChipModel(int $id, array $in): void
    {
        self::db()->update('nfc_chip_models', ['unit_cost' => self::dec($in['unit_cost'] ?? 0), 'min_stock' => max(0, (int) ($in['min_stock'] ?? 0)),
            'is_active' => !empty($in['is_active']) ? 1 : 0], 'id = :id', ['id' => $id]);
        $mid = (int) self::db()->fetchColumn('SELECT material_id FROM nfc_chip_models WHERE id = ?', [$id]);
        if ($mid) {
            self::db()->update('materials', ['min_stock' => max(0, (int) ($in['min_stock'] ?? 0))], 'id = :id', ['id' => $mid]);
        }
    }

    public static function suppliers(): array
    {
        return self::db()->fetchAll('SELECT ns.*, s.name, s.phone, s.email FROM nfc_suppliers ns JOIN suppliers s ON s.id = ns.supplier_id ORDER BY s.name');
    }

    public static function saveSupplier(array $in): int
    {
        $db = self::db();
        $sid = (int) ($in['supplier_id'] ?? 0);
        if (!$sid || !$db->fetchColumn('SELECT id FROM suppliers WHERE id = ? AND deleted_at IS NULL', [$sid])) {
            throw new \DomainException(t('nfc.err.supplier'));
        }
        $row = ['lead_time_days' => (int) ($in['lead_time_days'] ?? 0) ?: null, 'min_order_qty' => (int) ($in['min_order_qty'] ?? 0) ?: null,
            'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500) ?: null, 'is_active' => 1];
        $id = (int) $db->fetchColumn('SELECT id FROM nfc_suppliers WHERE supplier_id = ?', [$sid]);
        if ($id) {
            $db->update('nfc_suppliers', $row, 'id = :id', ['id' => $id]);
            return $id;
        }
        return (int) $db->insert('nfc_suppliers', $row + ['supplier_id' => $sid]);
    }
}
