<?php
declare(strict_types=1);

namespace App\Services\Serial;

/**
 * Imposition de copies identiques sur une feuille (mm, origine en haut à gauche).
 *
 * Chaque copie occupe sa taille finie + fond perdu de chaque côté ; la gouttière sépare les zones de fond perdu.
 * Le calcul compare : grille droite, grille tournée de 90°, et grilles mixtes (grille principale + bande de copies
 * tournées dans la chute à droite ou en bas). Le meilleur nombre de copies l'emporte (à égalité : moins de chute
 * de découpe, puis sans rotation). Lignes et colonnes peuvent être imposées. Les positions manuelles sont
 * vérifiées (dans la zone imprimable, sans chevauchement).
 *
 * Emplacement : ['x', 'y' (coin haut-gauche du format fini), 'w', 'h' (format fini posé), 'rot' (0 | 90)].
 */
final class SheetLayout
{
    public const ORDERS = ['rows', 'columns', 'cut_stack'];

    /**
     * @param array $o sheet_w, sheet_h, item_w, item_h, bleed, gutter_x, gutter_y, margin_top/right/bottom/left,
     *                 rotation (auto | none | force), rows, cols (0 = automatique)
     */
    public static function compute(array $o): array
    {
        $sw = (float) $o['sheet_w'];
        $sh = (float) $o['sheet_h'];
        $iw = (float) $o['item_w'];
        $ih = (float) $o['item_h'];
        $b = max(0.0, (float) ($o['bleed'] ?? 0));
        $gx = max(0.0, (float) ($o['gutter_x'] ?? 0));
        $gy = max(0.0, (float) ($o['gutter_y'] ?? $gx));
        $mt = max(0.0, (float) ($o['margin_top'] ?? 5));
        $mr = max(0.0, (float) ($o['margin_right'] ?? 5));
        $mb = max(0.0, (float) ($o['margin_bottom'] ?? 5));
        $ml = max(0.0, (float) ($o['margin_left'] ?? 5));
        $rot = $o['rotation'] ?? 'auto';
        $rows = max(0, (int) ($o['rows'] ?? 0));
        $cols = max(0, (int) ($o['cols'] ?? 0));
        if ($sw <= 0 || $sh <= 0 || $iw <= 0 || $ih <= 0) {
            throw new \DomainException('Dimensions de feuille ou de copie invalides.');
        }
        $aw = $sw - $ml - $mr;
        $ah = $sh - $mt - $mb;
        $area = ['x' => $ml, 'y' => $mt, 'w' => $aw, 'h' => $ah];

        $candidates = [];
        $grid = static function (float $w, float $h, int $rot, float $ox, float $oy, float $availW, float $availH, int $fr = 0, int $fc = 0) use ($b, $gx, $gy): array {
            $cw = $w + 2 * $b;
            $ch = $h + 2 * $b;
            $nc = $fc ?: (int) floor(($availW + $gx + 1e-6) / ($cw + $gx));
            $nr = $fr ?: (int) floor(($availH + $gy + 1e-6) / ($ch + $gy));
            if ($cw > $availW + 1e-6 || $ch > $availH + 1e-6) {
                return ['slots' => [], 'cols' => 0, 'rows' => 0, 'used_w' => 0, 'used_h' => 0];
            }
            $nc = max(0, $nc);
            $nr = max(0, $nr);
            if (($fc || $fr) && ($nc * $cw + max(0, $nc - 1) * $gx > $availW + 1e-6 || $nr * $ch + max(0, $nr - 1) * $gy > $availH + 1e-6)) {
                return ['slots' => [], 'cols' => 0, 'rows' => 0, 'used_w' => 0, 'used_h' => 0];
            }
            $slots = [];
            for ($r = 0; $r < $nr; $r++) {
                for ($c = 0; $c < $nc; $c++) {
                    $slots[] = ['x' => round($ox + $c * ($cw + $gx) + $b, 3), 'y' => round($oy + $r * ($ch + $gy) + $b, 3), 'w' => $w, 'h' => $h, 'rot' => $rot];
                }
            }
            return ['slots' => $slots, 'cols' => $nc, 'rows' => $nr,
                'used_w' => $nc ? $nc * $cw + ($nc - 1) * $gx : 0, 'used_h' => $nr ? $nr * $ch + ($nr - 1) * $gy : 0];
        };

        $fixed = $rows > 0 || $cols > 0;
        $centerOf = static function (array $g) use ($ml, $mt, $aw, $ah): array {
            return [$ml + max(0, ($aw - $g['used_w']) / 2), $mt + max(0, ($ah - $g['used_h']) / 2)];
        };
        if ($rot !== 'force') {
            $g = $grid($iw, $ih, 0, $ml, $mt, $aw, $ah, $rows, $cols);
            $candidates[] = ['name' => 'grid', 'g' => $g, 'extra' => [], 'rotated' => 0];
        }
        if ($rot !== 'none' && abs($iw - $ih) > 1e-6) {
            $g = $grid($ih, $iw, 90, $ml, $mt, $aw, $ah, $rows, $cols);
            $candidates[] = ['name' => 'grid90', 'g' => $g, 'extra' => [], 'rotated' => count($g['slots'])];
        } elseif ($rot === 'force') {
            $g = $grid($iw, $ih, 90, $ml, $mt, $aw, $ah, $rows, $cols);
            $candidates[] = ['name' => 'grid90', 'g' => $g, 'extra' => [], 'rotated' => count($g['slots'])];
        }
        // Grilles mixtes : bande tournée dans la chute de droite ou du bas (rotation automatique, sans grille imposée)
        if ($rot === 'auto' && !$fixed && abs($iw - $ih) > 1e-6) {
            foreach ([[$iw, $ih, $ih, $iw, 90], [$ih, $iw, $iw, $ih, 0]] as [$w1, $h1, $w2, $h2, $r2]) {
                $r1 = $r2 === 90 ? 0 : 90;
                $main = $grid($w1, $h1, $r1, $ml, $mt, $aw, $ah);
                if (!$main['slots']) {
                    continue;
                }
                // À droite
                $restW = $aw - $main['used_w'] - $gx;
                if ($restW > 0) {
                    $side = $grid($w2, $h2, $r2, $ml + $main['used_w'] + $gx, $mt, $restW, $ah);
                    if ($side['slots']) {
                        $candidates[] = ['name' => 'mixed_right', 'g' => $main, 'extra' => $side['slots'], 'rotated' => $r1 === 90 ? count($main['slots']) : count($side['slots']),
                            'used_w' => $main['used_w'] + $gx + $side['used_w'], 'used_h' => max($main['used_h'], $side['used_h'])];
                    }
                }
                $restH = $ah - $main['used_h'] - $gy;
                if ($restH > 0) {
                    $bottom = $grid($w2, $h2, $r2, $ml, $mt + $main['used_h'] + $gy, $aw, $restH);
                    if ($bottom['slots']) {
                        $candidates[] = ['name' => 'mixed_bottom', 'g' => $main, 'extra' => $bottom['slots'], 'rotated' => $r1 === 90 ? count($main['slots']) : count($bottom['slots']),
                            'used_w' => max($main['used_w'], $bottom['used_w']), 'used_h' => $main['used_h'] + $gy + $bottom['used_h']];
                    }
                }
            }
        }
        $best = null;
        foreach ($candidates as $c) {
            $c['count'] = count($c['g']['slots']) + count($c['extra']);
            if ($best === null || $c['count'] > $best['count'] || ($c['count'] === $best['count'] && $c['rotated'] < $best['rotated'])) {
                $best = $c;
            }
        }
        if ((!$best || $best['count'] === 0) && $fixed) {
            throw new \DomainException(sprintf('La grille imposée (%s lignes × %s colonnes) ne tient pas sur la feuille %.0f × %.0f mm.', $rows ?: 'auto', $cols ?: 'auto', $sw, $sh));
        }
        if (!$best || $best['count'] === 0) {
            throw new \DomainException(sprintf('Le format %.1f × %.1f mm (fond perdu compris) ne tient pas sur la feuille %.0f × %.0f mm avec ces marges.', $iw + 2 * $b, $ih + 2 * $b, $sw, $sh));
        }
        $slots = array_merge($best['g']['slots'], $best['extra']);
        // Centrage du bloc dans la zone imprimable (grilles simples)
        if (!$best['extra']) {
            [$cx, $cy] = $centerOf($best['g']);
            $dx = $cx - $ml;
            $dy = $cy - $mt;
            foreach ($slots as &$s) {
                $s['x'] = round($s['x'] + $dx, 3);
                $s['y'] = round($s['y'] + $dy, 3);
            }
            unset($s);
        }
        return self::summarize($o, $slots, $best['name'], $best['g']['rows'], $best['g']['cols'], $area);
    }

