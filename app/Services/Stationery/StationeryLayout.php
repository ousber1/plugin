<?php
declare(strict_types=1);

namespace App\Services\Stationery;

/**
 * Mise en page d'un document (JSON) : format, fond perdu, zone de sécurité, recto / verso, éléments.
 * Toutes les mesures sont en millimètres, origine en haut à gauche du format fini (le fond perdu est en dehors).
 * Tout ce qui vient du navigateur passe par normalize() : types, bornes, couleurs, textes limités.
 */
final class StationeryLayout
{
    public const TYPES = ['text', 'rect', 'ellipse', 'line', 'image', 'qrcode', 'barcode', 'table'];
    public const MAX_ELEMENTS = 400;
    public const MAX_FIELDS = 10;

    /** Champs dynamiques {{…}} proposés dans le studio. */
    public const FIELDS = [
        'company_name', 'company_name_ar', 'company_activity', 'company_activity_ar', 'company_address', 'company_address_ar', 'company_city',
        'company_phone', 'company_phone2', 'company_email', 'company_website', 'company_ice', 'company_if', 'company_rc', 'company_patente',
        'company_cnss', 'company_logo', 'company_facebook', 'company_instagram', 'company_linkedin', 'company_whatsapp',
        'authorized_contact', 'customer_name', 'customer_address', 'customer_phone',
        'document_number', 'date', 'qr_code', 'barcode', 'page', 'pages', 'copy_label', 'copy_label_ar',
        'medical_title', 'medical_specialty', 'medical_registration',
    ];

    public static function blank(float $w, float $h, int $sides = 1): array
    {
        $pages = [['name' => 'Recto', 'bg' => null, 'elements' => []]];
        if ($sides === 2) {
            $pages[] = ['name' => 'Verso', 'bg' => null, 'elements' => []];
        }
        return ['page' => ['format' => 'custom', 'w' => $w, 'h' => $h, 'orientation' => $w > $h ? 'landscape' : 'portrait', 'bleed' => 3.0,
            'safe' => 5.0, 'sides' => $sides, 'page_numbers' => false, 'crop_marks' => true], 'pages' => $pages, 'fields' => [],
            'qr_content' => '{{company_website}}', 'barcode_content' => '{{document_number}}'];
    }

    private static function num(mixed $v, float $min, float $max, float $def): float
    {
        return is_numeric($v) ? round(max($min, min($max, (float) $v)), 2) : $def;
    }

    private static function str(mixed $v, int $max): string
    {
        $s = is_scalar($v) ? (string) $v : '';
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        return mb_substr($s, 0, $max);
    }

    public static function color(mixed $c, bool $allowNull = true): ?string
    {
        if (!is_string($c) || $c === '' || $c === 'none' || $c === 'transparent') {
            return $allowNull ? null : '#000000';
        }
        if (in_array($c, ['brand', 'brand2'], true)) {
            return $c;
        }
        return preg_match('/^#[0-9a-f]{6}$/i', $c) ? strtolower($c) : ($allowNull ? null : '#000000');
    }

    private static function pick(mixed $v, array $allowed, string $def): string
    {
        return is_string($v) && in_array($v, $allowed, true) ? $v : $def;
    }

    private static function font(mixed $f): string
    {
        return is_string($f) && (in_array($f, ['sans', 'serif', 'mono'], true) || preg_match('/^cf_\d{1,6}$/', $f)) ? $f : 'sans';
    }

