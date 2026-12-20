<?php
declare(strict_types=1);

namespace App\Services\Qr;

/**
 * Test de lecture réel : le QR final (styles, couleurs, logo, cadre) est rendu en PNG puis décodé
 * par le lecteur de chillerlan/php-qrcode (portage de ZXing : détection des motifs de repérage,
 * échantillonnage, correction Reed-Solomon). Le texte décodé doit être identique, octet par octet,
 * au contenu attendu.
 *
 * Deux passes : rendu net (8 px/module) et rendu réduit (3 px/module, proche d'une photo de petit QR).
 * Les deux doivent réussir pour que le QR soit déclaré « prêt pour la production ».
 * Fonctionne sur un hébergement mutualisé (GD seul, sans Imagick ni binaire externe).
 */
final class QrVerify
{
    public const ENGINE = 'chillerlan/php-qrcode 5 (ZXing)';

    public static function run(string $payload, array $design, ?string $logoPath): array
    {
        $t0 = microtime(true);
        $design = QrDesign::normalize($design);
        $m = QrEngine::matrix($payload, $design['ecc']);
        if (!$m) {
            return ['passed' => false, 'decoded' => null, 'passes' => [], 'error' => 'capacity', 'ms' => 0, 'engine' => self::ENGINE];
        }
        $hasLogo = $logoPath !== null && is_file($logoPath);
        $g = QrEngine::geometry($m, $design, $hasLogo);
        $passes = [];
        $decoded = null;
        foreach (['sharp' => 8, 'small' => 3] as $name => $px) {
            $png = QrRender::png($g, $hasLogo ? $logoPath : null, $px, true);
            $res = self::decode($png);
            $ok = $res['text'] !== null && $res['text'] === $payload;
            $passes[] = ['name' => $name, 'px' => $px, 'ok' => $ok, 'error' => $ok ? null : ($res['text'] === null ? ($res['error'] ?? 'unreadable') : 'mismatch')];
            $decoded ??= $res['text'];
        }
        $passed = !in_array(false, array_column($passes, 'ok'), true);
        return ['passed' => $passed, 'decoded' => $decoded, 'passes' => $passes, 'error' => $passed ? null : 'decode',
            'ms' => (int) round((microtime(true) - $t0) * 1000), 'engine' => self::ENGINE];
    }

    /**
     * Décode une image PNG/JPEG ; renvoie ['text' => ?string, 'error' => ?string, 'scale' => ?float].
     * Lecture multi-échelle : l'image d'origine, puis des copies réduites (1/2, 1/3, 1/4). Le lecteur de
     * chillerlan échoue parfois sur les grandes images de QR version ≥ 7 (« failed to read version ») alors
     * que le symbole est correct ; une copie réduite se lit normalement. Le texte rendu reste issu d'un
     * décodage complet (Reed-Solomon) et doit correspondre exactement au contenu attendu.
     */
    public static function decode(string $image): array
    {
        if (!class_exists(\chillerlan\QRCode\QRCode::class)) {
            require_once BASE_PATH . '/vendor/autoload.php';
        }
        $opt = new \chillerlan\QRCode\QROptions(['readerUseImagickIfAvailable' => false, 'readerGrayscale' => true]);
        $try = static function (string $blob) use ($opt): ?string {
            try {
                return (string) (new \chillerlan\QRCode\QRCode($opt))->readFromBlob($blob)->data;
            } catch (\Throwable) {
                return null;
            }
        };
        $t = $try($image);
        if ($t !== null) {
            return ['text' => $t, 'error' => null, 'scale' => 1.0];
        }
        $src = @imagecreatefromstring($image);
        if (!$src) {
            return ['text' => null, 'error' => 'unreadable', 'scale' => null];
        }
        $w = imagesx($src);
        $h = imagesy($src);
        // Petites images : agrandissement ×2 (le détecteur de motifs manque parfois les yeux de 3 px) ; grandes : réductions.
        $scales = max($w, $h) < 600 ? [0.5, 0.75, 2, 3] : [2, 3, 4];
        foreach ($scales as $k) {
            $dw = (int) round($w / $k);
            $dh = (int) round($h / $k);
            if ($dw < 60 || $dh < 60) {
                break;
            }
            $dst = imagecreatetruecolor($dw, $dh);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $w, $h);
            ob_start();
            imagepng($dst);
            $t = $try((string) ob_get_clean());
            imagedestroy($dst);
            if ($t !== null) {
                imagedestroy($src);
                return ['text' => $t, 'error' => null, 'scale' => 1 / $k];
            }
        }
        imagedestroy($src);
        return ['text' => null, 'error' => 'unreadable', 'scale' => null];
    }
}
