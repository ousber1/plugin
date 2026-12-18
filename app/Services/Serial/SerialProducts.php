<?php
declare(strict_types=1);

namespace App\Services\Serial;

use App\Core\Database;

/** Types de produits numérotés (13 types système + types personnalisés). */
final class SerialProducts
{
    public const ICONS = ['bi-ticket-perforated', 'bi-ticket', 'bi-ticket-detailed', 'bi-person-badge', 'bi-credit-card-2-front', 'bi-award', 'bi-shield-check', 'bi-percent',
        'bi-gift', 'bi-p-square', 'bi-receipt', 'bi-upc-scan', 'bi-tag', 'bi-123', 'bi-postcard', 'bi-stars'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function list(bool $activeOnly = false): array
    {
        return self::db()->fetchAll('SELECT p.*, t.name AS template_name, s.name AS series_name,
                (SELECT COUNT(*) FROM serial_templates x WHERE x.product_id = p.id AND x.is_archived = 0) AS templates,
                (SELECT COUNT(*) FROM serial_production_batches b WHERE b.product_id = p.id) AS batches
            FROM serial_products p LEFT JOIN serial_templates t ON t.id = p.default_template_id LEFT JOIN serial_numbering_series s ON s.id = p.default_series_id'
            . ($activeOnly ? ' WHERE p.is_active = 1' : '') . ' ORDER BY p.is_system DESC, p.name');
    }

    public static function find(int $id): ?array
    {
        $p = self::db()->fetch('SELECT * FROM serial_products WHERE id = ?', [$id]);
        if ($p) {
            $p['settings'] = json_decode((string) $p['settings'], true) ?: [];
        }
        return $p;
    }

    public static function save(?int $id, array $in): int
    {
        $name = trim((string) ($in['name'] ?? ''));
        if (mb_strlen($name) < 2) {
            throw new \DomainException('Nom du type obligatoire.');
        }
        $w = (float) ($in['width_mm'] ?? 0);
        $h = (float) ($in['height_mm'] ?? 0);
        if ($w < 10 || $h < 10 || $w > 450 || $h > 450) {
            throw new \DomainException('Dimensions par défaut : 10 à 450 mm.');
        }
        $icon = in_array($in['icon'] ?? '', self::ICONS, true) ? $in['icon'] : 'bi-ticket-perforated';
        $tplId = (int) ($in['default_template_id'] ?? 0) ?: null;
        $serId = (int) ($in['default_series_id'] ?? 0) ?: null;
        if ($tplId && !self::db()->fetchColumn('SELECT id FROM serial_templates WHERE id = ?', [$tplId])) {
            $tplId = null;
        }
        if ($serId && !self::db()->fetchColumn('SELECT id FROM serial_numbering_series WHERE id = ?', [$serId])) {
            $serId = null;
        }
        $row = ['name' => mb_substr($name, 0, 120), 'name_ar' => mb_substr(trim((string) ($in['name_ar'] ?? '')), 0, 120) ?: null, 'icon' => $icon,
            'width_mm' => round($w, 2), 'height_mm' => round($h, 2), 'bleed_mm' => max(0, min(10, round((float) ($in['bleed_mm'] ?? 2), 2))),
            'double_sided' => !empty($in['double_sided']) ? 1 : 0, 'default_template_id' => $tplId, 'default_series_id' => $serId,
            'is_active' => !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0];
        if ($id) {
            if (!self::find($id)) {
                throw new \DomainException('Type introuvable.');
            }
            self::db()->update('serial_products', $row, 'id = :wid', ['wid' => $id]);
            return $id;
        }
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: 'type')), '_') ?: 'type';
        $code = mb_substr($base, 0, 30);
        for ($i = 2; self::db()->fetchColumn('SELECT id FROM serial_products WHERE code = ?', [$code]); $i++) {
            $code = mb_substr($base, 0, 30) . '_' . $i;
        }
        return (int) self::db()->insert('serial_products', $row + ['code' => $code, 'is_system' => 0]);
    }

    public static function delete(int $id): void
    {
        $p = self::find($id) ?? throw new \DomainException('Type introuvable.');
        if ((int) $p['is_system']) {
            throw new \DomainException('Les types système ne peuvent pas être supprimés (désactivez-les si besoin).');
        }
        if ((int) self::db()->fetchColumn('SELECT COUNT(*) FROM serial_production_batches WHERE product_id = ?', [$id]) > 0) {
            throw new \DomainException('Ce type a déjà servi en production : désactivez-le plutôt.');
        }
        self::db()->query('UPDATE serial_templates SET product_id = NULL WHERE product_id = ?', [$id]);
        self::db()->query('DELETE FROM serial_products WHERE id = ?', [$id]);
    }
}
