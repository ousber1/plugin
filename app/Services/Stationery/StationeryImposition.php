<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\Auth;
use App\Core\Database;
use App\Services\Serial\SheetLayout;

/**
 * Imposition d'une création sur feuille machine (moteur d'imposition de la numérotation : grilles, rotation,
 * grilles mixtes). Chaque pose reçoit son propre numéro ; ordre « feuille après feuille » ou « coupe et empile »
 * (après massicotage, chaque pile est continue). Recto / verso : verso en miroir (retournement bord long).
 * Carnets NCR : un jeu de feuilles par exemplaire (papier de couleur différent), même numéro sur chaque exemplaire.
 */
final class StationeryImposition
{
    public const SHEETS = ['SRA3' => [320, 450], 'A3' => [297, 420], 'A4' => [210, 297], 'A3+' => [330, 488]];
    public const MAX_PAGES = 3000;

    public static function params(array $in, array $d): array
    {
        $paper = (int) ($in['paper_id'] ?? 0) ? StationeryCarnet::paper((int) $in['paper_id']) : null;
        $preset = (string) ($in['sheet'] ?? '');
        if ($paper) {
            [$sw, $sh] = [(float) $paper['sheet_w_mm'], (float) $paper['sheet_h_mm']];
        } elseif (isset(self::SHEETS[$preset])) {
            [$sw, $sh] = self::SHEETS[$preset];
        } else {
            $sw = (float) ($in['sheet_w'] ?? 320);
            $sh = (float) ($in['sheet_h'] ?? 450);
        }
        if ($sw < 50 || $sh < 50 || $sw > 2000 || $sh > 2000) {
            throw new \DomainException(t('st.err.sheet_size'));
        }
        $m = max(0.0, min(50.0, (float) ($in['margin'] ?? 5)));
        $rot = in_array($in['rotation'] ?? '', ['auto', 'none', 'force'], true) ? $in['rotation'] : 'auto';
        if ((int) $d['layout']['page']['sides'] === 2) {
            $rot = 'none';
        }
        return ['sheet_w' => $sw, 'sheet_h' => $sh, 'item_w' => (float) $d['layout']['page']['w'], 'item_h' => (float) $d['layout']['page']['h'],
            'bleed' => (float) $d['layout']['page']['bleed'], 'gutter_x' => max(0.0, min(30.0, (float) ($in['gutter'] ?? 0))), 'gutter_y' => max(0.0, min(30.0, (float) ($in['gutter'] ?? 0))),
            'margin_top' => $m, 'margin_right' => $m, 'margin_bottom' => $m, 'margin_left' => $m, 'rotation' => $rot,
            'order' => ($in['order'] ?? '') === 'cut_stack' ? 'cut_stack' : 'rows', 'paper_id' => $paper['id'] ?? null, 'sheet' => $paper ? $paper['name'] : ($preset ?: 'custom'),
            'mode' => ($in['mode'] ?? '') === 'manual' ? 'manual' : 'auto', 'rows' => max(0, (int) ($in['rows'] ?? 0)), 'cols' => max(0, (int) ($in['cols'] ?? 0))];
    }

    /** Calcule seulement (aperçu) : poses, feuilles, chute. */
    public static function preview(array $d, array $in): array
    {
        $o = self::params($in, $d);
        if ($o['mode'] !== 'manual') {
            $o['rows'] = $o['cols'] = 0;
        }
        $lay = SheetLayout::compute($o);
        $records = self::records($d);
        $sheets = SheetLayout::sheetsNeeded(count($records), $lay['per_sheet']);
        $copies = count(self::copies($d));
        return ['params' => $o, 'layout' => $lay, 'records' => count($records), 'sheets_per_copy' => $sheets, 'copies' => $copies,
            'sheets' => $sheets * $copies, 'press_sides' => $sheets * $copies * (int) $d['layout']['page']['sides']];
    }

    private static function copies(array $d): array
    {
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec((int) $d['id']) : null;
        return StationeryCarnet::printCopies($spec);
    }

    /** Numéros à imposer : plage réservée, sinon numéro d'exemple × quantité (document non numéroté : la quantité). */
    private static function records(array $d): array
    {
        $r = StationeryNumbering::activeForDesign((int) $d['id']);
        if ($r) {
            return StationeryNumbering::codes($r);
        }
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec((int) $d['id']) : null;
        $n = $spec ? (int) $spec['sets_per_book'] * (int) $spec['books'] : (int) $d['quantity'];
        return array_fill(0, max(1, min($n, 100000)), (int) $d['type']['is_numbered'] || $spec ? StationeryDesigns::sampleNumber($d) : '');
    }

