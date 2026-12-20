<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Services\BonDesigner\BonRenderer;
use App\Services\BonDesigner\Pdf\PdfWriter;

/**
 * PDF d'impression d'un document de papeterie, au format exact :
 * - page = format fini + fond perdu + marge technique (traits de coupe, repères) ; TrimBox et BleedBox renseignées ;
 * - polices incorporées (DejaVu + polices client), arabe façonné et bidirectionnel (moteur du Bon Designer) ;
 * - ordre des pages : pour chaque numéro → chaque exemplaire (NCR) → recto puis verso, au même repère (alignement R/V) ;
 * - rotation libre des éléments, champs {{…}} remplacés, numérotation de pages.
 * Les couleurs sont décrites en RVB : la conversion CMJN est faite par le RIP de l'imprimante (non garantie ici).
 */
final class StationeryRenderer
{
    private const K = 72 / 25.4;
    public const SLUG = 10.0;

    private PdfWriter $pdf;
    private BonRenderer $r;
    private array $warnings = [];

    public function __construct(string $title)
    {
        $this->pdf = new PdfWriter($title);
        $this->pdf->producer = 'HO CREATIVE Smart Stationery';
        foreach (StationeryFonts::all() as $f) {
            $this->pdf->registerFont('cf_' . $f['id'], StationeryFonts::path($f));
        }
        $this->r = new BonRenderer($this->pdf);
    }

    private static function n(float $v): string
    {
        return PdfWriter::n($v);
    }

    /**
     * @param array $opt company, values, records (list of ['number' => string]), copies (list of ['label','label_ar','color','print_number']),
     *                   marks (bool), proof (?string : légende de BAT dans la marge), sides (null = toutes, [0] = recto seul)
     * @return array{pdf:string, pages:int, warnings:list<string>, page_w:float, page_h:float, trim_w:float, trim_h:float}
     */
    public static function document(array $layout, array $opt): array
    {
        $self = new self((string) ($opt['title'] ?? 'Document'));
        $pg = $layout['page'];
        $w = (float) $pg['w'];
        $h = (float) $pg['h'];
        $b = (float) $pg['bleed'];
        $marks = $opt['marks'] ?? !empty($pg['crop_marks']);
        $slug = $marks ? self::SLUG : 0.0;
        $off = $slug + $b;
        $PW = $w + 2 * $off;
        $PH = $h + 2 * $off;
        $self->r->setPageHeight($PH);
        $records = $opt['records'] ?? [['number' => '']];
        $copies = $opt['copies'] ?? [['label' => '', 'label_ar' => '', 'color' => '#ffffff', 'print_number' => true]];
        $sideList = $opt['sides'] ?? array_keys($layout['pages']);
        $pagesPerDoc = count($sideList);
        $boxes = ['trim' => [$off * self::K, $off * self::K, ($off + $w) * self::K, ($off + $h) * self::K],
            'bleed' => [$slug * self::K, $slug * self::K, ($slug + $w + 2 * $b) * self::K, ($slug + $h + 2 * $b) * self::K]];
        foreach ($records as $rec) {
            foreach ($copies as $ci => $copy) {
                foreach ($sideList as $si => $side) {
                    $values = ($opt['values'] ?? []) + [];
                    $num = !isset($copy['print_number']) || $copy['print_number'] ? (string) ($rec['number'] ?? '') : '';
                    $values['document_number'] = $num;
                    $values['page'] = (string) ($si + 1);
                    $values['pages'] = (string) $pagesPerDoc;
                    $values['copy_label'] = (string) ($copy['label'] ?? '');
                    $values['copy_label_ar'] = (string) ($copy['label_ar'] ?? '');
                    $values['date'] ??= date('d/m/Y');
                    $values['barcode'] = StationeryLayout::resolve((string) ($layout['barcode_content'] ?? '{{document_number}}'), $values);
                    $values['qr_code'] = StationeryLayout::resolve((string) ($layout['qr_content'] ?? ''), $values);
                    $content = $self->page($layout, (int) $side, $values, $opt['company'] ?? [], $off, $w, $h, $b, $slug,
                        !empty($opt['proof']) ? (string) ($copy['color'] ?? '#ffffff') : null);
                    if ($marks) {
                        $content .= $self->marks($w, $h, $b, $slug, $PH);
                        $caption = trim(($opt['proof'] ?? '') . ' ' . ($copy['label'] ?? '') . ($pagesPerDoc > 1 ? ' — ' . ($layout['pages'][$side]['name'] ?? '') : '')
                            . ($num !== '' ? ' — N° ' . $num : ''));
                        if ($caption !== '') {
                            $content .= $self->r->textBox($caption, $slug, 1.5, $w + 2 * $b, $slug - 3, ['size' => 6.5, 'color' => '#555555', 'align' => 'left', 'valign' => 'middle'], ['company' => []]);
                        }
                    }
                    $self->pdf->addPage($PW * self::K, $PH * self::K, $content, $boxes);
                }
            }
        }
        $self->warnings = array_values(array_unique(array_merge($self->warnings, $self->r->warnings())));
        return ['pdf' => $self->pdf->output(), 'pages' => $self->pdf->pageCount(), 'warnings' => $self->warnings,
            'page_w' => $PW, 'page_h' => $PH, 'trim_w' => $w, 'trim_h' => $h];
    }

