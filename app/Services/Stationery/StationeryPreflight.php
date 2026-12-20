<?php
declare(strict_types=1);

namespace App\Services\Stationery;

/**
 * Contrôle avant impression d'une création : format, fond perdu, zone de sécurité, champs vides ou inconnus,
 * numérotation, images manquantes ou en basse résolution, texte qui déborde, recto / verso, données médicales.
 * Les couleurs sont saisies en RVB : le rapport le signale toujours (pas de promesse de CMJN exact).
 */
final class StationeryPreflight
{
    /**
     * @param array $renderWarnings avertissements du moteur PDF (overflow:id, image:id, lowres:id:dpi)
     * @return array{issues:list<array{level:string,code:string,message:string,page:int|null,element:string|null}>, score:int, errors:int, warnings:int}
     */
    public static function check(array $design, array $layout, array $values, ?array $profile, array $renderWarnings = []): array
    {
        $issues = [];
        $add = static function (string $level, string $code, array $vars = [], ?int $page = null, ?string $el = null) use (&$issues): void {
            $issues[] = ['level' => $level, 'code' => $code, 'message' => t('st.pf.' . $code, $vars), 'page' => $page, 'element' => $el];
        };
        $pg = $layout['page'];
        $w = (float) $pg['w'];
        $h = (float) $pg['h'];
        $b = (float) $pg['bleed'];
        $safe = (float) $pg['safe'];
        $type = $design['type'] ?? [];
        $names = [];
        foreach ($layout['pages'] as $pi => $p) {
            foreach ($p['elements'] as $e) {
                $names[$e['id']] = [$pi + 1, $e['name'] ?: t('st.el.' . $e['type'])];
            }
        }
        // Format
        if (!empty($type) && (abs($w - (float) $type['width_mm']) > 0.5 || abs($h - (float) $type['height_mm']) > 0.5)) {
            $add('warning', 'size_differs', ['w' => self::f($w), 'h' => self::f($h), 'tw' => self::f((float) $type['width_mm']), 'th' => self::f((float) $type['height_mm'])]);
        }
        if ($b < 2) {
            $add('warning', 'bleed_small', ['b' => self::f($b)]);
        }
        $usesBleed = false;
        foreach ($layout['pages'] as $pi => $p) {
            $n = $pi + 1;
            $visible = array_values(array_filter($p['elements'], static fn($e) => empty($e['hidden'])));
            if (!$visible) {
                $add($pi === 0 ? 'error' : 'warning', 'page_empty', ['p' => $p['name']], $n);
            }
            foreach ($visible as $e) {
                $name = $e['name'] ?: t('st.el.' . $e['type']);
                $x2 = $e['x'] + $e['w'];
                $y2 = $e['y'] + $e['h'];
                if ($x2 <= 0 || $y2 <= 0 || $e['x'] >= $w || $e['y'] >= $h) {
                    $add('error', 'outside', ['e' => $name], $n, $e['id']);
                    continue;
                }
                $isFill = in_array($e['type'], ['rect', 'image', 'ellipse'], true);
                $crossesTrim = $e['x'] < -0.01 || $e['y'] < -0.01 || $x2 > $w + 0.01 || $y2 > $h + 0.01;
                if ($crossesTrim) {
                    $usesBleed = true;
                    // Un aplat qui dépasse doit aller jusqu'au bout du fond perdu, sinon un filet blanc apparaît à la coupe
                    $short = ($e['x'] < 0 && $e['x'] > -$b + 0.01) || ($e['y'] < 0 && $e['y'] > -$b + 0.01) || ($x2 > $w && $x2 < $w + $b - 0.01) || ($y2 > $h && $y2 < $h + $b - 0.01);
                    if ($isFill && $short && abs((float) $e['rot']) < 0.01) {
                        $add('warning', 'bleed_short', ['e' => $name, 'b' => self::f($b)], $n, $e['id']);
                    }
                    if (!$isFill) {
                        $add('error', 'cut_off', ['e' => $name], $n, $e['id']);
                    }
                } elseif (in_array($e['type'], ['text', 'qrcode', 'barcode', 'table'], true)
                    && ($e['x'] < $safe - 0.01 || $e['y'] < $safe - 0.01 || $x2 > $w - $safe + 0.01 || $y2 > $h - $safe + 0.01)) {
                    $add('warning', 'outside_safe', ['e' => $name, 's' => self::f($safe)], $n, $e['id']);
                }
                if ($e['type'] === 'text' && trim((string) $e['props']['text']) === '') {
                    $add('warning', 'text_empty', ['e' => $name], $n, $e['id']);
                }
                if ($e['type'] === 'text' && (float) $e['props']['size'] < 5) {
                    $add('warning', 'text_small', ['e' => $name, 's' => self::f((float) $e['props']['size'])], $n, $e['id']);
                }
                if ($e['type'] === 'qrcode' && min($e['w'], $e['h']) < 12) {
                    $add('warning', 'qr_small', ['e' => $name], $n, $e['id']);
                }
                if ($e['type'] === 'image' && $e['props']['src'] === 'logo' && empty($values['_logo'])) {
                    $add('warning', 'logo_missing', [], $n, $e['id']);
                }
            }
        }
        // Champs dynamiques : inconnus ou vides
        $known = array_merge(StationeryLayout::FIELDS, array_keys($layout['fields']));
        foreach (StationeryLayout::usedFields($layout) as $f) {
            if (!in_array($f, $known, true)) {
                $add('error', 'field_unknown', ['f' => '{{' . $f . '}}']);
            } elseif (!in_array($f, ['document_number', 'barcode', 'qr_code', 'page', 'pages', 'copy_label', 'copy_label_ar', 'date', 'company_logo'], true)
                && trim((string) ($values[$f] ?? '')) === '') {
                $add(str_starts_with($f, 'medical_') ? 'error' : 'warning', 'field_empty', ['f' => '{{' . $f . '}}']);
            }
        }
        $used = StationeryLayout::usedFields($layout);
        if (!empty($type['is_numbered']) && !in_array('document_number', $used, true) && !in_array('barcode', $used, true)) {
            $add('error', 'number_missing');
        }
        if (!empty($type['is_numbered']) && empty($design['numbering_id'])) {
            $add('warning', 'series_missing');
        }
        if ((int) $pg['sides'] === 2 && count($layout['pages']) < 2) {
            $add('error', 'verso_missing');
        }
        // Moteur de rendu
        foreach ($renderWarnings as $wn) {
            $parts = explode(':', (string) $wn);
            $el = $names[$parts[1] ?? ''] ?? [null, $parts[1] ?? ''];
            match ($parts[0]) {
                'overflow' => $add('warning', 'overflow', ['e' => $el[1]], $el[0], $parts[1] ?? null),
                'image' => $add('error', 'image_missing', ['e' => $el[1]], $el[0], $parts[1] ?? null),
                'lowres' => $add((int) ($parts[2] ?? 0) < 150 ? 'warning' : 'info', 'lowres', ['e' => $el[1], 'dpi' => (int) ($parts[2] ?? 0)], $el[0], $parts[1] ?? null),
                default => null,
            };
        }
        // Médical : jamais sans professionnel vérifié
        if (!empty($type['is_medical']) && !StationeryProfiles::medicalVerified($profile)) {
            $add('error', 'medical_unverified');
        }
        if ($usesBleed && $b <= 0) {
            $add('error', 'bleed_needed');
        }
        $add('info', 'rgb');
        $errors = count(array_filter($issues, static fn($i) => $i['level'] === 'error'));
        $warnings = count(array_filter($issues, static fn($i) => $i['level'] === 'warning'));
        return ['issues' => $issues, 'errors' => $errors, 'warnings' => $warnings, 'score' => max(0, 100 - 25 * $errors - 5 * $warnings)];
    }

    private static function f(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',');
    }
}