    /** Statistiques d'une disposition (utilisation, chute). */
    public static function summarize(array $o, array $slots, string $method, int $rows, int $cols, ?array $area = null): array
    {
        $sw = (float) $o['sheet_w'];
        $sh = (float) $o['sheet_h'];
        $iw = (float) $o['item_w'];
        $ih = (float) $o['item_h'];
        $n = count($slots);
        $used = $n * $iw * $ih;
        $sheet = $sw * $sh;
        return [
            'slots' => array_values($slots), 'per_sheet' => $n, 'method' => $method, 'rows' => $rows, 'cols' => $cols,
            'sheet_w' => $sw, 'sheet_h' => $sh, 'item_w' => $iw, 'item_h' => $ih, 'bleed' => (float) ($o['bleed'] ?? 0),
            'area' => $area ?? ['x' => (float) ($o['margin_left'] ?? 5), 'y' => (float) ($o['margin_top'] ?? 5),
                'w' => $sw - (float) ($o['margin_left'] ?? 5) - (float) ($o['margin_right'] ?? 5), 'h' => $sh - (float) ($o['margin_top'] ?? 5) - (float) ($o['margin_bottom'] ?? 5)],
            'utilization' => $sheet > 0 ? round($used / $sheet * 100, 2) : 0,
            'waste' => $sheet > 0 ? round(100 - $used / $sheet * 100, 2) : 0,
            'rotated' => count(array_filter($slots, static fn($s) => (int) $s['rot'] === 90)),
        ];
    }