    /** Contenu d'une face. $paper : teinte du papier simulée sur un BAT (jamais imprimée en production). */
    public function page(array $layout, int $side, array $values, array $company, float $off, float $w, float $h, float $b, float $slug, ?string $paper): string
    {
        $p = $layout['pages'][$side] ?? ['elements' => [], 'bg' => null];
        $ctx = ['company' => $company, 'data' => null, 'number' => $values['document_number'] ?? '', 'date' => $values['date'] ?? date('d/m/Y'),
            'page' => (int) ($values['page'] ?? 1), 'pages' => (int) ($values['pages'] ?? 1), 'page_settings' => []];
        $s = '';
        $PH = $h + 2 * $off;
        if ($paper && strtolower($paper) !== '#ffffff' && ($c = $this->r->color($paper, $ctx))) {
            $s .= $c . ' rg ' . self::n($slug * self::K) . ' ' . self::n($slug * self::K) . ' ' . self::n(($w + 2 * $b) * self::K) . ' ' . self::n(($h + 2 * $b) * self::K) . " re f\n";
        }
        if ($p['bg'] && ($c = $this->r->color($p['bg'], $ctx))) {
            // Le fond couvre le fond perdu
            $s .= $c . ' rg ' . self::n($slug * self::K) . ' ' . self::n($slug * self::K) . ' ' . self::n(($w + 2 * $b) * self::K) . ' ' . self::n(($h + 2 * $b) * self::K) . " re f\n";
        }
        foreach ($p['elements'] as $el) {
            if (!empty($el['hidden'])) {
                continue;
            }
            $s .= $this->element($el, $values, $ctx, $off, $PH);
        }
        if (!empty($layout['page']['page_numbers']) && (int) ($values['pages'] ?? 1) > 1) {
            $s .= $this->r->textBox($values['page'] . ' / ' . $values['pages'], $off, $off + $h - max(4.0, (float) $layout['page']['safe']), $w, 4,
                ['size' => 7, 'align' => 'center', 'valign' => 'middle', 'color' => '#555555'], $ctx);
        }
        return $s;
    }