    /** Génère le PDF imposé, l'enregistre et journalise le travail. */
    public static function run(int $designId, array $in): array
    {
        $d = StationeryDesigns::get($designId);
        $pv = self::preview($d, $in);
        $lay = $pv['layout'];
        $o = $pv['params'];
        $records = self::records($d);
        $copies = self::copies($d);
        $sides = (int) $d['layout']['page']['sides'];
        $perSheet = (int) $lay['per_sheet'];
        $sheets = $pv['sheets_per_copy'];
        if ($sheets * count($copies) * $sides > self::MAX_PAGES) {
            throw new \DomainException(t('st.err.impose_too_big', ['n' => self::MAX_PAGES]));
        }
        $slots = SheetLayout::sortSlots($lay['slots'], 'rows');
        $values = StationeryDesigns::values($d);
        $pages = [];
        $backLay = $lay;
        if ($sides === 2) {
            $backLay['slots'] = array_map(static fn($s) => SheetLayout::backSlot($s, (float) $o['sheet_w'], (float) $o['sheet_h'], 'long'), $slots);
        }
        foreach ($copies as $copy) {
            for ($s = 0; $s < $sheets; $s++) {
                foreach (range(0, $sides - 1) as $side) {
                    $items = [];
                    foreach ($slots as $i => $slot) {
                        $idx = SheetLayout::recordIndex($o['order'], $s, $i, $perSheet, $sheets, count($records));
                        if ($idx === null) {
                            continue;
                        }
                        $v = $values;
                        $v['document_number'] = !isset($copy['print_number']) || $copy['print_number'] ? (string) $records[$idx] : '';
                        $v['copy_label'] = (string) ($copy['label'] ?? '');
                        $v['copy_label_ar'] = (string) ($copy['label_ar'] ?? '');
                        $v['page'] = (string) ($side + 1);
                        $v['pages'] = (string) $sides;
                        $v['barcode'] = StationeryLayout::resolve((string) $d['layout']['barcode_content'], $v);
                        $v['qr_code'] = StationeryLayout::resolve((string) $d['layout']['qr_content'], $v);
                        $items[$i] = ['values' => $v, 'side' => $side];
                    }
                    $pages[] = ['items' => $items, 'back' => $side === 1];
                }
            }
        }
        // Le verso utilise les positions miroir : rendu en deux passes (recto / verso) pour garder l'ordre des pages
        $sheetDef = ['sheet_w' => $o['sheet_w'], 'sheet_h' => $o['sheet_h'], 'slots' => $slots];
        if ($sides === 2) {
            $res = self::renderMixed($d, $pages, $sheetDef, $backLay['slots']);
        } else {
            $res = StationeryRenderer::imposed($d['layout'], $sheetDef, array_column($pages, 'items'), StationeryProfiles::company($d['profile']), 'Imposition ' . $d['number']);
        }
        $name = bin2hex(random_bytes(12)) . '.pdf';
        file_put_contents(StationeryDesigns::dir() . '/' . $name, $res['pdf']);
        $jid = (int) Database::instance()->insert('stationery_imposition_jobs', ['design_id' => $designId, 'version_id' => $d['approved_version_id'],
            'params' => json_encode($o, JSON_UNESCAPED_UNICODE), 'per_sheet' => $perSheet, 'sheets' => $sheets * count($copies), 'utilization' => (float) $lay['utilization'],
            'pdf_path' => $name, 'created_by' => Auth::id()]);
        StationeryNumbering::log($designId, 'imposition', $jid, 'imposed', $perSheet . ' poses / feuille ' . $o['sheet'] . ' — ' . ($sheets * count($copies)) . ' feuilles, '
            . $res['pages'] . ' pages, chute ' . round(100 - (float) $lay['utilization'], 1) . ' %');
        return ['id' => $jid, 'pages' => $res['pages'], 'per_sheet' => $perSheet, 'sheets' => $sheets * count($copies), 'utilization' => $lay['utilization'], 'path' => StationeryDesigns::dir() . '/' . $name];
    }

    private static function renderMixed(array $d, array $pages, array $sheetDef, array $backSlots): array
    {
        // Rend chaque page avec les bonnes positions : on passe par une liste de feuilles (positions propres à chaque page)
        $all = [];
        foreach ($pages as $p) {
            $all[] = ['slots' => $p['back'] ? $backSlots : $sheetDef['slots'], 'items' => $p['items']];
        }
        return StationeryRenderer::imposedSheets($d['layout'], (float) $sheetDef['sheet_w'], (float) $sheetDef['sheet_h'], $all, StationeryProfiles::company($d['profile']), 'Imposition ' . $d['number']);
    }

    public static function jobs(int $designId): array
    {
        return Database::instance()->fetchAll('SELECT j.*, u.full_name FROM stationery_imposition_jobs j LEFT JOIN users u ON u.id = j.created_by WHERE j.design_id = ? ORDER BY j.id DESC LIMIT 20', [$designId]);
    }
}
