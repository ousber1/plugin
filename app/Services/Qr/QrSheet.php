<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Services\BonDesigner\BonRenderer;
use App\Services\BonDesigner\Pdf\PdfWriter;

/**
 * Planches d'impression : plusieurs QR (ou plusieurs exemplaires d'un QR) sur une feuille, en cases
 * de format étiquette / carte / sticker, avec traits de coupe. Le QR est réduit uniformément pour tenir
 * dans sa case (jamais déformé, jamais agrandi au-delà de sa taille de conception).
 */
final class QrSheet
{
    private const K = 72 / 25.4;

    public const PAPERS = ['A4' => [210, 297], 'A3' => [297, 420], 'SRA3' => [320, 450], 'A5' => [148, 210], 'Letter' => [215.9, 279.4]];

    /** Préréglages de cases (largeur × hauteur mm, marge intérieure). */
    public const PRESETS = [
        'sticker_50' => [50, 50, 3], 'sticker_40' => [40, 40, 2.5], 'sticker_30' => [30, 30, 2], 'label_70x37' => [70, 37, 2],
        'business_card' => [85, 55, 4], 'menu_a6' => [105, 148, 8], 'packaging_25' => [25, 25, 1.5], 'table_tent' => [100, 100, 6],
    ];

    public static function normalize(array $in): array
    {
        $paper = isset(self::PAPERS[$in['paper'] ?? '']) ? $in['paper'] : (($in['paper'] ?? '') === 'custom' ? 'custom' : 'A4');
        [$pw, $ph] = $paper === 'custom'
            ? [max(50.0, min(1000.0, (float) ($in['paper_w'] ?? 210))), max(50.0, min(1500.0, (float) ($in['paper_h'] ?? 297)))]
            : self::PAPERS[$paper];
        $preset = isset(self::PRESETS[$in['preset'] ?? '']) ? $in['preset'] : 'custom';
        [$cw, $ch, $pad] = $preset !== 'custom' ? self::PRESETS[$preset]
            : [max(10.0, min($pw, (float) ($in['cell_w'] ?? 50))), max(10.0, min($ph, (float) ($in['cell_h'] ?? 50))), max(0.0, min(30.0, (float) ($in['cell_pad'] ?? 3)))];
        return ['paper' => $paper, 'pw' => (float) $pw, 'ph' => (float) $ph, 'preset' => $preset, 'cw' => (float) $cw, 'ch' => (float) $ch, 'pad' => (float) $pad,
            'gap' => max(0.0, min(30.0, (float) ($in['gap'] ?? 4))), 'margin' => max(5.0, min(50.0, (float) ($in['margin'] ?? 10))),
            'marks' => !isset($in['marks']) || !empty($in['marks']), 'outline' => !empty($in['outline']), 'label' => !empty($in['label'])];
    }

    /** Grille : colonnes, lignes et origine (centrée). */
    public static function grid(array $o): array
    {
        $cols = (int) max(0, floor(($o['pw'] - 2 * $o['margin'] + $o['gap']) / ($o['cw'] + $o['gap'])));
        $rows = (int) max(0, floor(($o['ph'] - 2 * $o['margin'] + $o['gap']) / ($o['ch'] + $o['gap'])));
        $gw = $cols * $o['cw'] + max(0, $cols - 1) * $o['gap'];
        $gh = $rows * $o['ch'] + max(0, $rows - 1) * $o['gap'];
        return ['cols' => $cols, 'rows' => $rows, 'per_page' => $cols * $rows, 'x0' => ($o['pw'] - $gw) / 2, 'y0' => ($o['ph'] - $gh) / 2];
    }