    private function element(array $el, array $values, array $ctx, float $off, float $PH): string
    {
        $e = $el;
        $e['x'] = (float) $el['x'] + $off;
        $e['y'] = (float) $el['y'] + $off;
        $p = $e['props'];
        if ($e['type'] === 'text') {
            $p['text'] = StationeryLayout::resolve((string) $p['text'], $values);
            $p['rot'] = 0;
        } elseif ($e['type'] === 'qrcode' || $e['type'] === 'barcode') {
            $p['content'] = StationeryLayout::resolve((string) $p['content'], $values);
        }
        $e['props'] = $p;
        $body = $this->r->element($e, $ctx);
        $rot = fmod((float) ($el['rot'] ?? 0), 360.0);
        if ($body === '' || abs($rot) < 0.01) {
            return $body;
        }
        $t = deg2rad($rot);
        [$a, $bb, $c, $d] = [cos($t), -sin($t), sin($t), cos($t)];
        $cx = ($e['x'] + $e['w'] / 2) * self::K;
        $cy = ($PH - ($e['y'] + $e['h'] / 2)) * self::K;
        $ex = $cx - $a * $cx - $c * $cy;
        $fy = $cy - $bb * $cx - $d * $cy;
        return 'q ' . self::n($a) . ' ' . self::n($bb) . ' ' . self::n($c) . ' ' . self::n($d) . ' ' . self::n($ex) . ' ' . self::n($fy) . " cm\n" . $body . "Q\n";
    }

    /** Traits de coupe (hors fond perdu) et repères de repérage au milieu des marges, en couleur de repérage. */
    private function marks(float $w, float $h, float $b, float $slug, float $PH): string
    {
        $cs = $this->pdf->spot('All', [1, 1, 1, 1]);
        $X = static fn(float $v): string => self::n($v * self::K);
        $Y = static fn(float $v): string => self::n(($PH - $v) * self::K);
        $o = $slug + $b;
        $gap = $b + 1.0;
        $len = max(3.0, $slug - $b - 2.0);
        $s = 'q /' . $cs . ' CS 1 SCN ' . self::n(0.25) . " w [] 0 d\n";
        foreach ([$o, $o + $w] as $x) {
            foreach ([[$o - $gap, $o - $gap - $len], [$o + $h + $gap, $o + $h + $gap + $len]] as [$y1, $y2]) {
                $s .= $X($x) . ' ' . $Y($y1) . ' m ' . $X($x) . ' ' . $Y($y2) . " l S\n";
            }
        }
        foreach ([$o, $o + $h] as $y) {
            foreach ([[$o - $gap, $o - $gap - $len], [$o + $w + $gap, $o + $w + $gap + $len]] as [$x1, $x2]) {
                $s .= $X($x1) . ' ' . $Y($y) . ' m ' . $X($x2) . ' ' . $Y($y) . " l S\n";
            }
        }
        // Repères (cercle + croix) au milieu de chaque marge
        $r = 2.0;
        $k = 0.5523 * $r;
        $pts = [[$o + $w / 2, $slug / 2], [$o + $w / 2, $PH - $slug / 2], [$slug / 2, $o + $h / 2], [$o + $w + $b + $slug / 2, $o + $h / 2]];
        foreach ($pts as [$x, $y]) {
            $s .= $X($x + $r) . ' ' . $Y($y) . ' m ' . $X($x + $r) . ' ' . $Y($y - $k) . ' ' . $X($x + $k) . ' ' . $Y($y - $r) . ' ' . $X($x) . ' ' . $Y($y - $r) . ' c '
                . $X($x - $k) . ' ' . $Y($y - $r) . ' ' . $X($x - $r) . ' ' . $Y($y - $k) . ' ' . $X($x - $r) . ' ' . $Y($y) . ' c '
                . $X($x - $r) . ' ' . $Y($y + $k) . ' ' . $X($x - $k) . ' ' . $Y($y + $r) . ' ' . $X($x) . ' ' . $Y($y + $r) . ' c '
                . $X($x + $k) . ' ' . $Y($y + $r) . ' ' . $X($x + $r) . ' ' . $Y($y + $k) . ' ' . $X($x + $r) . ' ' . $Y($y) . " c S\n"
                . $X($x - 3) . ' ' . $Y($y) . ' m ' . $X($x + 3) . ' ' . $Y($y) . " l S\n" . $X($x) . ' ' . $Y($y - 3) . ' m ' . $X($x) . ' ' . $Y($y + 3) . " l S\n";
        }
        return $s . "Q\n";
    }