    public static function normalize(array $in): array
    {
        $pg = is_array($in['page'] ?? null) ? $in['page'] : [];
        $format = is_string($pg['format'] ?? null) && (isset(StationeryCatalog::FORMATS[$pg['format']]) || $pg['format'] === 'custom') ? $pg['format'] : 'custom';
        $orientation = self::pick($pg['orientation'] ?? null, ['portrait', 'landscape'], 'portrait');
        [$w, $h] = StationeryCatalog::size($format, (float) ($pg['w'] ?? 210), (float) ($pg['h'] ?? 297), $orientation);
        $sides = (int) ($pg['sides'] ?? 1) === 2 ? 2 : 1;
        $page = [
            'format' => $format, 'w' => $w, 'h' => $h, 'orientation' => $w > $h ? 'landscape' : 'portrait',
            'bleed' => self::num($pg['bleed'] ?? 3, 0, 10, 3), 'safe' => self::num($pg['safe'] ?? 5, 0, 30, 5), 'sides' => $sides,
            'page_numbers' => !empty($pg['page_numbers']), 'crop_marks' => !isset($pg['crop_marks']) || !empty($pg['crop_marks']),
        ];
        $pages = [];
        $count = 0;
        foreach (array_slice(array_values(is_array($in['pages'] ?? null) ? $in['pages'] : []), 0, $sides) as $i => $p) {
            $els = [];
            foreach (is_array($p['elements'] ?? null) ? $p['elements'] : [] as $e) {
                if (!is_array($e) || $count >= self::MAX_ELEMENTS) {
                    continue;
                }
                $n = self::element($e, $w, $h);
                if ($n) {
                    $els[] = $n;
                    $count++;
                }
            }
            $pages[] = ['name' => self::str($p['name'] ?? ($i ? 'Verso' : 'Recto'), 40) ?: ($i ? 'Verso' : 'Recto'), 'bg' => self::color($p['bg'] ?? null), 'elements' => $els];
        }
        while (count($pages) < $sides) {
            $pages[] = ['name' => count($pages) ? 'Verso' : 'Recto', 'bg' => null, 'elements' => []];
        }
        $fields = [];
        foreach (is_array($in['fields'] ?? null) ? $in['fields'] : [] as $k => $f) {
            if (count($fields) >= self::MAX_FIELDS || !is_array($f) || !preg_match('/^custom_field_(\d{1,2})$/', (string) $k, $m) || (int) $m[1] < 1 || (int) $m[1] > self::MAX_FIELDS) {
                continue;
            }
            $fields[$k] = ['label' => self::str($f['label'] ?? $k, 80) ?: $k, 'label_ar' => self::str($f['label_ar'] ?? '', 80),
                'default' => self::str($f['default'] ?? '', 500), 'portal' => !isset($f['portal']) || !empty($f['portal'])];
        }
        return ['page' => $page, 'pages' => $pages, 'fields' => $fields,
            'qr_content' => self::str($in['qr_content'] ?? '{{company_website}}', 500),
            'barcode_content' => self::str($in['barcode_content'] ?? '{{document_number}}', 80)];
    }

