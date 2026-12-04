<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Storefront themes (Apparence → Thème): ready-made styles (colours, fonts, button and card shapes, light or dark
 * menu and footer) that the owner can fine-tune. A theme only sets CSS variables; app.css reads them, so the
 * shop's layout and features stay the same whatever the theme.
 *
 * Staff with the "pages.manage" permission can preview any theme with ?theme_preview=key before saving it.
 */
final class Theme
{
    /** Font pairs offered (display font, body font) — only these families are ever requested from Google Fonts. */
    public const FONTS = [
        'cormorant_inter' => ['Cormorant Garamond', 'serif', 'Inter', 'sans-serif', 500],
        'playfair_karla' => ['Playfair Display', 'serif', 'Karla', 'sans-serif', 600],
        'poppins_nunito' => ['Poppins', 'sans-serif', 'Nunito Sans', 'sans-serif', 600],
        'jost' => ['Jost', 'sans-serif', 'Jost', 'sans-serif', 500],
        'quicksand_nunito' => ['Quicksand', 'sans-serif', 'Nunito', 'sans-serif', 700],
        'manrope' => ['Manrope', 'sans-serif', 'Manrope', 'sans-serif', 700],
        'dmserif_dmsans' => ['DM Serif Display', 'serif', 'DM Sans', 'sans-serif', 400],
        'lora_sourcesans' => ['Lora', 'serif', 'Source Sans 3', 'sans-serif', 600],
    ];

    /** Arabic fonts offered. */
    public const FONTS_AR = ['tajawal' => 'Tajawal', 'cairo' => 'Cairo', 'almarai' => 'Almarai', 'elmessiri' => 'El Messiri'];

    /** Google Fonts specification of each family (weights actually used). */
    private const FAMILY_SPEC = [
        'Cormorant Garamond' => 'Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,500',
        'Inter' => 'Inter:wght@400;500;600;700',
        'Playfair Display' => 'Playfair+Display:wght@400;500;600;700',
        'Karla' => 'Karla:wght@400;500;600;700',
        'Poppins' => 'Poppins:wght@400;500;600;700',
        'Nunito Sans' => 'Nunito+Sans:wght@400;600;700',
        'Jost' => 'Jost:wght@400;500;600;700',
        'Quicksand' => 'Quicksand:wght@500;600;700',
        'Nunito' => 'Nunito:wght@400;600;700',
        'Manrope' => 'Manrope:wght@400;500;600;700;800',
        'DM Serif Display' => 'DM+Serif+Display:ital@0;1',
        'DM Sans' => 'DM+Sans:wght@400;500;700',
        'Lora' => 'Lora:wght@400;500;600;700',
        'Source Sans 3' => 'Source+Sans+3:wght@400;600;700',
        'Tajawal' => 'Tajawal:wght@400;500;700',
        'Cairo' => 'Cairo:wght@400;600;700',
        'Almarai' => 'Almarai:wght@400;700',
        'El Messiri' => 'El+Messiri:wght@400;500;700',
    ];

    public const BUTTONS = ['square' => '2px', 'rounded' => '8px', 'pill' => '999px'];
    public const CARDS = ['sharp' => ['2px', '4px'], 'soft' => ['8px', '12px'], 'round' => ['14px', '20px']];

