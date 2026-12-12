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
 * Smart imposition : projets, visuels (recto / verso), contrôle des montages,
 * statistiques, coûts, statuts (bon à tirer) et liaison commandes / stock.
 *
 * Le calcul des poses est fait par le moteur JavaScript (assets/js/imposition/impose.js) ;
 * le serveur fait autorité sur la VALIDITÉ des montages (zone imprimable, chevauchements,
 * rotation autorisée) et sur les montants enregistrés.
 *
 * Unités : millimètres. Une pose = coin haut-gauche de son encombrement
 * (format fini + fond perdu / décalage de découpe + dégagement propre), rotation 0/90/180/270.
 */
final class ImpositionService
{
    /** mode => [clé de libellé, icône, préréglages projet, visuel par défaut [l, h]] */
    public const MODES = [
        'single'         => ['bi-file-earmark',         ['gutter_mm' => 0, 'bleed_mm' => 2], [210, 297]],
        'multi'          => ['bi-grid-3x3-gap',         ['gutter_mm' => 4, 'bleed_mm' => 2], [100, 100]],
        'business_cards' => ['bi-person-vcard',         ['gutter_mm' => 0, 'bleed_mm' => 2, 'mark_cut_guides' => 1], [85, 55]],
        'flyers'         => ['bi-file-richtext',        ['gutter_mm' => 6, 'bleed_mm' => 3], [148, 210]],
        'stickers'       => ['bi-stickies',             ['gutter_mm' => 3, 'bleed_mm' => 1.5, 'cut_mode' => 'kiss', 'mark_registration' => 1, 'registration_position' => 'corners'], [50, 50]],
        'invitations'    => ['bi-envelope-heart',       ['gutter_mm' => 6, 'bleed_mm' => 3], [148, 105]],
        'certificates'   => ['bi-award',                ['gutter_mm' => 6, 'bleed_mm' => 3], [210, 297]],
        'posters'        => ['bi-image',                ['gutter_mm' => 0, 'bleed_mm' => 3, 'sheet' => [420, 594]], [297, 420]],
        'custom'         => ['bi-rulers',               ['gutter_mm' => 3, 'bleed_mm' => 2], [100, 70]],
        'duplex'         => ['bi-layers-half',          ['gutter_mm' => 0, 'bleed_mm' => 2, 'duplex' => 1, 'flip' => 'long'], [85, 55]],
    ];
    public const STATUSES = [
        'draft'          => 'secondary',
        'processing'     => 'info',
        'ready_approval' => 'warning',
        'approved'       => 'primary',
        'exported'       => 'primary',
        'in_production'  => 'dark',
        'completed'      => 'success',
        'cancelled'      => 'danger',
    ];
    /** Statuts où le montage ne peut plus être modifié. */
    public const LOCKED = ['in_production', 'completed', 'cancelled'];
    public const STANDARD_SHEETS = [
        'A4' => [210, 297], 'A3' => [297, 420], 'SRA3' => [320, 450], 'A5' => [148, 210], 'A6' => [105, 148], 'A2' => [420, 594],
    ];
    public const MAX_COPIES = 1_000_000;
    public const MAX_POSITIONS = 4000;
    private const EPS = 0.02;
    /** Formats acceptés à l'envoi (type MIME réel → extension). */
    private const SOURCE_TYPES = [
        'application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/tiff' => 'tif',
        'image/svg+xml' => 'svg', 'text/xml' => 'svg', 'application/xml' => 'svg', 'text/plain' => 'svg', 'text/html' => 'svg',
    ];

    /* ------------------------------------------------------------------
       Papiers
       ------------------------------------------------------------------ */

    public static function papers(bool $activeOnly = true): array
    {
        $rows = Database::instance()->fetchAll('SELECT p.*, m.name AS material_name, m.stock_quantity, u.code AS unit_code
            FROM imposition_papers p LEFT JOIN materials m ON m.id = p.material_id AND m.deleted_at IS NULL LEFT JOIN units u ON u.id = m.unit_id'
            . ($activeOnly ? ' WHERE p.is_active = 1' : '') . ' ORDER BY p.is_default DESC, p.name');
        foreach ($rows as &$r) {
            $r['cost_per_sheet'] = self::paperSheetCost($r);
        }
        return $rows;
    }

    public static function paperSheetCost(array $paper): float
    {
        return (int) $paper['pack_size'] > 0 && (float) $paper['pack_price'] > 0
            ? round((float) $paper['pack_price'] / (int) $paper['pack_size'], 4)
            : (float) $paper['price_per_sheet'];
    }

    public static function savePaper(?int $id, array $in): int
    {
        $db = Database::instance();
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
        if ($name === '') {
            throw new \DomainException(t('imp.err.paper_name'));
        }
        $materialId = ((int) ($in['material_id'] ?? 0)) ?: null;
        if ($materialId && !$db->fetchColumn('SELECT id FROM materials WHERE id = ? AND deleted_at IS NULL', [$materialId])) {
            throw new \DomainException(t('imp.err.material'));
        }
        $row = [
            'name' => $name,
            'sheet_w_mm' => self::num($in['sheet_w_mm'] ?? 0, 20, 3200, t('imp.sheet_w')),
            'sheet_h_mm' => self::num($in['sheet_h_mm'] ?? 0, 20, 3200, t('imp.sheet_h')),
            'grammage' => ($g = (int) ($in['grammage'] ?? 0)) > 0 ? min(2000, $g) : null,
            'material_id' => $materialId,
            'price_per_sheet' => self::num($in['price_per_sheet'] ?? 0, 0, 100000, t('imp.cost.paper')),
            'pack_size' => max(0, min(100000, (int) ($in['pack_size'] ?? 0))),
            'pack_price' => self::num($in['pack_price'] ?? 0, 0, 1000000, t('imp.pack_price')),
            'print_cost_per_side' => self::num($in['print_cost_per_side'] ?? 0, 0, 100000, t('imp.cost.print')),
            'ink_cost_per_side' => self::num($in['ink_cost_per_side'] ?? 0, 0, 100000, t('imp.cost.ink')),
            'is_default' => !empty($in['is_default']) ? 1 : 0,
            'is_active' => !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0,
        ];
        return $db->transaction(static function (Database $db) use ($id, $row): int {
            if ($row['is_default']) {
                $db->query('UPDATE imposition_papers SET is_default = 0');
            }
            if ($id) {
                if (!$db->fetchColumn('SELECT id FROM imposition_papers WHERE id = ?', [$id])) {
                    throw new \DomainException(t('imp.err.paper'));
                }
                $db->update('imposition_papers', $row, 'id = :id', ['id' => $id]);
            } else {
                $id = $db->insert('imposition_papers', $row);
            }
            AuditLog::log('update', 'imposition', 'imposition_paper', $id, 'Papier d\'imposition « ' . $row['name'] . ' »');
            return $id;
        });
    }

    /* ------------------------------------------------------------------
       Projets
       ------------------------------------------------------------------ */

