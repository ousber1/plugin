<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\AuditLog;
use App\Core\Database;

/**
 * Catalogue de la papeterie : familles (A–E), secteurs, types de documents, formats de page,
 * étapes du flux de production.
 */
final class StationeryCatalog
{
    /** Formats normalisés (mm, portrait). DL / C5 / C4 : enveloppes (paysage). */
    public const FORMATS = [
        'A3' => [297.0, 420.0], 'A4' => [210.0, 297.0], 'A5' => [148.0, 210.0], 'A6' => [105.0, 148.0],
        'Letter' => [215.9, 279.4], 'DL' => [220.0, 110.0], 'C5' => [229.0, 162.0], 'C4' => [324.0, 229.0],
    ];

    /** Étapes, dans l'ordre du flux. */
    public const STATUSES = ['draft', 'design', 'waiting_info', 'waiting_approval', 'approved', 'ready', 'printing', 'finishing',
        'quality_control', 'ready_delivery', 'delivered', 'cancelled'];

    /** Transitions manuelles permises (l'accord client et la commande passent par leurs propres actions). */
    public const TRANSITIONS = [
        'draft' => ['design', 'waiting_info', 'cancelled'],
        'design' => ['waiting_info', 'draft', 'cancelled'],
        'waiting_info' => ['design', 'cancelled'],
        'waiting_approval' => ['design', 'cancelled'],
        'approved' => ['design', 'cancelled'],
        'ready' => ['printing', 'cancelled'],
        'printing' => ['finishing', 'quality_control'],
        'finishing' => ['quality_control', 'printing'],
        'quality_control' => ['ready_delivery', 'printing', 'finishing'],
        'ready_delivery' => ['delivered', 'quality_control'],
        'delivered' => [],
        'cancelled' => ['draft'],
    ];

    /** Étape papeterie → étape de l'ordre de production POS. */
    public const PRODUCTION_MAP = [
        'printing' => 'production', 'finishing' => 'finishing', 'quality_control' => 'quality_control',
        'ready_delivery' => 'ready', 'delivered' => 'completed', 'cancelled' => 'cancelled',
    ];

    public const PRODUCTION_STAGES = ['ready', 'printing', 'finishing', 'quality_control', 'ready_delivery'];

    public const CHECKLIST = ['size', 'customer_info', 'logo', 'spelling', 'numbering', 'recto_verso', 'paper', 'finishing'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function categories(?string $kind = null, bool $activeOnly = true): array
    {
        $w = [];
        $p = [];
        if ($kind) {
            $w[] = 'kind = ?';
            $p[] = $kind;
        }
        if ($activeOnly) {
            $w[] = 'is_active = 1';
        }
        return self::db()->fetchAll('SELECT * FROM stationery_categories' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY sort_order, name', $p);
    }

    public static function types(bool $activeOnly = true, ?int $categoryId = null): array
    {
        $w = $activeOnly ? ['t.is_active = 1'] : ['1 = 1'];
        $p = [];
        if ($categoryId) {
            $w[] = 't.category_id = ?';
            $p[] = $categoryId;
        }
        return self::db()->fetchAll('SELECT t.*, c.code AS category_code, c.name AS category_name, c.name_ar AS category_name_ar, c.icon,
                p.name AS product_name,
                (SELECT COUNT(*) FROM stationery_templates s WHERE s.document_type_id = t.id AND s.archived_at IS NULL) AS templates_count
            FROM stationery_document_types t JOIN stationery_categories c ON c.id = t.category_id LEFT JOIN products p ON p.id = t.product_id
            WHERE ' . implode(' AND ', $w) . ' ORDER BY c.sort_order, t.sort_order, t.name', $p);
    }

    public static function type(int $id): array
    {
        return self::db()->fetch('SELECT t.*, c.code AS category_code, c.name AS category_name FROM stationery_document_types t
            JOIN stationery_categories c ON c.id = t.category_id WHERE t.id = ?', [$id]) ?? throw new \DomainException(t('st.err.type_not_found'));
    }

    public static function typeByCode(string $code): ?array
    {
        return self::db()->fetch('SELECT * FROM stationery_document_types WHERE code = ?', [$code]);
    }

    /** Réglages d'un type : article POS lié (prix et TVA), format, quantité par défaut, actif. */
    public static function saveType(int $id, array $in): void
    {
        $t = self::type($id);
        $fmt = (string) ($in['page_format'] ?? $t['page_format']);
        [$w, $h] = self::size($fmt, (float) ($in['width_mm'] ?? $t['width_mm']), (float) ($in['height_mm'] ?? $t['height_mm']));
        $product = (int) ($in['product_id'] ?? 0) ?: null;
        if ($product && !self::db()->fetchColumn('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL', [$product])) {
            throw new \DomainException(t('st.err.product_not_found'));
        }
        self::db()->update('stationery_document_types', [
            'name' => mb_substr(trim((string) ($in['name'] ?? $t['name'])), 0, 150) ?: $t['name'],
            'name_ar' => mb_substr(trim((string) ($in['name_ar'] ?? $t['name_ar'])), 0, 150) ?: null,
            'page_format' => isset(self::FORMATS[$fmt]) ? $fmt : 'custom', 'width_mm' => $w, 'height_mm' => $h,
            'sides' => (int) ($in['sides'] ?? $t['sides']) === 2 ? 2 : 1,
            'default_qty' => max(1, min(1000000, (int) ($in['default_qty'] ?? $t['default_qty']))),
            'product_id' => $product, 'is_active' => !empty($in['is_active']) ? 1 : 0,
        ], 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'stationery', 'stationery_document_type', $id, 'Type de document ' . $t['code'] . ' modifié');
    }

    /** Dimensions d'un format (mm). Enveloppes : toujours à l'italienne ; « custom » : bornes 20–1200 mm, prises telles quelles. */
    public static function size(string $format, float $w = 0, float $h = 0, string $orientation = 'portrait'): array
    {
        if (!isset(self::FORMATS[$format])) {
            if ($w < 20 || $h < 20 || $w > 1200 || $h > 1200) {
                throw new \DomainException(t('st.err.custom_size'));
            }
            return [round($w, 2), round($h, 2)];
        }
        [$w, $h] = self::FORMATS[$format];
        if (in_array($format, ['DL', 'C5', 'C4'], true)) {
            return [$w, $h];
        }
        return $orientation === 'landscape' ? [max($w, $h), min($w, $h)] : [min($w, $h), max($w, $h)];
    }

    public static function statusBadge(string $s): string
    {
        return match ($s) {
            'draft' => 'secondary', 'design', 'waiting_info' => 'info', 'waiting_approval' => 'warning',
            'approved', 'ready' => 'primary', 'printing', 'finishing', 'quality_control' => 'dark',
            'ready_delivery', 'delivered' => 'success', default => 'danger',
        };
    }
}
