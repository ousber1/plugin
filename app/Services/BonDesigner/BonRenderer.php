<?php
declare(strict_types=1);

namespace App\Services\BonDesigner;

use App\Services\BonDesigner\Pdf\Code128;
use App\Services\BonDesigner\Pdf\PdfWriter;
use App\Services\BonDesigner\Pdf\TextShaper;

/**
 * Dessin d'une page A5 d'un modèle (millimètres, origine en haut à gauche) en flux PDF.
 * Gère : texte (placeholders, arabe, rotation), image, rectangle, ellipse, ligne, icône, champ (texte, nombre,
 * date, case, liste, signature, image, QR, code-barres, client, livraison, paiement, texte libre),
 * tableau de produits (calculs) et code QR / code-barres. Les éléments qui ne dépendent pas du numéro ni des
 * données sont regroupés dans des XObjects partagés : un lot de 1 000 pages reste léger et rapide.
 */
final class BonRenderer
{
    public const W = 148.0;
    public const H = 210.0;
    private const K = 72 / 25.4;
    private const DYNAMIC = '/\{(number|date|sheet|sheets|field\.[a-z0-9_]+|total|total_words|subtotal|series)\}/';

    private array $cache = [];
    private array $warnings = [];
    /** Hauteur (mm) du repère de dessin : A5 pour les bons, format de la carte pour les autres modules. */
    private float $pageH = self::H;

    public function __construct(private PdfWriter $pdf)
    {
    }

    /** Repère de dessin d'une autre hauteur (cartes, tickets…) : origine en haut à gauche, en mm. */
    public function setPageHeight(float $mm): self
    {
        $this->pageH = max(1.0, $mm);
        return $this;
    }

    public static function wPt(): float
    {
        return self::W * self::K;
    }

    public static function hPt(): float
    {
        return self::H * self::K;
    }

    /** Avertissements de mise en page (texte qui déborde, image absente…) relevés au rendu. */
    public function warnings(): array
    {
        return array_values(array_unique($this->warnings));
    }

    /**
     * Ajoute une page au PDF.
     * $ctx : company, number, date, copy, page, pages, sheet, sheets, page_settings, data (null = bon vierge)
     */
    /** Contenu PDF d'une page A5 (points, origine en bas à gauche). */
    public function pageContent(array $tpl, int $pageIndex, array $ctx): string
    {
        $page = $tpl['pages'][$pageIndex] ?? ['elements' => [], 'settings' => []];
        $ctx['page_settings'] = $page;
        $ctx['copy'] = $page['copy'] ?? ($pageIndex === 0 ? 'original' : 'duplicate');
        $ctx['fields'] = $tpl['fields'] ?? [];
        $blank = empty($ctx['data']);
        $out = '';
        $bg = $this->color($page['settings']['bg'] ?? null, $ctx);
        if ($bg) {
            $out .= $bg . ' rg 0 0 ' . PdfWriter::n(self::wPt()) . ' ' . PdfWriter::n(self::hPt()) . " re f\n";
        }
        if (!empty($page['settings']['watermark'])) {
            $out .= $this->watermark($page, $ctx);
        }
        $group = [];
        $groupKey = 0;
        foreach ($this->visibleElements($tpl, $page, $ctx['copy']) as $el) {
            if ($this->isStatic($el, $ctx, $blank)) {
                $group[] = $el;
                continue;
            }
            if ($group) {
                $out .= $this->staticGroup($tpl, $pageIndex, $groupKey++, $group, $ctx, $blank);
                $group = [];
            }
            $out .= $this->element($el, $ctx);
        }
        if ($group) {
            $out .= $this->staticGroup($tpl, $pageIndex, $groupKey, $group, $ctx, $blank);
        }
        return $out;
    }

    private function staticGroup(array $tpl, int $pageIndex, int $g, array $els, array $ctx, bool $blank): string
    {
        if (!$blank) {
            $s = '';
            foreach ($els as $el) {
                $s .= $this->element($el, $ctx);
            }
            return $s;
        }
        $key = spl_object_id($this->pdf) . ':' . ($tpl['_cache'] ?? md5(json_encode($tpl['pages'][$pageIndex] ?? []) . json_encode($tpl['fields'] ?? []))) . ':' . $pageIndex . ':' . $g;
        if (!isset($this->cache[$key])) {
            $s = '';
            foreach ($els as $el) {
                $s .= $this->element($el, $ctx);
            }
            $this->cache[$key] = $this->pdf->form($s, self::wPt(), self::hPt());
        }
        return 'q /' . $this->cache[$key] . " Do Q\n";
    }

    /** Éléments affichés sur cette copie (masqués, réservés à l'autre copie ou champs désactivés exclus). */
    public function visibleElements(array $tpl, array $page, string $copy): array
    {
        $out = [];
        foreach ($page['elements'] ?? [] as $el) {
            if (!empty($el['hidden'])) {
                continue;
            }
            $show = $el['show_on'] ?? 'both';
            if ($el['type'] === 'field') {
                $def = $tpl['fields'][$el['props']['key'] ?? ''] ?? null;
                if (!$def || isset($def['visible']) && !$def['visible']) {
                    continue;
                }
                $show = ($def['show_on'] ?? 'both') !== 'both' ? $def['show_on'] : $show;
            }
            if ($show !== 'both' && $show !== $copy) {
                continue;
            }
            $out[] = $el;
        }
        return $out;
    }

    private function isStatic(array $el, array $ctx, bool $blank): bool
    {
        if (!$blank) {
            return false;
        }
        $p = $el['props'] ?? [];
        return match ($el['type']) {
            'text' => !preg_match(self::DYNAMIC, (string) ($p['text'] ?? '')),
            'qrcode', 'barcode' => !preg_match(self::DYNAMIC, (string) ($p['content'] ?? '{number}')),
            'field' => !in_array($ctx['fields'][$p['key'] ?? '']['type'] ?? '', ['qrcode', 'barcode'], true)
                || !preg_match(self::DYNAMIC, (string) ($ctx['fields'][$p['key'] ?? '']['content'] ?? '{number}')),
            default => true,
        };
    }

    // ------------------------------------------------------------------ Outils

    private static function x(float $mm): string
    {
        return PdfWriter::n($mm * self::K);
    }

    private function y(float $mm): string
    {
        return PdfWriter::n(($this->pageH - $mm) * self::K);
    }

    /** Couleur (#rrggbb ou jeton brand / brand2 / accent) → "r g b" ou null. */
    public function color(?string $c, array $ctx): ?string
    {
        if ($c === null || $c === '' || $c === 'none' || $c === 'transparent') {
            return null;
        }
        $c = match ($c) {
            'brand' => $ctx['company']['brand'] ?? '#1f3a93',
            'brand2' => $ctx['company']['brand2'] ?? '#f39c12',
            'accent' => $ctx['page_settings']['accent'] ?? 'brand',
            default => $c,
        };
        if ($c === 'brand' || $c === 'brand2') {
            $c = $c === 'brand' ? ($ctx['company']['brand'] ?? '#1f3a93') : ($ctx['company']['brand2'] ?? '#f39c12');
        }
        if (!preg_match('/^#?([0-9a-f]{6}|[0-9a-f]{3})$/i', (string) $c, $m)) {
            return null;
        }
        $h = $m[1];
        if (strlen($h) === 3) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        return PdfWriter::n(hexdec(substr($h, 0, 2)) / 255) . ' ' . PdfWriter::n(hexdec(substr($h, 2, 2)) / 255) . ' ' . PdfWriter::n(hexdec(substr($h, 4, 2)) / 255);
    }