    private static function element(array $e, float $pw, float $ph): ?array
    {
        $type = $e['type'] ?? '';
        if (!in_array($type, self::TYPES, true)) {
            return null;
        }
        $p = is_array($e['props'] ?? null) ? $e['props'] : [];
        $out = [
            'id' => is_string($e['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,24}$/', $e['id']) ? $e['id'] : 'e' . bin2hex(random_bytes(4)),
            'type' => $type, 'name' => self::str($e['name'] ?? '', 60),
            'x' => self::num($e['x'] ?? 0, -$pw, $pw * 2, 0), 'y' => self::num($e['y'] ?? 0, -$ph, $ph * 2, 0),
            'w' => self::num($e['w'] ?? 20, 0.2, 2400, 20), 'h' => self::num($e['h'] ?? 10, 0.2, 2400, 10),
            'rot' => self::num($e['rot'] ?? 0, -360, 360, 0),
            'locked' => !empty($e['locked']), 'hidden' => !empty($e['hidden']),
            'group' => is_string($e['group'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,24}$/', $e['group']) ? $e['group'] : null,
        ];
        $text = static fn(array $p): array => [
            'size' => self::num($p['size'] ?? 10, 3, 300, 10), 'bold' => !empty($p['bold']), 'italic' => !empty($p['italic']), 'upper' => !empty($p['upper']),
            'font' => self::font($p['font'] ?? 'sans'), 'color' => self::color($p['color'] ?? '#222222', false),
            'align' => self::pick($p['align'] ?? null, ['left', 'center', 'right', 'start'], 'left'),
            'valign' => self::pick($p['valign'] ?? null, ['top', 'middle', 'bottom'], 'top'),
            'dir' => self::pick($p['dir'] ?? null, ['auto', 'ltr', 'rtl'], 'auto'), 'lh' => self::num($p['lh'] ?? 1.2, 0.8, 3, 1.2),
            'pad' => self::num($p['pad'] ?? 0, 0, 30, 0), 'fit' => !empty($p['fit']),
        ];
        $out['props'] = match ($type) {
            'text' => ['text' => self::str($p['text'] ?? '', 5000)] + $text($p) + ['bg' => self::color($p['bg'] ?? null), 'border' => self::color($p['border'] ?? null),
                'border_w' => self::num($p['border_w'] ?? 0.3, 0, 10, 0.3), 'radius' => self::num($p['radius'] ?? 0, 0, 100, 0)],
            'rect' => ['fill' => self::color($p['fill'] ?? null), 'stroke' => self::color($p['stroke'] ?? null), 'stroke_w' => self::num($p['stroke_w'] ?? 0.3, 0, 20, 0.3),
                'radius' => self::num($p['radius'] ?? 0, 0, 200, 0), 'dash' => self::pick($p['dash'] ?? null, ['solid', 'dashed', 'dotted'], 'solid')],
            'ellipse' => ['fill' => self::color($p['fill'] ?? null), 'stroke' => self::color($p['stroke'] ?? null), 'stroke_w' => self::num($p['stroke_w'] ?? 0.3, 0, 20, 0.3)],
            'line' => ['stroke' => self::color($p['stroke'] ?? '#333333', false), 'stroke_w' => self::num($p['stroke_w'] ?? 0.3, 0.05, 20, 0.3),
                'orient' => self::pick($p['orient'] ?? null, ['h', 'v'], 'h'), 'dash' => self::pick($p['dash'] ?? null, ['solid', 'dashed', 'dotted'], 'solid')],
            'image' => ['src' => is_string($p['src'] ?? null) && ($p['src'] === 'logo' || preg_match('/^asset:[a-f0-9]{32}\.(png|jpg|webp)$/', $p['src'])) ? $p['src'] : 'logo',
                'fit' => self::pick($p['fit'] ?? null, ['contain', 'cover', 'stretch'], 'contain'), 'align' => self::pick($p['align'] ?? null, ['left', 'center', 'right'], 'center'),
                'border' => self::color($p['border'] ?? null), 'border_w' => self::num($p['border_w'] ?? 0.3, 0, 10, 0.3), 'radius' => self::num($p['radius'] ?? 0, 0, 100, 0)],
            'qrcode' => ['content' => self::str($p['content'] ?? '{{qr_code}}', 500) ?: '{{qr_code}}', 'color' => self::color($p['color'] ?? '#000000', false)],
            'barcode' => ['content' => self::str($p['content'] ?? '{{barcode}}', 80) ?: '{{barcode}}', 'color' => self::color($p['color'] ?? '#000000', false), 'text' => !isset($p['text']) || !empty($p['text'])],
            'table' => self::table($p),
        };
        return $out;
    }

    private static function table(array $p): array
    {
        $cols = [];
        foreach (array_slice(is_array($p['columns'] ?? null) ? $p['columns'] : [], 0, 12) as $c) {
            if (is_array($c)) {
                $cols[] = ['label' => self::str($c['label'] ?? '', 60), 'w' => self::num($c['w'] ?? 20, 1, 100, 20),
                    'align' => self::pick($c['align'] ?? null, ['left', 'center', 'right'], 'left'), 'key' => 'custom'];
            }
        }
        if (!$cols) {
            $cols = [['label' => 'Désignation', 'w' => 60, 'align' => 'left', 'key' => 'custom'], ['label' => 'Qté', 'w' => 15, 'align' => 'center', 'key' => 'custom'],
                ['label' => 'P.U.', 'w' => 20, 'align' => 'right', 'key' => 'custom'], ['label' => 'Montant', 'w' => 25, 'align' => 'right', 'key' => 'custom']];
        }
        return ['columns' => $cols, 'rows' => (int) self::num($p['rows'] ?? 8, 1, 60, 8), 'row_h' => self::num($p['row_h'] ?? 7, 3, 40, 7),
            'header_h' => self::num($p['header_h'] ?? 7, 3, 40, 7), 'size' => self::num($p['size'] ?? 8, 4, 30, 8), 'font' => self::font($p['font'] ?? 'sans'),
            'border' => self::color($p['border'] ?? '#8a9099', false), 'border_w' => self::num($p['border_w'] ?? 0.25, 0.05, 5, 0.25),
            'header_bg' => self::color($p['header_bg'] ?? 'brand'), 'header_color' => self::color($p['header_color'] ?? '#ffffff', false),
            'stripe' => self::color($p['stripe'] ?? null), 'row_lines' => self::pick($p['row_lines'] ?? null, ['solid', 'dotted'], 'solid'), 'auto_calc' => false];
    }

    /** Champs {{…}} utilisés dans une mise en page (textes, QR, codes-barres, contenus globaux). */
    public static function usedFields(array $layout): array
    {
        $s = ($layout['qr_content'] ?? '') . ' ' . ($layout['barcode_content'] ?? '');
        foreach ($layout['pages'] as $p) {
            foreach ($p['elements'] as $e) {
                $s .= ' ' . ($e['props']['text'] ?? '') . ' ' . ($e['props']['content'] ?? '');
                if ($e['type'] === 'image' && ($e['props']['src'] ?? '') === 'logo') {
                    $s .= ' {{company_logo}}';
                }
            }
        }
        preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/', $s, $m);
        return array_values(array_unique($m[1]));
    }

    /** Remplace les {{champs}} par leurs valeurs ; un champ inconnu reste visible pour être repéré au contrôle. */
    public static function resolve(string $text, array $values): string
    {
        if (!str_contains($text, '{{')) {
            return $text;
        }
        $lines = preg_split('/\r?\n/', $text);
        foreach ($lines as &$line) {
            $empty = false;
            $line = (string) preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/', static function ($m) use ($values, &$empty) {
                if (!array_key_exists($m[1], $values)) {
                    return $m[0];
                }
                $v = (string) $values[$m[1]];
                if (trim($v) === '') {
                    $empty = true;
                }
                return $v;
            }, $line);
            if ($empty) {
                $line = self::tidy($line);
            }
        }
        unset($line);
        return implode("\n", $lines);
    }

