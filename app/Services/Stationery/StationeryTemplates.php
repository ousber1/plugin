<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Services\BonDesigner\BonAssets;

/**
 * Bibliothèque de modèles : filtres (secteur, type, format, langue, gratuit / premium, client, favoris, récents),
 * versions, duplication, import / export JSON (images incluses), modèles de départ.
 */
final class StationeryTemplates
{
    private static function db(): Database
    {
        return Database::instance();
    }

    /** Crée les modèles de départ (un par type + variantes sectorielles). Idempotent. */
    public static function ensureStarter(): int
    {
        $db = self::db();
        $made = 0;
        foreach (StationeryCatalog::types(false) as $t) {
            $code = 'starter_' . $t['code'];
            if ($db->fetchColumn('SELECT id FROM stationery_templates WHERE code = ?', [$code])) {
                continue;
            }
            $ar = in_array($t['category_code'], ['medical'], true);
            self::insert(['code' => $code, 'name' => $t['name'] . ' — classique', 'name_ar' => $t['name_ar'], 'document_type_id' => (int) $t['id'],
                'language' => $ar ? 'mixed' : 'fr', 'tier' => 'free', 'is_starter' => 1, 'portal_visible' => (int) $t['is_medical'] ? 0 : 1], StationeryStarters::layout($t, 'classic', $ar));
            $made++;
        }
        foreach (StationeryStarters::SECTOR_VARIANTS as $i => [$typeCode, $sector, $name, $style, $ar]) {
            $code = 'starter_' . $sector . '_' . $typeCode . '_' . $i;
            if ($db->fetchColumn('SELECT id FROM stationery_templates WHERE code = ?', [$code])) {
                continue;
            }
            $t = $db->fetch('SELECT * FROM stationery_document_types WHERE code = ?', [$typeCode]);
            $sid = $db->fetchColumn('SELECT id FROM stationery_categories WHERE code = ?', [$sector]);
            if (!$t || !$sid) {
                continue;
            }
            self::insert(['code' => $code, 'name' => $name, 'name_ar' => null, 'document_type_id' => (int) $t['id'], 'sector_id' => (int) $sid,
                'language' => $ar ? 'mixed' : 'fr', 'tier' => $style === 'band' ? 'premium' : 'free', 'is_starter' => 1, 'portal_visible' => (int) $t['is_medical'] ? 0 : 1],
                StationeryStarters::layout($t, $style, $ar));
            $made++;
        }
        return $made;
    }

    private static function insert(array $row, array $layout): int
    {
        $db = self::db();
        return $db->transaction(static function (Database $db) use ($row, $layout): int {
            $json = json_encode($layout, JSON_UNESCAPED_UNICODE);
            $id = (int) $db->insert('stationery_templates', $row + ['layout' => $json, 'version' => 1, 'created_by' => Auth::id()]);
            $db->insert('stationery_template_versions', ['template_id' => $id, 'version_no' => 1, 'layout' => $json, 'note' => 'Version initiale', 'created_by' => Auth::id()]);
            return $id;
        });
    }