    private function dash(string $d, float $w): string
    {
        return match ($d) {
            'dashed' => '[' . PdfWriter::n(max(1.5, $w * 4)) . ' ' . PdfWriter::n(max(1.2, $w * 3)) . '] 0 d ',
            'dotted' => '[' . PdfWriter::n(max(0.4, $w)) . ' ' . PdfWriter::n(max(1.2, $w * 2.5)) . '] 0 d 1 J ',
            default => '[] 0 d ',
        };
    }

    /** Rectangle (arrondi possible) : remplissage et / ou contour. */
    private function rect(float $x, float $y, float $w, float $h, ?string $fill, ?string $stroke, float $sw = 0.3, float $r = 0, string $dash = 'solid'): string
    {
        if (!$fill && !$stroke) {
            return '';
        }
        $s = "q\n";
        if ($fill) {
            $s .= $fill . " rg\n";
        }
        if ($stroke) {
            $s .= $stroke . ' RG ' . PdfWriter::n($sw * self::K) . ' w ' . $this->dash($dash, $sw * self::K) . "\n";
        }
        $r = min($r, $w / 2, $h / 2);
        if ($r > 0.05) {
            $k = 0.5523;
            $x1 = $x;
            $x2 = $x + $w;
            $y1 = $y;
            $y2 = $y + $h;
            $s .= self::x($x1 + $r) . ' ' . $this->y($y1) . " m\n"
                . self::x($x2 - $r) . ' ' . $this->y($y1) . " l\n"
                . self::x($x2 - $r + $r * $k) . ' ' . $this->y($y1) . ' ' . self::x($x2) . ' ' . $this->y($y1 + $r - $r * $k) . ' ' . self::x($x2) . ' ' . $this->y($y1 + $r) . " c\n"
                . self::x($x2) . ' ' . $this->y($y2 - $r) . " l\n"
                . self::x($x2) . ' ' . $this->y($y2 - $r + $r * $k) . ' ' . self::x($x2 - $r + $r * $k) . ' ' . $this->y($y2) . ' ' . self::x($x2 - $r) . ' ' . $this->y($y2) . " c\n"
                . self::x($x1 + $r) . ' ' . $this->y($y2) . " l\n"
                . self::x($x1 + $r - $r * $k) . ' ' . $this->y($y2) . ' ' . self::x($x1) . ' ' . $this->y($y2 - $r + $r * $k) . ' ' . self::x($x1) . ' ' . $this->y($y2 - $r) . " c\n"
                . self::x($x1) . ' ' . $this->y($y1 + $r) . " l\n"
                . self::x($x1) . ' ' . $this->y($y1 + $r - $r * $k) . ' ' . self::x($x1 + $r - $r * $k) . ' ' . $this->y($y1) . ' ' . self::x($x1 + $r) . ' ' . $this->y($y1) . " c\nh\n";
        } else {
            $s .= self::x($x) . ' ' . $this->y($y + $h) . ' ' . PdfWriter::n($w * self::K) . ' ' . PdfWriter::n($h * self::K) . " re\n";
        }
        $s .= ($fill && $stroke ? 'B' : ($fill ? 'f' : 'S')) . "\nQ\n";
        return $s;
    }

    private function line(float $x1, float $y1, float $x2, float $y2, ?string $stroke, float $sw = 0.3, string $dash = 'solid'): string
    {
        if (!$stroke || $sw <= 0) {
            return '';
        }
        return "q\n" . $stroke . ' RG ' . PdfWriter::n($sw * self::K) . ' w ' . $this->dash($dash, $sw * self::K) . "\n"
            . self::x($x1) . ' ' . $this->y($y1) . ' m ' . self::x($x2) . ' ' . $this->y($y2) . " l S\nQ\n";
    }

    // ------------------------------------------------------------------ Texte

    private function fontKey(string $family, bool $bold, bool $italic): string
    {
        if (str_starts_with($family, 'cf_') && $this->pdf->hasFont($family)) {
            return $family;
        }
        return match ($family) {
            'serif' => $bold ? 'serif-bold' : 'serif',
            'mono' => 'mono',
            default => 'sans' . ($bold && $italic ? '-bolditalic' : ($bold ? '-bold' : ($italic ? '-italic' : ''))),
        };
    }

    /** Glyphes d'une suite de [code, source] avec police de secours (arabe absent des polices italiques / serif). */
    private function runs(array $items, string $key, bool $bold): array
    {
        $primary = $this->pdf->fontObject($key);
        $fbKey = $bold ? 'sans-bold' : 'sans';
        $fallback = $this->pdf->fontObject($fbKey);
        $runs = [];
        foreach ($items as [$cp, $src]) {
            if ($primary->has($cp) || !$fallback->has($cp)) {
                $k = $key;
                $gid = $primary->glyph($cp);
                $w = $primary->width($gid);
            } else {
                $k = $fbKey;
                $gid = $fallback->glyph($cp);
                $w = $fallback->width($gid);
            }
            $last = count($runs) - 1;
            if ($last >= 0 && $runs[$last]['font'] === $k) {
                $runs[$last]['glyphs'][] = [$gid, $src];
                $runs[$last]['w'] += $w;
            } else {
                $runs[] = ['font' => $k, 'glyphs' => [[$gid, $src]], 'w' => $w];
            }
        }
        return $runs;
    }

    private function measure(string $s, string $key, bool $bold, float $size): float
    {
        $w = 0.0;
        foreach ($this->runs(TextShaper::shape($s), $key, $bold) as $r) {
            $w += $r['w'];
        }
        return $w * $size / 1000;
    }