    /** Retire les segments vides (« IF : », « — ») laissés par des champs non renseignés dans une ligne « a · b — c ». */
    public static function tidy(string $line): string
    {
        $parts = preg_split('/(\s+[·—|•]\s+|\s*[·—|•]\s*$|^\s*[·—|•]\s*)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        $sep = '';
        for ($i = 0; $i < count($parts); $i += 2) {
            $seg = trim($parts[$i]);
            if ($seg !== '' && !preg_match('/^[^:]{1,24}:$/u', $seg)) {
                $out .= ($out === '' ? '' : ($sep !== '' ? $sep : ' · ')) . $seg;
            }
            $sep = isset($parts[$i + 1]) && trim($parts[$i + 1]) !== '' ? ' ' . trim($parts[$i + 1]) . ' ' : $sep;
        }
        return $out;
    }

    /** Applique un profil client à une mise en page : couleurs de marque et police préférée sur les éléments marqués « marque ». */
    public static function applyFont(array $layout, string $font): array
    {
        if ($font === 'sans' || !preg_match('/^(serif|mono|cf_\d+)$/', $font)) {
            return $layout;
        }
        foreach ($layout['pages'] as &$p) {
            foreach ($p['elements'] as &$e) {
                if ($e['type'] === 'text' && ($e['props']['font'] ?? 'sans') === 'sans') {
                    $e['props']['font'] = $font;
                }
            }
            unset($e);
        }
        unset($p);
        return $layout;
    }
}
