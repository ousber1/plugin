<?php
declare(strict_types=1);

namespace App\Services\Qr;

/**
 * Moteur QR : matrice (chillerlan/php-qrcode, ISO/IEC 18004), géométrie stylée indépendante
 * du format de sortie, et analyse de lisibilité (contraste, logo, zone de silence, taille d'impression).
 *
 * Unité de travail : 1 = un module. La géométrie est ensuite mise à l'échelle par QrRender
 * (SVG vectoriel, PNG via GD, PDF vectoriel) : les trois sorties dessinent exactement les mêmes formes.
 *
 * Forme d'un chemin : liste de sous-chemins, chaque sous-chemin = liste d'opérations
 * ['M', x, y] | ['L', x, y] | ['C', x1, y1, x2, y2, x, y] | ['Z'].
 */
final class QrEngine
{
    private const K = 0.5522847498;

    /** Taux de correction indicatifs de la norme (part des mots de code récupérables). */
    public const ECC_RATE = ['L' => 0.07, 'M' => 0.15, 'Q' => 0.25, 'H' => 0.30];
    /** Surface maximale masquable par un logo (part de la matrice), avec marge de sécurité sur ECC_RATE. */
    public const LOGO_MAX_AREA = ['L' => 0.0, 'M' => 0.06, 'Q' => 0.11, 'H' => 0.16];

    private static function vendor(): void
    {
        if (!class_exists(\chillerlan\QRCode\QRCode::class)) {
            require_once BASE_PATH . '/vendor/autoload.php';
        }
    }

