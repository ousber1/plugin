<?php
declare(strict_types=1);

namespace App\Services\Qr;

/**
 * Réglages visuels d'un QR (style des modules et des yeux, couleurs, logo, cadre, légende, taille d'impression).
 * normalize() est la seule porte d'entrée : toute valeur inconnue est ramenée à une valeur sûre,
 * la zone de silence ne descend jamais sous 2 modules et le logo jamais au-delà de 30 % de la largeur.
 */
final class QrDesign
{
    public const MODULES = ['square', 'rounded', 'extra_rounded', 'dots'];
    public const EYES = ['square', 'rounded', 'circle', 'leaf'];
    public const FRAMES = ['none', 'border', 'banner_bottom', 'banner_top'];
    public const GRADIENTS = ['none', 'linear', 'radial'];
    public const ECC = ['L', 'M', 'Q', 'H'];
    public const LOGO_SHAPES = ['square', 'rounded', 'circle'];

    public static function defaults(): array
    {
        return [
            'module' => 'square', 'eye_outer' => 'square', 'eye_inner' => 'square',
            'fg' => '#000000', 'fg2' => '#1f3a93', 'gradient' => 'none', 'angle' => 45, 'eye_color' => '', 'eye_inner_color' => '',
            'bg' => '#ffffff', 'transparent' => false, 'quiet' => 4, 'ecc' => 'M',
            'logo' => ['asset_id' => 0, 'size' => 0.22, 'pad' => 1.0, 'bg' => '#ffffff', 'shape' => 'rounded'],
            'frame' => 'none', 'frame_color' => '#1f3a93', 'frame_text_color' => '#ffffff',
            'caption' => '', 'cta' => '',
            'size_mm' => 30.0, 'dpi' => 300,
        ];
    }

    public static function normalize(array $in): array
    {
        $d = self::defaults();
        $pick = static fn($v, array $list, string $def): string => in_array($v, $list, true) ? $v : $def;
        $o = [];
        $o['module'] = $pick($in['module'] ?? null, self::MODULES, $d['module']);
        $o['eye_outer'] = $pick($in['eye_outer'] ?? null, self::EYES, $d['eye_outer']);
        $o['eye_inner'] = $pick($in['eye_inner'] ?? null, self::EYES, $d['eye_inner']);
        $o['fg'] = self::color($in['fg'] ?? null) ?? $d['fg'];
        $o['fg2'] = self::color($in['fg2'] ?? null) ?? $d['fg2'];
        $o['gradient'] = $pick($in['gradient'] ?? null, self::GRADIENTS, 'none');
        $o['angle'] = (int) max(0, min(360, (int) ($in['angle'] ?? 45)));
        $o['eye_color'] = self::color($in['eye_color'] ?? null) ?? '';
        $o['eye_inner_color'] = self::color($in['eye_inner_color'] ?? null) ?? '';
        $o['bg'] = self::color($in['bg'] ?? null) ?? $d['bg'];
        $o['transparent'] = !empty($in['transparent']) && $in['transparent'] !== '0';
        $o['quiet'] = (int) max(2, min(10, (int) ($in['quiet'] ?? 4)));
        $o['ecc'] = $pick(strtoupper((string) ($in['ecc'] ?? 'M')), self::ECC, 'M');
        $l = is_array($in['logo'] ?? null) ? $in['logo'] : [];
        $o['logo'] = [
            'asset_id' => max(0, (int) ($l['asset_id'] ?? 0)),
            'size' => round(max(0.08, min(0.30, (float) ($l['size'] ?? $d['logo']['size']))), 3),
            'pad' => round(max(0.0, min(3.0, (float) ($l['pad'] ?? 1))), 2),
            'bg' => self::color($l['bg'] ?? null) ?? '',
            'shape' => $pick($l['shape'] ?? null, self::LOGO_SHAPES, 'rounded'),
        ];
        $o['frame'] = $pick($in['frame'] ?? null, self::FRAMES, 'none');
        $o['frame_color'] = self::color($in['frame_color'] ?? null) ?? $d['frame_color'];
        $o['frame_text_color'] = self::color($in['frame_text_color'] ?? null) ?? $d['frame_text_color'];
        $o['caption'] = mb_substr(trim(preg_replace('/[\x00-\x1F]+/u', ' ', (string) ($in['caption'] ?? ''))), 0, 40);
        $o['cta'] = mb_substr(trim(preg_replace('/[\x00-\x1F]+/u', ' ', (string) ($in['cta'] ?? ''))), 0, 60);
        $o['size_mm'] = round(max(5.0, min(1000.0, (float) str_replace(',', '.', (string) ($in['size_mm'] ?? 30)))), 1);
        $o['dpi'] = (int) max(72, min(1200, (int) ($in['dpi'] ?? 300)));
        return $o;
    }

    public static function color($v): ?string
    {
        if (!is_string($v)) {
            return null;
        }
        $v = strtolower(trim($v));
        if (preg_match('/^#([0-9a-f]{3})$/', $v, $m)) {
            return '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
        }
        return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : null;
    }

    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** Luminance relative WCAG 2.x. */
    public static function luminance(string $hex): float
    {
        $c = array_map(static function (int $v): float {
            $s = $v / 255;
            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** Couleur intermédiaire (t ∈ [0,1]). */
    public static function mix(string $a, string $b, float $t): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);
        $t = max(0.0, min(1.0, $t));
        return sprintf('#%02x%02x%02x', (int) round($x[0] + ($y[0] - $x[0]) * $t), (int) round($x[1] + ($y[1] - $x[1]) * $t), (int) round($x[2] + ($y[2] - $x[2]) * $t));
    }

    /** Empreinte stable : sert à savoir si le dernier test de lecture correspond encore au QR affiché. */
    public static function hash(string $payload, array $design, string $logoHash = ''): string
    {
        $d = self::normalize($design);
        unset($d['dpi']);
        return hash('sha256', $payload . "\n" . json_encode($d, JSON_UNESCAPED_UNICODE) . "\n" . $logoHash);
    }
}
