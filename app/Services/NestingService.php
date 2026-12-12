<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;
use App\Core\Uploader;

/**
 * Auto nesting DTF & sticker : projets, visuels, contrôle des dispositions,
 * calcul de production et liaison stock / ordres de production.
 *
 * Le calcul des positions est fait par le moteur JavaScript (assets/js/nesting/engine.js)
 * dans le navigateur ; le serveur fait autorité sur la VALIDITÉ de la disposition
 * (zone utile, chevauchements) et sur les montants enregistrés.
 *
 * Unités : centimètres. Une position = coin haut-gauche de l'encombrement
 * (visuel + marge de découpe éventuelle) sur le rouleau, rotation 0 ou 90°.
 */
final class NestingService
{
    public const TYPES = [
        'dtf'     => ['DTF', 'bi-printer'],
        'sticker' => ['Sticker / vinyle', 'bi-scissors'],
    ];
    public const STATUSES = [
        'draft'    => ['Brouillon', 'secondary'],
        'ready'    => ['Prêt à imprimer', 'info'],
        'produced' => ['Produit', 'success'],
        'archived' => ['Archivé', 'dark'],
    ];
    public const STRATEGIES = ['fast' => 'Rapide', 'balanced' => 'Équilibré', 'max' => 'Optimisation maximale'];
    public const CUT_MODES = [
        'none'     => 'Sans découpe',
        'kiss'     => 'Mi-chair (kiss-cut)',
        'die'      => 'Pleine chair (die-cut)',
        'kiss_die' => 'Mi-chair + pleine chair autour',
    ];
    public const SHAPES = ['contour' => 'Contour du visuel', 'rect' => 'Rectangle', 'rounded' => 'Rectangle arrondi', 'ellipse' => 'Ellipse / rond'];
    public const MAX_COPIES = 5000;
    private const EPS = 0.002;

    /* ------------------------------------------------------------------
       Supports & tarifs
       ------------------------------------------------------------------ */

    public static function materials(?string $type = null, bool $activeOnly = true): array
    {
        $w = [];
        $p = [];
        if ($type) { $w[] = 'nm.type = ?'; $p[] = $type; }
        if ($activeOnly) { $w[] = 'nm.is_active = 1'; }
        return Database::instance()->fetchAll('SELECT nm.*, m.name AS stock_name, m.code AS stock_code, u.code AS stock_unit, m.length_m AS stock_roll_length, m.unit_cost AS stock_unit_cost
            FROM nesting_materials nm LEFT JOIN materials m ON m.id = nm.material_id LEFT JOIN units u ON u.id = m.unit_id'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY nm.type, nm.is_default DESC, nm.name', $p);
    }