    /** Matrice booléenne (true = module foncé) sans zone de silence ; null si le contenu dépasse la capacité. */
    public static function matrix(string $payload, string $ecc = 'M'): ?array
    {
        if ($payload === '') {
            return null;
        }
        self::vendor();
        try {
            $level = match ($ecc) {
                'L' => \chillerlan\QRCode\Common\EccLevel::L,
                'Q' => \chillerlan\QRCode\Common\EccLevel::Q,
                'H' => \chillerlan\QRCode\Common\EccLevel::H,
                default => \chillerlan\QRCode\Common\EccLevel::M,
            };
            $opt = new \chillerlan\QRCode\QROptions(['eccLevel' => $level, 'addQuietzone' => false]);
            $qr = new \chillerlan\QRCode\QRCode($opt);
            // Texte non ASCII : en-tête ECI UTF-8 (sinon certains lecteurs devinent Latin-1 et affichent « CafÃ© »)
            if (preg_match('/[^\x00-\x7F]/', $payload)) {
                $qr->addEciSegment(\chillerlan\QRCode\Common\ECICharset::ISO_IEC_10646_UTF_8, $payload);
            } else {
                $qr->addByteSegment($payload);
            }
            return $qr->getQRMatrix()->getMatrix(true);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function version(int $n): int
    {
        return intdiv($n - 17, 4);
    }

    // ------------------------------------------------------------------ chemins

    public static function rect(float $x, float $y, float $w, float $h): array
    {
        return [['M', $x, $y], ['L', $x + $w, $y], ['L', $x + $w, $y + $h], ['L', $x, $y + $h], ['Z']];
    }

    /** Rectangle à coins arrondis ; $r = [haut-gauche, haut-droit, bas-droit, bas-gauche]. */
    public static function rrect(float $x, float $y, float $w, float $h, array $r): array
    {
        $m = min($w, $h) / 2;
        [$a, $b, $c, $d] = array_map(static fn($v) => max(0.0, min($m, (float) $v)), $r);
        if ($a + $b + $c + $d <= 0) {
            return self::rect($x, $y, $w, $h);
        }
        $k = self::K;
        $p = [['M', $x + $a, $y], ['L', $x + $w - $b, $y]];
        if ($b > 0) {
            $p[] = ['C', $x + $w - $b + $b * $k, $y, $x + $w, $y + $b - $b * $k, $x + $w, $y + $b];
        }
        $p[] = ['L', $x + $w, $y + $h - $c];
        if ($c > 0) {
            $p[] = ['C', $x + $w, $y + $h - $c + $c * $k, $x + $w - $c + $c * $k, $y + $h, $x + $w - $c, $y + $h];
        }
        $p[] = ['L', $x + $d, $y + $h];
        if ($d > 0) {
            $p[] = ['C', $x + $d - $d * $k, $y + $h, $x, $y + $h - $d + $d * $k, $x, $y + $h - $d];
        }
        $p[] = ['L', $x, $y + $a];
        if ($a > 0) {
            $p[] = ['C', $x, $y + $a - $a * $k, $x + $a - $a * $k, $y, $x + $a, $y];
        }
        $p[] = ['Z'];
        return $p;
    }

    public static function circle(float $cx, float $cy, float $r): array
    {
        $k = self::K * $r;
        return [['M', $cx + $r, $cy], ['C', $cx + $r, $cy + $k, $cx + $k, $cy + $r, $cx, $cy + $r],
            ['C', $cx - $k, $cy + $r, $cx - $r, $cy + $k, $cx - $r, $cy], ['C', $cx - $r, $cy - $k, $cx - $k, $cy - $r, $cx, $cy - $r],
            ['C', $cx + $k, $cy - $r, $cx + $r, $cy - $k, $cx + $r, $cy], ['Z']];
    }

    /** Forme d'œil (contour 7×7, intérieur 3×3) selon le style ; $corner : 0 haut-gauche, 1 haut-droit, 2 bas-gauche. */
    private static function eyeShape(string $style, float $x, float $y, float $s, int $corner): array
    {
        $R = $s * 0.38;
        return match ($style) {
            'circle' => self::circle($x + $s / 2, $y + $s / 2, $s / 2),
            'rounded' => self::rrect($x, $y, $s, $s, [$s * 0.28, $s * 0.28, $s * 0.28, $s * 0.28]),
            'leaf' => self::rrect($x, $y, $s, $s, match ($corner) { 0 => [$R, 0, $R, 0], 1 => [0, $R, 0, $R], default => [0, $R, 0, $R] }),
            default => self::rect($x, $y, $s, $s),
        };
    }

    // ------------------------------------------------------------------ géométrie

    /**
     * @param array $design normalisé (QrDesign::normalize)
     * @param bool  $hasLogo un logo sera dessiné (zone dégagée au centre)
     */
    public static function geometry(array $m, array $design, bool $hasLogo): array
    {
        $n = count($m);
        $q = (int) $design['quiet'];
        $S = $n + 2 * $q;               // bloc QR (avec zone de silence)
        $frame = $design['frame'];
        $cap = $design['caption'];
        $cta = $design['cta'];
        $capSize = $S * 0.085;
        $ctaSize = $S * 0.055;
        $t = $frame === 'none' ? 0.0 : max(1.0, $S * 0.035);   // épaisseur du cadre
        $band = $cap !== '' && $frame !== 'none' ? $capSize * 2.1 : 0.0;
        $plain = $cap !== '' && $frame === 'none' ? $capSize * 1.8 : 0.0;
        $ctaH = $cta !== '' ? $ctaSize * 2.0 : 0.0;

        $W = $S + 2 * $t;
        $qx = $t;
        $qy = $t + ($frame === 'banner_top' ? $band : 0.0);
        $H = $S + 2 * $t + $band + $plain + $ctaH;
        $shapes = [];
        $texts = [];
        $radius = $S * 0.06;

        // Cadre
        if ($frame === 'border') {
            $outer = self::rrect(0, 0, $W, $S + 2 * $t + $band, array_fill(0, 4, $radius));
            $inner = self::rrect($t, $t, $W - 2 * $t, $S + $band, array_fill(0, 4, max(0.0, $radius - $t)));
            $shapes[] = ['fill' => $design['frame_color'], 'sub' => [$outer], 'hole' => $inner, 'role' => 'frame'];
        } elseif ($frame === 'banner_bottom' || $frame === 'banner_top') {
            $shapes[] = ['fill' => $design['frame_color'], 'sub' => [self::rrect(0, 0, $W, $S + 2 * $t + $band, array_fill(0, 4, $radius))], 'role' => 'frame'];
        }
        // Fond du QR (toujours présent dans un cadre, sinon sauf fond transparent)
        $bgBox = null;
        if (!$design['transparent'] || $frame !== 'none') {
            $r = $frame === 'none' ? 0.0 : max(0.0, $radius - $t);
            $bgBox = [$qx, $qy, $S, $S, $r];
            $shapes[] = ['fill' => $design['bg'], 'sub' => [self::rrect($qx, $qy, $S, $S, array_fill(0, 4, $r))], 'role' => 'bg'];
        }
        $ox = $qx + $q;
        $oy = $qy + $q;

        // Zone du logo (modules dégagés)
        $logo = null;
        $clear = static fn(int $x, int $y): bool => false;
        $cleared = 0;
        if ($hasLogo) {
            $L = $n * (float) $design['logo']['size'];
            $pad = (float) $design['logo']['pad'];
            $c = $n / 2;
            $x0 = $c - $L / 2 - $pad;
            $x1 = $c + $L / 2 + $pad;
            $round = $design['logo']['shape'] === 'circle';
            $clear = static function (int $x, int $y) use ($x0, $x1, $c, $round, $L, $pad): bool {
                if ($x + 1 <= $x0 || $x >= $x1 || $y + 1 <= $x0 || $y >= $x1) {
                    return false;
                }
                if (!$round) {
                    return true;
                }
                // Cercle : la cellule est dégagée si elle touche le disque
                $dx = max(abs($x + 0.5 - $c) - 0.5, 0);
                $dy = max(abs($y + 0.5 - $c) - 0.5, 0);
                return $dx * $dx + $dy * $dy < ($L / 2 + $pad) ** 2;
            };
            $logo = ['box' => [$ox + $c - $L / 2, $oy + $c - $L / 2, $L, $L], 'plate' => [$ox + $x0, $oy + $x0, $x1 - $x0, $x1 - $x0],
                'shape' => $design['logo']['shape'], 'bg' => $design['logo']['bg'] !== '' ? $design['logo']['bg'] : ($design['transparent'] && $frame === 'none' ? '' : $design['bg'])];
        }

        // Yeux
        $eyeColor = $design['eye_color'] !== '' ? $design['eye_color'] : null;
        $eyeInner = $design['eye_inner_color'] !== '' ? $design['eye_inner_color'] : null;
        $holeFill = $design['transparent'] && $frame === 'none' ? null : $design['bg'];
        foreach ([[0, 0, 0], [$n - 7, 0, 1], [0, $n - 7, 2]] as [$ex, $ey, $corner]) {
            $col = $eyeColor ?? self::gradAt($design, $ex + 3.5, $ey + 3.5, $n);
            $outer = self::eyeShape($design['eye_outer'], $ox + $ex, $oy + $ey, 7, $corner);
            $hole = self::eyeShape($design['eye_outer'], $ox + $ex + 1, $oy + $ey + 1, 5, $corner);
            $shapes[] = ['fill' => $col, 'sub' => [$outer], 'hole' => $hole, 'hole_fill' => $holeFill, 'role' => 'eye'];
            $shapes[] = ['fill' => $eyeInner ?? $col, 'sub' => [self::eyeShape($design['eye_inner'], $ox + $ex + 2, $oy + $ey + 2, 3, $corner)], 'role' => 'eye'];
        }

        // Modules (regroupés par couleur)
        $isFinder = static fn(int $x, int $y): bool => ($x < 7 && $y < 7) || ($x >= $n - 7 && $y < 7) || ($x < 7 && $y >= $n - 7);
        $dark = static fn(int $x, int $y): bool => $x >= 0 && $y >= 0 && $x < $n && $y < $n && $m[$y][$x] && !$isFinder($x, $y) && !$clear($x, $y);
        $groups = [];
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($isFinder($x, $y)) {
                    continue;
                }
                if ($clear($x, $y)) {
                    if ($m[$y][$x]) {
                        $cleared++;
                    }
                    continue;
                }
                if (!$m[$y][$x]) {
                    continue;
                }
                $col = self::gradAt($design, $x + 0.5, $y + 0.5, $n);
                if ($design['module'] === 'square') {
                    // Plage horizontale de même couleur : un seul rectangle, pas de filet entre modules
                    $run = 1;
                    while ($dark($x + $run, $y) && self::gradAt($design, $x + $run + 0.5, $y + 0.5, $n) === $col) {
                        $run++;
                    }
                    $groups[$col][] = self::rect($ox + $x, $oy + $y, $run, 1);
                    $x += $run - 1;
                    continue;
                }
                if ($design['module'] === 'dots') {
                    $groups[$col][] = self::circle($ox + $x + 0.5, $oy + $y + 0.5, 0.46);
                    continue;
                }
                $r = $design['module'] === 'extra_rounded' ? 0.5 : 0.3;
                $u = $dark($x, $y - 1);
                $dn = $dark($x, $y + 1);
                $l = $dark($x - 1, $y);
                $rt = $dark($x + 1, $y);
                $groups[$col][] = self::rrect($ox + $x, $oy + $y, 1, 1, [$u || $l ? 0 : $r, $u || $rt ? 0 : $r, $dn || $rt ? 0 : $r, $dn || $l ? 0 : $r]);
            }
        }
        foreach ($groups as $col => $subs) {
            $shapes[] = ['fill' => (string) $col, 'sub' => $subs, 'role' => 'modules'];
        }

        // Légende et appel à l'action
        $fit = static function (string $s, float $size, float $avail): float {
            $ar = preg_match('/\p{Arabic}/u', $s) === 1;
            $w = mb_strlen($s) * $size * ($ar ? 0.5 : 0.62);
            return $w > $avail ? $size * $avail / $w : $size;
        };
        if ($cap !== '') {
            if ($frame === 'none') {
                $texts[] = ['text' => $cap, 'x' => $W / 2, 'y' => $qy + $S + $plain / 2, 'size' => $fit($cap, $capSize, $W * 0.92), 'color' => $design['frame_color'], 'bold' => true];
            } else {
                $by = $frame === 'banner_top' ? ($t + $band) / 2 : $qy + $S + ($frame === 'border' ? $band / 2 : $t / 2 + $band / 2);
                $color = $frame === 'border' ? $design['frame_color'] : $design['frame_text_color'];
                $texts[] = ['text' => $cap, 'x' => $W / 2, 'y' => $by, 'size' => $fit($cap, $capSize, $W * 0.88), 'color' => $color, 'bold' => true];
            }
        }
        if ($cta !== '') {
            $texts[] = ['text' => $cta, 'x' => $W / 2, 'y' => $H - $ctaH / 2, 'size' => $fit($cta, $ctaSize, $W * 0.95), 'color' => $frame === 'none' ? $design['fg'] : $design['frame_color'], 'bold' => false];
        }
        return ['W' => $W, 'H' => $H, 'n' => $n, 'q' => $q, 'ox' => $ox, 'oy' => $oy, 'qr_box' => [$qx, $qy, $S, $S],
            'shapes' => $shapes, 'logo' => $logo, 'texts' => $texts, 'cleared' => $cleared, 'transparent' => $design['transparent'] && $frame === 'none'];
    }