    /**
     * Presets. nav / footer: "dark" (primary colour) or "light".
     *
     * @var array<string,array<string,string>>
     */
    public const PRESETS = [
        'classic' => ['accent' => '#c6a66b', 'primary' => '#171717', 'bg' => '#f8f7f4', 'text' => '#292929', 'muted' => '#6f6a62', 'line' => '#e6e1d7',
            'fonts' => 'cormorant_inter', 'font_ar' => 'tajawal', 'buttons' => 'square', 'cards' => 'sharp', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '1',
            'header' => 'classic', 'card' => 'classic', 'product' => 'classic', 'details' => 'tabs', 'footer_layout' => 'columns', 'spacing' => 'normal', 'buybox' => 'plain', 'photo' => 'square', 'hover' => 'swap', 'motion' => 'on'],
        'artisan' => ['accent' => '#f1641e', 'primary' => '#222222', 'bg' => '#ffffff', 'text' => '#222222', 'muted' => '#595959', 'line' => '#e1e3df',
            'fonts' => 'poppins_nunito', 'font_ar' => 'cairo', 'buttons' => 'pill', 'cards' => 'round', 'nav' => 'light', 'footer' => 'light', 'caps' => '0',
            'header' => 'classic', 'card' => 'marketplace', 'product' => 'thumbs_left', 'details' => 'accordion', 'footer_layout' => 'columns', 'spacing' => 'compact', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on'],
        'minimal' => ['accent' => '#111111', 'primary' => '#111111', 'bg' => '#ffffff', 'text' => '#1a1a1a', 'muted' => '#707070', 'line' => '#eaeaea',
            'fonts' => 'jost', 'font_ar' => 'tajawal', 'buttons' => 'square', 'cards' => 'sharp', 'nav' => 'light', 'footer' => 'light', 'caps' => '1',
            'header' => 'centered', 'card' => 'minimal', 'product' => 'grid', 'details' => 'accordion', 'footer_layout' => 'minimal', 'spacing' => 'airy', 'buybox' => 'plain', 'photo' => 'portrait', 'hover' => 'zoom', 'motion' => 'on'],
        'boheme' => ['accent' => '#c4693d', 'primary' => '#3b2a22', 'bg' => '#fbf7f2', 'text' => '#3b2a22', 'muted' => '#7a6a5f', 'line' => '#eadfd3',
            'fonts' => 'playfair_karla', 'font_ar' => 'elmessiri', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '0',
            'header' => 'centered', 'card' => 'bordered', 'product' => 'showcase', 'details' => 'tabs', 'footer_layout' => 'centered', 'spacing' => 'normal', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'swap', 'motion' => 'on'],
        'luxe' => ['accent' => '#b8975a', 'primary' => '#0f1a2b', 'bg' => '#f6f3ee', 'text' => '#1e2430', 'muted' => '#69707d', 'line' => '#e3ded4',
            'fonts' => 'dmserif_dmsans', 'font_ar' => 'elmessiri', 'buttons' => 'square', 'cards' => 'soft', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '1',
            'header' => 'centered', 'card' => 'overlay', 'product' => 'grid', 'details' => 'accordion', 'footer_layout' => 'centered', 'spacing' => 'airy', 'buybox' => 'plain', 'photo' => 'portrait', 'hover' => 'zoom', 'motion' => 'on'],
        'pastel' => ['accent' => '#e58fa0', 'primary' => '#4a3b4f', 'bg' => '#fff8f7', 'text' => '#3f3443', 'muted' => '#74667a', 'line' => '#f1e1e4',
            'fonts' => 'quicksand_nunito', 'font_ar' => 'almarai', 'buttons' => 'pill', 'cards' => 'round', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'classic', 'card' => 'bordered', 'product' => 'classic', 'details' => 'accordion', 'footer_layout' => 'centered', 'spacing' => 'normal', 'buybox' => 'shadow', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on'],
        'modern' => ['accent' => '#2f5bea', 'primary' => '#0e1525', 'bg' => '#f6f7fb', 'text' => '#1b2233', 'muted' => '#667085', 'line' => '#e4e7ec',
            'fonts' => 'manrope', 'font_ar' => 'cairo', 'buttons' => 'rounded', 'cards' => 'round', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'compact', 'card' => 'overlay', 'product' => 'grid', 'details' => 'accordion', 'footer_layout' => 'minimal', 'spacing' => 'compact', 'buybox' => 'shadow', 'photo' => 'square', 'hover' => 'swap', 'motion' => 'on'],
        'nature' => ['accent' => '#5e8c4a', 'primary' => '#1f3a2e', 'bg' => '#f5f7f2', 'text' => '#22302a', 'muted' => '#66736b', 'line' => '#dfe6da',
            'fonts' => 'lora_sourcesans', 'font_ar' => 'tajawal', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '0',
            'header' => 'classic', 'card' => 'minimal', 'product' => 'thumbs_left', 'details' => 'tabs', 'footer_layout' => 'columns', 'spacing' => 'airy', 'buybox' => 'card', 'photo' => 'landscape', 'hover' => 'zoom', 'motion' => 'on'],
        'galerie' => ['accent' => '#8a6a3f', 'primary' => '#1c1c1c', 'bg' => '#ffffff', 'text' => '#1c1c1c', 'muted' => '#666666', 'line' => '#ececec',
            'fonts' => 'dmserif_dmsans', 'font_ar' => 'elmessiri', 'buttons' => 'square', 'cards' => 'sharp', 'nav' => 'light', 'footer' => 'dark', 'caps' => '1',
            'header' => 'centered', 'card' => 'minimal', 'product' => 'stacked', 'details' => 'accordion', 'footer_layout' => 'centered', 'spacing' => 'airy', 'buybox' => 'plain', 'photo' => 'wall', 'hover' => 'none', 'motion' => 'off'],
        'editorial' => ['accent' => '#a63d26', 'primary' => '#201a17', 'bg' => '#faf6f0', 'text' => '#201a17', 'muted' => '#665a51', 'line' => '#e8dfd3',
            'fonts' => 'playfair_karla', 'font_ar' => 'elmessiri', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '0',
            'header' => 'classic', 'card' => 'bordered', 'product' => 'wide', 'details' => 'tabs', 'footer_layout' => 'columns', 'spacing' => 'normal', 'buybox' => 'card', 'photo' => 'portrait', 'hover' => 'swap', 'motion' => 'on'],
        'boutique' => ['accent' => '#6d4fc2', 'primary' => '#2b2140', 'bg' => '#fbf9fd', 'text' => '#2b2140', 'muted' => '#625a75', 'line' => '#e9e4f0',
            'fonts' => 'manrope', 'font_ar' => 'cairo', 'buttons' => 'pill', 'cards' => 'round', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'compact', 'card' => 'overlay', 'product' => 'centered', 'details' => 'accordion', 'footer_layout' => 'minimal', 'spacing' => 'normal', 'buybox' => 'shadow', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on'],
    ];

    /** Page structure options (not colours): header, product cards, product page, details, footer, spacing. */
    public const LAYOUT = [
        'header' => ['classic', 'centered', 'compact'],
        'card' => ['classic', 'overlay', 'bordered', 'marketplace', 'minimal'],
        'product' => ['classic', 'thumbs_left', 'grid', 'stacked', 'wide', 'centered', 'showcase'],
        'buybox' => ['plain', 'card', 'shadow'],
        'details' => ['tabs', 'accordion'],
        'footer_layout' => ['columns', 'centered', 'minimal'],
        'spacing' => ['compact', 'normal', 'airy'],
        // v2.1: product photos (square / portrait / landscape / artwork on a wall), hover effect, animations
        'photo' => ['square', 'portrait', 'landscape', 'wall'],
        'hover' => ['swap', 'zoom', 'lift', 'none'],
        'motion' => ['on', 'off'],
    ];

    /** Settings that can be customised on top of a preset. */
    public const CUSTOM = ['accent', 'primary', 'bg', 'fonts', 'font_ar', 'buttons', 'cards', 'nav', 'footer', 'header', 'card', 'product', 'details', 'footer_layout', 'spacing', 'buybox', 'photo', 'hover', 'motion'];

    /** @var array<string,string>|null */
    private static ?array $current = null;

    /**
     * Active theme: preset values with the owner's customisations (or a staff preview).
     *
     * @return array<string,string>
     */
    public static function current(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }
        $key = self::validKey((string) setting('theme_preset', 'classic')) ?? 'classic';
        $custom = true;
        $preview = (string) (\App\Core\Request::current()?->query('theme_preview') ?? '');
        if ($preview !== '' && self::validKey($preview) !== null && function_exists('auth_user') && auth_user() !== null && can('pages.manage')) {
            $key = $preview;
            $custom = false; // the preview shows the preset as designed
        }
        $t = self::PRESETS[$key] + ['key' => $key];
        if ($custom) {
            foreach (self::CUSTOM as $k) {
                $v = trim((string) setting('theme_' . $k, ''));
                if ($v !== '' && self::validValue($k, $v)) {
                    $t[$k] = in_array($k, ['accent', 'primary', 'bg'], true) ? strtolower($v) : $v;
                }
            }
        }
        return self::$current = $t;
    }

    public static function forget(): void
    {
        self::$current = null;
    }

    public static function validKey(string $key): ?string
    {
        return isset(self::PRESETS[$key]) ? $key : null;
    }

    public static function validValue(string $field, string $v): bool
    {
        return match ($field) {
            'accent', 'primary', 'bg' => (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $v),
            'fonts' => isset(self::FONTS[$v]),
            'font_ar' => isset(self::FONTS_AR[$v]),
            'buttons' => isset(self::BUTTONS[$v]),
            'cards' => isset(self::CARDS[$v]),
            'nav', 'footer' => in_array($v, ['dark', 'light'], true),
            'header', 'card', 'product', 'details', 'footer_layout', 'spacing', 'buybox', 'photo', 'hover', 'motion' => in_array($v, self::LAYOUT[$field], true),
            default => false,
        };
    }

    /** body classes of the storefront */
    public static function bodyClass(): string
    {
        $t = self::current();
        return 'theme-' . $t['key'] . ' nav-' . $t['nav'] . ' footer-' . $t['footer'] . ' btn-' . $t['buttons'] . ' cards-' . $t['cards']
            . ' hdr-' . $t['header'] . ' card-' . $t['card'] . ' pdp-' . $t['product'] . ' ftr-' . $t['footer_layout'] . ' space-' . $t['spacing'] . ' buybox-' . $t['buybox']
            . ' photo-' . ($t['photo'] ?? 'square') . ' hover-' . ($t['hover'] ?? 'swap') . ' motion-' . ($t['motion'] ?? 'on');
    }

    public static function fontsUrl(?array $t = null): string
    {
        $t ??= self::current();
        $pair = self::FONTS[$t['fonts']] ?? self::FONTS['cormorant_inter'];
        $families = array_unique([$pair[0], $pair[2], self::FONTS_AR[$t['font_ar']] ?? 'Tajawal']);
        return 'https://fonts.googleapis.com/css2?' . implode('&', array_map(fn ($f) => 'family=' . self::FAMILY_SPEC[$f], $families)) . '&display=swap';
    }

    /** CSS variables of the theme (inserted in the page head). */
    public static function css(?array $t = null): string
    {
        $t ??= self::current();
        [$display, $displayFallback, $body, $bodyFallback, $weight] = self::FONTS[$t['fonts']] ?? self::FONTS['cormorant_inter'];
        $ar = self::FONTS_AR[$t['font_ar']] ?? 'Tajawal';
        $accent = $t['accent'];
        $primary = $t['primary'];
        $bg = $t['bg'];
        $darkNav = $t['nav'] === 'dark';
        $darkFooter = $t['footer'] === 'dark';
        [$card, $cardLg] = self::CARDS[$t['cards']] ?? self::CARDS['sharp'];
        $vars = [
            '--bwa-black' => $primary,
            '--bwa-black-soft' => self::mix($primary, '#ffffff', .1),
            '--bwa-gold' => $accent,
            '--bwa-gold-dark' => self::mix($accent, '#000000', .18),
            '--bwa-gold-light' => self::mix($accent, '#ffffff', .62),
            '--bwa-gold-tint' => self::mix($accent, '#ffffff', .88),
            '--bwa-bg' => $bg,
            '--bwa-text' => $t['text'],
            '--bwa-muted' => $t['muted'],
            '--bwa-line' => $t['line'],
            '--bwa-on-accent' => self::onAccent($accent, $primary),
            '--bwa-accent-rgb' => implode(', ', self::rgb($accent)),
            '--bs-primary-rgb' => implode(', ', self::rgb($primary)),
            '--bs-link-color-rgb' => implode(', ', self::rgb($primary)),
            '--bs-link-hover-color-rgb' => implode(', ', self::rgb(self::mix($accent, '#000000', .18))),
            '--bs-focus-ring-color' => 'rgba(' . implode(', ', self::rgb($accent)) . ', .35)',
            '--bwa-radius' => $card,
            '--bwa-radius-lg' => $cardLg,
            '--bwa-card-radius' => $cardLg,
            '--bwa-btn-radius' => self::BUTTONS[$t['buttons']] ?? '2px',
            '--bwa-btn-transform' => $t['caps'] === '1' ? 'uppercase' : 'none',
            '--bwa-btn-spacing' => $t['caps'] === '1' ? '.08em' : '.01em',
            '--bwa-heading-weight' => (string) $weight,
            '--bwa-topbar-bg' => $primary,
            '--bwa-nav-bg' => $darkNav ? $primary : '#ffffff',
            '--bwa-nav-text' => $darkNav ? '#ffffff' : $t['text'],
            '--bwa-nav-border' => $darkNav ? 'transparent' : $t['line'],
            '--bwa-footer-bg' => $darkFooter ? $primary : self::mix($accent, $bg, .93),
            '--bwa-footer-text' => $darkFooter ? 'rgba(255, 255, 255, .72)' : $t['muted'],
            '--bwa-footer-head' => $darkFooter ? '#ffffff' : $t['text'],
            '--bwa-footer-line' => $darkFooter ? 'rgba(255, 255, 255, .08)' : $t['line'],
            '--bwa-font-display' => '"' . $display . '", ' . $displayFallback,
            '--bwa-font-body' => '"' . $body . '", system-ui, -apple-system, "Segoe UI", Roboto, ' . $bodyFallback,
        ];
        $out = ':root{';
        foreach ($vars as $k => $v) {
            $out .= $k . ':' . $v . ';';
        }
        $out .= '}html[dir="rtl"]{--bwa-font-display:"' . $ar . '", "Segoe UI", sans-serif;--bwa-font-body:"' . $ar . '", "Segoe UI", sans-serif;}';
        return $out;
    }

    // ------------------------------------------------------------------ colour helpers

    /** @return array{0:int,1:int,2:int} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /** Mix $a towards $b ($ratio 0 → a, 1 → b). */
    public static function mix(string $a, string $b, float $ratio): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);
        $out = '#';
        for ($i = 0; $i < 3; $i++) {
            $out .= str_pad(dechex((int) round($x[$i] + ($y[$i] - $x[$i]) * $ratio)), 2, '0', STR_PAD_LEFT);
        }
        return $out;
    }

    /** Relative luminance (0 black … 1 white). */
    public static function luminance(string $hex): float
    {
        $c = array_map(function (int $v): float {
            $s = $v / 255;
            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    /** Text colour on the accent colour: the dark colour or white, whichever reads better. */
    public static function onAccent(string $accent, string $primary): string
    {
        return self::contrast($primary, $accent) >= self::contrast('#ffffff', $accent) ? $primary : '#ffffff';
    }

    /** WCAG contrast ratio between two colours. */
    public static function contrast(string $a, string $b): float
    {
        $l1 = self::luminance($a);
        $l2 = self::luminance($b);
        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }
}
