<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Services\BonDesigner\BonAssets;
use App\Services\BonDesigner\Pdf\Code128;

/**
 * Export SVG (vectoriel) d'une face : format fini + fond perdu, champs résolus, logo et images intégrés (data URI),
 * QR et codes-barres en tracés. Sert aussi de source aux aperçus PNG / JPEG générés dans le navigateur.
 * Le PDF reste le fichier d'impression de référence (polices intégrées, traits de coupe, TrimBox / BleedBox).
 */
final class StationerySvg
{
    private const PT = 0.352778; // 1 pt en mm

    public static function render(array $layout, int $side, array $values, array $company, bool $withBleed = true): string
    {
        $pg = $layout['page'];
        $b = $withBleed ? (float) $pg['bleed'] : 0.0;
        $w = (float) $pg['w'];
        $h = (float) $pg['h'];
        $page = $layout['pages'][$side] ?? $layout['pages'][0];
        $values += ['page' => (string) ($side + 1), 'pages' => (string) count($layout['pages'])];
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="' . self::n($w + 2 * $b) . 'mm" height="' . self::n($h + 2 * $b) . 'mm" '
            . 'viewBox="' . self::n(-$b) . ' ' . self::n(-$b) . ' ' . self::n($w + 2 * $b) . ' ' . self::n($h + 2 * $b) . '">' . "\n"
            . '<rect x="' . self::n(-$b) . '" y="' . self::n(-$b) . '" width="' . self::n($w + 2 * $b) . '" height="' . self::n($h + 2 * $b) . '" fill="' . ($page['bg'] ? self::c($page['bg'], $company) : '#ffffff') . '"/>' . "\n";
        foreach ($page['elements'] as $e) {
            if (!empty($e['hidden'])) {
                continue;
            }
            $s = self::element($e, $values, $company, $layout);
            if ($s === '') {
                continue;
            }
            $rot = (float) ($e['rot'] ?? 0);
            if (abs($rot) > 0.01) {
                $cx = $e['x'] + $e['w'] / 2;
                $cy = $e['y'] + $e['h'] / 2;
                $s = '<g transform="rotate(' . self::n($rot) . ' ' . self::n($cx) . ' ' . self::n($cy) . ')">' . $s . '</g>';
            }
            $out .= $s . "\n";
        }
        return $out . '</svg>';
    }

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') ?: '0';
    }

    private static function x(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function c(?string $c, array $company): string
    {
        return match ($c) {
            null => 'none',
            'brand' => (string) ($company['brand'] ?? '#1f3a93'),
            'brand2' => (string) ($company['brand2'] ?? '#f39c12'),
            default => $c,
        };
    }

    private static function dash(string $d, float $w): string
    {
        return match ($d) {
            'dashed' => ' stroke-dasharray="' . self::n(max(1, $w * 6)) . ' ' . self::n(max(0.8, $w * 4)) . '"',
            'dotted' => ' stroke-dasharray="' . self::n(max(0.2, $w)) . ' ' . self::n(max(0.6, $w * 2.5)) . '" stroke-linecap="round"',
            default => '',
        };
    }

    private static function family(string $f): string
    {
        return match ($f) {
            'serif' => "'DejaVu Serif', 'Noto Naskh Arabic', serif",
            'mono' => "'DejaVu Sans Mono', monospace",
            'sans' => "'DejaVu Sans', 'Noto Sans Arabic', Arial, sans-serif",
            default => "'DejaVu Sans', sans-serif",
        };
    }

    private static function element(array $e, array $values, array $company, array $layout): string
    {
        $p = $e['props'];
        [$x, $y, $w, $h] = [(float) $e['x'], (float) $e['y'], (float) $e['w'], (float) $e['h']];
        $box = 'x="' . self::n($x) . '" y="' . self::n($y) . '" width="' . self::n($w) . '" height="' . self::n($h) . '"';
        switch ($e['type']) {
            case 'rect':
                $sw = (float) $p['stroke_w'];
                return '<rect ' . $box . ' rx="' . self::n((float) $p['radius']) . '" fill="' . self::c($p['fill'], $company) . '" stroke="' . self::c($p['stroke'], $company)
                    . '" stroke-width="' . self::n($sw) . '"' . self::dash((string) $p['dash'], $sw) . '/>';
            case 'ellipse':
                return '<ellipse cx="' . self::n($x + $w / 2) . '" cy="' . self::n($y + $h / 2) . '" rx="' . self::n($w / 2) . '" ry="' . self::n($h / 2) . '" fill="'
                    . self::c($p['fill'], $company) . '" stroke="' . self::c($p['stroke'], $company) . '" stroke-width="' . self::n((float) $p['stroke_w']) . '"/>';
            case 'line':
                $sw = (float) $p['stroke_w'];
                $coords = $p['orient'] === 'v'
                    ? 'x1="' . self::n($x + $w / 2) . '" y1="' . self::n($y) . '" x2="' . self::n($x + $w / 2) . '" y2="' . self::n($y + $h) . '"'
                    : 'x1="' . self::n($x) . '" y1="' . self::n($y + $h / 2) . '" x2="' . self::n($x + $w) . '" y2="' . self::n($y + $h / 2) . '"';
                return '<line ' . $coords . ' stroke="' . self::c($p['stroke'], $company) . '" stroke-width="' . self::n($sw) . '"' . self::dash((string) $p['dash'], $sw) . '/>';
            case 'text':
                $s = '';
                if ($p['bg'] || $p['border']) {
                    $s .= '<rect ' . $box . ' rx="' . self::n((float) $p['radius']) . '" fill="' . self::c($p['bg'], $company) . '" stroke="' . self::c($p['border'], $company)
                        . '" stroke-width="' . self::n($p['border'] ? (float) $p['border_w'] : 0) . '"/>';
                }
                return $s . self::text(StationeryLayout::resolve((string) $p['text'], $values), $x, $y, $w, $h, $p, $company);
            case 'image':
                $src = (string) $p['src'];
                $uri = $src === 'logo' ? ($company['logo_path'] ? self::fileUri((string) $company['logo_path']) : null) : BonAssets::dataUri($src);
                $s = '';
                if ($uri) {
                    $par = $p['fit'] === 'stretch' ? 'none' : (['left' => 'xMin', 'center' => 'xMid', 'right' => 'xMax'][$p['align']] ?? 'xMid') . 'YMid ' . ($p['fit'] === 'cover' ? 'slice' : 'meet');
                    $s .= '<image ' . $box . ' preserveAspectRatio="' . $par . '" xlink:href="' . self::x($uri) . '" href="' . self::x($uri) . '"/>';
                } elseif ($src === 'logo' && ($company['name'] ?? '') !== '') {
                    $s .= self::text((string) $company['name'], $x, $y, $w, $h, ['size' => max(6, min(28, $h / self::PT * 0.35)), 'bold' => true, 'color' => 'brand',
                        'align' => 'center', 'valign' => 'middle', 'font' => 'sans', 'lh' => 1.1, 'dir' => 'auto', 'pad' => 0], $company);
                }
                if ($p['border']) {
                    $s .= '<rect ' . $box . ' rx="' . self::n((float) $p['radius']) . '" fill="none" stroke="' . self::c($p['border'], $company) . '" stroke-width="' . self::n((float) $p['border_w']) . '"/>';
                }
                return $s;
            case 'qrcode':
                $content = StationeryLayout::resolve((string) $p['content'], $values);
                return self::qr($content, $x, $y, $w, $h, self::c($p['color'], $company));
            case 'barcode':
                $content = StationeryLayout::resolve((string) $p['content'], $values);
                return self::barcode($content, $x, $y, $w, $h, self::c($p['color'], $company), (bool) $p['text']);
            case 'table':
                return self::table($p, $x, $y, $w, $h, $company);
        }
        return '';
    }

    private static function fileUri(string $path): ?string
    {
        if (!is_file($path) || filesize($path) > 6 * 1024 * 1024) {
            return null;
        }
        $mime = (string) (getimagesize($path)['mime'] ?? 'image/png');
        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
    }

    /** Texte avec retour à la ligne approché (largeur moyenne des glyphes) ; le navigateur gère la mise en forme arabe. */
    private static function text(string $text, float $x, float $y, float $w, float $h, array $p, array $company): string
    {
        if (trim($text) === '') {
            return '';
        }
        if (!empty($p['upper'])) {
            $text = mb_strtoupper($text);
        }
        $size = (float) $p['size'] * self::PT;
        $pad = (float) ($p['pad'] ?? 0);
        $rtl = ($p['dir'] ?? 'auto') === 'rtl' || (($p['dir'] ?? 'auto') === 'auto' && preg_match('/\p{Arabic}/u', $text) && !preg_match('/^[\s\P{L}]*\p{Latin}/u', $text));
        $avg = $size * (!empty($p['bold']) ? 0.56 : 0.52);
        $maxChars = max(1, (int) floor(($w - 2 * $pad) / $avg));
        $lines = [];
        foreach (preg_split('/\R/u', $text) as $para) {
            $line = '';
            foreach (preg_split('/(\s+)/u', $para) as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if (mb_strlen($try) > $maxChars && $line !== '') {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
        }
        $lh = $size * (float) ($p['lh'] ?? 1.2);
        $total = count($lines) * $lh;
        $ty = match ($p['valign'] ?? 'top') { 'middle' => $y + ($h - $total) / 2, 'bottom' => $y + $h - $total - $pad, default => $y + $pad };
        $align = $p['align'] ?? 'left';
        if ($align === 'start') {
            $align = $rtl ? 'right' : 'left';
        }
        [$anchor, $tx] = match ($align) { 'center' => ['middle', $x + $w / 2], 'right' => ['end', $x + $w - $pad], default => ['start', $x + $pad] };
        // En RTL, text-anchor="start" se place à droite : on inverse pour conserver l'alignement visuel demandé
        if ($rtl && $anchor !== 'middle') {
            $anchor = $anchor === 'start' ? 'end' : 'start';
        }
        $s = '<text font-family="' . self::x(self::family((string) ($p['font'] ?? 'sans'))) . '" font-size="' . self::n($size) . '" fill="' . self::c($p['color'] ?? '#222222', $company) . '"'
            . (!empty($p['bold']) ? ' font-weight="bold"' : '') . (!empty($p['italic']) ? ' font-style="italic"' : '') . ' text-anchor="' . $anchor . '"'
            . ($rtl ? ' direction="rtl" unicode-bidi="embed"' : '') . '>';
        foreach ($lines as $i => $l) {
            $s .= '<tspan x="' . self::n($tx) . '" y="' . self::n($ty + $i * $lh + $size * 0.8) . '">' . self::x($l) . '</tspan>';
        }
        return $s . '</text>';
    }

    private static function qr(string $text, float $x, float $y, float $w, float $h, string $color): string
    {
        if ($text === '') {
            return '';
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
        $d = '';
        foreach ($m as $r => $row) {
            foreach ($row as $c => $on) {
                if ($on) {
                    $d .= 'M' . self::n($ox + $c * $mod) . ' ' . self::n($oy + $r * $mod) . 'h' . self::n($mod) . 'v' . self::n($mod) . 'h-' . self::n($mod) . 'z';
                }
            }
        }
        return '<path fill="' . $color . '" d="' . $d . '"/>';
    }

    private static function barcode(string $text, float $x, float $y, float $w, float $h, string $color, bool $withText): string
    {
        if ($text === '') {
            return '';
        }
        $widths = Code128::widths($text);
        $mod = $w / (array_sum($widths) + 20);
        $textH = $withText ? min(3.6, $h * 0.3) : 0;
        $barH = $h - $textH;
        $cx = $x + 10 * $mod;
        $d = '';
        foreach ($widths as $i => $bw) {
            if ($i % 2 === 0) {
                $d .= 'M' . self::n($cx) . ' ' . self::n($y) . 'h' . self::n($bw * $mod) . 'v' . self::n($barH) . 'h-' . self::n($bw * $mod) . 'z';
            }
            $cx += $bw * $mod;
        }
        $s = '<path fill="' . $color . '" d="' . $d . '"/>';
        if ($withText) {
            $s .= '<text x="' . self::n($x + $w / 2) . '" y="' . self::n($y + $barH + $textH * 0.8) . '" font-family="monospace" font-size="' . self::n($textH * 0.8) . '" text-anchor="middle">' . self::x($text) . '</text>';
        }
        return $s;
    }

    private static function table(array $p, float $x, float $y, float $w, float $h, array $company): string
    {
        $cols = $p['columns'];
        $sumW = array_sum(array_column($cols, 'w')) ?: 1;
        $head = (float) $p['header_h'];
        $rowH = (float) $p['row_h'];
        $rows = (int) $p['rows'];
        $tableH = $head + $rows * $rowH;
        $border = self::c($p['border'], $company);
        $bw = (float) $p['border_w'];
        $s = '<g>';
        if ($p['header_bg']) {
            $s .= '<rect x="' . self::n($x) . '" y="' . self::n($y) . '" width="' . self::n($w) . '" height="' . self::n($head) . '" fill="' . self::c($p['header_bg'], $company) . '"/>';
        }
        if ($p['stripe']) {
            for ($r = 1; $r < $rows; $r += 2) {
                $s .= '<rect x="' . self::n($x) . '" y="' . self::n($y + $head + $r * $rowH) . '" width="' . self::n($w) . '" height="' . self::n($rowH) . '" fill="' . self::c($p['stripe'], $company) . '"/>';
            }
        }
        $cx = $x;
        foreach ($cols as $i => $c) {
            $cw = $w * $c['w'] / $sumW;
            $s .= self::text((string) $c['label'], $cx, $y, $cw, $head, ['size' => $p['size'], 'bold' => true, 'color' => $p['header_color'], 'align' => 'center', 'valign' => 'middle',
                'font' => $p['font'], 'lh' => 1.0, 'dir' => 'auto', 'pad' => 0.5], $company);
            if ($i > 0) {
                $s .= '<line x1="' . self::n($cx) . '" y1="' . self::n($y) . '" x2="' . self::n($cx) . '" y2="' . self::n($y + $tableH) . '" stroke="' . $border . '" stroke-width="' . self::n($bw) . '"/>';
            }
            $cx += $cw;
        }
        for ($r = 0; $r <= $rows; $r++) {
            $ly = $y + $head + $r * $rowH;
            $s .= '<line x1="' . self::n($x) . '" y1="' . self::n($ly) . '" x2="' . self::n($x + $w) . '" y2="' . self::n($ly) . '" stroke="' . $border . '" stroke-width="' . self::n($bw * 0.6) . '"'
                . ($p['row_lines'] === 'dotted' && $r > 0 && $r < $rows ? self::dash('dotted', $bw) : '') . '/>';
        }
        return $s . '<rect x="' . self::n($x) . '" y="' . self::n($y) . '" width="' . self::n($w) . '" height="' . self::n($tableH) . '" fill="none" stroke="' . $border . '" stroke-width="' . self::n($bw) . '"/></g>';
    }
}