    /**
     * Vérifie des positions manuelles (format fini posé + fond perdu) : dans la zone imprimable, sans chevauchement.
     * @return array normalisées
     */
    public static function validateManual(array $o, array $slots): array
    {
        $iw = (float) $o['item_w'];
        $ih = (float) $o['item_h'];
        $b = max(0.0, (float) ($o['bleed'] ?? 0));
        $sw = (float) $o['sheet_w'];
        $sh = (float) $o['sheet_h'];
        $ml = (float) ($o['margin_left'] ?? 5);
        $mt = (float) ($o['margin_top'] ?? 5);
        $mr = (float) ($o['margin_right'] ?? 5);
        $mb = (float) ($o['margin_bottom'] ?? 5);
        if (count($slots) < 1 || count($slots) > 500) {
            throw new \DomainException('Entre 1 et 500 emplacements par feuille.');
        }
        $out = [];
        foreach (array_values($slots) as $i => $s) {
            $rot = (int) ($s['rot'] ?? 0) === 90 ? 90 : 0;
            $w = $rot ? $ih : $iw;
            $h = $rot ? $iw : $ih;
            $x = round((float) ($s['x'] ?? 0), 3);
            $y = round((float) ($s['y'] ?? 0), 3);
            if ($x - $b < $ml - 0.01 || $y - $b < $mt - 0.01 || $x + $w + $b > $sw - $mr + 0.01 || $y + $h + $b > $sh - $mb + 0.01) {
                throw new \DomainException('Copie n° ' . ($i + 1) . ' hors de la zone imprimable (marges et fond perdu compris).');
            }
            foreach ($out as $j => $t) {
                if ($x - $b < $t['x'] + $t['w'] + $b - 0.01 && $x + $w + $b > $t['x'] - $b + 0.01
                    && $y - $b < $t['y'] + $t['h'] + $b - 0.01 && $y + $h + $b > $t['y'] - $b + 0.01) {
                    throw new \DomainException('Les copies n° ' . ($j + 1) . ' et ' . ($i + 1) . ' se chevauchent (fond perdu compris).');
                }
            }
            $out[] = ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => $rot];
        }
        return $out;
    }

    /** Ordre des emplacements : lignes (gauche → droite, haut → bas) ou colonnes. */
    public static function sortSlots(array $slots, string $order): array
    {
        usort($slots, static function ($a, $b) use ($order) {
            if ($order === 'columns') {
                return [round($a['x'], 1), round($a['y'], 1)] <=> [round($b['x'], 1), round($b['y'], 1)];
            }
            return [round($a['y'], 1), round($a['x'], 1)] <=> [round($b['y'], 1), round($b['x'], 1)];
        });
        return $slots;
    }

    /**
     * Index (0-based) de l'enregistrement placé dans un emplacement d'une feuille, ou null (emplacement vide).
     *  - rows / columns : remplissage feuille après feuille (1, 2, 3… sur la feuille 1, puis la feuille 2…)
     *  - cut_stack (« coupe et empile ») : chaque pile d'emplacement est continue ; après massicotage, chaque
     *    paquet est dans l'ordre et les paquets se suivent (pile 1 = 1…S, pile 2 = S+1…2S).
     */
    public static function recordIndex(string $order, int $sheet, int $slot, int $perSheet, int $sheets, int $total): ?int
    {
        $i = $order === 'cut_stack' ? $slot * $sheets + $sheet : $sheet * $perSheet + $slot;
        return $i < $total ? $i : null;
    }

    public static function sheetsNeeded(int $total, int $perSheet): int
    {
        return $perSheet > 0 ? (int) ceil($total / $perSheet) : 0;
    }

    /** Position du verso : retournement bord long (miroir horizontal) ou bord court (miroir vertical). */
    public static function backSlot(array $s, float $sheetW, float $sheetH, string $flip): array
    {
        if ($flip === 'short') {
            $s['y'] = round($sheetH - $s['y'] - $s['h'], 3);
        } else {
            $s['x'] = round($sheetW - $s['x'] - $s['w'], 3);
        }
        return $s;
    }
}