    public static function find(int $id): ?array
    {
        $t = self::db()->fetch('SELECT s.*, d.name AS type_name, d.code AS type_code, d.is_medical, d.is_numbered, d.is_carnet, c.name AS sector_name,
                COALESCE(NULLIF(cu.company_name, \'\'), cu.full_name) AS customer_name
            FROM stationery_templates s JOIN stationery_document_types d ON d.id = s.document_type_id
            LEFT JOIN stationery_categories c ON c.id = s.sector_id LEFT JOIN customers cu ON cu.id = s.customer_id WHERE s.id = ?', [$id]);
        if ($t) {
            $t['layout'] = json_decode((string) $t['layout'], true) ?: StationeryLayout::blank(210, 297);
        }
        return $t;
    }

    public static function get(int $id): array
    {
        return self::find($id) ?? throw new \DomainException(t('st.err.template_not_found'));
    }

    /**
     * Recherche filtrée. $f : q, type, family, sector, format, language, tier, customer, favorites (bool), recent (bool), archived (bool)
     */
    public static function search(array $f, int $limit = 48, int $offset = 0): array
    {
        $w = [$f['archived'] ?? false ? 's.archived_at IS NOT NULL' : 's.archived_at IS NULL'];
        $p = [];
        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $w[] = '(s.name LIKE ? OR s.name_ar LIKE ? OR d.name LIKE ?)';
            array_push($p, '%' . $q . '%', '%' . $q . '%', '%' . $q . '%');
        }
        foreach (['type' => 's.document_type_id', 'family' => 'd.category_id', 'sector' => 's.sector_id', 'customer' => 's.customer_id'] as $k => $col) {
            if ((int) ($f[$k] ?? 0) > 0) {
                $w[] = "{$col} = ?";
                $p[] = (int) $f[$k];
            }
        }
        if (in_array($f['format'] ?? '', array_merge(array_keys(StationeryCatalog::FORMATS), ['custom']), true)) {
            $w[] = 'd.page_format = ?';
            $p[] = $f['format'];
        }
        if (in_array($f['language'] ?? '', ['fr', 'ar', 'mixed'], true)) {
            $w[] = 's.language = ?';
            $p[] = $f['language'];
        }
        if (in_array($f['tier'] ?? '', ['free', 'premium'], true)) {
            $w[] = 's.tier = ?';
            $p[] = $f['tier'];
        }
        if (!empty($f['favorites'])) {
            $w[] = 'fav.user_id IS NOT NULL';
        }
        if (!empty($f['customer_only'])) {
            $w[] = 's.customer_id IS NOT NULL';
        }
        $order = !empty($f['recent']) ? 's.last_used_at IS NULL, s.last_used_at DESC, s.id DESC' : 's.customer_id IS NULL, d.category_id, d.sort_order, s.sector_id IS NOT NULL, s.name';
        $uid = (int) Auth::id();
        $from = "FROM stationery_templates s JOIN stationery_document_types d ON d.id = s.document_type_id
            LEFT JOIN stationery_categories c ON c.id = s.sector_id LEFT JOIN customers cu ON cu.id = s.customer_id
            LEFT JOIN stationery_template_favorites fav ON fav.template_id = s.id AND fav.user_id = {$uid}
            WHERE " . implode(' AND ', $w);
        return [
            'rows' => self::db()->fetchAll("SELECT s.id, s.code, s.document_type_id AS type_id, s.name, s.name_ar, s.language, s.tier, s.customer_id, s.is_starter, s.portal_visible, s.version, s.usage_count,
                    s.last_used_at, s.updated_at, s.layout, d.name AS type_name, d.code AS type_code, d.page_format, d.width_mm, d.height_mm, d.is_medical,
                    c.name AS sector_name, COALESCE(NULLIF(cu.company_name, ''), cu.full_name) AS customer_name, fav.user_id IS NOT NULL AS is_favorite
                {$from} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}", $p),
            'total' => (int) self::db()->fetchColumn("SELECT COUNT(*) {$from}", $p),
        ];
    }

    public static function meta(array $in): array
    {
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 150);
        if ($name === '') {
            throw new \DomainException(t('st.err.name_required'));
        }
        $type = (int) ($in['document_type_id'] ?? 0);
        StationeryCatalog::type($type);
        $sector = (int) ($in['sector_id'] ?? 0) ?: null;
        if ($sector && !self::db()->fetchColumn("SELECT id FROM stationery_categories WHERE id = ? AND kind = 'sector'", [$sector])) {
            $sector = null;
        }
        $customer = (int) ($in['customer_id'] ?? 0) ?: null;
        if ($customer && !self::db()->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customer])) {
            throw new \DomainException(t('st.err.customer_required'));
        }
        return ['name' => $name, 'name_ar' => mb_substr(trim((string) ($in['name_ar'] ?? '')), 0, 150) ?: null, 'document_type_id' => $type, 'sector_id' => $sector,
            'language' => in_array($in['language'] ?? '', ['fr', 'ar', 'mixed'], true) ? $in['language'] : 'fr',
            'tier' => ($in['tier'] ?? '') === 'premium' ? 'premium' : 'free', 'customer_id' => $customer, 'portal_visible' => !empty($in['portal_visible']) ? 1 : 0];
    }

    /** Nouveau modèle à partir d'une mise en page (studio « Enregistrer comme modèle » ou création vierge). */
    public static function create(array $meta, ?array $layout = null): int
    {
        $m = self::meta($meta);
        if ($layout === null) {
            $layout = StationeryStarters::layout(StationeryCatalog::type($m['document_type_id']));
        }
        $id = self::insert($m, StationeryLayout::normalize($layout));
        AuditLog::log('create', 'stationery', 'stationery_template', $id, 'Modèle « ' . $m['name'] . ' » créé');
        return $id;
    }

    /** Enregistre une nouvelle version (verrou optimiste : $expected = version lue par le studio). */
    public static function saveLayout(int $id, array $layout, ?int $expected, string $note = ''): int
    {
        $layout = StationeryLayout::normalize($layout);
        $json = json_encode($layout, JSON_UNESCAPED_UNICODE);
        return self::db()->transaction(static function (Database $db) use ($id, $json, $expected, $note): int {
            $t = $db->fetch('SELECT id, version, layout, name FROM stationery_templates WHERE id = ? FOR UPDATE', [$id]) ?? throw new \DomainException(t('st.err.template_not_found'));
            if ($expected !== null && $expected !== (int) $t['version']) {
                throw new \DomainException(t('st.err.conflict'));
            }
            if ($t['layout'] === $json) {
                return (int) $t['version'];
            }
            $v = (int) $t['version'] + 1;
            $db->update('stationery_templates', ['layout' => $json, 'version' => $v], 'id = :id', ['id' => $id]);
            $db->insert('stationery_template_versions', ['template_id' => $id, 'version_no' => $v, 'layout' => $json, 'note' => mb_substr($note, 0, 255) ?: null, 'created_by' => Auth::id()]);
            return $v;
        });
    }

    public static function updateMeta(int $id, array $in): void
    {
        self::get($id);
        self::db()->update('stationery_templates', self::meta($in), 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'stationery', 'stationery_template', $id, 'Modèle modifié');
    }

    public static function versions(int $id): array
    {
        return self::db()->fetchAll('SELECT v.id, v.version_no, v.note, v.created_at, u.full_name FROM stationery_template_versions v
            LEFT JOIN users u ON u.id = v.created_by WHERE v.template_id = ? ORDER BY v.version_no DESC LIMIT 50', [$id]);
    }

    /** Restaure une ancienne version (crée une nouvelle version identique : l'historique reste complet). */
    public static function restore(int $id, int $versionNo): int
    {
        $v = self::db()->fetch('SELECT layout FROM stationery_template_versions WHERE template_id = ? AND version_no = ?', [$id, $versionNo]) ?? throw new \DomainException(t('st.err.not_found'));
        return self::saveLayout($id, json_decode((string) $v['layout'], true) ?: [], null, 'Restauration de la version ' . $versionNo);
    }

    public static function duplicate(int $id, ?int $customerId = null): int
    {
        $t = self::get($id);
        return self::insert(['name' => mb_substr($t['name'] . ' (copie)', 0, 150), 'name_ar' => $t['name_ar'], 'document_type_id' => (int) $t['document_type_id'],
            'sector_id' => $t['sector_id'], 'language' => $t['language'], 'tier' => $t['tier'], 'customer_id' => $customerId ?? $t['customer_id'],
            'is_starter' => 0, 'portal_visible' => 0], $t['layout']);
    }

    public static function archive(int $id, bool $archived): void
    {
        self::get($id);
        self::db()->update('stationery_templates', ['archived_at' => $archived ? date('Y-m-d H:i:s') : null], 'id = :id', ['id' => $id]);
    }

    public static function toggleFavorite(int $id): bool
    {
        self::get($id);
        $uid = (int) Auth::id();
        $db = self::db();
        if ($db->fetchColumn('SELECT 1 FROM stationery_template_favorites WHERE user_id = ? AND template_id = ?', [$uid, $id])) {
            $db->query('DELETE FROM stationery_template_favorites WHERE user_id = ? AND template_id = ?', [$uid, $id]);
            return false;
        }
        $db->insert('stationery_template_favorites', ['user_id' => $uid, 'template_id' => $id]);
        return true;
    }

    public static function touch(int $id): void
    {
        self::db()->query('UPDATE stationery_templates SET usage_count = usage_count + 1, last_used_at = NOW() WHERE id = ?', [$id]);
    }

    /** Export JSON autonome (images embarquées en base64). */
    public static function export(int $id): array
    {
        $t = self::get($id);
        $assets = [];
        foreach ($t['layout']['pages'] as $p) {
            foreach ($p['elements'] as $e) {
                $src = (string) ($e['props']['src'] ?? '');
                if (str_starts_with($src, 'asset:') && !isset($assets[$src]) && ($d = BonAssets::dataUri($src))) {
                    $assets[$src] = $d;
                }
            }
        }
        return ['format' => 'hoc-stationery-template', 'version' => 1, 'name' => $t['name'], 'name_ar' => $t['name_ar'], 'type_code' => $t['type_code'],
            'language' => $t['language'], 'tier' => $t['tier'], 'layout' => $t['layout'], 'assets' => $assets, 'exported_at' => date('c')];
    }

    public static function import(string $json): int
    {
        if (strlen($json) > 20 * 1024 * 1024) {
            throw new \DomainException(t('st.err.import_invalid'));
        }
        $d = json_decode($json, true);
        if (!is_array($d) || ($d['format'] ?? '') !== 'hoc-stationery-template' || !is_array($d['layout'] ?? null)) {
            throw new \DomainException(t('st.err.import_invalid'));
        }
        $type = StationeryCatalog::typeByCode((string) ($d['type_code'] ?? '')) ?? throw new \DomainException(t('st.err.type_not_found'));
        $map = [];
        foreach (is_array($d['assets'] ?? null) ? $d['assets'] : [] as $src => $uri) {
            if (is_string($src) && is_string($uri) && ($new = BonAssets::fromData($uri))) {
                $map[$src] = $new;
            }
        }
        $layout = $d['layout'];
        foreach ($layout['pages'] ?? [] as $pi => $p) {
            foreach ($p['elements'] ?? [] as $ei => $e) {
                $src = $e['props']['src'] ?? null;
                if (is_string($src) && str_starts_with($src, 'asset:')) {
                    $layout['pages'][$pi]['elements'][$ei]['props']['src'] = $map[$src] ?? 'logo';
                }
            }
        }
        return self::create(['name' => (string) ($d['name'] ?? 'Modèle importé'), 'name_ar' => $d['name_ar'] ?? null, 'document_type_id' => (int) $type['id'],
            'language' => $d['language'] ?? 'fr', 'tier' => $d['tier'] ?? 'free'], $layout);
    }

    /** Modèles ouverts à un client du portail B2B (visibles publiquement, réservés à lui, ou accordés). */
    public static function forPortal(int $customerId): array
    {
        return self::db()->fetchAll("SELECT s.id, s.name, s.name_ar, s.language, s.layout, d.name AS type_name, d.name_ar AS type_name_ar, d.code AS type_code,
                d.width_mm, d.height_mm, d.default_qty, c.name AS sector_name
            FROM stationery_templates s JOIN stationery_document_types d ON d.id = s.document_type_id AND d.is_active = 1
            LEFT JOIN stationery_categories c ON c.id = s.sector_id
            WHERE s.archived_at IS NULL
              AND (d.is_medical = 0 OR EXISTS (SELECT 1 FROM stationery_customer_profiles mp WHERE mp.customer_id = ? AND mp.is_medical = 1
                   AND mp.medical_verified_at IS NOT NULL AND mp.deleted_at IS NULL))
              AND (
                (s.portal_visible = 1 AND (s.customer_id IS NULL OR s.customer_id = ?))
                OR s.customer_id = ?
                OR s.id IN (SELECT template_id FROM stationery_customer_permissions WHERE customer_id = ? AND template_id IS NOT NULL AND can_order = 1))
            ORDER BY s.customer_id = ? DESC, d.category_id, d.sort_order, s.name", [$customerId, $customerId, $customerId, $customerId, $customerId]);
    }
}
