<?php
declare(strict_types=1);

namespace App\Services\Preflight;

/**
 * Inspection des images matricielles PNG / JPEG / TIFF, en PHP pur (lecture des en-têtes, sans tout décoder) :
 * pixels, résolution enregistrée (pHYs, JFIF, EXIF, balises TIFF), mode colorimétrique, couche alpha,
 * profil ICC, nombre de pages (TIFF), fichier tronqué. L'uniformité des bords (pour le fond perdu) est
 * mesurée avec GD quand le format et la mémoire le permettent.
 */
final class RasterInspector
{
    public static function analyze(string $path, string $type): array
    {
        $data = (string) file_get_contents($path);
        $r = ['type' => $type, 'width' => 0, 'height' => 0, 'dpi_x' => null, 'dpi_y' => null, 'color' => null, 'bits' => null,
            'alpha' => false, 'alpha_used' => null, 'icc' => null, 'pages' => 1, 'compression' => null, 'problems' => [],
            'edges' => null, 'transparent_ratio' => null];
        try {
            match ($type) {
                'png' => self::png($data, $r),
                'jpg' => self::jpeg($data, $r),
                'tiff' => self::tiff($data, $r),
                default => throw new \RuntimeException('type'),
            };
        } catch (\Throwable $e) {
            $r['problems'][] = 'corrupt';
        }
        if ($r['width'] <= 0 || $r['height'] <= 0) {
            $r['problems'][] = 'corrupt';
        }
        $r['problems'] = array_values(array_unique($r['problems']));
        if (!$r['problems'] && in_array($type, ['png', 'jpg'], true) && $r['color'] !== 'cmyk') {
            self::pixels($path, $type, $r);
        }
        return $r;
    }

    /* ------------------------------------------------------------------ PNG */