    /**
     * Feuille imposée : $slots (SheetLayout) reçoivent les documents dans l'ordre, chacun avec son numéro.
     * Rotation à 90° gérée ; traits de coupe autour de chaque pose.
     * @param list<array{values:array, side:int, copy:array}> $items une entrée par pose (null = pose vide)
     */
    public static function imposed(array $layout, array $sheet, array $pagesItems, array $company, string $title): array
    {
        $all = array_map(static fn($items) => ['slots' => $sheet['slots'], 'items' => $items], $pagesItems);
        return self::imposedSheets($layout, (float) $sheet['sheet_w'], (float) $sheet['sheet_h'], $all, $company, $title);
    }

    /**
     * Feuilles imposées : chaque feuille a ses positions (le verso utilise les positions miroir) et ses poses.
     * @param list<array{slots:array, items:array<int,array{values:array, side:int}>}> $sheets
     */
    public static function imposedSheets(array $layout, float $sw, float $sh, array $sheets, array $company, string $title): array
    {
        $self = new self($title);
        $w = (float) $layout['page']['w'];
        $h = (float) $layout['page']['h'];
        $b = (float) $layout['page']['bleed'];
        $self->r->setPageHeight($h + 2 * $b);
        foreach ($sheets as $sheet) {
            $s = '';
            foreach ($sheet['slots'] as $i => $slot) {
                $it = $sheet['items'][$i] ?? null;
                if (!$it) {
                    continue;
                }
                $body = $self->page($layout, (int) $it['side'], $it['values'], $company, $b, $w, $h, $b, 0.0, null);
                $ox = ((float) $slot['x'] - $b) * self::K;
                $clipW = ($w + 2 * $b) * self::K;
                $clipH = ($h + 2 * $b) * self::K;
                if ((int) ($slot['rot'] ?? 0) === 90) {
                    // Pose tournée : la largeur du document suit la hauteur de la case
                    $oy = ($sh - ((float) $slot['y'] - $b) - ($w + 2 * $b)) * self::K;
                    $s .= 'q 0 1 -1 0 ' . self::n($ox + $clipH) . ' ' . self::n($oy) . " cm\n";
                } else {
                    $oy = ($sh - ((float) $slot['y'] - $b) - ($h + 2 * $b)) * self::K;
                    $s .= 'q 1 0 0 1 ' . self::n($ox) . ' ' . self::n($oy) . " cm\n";
                }
                $s .= '0 0 ' . self::n($clipW) . ' ' . self::n($clipH) . " re W n\n" . $body . "Q\n";
            }
            $s .= $self->sheetMarks($sheet['slots'], $b, $sh);
            $self->pdf->addPage($sw * self::K, $sh * self::K, $s);
        }
        return ['pdf' => $self->pdf->output(), 'pages' => $self->pdf->pageCount(), 'warnings' => array_values(array_unique($self->r->warnings()))];
    }

    private function sheetMarks(array $slots, float $b, float $sh): string
    {
        $cs = $this->pdf->spot('All', [1, 1, 1, 1]);
        $s = 'q /' . $cs . ' CS 1 SCN ' . self::n(0.2) . " w\n";
        $X = static fn(float $v): string => self::n($v * self::K);
        $Y = static fn(float $v): string => self::n(($sh - $v) * self::K);
        foreach ($slots as $sl) {
            $x0 = (float) $sl['x'];
            $y0 = (float) $sl['y'];
            $x1 = $x0 + (float) $sl['w'];
            $y1 = $y0 + (float) $sl['h'];
            $g = $b + 0.5;
            $l = 2.5;
            foreach ([[$x0, $y0, -1, -1], [$x1, $y0, 1, -1], [$x0, $y1, -1, 1], [$x1, $y1, 1, 1]] as [$x, $y, $dx, $dy]) {
                $s .= $X($x + $dx * $g) . ' ' . $Y($y) . ' m ' . $X($x + $dx * ($g + $l)) . ' ' . $Y($y) . " l S\n";
                $s .= $X($x) . ' ' . $Y($y + $dy * $g) . ' m ' . $X($x) . ' ' . $Y($y + $dy * ($g + $l)) . " l S\n";
            }
        }
        return $s . "Q\n";
    }
}