    /** Projets liés à un ordre de production ou à une vente (boutons « Auto nesting »). */
    public static function linked(string $column, int $id): array
    {
        if (!in_array($column, ['production_order_id', 'sale_id'], true)) {
            return [];
        }
        return Database::instance()->fetchAll("SELECT id, number, name, type, status, used_length_cm FROM nesting_projects
            WHERE {$column} = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 10", [$id]);
    }

    public static function material(?int $id, string $type): ?array
    {
        $db = Database::instance();
        return ($id ? $db->fetch('SELECT * FROM nesting_materials WHERE id = ? AND type = ?', [$id, $type]) : null)
            ?: $db->fetch('SELECT * FROM nesting_materials WHERE type = ? AND is_active = 1 ORDER BY is_default DESC, id LIMIT 1', [$type]);
    }

    public static function saveMaterial(?int $id, array $in): int
    {
        $type = isset(self::TYPES[$in['type'] ?? '']) ? $in['type'] : throw new \DomainException('Type de support invalide.');
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
        if ($name === '') {
            throw new \DomainException('Indiquez le nom du support.');
        }
        $num = static fn(string $k, float $min, float $max) => self::num($in[$k] ?? 0, $min, $max, $k);
        $row = [
            'type' => $type, 'name' => $name, 'roll_width_cm' => self::num($in['roll_width_cm'] ?? 0, 5, 500, 'largeur du rouleau'),
            'material_id' => ((int) ($in['material_id'] ?? 0)) ?: null,
            'cost_per_m' => $num('cost_per_m', 0, 1e6), 'ink_cost_per_m2' => $num('ink_cost_per_m2', 0, 1e6),
            'print_cost_per_m' => $num('print_cost_per_m', 0, 1e6), 'sale_price_per_m' => $num('sale_price_per_m', 0, 1e6),
            'is_default' => empty($in['is_default']) ? 0 : 1, 'is_active' => !array_key_exists('is_active', $in) || !empty($in['is_active']) ? 1 : 0,
        ];
        $db = Database::instance();
        if ($row['material_id'] && !$db->fetchColumn('SELECT id FROM materials WHERE id = ? AND deleted_at IS NULL', [$row['material_id']])) {
            throw new \DomainException('Matière de stock introuvable.');
        }
        return $db->transaction(static function (Database $db) use ($id, $row): int {
            $action = $id ? 'update' : 'create';
            if ($row['is_default']) {
                $db->query('UPDATE nesting_materials SET is_default = 0 WHERE type = ?', [$row['type']]);
            }
            if ($id) {
                $db->update('nesting_materials', $row, 'id = :id', ['id' => $id]);
            } else {
                $id = $db->insert('nesting_materials', $row);
            }
            AuditLog::log($action, 'nesting', 'nesting_material', $id, 'Support d\'imbrication « ' . $row['name'] . ' »');
            return (int) $id;
        });
    }

    /* ------------------------------------------------------------------
       Projets
       ------------------------------------------------------------------ */

    public static function create(string $type, array $in = []): int
    {
        if (!isset(self::TYPES[$type])) {
            throw new \DomainException('Type de projet invalide.');
        }
        $db = Database::instance();
        $m = self::material(((int) ($in['nesting_material_id'] ?? 0)) ?: null, $type);
        $customerId = ((int) ($in['customer_id'] ?? 0)) ?: null;
        if ($customerId && !$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId])) {
            throw new \DomainException('Client introuvable.');
        }
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 190);
        $row = [
            'type' => $type, 'customer_id' => $customerId,
            'sale_id' => ((int) ($in['sale_id'] ?? 0)) ?: null, 'production_order_id' => ((int) ($in['production_order_id'] ?? 0)) ?: null,
            'nesting_material_id' => $m['id'] ?? null,
            'roll_width_cm' => $m ? (float) $m['roll_width_cm'] : ($type === 'dtf' ? 30 : 100),
            'margin_left_cm' => $type === 'dtf' ? 0.5 : 1, 'margin_right_cm' => $type === 'dtf' ? 0.5 : 1,
            'margin_top_cm' => 1, 'margin_bottom_cm' => 1, 'spacing_cm' => $type === 'dtf' ? 0.3 : 0.5,
            'cut_mode' => $type === 'sticker' ? 'kiss' : 'none', 'bleed_cm' => $type === 'sticker' ? 0.2 : 0, 'cut_offset_cm' => $type === 'sticker' ? 0.2 : 0,
            'cost_per_m' => (float) ($m['cost_per_m'] ?? 0), 'ink_cost_per_m2' => (float) ($m['ink_cost_per_m2'] ?? 0),
            'print_cost_per_m' => (float) ($m['print_cost_per_m'] ?? 0), 'sale_price_per_m' => (float) ($m['sale_price_per_m'] ?? 0),
            'created_by' => Auth::id(), 'updated_by' => Auth::id(),
        ];
        return $db->transaction(static function (Database $db) use ($row, $name, $type): int {
            $row['number'] = DocumentNumber::next('nesting_project');
            $row['name'] = $name !== '' ? $name : (($type === 'dtf' ? 'Planche DTF ' : 'Planche stickers ') . date('d/m/Y'));
            $id = $db->insert('nesting_projects', $row);
            AuditLog::log('create', 'nesting', 'nesting_project', $id, 'Projet d\'imbrication ' . $row['number'] . ' (' . self::TYPES[$type][0] . ')');
            return $id;
        });
    }

    /** Projet ouvert depuis un ordre de production (client, ticket et fichiers de la commande). */
    public static function fromProductionOrder(int $orderId, string $type): int
    {
        $o = Database::instance()->fetch('SELECT * FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$orderId]);
        if (!$o) {
            throw new \DomainException('Ordre de production introuvable.');
        }
        return self::create($type, ['customer_id' => $o['customer_id'], 'sale_id' => $o['sale_id'], 'production_order_id' => $o['id'],
            'name' => mb_substr($o['number'] . ' — ' . $o['title'], 0, 190)]);
    }

    public static function fromSale(int $saleId, string $type): int
    {
        $s = Database::instance()->fetch('SELECT id, number, customer_id FROM sales WHERE id = ?', [$saleId]);
        if (!$s) {
            throw new \DomainException('Vente introuvable.');
        }
        $prod = Database::instance()->fetchColumn("SELECT id FROM production_orders WHERE sale_id = ? AND deleted_at IS NULL AND status NOT IN ('completed','cancelled') ORDER BY id DESC LIMIT 1", [$saleId]);
        return self::create($type, ['customer_id' => $s['customer_id'], 'sale_id' => $s['id'], 'production_order_id' => $prod ?: null, 'name' => 'Ticket ' . $s['number']]);
    }

    public static function find(int $id): array
    {
        $p = Database::instance()->fetch('SELECT * FROM nesting_projects WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$p) {
            throw new \DomainException('Projet d\'imbrication introuvable.');
        }
        return $p;
    }

    public static function items(int $projectId): array
    {
        $rows = Database::instance()->fetchAll('SELECT * FROM nesting_items WHERE project_id = ? ORDER BY sort_order, id', [$projectId]);
        foreach ($rows as &$r) {
            $r['placements'] = self::decodePlacements($r['placements']);
        }
        return $rows;
    }

    private static function decodePlacements(?string $json): array
    {
        $a = $json ? json_decode($json, true) : [];
        return is_array($a) ? array_values(array_filter($a, 'is_array')) : [];
    }

    /** Marge d'encombrement autour du visuel (fond perdu ou décalage de découpe). */
    public static function pad(array $p): float
    {
        if ($p['type'] !== 'sticker') {
            return 0.0;
        }
        return max((float) $p['bleed_cm'], $p['cut_mode'] !== 'none' ? (float) $p['cut_offset_cm'] : 0.0);
    }

    /* ------------------------------------------------------------------
       Visuels
       ------------------------------------------------------------------ */

    /**
     * Envoi d'un visuel : « file » = original (PNG, SVG ou PDF) ; « raster » = PNG
     * d'impression produit par le navigateur pour un SVG / PDF.
     */
    public static function addUpload(int $projectId, array $in): array
    {
        $p = self::find($projectId);
        $maxKb = max(1, (int) Settings::get('nesting_max_upload_mb', 40)) * 1024;
        $folder = 'nesting/' . $projectId;
        $types = ['image/png' => 'png', 'application/pdf' => 'pdf', 'image/svg+xml' => 'svg', 'text/xml' => 'svg', 'application/xml' => 'svg', 'text/plain' => 'svg', 'text/html' => 'svg'];
        $saved = [];
        try {
            [$source, $mime, $size, $original] = Uploader::privateFile('file', $folder, $types, $maxKb);
            $saved[] = $source;
            $sourcePath = BASE_PATH . '/storage/uploads/' . $source;
            if (str_ends_with($source, '.svg')) {
                $head = (string) file_get_contents($sourcePath, false, null, 0, 16384);
                if (!preg_match('/<svg[\s>]/i', $head) || !ImpositionService::svgSafe((string) file_get_contents($sourcePath))) {
                    throw new \DomainException('Le fichier n\'est pas une image SVG valide.');
                }
                $mime = 'image/svg+xml';
            }
            if ($mime === 'image/png') {
                $raster = $source;
            } else {
                if (!Uploader::has('raster')) {
                    throw new \DomainException('Aperçu d\'impression manquant : le navigateur n\'a pas pu convertir ce fichier (' . strtoupper(pathinfo($source, PATHINFO_EXTENSION)) . ').');
                }
                [$raster] = Uploader::privateFile('raster', $folder, ['image/png' => 'png'], $maxKb);
                $saved[] = $raster;
            }
            $info = self::pngInfo(BASE_PATH . '/storage/uploads/' . $raster);
            $name = mb_substr(trim((string) ($in['name'] ?? '')) ?: preg_replace('/\.[a-z0-9]{2,4}$/i', '', $original), 0, 190) ?: 'Visuel';
            [$w, $h] = self::itemSize($in, $info);
            $id = Database::instance()->insert('nesting_items', [
                'project_id' => $projectId, 'name' => $name, 'original_name' => $original, 'source_path' => $source, 'source_mime' => $mime,
                'raster_path' => $raster, 'px_width' => $info['w'], 'px_height' => $info['h'], 'has_alpha' => $info['alpha'] ? 1 : 0,
                'file_size' => $size, 'width_cm' => $w, 'height_cm' => $h, 'quantity' => self::qty($in['quantity'] ?? 1),
                'allow_rotation' => 1, 'shape' => $info['alpha'] ? 'contour' : 'rect', 'placements' => '[]',
                'sort_order' => (int) Database::instance()->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM nesting_items WHERE project_id = ?', [$projectId]),
            ]);
        } catch (\Throwable $e) {
            foreach ($saved as $f) { @unlink(BASE_PATH . '/storage/uploads/' . $f); }
            throw $e instanceof \RuntimeException || $e instanceof \DomainException ? new \DomainException($e->getMessage()) : $e;
        }
        self::touch($p);
        AuditLog::log('upload', 'nesting', 'nesting_project', $projectId, 'Visuel « ' . $name . ' » ajouté à ' . $p['number']);
        return self::item($id);
    }

    /** Visuel sans fichier (gabarit) : sert au calcul de matière avant réception des fichiers. */
    public static function addPlaceholder(int $projectId, array $in): array
    {
        $p = self::find($projectId);
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 190) ?: 'Gabarit';
        [$w, $h] = self::itemSize($in, null);
        $id = Database::instance()->insert('nesting_items', [
            'project_id' => $projectId, 'name' => $name, 'width_cm' => $w, 'height_cm' => $h, 'quantity' => self::qty($in['quantity'] ?? 1),
            'allow_rotation' => 1, 'shape' => 'rect', 'placements' => '[]',
            'sort_order' => (int) Database::instance()->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM nesting_items WHERE project_id = ?', [$projectId]),
        ]);
        self::touch($p);
        return self::item($id);
    }

    /** Copie d'un visuel (mêmes fichiers) pour une autre taille ou quantité. */
    public static function duplicateItem(int $projectId, int $itemId): array
    {
        $it = self::itemOf($projectId, $itemId);
        unset($it['id'], $it['created_at'], $it['updated_at']);
        $it['name'] = mb_substr($it['name'] . ' (copie)', 0, 190);
        $it['placements'] = '[]';
        $it['sort_order'] = (int) $it['sort_order'] + 1;
        $id = Database::instance()->insert('nesting_items', $it);
        self::touch(self::find($projectId));
        return self::item($id);
    }

    public static function deleteItem(int $projectId, int $itemId): void
    {
        $it = self::itemOf($projectId, $itemId);
        $db = Database::instance();
        $db->query('DELETE FROM nesting_items WHERE id = ?', [$itemId]);
        // Fichiers supprimés seulement s'ils ne servent plus à une copie du visuel
        foreach (array_unique(array_filter([$it['source_path'], $it['raster_path']])) as $f) {
            if (!$db->fetchColumn('SELECT COUNT(*) FROM nesting_items WHERE source_path = ? OR raster_path = ?', [$f, $f]) && self::safePath($f)) {
                @unlink(BASE_PATH . '/storage/uploads/' . $f);
            }
        }
        self::touch(self::find($projectId));
        AuditLog::log('delete', 'nesting', 'nesting_project', $projectId, 'Visuel « ' . $it['name'] . ' » supprimé');
    }

    public static function item(int $id): array
    {
        $r = Database::instance()->fetch('SELECT * FROM nesting_items WHERE id = ?', [$id]);
        $r['placements'] = self::decodePlacements($r['placements']);
        return $r;
    }

    private static function itemOf(int $projectId, int $itemId): array
    {
        $it = Database::instance()->fetch('SELECT * FROM nesting_items WHERE id = ? AND project_id = ?', [$itemId, $projectId]);
        if (!$it) {
            throw new \DomainException('Visuel introuvable.');
        }
        return $it;
    }

    public static function safePath(?string $rel): bool
    {
        return $rel !== null && (bool) preg_match('#^nesting/\d+/[a-f0-9]{32}\.(png|svg|pdf)$#', $rel);
    }

    /** Dimensions et transparence d'un PNG (lecture de l'en-tête, sans décodage). */
    public static function pngInfo(string $path): array
    {
        $size = @getimagesize($path);
        if (!$size || $size[2] !== IMAGETYPE_PNG) {
            throw new \DomainException('Le fichier d\'impression doit être une image PNG valide.');
        }
        [$w, $h] = $size;
        if ($w < 1 || $h < 1 || $w > 30000 || $h > 30000 || $w * $h > 200_000_000) {
            throw new \DomainException('Image trop grande (' . $w . ' × ' . $h . ' px) : 30 000 px par côté et 200 mégapixels au maximum.');
        }
        $fh = fopen($path, 'rb');
        $sig = fread($fh, 8);
        $alpha = false;
        while (!feof($fh)) {
            $hdr = fread($fh, 8);
            if (strlen($hdr) < 8) { break; }
            $len = unpack('N', substr($hdr, 0, 4))[1];
            $type = substr($hdr, 4, 4);
            if ($type === 'IHDR') {
                $data = fread($fh, $len);
                $alpha = in_array(ord($data[9]), [4, 6], true);
                fseek($fh, 4, SEEK_CUR);
                continue;
            }
            if ($type === 'tRNS') { $alpha = true; break; }
            if ($type === 'IDAT' || $type === 'IEND') { break; }
            fseek($fh, $len + 4, SEEK_CUR);
        }
        fclose($fh);
        return ['w' => $w, 'h' => $h, 'alpha' => $alpha && $sig === "\x89PNG\r\n\x1a\n"];
    }

    private static function itemSize(array $in, ?array $info): array
    {
        $w = self::num($in['width_cm'] ?? 0, 0, 500, 'largeur');
        $h = self::num($in['height_cm'] ?? 0, 0, 500, 'hauteur');
        if (($w <= 0 || $h <= 0) && $info) {
            // 300 DPI par défaut quand le navigateur n'a pas transmis de dimensions
            $w = $w > 0 ? $w : round($info['w'] / 300 * 2.54, 2);
            $h = $h > 0 ? $h : round($info['h'] / 300 * 2.54, 2);
        }
        if ($w < 0.1 || $h < 0.1) {
            throw new \DomainException('Indiquez les dimensions du visuel (0,1 cm minimum).');
        }
        return [round($w, 2), round($h, 2)];
    }

    private static function qty(mixed $v): int
    {
        $q = (int) $v;
        if ($q < 0 || $q > self::MAX_COPIES) {
            throw new \DomainException('Quantité invalide (0 à ' . self::MAX_COPIES . ').');
        }
        return $q;
    }

    private static function num(mixed $v, float $min, float $max, string $label): float
    {
        $f = is_numeric($v) ? (float) $v : (is_string($v) && is_numeric(str_replace(',', '.', $v)) ? (float) str_replace(',', '.', $v) : NAN);
        if (is_nan($f) || $f < $min || $f > $max) {
            throw new \DomainException('Valeur invalide pour « ' . str_replace('_', ' ', $label) . ' » (' . self::fmt($min) . ' à ' . self::fmt($max) . ').');
        }
        return $f;
    }

    private static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',');
    }

    private static function touch(array $p): void
    {
        Database::instance()->query('UPDATE nesting_projects SET version = version + 1, updated_by = ? WHERE id = ?', [Auth::id(), $p['id']]);
    }

    /* ------------------------------------------------------------------
       Enregistrement de la disposition (contrôlée côté serveur)
       ------------------------------------------------------------------ */

    /**
     * @param array $data {version, project:{…paramètres}, items:[{id, name, width_cm, height_cm, quantity, allow_rotation, shape, sort_order, placements}]}
     * @return array projet à jour + statistiques
     */
    public static function save(int $projectId, array $data): array
    {
        $db = Database::instance();
        return $db->transaction(static function (Database $db) use ($projectId, $data): array {
            $p = $db->fetch('SELECT * FROM nesting_projects WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$projectId]);
            if (!$p) {
                throw new \DomainException('Projet d\'imbrication introuvable.');
            }
            if (isset($data['version']) && (int) $data['version'] !== (int) $p['version']) {
                throw new \DomainException('Le projet a été modifié entre-temps (autre poste ou autre onglet). Rechargez la page avant d\'enregistrer.');
            }
            $settings = self::settings($p, (array) ($data['project'] ?? []));
            $p = array_merge($p, $settings);
            $current = [];
            foreach ($db->fetchAll('SELECT * FROM nesting_items WHERE project_id = ?', [$projectId]) as $r) {
                $current[(int) $r['id']] = $r;
            }
            $items = [];
            foreach ((array) ($data['items'] ?? []) as $in) {
                $id = (int) ($in['id'] ?? 0);
                if (!isset($current[$id])) {
                    throw new \DomainException('Visuel inconnu dans la disposition (rechargez la page).');
                }
                $items[$id] = array_merge($current[$id], [
                    'name' => mb_substr(trim((string) ($in['name'] ?? $current[$id]['name'])), 0, 190) ?: $current[$id]['name'],
                    'width_cm' => round(self::num($in['width_cm'] ?? 0, 0.1, 500, 'largeur'), 2),
                    'height_cm' => round(self::num($in['height_cm'] ?? 0, 0.1, 500, 'hauteur'), 2),
                    'quantity' => self::qty($in['quantity'] ?? 0),
                    'allow_rotation' => empty($in['allow_rotation']) ? 0 : 1,
                    'shape' => isset(self::SHAPES[$in['shape'] ?? '']) ? $in['shape'] : 'rect',
                    'sort_order' => max(-32000, min(32000, (int) ($in['sort_order'] ?? 0))),
                    'placements' => self::cleanPlacements($in['placements'] ?? []),
                ]);
            }
            foreach ($current as $id => $r) {
                $items[$id] ??= array_merge($r, ['placements' => self::decodePlacements($r['placements'])]);
            }
            if (array_sum(array_map(static fn($i) => (int) $i['quantity'], $items)) > self::MAX_COPIES) {
                throw new \DomainException('Trop d\'exemplaires : ' . self::MAX_COPIES . ' au maximum par projet.');
            }
            $errors = self::validateLayout($p, array_values($items));
            if ($errors) {
                throw new \DomainException('Disposition refusée : ' . implode(' ', $errors));
            }
            foreach ($items as $id => $it) {
                $db->update('nesting_items', [
                    'name' => $it['name'], 'width_cm' => $it['width_cm'], 'height_cm' => $it['height_cm'], 'quantity' => $it['quantity'],
                    'allow_rotation' => $it['allow_rotation'], 'shape' => $it['shape'], 'sort_order' => $it['sort_order'],
                    'placements' => json_encode($it['placements']),
                ], 'id = :id', ['id' => $id]);
            }
            $stats = self::stats($p, array_values($items));
            $status = $p['status'];
            if ($status === 'draft' && $stats['placed_copies'] > 0 && $stats['placed_copies'] === $stats['total_copies']) {
                $status = 'ready';
            } elseif ($status === 'ready' && ($stats['placed_copies'] === 0 || $stats['placed_copies'] < $stats['total_copies'])) {
                $status = 'draft';
            }
            $db->update('nesting_projects', $settings + [
                'used_length_cm' => $stats['used_length_cm'], 'printed_area_m2' => $stats['printed_area_m2'], 'utilization' => $stats['utilization'],
                'total_copies' => $stats['total_copies'], 'placed_copies' => $stats['placed_copies'],
                'total_cost' => $stats['total_cost'], 'total_price' => $stats['total_price'],
                'status' => $status, 'version' => (int) $p['version'] + 1, 'updated_by' => Auth::id(),
            ], 'id = :id', ['id' => $projectId]);
            return ['project' => self::find($projectId), 'stats' => $stats];
        });
    }

    /** Paramètres modifiables du projet, contrôlés. */
    private static function settings(array $p, array $in): array
    {
        $db = Database::instance();
        $g = static fn(string $k) => $in[$k] ?? $p[$k];
        $out = [
            'name' => mb_substr(trim((string) $g('name')), 0, 190) ?: $p['name'],
            'customer_id' => ((int) $g('customer_id')) ?: null,
            'margin_left_cm' => self::num($g('margin_left_cm'), 0, 20, 'marge gauche'),
            'margin_right_cm' => self::num($g('margin_right_cm'), 0, 20, 'marge droite'),
            'margin_top_cm' => self::num($g('margin_top_cm'), 0, 50, 'marge haute'),
            'margin_bottom_cm' => self::num($g('margin_bottom_cm'), 0, 50, 'marge basse'),
            'spacing_cm' => self::num($g('spacing_cm'), 0, 10, 'espacement'),
            'max_length_cm' => self::num($g('max_length_cm'), 0, 100000, 'longueur maximale'),
            'allow_rotation' => empty($g('allow_rotation')) ? 0 : 1,
            'keep_order' => empty($g('keep_order')) ? 0 : 1,
            'strategy' => isset(self::STRATEGIES[$g('strategy')]) ? $g('strategy') : 'balanced',
            'cost_per_m' => self::num($g('cost_per_m'), 0, 1e6, 'prix du support'),
            'ink_cost_per_m2' => self::num($g('ink_cost_per_m2'), 0, 1e6, 'coût encre'),
            'print_cost_per_m' => self::num($g('print_cost_per_m'), 0, 1e6, 'coût d\'impression'),
            'extra_cost' => self::num($g('extra_cost'), 0, 1e7, 'frais supplémentaires'),
            'sale_price_per_m' => self::num($g('sale_price_per_m'), 0, 1e6, 'prix de vente au mètre'),
            'sale_price' => ($g('sale_price') === null || $g('sale_price') === '') ? null : self::num($g('sale_price'), 0, 1e8, 'prix de vente'),
            'notes' => ($n = mb_substr(trim((string) $g('notes')), 0, 5000)) !== '' ? $n : null,
        ];
        if ($out['customer_id'] && !$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$out['customer_id']])) {
            throw new \DomainException('Client introuvable.');
        }
        $mid = ((int) $g('nesting_material_id')) ?: null;
        $m = $mid ? $db->fetch('SELECT * FROM nesting_materials WHERE id = ? AND type = ?', [$mid, $p['type']]) : null;
        if ($mid && !$m) {
            throw new \DomainException('Support introuvable pour ce type de projet.');
        }
        $out['nesting_material_id'] = $mid;
        if ($p['type'] === 'dtf') {
            // DTF : largeur du rouleau fixe (celle du support), seules les marges sont réglables
            $out['roll_width_cm'] = $m ? (float) $m['roll_width_cm'] : (float) $p['roll_width_cm'];
            $out['cut_mode'] = 'none';
            $out['bleed_cm'] = 0;
            $out['cut_offset_cm'] = 0;
        } else {
            $out['roll_width_cm'] = self::num($g('roll_width_cm'), 5, 500, 'largeur du rouleau');
            $out['cut_mode'] = isset(self::CUT_MODES[$g('cut_mode')]) ? $g('cut_mode') : 'none';
            $out['bleed_cm'] = self::num($g('bleed_cm'), 0, 2, 'fond perdu');
            $out['cut_offset_cm'] = self::num($g('cut_offset_cm'), 0, 2, 'décalage de découpe');
        }
        if ($out['roll_width_cm'] - $out['margin_left_cm'] - $out['margin_right_cm'] < 1) {
            throw new \DomainException('Marges trop grandes : la largeur utile doit être d\'au moins 1 cm.');
        }
        return $out;
    }

    private static function cleanPlacements(mixed $list): array
    {
        if (!is_array($list)) {
            return [];
        }
        $out = [];
        foreach ($list as $pl) {
            if (!is_array($pl) || !isset($pl['x'], $pl['y']) || !is_numeric($pl['x']) || !is_numeric($pl['y'])) {
                throw new \DomainException('Position de visuel invalide.');
            }
            $out[] = ['x' => round((float) $pl['x'], 3), 'y' => round((float) $pl['y'], 3), 'r' => (int) ($pl['r'] ?? 0) === 90 ? 90 : 0];
        }
        return $out;
    }

    /** Erreurs de disposition : quantité, zone utile, chevauchements. */
    public static function validateLayout(array $p, array $items): array
    {
        $pad = self::pad($p);
        $x0 = (float) $p['margin_left_cm'];
        $x1 = (float) $p['roll_width_cm'] - (float) $p['margin_right_cm'];
        $y0 = (float) $p['margin_top_cm'];
        $y1 = (float) $p['max_length_cm'] > 0 ? $y0 + (float) $p['max_length_cm'] : INF;
        $rects = [];
        $errors = [];
        foreach ($items as $it) {
            if (count($it['placements']) > (int) $it['quantity']) {
                $errors[] = '« ' . $it['name'] . ' » : plus d\'exemplaires placés (' . count($it['placements']) . ') que la quantité (' . $it['quantity'] . ').';
            }
            $fw = (float) $it['width_cm'] + 2 * $pad;
            $fh = (float) $it['height_cm'] + 2 * $pad;
            foreach ($it['placements'] as $i => $pl) {
                $rot = (int) $pl['r'] === 90;
                if ($rot && empty($it['allow_rotation'])) {
                    $errors[] = '« ' . $it['name'] . ' » : rotation non autorisée pour ce visuel.';
                }
                $r = ['n' => $it['name'], 'x' => (float) $pl['x'], 'y' => (float) $pl['y'], 'w' => $rot ? $fh : $fw, 'h' => $rot ? $fw : $fh];
                if ($r['x'] < $x0 - self::EPS || $r['y'] < $y0 - self::EPS || $r['x'] + $r['w'] > $x1 + self::EPS || $r['y'] + $r['h'] > $y1 + self::EPS) {
                    $errors[] = '« ' . $it['name'] . ' » (exemplaire ' . ($i + 1) . ') sort de la zone imprimable.';
                }
                $rects[] = $r;
            }
        }
        usort($rects, static fn($a, $b) => $a['y'] <=> $b['y']);
        $n = count($rects);
        for ($i = 0; $i < $n && count($errors) < 10; $i++) {
            $a = $rects[$i];
            for ($j = $i + 1; $j < $n; $j++) {
                $b = $rects[$j];
                if ($b['y'] >= $a['y'] + $a['h'] - self::EPS) {
                    break;
                }
                if (min($a['x'] + $a['w'], $b['x'] + $b['w']) - max($a['x'], $b['x']) > self::EPS) {
                    $errors[] = '« ' . $a['n'] . ' » et « ' . $b['n'] . ' » se chevauchent.';
                    break;
                }
            }
        }
        return array_slice(array_values(array_unique($errors)), 0, 10);
    }

    /** Calcul de production (fait autorité ; le navigateur affiche le même calcul). */
    public static function stats(array $p, array $items): array
    {
        $pad = self::pad($p);
        $bleed = $p['type'] === 'sticker' ? (float) $p['bleed_cm'] : 0.0;
        $copies = 0;
        $placed = 0;
        $bottom = 0.0;
        $printed = 0.0;
        $designs = 0;
        foreach ($items as $it) {
            $designs++;
            $copies += (int) $it['quantity'];
            $fw = (float) $it['width_cm'] + 2 * $pad;
            $fh = (float) $it['height_cm'] + 2 * $pad;
            foreach ($it['placements'] as $pl) {
                $placed++;
                $bottom = max($bottom, (float) $pl['y'] + ((int) $pl['r'] === 90 ? $fw : $fh));
                $printed += ((float) $it['width_cm'] + 2 * $bleed) * ((float) $it['height_cm'] + 2 * $bleed);
            }
        }
        $length = $placed ? round($bottom + (float) $p['margin_bottom_cm'], 2) : 0.0;
        $meters = $length / 100;
        $materialArea = (float) $p['roll_width_cm'] * $length / 10000;
        $printedArea = $printed / 10000;
        $costMaterial = $meters * (float) $p['cost_per_m'];
        $costInk = $printedArea * (float) $p['ink_cost_per_m2'];
        $costPrint = $meters * (float) $p['print_cost_per_m'];
        $cost = $placed ? $costMaterial + $costInk + $costPrint + (float) $p['extra_cost'] : 0.0;
        $price = $p['sale_price'] !== null && $p['sale_price'] !== '' ? (float) $p['sale_price'] : $meters * (float) $p['sale_price_per_m'];
        return [
            'designs' => $designs, 'total_copies' => $copies, 'placed_copies' => $placed, 'remaining_copies' => max(0, $copies - $placed),
            'roll_width_cm' => (float) $p['roll_width_cm'], 'usable_width_cm' => round((float) $p['roll_width_cm'] - (float) $p['margin_left_cm'] - (float) $p['margin_right_cm'], 2),
            'used_length_cm' => $length, 'material_area_m2' => round($materialArea, 4), 'printed_area_m2' => round($printedArea, 4),
            'waste_m2' => round(max(0, $materialArea - $printedArea), 4),
            'utilization' => $materialArea > 0 ? round(min(100, $printedArea / $materialArea * 100), 2) : 0.0,
            'cost_material' => round($costMaterial, 2), 'cost_ink' => round($costInk, 2), 'cost_print' => round($costPrint, 2), 'cost_extra' => round((float) $p['extra_cost'], 2),
            'total_cost' => round($cost, 2), 'cost_per_copy' => $placed ? round($cost / $placed, 2) : 0.0,
            'total_price' => round($price, 2), 'margin' => round($price - $cost, 2), 'margin_rate' => $price > 0 ? round(($price - $cost) / $price * 100, 1) : 0.0,
        ];
    }

    /* ------------------------------------------------------------------
       Production : stock, coût vers l'ordre de production, historique
       ------------------------------------------------------------------ */

    /** Quantité de matière de stock correspondant à la longueur consommée (selon l'unité de la matière). */
    public static function stockQuantity(array $material, float $lengthCm, float $rollWidthCm): float
    {
        return match ($material['unit_code'] ?? '') {
            'm', 'ml' => round($lengthCm / 100, 3),
            'm2'      => round($rollWidthCm * $lengthCm / 10000, 3),
            'rouleau' => (float) $material['length_m'] > 0 ? round($lengthCm / 100 / (float) $material['length_m'], 3)
                : throw new \DomainException('Indiquez la longueur des rouleaux de « ' . $material['name'] . ' » (fiche matière) pour déduire le stock.'),
            default   => throw new \DomainException('L\'unité de la matière « ' . $material['name'] . ' » (' . ($material['unit_code'] ?? '?') . ') ne permet pas de déduire une longueur : utilisez m, ml, m² ou rouleau.'),
        };
    }

    public static function produce(int $projectId, ?int $productionOrderId, ?string $notes, bool $again = false): int
    {
        $db = Database::instance();
        $p = self::find($projectId);
        $items = self::items($projectId);
        if ($p['status'] === 'archived') {
            throw new \DomainException('Projet archivé.');
        }
        if ($p['status'] === 'produced' && !$again) {
            throw new \DomainException('Ce projet a déjà été produit : confirmez la réimpression pour enregistrer une nouvelle production.');
        }
        if ($errors = self::validateLayout($p, $items)) {
            throw new \DomainException('Disposition invalide : ' . implode(' ', $errors));
        }
        $stats = self::stats($p, $items);
        if ($stats['placed_copies'] === 0) {
            throw new \DomainException('Aucun visuel placé : lancez l\'imbrication puis enregistrez le projet.');
        }
        $orderId = $productionOrderId ?: ($p['production_order_id'] ? (int) $p['production_order_id'] : null);
        if ($orderId && !$db->fetchColumn('SELECT id FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$orderId])) {
            throw new \DomainException('Ordre de production introuvable.');
        }
        $nm = $p['nesting_material_id'] ? $db->fetch('SELECT * FROM nesting_materials WHERE id = ?', [$p['nesting_material_id']]) : null;
        $stock = $nm && $nm['material_id'] ? $db->fetch('SELECT m.*, u.code AS unit_code FROM materials m JOIN units u ON u.id = m.unit_id WHERE m.id = ? AND m.deleted_at IS NULL', [$nm['material_id']]) : null;
        $qty = $stock ? self::stockQuantity($stock, $stats['used_length_cm'], (float) $p['roll_width_cm']) : null;
        $label = $p['number'] . ' — ' . $stats['placed_copies'] . ' ex., ' . number_format($stats['used_length_cm'] / 100, 2, ',', ' ') . ' m × ' . self::fmt((float) $p['roll_width_cm']) . ' cm';

        return $db->transaction(static function (Database $db) use ($p, $stats, $orderId, $stock, $qty, $notes, $label): int {
            $consumption = null;
            if ($stock && $qty > 0) {
                $consumption = ProductionService::consume($orderId, (int) $stock['id'], $qty, null, 'Auto nesting ' . $label);
            }
            if ($orderId) {
                $status = (string) $db->fetchColumn('SELECT status FROM production_orders WHERE id = ?', [$orderId]);
                ProductionService::history($orderId, $status, $status, 'Auto nesting ' . $label . ' — coût estimé ' . money($stats['total_cost'])
                    . ', prix ' . money($stats['total_price']) . ($notes ? ' — ' . $notes : ''));
            }
            $id = $db->insert('nesting_production_logs', [
                'project_id' => $p['id'], 'action' => 'produced', 'copies' => $stats['placed_copies'], 'length_cm' => $stats['used_length_cm'],
                'material_area_m2' => $stats['material_area_m2'], 'printed_area_m2' => $stats['printed_area_m2'],
                'material_id' => $stock['id'] ?? null, 'material_qty' => $qty, 'material_consumption_id' => $consumption,
                'production_order_id' => $orderId, 'cost' => $stats['total_cost'], 'price' => $stats['total_price'],
                'notes' => $notes !== null && $notes !== '' ? mb_substr($notes, 0, 255) : null, 'user_id' => Auth::id(),
            ]);
            $db->update('nesting_projects', ['status' => 'produced', 'production_order_id' => $orderId ?: $p['production_order_id']], 'id = :id', ['id' => $p['id']]);
            AuditLog::log('produce', 'nesting', 'nesting_project', (int) $p['id'], 'Production ' . $label
                . ($stock ? ' — ' . self::fmt((float) $qty) . ' ' . $stock['unit_code'] . ' de « ' . $stock['name'] . ' » déduits du stock' : ''));
            return $id;
        });
    }

    /** Annule une production enregistrée : remise en stock et retrait du coût de l'ordre. */
    public static function cancelProduction(int $projectId, int $logId, string $reason): void
    {
        $db = Database::instance();
        $log = $db->fetch("SELECT * FROM nesting_production_logs WHERE id = ? AND project_id = ? AND action = 'produced'", [$logId, $projectId]);
        if (!$log) {
            throw new \DomainException('Production introuvable.');
        }
        $reason = mb_substr(trim($reason), 0, 200);
        if (mb_strlen($reason) < 3) {
            throw new \DomainException('Indiquez le motif de l\'annulation.');
        }
        if ($db->fetchColumn("SELECT id FROM nesting_production_logs WHERE project_id = ? AND action = 'cancelled' AND notes LIKE ?", [$projectId, '#' . $logId . ' %'])) {
            throw new \DomainException('Cette production est déjà annulée.');
        }
        $db->transaction(static function (Database $db) use ($log, $projectId, $logId, $reason): void {
            if ($log['material_consumption_id'] && ($c = $db->fetch('SELECT * FROM material_consumption WHERE id = ?', [$log['material_consumption_id']]))) {
                StockService::move('material', (int) $c['material_id'], (float) $c['quantity'], 'adjustment', null, 'nesting', $projectId, 'Annulation auto nesting #' . $logId);
                $db->query('DELETE FROM material_consumption WHERE id = ?', [$c['id']]);
                if ($c['production_order_id']) {
                    ProductionService::recalcCost((int) $c['production_order_id']);
                }
            }
            $db->insert('nesting_production_logs', [
                'project_id' => $projectId, 'action' => 'cancelled', 'copies' => $log['copies'], 'length_cm' => $log['length_cm'],
                'material_area_m2' => $log['material_area_m2'], 'printed_area_m2' => $log['printed_area_m2'], 'material_id' => $log['material_id'],
                'material_qty' => $log['material_qty'], 'production_order_id' => $log['production_order_id'], 'cost' => -(float) $log['cost'], 'price' => -(float) $log['price'],
                'notes' => mb_substr('#' . $logId . ' ' . $reason, 0, 255), 'user_id' => Auth::id(),
            ]);
            $db->update('nesting_projects', ['status' => 'ready'], 'id = :id', ['id' => $projectId]);
            AuditLog::log('cancel', 'nesting', 'nesting_project', $projectId, 'Production #' . $logId . ' annulée : ' . $reason);
        });
    }

    /** Fichiers de la commande liée (ordre de production, client) importables comme visuels. */
    public static function orderFiles(array $p): array
    {
        $db = Database::instance();
        $mimes = "('image/png','image/svg+xml','application/pdf')";
        $out = [];
        if ($p['production_order_id']) {
            foreach ($db->fetchAll("SELECT id, original_name, mime_type, file_size, file_type FROM production_files WHERE production_order_id = ? AND mime_type IN {$mimes} ORDER BY id DESC", [$p['production_order_id']]) as $f) {
                $out[] = ['kind' => 'production', 'id' => (int) $f['id'], 'name' => $f['original_name'], 'mime' => $f['mime_type'], 'size' => (int) $f['file_size'], 'label' => 'Ordre de production'];
            }
        }
        if ($p['customer_id']) {
            foreach ($db->fetchAll("SELECT id, original_name, mime_type, file_size FROM customer_files WHERE customer_id = ? AND mime_type IN {$mimes} ORDER BY id DESC LIMIT 50", [$p['customer_id']]) as $f) {
                $out[] = ['kind' => 'customer', 'id' => (int) $f['id'], 'name' => $f['original_name'], 'mime' => $f['mime_type'], 'size' => (int) $f['file_size'], 'label' => 'Fiche client'];
            }
        }
        return $out;
    }

    /** Chemin d'un fichier de commande importable, après contrôle d'appartenance au projet. */
    public static function orderFilePath(array $p, string $kind, int $fileId): array
    {
        $db = Database::instance();
        $f = match ($kind) {
            'production' => $p['production_order_id'] ? $db->fetch('SELECT * FROM production_files WHERE id = ? AND production_order_id = ?', [$fileId, $p['production_order_id']]) : null,
            'customer'   => $p['customer_id'] ? $db->fetch('SELECT * FROM customer_files WHERE id = ? AND customer_id = ?', [$fileId, $p['customer_id']]) : null,
            default      => null,
        };
        if (!$f || !preg_match('#^(production|design|customers)/\d+/[a-f0-9]{32}\.[a-z]{2,4}$#', $f['stored_name']) || !is_file(BASE_PATH . '/storage/uploads/' . $f['stored_name'])) {
            throw new \DomainException('Fichier introuvable.');
        }
        return [BASE_PATH . '/storage/uploads/' . $f['stored_name'], $f['original_name']];
    }

    public static function logExport(int $projectId, array $in): void
    {
        $formats = ['pdf', 'pdf_cut', 'png', 'tiff', 'svg', 'svg_cut'];
        $format = (string) ($in['format'] ?? '');
        if (!in_array($format, $formats, true)) {
            throw new \DomainException('Format d\'export inconnu.');
        }
        $p = self::find($projectId);
        Database::instance()->insert('nesting_exports', [
            'project_id' => $projectId, 'format' => $format, 'scope' => ($in['scope'] ?? '') === 'selection' ? 'selection' : 'all',
            'dpi' => isset($in['dpi']) && (int) $in['dpi'] > 0 ? min(2400, (int) $in['dpi']) : null,
            'width_cm' => round(max(0, min(100000, (float) ($in['width_cm'] ?? 0))), 2), 'length_cm' => round(max(0, min(100000, (float) ($in['length_cm'] ?? 0))), 2),
            'px_width' => isset($in['px_width']) ? max(0, min(4_000_000, (int) $in['px_width'])) : null,
            'px_height' => isset($in['px_height']) ? max(0, min(4_000_000, (int) $in['px_height'])) : null,
            'copies' => max(0, min(self::MAX_COPIES, (int) ($in['copies'] ?? 0))), 'file_size' => max(0, (int) ($in['file_size'] ?? 0)), 'user_id' => Auth::id(),
        ]);
        AuditLog::log('export', 'nesting', 'nesting_project', $projectId, 'Export ' . strtoupper(str_replace('_', ' ', $format)) . ' de ' . $p['number']);
    }

    /** Duplique un projet (paramètres + visuels, fichiers partagés). */
    public static function duplicate(int $projectId): int
    {
        $p = self::find($projectId);
        $db = Database::instance();
        return $db->transaction(static function (Database $db) use ($p): int {
            $row = $p;
            unset($row['id'], $row['created_at'], $row['updated_at'], $row['deleted_at']);
            $row['number'] = DocumentNumber::next('nesting_project');
            $row['name'] = mb_substr($p['name'] . ' (copie)', 0, 190);
            $row['status'] = $p['placed_copies'] > 0 && $p['placed_copies'] == $p['total_copies'] ? 'ready' : 'draft';
            $row['version'] = 1;
            $row['created_by'] = $row['updated_by'] = Auth::id();
            $id = $db->insert('nesting_projects', $row);
            foreach ($db->fetchAll('SELECT * FROM nesting_items WHERE project_id = ?', [$p['id']]) as $it) {
                unset($it['id'], $it['created_at'], $it['updated_at']);
                $it['project_id'] = $id;
                $db->insert('nesting_items', $it);
            }
            AuditLog::log('create', 'nesting', 'nesting_project', $id, 'Projet ' . $row['number'] . ' dupliqué depuis ' . $p['number']);
            return $id;
        });
    }

    public static function setArchived(int $projectId, bool $archived): void
    {
        $p = self::find($projectId);
        $status = $archived ? 'archived' : ((int) $p['placed_copies'] > 0 && $p['placed_copies'] == $p['total_copies'] ? 'ready' : 'draft');
        if (!$archived && Database::instance()->fetchColumn("SELECT COUNT(*) FROM nesting_production_logs WHERE project_id = ? AND action = 'produced'", [$projectId])) {
            $status = 'produced';
        }
        Database::instance()->update('nesting_projects', ['status' => $status], 'id = :id', ['id' => $projectId]);
    }

    public static function delete(int $projectId): void
    {
        $p = self::find($projectId);
        Database::instance()->update('nesting_projects', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $projectId]);
        AuditLog::log('delete', 'nesting', 'nesting_project', $projectId, 'Projet d\'imbrication ' . $p['number'] . ' supprimé');
    }
}