    private static function png(string $d, array &$r): void
    {
        if (substr($d, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            throw new \RuntimeException('sig');
        }
        $p = 8;
        $len = strlen($d);
        $end = false;
        $hasTrns = false;
        while ($p + 8 <= $len) {
            $n = unpack('N', substr($d, $p, 4))[1];
            $t = substr($d, $p + 4, 4);
            if ($p + 12 + $n > $len) {
                $r['problems'][] = 'truncated';
                break;
            }
            $c = substr($d, $p + 8, $n);
            if ($t === 'IHDR') {
                $h = unpack('Nw/Nh/Cbits/Cct', $c);
                $r['width'] = $h['w'];
                $r['height'] = $h['h'];
                $r['bits'] = $h['bits'];
                $r['color'] = match ($h['ct']) { 0, 4 => 'gray', 3 => 'indexed', default => 'rgb' };
                $r['alpha'] = in_array($h['ct'], [4, 6], true);
            } elseif ($t === 'pHYs' && $n >= 9) {
                $h = unpack('Nx/Ny/Cu', $c);
                if ($h['u'] === 1) {
                    $r['dpi_x'] = round($h['x'] * 0.0254, 1);
                    $r['dpi_y'] = round($h['y'] * 0.0254, 1);
                }
            } elseif ($t === 'iCCP') {
                $r['icc'] = substr($c, 0, (int) strpos($c, "\0")) ?: 'ICC';
            } elseif ($t === 'sRGB') {
                $r['icc'] = $r['icc'] ?? 'sRGB';
            } elseif ($t === 'tRNS') {
                $hasTrns = true;
            } elseif ($t === 'IEND') {
                $end = true;
                break;
            }
            $p += 12 + $n;
        }
        if ($hasTrns) {
            $r['alpha'] = true;
        }
        if (!$end) {
            $r['problems'][] = 'truncated';
        }
        $r['compression'] = 'deflate';
    }

    /* ------------------------------------------------------------------ JPEG */

    private static function jpeg(string $d, array &$r): void
    {
        if (substr($d, 0, 2) !== "\xFF\xD8") {
            throw new \RuntimeException('sig');
        }
        $p = 2;
        $len = strlen($d);
        $adobe = null;
        $icc = '';
        $comps = 0;
        while ($p + 4 <= $len) {
            if ($d[$p] !== "\xFF") {
                $p++;
                continue;
            }
            $m = ord($d[$p + 1]);
            if ($m === 0xD8 || $m === 0x01 || ($m >= 0xD0 && $m <= 0xD7) || $m === 0xFF) {
                $p += $m === 0xFF ? 1 : 2;
                continue;
            }
            if ($m === 0xD9) {
                break;
            }
            $n = unpack('n', substr($d, $p + 2, 2))[1];
            $seg = substr($d, $p + 4, $n - 2);
            if ($m === 0xE0 && str_starts_with($seg, "JFIF\0") && strlen($seg) >= 12) {
                $u = ord($seg[7]);
                $x = unpack('n', substr($seg, 8, 2))[1];
                $y = unpack('n', substr($seg, 10, 2))[1];
                if ($r['dpi_x'] === null && $x > 1) {
                    if ($u === 1) {
                        [$r['dpi_x'], $r['dpi_y']] = [(float) $x, (float) $y];
                    } elseif ($u === 2) {
                        [$r['dpi_x'], $r['dpi_y']] = [round($x * 2.54, 1), round($y * 2.54, 1)];
                    }
                }
            } elseif ($m === 0xE1 && str_starts_with($seg, "Exif\0\0")) {
                $t = [];
                self::tiffTags(substr($seg, 6), $t, true);
                if (!empty($t['dpi_x']) && ($r['dpi_x'] === null || $r['dpi_x'] <= 1)) {
                    $r['dpi_x'] = $t['dpi_x'];
                    $r['dpi_y'] = $t['dpi_y'] ?? $t['dpi_x'];
                }
            } elseif ($m === 0xE2 && str_starts_with($seg, "ICC_PROFILE\0")) {
                $icc .= substr($seg, 14);
            } elseif ($m === 0xEE && str_starts_with($seg, 'Adobe') && strlen($seg) >= 12) {
                $adobe = ord($seg[11]);
            } elseif (in_array($m, [0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF], true)) {
                $h = unpack('Cbits/nh/nw/Cc', substr($seg, 0, 6));
                $r['bits'] = $h['bits'];
                $r['height'] = $h['h'];
                $r['width'] = $h['w'];
                $comps = $h['c'];
                $r['compression'] = $m === 0xC2 ? 'jpeg-progressive' : 'jpeg';
            } elseif ($m === 0xDA) {
                // Début des données : la fin du fichier doit contenir le marqueur EOI
                $tail = substr($d, -64);
                if (!str_contains($tail, "\xFF\xD9")) {
                    $r['problems'][] = 'truncated';
                }
                break;
            }
            $p += 2 + $n;
        }
        $r['color'] = match ($comps) { 1 => 'gray', 4 => 'cmyk', default => 'rgb' };
        if ($comps === 4 && $adobe === 2) {
            $r['color'] = 'cmyk'; // YCCK
        }
        if ($icc !== '') {
            $r['icc'] = self::iccName($icc);
        }
    }

    /* ------------------------------------------------------------------ TIFF */

    private static function tiff(string $d, array &$r): void
    {
        $t = [];
        self::tiffTags($d, $t, false);
        $r['width'] = (int) ($t['w'] ?? 0);
        $r['height'] = (int) ($t['h'] ?? 0);
        $r['bits'] = $t['bits'] ?? null;
        $r['dpi_x'] = $t['dpi_x'] ?? null;
        $r['dpi_y'] = $t['dpi_y'] ?? $r['dpi_x'];
        $r['pages'] = $t['pages'] ?? 1;
        $r['compression'] = $t['compression'] ?? null;
        $r['color'] = match ($t['photometric'] ?? 2) { 0, 1 => 'gray', 3 => 'indexed', 5 => 'cmyk', 8, 9, 10 => 'lab', default => 'rgb' };
        $spp = (int) ($t['spp'] ?? 1);
        $r['alpha'] = !empty($t['extra']) || ($r['color'] === 'rgb' && $spp >= 4) || ($r['color'] === 'cmyk' && $spp >= 5);
        if (!empty($t['icc'])) {
            $r['icc'] = self::iccName($t['icc']);
        }
        if (!empty($t['truncated'])) {
            $r['problems'][] = 'truncated';
        }
    }

    /** Lit le premier IFD (et compte les suivants) d'un flux TIFF ; utilisé aussi pour l'EXIF des JPEG. */
    private static function tiffTags(string $d, array &$t, bool $exif): void
    {
        $bo = substr($d, 0, 2);
        if ($bo !== 'II' && $bo !== 'MM') {
            throw new \RuntimeException('tiff');
        }
        $le = $bo === 'II';
        $u16 = static fn(int $o) => $o + 2 <= strlen($d) ? unpack($le ? 'v' : 'n', substr($d, $o, 2))[1] : 0;
        $u32 = static fn(int $o) => $o + 4 <= strlen($d) ? unpack($le ? 'V' : 'N', substr($d, $o, 4))[1] : 0;
        if ($u16(2) !== 42) {
            throw new \RuntimeException('tiff');
        }
        $ifd = $u32(4);
        $len = strlen($d);
        $pages = 0;
        $seen = [];
        $unit = 2;
        while ($ifd > 0 && $ifd + 2 <= $len && !isset($seen[$ifd]) && $pages < 1000) {
            $seen[$ifd] = true;
            $pages++;
            $n = $u16($ifd);
            if ($ifd + 2 + $n * 12 > $len) {
                $t['truncated'] = true;
                break;
            }
            if ($pages === 1) {
                $maxData = 0;
                for ($i = 0; $i < $n; $i++) {
                    $e = $ifd + 2 + $i * 12;
                    $tag = $u16($e);
                    $type = $u16($e + 2);
                    $cnt = $u32($e + 4);
                    $size = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 7 => 1, 16 => 8][$type] ?? 1;
                    $vo = $size * $cnt > 4 ? $u32($e + 8) : $e + 8;
                    $val = static fn() => $type === 3 ? $u16($vo) : $u32($vo);
                    $rat = static fn() => ($den = $u32($vo + 4)) ? $u32($vo) / $den : 0;
                    switch ($tag) {
                        case 256: $t['w'] = $val(); break;
                        case 257: $t['h'] = $val(); break;
                        case 258: $t['bits'] = $u16($vo); break;
                        case 259: $t['compression'] = [1 => 'none', 5 => 'lzw', 7 => 'jpeg', 8 => 'deflate', 32946 => 'deflate', 32773 => 'packbits'][$val()] ?? (string) $val(); break;
                        case 262: $t['photometric'] = $val(); break;
                        case 277: $t['spp'] = $val(); break;
                        case 282: $t['dpi_x'] = $rat(); break;
                        case 283: $t['dpi_y'] = $rat(); break;
                        case 296: $unit = $val(); break;
                        case 338: $t['extra'] = true; break;
                        case 34675: $t['icc'] = substr($d, $vo, $cnt); break;
                        case 273: case 279: // StripOffsets / StripByteCounts
                            if ($cnt >= 1) {
                                $maxData = max($maxData, $tag === 273 ? $val() : 0);
                            }
                            break;
                    }
                    if (!$exif && $size * $cnt > 4 && $vo + $size * $cnt > $len) {
                        $t['truncated'] = true;
                    }
                }
                if (!$exif && $maxData > $len) {
                    $t['truncated'] = true;
                }
            }
            $ifd = $u32($ifd + 2 + $n * 12);
            if ($exif) {
                break;
            }
        }
        $t['pages'] = max(1, $pages);
        foreach (['dpi_x', 'dpi_y'] as $k) {
            if (isset($t[$k])) {
                $t[$k] = $unit === 3 ? round($t[$k] * 2.54, 1) : ($unit === 1 ? null : round($t[$k], 1));
            }
        }
    }

