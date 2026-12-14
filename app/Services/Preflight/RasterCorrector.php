<?php
declare(strict_types=1);

namespace App\Services\Preflight;

/**
 * Corrections d'images PNG / JPEG avec GD. Produit toujours une NOUVELLE copie (l'original n'est jamais touché).
 *  - bleed_mirror : ajoute N pixels de fond perdu par symétrie des bords ;
 *  - set_dpi      : écrit la résolution dans les métadonnées, sans rééchantillonner (pixels identiques) ;
 *  - grayscale    : conversion en niveaux de gris (uniquement sur confirmation explicite).
 * Les JPEG CMJN et les TIFF ne sont pas modifiés par GD (GD les convertirait implicitement en RVB).
 */
final class RasterCorrector
{
    public static function bleedMirror(string $in, string $type, string $out, int $px, ?float $dpi): void
    {
        $im = self::open($in, $type, 3);
        $w = imagesx($im);
        $h = imagesy($im);
        $px = max(1, min($px, intdiv(min($w, $h), 2)));
        $W = $w + 2 * $px;
        $H = $h + 2 * $px;
        $dst = imagecreatetruecolor($W, $H);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        // Centre
        imagecopy($dst, $im, $px, $px, 0, 0, $w, $h);
        // Copies retournées : horizontale (gauche/droite), verticale (haut/bas), les deux (coins)
        $fh = self::flipped($im, IMG_FLIP_HORIZONTAL);
        $fv = self::flipped($im, IMG_FLIP_VERTICAL);
        $fb = self::flipped($im, IMG_FLIP_BOTH);
        imagecopy($dst, $fh, 0, $px, $w - $px, 0, $px, $h);          // gauche  = bande gauche retournée
        imagecopy($dst, $fh, $px + $w, $px, 0, 0, $px, $h);           // droite
        imagecopy($dst, $fv, $px, 0, 0, $h - $px, $w, $px);           // haut
        imagecopy($dst, $fv, $px, $px + $h, 0, 0, $w, $px);           // bas
        imagecopy($dst, $fb, 0, 0, $w - $px, $h - $px, $px, $px);     // coins
        imagecopy($dst, $fb, $px + $w, 0, 0, $h - $px, $px, $px);
        imagecopy($dst, $fb, 0, $px + $h, $w - $px, 0, $px, $px);
        imagecopy($dst, $fb, $px + $w, $px + $h, 0, 0, $px, $px);
        foreach ([$im, $fh, $fv, $fb] as $g) {
            imagedestroy($g);
        }
        self::save($dst, $type, $out, $dpi);
    }

    public static function grayscale(string $in, string $type, string $out, ?float $dpi): void
    {
        $im = self::open($in, $type, 1);
        imagefilter($im, IMG_FILTER_GRAYSCALE);
        self::save($im, $type, $out, $dpi);
    }

    /** Résolution des métadonnées seulement : les octets d'image restent identiques. */
    public static function setDpi(string $in, string $type, string $out, float $dpi): void
    {
        $d = (string) file_get_contents($in);
        file_put_contents($out, self::withDpi($d, $type, $dpi));
    }

    public static function withDpi(string $d, string $type, float $dpi): string
    {
        $dpi = max(1, min(65000, (int) round($dpi)));
        if ($type === 'png') {
            $ppm = (int) round($dpi / 0.0254);
            $body = 'pHYs' . pack('NNC', $ppm, $ppm, 1);
            $chunk = pack('N', 9) . $body . pack('N', crc32($body));
            // Retire un pHYs existant puis insère après IHDR
            $out = substr($d, 0, 8);
            $p = 8;
            while ($p + 8 <= strlen($d)) {
                $n = unpack('N', substr($d, $p, 4))[1];
                $t = substr($d, $p + 4, 4);
                $full = substr($d, $p, 12 + $n);
                if ($t !== 'pHYs') {
                    $out .= $full;
                }
                if ($t === 'IHDR') {
                    $out .= $chunk;
                }
                $p += 12 + $n;
            }
            return $out;
        }
        if ($type === 'jpg') {
            $jfif = "JFIF\0\x01\x02" . chr(1) . pack('nn', $dpi, $dpi) . "\0\0";
            $seg = "\xFF\xE0" . pack('n', strlen($jfif) + 2) . $jfif;
            if (substr($d, 2, 2) === "\xFF\xE0" && substr($d, 6, 5) === "JFIF\0") {
                $n = unpack('n', substr($d, 4, 2))[1];
                $old = substr($d, 6, $n - 2);
                $new = substr($old, 0, 7) . chr(1) . pack('nn', $dpi, $dpi) . substr($old, 12);
                return substr($d, 0, 6) . $new . substr($d, 4 + $n);
            }
            return "\xFF\xD8" . $seg . substr($d, 2);
        }
        throw new \RuntimeException('Format non pris en charge.');
    }

    private static function open(string $in, string $type, int $copies): \GdImage
    {
        $size = @getimagesize($in);
        if (!$size) {
            throw new \RuntimeException('Image illisible.');
        }
        if ($type === 'jpg' && ($size['channels'] ?? 3) === 4) {
            throw new \RuntimeException('JPEG CMJN : correction refusée pour ne pas convertir les couleurs implicitement.');
        }
        if (!PreflightLimits::gdFits($size[0], $size[1], $copies + 2)) {
            throw new \RuntimeException('Image trop grande pour la mémoire du serveur.');
        }
        $prev = set_error_handler(static fn() => true);
        try {
            $im = match ($type) {
                'png' => imagecreatefrompng($in),
                'jpg' => imagecreatefromjpeg($in),
                default => false,
            };
        } finally {
            set_error_handler($prev);
        }
        if (!$im) {
            throw new \RuntimeException('Image illisible.');
        }
        if (!imageistruecolor($im)) {
            imagepalettetotruecolor($im);
        }
        imagealphablending($im, false);
        imagesavealpha($im, true);
        return $im;
    }

    private static function flipped(\GdImage $im, int $mode): \GdImage
    {
        $c = imagecreatetruecolor(imagesx($im), imagesy($im));
        imagealphablending($c, false);
        imagesavealpha($c, true);
        imagecopy($c, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
        imageflip($c, $mode);
        return $c;
    }

    private static function save(\GdImage $im, string $type, string $out, ?float $dpi): void
    {
        ob_start();
        $type === 'png' ? imagepng($im, null, 6) : imagejpeg($im, null, 95);
        $d = (string) ob_get_clean();
        imagedestroy($im);
        if ($dpi) {
            $d = self::withDpi($d, $type, $dpi);
        }
        file_put_contents($out, $d);
    }
}