    /**
     * @param array $items liste de ['qr_id' => int, 'copies' => int]
     * @return array{pdf:string, pages:int, cells:int, warnings:list<string>, grid:array}
     */
    public static function render(array $items, array $opt): array
    {
        $o = self::normalize($opt);
        $grid = self::grid($o);
        if ($grid['per_page'] < 1) {
            throw new \DomainException(t('qr.err.sheet_cell'));
        }
        $cells = [];
        $warnings = [];
        foreach ($items as $it) {
            $q = QrCodes::get((int) $it['qr_id']);
            if (!$q) {
                continue;
            }
            QrCodes::requireReady($q);
            [$g, $logo] = QrCodes::geometry($q);
            $mm = $q['design']['size_mm'] / $g['n'];
            $availW = $o['cw'] - 2 * $o['pad'];
            $availH = $o['ch'] - 2 * $o['pad'] - ($o['label'] ? 4 : 0);
            $scale = min(1.0, $availW / ($g['W'] * $mm), $availH / ($g['H'] * $mm));
            $qrMm = $q['design']['size_mm'] * $scale;
            $min = $g['n'] * QrSettings::num('min_module_mm');
            if ($qrMm < $min) {
                $warnings[] = t('qr.sheet.too_small', ['n' => $q['number'], 'mm' => round($qrMm, 1), 'min' => round($min, 1)]);
            }
            for ($c = 0; $c < max(1, min(5000, (int) ($it['copies'] ?? 1))); $c++) {
                $cells[] = ['g' => $g, 'logo' => $logo, 'mm' => $mm * $scale, 'label' => $q['number'] . ' · ' . $q['name']];
            }
        }
        if (!$cells) {
            throw new \DomainException(t('qr.err.sheet_empty'));
        }
        $pdf = new PdfWriter('Planche QR');
        $pdf->producer = 'HO CREATIVE Smart QR';
        $r = new BonRenderer($pdf);
        $r->setPageHeight($o['ph']);
        $pages = (int) ceil(count($cells) / $grid['per_page']);
        for ($p = 0; $p < $pages; $p++) {
            $s = '';
            $rects = [];
            foreach (array_slice($cells, $p * $grid['per_page'], $grid['per_page']) as $i => $cell) {
                $col = $i % $grid['cols'];
                $row = intdiv($i, $grid['cols']);
                $cx = $grid['x0'] + $col * ($o['cw'] + $o['gap']);
                $cy = $grid['y0'] + $row * ($o['ch'] + $o['gap']);
                $rects[] = [$cx, $cy, $o['cw'], $o['ch']];
                $aw = $cell['g']['W'] * $cell['mm'];
                $ah = $cell['g']['H'] * $cell['mm'];
                $boxH = $o['ch'] - ($o['label'] ? 4 : 0);
                $s .= QrRender::pdfOps($pdf, $r, $cell['g'], $cell['logo'], $cx + ($o['cw'] - $aw) / 2, $cy + ($boxH - $ah) / 2, $cell['mm'], $o['ph']);
                if ($o['label']) {
                    $s .= $r->textBox($cell['label'], $cx + 1, $cy + $o['ch'] - 4.5, $o['cw'] - 2, 4, ['size' => 5.5, 'align' => 'center', 'valign' => 'middle', 'color' => '#555555'], ['company' => []]);
                }
                if ($o['outline']) {
                    $s .= '0.6 0.6 0.6 RG 0.2 w ' . PdfWriter::n($cx * self::K) . ' ' . PdfWriter::n(($o['ph'] - $cy - $o['ch']) * self::K) . ' '
                        . PdfWriter::n($o['cw'] * self::K) . ' ' . PdfWriter::n($o['ch'] * self::K) . " re S\n";
                }
            }
            if ($o['marks'] && $rects) {
                $s .= self::gridMarks($pdf, $rects, $o);
            }
            $pdf->addPage($o['pw'] * self::K, $o['ph'] * self::K, $s);
        }
        return ['pdf' => $pdf->output(), 'pages' => $pages, 'cells' => count($cells), 'warnings' => array_values(array_unique($warnings)), 'grid' => $grid + $o];
    }

    /** Repères de coupe hors de la grille, alignés sur chaque ligne de coupe (jamais par-dessus une case). */
    private static function gridMarks(PdfWriter $pdf, array $rects, array $o): string
    {
        $xs = [];
        $ys = [];
        foreach ($rects as [$x, $y, $w, $h]) {
            $xs[(string) round($x, 3)] = $x;
            $xs[(string) round($x + $w, 3)] = $x + $w;
            $ys[(string) round($y, 3)] = $y;
            $ys[(string) round($y + $h, 3)] = $y + $h;
        }
        $top = min($ys);
        $bottom = max($ys);
        $left = min($xs);
        $right = max($xs);
        $len = max(2.0, min(6.0, $o['margin'] - 3));
        $gap = 1.5;
        $cs = $pdf->spot('All', [1, 1, 1, 1]);
        $n = static fn(float $v): string => PdfWriter::n($v * self::K);
        $Y = static fn(float $v): string => PdfWriter::n(($o['ph'] - $v) * self::K);
        $s = "q /{$cs} CS 1 SCN 0.25 w\n";
        foreach ($xs as $x) {
            $s .= $n($x) . ' ' . $Y($top - $gap) . ' m ' . $n($x) . ' ' . $Y($top - $gap - $len) . " l S\n";
            $s .= $n($x) . ' ' . $Y($bottom + $gap) . ' m ' . $n($x) . ' ' . $Y($bottom + $gap + $len) . " l S\n";
        }
        foreach ($ys as $y) {
            $s .= $n($left - $gap) . ' ' . $Y($y) . ' m ' . $n($left - $gap - $len) . ' ' . $Y($y) . " l S\n";
            $s .= $n($right + $gap) . ' ' . $Y($y) . ' m ' . $n($right + $gap + $len) . ' ' . $Y($y) . " l S\n";
        }
        return $s . "Q\n";
    }
}