    private static function iccName(string $icc): string
    {
        // Description du profil : balise « desc » (texte ASCII v2) ou « mluc » (v4, UTF-16BE)
        if (strlen($icc) > 132) {
            $n = unpack('N', substr($icc, 128, 4))[1];
            for ($i = 0; $i < min($n, 64); $i++) {
                $e = 132 + $i * 12;
                if (substr($icc, $e, 4) === 'desc') {
                    $o = unpack('N', substr($icc, $e + 4, 4))[1];
                    $b = substr($icc, $o, 4);
                    if ($b === 'desc') {
                        $l = unpack('N', substr($icc, $o + 8, 4))[1];
                        return trim(substr($icc, $o + 12, min($l, 120)), "\0 ") ?: 'ICC';
                    }
                    if ($b === 'mluc') {
                        $sl = unpack('N', substr($icc, $o + 20, 4))[1];
                        $so = unpack('N', substr($icc, $o + 24, 4))[1];
                        $s = @mb_convert_encoding(substr($icc, $o + $so, min($sl, 240)), 'UTF-8', 'UTF-16BE');
                        return trim((string) $s, "\0 ") ?: 'ICC';
                    }
                }
            }
        }
        $cs = substr($icc, 16, 4);
        return 'ICC ' . trim($cs);
    }

