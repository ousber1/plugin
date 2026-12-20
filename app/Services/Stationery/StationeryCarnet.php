<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\Database;
use App\Services\ImpositionService;
use App\Services\Serial\SheetLayout;

/**
 * Carnets numérotés et liasses NCR (autocopiant) : spécifications, exemplaires (couleur de papier, libellé, numéro)
 * et calcul de production (jeux, feuillets, faces, feuilles machine, couvertures, perforations, reliures, gâche).
 * Un même numéro est imprimé sur tous les exemplaires d'un jeu.
 */
final class StationeryCarnet
{
    public const DEFAULT_COPIES = [
        ['label' => 'Original', 'label_ar' => 'الأصل', 'paper_color' => '#ffffff'],
        ['label' => 'Copie 1', 'label_ar' => 'نسخة 1', 'paper_color' => '#f9c9d6'],
        ['label' => 'Copie 2', 'label_ar' => 'نسخة 2', 'paper_color' => '#fff3a8'],
        ['label' => 'Copie 3', 'label_ar' => 'نسخة 3', 'paper_color' => '#bfe3ff'],
    ];
    public const BINDINGS = ['glued_head', 'stapled', 'stitched', 'wire', 'none'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function spec(int $designId): ?array
    {
        $s = self::db()->fetch('SELECT * FROM stationery_carnet_specs WHERE design_id = ?', [$designId]);
        if ($s) {
            $s['copies'] = self::copies($designId);
            $s['calc'] = $s['calc'] ? json_decode((string) $s['calc'], true) : null;
        }
        return $s;
    }

    public static function copies(int $designId): array
    {
        return self::db()->fetchAll('SELECT c.*, p.name AS paper_name FROM stationery_carnet_copies c LEFT JOIN imposition_papers p ON p.id = c.paper_id
            WHERE c.design_id = ? ORDER BY c.copy_no', [$designId]);
    }

    /** Spécification par défaut d'un nouveau carnet (2 exemplaires NCR, 50 jeux, 10 carnets). */
    public static function init(int $designId, int $books = 10): void
    {
        self::save($designId, ['sets_per_book' => 50, 'books' => $books, 'copies_per_set' => 2, 'ncr' => 1, 'perforation' => 'line', 'binding' => 'glued_head',
            'cover' => 'cardboard', 'back_cover' => 'cardboard', 'copies' => array_slice(self::DEFAULT_COPIES, 0, 2)]);
    }

    public static function save(int $designId, array $in): array
    {
        $n = max(1, min(6, (int) ($in['copies_per_set'] ?? 2)));
        $row = [
            'sets_per_book' => max(1, min(500, (int) ($in['sets_per_book'] ?? 50))), 'books' => max(1, min(100000, (int) ($in['books'] ?? 10))),
            'copies_per_set' => $n, 'ncr' => !empty($in['ncr']) ? 1 : 0,
            'perforation' => in_array($in['perforation'] ?? '', ['none', 'line', 'stub'], true) ? $in['perforation'] : 'line',
            'stub_mm' => max(0, min(80, round((float) ($in['stub_mm'] ?? 0), 1))),
            'binding' => in_array($in['binding'] ?? '', self::BINDINGS, true) ? $in['binding'] : 'glued_head',
            'cover' => in_array($in['cover'] ?? '', ['none', 'cardboard', 'printed'], true) ? $in['cover'] : 'cardboard',
            'back_cover' => in_array($in['back_cover'] ?? '', ['none', 'cardboard'], true) ? $in['back_cover'] : 'cardboard',
            'cover_lamination' => !empty($in['cover_lamination']) ? 1 : 0,
        ];
        $copies = [];
        $src = array_values(is_array($in['copies'] ?? null) ? $in['copies'] : []);
        for ($i = 0; $i < $n; $i++) {
            $c = $src[$i] ?? self::DEFAULT_COPIES[$i] ?? ['label' => 'Copie ' . $i, 'label_ar' => '', 'paper_color' => '#ffffff'];
            $paper = (int) ($c['paper_id'] ?? 0) ?: null;
            $copies[] = ['copy_no' => $i + 1, 'label' => mb_substr(trim((string) ($c['label'] ?? '')), 0, 60) ?: 'Copie ' . ($i + 1),
                'label_ar' => mb_substr(trim((string) ($c['label_ar'] ?? '')), 0, 60) ?: null,
                'paper_color' => is_string($c['paper_color'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $c['paper_color']) ? strtolower($c['paper_color']) : '#ffffff',
                'paper_id' => $paper && self::db()->fetchColumn('SELECT id FROM imposition_papers WHERE id = ?', [$paper]) ? $paper : null,
                'print_number' => !isset($c['print_number']) || !empty($c['print_number']) ? 1 : 0];
        }
        self::db()->transaction(static function (Database $db) use ($designId, $row, $copies): void {
            if ($db->fetchColumn('SELECT design_id FROM stationery_carnet_specs WHERE design_id = ?', [$designId])) {
                $db->update('stationery_carnet_specs', $row, 'design_id = :id', ['id' => $designId]);
            } else {
                $db->insert('stationery_carnet_specs', $row + ['design_id' => $designId]);
            }
            $db->query('DELETE FROM stationery_carnet_copies WHERE design_id = ?', [$designId]);
            foreach ($copies as $c) {
                $db->insert('stationery_carnet_copies', $c + ['design_id' => $designId]);
            }
        });
        return self::spec($designId);
    }

    /** Exemplaires d'impression (ordre des pages du PDF) ; un document simple n'a qu'un exemplaire. */
    public static function printCopies(?array $spec): array
    {
        if (!$spec) {
            return [['label' => '', 'label_ar' => '', 'color' => '#ffffff', 'print_number' => true]];
        }
        return array_map(static fn($c) => ['label' => $c['label'], 'label_ar' => (string) $c['label_ar'], 'color' => $c['paper_color'], 'print_number' => (bool) $c['print_number']], $spec['copies']);
    }

    /**
     * Calcul de production. $sheet : feuille machine (papier d'imposition) ; $wastePct : gâche %.
     * Document simple : $spec null, $qty documents.
     */
    public static function calculate(array $layout, ?array $spec, int $qty, ?array $paper, float $wastePct): array
    {
        $w = (float) $layout['page']['w'];
        $h = (float) $layout['page']['h'];
        $sides = (int) $layout['page']['sides'];
        $bleed = (float) $layout['page']['bleed'];
        $sheetW = (float) ($paper['sheet_w_mm'] ?? 320);
        $sheetH = (float) ($paper['sheet_h_mm'] ?? 450);
        try {
            $imp = SheetLayout::compute(['sheet_w' => $sheetW, 'sheet_h' => $sheetH, 'item_w' => $w, 'item_h' => $h, 'bleed' => $bleed, 'gutter_x' => 0, 'gutter_y' => 0,
                'margin_top' => 5, 'margin_right' => 5, 'margin_bottom' => 5, 'margin_left' => 5, 'rotation' => 'auto']);
            $perSheet = max(1, (int) ($imp['per_sheet'] ?? count($imp['slots'] ?? [])));
            $util = (float) ($imp['utilization'] ?? 0);
            $rows = (int) ($imp['rows'] ?? 0);
            $cols = (int) ($imp['cols'] ?? 0);
        } catch (\DomainException) {
            $perSheet = 1;
            $util = 0;
            $rows = $cols = 1;
        }
        $out = ['per_sheet' => $perSheet, 'utilization' => round($util, 1), 'sheet_w' => $sheetW, 'sheet_h' => $sheetH, 'sides' => $sides,
            'cuts_per_sheet' => $rows + $cols + 2, 'waste_pct' => $wastePct];
        if ($spec) {
            $sets = (int) $spec['sets_per_book'] * (int) $spec['books'];
            $copies = (int) $spec['copies_per_set'];
            $leaves = $sets * $copies;
            $sheetsPerCopy = (int) ceil($sets / $perSheet);
            $byCopy = [];
            foreach ($spec['copies'] as $c) {
                $byCopy[] = ['label' => $c['label'], 'color' => $c['paper_color'], 'paper_id' => $c['paper_id'] ? (int) $c['paper_id'] : null,
                    'leaves' => $sets, 'sheets' => $sheetsPerCopy, 'waste' => (int) ceil($sheetsPerCopy * $wastePct / 100)];
            }
            $sheets = $sheetsPerCopy * $copies;
            $waste = array_sum(array_column($byCopy, 'waste'));
            $out += [
                'mode' => 'carnet', 'books' => (int) $spec['books'], 'sets_per_book' => (int) $spec['sets_per_book'], 'sets' => $sets, 'copies_per_set' => $copies,
                'numbers' => $sets, 'leaves' => $leaves, 'pages' => $leaves * $sides, 'printed_sides' => $leaves * $sides,
                'sheets' => $sheets, 'waste_sheets' => $waste, 'total_sheets' => $sheets + $waste, 'by_copy' => $byCopy,
                'ncr_leaves' => (int) $spec['ncr'] ? $leaves : 0,
                'covers' => $spec['cover'] !== 'none' ? (int) $spec['books'] : 0, 'back_covers' => $spec['back_cover'] !== 'none' ? (int) $spec['books'] : 0,
                'perforated_leaves' => $spec['perforation'] !== 'none' ? $leaves : 0, 'bindings' => $spec['binding'] !== 'none' ? (int) $spec['books'] : 0,
                'press_sides' => ($sheets + $waste) * $sides, 'units' => (int) $spec['books'],
            ];
        } else {
            $sheets = (int) ceil(max(1, $qty) / $perSheet);
            $waste = (int) ceil($sheets * $wastePct / 100);
            $out += ['mode' => 'single', 'documents' => $qty, 'numbers' => $qty, 'pages' => $qty * $sides, 'printed_sides' => $qty * $sides, 'leaves' => $qty,
                'sheets' => $sheets, 'waste_sheets' => $waste, 'total_sheets' => $sheets + $waste, 'covers' => 0, 'back_covers' => 0, 'perforated_leaves' => 0,
                'bindings' => 0, 'ncr_leaves' => 0, 'press_sides' => ($sheets + $waste) * $sides, 'units' => $qty, 'by_copy' => []];
        }
        return $out;
    }

    public static function paper(?int $id): ?array
    {
        if (!$id) {
            return null;
        }
        $p = self::db()->fetch('SELECT * FROM imposition_papers WHERE id = ?', [$id]);
        if ($p) {
            $p['sheet_cost'] = ImpositionService::paperSheetCost($p);
        }
        return $p;
    }
}
