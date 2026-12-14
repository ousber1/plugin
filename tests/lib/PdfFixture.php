<?php
declare(strict_types=1);

namespace Tests;

/**
 * Générateur de PDF de test (sans dépendance) pour le preflight : format, TrimBox/BleedBox, aplats RVB/CMJN,
 * texte en police non incorporée, image d'une résolution donnée, ton direct CutContour, surimpression,
 * transparence, fichier tronqué.
 *
 * @param array $o w, h (mm de la page) ; trim => [x, y, w, h] mm ; bg => 'cmyk'|'rgb'|null (aplat pleine page) ;
 *                 text => [x, y] mm (Helvetica non incorporée) ; image => [px_w, px_h, x, y, w_mm, h_mm] ;
 *                 cut => true (tracé CutContour) ; spot => 'PANTONE 300 C' ; overprint => true ; white_op => true ;
 *                 opacity => true ; pages => n ; truncate => true
 */
final class PdfFixture
{
    public static function make(array $o): string
    {
        $k = 72 / 25.4;
        $W = $o['w'] * $k;
        $H = $o['h'] * $k;
        $objs = [];
        $add = static function (string $s) use (&$objs): int {
            $objs[] = $s;
            return count($objs);
        };
        $catalog = $add('');
        $pagesObj = $add('');
        $res = [];
        if (!empty($o['text'])) {
            $font = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
            $res[] = '/Font << /F1 ' . $font . ' 0 R >>';
        }
        $xo = [];
        $gs = [];
        $cs = [];
        $c = '';
        if (($o['bg'] ?? null) === 'cmyk') {
            $c .= "0.8 0.3 0 0 k 0 0 {$W} {$H} re f\n";
        } elseif (($o['bg'] ?? null) === 'rgb') {
            $c .= "0.2 0.4 0.8 rg 0 0 {$W} {$H} re f\n";
        }
        if (!empty($o['opacity'])) {
            $gs[] = '/GSa ' . $add('<< /Type /ExtGState /ca 0.5 /CA 0.5 >>') . ' 0 R';
            $c .= "q /GSa gs 0 0 0 1 k 10 10 40 40 re f Q\n";
        }
        if (!empty($o['overprint'])) {
            $gs[] = '/GSo ' . $add('<< /Type /ExtGState /OP true /op true /OPM 1 >>') . ' 0 R';
            $c .= "q /GSo gs 0 0 0 1 k 60 10 20 20 re f Q\n";
        }
        if (!empty($o['white_op'])) {
            $gs[] = '/GSw ' . $add('<< /Type /ExtGState /OP true /op true >>') . ' 0 R';
            $c .= "q /GSw gs 0 0 0 0 k 90 10 20 20 re f Q\n";
        }
        if (!empty($o['spot'])) {
            $fn = $add('<< /FunctionType 2 /Domain [0 1] /C0 [0 0 0 0] /C1 [1 0.5 0 0] /N 1 >>');
            $cs[] = '/CSs [/Separation /' . str_replace(' ', '#20', $o['spot']) . ' /DeviceCMYK ' . $fn . ' 0 R]';
            $c .= "q /CSs cs 1 scn 20 60 30 30 re f Q\n";
        }
        if (!empty($o['cut'])) {
            $fn = $add('<< /FunctionType 2 /Domain [0 1] /C0 [0 0 0 0] /C1 [0 1 0 0] /N 1 >>');
            $cs[] = '/CSc [/Separation /CutContour /DeviceCMYK ' . $fn . ' 0 R]';
            $m = 3 * $k;
            $c .= "q /CSc CS 1 SCN 0.25 w {$m} {$m} " . ($W - 2 * $m) . ' ' . ($H - 2 * $m) . " re S Q\n";
        }
        if (!empty($o['image'])) {
            [$pw, $ph, $x, $y, $wmm, $hmm] = $o['image'];
            $raw = str_repeat("\xC0\x40\x20", $pw * $ph);
            $z = gzcompress($raw, 6);
            $img = $add("<< /Type /XObject /Subtype /Image /Width {$pw} /Height {$ph} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length " . strlen($z) . " >>\nstream\n{$z}\nendstream");
            $xo[] = '/Im1 ' . $img . ' 0 R';
            $c .= 'q ' . ($wmm * $k) . ' 0 0 ' . ($hmm * $k) . ' ' . ($x * $k) . ' ' . ($y * $k) . " cm /Im1 Do Q\n";
        }
        if (!empty($o['text'])) {
            [$x, $y] = $o['text'];
            $c .= 'BT /F1 9 Tf 0 0 0 1 k ' . ($x * $k) . ' ' . ($y * $k) . " Td (HO CREATIVE) Tj ET\n";
        }
        if ($gs) { $res[] = '/ExtGState << ' . implode(' ', $gs) . ' >>'; }
        if ($cs) { $res[] = '/ColorSpace << ' . implode(' ', $cs) . ' >>'; }
        if ($xo) { $res[] = '/XObject << ' . implode(' ', $xo) . ' >>'; }
        $z = gzcompress($c, 6);
        $content = $add('<< /Filter /FlateDecode /Length ' . strlen($z) . " >>\nstream\n{$z}\nendstream");
        $boxes = '';
        if (!empty($o['trim'])) {
            [$tx, $ty, $tw, $th] = $o['trim'];
            $boxes = ' /TrimBox [' . ($tx * $k) . ' ' . ($ty * $k) . ' ' . (($tx + $tw) * $k) . ' ' . (($ty + $th) * $k) . "] /BleedBox [0 0 {$W} {$H}]";
        }
        $kids = [];
        for ($i = 0; $i < ($o['pages'] ?? 1); $i++) {
            $kids[] = $add("<< /Type /Page /Parent {$pagesObj} 0 R /MediaBox [0 0 {$W} {$H}]{$boxes} /Resources << " . implode(' ', $res) . " >> /Contents {$content} 0 R >>") . ' 0 R';
        }
        $objs[$catalog - 1] = "<< /Type /Catalog /Pages {$pagesObj} 0 R >>";
        $objs[$pagesObj - 1] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $out = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        $off = [];
        foreach ($objs as $i => $s) {
            $off[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n{$s}\nendobj\n";
        }
        $x = strlen($out);
        $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($off as $v) {
            $out .= sprintf("%010d 00000 n \n", $v);
        }
        $out .= 'trailer << /Size ' . (count($objs) + 1) . " /Root {$catalog} 0 R >>\nstartxref\n{$x}\n%%EOF\n";
        if (!empty($o['truncate'])) {
            $out = substr($out, 0, (int) (strlen($out) * 0.55));
        }
        return $out;
    }

    /** Écrit le PDF dans un fichier temporaire et renvoie son chemin. */
    public static function file(array $o, string $ext = 'pdf'): string
    {
        $p = sys_get_temp_dir() . '/hoc_pf_' . bin2hex(random_bytes(6)) . '.' . $ext;
        file_put_contents($p, self::make($o));
        return $p;
    }

    /** PNG de test (GD) : w × h px, dpi, couleur unie ou fond transparent avec un disque. */
    public static function png(int $w, int $h, ?int $dpi, bool $transparent = false, int $color = 0x3366CC): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, $transparent ? imagecolorallocatealpha($im, 0, 0, 0, 127) : $color);
        if ($transparent) {
            imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), intdiv($w, 2), intdiv($h, 2), 0xCC2233);
        }
        ob_start();
        imagepng($im);
        $d = (string) ob_get_clean();
        if ($dpi) {
            $d = \App\Services\Preflight\RasterCorrector::withDpi($d, 'png', $dpi);
        }
        $p = sys_get_temp_dir() . '/hoc_pf_' . bin2hex(random_bytes(6)) . '.png';
        file_put_contents($p, $d);
        return $p;
    }
}
