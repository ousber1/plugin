<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Services\BonDesigner\BonRenderer;
use App\Services\BonDesigner\Pdf\PdfWriter;
use App\Services\BonDesigner\Pdf\TextShaper;

/**
 * Sorties d'un QR stylé à partir de la géométrie de QrEngine :
 *  - svg()  : vectoriel, dimensions physiques en mm ;
 *  - png()  : GD, modules alignés sur la grille de pixels, sur-échantillonnage pour les formes arrondies ;
 *  - pdf()  : vectoriel (PdfWriter), avec traits de coupe facultatifs ;
 *  - pdfOps() : flux PDF réutilisable pour placer un QR sur une planche ou dans un document.
 * Le rapport largeur/hauteur des modules n'est jamais modifié.
 */
final class QrRender
{
    private const K = 72 / 25.4;
    private const FONT_DIR = '/assets/fonts/bon/';

    // ------------------------------------------------------------------ SVG

    public static function svg(array $g, ?string $logoPath, float $moduleMm, bool $standalone = true): string
    {
        $f = static fn(float $v): string => rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') ?: '0';
        $W = $g['W'];
        $H = $g['H'];
        $out = '';
        if ($standalone) {
            $out .= '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        }
        $out .= '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 ' . $f($W) . ' ' . $f($H) . '"'
            . ($standalone ? ' width="' . $f($W * $moduleMm) . 'mm" height="' . $f($H * $moduleMm) . 'mm"' : '') . ' shape-rendering="geometricPrecision">' . "\n";
        foreach ($g['shapes'] as $sh) {
            $d = '';
            foreach ($sh['sub'] as $sub) {
                $d .= self::svgPath($sub, $f);
            }
            if (!empty($sh['hole'])) {
                $d .= self::svgPath($sh['hole'], $f);
            }
            $out .= '<path fill="' . $sh['fill'] . '"' . (!empty($sh['hole']) ? ' fill-rule="evenodd"' : '') . ' d="' . $d . '"/>' . "\n";
        }
        if ($g['logo'] && $logoPath && is_file($logoPath)) {
            $lg = $g['logo'];
            if ($lg['bg'] !== '') {
                $out .= '<path fill="' . $lg['bg'] . '" d="' . self::svgPath(self::plate($lg), $f) . '"/>' . "\n";
            }
            $mime = (string) (getimagesize($logoPath)['mime'] ?? 'image/png');
            [$x, $y, $w, $h] = $lg['box'];
            $out .= '<image x="' . $f($x) . '" y="' . $f($y) . '" width="' . $f($w) . '" height="' . $f($h) . '" preserveAspectRatio="xMidYMid meet" href="data:'
                . $mime . ';base64,' . base64_encode((string) file_get_contents($logoPath)) . '"/>' . "\n";
        }
        foreach ($g['texts'] as $t) {
            $rtl = TextShaper::hasRtl($t['text']);
            $out .= '<text x="' . $f($t['x']) . '" y="' . $f($t['y']) . '" font-family="DejaVu Sans, Arial, sans-serif" font-size="' . $f($t['size']) . '"'
                . ($t['bold'] ? ' font-weight="bold"' : '') . ' fill="' . $t['color'] . '" text-anchor="middle" dominant-baseline="central"' . ($rtl ? ' direction="rtl"' : '') . '>'
                . htmlspecialchars($t['text'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</text>' . "\n";
        }
        return $out . '</svg>' . "\n";
    }

    private static function svgPath(array $sub, callable $f): string
    {
        $d = '';
        foreach ($sub as $op) {
            $d .= match ($op[0]) {
                'M' => 'M' . $f($op[1]) . ' ' . $f($op[2]),
                'L' => 'L' . $f($op[1]) . ' ' . $f($op[2]),
                'C' => 'C' . $f($op[1]) . ' ' . $f($op[2]) . ' ' . $f($op[3]) . ' ' . $f($op[4]) . ' ' . $f($op[5]) . ' ' . $f($op[6]),
                default => 'Z',
            };
        }
        return $d;
    }

    private static function plate(array $lg): array
    {
        [$x, $y, $w, $h] = $lg['plate'];
        return match ($lg['shape']) {
            'circle' => QrEngine::circle($x + $w / 2, $y + $h / 2, $w / 2),
            'rounded' => QrEngine::rrect($x, $y, $w, $h, array_fill(0, 4, $w * 0.2)),
            default => QrEngine::rect($x, $y, $w, $h),
        };
    }

    // ------------------------------------------------------------------ PNG

    /**
     * @param int $px    pixels par module (entier : les modules tombent pile sur la grille)
     * @param bool $onWhite composer sur fond blanc (test de lecture) même si le fond est transparent
     */
    public static function png(array $g, ?string $logoPath, int $px, bool $onWhite = false): string
    {
        $px = max(1, min(64, $px));
        $ss = $px >= 16 ? 1 : (int) ceil(16 / $px);   // sur-échantillonnage pour les arrondis
        $ss = min($ss, 4);
        $S = $px * $ss;
        $Wp = (int) round($g['W'] * $px);
        $Hp = (int) round($g['H'] * $px);
        $big = imagecreatetruecolor((int) round($g['W'] * $S), (int) round($g['H'] * $S));
        imagealphablending($big, false);
        imagesavealpha($big, true);
        imagefilledrectangle($big, 0, 0, imagesx($big) - 1, imagesy($big) - 1,
            $onWhite ? imagecolorallocate($big, 255, 255, 255) : imagecolorallocatealpha($big, 255, 255, 255, 127));
        imagealphablending($big, true);
        $col = static function ($im, ?string $hex) {
            if ($hex === null || $hex === '') {
                return imagecolorallocatealpha($im, 255, 255, 255, 127);
            }
            [$r, $gg, $b] = QrDesign::rgb($hex);
            return imagecolorallocate($im, $r, $gg, $b);
        };
        foreach ($g['shapes'] as $sh) {
            $c = $col($big, $sh['fill']);
            foreach ($sh['sub'] as $sub) {
                self::fill($big, $sub, $S, $c);
            }
            if (!empty($sh['hole'])) {
                $hf = $sh['hole_fill'] ?? null;
                if ($hf === null && $onWhite) {
                    $hf = '#ffffff';
                }
                imagealphablending($big, $hf !== null);
                self::fill($big, $sh['hole'], $S, $col($big, $hf));
                imagealphablending($big, true);
            }
        }
        if ($g['logo'] && $logoPath && is_file($logoPath)) {
            $lg = $g['logo'];
            if ($lg['bg'] !== '') {
                self::fill($big, self::plate($lg), $S, $col($big, $lg['bg']));
            }
            $src = @imagecreatefromstring((string) file_get_contents($logoPath));
            if ($src) {
                [$x, $y, $w, $h] = $lg['box'];
                $sw = imagesx($src);
                $sh = imagesy($src);
                $k = min($w * $S / $sw, $h * $S / $sh);
                $dw = (int) round($sw * $k);
                $dh = (int) round($sh * $k);
                imagecopyresampled($big, $src, (int) round($x * $S + ($w * $S - $dw) / 2), (int) round($y * $S + ($h * $S - $dh) / 2), 0, 0, $dw, $dh, $sw, $sh);
                imagedestroy($src);
            }
        }
        foreach ($g['texts'] as $t) {
            $font = BASE_PATH . self::FONT_DIR . ($t['bold'] ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf');
            $txt = $t['text'];
            if (TextShaper::hasRtl($txt)) {
                $vis = TextShaper::visual(TextShaper::shape($txt), TextShaper::direction($txt));
                $txt = implode('', array_map(static fn($it) => mb_chr((int) $it[0]), $vis));
            }
            $pt = $t['size'] * $S * 0.75;
            $bb = imagettfbbox($pt, 0, $font, $txt);
            $tw = $bb[2] - $bb[0];
            $th = $bb[1] - $bb[7];
            imagettftext($big, $pt, 0, (int) round($t['x'] * $S - $tw / 2 - $bb[0]), (int) round($t['y'] * $S + $th / 2 - $bb[1]), $col($big, $t['color']), $font, $txt);
        }
        if ($ss > 1) {
            $out = imagecreatetruecolor($Wp, $Hp);
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagecopyresampled($out, $big, 0, 0, 0, 0, $Wp, $Hp, imagesx($big), imagesy($big));
            imagedestroy($big);
            $big = $out;
        }
        ob_start();
        imagepng($big, null, 6);
        imagedestroy($big);
        return (string) ob_get_clean();
    }

    /** Remplit un sous-chemin ; les rectangles alignés sont tracés au pixel près (pas de filet entre modules). */
    private static function fill($im, array $sub, float $S, int $c): void
    {
        if (count($sub) === 5 && $sub[0][0] === 'M' && $sub[1][0] === 'L' && $sub[2][0] === 'L' && $sub[3][0] === 'L'
            && $sub[0][2] === $sub[1][2] && $sub[1][1] === $sub[2][1] && $sub[2][2] === $sub[3][2] && $sub[3][1] === $sub[0][1]) {
            $x0 = (int) round($sub[0][1] * $S);
            $y0 = (int) round($sub[0][2] * $S);
            $x1 = (int) round($sub[2][1] * $S) - 1;
            $y1 = (int) round($sub[2][2] * $S) - 1;
            if ($x1 >= $x0 && $y1 >= $y0) {
                imagefilledrectangle($im, $x0, $y0, $x1, $y1, $c);
            }
            return;
        }
        $pts = [];
        $cx = 0.0;
        $cy = 0.0;
        foreach ($sub as $op) {
            if ($op[0] === 'M' || $op[0] === 'L') {
                [$cx, $cy] = [$op[1], $op[2]];
                $pts[] = $cx * $S;
                $pts[] = $cy * $S;
            } elseif ($op[0] === 'C') {
                for ($i = 1; $i <= 8; $i++) {
                    $t = $i / 8;
                    $u = 1 - $t;
                    $pts[] = ($u ** 3 * $cx + 3 * $u * $u * $t * $op[1] + 3 * $u * $t * $t * $op[3] + $t ** 3 * $op[5]) * $S;
                    $pts[] = ($u ** 3 * $cy + 3 * $u * $u * $t * $op[2] + 3 * $u * $t * $t * $op[4] + $t ** 3 * $op[6]) * $S;
                }
                [$cx, $cy] = [$op[5], $op[6]];
            }
        }
        if (count($pts) >= 6) {
            imagefilledpolygon($im, array_map(static fn($v) => (int) round($v), $pts), $c);
        }
    }

    // ------------------------------------------------------------------ PDF

    /**
     * Flux PDF d'un QR placé en ($x, $y) mm (coin haut-gauche), module = $moduleMm, page de hauteur $pageH mm.
     */
    public static function pdfOps(PdfWriter $pdf, BonRenderer $r, array $g, ?string $logoPath, float $x, float $y, float $moduleMm, float $pageH): string
    {
        $n = static fn(float $v): string => PdfWriter::n($v);
        $X = static fn(float $u): float => ($x + $u * $moduleMm) * self::K;
        $Y = static fn(float $u): float => ($pageH - ($y + $u * $moduleMm)) * self::K;
        $path = static function (array $sub) use ($X, $Y, $n): string {
            $s = '';
            foreach ($sub as $op) {
                $s .= match ($op[0]) {
                    'M' => $n($X($op[1])) . ' ' . $n($Y($op[2])) . " m\n",
                    'L' => $n($X($op[1])) . ' ' . $n($Y($op[2])) . " l\n",
                    'C' => $n($X($op[1])) . ' ' . $n($Y($op[2])) . ' ' . $n($X($op[3])) . ' ' . $n($Y($op[4])) . ' ' . $n($X($op[5])) . ' ' . $n($Y($op[6])) . " c\n",
                    default => "h\n",
                };
            }
            return $s;
        };
        $rg = static function (string $hex) use ($n): string {
            [$a, $b, $c] = QrDesign::rgb($hex);
            return $n($a / 255) . ' ' . $n($b / 255) . ' ' . $n($c / 255) . ' rg';
        };
        $s = "q\n";
        foreach ($g['shapes'] as $sh) {
            $s .= $rg($sh['fill']) . "\n";
            foreach ($sh['sub'] as $sub) {
                $s .= $path($sub);
            }
            if (!empty($sh['hole'])) {
                $s .= $path($sh['hole']);
            }
            $s .= (!empty($sh['hole']) ? 'f*' : 'f') . "\n";
        }
        if ($g['logo'] && $logoPath && is_file($logoPath)) {
            $lg = $g['logo'];
            if ($lg['bg'] !== '') {
                $s .= $rg($lg['bg']) . "\n" . $path(self::plate($lg)) . "f\n";
            }
            $img = $pdf->image($logoPath);
            if ($img) {
                [$name, $iw, $ih] = $img;
                [$bx, $by, $bw, $bh] = $lg['box'];
                $k = min($bw / $iw, $bh / $ih);
                $dw = $iw * $k;
                $dh = $ih * $k;
                $lx = $bx + ($bw - $dw) / 2;
                $ly = $by + ($bh - $dh) / 2;
                $s .= 'q ' . $n($dw * $moduleMm * self::K) . ' 0 0 ' . $n($dh * $moduleMm * self::K) . ' ' . $n($X($lx)) . ' ' . $n($Y($ly + $dh)) . ' cm /' . $name . " Do Q\n";
            }
        }
        foreach ($g['texts'] as $t) {
            $h = $t['size'] * 2.0;
            $s .= $r->textBox($t['text'], $x + 0, $y + ($t['y'] - $h / 2) * $moduleMm, $g['W'] * $moduleMm, $h * $moduleMm,
                ['size' => $t['size'] * $moduleMm * self::K, 'bold' => $t['bold'], 'color' => $t['color'], 'align' => 'center', 'valign' => 'middle', 'lh' => 1.0], ['company' => []]);
        }
        return $s . "Q\n";
    }

    /** PDF autonome : une page au format de l'illustration, avec traits de coupe facultatifs (10 mm de marge). */
    public static function pdf(array $g, ?string $logoPath, float $moduleMm, string $title, bool $marks = false): string
    {
        $pdf = new PdfWriter($title);
        $pdf->producer = 'HO CREATIVE Smart QR';
        $r = new BonRenderer($pdf);
        $w = $g['W'] * $moduleMm;
        $h = $g['H'] * $moduleMm;
        $slug = $marks ? 10.0 : 0.0;
        $PW = $w + 2 * $slug;
        $PH = $h + 2 * $slug;
        $r->setPageHeight($PH);
        $s = self::pdfOps($pdf, $r, $g, $logoPath, $slug, $slug, $moduleMm, $PH);
        if ($marks) {
            $s .= self::cropMarks($pdf, [[$slug, $slug, $w, $h]], $PH);
        }
        $pdf->addPage($PW * self::K, $PH * self::K, $s, ['trim' => [$slug * self::K, $slug * self::K, ($slug + $w) * self::K, ($slug + $h) * self::K]]);
        return $pdf->output();
    }

    /** Traits de coupe aux quatre coins de chaque rectangle (mm), en couleur de repérage, hors de la zone imprimée. */
    public static function cropMarks(PdfWriter $pdf, array $rects, float $PH, float $gap = 1.5, float $len = 4.0): string
    {
        $cs = $pdf->spot('All', [1, 1, 1, 1]);
        $n = static fn(float $v): string => PdfWriter::n($v * self::K);
        $s = "q /{$cs} CS 1 SCN 0.25 w\n";
        foreach ($rects as [$x, $y, $w, $h]) {
            foreach ([[$x, $y, -1, -1], [$x + $w, $y, 1, -1], [$x, $y + $h, -1, 1], [$x + $w, $y + $h, 1, 1]] as [$cx, $cy, $dx, $dy]) {
                $s .= $n($cx + $dx * $gap) . ' ' . $n($PH - $cy) . ' m ' . $n($cx + $dx * ($gap + $len)) . ' ' . $n($PH - $cy) . " l S\n";
                $s .= $n($cx) . ' ' . $n($PH - ($cy + $dy * $gap)) . ' m ' . $n($cx) . ' ' . $n($PH - ($cy + $dy * ($gap + $len))) . " l S\n";
            }
        }
        return $s . "Q\n";
    }
}