    public static function create(string $mode, array $in = []): int
    {
        if (!isset(self::MODES[$mode])) {
            throw new \DomainException(t('imp.err.mode'));
        }
        $db = Database::instance();
        $preset = self::MODES[$mode][1];
        $paperId = ((int) ($in['paper_id'] ?? 0)) ?: null;
        $paper = $paperId ? $db->fetch('SELECT * FROM imposition_papers WHERE id = ?', [$paperId]) : null;
        if ($paperId && !$paper) {
            throw new \DomainException(t('imp.err.paper'));
        }
        if (!$paper) {
            $want = $preset['sheet'] ?? [320, 450];
            $paper = $db->fetch('SELECT * FROM imposition_papers WHERE is_active = 1 AND sheet_w_mm = ? AND sheet_h_mm = ? ORDER BY is_default DESC LIMIT 1', $want)
                ?: $db->fetch('SELECT * FROM imposition_papers WHERE is_active = 1 ORDER BY is_default DESC, id LIMIT 1');
        }
        $customerId = ((int) ($in['customer_id'] ?? 0)) ?: null;
        if ($customerId && !$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId])) {
            throw new \DomainException(t('imp.err.customer'));
        }
        $sheet = $paper ? [(float) $paper['sheet_w_mm'], (float) $paper['sheet_h_mm']] : ($preset['sheet'] ?? [320, 450]);
        // Gâche et marge : paramètres de coût de l'application (Calculateurs › Paramètres)
        $cp = CostCalculator::params('konica');
        $waste = (float) ($cp['waste_percent']['value'] ?? $cp['general.default_waste_percent']['value'] ?? 0);
        $margin = (float) ($cp['general.default_margin_percent']['value'] ?? 35);
        $row = [
            'mode' => $mode, 'customer_id' => $customerId,
            'sale_id' => ((int) ($in['sale_id'] ?? 0)) ?: null, 'sale_item_id' => ((int) ($in['sale_item_id'] ?? 0)) ?: null,
            'production_order_id' => ((int) ($in['production_order_id'] ?? 0)) ?: null,
            'production_order_item_id' => ((int) ($in['production_order_item_id'] ?? 0)) ?: null,
            'paper_id' => $paper['id'] ?? null, 'sheet_w_mm' => $sheet[0], 'sheet_h_mm' => $sheet[1],
            'gutter_mm' => $preset['gutter_mm'], 'bleed_mm' => $preset['bleed_mm'],
            'cut_mode' => $preset['cut_mode'] ?? 'none', 'duplex' => $preset['duplex'] ?? 0, 'flip' => $preset['flip'] ?? 'long',
            'mark_cut_guides' => $preset['mark_cut_guides'] ?? 0, 'mark_registration' => $preset['mark_registration'] ?? 1,
            'registration_position' => $preset['registration_position'] ?? 'sides',
            'paper_cost_per_sheet' => $paper ? self::paperSheetCost($paper) : 0,
            'print_cost_per_side' => (float) ($paper['print_cost_per_side'] ?? 0), 'ink_cost_per_side' => (float) ($paper['ink_cost_per_side'] ?? 0),
            'waste_percent' => max(0, min(100, $waste)), 'margin_percent' => max(0, min(95, $margin)),
            'created_by' => Auth::id(), 'updated_by' => Auth::id(),
        ];
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 190);
        return $db->transaction(static function (Database $db) use ($row, $name, $mode): int {
            $row['number'] = DocumentNumber::next('imposition_project');
            $row['name'] = $name !== '' ? $name : t('imp.mode.' . $mode) . ' ' . date('d/m/Y');
            $id = $db->insert('imposition_projects', $row);
            AuditLog::log('create', 'imposition', 'imposition_project', $id, 'Projet d\'imposition ' . $row['number'] . ' (' . $mode . ')');
            return $id;
        });
    }

    /**
     * Projet ouvert depuis une commande : ordre de production ou vente, avec la ou les lignes
     * choisies importées comme gabarits (format converti en mm, quantité).
     */
    public static function fromOrder(string $source, int $id, ?int $lineId, string $mode): int
    {
        $db = Database::instance();
        if ($source === 'production') {
            $o = $db->fetch('SELECT * FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$id]);
            if (!$o) {
                throw new \DomainException(t('imp.err.order'));
            }
            $lines = $db->fetchAll('SELECT id, description, width, height, dimension_unit, quantity FROM production_order_items WHERE production_order_id = ?'
                . ($lineId ? ' AND id = ?' : '') . ' ORDER BY sort_order, id', $lineId ? [$id, $lineId] : [$id]);
            $link = ['customer_id' => $o['customer_id'], 'sale_id' => $o['sale_id'], 'production_order_id' => $o['id'],
                'production_order_item_id' => $lineId, 'name' => mb_substr($o['number'] . ' — ' . $o['title'], 0, 190)];
        } elseif ($source === 'sale') {
            $s = $db->fetch('SELECT id, number, customer_id FROM sales WHERE id = ?', [$id]);
            if (!$s) {
                throw new \DomainException(t('imp.err.order'));
            }
            $lines = $db->fetchAll('SELECT id, description, width, height, dimension_unit, quantity - returned_quantity AS quantity FROM sale_items WHERE sale_id = ?'
                . ($lineId ? ' AND id = ?' : '') . ' ORDER BY sort_order, id', $lineId ? [$id, $lineId] : [$id]);
            $prod = $db->fetchColumn("SELECT id FROM production_orders WHERE sale_id = ? AND deleted_at IS NULL AND status NOT IN ('completed','cancelled') ORDER BY id DESC LIMIT 1", [$id]);
            $link = ['customer_id' => $s['customer_id'], 'sale_id' => $s['id'], 'sale_item_id' => $lineId, 'production_order_id' => $prod ?: null,
                'name' => t('imp.ticket') . ' ' . $s['number']];
        } else {
            throw new \DomainException(t('imp.err.order'));
        }
        if ($lineId && !$lines) {
            throw new \DomainException(t('imp.err.line'));
        }
        return $db->transaction(static function (Database $db) use ($mode, $link, $lines, $lineId): int {
            $pid = self::create($mode, $link);
            $default = self::MODES[$mode][2];
            $bleed = (float) $db->fetchColumn('SELECT bleed_mm FROM imposition_projects WHERE id = ?', [$pid]);
            $n = 0;
            foreach ($lines as $l) {
                $f = ['mm' => 1, 'cm' => 10, 'm' => 1000][$l['dimension_unit'] ?? 'mm'] ?? 1;
                $w = $l['width'] !== null ? (float) $l['width'] * $f : 0;
                $h = $l['height'] !== null ? (float) $l['height'] * $f : 0;
                $hasSize = $w >= 1 && $h >= 1 && $w <= 3200 && $h <= 3200;
                if (!$hasSize && !$lineId) {
                    continue; // lignes sans format (finitions, services) ignorées quand on importe toute la commande
                }
                $db->insert('imposition_items', [
                    'project_id' => $pid, 'name' => mb_substr(trim(strtok((string) $l['description'], "\n")) ?: t('imp.template'), 0, 190),
                    'width_mm' => $hasSize ? round($w, 2) : $default[0], 'height_mm' => $hasSize ? round($h, 2) : $default[1],
                    'bleed_mm' => $bleed, 'quantity' => max(1, min(self::MAX_COPIES, (int) ceil((float) $l['quantity']))), 'sort_order' => ++$n,
                ]);
            }
            return $pid;
        });
    }

    public static function find(int $id): array
    {
        $p = Database::instance()->fetch('SELECT * FROM imposition_projects WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$p) {
            throw new \DomainException(t('imp.err.project'));
        }
        return $p;
    }

    public static function items(int $projectId): array
    {
        return Database::instance()->fetchAll('SELECT * FROM imposition_items WHERE project_id = ? ORDER BY sort_order, id', [$projectId]);
    }

    /** Montages enregistrés : [{runs, positions:[{item_id, x, y, r, locked}]}]. */
    public static function sheets(int $projectId): array
    {
        $db = Database::instance();
        $out = [];
        foreach ($db->fetchAll('SELECT * FROM imposition_sheets WHERE project_id = ? ORDER BY sheet_index', [$projectId]) as $s) {
            $out[] = ['runs' => (int) $s['runs'], 'positions' => array_map(static fn (array $p): array => [
                'item_id' => (int) $p['item_id'], 'x' => (float) $p['x_mm'], 'y' => (float) $p['y_mm'], 'r' => (int) $p['rotation'], 'locked' => (bool) $p['locked'],
            ], $db->fetchAll('SELECT * FROM imposition_positions WHERE sheet_id = ? ORDER BY id', [$s['id']]))];
        }
        return $out;
    }

    /* ------------------------------------------------------------------
       Visuels
       ------------------------------------------------------------------ */

    /**
     * Envoi d'un fichier recto (nouveau visuel) ou verso (visuel existant).
     * « file » = original (PDF, PNG, JPG, TIFF, SVG) ; « raster » = PNG d'impression produit
     * par le navigateur pour un PDF / SVG / TIFF (les PNG et JPG sont imprimés tels quels).
     */
    public static function addUpload(int $projectId, array $in, ?int $itemId = null): array
    {
        $p = self::find($projectId);
        self::assertEditable($p);
        $back = $itemId !== null;
        $it = $back ? self::itemOf($projectId, $itemId) : null;
        $maxKb = max(1, (int) Settings::get('imposition_max_upload_mb', 60)) * 1024;
        $folder = 'imposition/' . $projectId;
        $saved = [];
        try {
            [$source, $mime, $size, $original] = Uploader::privateFile('file', $folder, self::SOURCE_TYPES, $maxKb);
            $saved[] = $source;
            $path = BASE_PATH . '/storage/uploads/' . $source;
            $head = (string) file_get_contents($path, false, null, 0, 16384);
            if (str_ends_with($source, '.svg')) {
                if (!preg_match('/<svg[\s>]/i', $head) || !self::svgSafe((string) file_get_contents($path))) {
                    throw new \DomainException(t('imp.err.svg'));
                }
                $mime = 'image/svg+xml';
            } elseif ($mime === 'application/pdf' && !str_starts_with($head, '%PDF-')) {
                throw new \DomainException(t('imp.err.pdf'));
            } elseif ($mime === 'image/tiff' && !in_array(substr($head, 0, 4), ["II*\0", "MM\0*"], true)) {
                throw new \DomainException(t('imp.err.tiff'));
            }
            if (in_array($mime, ['image/png', 'image/jpeg'], true)) {
                $raster = $source;
            } else {
                if (!Uploader::has('raster')) {
                    throw new \DomainException(t('imp.err.raster', ['format' => strtoupper(pathinfo($source, PATHINFO_EXTENSION))]));
                }
                [$raster] = Uploader::privateFile('raster', $folder, ['image/png' => 'png'], $maxKb);
                $saved[] = $raster;
            }
            $info = self::rasterInfo(BASE_PATH . '/storage/uploads/' . $raster);
            if ($back) {
                $old = array_filter([$it['back_source_path'], $it['back_raster_path']]);
                Database::instance()->update('imposition_items', [
                    'back_original_name' => $original, 'back_source_path' => $source, 'back_source_mime' => $mime, 'back_raster_path' => $raster,
                    'back_px_width' => $info['w'], 'back_px_height' => $info['h'], 'back_file_size' => $size,
                ], 'id = :id', ['id' => $itemId]);
                self::unlinkUnused($old);
                $id = $itemId;
            } else {
                $name = mb_substr(trim((string) ($in['name'] ?? '')) ?: (string) preg_replace('/\.[a-z0-9]{2,4}$/i', '', $original), 0, 190) ?: t('imp.design');
                [$w, $h] = self::itemSize($in, $info, $p);
                $id = Database::instance()->insert('imposition_items', [
                    'project_id' => $projectId, 'name' => $name, 'original_name' => $original, 'source_path' => $source, 'source_mime' => $mime,
                    'raster_path' => $raster, 'px_width' => $info['w'], 'px_height' => $info['h'], 'has_alpha' => $info['alpha'] ? 1 : 0,
                    'file_size' => $size, 'width_mm' => $w, 'height_mm' => $h,
                    'bleed_mm' => isset($in['bleed_mm']) && $in['bleed_mm'] !== '' ? self::num($in['bleed_mm'], 0, 20, t('imp.bleed')) : (float) $p['bleed_mm'],
                    'bleed_mode' => in_array($in['bleed_mode'] ?? '', ['file', 'extend', 'none'], true) ? $in['bleed_mode'] : 'file',
                    'quantity' => self::qty($in['quantity'] ?? 1), 'shape' => $info['alpha'] && $p['cut_mode'] !== 'none' ? 'contour' : 'rect',
                    'sort_order' => (int) Database::instance()->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM imposition_items WHERE project_id = ?', [$projectId]),
                ]);
            }
        } catch (\Throwable $e) {
            foreach ($saved as $f) { @unlink(BASE_PATH . '/storage/uploads/' . $f); }
            throw $e instanceof \RuntimeException || $e instanceof \DomainException ? new \DomainException($e->getMessage()) : $e;
        }
        self::touch($p, true);
        AuditLog::log('upload', 'imposition', 'imposition_project', $projectId, ($back ? 'Verso' : 'Visuel') . ' « ' . $original . ' » ajouté à ' . $p['number']);
        return self::item($id);
    }

    /** Visuel sans fichier (gabarit) : calcul des feuilles avant réception des fichiers. */
    public static function addPlaceholder(int $projectId, array $in): array
    {
        $p = self::find($projectId);
        self::assertEditable($p);
        [$w, $h] = self::itemSize($in, null, $p);
        $id = Database::instance()->insert('imposition_items', [
            'project_id' => $projectId, 'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 190) ?: t('imp.template'),
            'width_mm' => $w, 'height_mm' => $h, 'bleed_mm' => isset($in['bleed_mm']) && $in['bleed_mm'] !== '' ? self::num($in['bleed_mm'], 0, 20, t('imp.bleed')) : (float) $p['bleed_mm'],
            'quantity' => self::qty($in['quantity'] ?? 1),
            'sort_order' => (int) Database::instance()->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM imposition_items WHERE project_id = ?', [$projectId]),
        ]);
        self::touch($p, true);
        return self::item($id);
    }

    public static function duplicateItem(int $projectId, int $itemId): array
    {
        $p = self::find($projectId);
        self::assertEditable($p);
        $it = self::itemOf($projectId, $itemId);
        unset($it['id'], $it['created_at'], $it['updated_at']);
        $it['name'] = mb_substr($it['name'] . ' (2)', 0, 190);
        $it['sort_order'] = (int) $it['sort_order'] + 1;
        $id = Database::instance()->insert('imposition_items', $it);
        self::touch($p, true);
        return self::item($id);
    }

    public static function deleteItem(int $projectId, int $itemId, bool $backOnly = false): void
    {
        $p = self::find($projectId);
        self::assertEditable($p);
        $it = self::itemOf($projectId, $itemId);
        $db = Database::instance();
        if ($backOnly) {
            $db->update('imposition_items', ['back_original_name' => null, 'back_source_path' => null, 'back_source_mime' => null, 'back_raster_path' => null,
                'back_px_width' => 0, 'back_px_height' => 0, 'back_file_size' => 0], 'id = :id', ['id' => $itemId]);
            self::unlinkUnused([$it['back_source_path'], $it['back_raster_path']]);
        } else {
            $db->query('DELETE FROM imposition_items WHERE id = ?', [$itemId]);
            self::unlinkUnused([$it['source_path'], $it['raster_path'], $it['back_source_path'], $it['back_raster_path']]);
            // Montages devenus vides
            $db->query('DELETE s FROM imposition_sheets s LEFT JOIN imposition_positions p ON p.sheet_id = s.id WHERE s.project_id = ? AND p.id IS NULL', [$projectId]);
        }
        self::touch($p, true);
        self::refreshStats($projectId);
        AuditLog::log('delete', 'imposition', 'imposition_project', $projectId, ($backOnly ? 'Verso de « ' : 'Visuel « ') . $it['name'] . ' » supprimé');
    }

    public static function item(int $id): array
    {
        return Database::instance()->fetch('SELECT * FROM imposition_items WHERE id = ?', [$id]);
    }

    private static function itemOf(int $projectId, int $itemId): array
    {
        $it = Database::instance()->fetch('SELECT * FROM imposition_items WHERE id = ? AND project_id = ?', [$itemId, $projectId]);
        if (!$it) {
            throw new \DomainException(t('imp.err.item'));
        }
        return $it;
    }

    /** Fichiers supprimés seulement s'ils ne servent plus à aucun visuel (copies). */
    private static function unlinkUnused(array $files): void
    {
        $db = Database::instance();
        foreach (array_unique(array_filter($files)) as $f) {
            $used = $db->fetchColumn('SELECT COUNT(*) FROM imposition_items WHERE ? IN (source_path, raster_path, back_source_path, back_raster_path)', [$f]);
            if (!$used && self::safePath($f)) {
                @unlink(BASE_PATH . '/storage/uploads/' . $f);
            }
        }
    }

    /**
     * SVG sans contenu actif : ni PHP, script, gestionnaire d'événement, lien javascript:,
     * objet étranger, entité XML (XXE) ni ressource externe chargée.
     */
    public static function svgSafe(string $svg): bool
    {
        return !preg_match('/<\?php|<script[\s>]|<foreignObject|<!ENTITY|<iframe|<embed|<object[\s>]|\son[a-z]+\s*=|javascript\s*:|(?:xlink:)?href\s*=\s*["\']\s*(?:https?:|\/\/|file:|data:text\/html)/i', $svg);
    }

    public static function safePath(?string $rel): bool
    {
        return $rel !== null && (bool) preg_match('#^imposition/\d+/[a-f0-9]{32}\.(png|jpg|tif|svg|pdf)$#', $rel);
    }

    /** Dimensions et transparence d'une image d'impression PNG ou JPEG (en-tête seulement). */
    public static function rasterInfo(string $path): array
    {
        $size = @getimagesize($path);
        if ($size && $size[2] === IMAGETYPE_PNG) {
            return NestingService::pngInfo($path);
        }
        if (!$size || $size[2] !== IMAGETYPE_JPEG) {
            throw new \DomainException(t('imp.err.image'));
        }
        [$w, $h] = $size;
        if ($w < 1 || $h < 1 || $w > 30000 || $h > 30000 || $w * $h > 200_000_000) {
            throw new \DomainException(t('imp.err.too_big', ['w' => $w, 'h' => $h]));
        }
        return ['w' => $w, 'h' => $h, 'alpha' => false];
    }

    private static function itemSize(array $in, ?array $info, array $p): array
    {
        $w = isset($in['width_mm']) && $in['width_mm'] !== '' ? self::num($in['width_mm'], 0, 3200, t('imp.width')) : 0;
        $h = isset($in['height_mm']) && $in['height_mm'] !== '' ? self::num($in['height_mm'], 0, 3200, t('imp.height')) : 0;
        if (($w <= 0 || $h <= 0) && $info) {
            $dpi = max(72, (int) Settings::get('imposition_default_dpi', 300));
            $w = $w > 0 ? $w : round($info['w'] / $dpi * 25.4, 2);
            $h = $h > 0 ? $h : round($info['h'] / $dpi * 25.4, 2);
        }
        if ($w <= 0 || $h <= 0) {
            [$w, $h] = self::MODES[$p['mode']][2];
        }
        if ($w < 1 || $h < 1) {
            throw new \DomainException(t('imp.err.size'));
        }
        return [round($w, 2), round($h, 2)];
    }

    private static function qty(mixed $v): int
    {
        $q = (int) $v;
        if ($q < 0 || $q > self::MAX_COPIES) {
            throw new \DomainException(t('imp.err.qty', ['max' => self::MAX_COPIES]));
        }
        return $q;
    }

    private static function num(mixed $v, float $min, float $max, string $label): float
    {
        $f = is_int($v) || is_float($v) ? (float) $v : (is_string($v) && is_numeric(str_replace([',', ' '], ['.', ''], $v)) ? (float) str_replace([',', ' '], ['.', ''], $v) : NAN);
        if (is_nan($f) || $f < $min || $f > $max) {
            throw new \DomainException(t('imp.err.value', ['label' => $label, 'min' => self::fmt($min), 'max' => self::fmt($max)]));
        }
        return $f;
    }

    public static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',');
    }

    private static function touch(array $p, bool $layoutChanged = false): void
    {
        $db = Database::instance();
        $db->query('UPDATE imposition_projects SET version = version + 1, updated_by = ? WHERE id = ?', [Auth::id(), $p['id']]);
        if ($layoutChanged && in_array($p['status'], ['ready_approval', 'approved', 'exported'], true)) {
            $db->update('imposition_projects', ['status' => 'processing', 'approved_by' => null, 'approved_at' => null], 'id = :id', ['id' => $p['id']]);
            AuditLog::log('status', 'imposition', 'imposition_project', (int) $p['id'], $p['number'] . ' modifié après validation : retour « en cours »');
        }
    }

    private static function assertEditable(array $p): void
    {
        if (in_array($p['status'], self::LOCKED, true)) {
            throw new \DomainException(t('imp.err.locked', ['status' => t('imp.status.' . $p['status'])]));
        }
    }

    /* ------------------------------------------------------------------
       Enregistrement des montages (contrôlés côté serveur)
       ------------------------------------------------------------------ */

    /**
     * @param array $data {version, project:{…}, items:[{id, …}], sheets:[{runs, positions:[{item_id,x,y,r,locked}]}]}
     * @return array{project: array, stats: array, costs: array, warnings: array}
     */
    public static function save(int $projectId, array $data): array
    {
        $db = Database::instance();
        return $db->transaction(static function (Database $db) use ($projectId, $data): array {
            $p = $db->fetch('SELECT * FROM imposition_projects WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$projectId]);
            if (!$p) {
                throw new \DomainException(t('imp.err.project'));
            }
            self::assertEditable($p);
            if (isset($data['version']) && (int) $data['version'] !== (int) $p['version']) {
                throw new \DomainException(t('imp.err.version'));
            }
            $before = self::fingerprint($p, self::items($projectId), self::sheets($projectId));
            $p = array_merge($p, self::settings($p, (array) ($data['project'] ?? [])));
            $current = [];
            foreach ($db->fetchAll('SELECT * FROM imposition_items WHERE project_id = ?', [$projectId]) as $r) {
                $current[(int) $r['id']] = $r;
            }
            foreach ((array) ($data['items'] ?? []) as $in) {
                $id = (int) ($in['id'] ?? 0);
                if (!isset($current[$id])) {
                    throw new \DomainException(t('imp.err.item'));
                }
                $row = self::itemFields((array) $in, $current[$id]);
                $db->update('imposition_items', $row, 'id = :id', ['id' => $id]);
                $current[$id] = array_merge($current[$id], $row);
            }
            // Sans « sheets » (réglages seuls), les montages enregistrés sont conservés et recontrôlés.
            $sheets = array_key_exists('sheets', $data) ? self::cleanSheets($data['sheets'], $current)
                : array_map(static fn ($s) => ['runs' => (int) $s['runs'], 'positions' => $s['positions']], self::sheets($projectId));
            $items = array_values($current);
            $v = self::validateLayout($p, $items, $sheets);
            if ($v['errors']) {
                throw new \DomainException(t('imp.err.layout') . ' ' . implode(' ', array_slice($v['errors'], 0, 5)));
            }
            // Remplacement des montages
            $db->query('DELETE FROM imposition_sheets WHERE project_id = ?', [$projectId]);
            $st = self::stats($p, $items, $sheets);
            foreach ($sheets as $i => $s) {
                $sid = $db->insert('imposition_sheets', ['project_id' => $projectId, 'sheet_index' => $i + 1, 'runs' => $s['runs'],
                    'copies' => count($s['positions']), 'utilization' => $st['per_sheet'][$i]['utilization']]);
                foreach (array_chunk($s['positions'], 300) as $chunk) {
                    $sql = [];
                    $args = [];
                    foreach ($chunk as $pos) {
                        $sql[] = '(?, ?, ?, ?, ?, ?)';
                        array_push($args, $sid, $pos['item_id'], $pos['x'], $pos['y'], $pos['r'], $pos['locked'] ? 1 : 0);
                    }
                    $db->query('INSERT INTO imposition_positions (sheet_id, item_id, x_mm, y_mm, rotation, locked) VALUES ' . implode(',', $sql), $args);
                }
            }
            $c = self::costs($p, $st);
            $changed = $before !== self::fingerprint($p, $items, $sheets);
            $status = $p['status'];
            if ($status === 'draft' && $sheets) {
                $status = 'processing';
            } elseif ($changed && in_array($status, ['ready_approval', 'approved', 'exported'], true)) {
                $status = 'processing';
            }
            $row = array_merge(self::settings($p, (array) ($data['project'] ?? [])), [
                'sheets_net' => $st['sheets_net'], 'sheets_waste' => $st['sheets_waste'], 'layouts' => $st['layouts'],
                'total_copies' => min(4294967295, $st['total_copies']), 'placed_copies' => min(4294967295, $st['placed_copies']),
                'utilization' => $st['utilization'], 'total_cost' => $c['total'], 'total_price' => $c['price'],
                'status' => $status, 'version' => (int) $p['version'] + 1, 'updated_by' => Auth::id(),
            ]);
            if ($status !== $p['status'] && $status === 'processing') {
                $row['approved_by'] = null;
                $row['approved_at'] = null;
            }
            $db->update('imposition_projects', $row, 'id = :id', ['id' => $projectId]);
            if ($changed && $status !== $p['status'] && $p['status'] !== 'draft') {
                AuditLog::log('status', 'imposition', 'imposition_project', $projectId, $p['number'] . ' modifié après validation : retour « en cours »');
            }
            $p = array_merge($p, $row);
            return ['project' => $p, 'stats' => $st, 'costs' => $c, 'warnings' => $v['warnings'], 'missing' => $v['missing']];
        });
    }

    /** Empreinte de ce qui sera imprimé (feuille, visuels, montages) : sert à invalider le bon à tirer. */
    private static function fingerprint(array $p, array $items, array $sheets): string
    {
        $keys = ['sheet_w_mm', 'sheet_h_mm', 'margin_top_mm', 'margin_bottom_mm', 'margin_left_mm', 'margin_right_mm', 'gutter_mm', 'duplex', 'flip',
            'back_offset_x_mm', 'back_offset_y_mm', 'cut_mode', 'cut_offset_mm', 'paper_id'];
        $a = [];
        foreach ($keys as $k) { $a[] = (string) round((float) (is_numeric($p[$k]) ? $p[$k] : crc32((string) $p[$k])), 2); }
        usort($items, static fn ($x, $y) => (int) $x['id'] <=> (int) $y['id']);
        foreach ($items as $it) {
            $a[] = implode('|', [$it['id'], round((float) $it['width_mm'], 2), round((float) $it['height_mm'], 2), round((float) $it['bleed_mm'], 2), $it['bleed_mode'],
                (int) $it['quantity'], $it['raster_path'], $it['back_raster_path'], $it['shape']]);
        }
        foreach ($sheets as $s) {
            $a[] = 'S' . $s['runs'];
            foreach ($s['positions'] as $q) { $a[] = $q['item_id'] . ':' . round($q['x'], 2) . ':' . round($q['y'], 2) . ':' . $q['r']; }
        }
        return sha1(implode(';', $a));
    }

    /** Paramètres de projet modifiables, contrôlés. */
    private static function settings(array $p, array $in): array
    {
        $out = [];
        $nums = [
            'sheet_w_mm' => [20, 3200], 'sheet_h_mm' => [20, 3200], 'margin_top_mm' => [0, 200], 'margin_bottom_mm' => [0, 200],
            'margin_left_mm' => [0, 200], 'margin_right_mm' => [0, 200], 'gutter_mm' => [0, 100], 'bleed_mm' => [0, 20],
            'crop_offset_mm' => [0, 20], 'crop_length_mm' => [1, 30], 'back_offset_x_mm' => [-20, 20], 'back_offset_y_mm' => [-20, 20],
            'cut_offset_mm' => [0, 20], 'paper_cost_per_sheet' => [0, 100000], 'print_cost_per_side' => [0, 100000], 'ink_cost_per_side' => [0, 100000],
            'setup_cost' => [0, 1000000], 'labor_cost' => [0, 1000000], 'finishing_cost_per_item' => [0, 100000], 'waste_percent' => [0, 100], 'margin_percent' => [0, 95],
        ];
        foreach ($nums as $k => [$min, $max]) {
            if (array_key_exists($k, $in)) {
                $out[$k] = round(self::num($in[$k], $min, $max, t('imp.field.' . $k)), 4);
            }
        }
        foreach (['mark_crop', 'mark_bleed', 'mark_registration', 'mark_colorbar', 'mark_slug', 'mark_cut_guides', 'allow_rotation', 'exact_quantities', 'duplex'] as $k) {
            if (array_key_exists($k, $in)) {
                $out[$k] = !empty($in[$k]) && $in[$k] !== '0' ? 1 : 0;
            }
        }
        $enums = ['registration_position' => ['sides', 'corners'], 'strategy' => ['fast', 'balanced', 'max'], 'flip' => ['long', 'short', 'none'],
            'cut_mode' => ['none', 'kiss', 'die', 'kiss_die'], 'mode' => array_keys(self::MODES)];
        foreach ($enums as $k => $allowed) {
            if (isset($in[$k]) && in_array($in[$k], $allowed, true)) {
                $out[$k] = $in[$k];
            }
        }
        if (array_key_exists('sale_price', $in)) {
            $out['sale_price'] = $in['sale_price'] === null || $in['sale_price'] === '' ? null : round(self::num($in['sale_price'], 0, 100000000, t('imp.price')), 2);
        }
        if (isset($in['name'])) {
            $name = mb_substr(trim((string) $in['name']), 0, 190);
            if ($name !== '') { $out['name'] = $name; }
        }
        if (array_key_exists('notes', $in)) {
            $out['notes'] = mb_substr(trim((string) $in['notes']), 0, 5000) ?: null;
        }
        if (array_key_exists('paper_id', $in)) {
            $pid = ((int) $in['paper_id']) ?: null;
            if ($pid && !Database::instance()->fetchColumn('SELECT id FROM imposition_papers WHERE id = ?', [$pid])) {
                throw new \DomainException(t('imp.err.paper'));
            }
            $out['paper_id'] = $pid;
        }
        if (array_key_exists('customer_id', $in)) {
            $cid = ((int) $in['customer_id']) ?: null;
            if ($cid && !Database::instance()->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$cid])) {
                throw new \DomainException(t('imp.err.customer'));
            }
            $out['customer_id'] = $cid;
        }
        $m = array_merge($p, $out);
        if ((float) $m['margin_left_mm'] + (float) $m['margin_right_mm'] >= (float) $m['sheet_w_mm'] - 1
            || (float) $m['margin_top_mm'] + (float) $m['margin_bottom_mm'] >= (float) $m['sheet_h_mm'] - 1) {
            throw new \DomainException(t('imp.err.margins'));
        }
        return $out;
    }

    private static function itemFields(array $in, array $cur): array
    {
        $row = [];
        if (isset($in['name']) && trim((string) $in['name']) !== '') { $row['name'] = mb_substr(trim((string) $in['name']), 0, 190); }
        foreach (['width_mm' => [1, 3200], 'height_mm' => [1, 3200], 'bleed_mm' => [0, 20]] as $k => [$min, $max]) {
            if (array_key_exists($k, $in)) { $row[$k] = round(self::num($in[$k], $min, $max, t('imp.field.' . $k)), 2); }
        }
        if (array_key_exists('spacing_mm', $in)) {
            $row['spacing_mm'] = $in['spacing_mm'] === null || $in['spacing_mm'] === '' ? null : round(self::num($in['spacing_mm'], 0, 100, t('imp.spacing')), 2);
        }
        if (array_key_exists('quantity', $in)) { $row['quantity'] = self::qty($in['quantity']); }
        if (array_key_exists('per_sheet_max', $in)) { $row['per_sheet_max'] = max(0, min(5000, (int) $in['per_sheet_max'])); }
        if (array_key_exists('allow_rotation', $in)) { $row['allow_rotation'] = !empty($in['allow_rotation']) ? 1 : 0; }
        if (array_key_exists('sort_order', $in)) { $row['sort_order'] = max(-30000, min(30000, (int) $in['sort_order'])); }
        if (isset($in['bleed_mode']) && in_array($in['bleed_mode'], ['file', 'extend', 'none'], true)) { $row['bleed_mode'] = $in['bleed_mode']; }
        if (isset($in['shape']) && in_array($in['shape'], ['rect', 'contour', 'rounded', 'ellipse'], true)) {
            $row['shape'] = $in['shape'] === 'contour' && !(int) $cur['has_alpha'] ? 'rect' : $in['shape'];
        }
        return $row;
    }

    private static function cleanSheets(mixed $list, array $items): array
    {
        if (!is_array($list)) {
            return [];
        }
        if (count($list) > 500) {
            throw new \DomainException(t('imp.err.too_many_sheets'));
        }
        $out = [];
        $total = 0;
        foreach ($list as $s) {
            if (!is_array($s) || !is_array($s['positions'] ?? null)) {
                continue;
            }
            $runs = max(1, min(self::MAX_COPIES, (int) ($s['runs'] ?? 1)));
            $ps = [];
            foreach ($s['positions'] as $q) {
                if (!is_array($q) || !isset($items[(int) ($q['item_id'] ?? 0)]) || !is_numeric($q['x'] ?? null) || !is_numeric($q['y'] ?? null)) {
                    throw new \DomainException(t('imp.err.position'));
                }
                $r = (int) ($q['r'] ?? 0);
                if (!in_array($r, [0, 90, 180, 270], true)) {
                    throw new \DomainException(t('imp.err.rotation_value'));
                }
                $ps[] = ['item_id' => (int) $q['item_id'], 'x' => round((float) $q['x'], 3), 'y' => round((float) $q['y'], 3), 'r' => $r, 'locked' => !empty($q['locked'])];
            }
            $total += count($ps);
            if ($ps) {
                $out[] = ['runs' => $runs, 'positions' => $ps];
            }
        }
        if ($total > self::MAX_POSITIONS * 5) {
            throw new \DomainException(t('imp.err.too_many_positions'));
        }
        return $out;
    }

    /* ------------------------------------------------------------------
       Géométrie (même calcul que impose.js)
       ------------------------------------------------------------------ */

    public static function geom(array $it, array $p): array
    {
        $w = (float) $it['width_mm'];
        $h = (float) $it['height_mm'];
        $b = max(0.0, (float) $it['bleed_mm']);
        $pad = max($b, $p['cut_mode'] !== 'none' ? max(0.0, (float) $p['cut_offset_mm']) : 0.0);
        $c = isset($it['spacing_mm']) && $it['spacing_mm'] !== null && $it['spacing_mm'] !== '' ? max(0.0, (float) $it['spacing_mm'] - (float) $p['gutter_mm']) : 0.0;
        $off = $pad + $c;
        return ['w' => $w, 'h' => $h, 'bleed' => $b, 'off' => $off, 'fw' => $w + 2 * $off, 'fh' => $h + 2 * $off];
    }

    public static function footRect(array $pos, array $g): array
    {
        $q = ($pos['r'] % 180) !== 0;
        return ['x' => $pos['x'], 'y' => $pos['y'], 'w' => $q ? $g['fh'] : $g['fw'], 'h' => $q ? $g['fw'] : $g['fh']];
    }

    /**
     * Contrôle d'un ensemble de montages.
     * @return array{errors: string[], warnings: string[], missing: array, placed: array<int,int>}
     */
    public static function validateLayout(array $p, array $items, array $sheets): array
    {
        $by = [];
        $placed = [];
        foreach ($items as $it) { $by[(int) $it['id']] = $it; $placed[(int) $it['id']] = 0; }
        $x0 = (float) $p['margin_left_mm'];
        $y0 = (float) $p['margin_top_mm'];
        $x1 = (float) $p['sheet_w_mm'] - (float) $p['margin_right_mm'];
        $y1 = (float) $p['sheet_h_mm'] - (float) $p['margin_bottom_mm'];
        $gut = max(0.0, (float) $p['gutter_mm']);
        $errors = [];
        $warnings = [];
        $close = 0;
        foreach ($sheets as $si => $s) {
            $n = $si + 1;
            $rects = [];
            $per = [];
            if (count($s['positions']) > self::MAX_POSITIONS) {
                $errors[] = t('imp.v.too_many', ['n' => $n, 'max' => self::MAX_POSITIONS]);
                continue;
            }
            foreach ($s['positions'] as $q) {
                $it = $by[$q['item_id']];
                $r = self::footRect($q, self::geom($it, $p));
                if ($r['x'] < $x0 - self::EPS || $r['y'] < $y0 - self::EPS || $r['x'] + $r['w'] > $x1 + self::EPS || $r['y'] + $r['h'] > $y1 + self::EPS) {
                    $errors[] = t('imp.v.outside', ['n' => $n, 'name' => $it['name']]);
                }
                if ($q['r'] % 180 !== 0 && (!(int) $p['allow_rotation'] || !(int) $it['allow_rotation'])) {
                    $errors[] = t('imp.v.rotation', ['n' => $n, 'name' => $it['name']]);
                }
                $rects[] = $r;
                $per[$q['item_id']] = ($per[$q['item_id']] ?? 0) + 1;
                $placed[$q['item_id']] += $s['runs'];
            }
            foreach ($per as $id => $cnt) {
                if ((int) $by[$id]['per_sheet_max'] > 0 && $cnt > (int) $by[$id]['per_sheet_max']) {
                    $errors[] = t('imp.v.per_sheet', ['n' => $n, 'name' => $by[$id]['name']]);
                }
            }
            // Chevauchements : balayage trié sur x
            usort($rects, static fn ($a, $b) => $a['x'] <=> $b['x']);
            $cnt = count($rects);
            for ($i = 0; $i < $cnt; $i++) {
                $a = $rects[$i];
                for ($j = $i + 1; $j < $cnt; $j++) {
                    $b = $rects[$j];
                    if ($b['x'] >= $a['x'] + $a['w'] + $gut - self::EPS) {
                        break;
                    }
                    $gx = max($b['x'] - ($a['x'] + $a['w']), $a['x'] - ($b['x'] + $b['w']));
                    $gy = max($b['y'] - ($a['y'] + $a['h']), $a['y'] - ($b['y'] + $b['h']));
                    $gap = max($gx, $gy);
                    if ($gap < -self::EPS) {
                        $errors[] = t('imp.v.overlap', ['n' => $n]);
                    } elseif ($gap < $gut - self::EPS) {
                        $close++;
                    }
                }
            }
        }
        if ($close) {
            $warnings[] = t('imp.v.close', ['count' => $close]);
        }
        $missing = [];
        foreach ($items as $it) {
            $d = (int) $it['quantity'] - $placed[(int) $it['id']];
            if ($d > 0) {
                $missing[] = ['id' => (int) $it['id'], 'name' => $it['name'], 'missing' => $d];
            }
        }
        return ['errors' => array_values(array_unique($errors)), 'warnings' => $warnings, 'missing' => $missing, 'placed' => $placed];
    }

    public static function stats(array $p, array $items, array $sheets): array
    {
        $by = [];
        $copies = 0;
        foreach ($items as $it) { $by[(int) $it['id']] = $it; $copies += (int) $it['quantity']; }
        $sheetArea = (float) $p['sheet_w_mm'] * (float) $p['sheet_h_mm'];
        $net = 0;
        $placed = 0;
        $trim = 0.0;
        $per = [];
        foreach ($sheets as $s) {
            $a = 0.0;
            foreach ($s['positions'] as $q) {
                $a += (float) $by[$q['item_id']]['width_mm'] * (float) $by[$q['item_id']]['height_mm'];
            }
            $net += $s['runs'];
            $placed += count($s['positions']) * $s['runs'];
            $trim += $a * $s['runs'];
            $per[] = ['runs' => $s['runs'], 'copies' => count($s['positions']), 'utilization' => $sheetArea > 0 ? round($a / $sheetArea * 100, 2) : 0];
        }
        $waste = (int) ceil($net * max(0, (float) $p['waste_percent']) / 100 - 1e-9);
        $paper = $net * $sheetArea;
        return [
            'layouts' => count($sheets), 'sheets_net' => $net, 'sheets_waste' => $waste, 'sheets_total' => $net + $waste,
            'total_copies' => $copies, 'placed_copies' => $placed, 'overs' => max(0, $placed - $copies), 'per_sheet' => $per,
            'used_area_m2' => round($trim / 1e6, 4), 'paper_area_m2' => round($paper / 1e6, 4), 'unused_area_m2' => round(($paper - $trim) / 1e6, 4),
            'utilization' => $paper > 0 ? round($trim / $paper * 100, 2) : 0, 'waste_rate' => $paper > 0 ? round((1 - $trim / $paper) * 100, 2) : 0,
        ];
    }

    /** Coûts : même formule que impose.js (le serveur fait foi). */
    public static function costs(array $p, array $st): array
    {
        $sides = (int) $p['duplex'] === 1 ? 2 : 1;
        $sheets = $st['sheets_total'];
        $paper = $sheets * (float) $p['paper_cost_per_sheet'];
        $printing = $sheets * $sides * ((float) $p['print_cost_per_side'] + (float) $p['ink_cost_per_side']);
        $finishing = $st['total_copies'] * (float) $p['finishing_cost_per_item'];
        $total = $st['placed_copies'] ? $paper + $printing + $finishing + (float) $p['setup_cost'] + (float) $p['labor_cost'] : 0.0;
        $m = min(95.0, max(0.0, (float) $p['margin_percent']));
        $suggested = $total / (1 - $m / 100);
        $price = $p['sale_price'] !== null && $p['sale_price'] !== '' ? (float) $p['sale_price'] : $suggested;
        return [
            'sides' => $sides, 'paper' => round($paper, 2), 'printing' => round($printing, 2), 'finishing' => round($finishing, 2),
            'setup' => round((float) $p['setup_cost'], 2), 'labor' => round((float) $p['labor_cost'], 2), 'total' => round($total, 2),
            'per_item' => $st['total_copies'] ? round($total / $st['total_copies'], 2) : 0.0, 'suggested' => round($suggested, 2), 'price' => round($price, 2),
            'profit' => round($price - $total, 2), 'margin' => $price > 0 ? round(($price - $total) / $price * 100, 1) : 0.0,
        ];
    }

    /** Recalcul des statistiques enregistrées (après suppression d'un visuel). */
    public static function refreshStats(int $projectId): void
    {
        $p = self::find($projectId);
        $items = self::items($projectId);
        $sheets = self::sheets($projectId);
        $st = self::stats($p, $items, $sheets);
        $c = self::costs($p, $st);
        Database::instance()->update('imposition_projects', ['sheets_net' => $st['sheets_net'], 'sheets_waste' => $st['sheets_waste'], 'layouts' => $st['layouts'],
            'total_copies' => $st['total_copies'], 'placed_copies' => $st['placed_copies'], 'utilization' => $st['utilization'],
            'total_cost' => $c['total'], 'total_price' => $c['price']], 'id = :id', ['id' => $projectId]);
    }

    /* ------------------------------------------------------------------
       Statuts : bon à tirer, production, fin, annulation
       ------------------------------------------------------------------ */

    /** Actions possibles depuis un statut : action => [statut cible, permission]. */
    public const ACTIONS = [
        'submit'   => ['ready_approval', 'imposition.manage', ['draft', 'processing']],
        'approve'  => ['approved', 'imposition.approve', ['processing', 'ready_approval']],
        'reject'   => ['processing', 'imposition.approve', ['ready_approval', 'approved', 'exported']],
        'produce'  => ['in_production', 'imposition.produce', ['approved', 'exported']],
        'complete' => ['completed', 'imposition.produce', ['in_production']],
        'cancel'   => ['cancelled', 'imposition.manage', ['draft', 'processing', 'ready_approval', 'approved', 'exported', 'in_production']],
        'reopen'   => ['draft', 'imposition.manage', ['cancelled']],
    ];

    public static function transition(int $projectId, string $action, string $note = ''): array
    {
        if (!isset(self::ACTIONS[$action])) {
            throw new \DomainException(t('imp.err.action'));
        }
        [$target, $perm, $from] = self::ACTIONS[$action];
        if (!Auth::can($perm)) {
            throw new \DomainException(t('imp.err.permission'));
        }
        $db = Database::instance();
        return $db->transaction(static function (Database $db) use ($projectId, $action, $target, $from, $note): array {
            $p = $db->fetch('SELECT * FROM imposition_projects WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$projectId]);
            if (!$p) {
                throw new \DomainException(t('imp.err.project'));
            }
            if (!in_array($p['status'], $from, true)) {
                throw new \DomainException(t('imp.err.transition', ['from' => t('imp.status.' . $p['status']), 'to' => t('imp.status.' . $target)]));
            }
            $note = mb_substr(trim($note), 0, 200);
            $row = ['status' => $target, 'updated_by' => Auth::id(), 'version' => (int) $p['version'] + 1];
            $msg = '';
            if (in_array($action, ['submit', 'approve', 'produce'], true)) {
                $items = self::items($projectId);
                $sheets = self::sheets($projectId);
                $v = self::validateLayout($p, $items, $sheets);
                if (!$sheets) {
                    throw new \DomainException(t('imp.err.no_layout'));
                }
                if ($v['errors']) {
                    throw new \DomainException(t('imp.err.layout') . ' ' . implode(' ', array_slice($v['errors'], 0, 3)));
                }
                if ($v['missing']) {
                    throw new \DomainException(t('imp.err.missing', ['list' => implode(', ', array_map(static fn ($m) => $m['name'] . ' (' . $m['missing'] . ')', $v['missing']))]));
                }
                if ($action !== 'submit' && ($nofile = array_filter($items, static fn ($it) => !$it['raster_path']))) {
                    throw new \DomainException(t('imp.err.no_file', ['list' => implode(', ', array_column($nofile, 'name'))]));
                }
            }
            if ($action === 'approve') {
                $row['approved_by'] = Auth::id();
                $row['approved_at'] = date('Y-m-d H:i:s');
            } elseif ($action === 'reject' || $action === 'reopen') {
                $row['approved_by'] = null;
                $row['approved_at'] = null;
            }
            if ($action === 'cancel' || $action === 'reject') {
                if (mb_strlen($note) < 3) {
                    throw new \DomainException(t('imp.err.reason'));
                }
            }
            if ($action === 'produce') {
                [$row, $msg] = self::consume($p, $row);
            }
            if ($action === 'cancel' && $p['material_consumption_id']) {
                $msg = self::restore($p, $note);
                $row['material_consumption_id'] = null;
                $row['consumed_sheets'] = null;
            }
            $db->update('imposition_projects', $row, 'id = :id', ['id' => $projectId]);
            if ($p['production_order_id'] && in_array($action, ['approve', 'produce', 'complete', 'cancel'], true)) {
                $status = (string) $db->fetchColumn('SELECT status FROM production_orders WHERE id = ?', [$p['production_order_id']]);
                if ($status !== '') {
                    ProductionService::history((int) $p['production_order_id'], $status, $status, 'Imposition ' . $p['number'] . ' : ' . t('imp.status.' . $target)
                        . ($action === 'produce' ? ' — ' . $p['sheets_net'] . ' + ' . $p['sheets_waste'] . ' feuilles, coût ' . money((float) $p['total_cost']) : '')
                        . ($note !== '' ? ' — ' . $note : ''));
                }
            }
            AuditLog::log('status', 'imposition', 'imposition_project', $projectId, $p['number'] . ' : ' . t('imp.status.' . $p['status']) . ' → ' . t('imp.status.' . $target)
                . ($note !== '' ? ' (' . $note . ')' : '') . ($msg !== '' ? ' — ' . $msg : ''));
            return ['status' => $target, 'message' => $msg];
        });
    }

    /**
     * Passage en production : feuilles (gâche comprise) déduites UNE seule fois du stock de la
     * matière liée au papier, coût reporté sur l'ordre de production.
     */
    private static function consume(array $p, array $row): array
    {
        $db = Database::instance();
        if ($p['material_consumption_id'] || $p['consumed_sheets'] !== null) {
            return [$row, t('imp.msg.already_consumed')];
        }
        // Une même ligne de commande ne consomme le papier qu'une fois
        foreach (['production_order_item_id', 'sale_item_id'] as $col) {
            if ($p[$col] && ($other = $db->fetchColumn("SELECT number FROM imposition_projects WHERE {$col} = ? AND id <> ? AND deleted_at IS NULL
                    AND status IN ('in_production','completed') AND consumed_sheets IS NOT NULL LIMIT 1", [$p[$col], $p['id']]))) {
                throw new \DomainException(t('imp.err.double', ['number' => $other]));
            }
        }
        $sheets = (int) $p['sheets_net'] + (int) $p['sheets_waste'];
        $paper = $p['paper_id'] ? $db->fetch('SELECT * FROM imposition_papers WHERE id = ?', [$p['paper_id']]) : null;
        $m = $paper && $paper['material_id'] ? $db->fetch('SELECT m.*, u.code AS unit_code FROM materials m JOIN units u ON u.id = m.unit_id WHERE m.id = ? AND m.deleted_at IS NULL', [$paper['material_id']]) : null;
        $row['consumed_sheets'] = $sheets;
        if (!$m) {
            return [$row, t('imp.msg.no_material')];
        }
        $qty = match ($m['unit_code']) {
            'feuille', 'piece', 'unite', 'page' => (float) $sheets,
            'pack', 'boite', 'lot' => (int) $paper['pack_size'] > 0 ? round($sheets / (int) $paper['pack_size'], 3)
                : throw new \DomainException(t('imp.err.pack_size', ['paper' => $paper['name']])),
            'm2' => round($sheets * (float) $p['sheet_w_mm'] * (float) $p['sheet_h_mm'] / 1e6, 3),
            default => throw new \DomainException(t('imp.err.unit', ['material' => $m['name'], 'unit' => $m['unit_code']])),
        };
        $row['material_consumption_id'] = ProductionService::consume($p['production_order_id'] ? (int) $p['production_order_id'] : null, (int) $m['id'], $qty, null,
            'Imposition ' . $p['number'] . ' — ' . $sheets . ' feuilles ' . self::fmt((float) $p['sheet_w_mm']) . ' × ' . self::fmt((float) $p['sheet_h_mm']) . ' mm');
        return [$row, t('imp.msg.consumed', ['qty' => self::fmt($qty), 'unit' => $m['unit_code'], 'material' => $m['name']])];
    }

    private static function restore(array $p, string $reason): string
    {
        $db = Database::instance();
        $c = $db->fetch('SELECT * FROM material_consumption WHERE id = ?', [$p['material_consumption_id']]);
        if (!$c) {
            return '';
        }
        StockService::move('material', (int) $c['material_id'], (float) $c['quantity'], 'adjustment', null, 'imposition', (int) $p['id'],
            'Annulation imposition ' . $p['number'] . ' — ' . $reason);
        $db->query('UPDATE imposition_projects SET material_consumption_id = NULL WHERE id = ?', [$p['id']]);
        $db->query('DELETE FROM material_consumption WHERE id = ?', [$c['id']]);
        if ($c['production_order_id']) {
            ProductionService::recalcCost((int) $c['production_order_id']);
        }
        return t('imp.msg.restored', ['qty' => self::fmt((float) $c['quantity'])]);
    }

    /* ------------------------------------------------------------------
       Exports, fichiers de commande, divers
       ------------------------------------------------------------------ */

    /**
     * Journal d'export ; le fichier peut être joint à l'ordre de production lié (champ « file »).
     * @return array{id: int, production_file_id: ?int}
     */
    public static function logExport(int $projectId, array $in): array
    {
        $formats = ['pdf', 'pdf_cut', 'png', 'tiff', 'svg', 'svg_cut'];
        $format = (string) ($in['format'] ?? '');
        if (!in_array($format, $formats, true)) {
            throw new \DomainException(t('imp.err.format'));
        }
        $p = self::find($projectId);
        $db = Database::instance();
        $fileId = null;
        if (!empty($in['attach'])) {
            if (!$p['production_order_id']) {
                throw new \DomainException(t('imp.err.no_order'));
            }
            $types = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/tiff' => 'tiff', 'image/svg+xml' => 'svg', 'text/xml' => 'svg', 'text/plain' => 'svg'];
            [$stored, $mime, $size, $original] = Uploader::privateFile('file', 'production/' . (int) $p['production_order_id'], $types, 512 * 1024);
            $fileId = $db->insert('production_files', [
                'production_order_id' => $p['production_order_id'], 'file_type' => 'artwork', 'original_name' => $original, 'stored_name' => $stored,
                'mime_type' => str_ends_with($stored, '.svg') ? 'image/svg+xml' : $mime, 'file_size' => $size,
                'description' => mb_substr('Imposition ' . $p['number'] . ' — ' . strtoupper(str_replace('_', ' ', $format)), 0, 255), 'uploaded_by' => Auth::id(),
            ]);
        }
        $id = $db->insert('imposition_exports', [
            'project_id' => $projectId, 'format' => $format, 'side' => in_array($in['side'] ?? '', ['front', 'back', 'both'], true) ? $in['side'] : 'both',
            'sheet_index' => isset($in['sheet_index']) && (int) $in['sheet_index'] > 0 ? min(65535, (int) $in['sheet_index']) : null,
            'dpi' => isset($in['dpi']) && (int) $in['dpi'] > 0 ? min(2400, (int) $in['dpi']) : null,
            'width_mm' => round(max(0, min(100000, (float) ($in['width_mm'] ?? 0))), 2), 'height_mm' => round(max(0, min(100000, (float) ($in['height_mm'] ?? 0))), 2),
            'pages' => max(1, min(65535, (int) ($in['pages'] ?? 1))), 'file_size' => max(0, (int) ($in['file_size'] ?? 0)),
            'production_file_id' => $fileId, 'user_id' => Auth::id(),
        ]);
        if ($p['status'] === 'approved' && in_array($format, ['pdf', 'png', 'tiff', 'svg'], true)) {
            $db->update('imposition_projects', ['status' => 'exported'], 'id = :id', ['id' => $projectId]);
        }
        AuditLog::log('export', 'imposition', 'imposition_project', $projectId, 'Export ' . strtoupper(str_replace('_', ' ', $format)) . ' de ' . $p['number']
            . ($fileId ? ' joint à l\'ordre de production' : ''));
        return ['id' => $id, 'production_file_id' => $fileId];
    }

    /** Fichiers de la commande liée (ordre de production, client) importables comme visuels. */
    public static function orderFiles(array $p): array
    {
        $db = Database::instance();
        $mimes = "('image/png','image/jpeg','image/tiff','image/svg+xml','application/pdf')";
        $out = [];
        if ($p['production_order_id']) {
            foreach ($db->fetchAll("SELECT id, original_name, mime_type, file_size FROM production_files WHERE production_order_id = ? AND mime_type IN {$mimes}
                    AND (description IS NULL OR description NOT LIKE 'Imposition %') ORDER BY id DESC", [$p['production_order_id']]) as $f) {
                $out[] = ['kind' => 'production', 'id' => (int) $f['id'], 'name' => $f['original_name'], 'mime' => $f['mime_type'], 'size' => (int) $f['file_size']];
            }
        }
        if ($p['customer_id']) {
            foreach ($db->fetchAll("SELECT id, original_name, mime_type, file_size FROM customer_files WHERE customer_id = ? AND mime_type IN {$mimes} ORDER BY id DESC LIMIT 50", [$p['customer_id']]) as $f) {
                $out[] = ['kind' => 'customer', 'id' => (int) $f['id'], 'name' => $f['original_name'], 'mime' => $f['mime_type'], 'size' => (int) $f['file_size']];
            }
        }
        return $out;
    }

    public static function orderFilePath(array $p, string $kind, int $fileId): array
    {
        return NestingService::orderFilePath($p, $kind, $fileId);
    }

    public static function duplicate(int $projectId): int
    {
        $p = self::find($projectId);
        $db = Database::instance();
        return $db->transaction(static function (Database $db) use ($p): int {
            $row = $p;
            foreach (['id', 'created_at', 'updated_at', 'deleted_at', 'approved_by', 'approved_at', 'consumed_sheets', 'material_consumption_id'] as $k) {
                unset($row[$k]);
            }
            $row['number'] = DocumentNumber::next('imposition_project');
            $row['name'] = mb_substr($p['name'] . ' (2)', 0, 190);
            $row['status'] = $p['layouts'] > 0 ? 'processing' : 'draft';
            $row['version'] = 1;
            $row['created_by'] = $row['updated_by'] = Auth::id();
            $id = $db->insert('imposition_projects', $row);
            $map = [];
            foreach ($db->fetchAll('SELECT * FROM imposition_items WHERE project_id = ?', [$p['id']]) as $it) {
                $old = (int) $it['id'];
                unset($it['id'], $it['created_at'], $it['updated_at']);
                $it['project_id'] = $id;
                $map[$old] = $db->insert('imposition_items', $it);
            }
            foreach ($db->fetchAll('SELECT * FROM imposition_sheets WHERE project_id = ?', [$p['id']]) as $s) {
                $sid = $db->insert('imposition_sheets', ['project_id' => $id, 'sheet_index' => $s['sheet_index'], 'runs' => $s['runs'], 'copies' => $s['copies'], 'utilization' => $s['utilization']]);
                $db->query('INSERT INTO imposition_positions (sheet_id, item_id, x_mm, y_mm, rotation, locked) SELECT ?, item_id, x_mm, y_mm, rotation, locked FROM imposition_positions WHERE sheet_id = ?', [$sid, $s['id']]);
            }
            foreach ($map as $old => $new) {
                $db->query('UPDATE imposition_positions pp JOIN imposition_sheets s ON s.id = pp.sheet_id SET pp.item_id = ? WHERE s.project_id = ? AND pp.item_id = ?', [$new, $id, $old]);
            }
            AuditLog::log('create', 'imposition', 'imposition_project', $id, 'Projet ' . $row['number'] . ' dupliqué depuis ' . $p['number']);
            return $id;
        });
    }

    /** Suppression logique ; refusée tant que du papier est déduit du stock (annuler d'abord). */
    public static function delete(int $projectId): void
    {
        $p = self::find($projectId);
        if ($p['material_consumption_id'] && $p['status'] !== 'cancelled') {
            throw new \DomainException(t('imp.err.delete_consumed'));
        }
        Database::instance()->update('imposition_projects', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $projectId]);
        AuditLog::log('delete', 'imposition', 'imposition_project', $projectId, 'Projet d\'imposition ' . $p['number'] . ' supprimé');
    }
}