    /** Découpe en lignes (ordre logique) selon la largeur en points. */
    public function wrap(string $text, string $key, bool $bold, float $size, float $maxW): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [''] as $para) {
            if ($maxW <= 0) {
                $lines[] = $para;
                continue;
            }
            $words = preg_split('/( +)/u', $para, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
            $cur = '';
            foreach ($words as $w) {
                $try = $cur . $w;
                if ($cur === '' || trim($w) === '' || $this->measure(rtrim($try), $key, $bold, $size) <= $maxW + 0.01) {
                    if ($cur === '' && trim($w) === '') {
                        continue;
                    }
                    // Mot plus long que la ligne : coupe par caractères
                    if ($cur === '' && $this->measure($w, $key, $bold, $size) > $maxW) {
                        $chunk = '';
                        foreach (preg_split('//u', $w, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
                            if ($chunk !== '' && $this->measure($chunk . $ch, $key, $bold, $size) > $maxW) {
                                $lines[] = $chunk;
                                $chunk = '';
                            }
                            $chunk .= $ch;
                        }
                        $cur = $chunk;
                        continue;
                    }
                    $cur = $try;
                    continue;
                }
                $lines[] = rtrim($cur);
                $cur = ltrim($w);
            }
            $lines[] = rtrim($cur);
        }
        return $lines;
    }

    /**
     * Bloc de texte dans une boîte (mm). Retourne le flux ; $overflow vaut true si le texte dépasse la hauteur.
     */
    public function textBox(string $text, float $x, float $y, float $w, float $h, array $st, array $ctx, ?bool &$overflow = null, int $rot = 0): string
    {
        $size = max(3.0, (float) ($st['size'] ?? 9));
        $bold = !empty($st['bold']);
        $italic = !empty($st['italic']);
        $key = $this->fontKey((string) ($st['font'] ?? 'sans'), $bold, $italic);
        $color = $this->color($st['color'] ?? '#222222', $ctx) ?? '0 0 0';
        $lh = max(0.8, (float) ($st['lh'] ?? 1.2));
        $pad = max(0.0, (float) ($st['pad'] ?? 0));
        if (!empty($st['upper'])) {
            $text = mb_strtoupper($text, 'UTF-8');
        }
        $font = $this->pdf->fontObject($key);
        $boxW = ($rot === 90 || $rot === 270) ? $h : $w;
        $boxH = ($rot === 90 || $rot === 270) ? $w : $h;
        $innerW = max(1.0, $boxW - 2 * $pad) * self::K;
        $lines = $this->wrap($text, $key, $bold, $size, $innerW);
        // Ajustement : une seule ligne demandée, on réduit le corps jusqu'à 60 %
        if (!empty($st['fit']) && count($lines) > 1) {
            $min = $size * 0.6;
            while ($size > $min && count($lines) > 1) {
                $size = max($min, $size - 0.25);
                $lines = $this->wrap($text, $key, $bold, $size, $innerW);
            }
        }
        $lineH = $size * $lh;
        $total = count($lines) * $lineH;
        $innerH = max(0.0, $boxH - 2 * $pad) * self::K;
        $overflow = $total > $innerH + 0.5;
        $valign = $st['valign'] ?? 'top';
        $top = $pad * self::K + match ($valign) {
            'middle' => max(0, ($innerH - $total) / 2),
            'bottom' => max(0, $innerH - $total),
            default => 0,
        };
        $asc = $font->ascent;
        $desc = -$font->descent;
        $dirSetting = $st['dir'] ?? 'auto';
        $align = $st['align'] ?? 'left';
        $out = "q\n";
        // Repère local : origine en haut à gauche de la boîte (non tournée), y vers le bas
        $ox = $x * self::K;
        $oy = ($this->pageH - $y) * self::K;
        $out .= $color . " rg\n";
        foreach ($lines as $i => $ln) {
            if ($ln === '') {
                continue;
            }
            $base = $dirSetting === 'auto' ? TextShaper::direction($ln) : $dirSetting;
            $vis = TextShaper::visual(TextShaper::shape($ln), $base);
            $runs = $this->runs($vis, $key, $bold);
            $lw = array_sum(array_column($runs, 'w')) * $size / 1000;
            $u = $pad * self::K + match ($align) {
                'center' => ($innerW - $lw) / 2,
                'right' => $innerW - $lw,
                'start' => $base === 'rtl' ? $innerW - $lw : 0,
                default => 0,
            };
            $v = $top + $i * $lineH + ($lineH - ($asc + $desc) * $size) / 2 + $asc * $size;
            foreach ($runs as $r) {
                // Point (u, v) du repère local → page
                [$px, $py] = $this->local($rot, $ox, $oy, $w * self::K, $h * self::K, $u, $v);
                [$ta, $tb, $tc, $td] = match ($rot) {
                    90 => [0, 1, -1, 0],
                    270 => [0, -1, 1, 0],
                    180 => [-1, 0, 0, -1],
                    default => [1, 0, 0, 1],
                };
                $out .= 'BT /' . $this->pdf->fontName($r['font']) . ' ' . PdfWriter::n($size) . ' Tf ' . $ta . ' ' . $tb . ' ' . $tc . ' ' . $td . ' '
                    . PdfWriter::n($px) . ' ' . PdfWriter::n($py) . ' Tm ' . $this->pdf->encode($r['font'], $r['glyphs']) . " Tj ET\n";
                $u += $r['w'] * $size / 1000;
            }
        }
        return $out . "Q\n";
    }

    /**
     * Repère local d'une boîte (u vers la droite du texte, v vers le bas du texte, en points) → page.
     * Rotation 90 : le texte se lit de bas en haut ; 270 : de haut en bas.
     */
    private function local(int $rot, float $ox, float $oy, float $wPt, float $hPt, float $u, float $v): array
    {
        return match ($rot) {
            90 => [$ox + $v, $oy - $hPt + $u],
            270 => [$ox + $wPt - $v, $oy - $u],
            180 => [$ox + $wPt - $u, $oy - $hPt + $v],
            default => [$ox + $u, $oy - $v],
        };
    }

    // ------------------------------------------------------------------ Placeholders

    public function resolve(string $text, array $ctx): string
    {
        if (!str_contains($text, '{')) {
            return $text;
        }
        $c = $ctx['company'] ?? [];
        $p = $ctx['page_settings'] ?? [];
        $data = $ctx['data'] ?? [];
        $tot = $this->totals($ctx, null);
        return (string) preg_replace_callback('/\{([a-z0-9_.]+)\}/i', function ($m) use ($c, $p, $ctx, $data, $tot) {
            $k = strtolower($m[1]);
            if (str_starts_with($k, 'company.')) {
                return (string) ($c[substr($k, 8)] ?? '');
            }
            if (str_starts_with($k, 'field.')) {
                $fk = substr($k, 6);
                $v = $data['fields'][$fk] ?? ($ctx['fields'][$fk]['default'] ?? '');
                return is_array($v) ? implode(', ', $v) : (string) $v;
            }
            return match ($k) {
                'number' => (string) ($ctx['number'] ?? ''),
                'series' => (string) ($ctx['series'] ?? ''),
                'copy_label' => (string) ($p['label'] ?? ''),
                'copy_label_ar' => (string) ($p['label_ar'] ?? ''),
                'footer' => (string) ($p['footer'] ?? ''),
                'page' => (string) ($ctx['page'] ?? 1),
                'pages' => (string) ($ctx['pages'] ?? 2),
                'sheet' => (string) ($ctx['sheet'] ?? 1),
                'sheets' => (string) ($ctx['sheets'] ?? 2),
                'date' => (string) ($ctx['date'] ?? date('d/m/Y')),
                'doc_title' => (string) ($ctx['title'] ?? ''),
                'total' => $tot ? self::money($tot['total']) : '',
                'subtotal' => $tot ? self::money($tot['subtotal']) : '',
                'total_words' => $tot && $tot['total'] > 0 && function_exists('amount_in_words') ? amount_in_words($tot['total']) : '',
                default => $m[0],
            };
        }, $text);
    }

    public static function money(float $v): string
    {
        return number_format($v, 2, ',', ' ');
    }

    // ------------------------------------------------------------------ Éléments

    public function element(array $el, array $ctx): string
    {
        $x = (float) $el['x'];
        $y = (float) $el['y'];
        $w = max(0.1, (float) $el['w']);
        $h = max(0.1, (float) $el['h']);
        $p = $el['props'] ?? [];
        $name = $el['name'] ?? $el['type'];
        switch ($el['type']) {
            case 'text':
                $s = $this->rect($x, $y, $w, $h, $this->color($p['bg'] ?? null, $ctx), $this->color($p['border'] ?? null, $ctx), (float) ($p['border_w'] ?? 0.3), (float) ($p['radius'] ?? 0));
                $s .= $this->textBox($this->resolve((string) ($p['text'] ?? ''), $ctx), $x, $y, $w, $h, $p, $ctx, $ov, (int) ($p['rot'] ?? 0));
                if ($ov) {
                    $this->warnings[] = 'overflow:' . ($el['id'] ?? $name);
                }
                return $s;
            case 'rect':
                return $this->rect($x, $y, $w, $h, $this->color($p['fill'] ?? null, $ctx), $this->color($p['stroke'] ?? null, $ctx), (float) ($p['stroke_w'] ?? 0.3), (float) ($p['radius'] ?? 0), (string) ($p['dash'] ?? 'solid'));
            case 'ellipse':
                return $this->ellipse($x, $y, $w, $h, $this->color($p['fill'] ?? null, $ctx), $this->color($p['stroke'] ?? null, $ctx), (float) ($p['stroke_w'] ?? 0.3));
            case 'line':
                $sw = (float) ($p['stroke_w'] ?? 0.3);
                $st = $this->color($p['stroke'] ?? '#333333', $ctx);
                return ($p['orient'] ?? 'h') === 'v'
                    ? $this->line($x + $w / 2, $y, $x + $w / 2, $y + $h, $st, $sw, (string) ($p['dash'] ?? 'solid'))
                    : $this->line($x, $y + $h / 2, $x + $w, $y + $h / 2, $st, $sw, (string) ($p['dash'] ?? 'solid'));
            case 'icon':
                $size = min($h, $w) * self::K * 0.85;
                return $this->textBox((string) ($p['glyph'] ?? '★'), $x, $y, $w, $h, ['size' => $size, 'color' => $p['color'] ?? 'accent', 'align' => 'center', 'valign' => 'middle', 'lh' => 1.0], $ctx);
            case 'image':
                return $this->image($p, $x, $y, $w, $h, $ctx, $el['id'] ?? $name);
            case 'qrcode':
                return $this->qr($this->resolve((string) ($p['content'] ?? '{number}'), $ctx), $x, $y, $w, $h, $this->color($p['color'] ?? '#000000', $ctx));
            case 'barcode':
                return $this->barcode($this->resolve((string) ($p['content'] ?? '{number}'), $ctx), $x, $y, $w, $h, $this->color($p['color'] ?? '#000000', $ctx), !isset($p['text']) || $p['text'], $ctx);
            case 'table':
                return $this->table($p, $x, $y, $w, $h, $ctx);
            case 'field':
                return $this->field($el, $ctx);
        }
        return '';
    }

    private function ellipse(float $x, float $y, float $w, float $h, ?string $fill, ?string $stroke, float $sw): string
    {
        if (!$fill && !$stroke) {
            return '';
        }
        $k = 0.5523;
        $cx = $x + $w / 2;
        $cy = $y + $h / 2;
        $rx = $w / 2;
        $ry = $h / 2;
        $s = "q\n" . ($fill ? $fill . " rg\n" : '') . ($stroke ? $stroke . ' RG ' . PdfWriter::n($sw * self::K) . " w\n" : '');
        $s .= self::x($cx + $rx) . ' ' . $this->y($cy) . " m\n"
            . self::x($cx + $rx) . ' ' . $this->y($cy + $ry * $k) . ' ' . self::x($cx + $rx * $k) . ' ' . $this->y($cy + $ry) . ' ' . self::x($cx) . ' ' . $this->y($cy + $ry) . " c\n"
            . self::x($cx - $rx * $k) . ' ' . $this->y($cy + $ry) . ' ' . self::x($cx - $rx) . ' ' . $this->y($cy + $ry * $k) . ' ' . self::x($cx - $rx) . ' ' . $this->y($cy) . " c\n"
            . self::x($cx - $rx) . ' ' . $this->y($cy - $ry * $k) . ' ' . self::x($cx - $rx * $k) . ' ' . $this->y($cy - $ry) . ' ' . self::x($cx) . ' ' . $this->y($cy - $ry) . " c\n"
            . self::x($cx + $rx * $k) . ' ' . $this->y($cy - $ry) . ' ' . self::x($cx + $rx) . ' ' . $this->y($cy - $ry * $k) . ' ' . self::x($cx + $rx) . ' ' . $this->y($cy) . " c\n";
        return $s . ($fill && $stroke ? 'B' : ($fill ? 'f' : 'S')) . "\nQ\n";
    }

    private function image(array $p, float $x, float $y, float $w, float $h, array $ctx, string $id): string
    {
        $src = (string) ($p['src'] ?? 'logo');
        $path = $src === 'logo' ? ($ctx['company']['logo_path'] ?? null) : BonAssets::path($src);
        $border = $this->rect($x, $y, $w, $h, null, $this->color($p['border'] ?? null, $ctx), (float) ($p['border_w'] ?? 0.3), (float) ($p['radius'] ?? 0));
        $img = $path ? $this->pdf->image($path) : null;
        if (!$img) {
            if ($src === 'logo') {
                // Pas de logo : nom de l'entreprise à la place
                return $border . $this->textBox((string) ($ctx['company']['name'] ?? ''), $x, $y, $w, $h, ['size' => min(16, $h * 1.6), 'bold' => true, 'color' => 'brand', 'align' => 'center', 'valign' => 'middle', 'lh' => 1.05], $ctx);
            }
            $this->warnings[] = 'image:' . $id;
            return $border . $this->rect($x, $y, $w, $h, null, '0.7 0.7 0.7', 0.2, 0, 'dashed');
        }
        [$name, $pw, $ph] = $img;
        $fit = $p['fit'] ?? 'contain';
        $dw = $w;
        $dh = $h;
        $dx = $x;
        $dy = $y;
        if ($fit !== 'stretch') {
            $ratio = $pw / max(1, $ph);
            if ($fit === 'contain' ? ($w / $h > $ratio) : ($w / $h < $ratio)) {
                $dw = $h * $ratio;
            } else {
                $dh = $w / $ratio;
            }
            $halign = $p['align'] ?? 'center';
            $dx = $x + match ($halign) {
                'left' => 0,
                'right' => $w - $dw,
                default => ($w - $dw) / 2,
            };
            $dy = $y + ($h - $dh) / 2;
        }
        $dpi = $pw / max(0.1, $dw / 25.4);
        if ($dpi < 150) {
            $this->warnings[] = 'lowres:' . $id . ':' . (int) $dpi;
        }
        $s = "q\n";
        if ($fit === 'cover') {
            $s .= self::x($x) . ' ' . $this->y($y + $h) . ' ' . PdfWriter::n($w * self::K) . ' ' . PdfWriter::n($h * self::K) . " re W n\n";
        }
        $s .= PdfWriter::n($dw * self::K) . ' 0 0 ' . PdfWriter::n($dh * self::K) . ' ' . self::x($dx) . ' ' . $this->y($dy + $dh) . ' cm /' . $name . " Do\nQ\n";
        return $s . $border;
    }

    private function qr(string $text, float $x, float $y, float $w, float $h, ?string $color): string
    {
        if ($text === '') {
            return '';
        }
        if (!class_exists(\chillerlan\QRCode\QRCode::class)) {
            require_once BASE_PATH . '/vendor/autoload.php';
        }
        try {
            $opt = new \chillerlan\QRCode\QROptions(['eccLevel' => \chillerlan\QRCode\Common\EccLevel::M, 'addQuietzone' => false]);
            $m = (new \chillerlan\QRCode\QRCode($opt))->addByteSegment($text)->getQRMatrix()->getMatrix(true);
        } catch (\Throwable) {
            return '';
        }
        $n = count($m);
        $side = min($w, $h);
        $mod = $side / $n;
        $ox = $x + ($w - $side) / 2;
        $oy = $y + ($h - $side) / 2;
        $s = "q\n" . ($color ?? '0 0 0') . " rg\n";
        foreach ($m as $r => $row) {
            $c = 0;
            while ($c < $n) {
                if (!$row[$c]) {
                    $c++;
                    continue;
                }
                $start = $c;
                while ($c < $n && $row[$c]) {
                    $c++;
                }
                $s .= self::x($ox + $start * $mod) . ' ' . $this->y($oy + ($r + 1) * $mod) . ' ' . PdfWriter::n(($c - $start) * $mod * self::K) . ' ' . PdfWriter::n($mod * self::K + 0.01) . " re\n";
            }
        }
        return $s . "f\nQ\n";
    }

    private function barcode(string $text, float $x, float $y, float $w, float $h, ?string $color, bool $withText, array $ctx): string
    {
        if ($text === '') {
            return '';
        }
        $widths = Code128::widths($text);
        $modules = array_sum($widths) + 20;
        $mod = $w / $modules;
        $textH = $withText ? min(3.6, $h * 0.3) : 0;
        $barH = $h - $textH;
        $s = "q\n" . ($color ?? '0 0 0') . " rg\n";
        $cx = $x + 10 * $mod;
        foreach ($widths as $i => $bw) {
            if ($i % 2 === 0) {
                $s .= self::x($cx) . ' ' . $this->y($y + $barH) . ' ' . PdfWriter::n($bw * $mod * self::K) . ' ' . PdfWriter::n($barH * self::K) . " re\n";
            }
            $cx += $bw * $mod;
        }
        $s .= "f\nQ\n";
        if ($withText) {
            $s .= $this->textBox($text, $x, $y + $barH, $w, $textH, ['size' => max(4, $textH * self::K * 0.8), 'align' => 'center', 'valign' => 'middle', 'lh' => 1.0, 'font' => 'mono', 'color' => '#000000'], $ctx);
        }
        return $s;
    }

    private function watermark(array $page, array $ctx): string
    {
        $text = (string) ($page['settings']['watermark_text'] ?? (($page['copy'] ?? 'original') === 'original' ? 'ORIGINAL' : 'DUPLICATA'));
        $color = $this->color($page['settings']['watermark_color'] ?? '#eef0f4', $ctx) ?? '0.93 0.94 0.96';
        $size = 54;
        $key = 'sans-bold';
        $runs = $this->runs(TextShaper::visual(TextShaper::shape($text), TextShaper::direction($text)), $key, true);
        $tw = array_sum(array_column($runs, 'w')) * $size / 1000;
        $ang = deg2rad(55);
        $cos = cos($ang);
        $sin = sin($ang);
        $cx = self::wPt() / 2 - ($tw / 2) * $cos + ($size * 0.35) * $sin;
        $cy = self::hPt() / 2 - ($tw / 2) * $sin - ($size * 0.35) * $cos;
        $s = "q\n" . $color . " rg\n";
        foreach ($runs as $r) {
            $s .= 'BT /' . $this->pdf->fontName($r['font']) . ' ' . $size . ' Tf ' . PdfWriter::n($cos) . ' ' . PdfWriter::n($sin) . ' ' . PdfWriter::n(-$sin) . ' ' . PdfWriter::n($cos) . ' '
                . PdfWriter::n($cx) . ' ' . PdfWriter::n($cy) . ' Tm ' . $this->pdf->encode($r['font'], $r['glyphs']) . " Tj ET\n";
            $cx += $r['w'] * $size / 1000 * $cos;
            $cy += $r['w'] * $size / 1000 * $sin;
        }
        return $s . "Q\n";
    }

    // ------------------------------------------------------------------ Champs

    private function field(array $el, array $ctx): string
    {
        $p = $el['props'] ?? [];
        $def = $ctx['fields'][$p['key'] ?? ''] ?? null;
        if (!$def) {
            return '';
        }
        $x = (float) $el['x'];
        $y = (float) $el['y'];
        $w = (float) $el['w'];
        $h = (float) $el['h'];
        $type = $def['type'] ?? 'text';
        $data = $ctx['data'] ?? null;
        $value = $data['fields'][$def['key']] ?? null;
        $blank = !$data;
        if ($blank || $value === null || $value === '') {
            $value = $def['default'] ?? '';
        }
        // « Arrêté à la somme de » : montant en lettres calculé depuis les articles si non saisi
        if (!$blank && $value === '' && ($def['key'] ?? '') === 'total_words') {
            $value = $this->resolve('{total_words}', $ctx);
        }
        $labelSt = ['size' => (float) ($p['label_size'] ?? 7.5), 'bold' => !empty($p['label_bold']) || !isset($p['label_bold']), 'color' => $p['label_color'] ?? '#333333', 'font' => $p['font'] ?? 'sans', 'lh' => 1.1];
        $valSt = ['size' => (float) ($p['value_size'] ?? 9), 'color' => $p['color'] ?? '#000000', 'font' => $p['font'] ?? 'sans', 'lh' => 1.15];
        $lineColor = $this->color($p['line_color'] ?? '#9aa0a6', $ctx);
        $style = (string) ($p['style'] ?? 'line');
        $label = (string) ($def['label'] ?? '');
        $rtl = $label !== '' && TextShaper::direction($label) === 'rtl';

        if (in_array($type, ['customer', 'shipping', 'payment'], true)) {
            return $this->infoBlock($def, $p, $x, $y, $w, $h, $ctx, $labelSt, $valSt, $lineColor);
        }
        if ($type === 'qrcode') {
            return $this->qr($this->resolve((string) ($def['content'] ?? '{number}'), $ctx), $x, $y, $w, $h, $this->color($p['color'] ?? '#000000', $ctx));
        }
        if ($type === 'barcode') {
            return $this->barcode($this->resolve((string) ($def['content'] ?? '{number}'), $ctx), $x, $y, $w, $h, $this->color($p['color'] ?? '#000000', $ctx), true, $ctx);
        }
        if ($type === 'signature' || $type === 'image') {
            $s = $this->rect($x, $y, $w, $h, $this->color($p['bg'] ?? null, $ctx), $lineColor, 0.25, (float) ($p['radius'] ?? 1.2), $type === 'image' ? 'dashed' : (string) ($p['dash'] ?? 'solid'));
            return $s . $this->textBox($label, $x + 1.2, $y + 0.8, $w - 2.4, min($h, 5), $labelSt + ['align' => $rtl ? 'right' : 'left'], $ctx);
        }
        if ($type === 'checkbox') {
            $box = min(3.6, $h);
            $bx = $rtl ? $x + $w - $box : $x;
            $by = $y + ($h - $box) / 2;
            $s = $this->rect($bx, $by, $box, $box, null, $this->color($p['color'] ?? '#333333', $ctx), 0.3, 0.4);
            if (!$blank && $value && $value !== '0') {
                $s .= $this->check($bx, $by, $box, $ctx);
            }
            return $s . $this->textBox($label, $rtl ? $x : $x + $box + 1.5, $y, $w - $box - 1.5, $h, $labelSt + ['valign' => 'middle', 'bold' => false, 'size' => $valSt['size'], 'align' => $rtl ? 'right' : 'left'], $ctx);
        }
        if ($type === 'free_text') {
            $text = (string) ($value !== '' ? $value : '');
            $s = $style === 'box' ? $this->rect($x, $y, $w, $h, null, $lineColor, 0.25, 1) : '';
            $pad = $style === 'box' ? 1.5 : 0;
            if ($label !== '' && ($p['label_pos'] ?? 'top') !== 'none') {
                $s .= $this->textBox($label, $x + $pad, $y + $pad * 0.6, $w - 2 * $pad, 4.2, $labelSt + ['align' => $rtl ? 'right' : 'left'], $ctx);
                $y += 4.2 + $pad * 0.6;
                $h -= 4.2 + $pad * 0.6;
            }
            return $s . $this->textBox($text, $x + $pad, $y, $w - 2 * $pad, $h - $pad, $valSt + ['size' => (float) ($p['value_size'] ?? 7.5), 'align' => TextShaper::direction($text) === 'rtl' ? 'right' : 'left'], $ctx);
        }

        // Champs à ligne(s) : texte, nombre, date, liste
        $s = '';
        $labelPos = (string) ($p['label_pos'] ?? 'left');
        $vx = $x;
        $vw = $w;
        $vy = $y;
        $vh = $h;
        if ($label !== '' && $labelPos === 'top') {
            $lh = min($h * 0.45, (float) $labelSt['size'] * 0.3528 * 1.35);
            $s .= $this->textBox($label, $x, $y, $w, $lh, $labelSt + ['align' => $rtl ? 'right' : 'left'], $ctx);
            $vy = $y + $lh;
            $vh = $h - $lh;
        }
        $lines = max(1, (int) ($p['lines'] ?? 1));
        $rowH = $vh / $lines;
        if ($label !== '' && $labelPos === 'left') {
            $lw = min($w * 0.6, $this->measure($label, $this->fontKey((string) $labelSt['font'], (bool) $labelSt['bold'], false), (bool) $labelSt['bold'], (float) $labelSt['size']) / self::K + 1.4);
            $s .= $this->textBox($label, $rtl ? $x + $w - $lw : $x, $vy, $lw, $rowH, $labelSt + ['valign' => 'bottom', 'align' => $rtl ? 'right' : 'left', 'pad' => 0], $ctx);
            if ($rtl) {
                $vw = $w - $lw;
            } else {
                $vx = $x + $lw;
                $vw = $w - $lw;
            }
        }
        // Repères
        if ($type === 'dropdown' && $blank) {
            return $s . $this->options($def, $vx, $vy, $vw, $vh, $valSt, $ctx, null);
        }
        if ($style === 'box') {
            $s .= $this->rect($vx, $vy + 0.3, $vw, $vh - 0.6, $this->color($p['bg'] ?? null, $ctx), $lineColor, 0.25, (float) ($p['radius'] ?? 0.8));
        } elseif ($style !== 'none') {
            for ($i = 0; $i < $lines; $i++) {
                $ly = $vy + ($i + 1) * $rowH - 0.4;
                $lx = $i === 0 ? $vx : ($labelPos === 'left' ? $x : $vx);
                $lwid = $i === 0 ? $vw : ($labelPos === 'left' ? $w : $vw);
                $s .= $this->line($lx, $ly, $lx + $lwid, $ly, $lineColor, 0.2, $style === 'dotted' ? 'dotted' : 'solid');
            }
            if ($type === 'date' && ($blank || $value === '')) {
                $s .= $this->textBox('/        /', $vx, $vy, $vw * 0.55, $rowH, ['size' => $valSt['size'], 'color' => '#9aa0a6', 'align' => 'center', 'valign' => 'bottom', 'lh' => 1.25], $ctx);
            }
        }
        // Valeur
        $val = is_array($value) ? implode(', ', $value) : (string) $value;
        if ($type === 'date' && $val !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $val, $d)) {
            $val = $d[3] . '/' . $d[2] . '/' . $d[1];
        }
        if ($type === 'number' && $val !== '' && is_numeric($val) && !empty($def['decimals'])) {
            $val = self::money((float) $val);
        }
        if ($type === 'dropdown' && !$blank && $val !== '' && ($p['show_options'] ?? false)) {
            return $s . $this->options($def, $vx, $vy, $vw, $vh, $valSt, $ctx, $val);
        }
        if ($val !== '') {
            $vdir = TextShaper::direction($val);
            $pad = $style === 'box' ? 1.2 : 0.8;
            $s .= $this->textBox($val, $vx + $pad, $vy, $vw - 2 * $pad, $vh - 0.6, $valSt + ['valign' => $lines === 1 ? 'bottom' : 'top', 'fit' => $lines === 1, 'align' => $vdir === 'rtl' ? 'right' : 'left', 'lh' => $lines > 1 ? $rowH * self::K / max(1, $valSt['size']) : 1.15], $ctx);
        }
        return $s;
    }

    /** Liste de choix imprimée : ☐ option ☐ option… (la valeur choisie est cochée). */
    private function options(array $def, float $x, float $y, float $w, float $h, array $st, array $ctx, ?string $chosen): string
    {
        $opts = array_values(array_filter(array_map('strval', (array) ($def['options'] ?? [])), static fn($o) => $o !== ''));
        $size = (float) $st['size'];
        $box = min(3.2, $h * 0.8);
        $cx = $x + 0.5;
        $s = '';
        $rowH = $h;
        $cy = $y;
        foreach ($opts as $o) {
            $tw = $this->measure($o, 'sans', false, $size) / self::K;
            if ($cx + $box + 1 + $tw > $x + $w && $cx > $x + 1) {
                $cx = $x + 0.5;
                $cy += $size * 0.3528 * 1.6;
            }
            $by = $cy + ($rowH - $box) / 2;
            if ($h > 8) {
                $by = $cy + 0.6;
            }
            $s .= $this->rect($cx, $by, $box, $box, null, '0.25 0.25 0.25', 0.25, 0.3);
            if ($chosen !== null && $chosen === $o) {
                $s .= $this->check($cx, $by, $box, $ctx);
            }
            $s .= $this->textBox($o, $cx + $box + 0.9, $by - 0.6, $tw + 1, $box + 1.2, ['size' => $size, 'valign' => 'middle', 'lh' => 1.0, 'color' => $st['color']], $ctx);
            $cx += $box + 0.9 + $tw + 3.5;
        }
        return $s;
    }

    private function check(float $x, float $y, float $s, array $ctx): string
    {
        return "q\n0 0 0 RG " . PdfWriter::n(0.35 * self::K) . " w 1 J 1 j\n"
            . self::x($x + $s * 0.2) . ' ' . $this->y($y + $s * 0.55) . ' m ' . self::x($x + $s * 0.42) . ' ' . $this->y($y + $s * 0.78) . ' l '
            . self::x($x + $s * 0.82) . ' ' . $this->y($y + $s * 0.22) . " l S\nQ\n";
    }

    /** Bloc client / livraison / paiement : titre + lignes « Libellé : ______ ». */
    private function infoBlock(array $def, array $p, float $x, float $y, float $w, float $h, array $ctx, array $labelSt, array $valSt, ?string $lineColor): string
    {
        $data = $ctx['data'] ?? null;
        $group = $data[$def['type']] ?? [];
        $title = (string) ($def['label'] ?? '');
        $rows = array_values(array_filter((array) ($def['lines'] ?? []), static fn($l) => is_array($l) && ($l['label'] ?? '') !== ''));
        $s = '';
        $radius = (float) ($p['radius'] ?? 1.5);
        $border = $this->color($p['border'] ?? '#c5cad3', $ctx);
        $s .= $this->rect($x, $y, $w, $h, $this->color($p['bg'] ?? null, $ctx), $border, 0.25, $radius);
        $th = 0;
        if ($title !== '') {
            $th = 5.2;
            $tbg = $this->color($p['title_bg'] ?? 'accent', $ctx);
            if ($tbg) {
                // Bande de titre arrondie en haut seulement
                $s .= $this->rect($x, $y, $w, $th, $tbg, null, 0, $radius) . $this->rect($x, $y + $th / 2, $w, $th / 2, $tbg, null);
            }
            $s .= $this->textBox($title, $x + 2, $y, $w - 4, $th, ['size' => 7.8, 'bold' => true, 'color' => $p['title_color'] ?? '#ffffff', 'valign' => 'middle', 'align' => TextShaper::direction($title) === 'rtl' ? 'right' : 'left', 'lh' => 1.0, 'font' => $p['font'] ?? 'sans'], $ctx);
        }
        $n = max(1, count($rows));
        $rh = ($h - $th - 1.2) / $n;
        foreach ($rows as $i => $r) {
            $ry = $y + $th + 0.4 + $i * $rh;
            $lbl = (string) $r['label'];
            $rtl = TextShaper::direction($lbl) === 'rtl';
            $lw = min($w * 0.5, $this->measure($lbl, 'sans-bold', true, (float) $labelSt['size']) / self::K + 1.5);
            $s .= $this->textBox($lbl, $rtl ? $x + $w - 2 - $lw : $x + 2, $ry, $lw, $rh, $labelSt + ['valign' => 'bottom', 'lh' => 1.05, 'align' => $rtl ? 'right' : 'left'], $ctx);
            $lx1 = $rtl ? $x + 2 : $x + 2 + $lw;
            $lx2 = $rtl ? $x + $w - 2 - $lw : $x + $w - 2;
            $s .= $this->line($lx1, $ry + $rh - 0.5, $lx2, $ry + $rh - 0.5, $lineColor, 0.18, (string) ($p['line_style'] ?? 'dotted') === 'solid' ? 'solid' : 'dotted');
            $v = $group[$r['key'] ?? ''] ?? '';
            if ($v !== '' && $v !== null) {
                $v = (string) $v;
                $s .= $this->textBox($v, $lx1 + 0.8, $ry, $lx2 - $lx1 - 1.6, $rh - 0.5, $valSt + ['valign' => 'bottom', 'lh' => 1.05, 'fit' => true, 'size' => min((float) $valSt['size'], 8.5), 'align' => TextShaper::direction($v) === 'rtl' ? 'right' : 'left'], $ctx);
            }
        }
        return $s;
    }

    // ------------------------------------------------------------------ Tableau

    public static function tableHeight(array $p): float
    {
        $rows = max(1, (int) ($p['rows'] ?? 10));
        $rowH = max(3.0, (float) ($p['row_h'] ?? 6));
        $head = max(3.0, (float) ($p['header_h'] ?? 7));
        $tot = count(array_filter(self::totalKeys($p)));
        return $head + $rows * $rowH + ($tot ? 1.2 + $tot * max(4.5, $rowH * 0.85) : 0);
    }

    private static function totalKeys(array $p): array
    {
        $t = $p['totals'] ?? [];
        return ['subtotal' => !empty($t['subtotal']), 'discount' => !empty($t['discount']), 'tax' => !empty($t['tax']), 'total' => !empty($t['total']), 'deposit' => !empty($t['deposit']), 'balance' => !empty($t['balance'])];
    }

    /** Totaux calculés depuis les lignes saisies (null pour un bon vierge). */
    public function totals(array $ctx, ?array $p): ?array
    {
        $data = $ctx['data'] ?? null;
        if (!$data || empty($data['items'])) {
            return $data && isset($data['total']) ? ['subtotal' => (float) $data['total'], 'discount' => 0, 'tax' => 0, 'total' => (float) $data['total'], 'deposit' => (float) ($data['deposit'] ?? 0), 'balance' => (float) $data['total'] - (float) ($data['deposit'] ?? 0)] : null;
        }
        $sub = 0.0;
        foreach ($data['items'] as $it) {
            $sub += round((float) ($it['qty'] ?? 0) * (float) ($it['unit_price'] ?? 0), 2);
        }
        $disc = min($sub, max(0.0, (float) ($data['discount'] ?? 0)));
        $rate = isset($data['tax_rate']) ? (float) $data['tax_rate'] : (float) ($p['totals']['tax_rate'] ?? 0);
        $taxBase = $sub - $disc;
        $tax = round($taxBase * $rate / 100, 2);
        $total = round($taxBase + $tax, 2);
        $dep = max(0.0, (float) ($data['deposit'] ?? 0));
        return ['subtotal' => $sub, 'discount' => $disc, 'tax' => $tax, 'tax_rate' => $rate, 'total' => $total, 'deposit' => $dep, 'balance' => round($total - $dep, 2)];
    }

    private function table(array $p, float $x, float $y, float $w, float $h, array $ctx): string
    {
        $cols = array_values(array_filter((array) ($p['columns'] ?? []), static fn($c) => is_array($c)));
        if (!$cols) {
            return '';
        }
        $sumW = array_sum(array_map(static fn($c) => max(1.0, (float) ($c['w'] ?? 10)), $cols)) ?: 1;
        $rows = max(1, (int) ($p['rows'] ?? 10));
        $rowH = max(3.0, (float) ($p['row_h'] ?? 6));
        $headH = max(3.0, (float) ($p['header_h'] ?? 7));
        $size = (float) ($p['size'] ?? 8);
        $border = $this->color($p['border'] ?? '#8a9099', $ctx) ?? '0.55 0.57 0.6';
        $bw = (float) ($p['border_w'] ?? 0.25);
        $hbg = $this->color($p['header_bg'] ?? 'accent', $ctx);
        $hcol = $p['header_color'] ?? '#ffffff';
        $stripe = $this->color($p['stripe'] ?? null, $ctx);
        $font = $p['font'] ?? 'sans';
        $items = $ctx['data']['items'] ?? [];
        $auto = !isset($p['auto_calc']) || $p['auto_calc'];
        $tableH = $headH + $rows * $rowH;
        $s = '';
        // Fonds
        if ($hbg) {
            $s .= $this->rect($x, $y, $w, $headH, $hbg, null);
        }
        if ($stripe) {
            for ($r = 1; $r < $rows; $r += 2) {
                $s .= $this->rect($x, $y + $headH + $r * $rowH, $w, $rowH, $stripe, null);
            }
        }
        // Colonnes
        $cx = $x;
        $xs = [];
        foreach ($cols as $i => $c) {
            $cw = $w * max(1.0, (float) ($c['w'] ?? 10)) / $sumW;
            $xs[] = [$cx, $cw];
            $lbl = (string) ($c['label'] ?? '');
            $s .= $this->textBox($lbl, $cx + 0.8, $y, $cw - 1.6, $headH, ['size' => (float) ($p['header_size'] ?? $size), 'bold' => true, 'color' => $hcol, 'align' => 'center', 'valign' => 'middle', 'lh' => 1.0, 'font' => $font], $ctx);
            $cx += $cw;
        }
        // Lignes et cellules
        $s .= $this->rect($x, $y, $w, $tableH, null, $border, $bw, (float) ($p['radius'] ?? 0));
        $s .= $this->line($x, $y + $headH, $x + $w, $y + $headH, $border, $bw);
        for ($r = 1; $r < $rows; $r++) {
            $s .= $this->line($x, $y + $headH + $r * $rowH, $x + $w, $y + $headH + $r * $rowH, $border, $bw * 0.6, ($p['row_lines'] ?? 'solid') === 'dotted' ? 'dotted' : 'solid');
        }
        foreach ($xs as $i => [$cx0]) {
            if ($i > 0) {
                $s .= $this->line($cx0, $y, $cx0, $y + $tableH, $border, $bw * 0.8);
            }
        }
        // Données
        foreach (array_slice($items, 0, $rows) as $r => $it) {
            $ry = $y + $headH + $r * $rowH;
            foreach ($cols as $i => $c) {
                [$cx0, $cw] = $xs[$i];
                $type = (string) ($c['type'] ?? 'text');
                $v = match ($type) {
                    'total' => $auto ? self::money(round((float) ($it['qty'] ?? 0) * (float) ($it['unit_price'] ?? 0), 2)) : (string) ($it['total'] ?? ''),
                    'price' => ($it['unit_price'] ?? '') === '' ? '' : self::money((float) $it['unit_price']),
                    'qty' => ($it['qty'] ?? '') === '' ? '' : rtrim(rtrim(number_format((float) $it['qty'], 3, ',', ' '), '0'), ','),
                    'designation' => (string) ($it['designation'] ?? ''),
                    'code' => (string) ($it['code'] ?? ''),
                    'index' => (string) ($r + 1),
                    default => (string) ($it[$c['key'] ?? ''] ?? ''),
                };
                $align = $c['align'] ?? (in_array($type, ['qty', 'price', 'total'], true) ? 'right' : ($type === 'index' ? 'center' : 'left'));
                if ($align === 'left' && TextShaper::direction($v) === 'rtl') {
                    $align = 'right';
                }
                $s .= $this->textBox($v, $cx0 + 1, $ry, $cw - 2, $rowH, ['size' => $size, 'fit' => true, 'align' => $align, 'valign' => 'middle', 'lh' => 1.0, 'color' => '#111111', 'font' => $font], $ctx);
            }
        }
        if (count($items) > $rows) {
            $this->warnings[] = 'rows:' . count($items) . '>' . $rows;
        }
        // Totaux
        $keys = array_keys(array_filter(self::totalKeys($p)));
        if ($keys) {
            $tot = $auto ? $this->totals($ctx, $p) : null;
            $labels = ($p['labels'] ?? []) + ['subtotal' => 'Total HT', 'discount' => 'Remise', 'tax' => 'TVA', 'total' => 'Total TTC', 'deposit' => 'Acompte', 'balance' => 'Reste à payer'];
            $tw = min($w, max(30.0, (float) ($p['totals_w'] ?? 52)));
            $th = max(4.5, $rowH * 0.85);
            $tx = $x + $w - $tw;
            $lblW = $tw * 0.55;
            $ty = $y + $tableH + 1.2;
            $currency = (string) ($p['currency'] ?? 'DH');
            foreach ($keys as $i => $k) {
                $isTotal = $k === 'total' || $k === 'balance';
                $fill = $isTotal ? $this->color($p['total_bg'] ?? 'accent', $ctx) : null;
                $s .= $this->rect($tx, $ty, $tw, $th, $fill, $border, $bw);
                $s .= $this->line($tx + $lblW, $ty, $tx + $lblW, $ty + $th, $border, $bw * 0.8);
                $lbl = (string) $labels[$k];
                if ($k === 'tax') {
                    $rate = $tot['tax_rate'] ?? ($p['totals']['tax_rate'] ?? null);
                    if ($rate !== null && $rate !== '' && (float) $rate > 0) {
                        $lbl .= ' ' . rtrim(rtrim(number_format((float) $rate, 2, ',', ''), '0'), ',') . ' %';
                    }
                }
                $tc = $isTotal && $fill ? ($p['total_color'] ?? '#ffffff') : '#111111';
                $s .= $this->textBox($lbl, $tx + 1, $ty, $lblW - 2, $th, ['size' => $size, 'bold' => true, 'color' => $tc, 'valign' => 'middle', 'align' => 'left', 'lh' => 1.0, 'font' => $font], $ctx);
                $val = $tot !== null ? self::money((float) ($tot[$k] ?? 0)) . ' ' . $currency : '';
                $s .= $this->textBox($val, $tx + $lblW + 1, $ty, $tw - $lblW - 2, $th, ['size' => $size, 'bold' => $isTotal, 'color' => $tc, 'valign' => 'middle', 'align' => 'right', 'lh' => 1.0, 'font' => $font], $ctx);
                $ty += $th;
            }
        }
        return $s;
    }
}