    /* ------------------------------------------------------------------ Pixels (GD) */

    /** Uniformité des 4 bords + part de pixels transparents, sur une vignette (mémoire limitée). */
    private static function pixels(string $path, string $type, array &$r): void
    {
        if (!function_exists('imagecreatefrompng') || !PreflightLimits::gdFits($r['width'], $r['height'])) {
            return;
        }
        $prev = set_error_handler(static fn() => true);
        try {
            $im = $type === 'png' ? imagecreatefrompng($path) : imagecreatefromjpeg($path);
        } finally {
            set_error_handler($prev);
        }
        if (!$im) {
            $r['problems'][] = 'decode';
            return;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $s = max(1, (int) ceil(max($w, $h) / 600));
        $tw = max(1, intdiv($w, $s));
        $th = max(1, intdiv($h, $s));
        $t = imagecreatetruecolor($tw, $th);
        imagealphablending($t, false);
        imagesavealpha($t, true);
        imagecopyresampled($t, $im, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagedestroy($im);
        $edge = static function (array $px): array {
            $n = count($px);
            $sum = [0, 0, 0];
            foreach ($px as $c) {
                $sum[0] += ($c >> 16) & 255;
                $sum[1] += ($c >> 8) & 255;
                $sum[2] += $c & 255;
            }
            $avg = array_map(static fn($v) => $v / max(1, $n), $sum);
            $dev = 0;
            foreach ($px as $c) {
                $dev = max($dev, abs((($c >> 16) & 255) - $avg[0]) + abs((($c >> 8) & 255) - $avg[1]) + abs(($c & 255) - $avg[2]));
            }
            $white = $avg[0] > 245 && $avg[1] > 245 && $avg[2] > 245;
            return ['uniform' => $dev < 40, 'white' => $white, 'rgb' => sprintf('#%02x%02x%02x', ...array_map('intval', $avg))];
        };
        $sides = ['top' => [], 'bottom' => [], 'left' => [], 'right' => []];
        $transparent = 0;
        $alphaUsed = false;
        for ($y = 0; $y < $th; $y++) {
            for ($x = 0; $x < $tw; $x++) {
                $c = imagecolorat($t, $x, $y);
                $a = ($c >> 24) & 127;
                if ($a > 0) {
                    $alphaUsed = true;
                }
                if ($a >= 120) {
                    $transparent++;
                    $c = 0xFFFFFF; // transparent = support visible (blanc)
                }
                if ($y === 0) { $sides['top'][] = $c; }
                if ($y === $th - 1) { $sides['bottom'][] = $c; }
                if ($x === 0) { $sides['left'][] = $c; }
                if ($x === $tw - 1) { $sides['right'][] = $c; }
            }
        }
        imagedestroy($t);
        $r['edges'] = array_map($edge, $sides);
        $r['transparent_ratio'] = round($transparent / max(1, $tw * $th), 4);
        $r['alpha_used'] = $alphaUsed;
    }
}