    /** Couleur d'un point de la matrice (dégradé quantifié en 32 paliers pour grouper les formes). */
    public static function gradAt(array $d, float $x, float $y, int $n): string
    {
        if ($d['gradient'] === 'none') {
            return $d['fg'];
        }
        if ($d['gradient'] === 'radial') {
            $t = sqrt(($x - $n / 2) ** 2 + ($y - $n / 2) ** 2) / ($n / M_SQRT2);
        } else {
            $a = deg2rad((float) $d['angle']);
            $dx = cos($a);
            $dy = sin($a);
            $span = abs($dx) * $n + abs($dy) * $n;
            $t = (($x - $n / 2) * $dx + ($y - $n / 2) * $dy) / $span + 0.5;
        }
        $t = round(max(0, min(1, $t)) * 31) / 31;
        return QrDesign::mix($d['fg'], $d['fg2'], $t);
    }

    // ------------------------------------------------------------------ analyse

    /**
     * Contrôles de lisibilité. errors = combinaisons refusées (pas de validation production possible),
     * warnings = risques à signaler.
     * @param array $s réglages : min_module_mm, scan_distance_cm
     */
    public static function analyse(string $payload, array $design, bool $hasLogo, array $s = []): array
    {
        $errors = [];
        $warnings = [];
        $info = ['bytes' => strlen($payload)];
        if ($payload === '') {
            return ['errors' => ['empty'], 'warnings' => [], 'info' => $info, 'matrix' => null];
        }
        $m = self::matrix($payload, $design['ecc']);
        if (!$m) {
            return ['errors' => ['capacity'], 'warnings' => [], 'info' => $info, 'matrix' => null];
        }
        $n = count($m);
        $info['version'] = self::version($n);
        $info['modules'] = $n;
        $moduleMm = $design['size_mm'] / $n;
        $info['module_mm'] = round($moduleMm, 3);

        // Contraste : chaque couleur de module / œil contre le fond (blanc si transparent)
        $bg = $design['transparent'] && $design['frame'] === 'none' ? '#ffffff' : $design['bg'];
        $cols = [$design['fg']];
        if ($design['gradient'] !== 'none') {
            $cols[] = $design['fg2'];
        }
        foreach (['eye_color', 'eye_inner_color'] as $k) {
            if ($design[$k] !== '') {
                $cols[] = $design[$k];
            }
        }
        $min = INF;
        $inverted = false;
        foreach ($cols as $c) {
            $min = min($min, QrDesign::contrast($c, $bg));
            if (QrDesign::luminance($c) > QrDesign::luminance($bg)) {
                $inverted = true;
            }
        }
        $info['contrast'] = round($min, 2);
        if ($inverted) {
            $errors[] = 'inverted';
        } elseif ($min < 3.0) {
            $errors[] = 'contrast_low';
        } elseif ($min < 4.5) {
            $warnings[] = 'contrast_medium';
        }
        if ($design['transparent']) {
            $warnings[] = 'transparent';
        }
        if ($design['quiet'] < 4) {
            $warnings[] = 'quiet_small';
        }

        // Logo : surface masquée comparée à la capacité de correction
        if ($hasLogo) {
            $g = self::geometry($m, $design, true);
            $L = $n * $design['logo']['size'] + 2 * $design['logo']['pad'];
            $area = ($L * $L) / ($n * $n);
            $info['logo_area'] = round($area, 3);
            $info['logo_cleared'] = $g['cleared'];
            $max = self::LOGO_MAX_AREA[$design['ecc']];
            if ($design['ecc'] === 'L' || $area > $max) {
                $errors[] = 'logo_too_big';
            } elseif ($area > $max * 0.75) {
                $warnings[] = 'logo_large';
            }
            if ($design['ecc'] !== 'H') {
                $warnings[] = 'logo_ecc';
            }
        }

        // Taille d'impression
        $minModule = (float) ($s['min_module_mm'] ?? 0.4);
        $distance = (float) ($s['scan_distance_cm'] ?? 30);
        $minSize = max($n * $minModule, $distance * 10 / 10);   // règle usuelle : taille ≥ distance / 10
        $info['min_size_mm'] = round($minSize, 1);
        if ($moduleMm < 0.25) {
            $errors[] = 'module_unprintable';
        } elseif ($design['size_mm'] < $minSize) {
            $warnings[] = 'size_small';
        }
        if ($info['version'] > 12) {
            $warnings[] = 'dense';
        }
        if ($design['module'] === 'dots' && $moduleMm < 0.5) {
            $warnings[] = 'dots_small';
        }
        return ['errors' => array_values(array_unique($errors)), 'warnings' => array_values(array_unique($warnings)), 'info' => $info, 'matrix' => $m];
    }
}
