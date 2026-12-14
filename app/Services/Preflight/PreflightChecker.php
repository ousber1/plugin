<?php
declare(strict_types=1);

namespace App\Services\Preflight;

use App\Services\Preflight\Pdf\PdfInspector;

/**
 * Règles de contrôle : à partir de l'analyse technique d'un fichier et d'un profil de production,
 * produit la liste des anomalies (erreur / avertissement / info) et des contrôles réussis, puis le score.
 * Chaque anomalie = code + paramètres ; le texte est traduit à l'affichage (clés pf.issue.*).
 */
final class PreflightChecker
{
    private array $issues = [];

    /**
     * @param array $a        analyse (PdfInspector / RasterInspector / SvgInspector)
     * @param string $type    pdf | png | jpg | tiff | svg
     * @param array $profile  ligne preflight_profiles
     * @param ?float $ew,$eh  format fini attendu (mm), facultatif
     */
    public static function run(array $a, string $type, array $profile, ?float $ew, ?float $eh): array
    {
        $c = new self();
        $c->check($a, $type, $profile, $ew && $ew > 0 ? $ew : null, $eh && $eh > 0 ? $eh : null);
        return $c->result();
    }

    private function add(string $sev, string $cat, string $code, array $params = [], ?int $page = null, ?string $fix = null): void
    {
        $this->issues[] = ['severity' => $sev, 'category' => $cat, 'code' => $code, 'page' => $page, 'params' => $params, 'fixable' => $fix];
    }

    /** Sévérité selon la politique du profil (ignore → info). */
    private function policy(string $p, string $cat, string $code, array $params = [], ?int $page = null, ?string $fix = null): void
    {
        $this->add($p === 'error' ? 'error' : ($p === 'warning' ? 'warning' : 'info'), $cat, $code, $params, $page, $fix);
    }

    private function result(): array
    {
        $count = ['error' => 0, 'warning' => 0, 'pass' => 0, 'info' => 0];
        foreach ($this->issues as $i) {
            $count[$i['severity']]++;
        }
        $order = ['error' => 0, 'warning' => 1, 'info' => 2, 'pass' => 3];
        usort($this->issues, static fn($x, $y) => [$order[$x['severity']], $x['page'] ?? 0] <=> [$order[$y['severity']], $y['page'] ?? 0]);
        $score = max(0, 100 - 20 * $count['error'] - 5 * $count['warning']);
        return [
            'issues' => $this->issues, 'score' => $score, 'errors' => $count['error'], 'warnings' => $count['warning'], 'passed' => $count['pass'],
            'status' => $count['error'] ? 'fail' : ($count['warning'] ? 'warning' : 'pass'),
        ];
    }

    private function check(array $a, string $type, array $p, ?float $ew, ?float $eh): void
    {
        $allowed = array_map('trim', explode(',', (string) $p['allowed_types']));
        if (!in_array($type, $allowed, true)) {
            $this->add('error', 'file', 'type_not_allowed', ['type' => strtoupper($type), 'allowed' => strtoupper(implode(', ', $allowed))]);
        }
        match ($type) {
            'pdf' => $this->pdf($a, $p, $ew, $eh),
            'svg' => $this->svg($a, $p, $ew, $eh),
            default => $this->raster($a, $type, $p, $ew, $eh),
        };
    }

    /* ================================================================== PDF */

    private function pdf(array $a, array $p, ?float $ew, ?float $eh): void
    {
        $problems = $a['problems'] ?? [];
        $fatal = array_intersect($problems, ['eof', 'trailer', 'pagetree', 'object']);
        if (!empty($a['truncated']) || in_array('eof', $problems, true)) {
            $this->add('error', 'file', 'file_truncated');
        } elseif ($fatal || array_intersect($problems, ['stream', 'flate', 'content', 'objstm'])) {
            $this->add($fatal ? 'error' : 'warning', 'file', 'file_damaged', ['details' => implode(', ', $problems)]);
        } else {
            $this->add('pass', 'file', 'file_ok', ['version' => $a['version'] ?? '?']);
        }
        if (!empty($a['encrypted'])) {
            $this->add('warning', 'file', 'pdf_encrypted');
        }
        if (!empty($a['external'])) {
            $this->add('error', 'links', 'missing_links', ['list' => implode(' ; ', array_slice($a['external'], 0, 6))]);
        } else {
            $this->add('pass', 'links', 'links_ok');
        }
        $pages = $a['pages'] ?? [];
        if (!$pages) {
            $this->add('error', 'pages', 'no_pages');
            return;
        }
        $n = count($pages);
        if ($p['max_pages'] && $n > (int) $p['max_pages']) {
            $this->add('error', 'pages', 'too_many_pages', ['count' => $n, 'max' => (int) $p['max_pages']]);
        } else {
            $this->add('pass', 'pages', 'pages_ok', ['count' => $n]);
        }
        $sizes = array_unique(array_map(static fn($pg) => round($pg['w_mm']) . 'x' . round($pg['h_mm']), $pages));
        if (count($sizes) > 1) {
            $this->add('warning', 'pages', 'mixed_sizes', ['sizes' => implode(', ', array_slice($sizes, 0, 5))]);
        }
        if ($a['pdfx'] ?? null) {
            $this->add('info', 'color', 'pdfx', ['version' => $a['pdfx']]);
        }
        if ($a['output_intent']['condition'] ?? null) {
            $this->add('info', 'color', 'output_intent', ['name' => $a['output_intent']['condition']]);
        }

        $bleed = (float) $p['bleed_mm'];
        $safe = (float) $p['safe_mm'];
        $tol = max(0.2, (float) $p['tolerance_mm']);
        $sizeOk = true;
        $bleedErr = $safeWarn = $safeErr = $blank = 0;
        foreach ($pages as $pg) {
            $no = $pg['n'];
            $one = $n === 1 ? null : $no;
            $mmToPt = 72 / 25.4;
            $crop = $pg['crop'];
            $trim = $pg['trim'];
            $trimFromExpected = false;
            // Pas de TrimBox mais page = format + 2 × fond perdu : format fini centré
            if (!$trim && $ew && $eh && $bleed > 0) {
                foreach ([[$ew, $eh], [$eh, $ew]] as [$w, $h]) {
                    if (abs($pg['media_w_mm'] - ($w + 2 * $bleed)) <= $tol && abs($pg['media_h_mm'] - ($h + 2 * $bleed)) <= $tol && $pg['rotate'] % 180 === 0) {
                        $cx = ($crop[0] + $crop[2]) / 2;
                        $cy = ($crop[1] + $crop[3]) / 2;
                        $trim = [$cx - $w * $mmToPt / 2, $cy - $h * $mmToPt / 2, $cx + $w * $mmToPt / 2, $cy + $h * $mmToPt / 2];
                        $trimFromExpected = true;
                    }
                }
            }
            $t = $trim ?? $crop;
            $tw = PdfInspector::mm($t[2] - $t[0]);
            $th = PdfInspector::mm($t[3] - $t[1]);
            if ($pg['rotate'] % 180 !== 0) {
                [$tw, $th] = [$th, $tw];
            }
            if ($trimFromExpected) {
                $this->add('warning', 'format', 'trimbox_missing', ['w' => self::f($tw), 'h' => self::f($th), 'bleed' => self::f($bleed)], $one, 'set_boxes');
            }
            // --- Format
            if ($ew && $eh) {
                $same = abs($tw - $ew) <= $tol && abs($th - $eh) <= $tol;
                $swap = abs($tw - $eh) <= $tol && abs($th - $ew) <= $tol;
                if ($same || $swap) {
                    if ($no === 1 || $n <= 3) {
                        $this->add($swap && !$same ? 'info' : 'pass', 'format', $swap && !$same ? 'orientation_swapped' : 'size_ok', ['w' => self::f($tw), 'h' => self::f($th)], $one);
                    }
                } else {
                    $sizeOk = false;
                    $this->add('error', 'format', 'size_mismatch', ['w' => self::f($tw), 'h' => self::f($th), 'ew' => self::f($ew), 'eh' => self::f($eh), 'tol' => self::f($tol)], $one);
                }
            } elseif ($no === 1) {
                $this->add('info', 'format', 'size_found', ['w' => self::f($tw), 'h' => self::f($th), 'orientation' => $tw > $th ? 'landscape' : ($tw < $th ? 'portrait' : 'square')]);
            }
            // --- Page vide
            if ($pg['painted'] === null) {
                $blank++;
                $this->add('warning', 'pages', 'blank_page', [], $no);
                continue;
            }
            // --- Fond perdu
            if ($bleed > 0) {
                $pb = $pg['painted'];
                $box = $pg['bleed'] ?? $crop;
                $need = [];
                $short = [];
                $sides = ['left' => [$pb[0] <= $t[0] + 0.85, $t[0] - $pb[0], $t[0] - $box[0]], 'right' => [$pb[2] >= $t[2] - 0.85, $pb[2] - $t[2], $box[2] - $t[2]],
                    'bottom' => [$pb[1] <= $t[1] + 0.85, $t[1] - $pb[1], $t[1] - $box[1]], 'top' => [$pb[3] >= $t[3] - 0.85, $pb[3] - $t[3], $box[3] - $t[3]]];
                foreach ($sides as $side => [$touch, $over, $room]) {
                    if (!$touch) {
                        continue;
                    }
                    $need[] = $side;
                    $have = PdfInspector::mm(min($over, $room));
                    if ($have < $bleed - 0.25) {
                        $short[$side] = max(0, round($have, 1));
                    }
                }
                if (!$need) {
                    $this->add('pass', 'bleed', 'bleed_not_needed', [], $one);
                } elseif ($short) {
                    $bleedErr++;
                    $this->add('error', 'bleed', 'bleed_missing', ['bleed' => self::f($bleed), 'sides' => implode(', ', array_keys($short)), 'have' => self::f(min($short))], $one, 'bleed_mirror');
                } else {
                    $this->add('pass', 'bleed', 'bleed_ok', ['bleed' => self::f($bleed)], $one);
                }
            }
            // --- Zone de sécurité / texte
            if ($safe > 0 && $pg['text']) {
                $sp = $safe * 72 / 25.4;
                $inner = [$t[0] + $sp, $t[1] + $sp, $t[2] - $sp, $t[3] - $sp];
                $cross = $near = 0;
                foreach ($pg['text'] as $tx) {
                    $b = $tx['bbox'];
                    if ($b[0] < $t[0] - 0.5 || $b[2] > $t[2] + 0.5 || $b[1] < $t[1] - 0.5 || $b[3] > $t[3] + 0.5) {
                        // Texte entièrement hors format (repères, slug) : ignoré
                        if (!($b[2] < $t[0] || $b[0] > $t[2] || $b[3] < $t[1] || $b[1] > $t[3])) {
                            $cross++;
                        }
                    } elseif ($b[0] < $inner[0] || $b[2] > $inner[2] || $b[1] < $inner[1] || $b[3] > $inner[3]) {
                        $near++;
                    }
                }
                if ($cross) {
                    $safeErr++;
                    $this->add('error', 'safety', 'text_crosses_trim', ['count' => $cross], $no);
                } elseif ($near) {
                    $safeWarn++;
                    $this->add('warning', 'safety', 'text_in_safe_zone', ['count' => $near, 'safe' => self::f($safe)], $no);
                }
            }
            // --- Surimpression
            if ($pg['white_overprint'] > 0) {
                $this->add('error', 'overprint', 'white_overprint', ['count' => $pg['white_overprint']], $no);
            }
            if ($pg['overprint'] > 0) {
                $this->policy($p['overprint_policy'], 'overprint', 'overprint_used', ['count' => $pg['overprint']], $no);
            }
            // --- Transparence
            if ($pg['transparency']) {
                $this->policy($p['transparency_policy'], 'transparency', 'transparency_used', ['kinds' => implode(', ', $pg['transparency'])], $no);
            }
            // --- Traits
            if ($pg['strokes']) {
                if ($p['min_line_mm'] !== null && (float) $p['min_line_mm'] > 0 && $pg['strokes']['min_mm'] < (float) $p['min_line_mm'] && !$p['cut_required']) {
                    $this->add('warning', 'lines', 'thin_lines', ['min' => self::f($pg['strokes']['min_mm'], 3), 'limit' => self::f((float) $p['min_line_mm'], 2)], $no);
                }
                if ($p['hairline_max_mm'] !== null && $pg['strokes']['max_mm'] > (float) $p['hairline_max_mm']) {
                    $this->add('warning', 'cut', 'cut_line_too_thick', ['max' => self::f($pg['strokes']['max_mm'], 3), 'limit' => self::f((float) $p['hairline_max_mm'], 3)], $no);
                }
            }
            if ($pg['annotations'] > 0) {
                $this->add('info', 'pages', 'annotations', ['count' => $pg['annotations']], $no);
            }
            if ($pg['registration'] > 0) {
                $this->add('warning', 'color', 'registration_color', ['count' => $pg['registration']], $no);
            }
        }
        if ($safe > 0 && !$safeErr && !$safeWarn) {
            $this->add('pass', 'safety', 'safe_ok', ['safe' => self::f($safe)]);
        }
        if ($sizeOk && $ew && $eh && $n > 3) {
            $this->add('pass', 'format', 'size_ok_all', ['count' => $n]);
        }

        // --- Polices
        $fonts = $a['fonts'] ?? [];
        $missing = array_values(array_unique(array_map(static fn($f) => $f['name'], array_filter($fonts, static fn($f) => !$f['embedded']))));
        if ($missing) {
            $this->policy($p['font_policy'], 'fonts', 'font_not_embedded', ['fonts' => implode(', ', array_slice($missing, 0, 8))]);
        } elseif ($fonts) {
            $this->add('pass', 'fonts', 'fonts_ok', ['count' => count($fonts)]);
        } else {
            $this->add('pass', 'fonts', 'no_fonts');
        }

        // --- Images
        $low = $mid = 0;
        $vectorImages = 0;
        foreach ($a['images'] ?? [] as $img) {
            if ($img['mask']) {
                continue;
            }
            $vectorImages++;
            // Une seule ligne par image et par page (résolution la plus faible) : une image répétée
            // (motif, fond perdu miroir) ne doit pas compter plusieurs fois.
            $worst = [];
            foreach ($img['placements'] as $pl) {
                $ppi = min($pl['ppi_x'], $pl['ppi_y']);
                $pg = (int) $pl['page'];
                if (!isset($worst[$pg]) || $ppi < $worst[$pg]['ppi']) {
                    $worst[$pg] = ['ppi' => $ppi, 'page' => $pl['page']];
                }
            }
            foreach ($worst as $pl) {
                $ppi = $pl['ppi'];
                if ($ppi < (int) $p['min_dpi']) {
                    $low++;
                    if ($low <= 6) {
                        $this->add('error', 'resolution', 'low_res_image', ['name' => $img['name'], 'ppi' => (int) round($ppi), 'min' => (int) $p['min_dpi'], 'px' => $img['width'] . '×' . $img['height']], $pl['page']);
                    }
                } elseif ($ppi < (int) $p['recommended_dpi']) {
                    $mid++;
                    if ($mid <= 6) {
                        $this->add('warning', 'resolution', 'medium_res_image', ['name' => $img['name'], 'ppi' => (int) round($ppi), 'rec' => (int) $p['recommended_dpi']], $pl['page']);
                    }
                }
            }
            if ($img['bpc'] === 16) {
                $this->add('info', 'resolution', 'image_16bit', ['name' => $img['name']]);
            }
        }
        if ($low > 6) {
            $this->add('error', 'resolution', 'low_res_more', ['count' => $low - 6]);
        }
        if (!$low && !$mid) {
            $this->add('pass', 'resolution', $vectorImages ? 'resolution_ok' : 'vector_only', ['min' => (int) $p['min_dpi']]);
        }
        if ($p['vector_required'] && $vectorImages) {
            $this->add('warning', 'cut', 'raster_in_vector', ['count' => $vectorImages]);
        }

        // --- Couleurs
        $this->colors($a['colors'] ?? [], array_column($a['spots'] ?? [], 'name'), $p, 'pdf');

        // --- Tracé de découpe
        $cutName = strtolower((string) $p['cut_spot_name']);
        $hasCut = (bool) array_filter($a['spots'] ?? [], static fn($s) => strtolower(str_replace(' ', '', $s['name'])) === str_replace(' ', '', $cutName) || str_contains(strtolower($s['name']), 'cut'));
        if ($p['cut_required']) {
            $hasCut ? $this->add('pass', 'cut', 'cut_path_found', ['name' => $p['cut_spot_name']]) : $this->add('error', 'cut', 'cut_path_missing', ['name' => $p['cut_spot_name']]);
        } elseif ($hasCut) {
            $this->add('info', 'cut', 'cut_path_present', ['name' => $p['cut_spot_name']]);
        }
        if ($p['require_alpha']) {
            $this->add('info', 'transparency', 'dtf_pdf_background');
        }
    }

    /* ================================================================== Couleurs (commun) */

    private function colors(array $colors, array $spots, array $p, string $kind): void
    {
        $cutName = strtolower(str_replace(' ', '', (string) $p['cut_spot_name']));
        $realSpots = array_values(array_filter($spots, static fn($s) => strtolower(str_replace(' ', '', $s)) !== $cutName && !str_contains(strtolower($s), 'cut')));
        $rgb = in_array('rgb', $colors, true);
        if ($p['color_mode'] === 'cmyk') {
            if ($rgb) {
                $this->policy($p['rgb_policy'], 'color', 'rgb_used', [], null, $kind === 'pdf' ? null : 'convert_cmyk');
            } else {
                $this->add('pass', 'color', 'color_ok', ['modes' => strtoupper(implode(', ', array_diff($colors, ['none', 'pattern', 'unknown'])) ?: '—')]);
            }
        } elseif ($p['color_mode'] === 'rgb' && in_array('cmyk', $colors, true)) {
            $this->add('warning', 'color', 'cmyk_for_rgb_process');
        } else {
            $this->add('pass', 'color', 'color_ok', ['modes' => strtoupper(implode(', ', array_diff($colors, ['none', 'pattern', 'unknown'])) ?: '—')]);
        }
        if (in_array('lab', $colors, true)) {
            $this->add('warning', 'color', 'lab_used');
        }
        if ($realSpots) {
            $this->policy($p['spot_policy'], 'color', 'spot_colors', ['names' => implode(', ', array_slice($realSpots, 0, 8))]);
        }
    }

    /* ================================================================== PNG / JPEG / TIFF */

    private function raster(array $a, string $type, array $p, ?float $ew, ?float $eh): void
    {
        if (in_array('corrupt', $a['problems'], true) || in_array('decode', $a['problems'], true)) {
            $this->add('error', 'file', 'file_damaged', ['details' => strtoupper($type)]);
            return;
        }
        if (in_array('truncated', $a['problems'], true)) {
            $this->add('error', 'file', 'file_truncated');
        } else {
            $this->add('pass', 'file', 'file_ok', ['version' => strtoupper($type)]);
        }
        $W = (int) $a['width'];
        $H = (int) $a['height'];
        $dpi = $a['dpi_x'] && $a['dpi_x'] > 1 ? (float) $a['dpi_x'] : null;
        $bleed = (float) $p['bleed_mm'];
        $tol = max(0.2, (float) $p['tolerance_mm']);
        $fixDpi = in_array($type, ['png', 'jpg'], true) ? 'set_dpi' : null;
        $fixBleed = in_array($type, ['png', 'jpg'], true) && $a['color'] !== 'cmyk' ? 'bleed_mirror' : null;
        if ($a['pages'] > 1) {
            $this->add($p['max_pages'] && $a['pages'] > (int) $p['max_pages'] ? 'error' : 'info', 'pages', 'tiff_pages', ['count' => $a['pages']]);
        }
        if ($p['vector_required']) {
            $this->add('error', 'cut', 'vector_required', ['type' => strtoupper($type)]);
        }

        // Format, résolution effective, fond perdu
        $includesBleed = null;
        $effective = $dpi;
        if ($ew && $eh) {
            $match = null;
            foreach ([[$ew, $eh, false], [$eh, $ew, true]] as [$w, $h, $swap]) {
                foreach ([0.0, $bleed] as $b) {
                    $ar = ($w + 2 * $b) / ($h + 2 * $b);
                    if (abs($W / $H - $ar) / $ar <= 0.012 + $tol / max($w, $h)) {
                        $match ??= ['w' => $w + 2 * $b, 'h' => $h + 2 * $b, 'bleed' => $b > 0, 'swap' => $swap];
                    }
                }
            }
            if ($match === null) {
                $this->add('error', 'format', 'aspect_mismatch', ['px' => $W . '×' . $H, 'ew' => self::f($ew), 'eh' => self::f($eh)]);
                $effective = min($W / ($ew / 25.4), $H / ($eh / 25.4));
            } else {
                $effective = $W / ($match['w'] / 25.4);
                $includesBleed = $match['bleed'];
                $this->add($match['swap'] ? 'info' : 'pass', 'format', $match['swap'] ? 'orientation_swapped' : 'aspect_ok', ['w' => self::f($match['w']), 'h' => self::f($match['h'])]);
                if ($dpi && abs($dpi - $effective) / $effective > 0.03) {
                    $this->add('info', 'resolution', 'dpi_metadata_mismatch', ['dpi' => (int) round($dpi), 'eff' => (int) round($effective)], null, $fixDpi);
                }
            }
        } elseif ($dpi) {
            $this->add('info', 'format', 'size_found', ['w' => self::f($W / $dpi * 25.4), 'h' => self::f($H / $dpi * 25.4), 'orientation' => $W > $H ? 'landscape' : ($W < $H ? 'portrait' : 'square')]);
        }
        if ($effective === null) {
            $this->add('warning', 'resolution', 'dpi_missing', ['px' => $W . '×' . $H], null, $fixDpi);
        } elseif ($effective < (int) $p['min_dpi']) {
            $this->add('error', 'resolution', 'low_res_file', ['ppi' => (int) round($effective), 'min' => (int) $p['min_dpi'], 'px' => $W . '×' . $H]);
        } elseif ($effective < (int) $p['recommended_dpi']) {
            $this->add('warning', 'resolution', 'medium_res_file', ['ppi' => (int) round($effective), 'rec' => (int) $p['recommended_dpi']]);
        } else {
            $this->add('pass', 'resolution', 'resolution_ok_file', ['ppi' => (int) round($effective)]);
        }
        if ($bleed > 0 && !$p['require_alpha']) {
            $edges = $a['edges'];
            if ($includesBleed) {
                $this->add('pass', 'bleed', 'bleed_included', ['bleed' => self::f($bleed)]);
            } elseif ($edges !== null && array_filter($edges, static fn($e) => !$e['white'])) {
                $sides = array_keys(array_filter($edges, static fn($e) => !$e['white']));
                $this->add('error', 'bleed', 'bleed_missing_raster', ['bleed' => self::f($bleed), 'sides' => implode(', ', $sides)], null, $fixBleed);
            } elseif ($edges !== null) {
                $this->add('pass', 'bleed', 'bleed_not_needed');
            } else {
                $this->add('warning', 'bleed', 'bleed_unknown', ['bleed' => self::f($bleed)]);
            }
        }

        // Couleurs
        $mode = $a['color'];
        $colors = [$mode === 'indexed' ? 'rgb' : $mode];
        $this->colors($colors, [], $p, $type);
        if ($a['icc']) {
            $this->add('info', 'color', 'icc_profile', ['name' => $a['icc']]);
        } elseif ($mode === 'cmyk') {
            $this->add('info', 'color', 'no_icc');
        }
        if ((int) $a['bits'] === 16) {
            $this->add('info', 'resolution', 'image_16bit', ['name' => strtoupper($type)]);
        }

        // Transparence
        if ($p['require_alpha']) {
            if (!$a['alpha'] || $a['alpha_used'] === false || ($a['transparent_ratio'] !== null && $a['transparent_ratio'] < 0.001)) {
                $this->add('error', 'transparency', 'alpha_required');
            } else {
                $this->add('pass', 'transparency', 'alpha_ok', ['pct' => $a['transparent_ratio'] !== null ? (int) round($a['transparent_ratio'] * 100) : '?']);
            }
        } elseif ($a['alpha'] && $a['alpha_used']) {
            $this->policy($p['transparency_policy'], 'transparency', 'alpha_present', ['pct' => (int) round(($a['transparent_ratio'] ?? 0) * 100)]);
        }
        if ($p['cut_required']) {
            $this->add('error', 'cut', 'cut_path_missing', ['name' => $p['cut_spot_name']]);
        }
        $this->add('pass', 'links', 'links_ok');
    }

    /* ================================================================== SVG */

    private function svg(array $a, array $p, ?float $ew, ?float $eh): void
    {
        if ($a['unsafe']) {
            $this->add('error', 'security', 'svg_unsafe', ['items' => implode(', ', $a['unsafe'])]);
            return;
        }
        if ($a['problems']) {
            $this->add('error', 'file', 'file_damaged', ['details' => 'SVG']);
            return;
        }
        $this->add('pass', 'file', 'file_ok', ['version' => 'SVG']);
        $w = $a['width_mm'];
        $h = $a['height_mm'];
        $tol = max(0.2, (float) $p['tolerance_mm']);
        if ($w === null) {
            $this->add('warning', 'format', 'svg_no_size');
        } elseif ($ew && $eh) {
            $same = abs($w - $ew) <= $tol && abs($h - $eh) <= $tol;
            $swap = abs($w - $eh) <= $tol && abs($h - $ew) <= $tol;
            $withBleed = abs($w - $ew - 2 * $p['bleed_mm']) <= $tol && abs($h - $eh - 2 * $p['bleed_mm']) <= $tol;
            if ($same || $swap || $withBleed) {
                $this->add($swap && !$same ? 'info' : 'pass', 'format', $swap && !$same ? 'orientation_swapped' : 'size_ok', ['w' => self::f($w), 'h' => self::f($h)]);
            } else {
                $this->add('error', 'format', 'size_mismatch', ['w' => self::f($w), 'h' => self::f($h), 'ew' => self::f($ew), 'eh' => self::f($eh), 'tol' => self::f($tol)]);
            }
            if ($a['unit'] === 'px' || $a['unit'] === 'viewBox') {
                $this->add('info', 'format', 'svg_px_units');
            }
        } else {
            $this->add('info', 'format', 'size_found', ['w' => self::f($w), 'h' => self::f($h), 'orientation' => $w > $h ? 'landscape' : ($w < $h ? 'portrait' : 'square')]);
        }
        if ($a['external']) {
            $this->add('error', 'links', 'missing_links', ['list' => implode(' ; ', array_slice($a['external'], 0, 6))]);
        } else {
            $this->add('pass', 'links', 'links_ok');
        }
        if ($a['texts'] > 0) {
            $this->policy($p['font_policy'], 'fonts', 'svg_live_text', ['count' => $a['texts'], 'fonts' => implode(', ', array_slice(array_keys($a['fonts']), 0, 6))]);
        } else {
            $this->add('pass', 'fonts', 'no_fonts');
        }
        $low = 0;
        foreach ($a['images'] as $img) {
            if ($img['ppi'] !== null && $img['ppi'] < (int) $p['min_dpi']) {
                $low++;
                $this->add('error', 'resolution', 'low_res_image', ['name' => 'image', 'ppi' => (int) $img['ppi'], 'min' => (int) $p['min_dpi'], 'px' => $img['w_px'] . '×' . $img['h_px']]);
            }
        }
        if (!$low) {
            $this->add('pass', 'resolution', $a['images'] ? 'resolution_ok' : 'vector_only', ['min' => (int) $p['min_dpi']]);
        }
        if ($p['vector_required'] && $a['images']) {
            $this->add('warning', 'cut', 'raster_in_vector', ['count' => count($a['images'])]);
        }
        if ($a['opacity']) {
            $this->policy($p['transparency_policy'], 'transparency', 'transparency_used', ['kinds' => 'opacity']);
        }
        $this->add('info', 'color', 'svg_rgb');
        if ($p['cut_required']) {
            $a['cut_paths'] > 0 ? $this->add('pass', 'cut', 'cut_path_found', ['name' => $p['cut_spot_name']]) : $this->add('error', 'cut', 'cut_path_missing', ['name' => $p['cut_spot_name']]);
        }
        if ($p['hairline_max_mm'] !== null && $a['min_stroke_mm'] !== null && $a['min_stroke_mm'] > (float) $p['hairline_max_mm']) {
            $this->add('warning', 'cut', 'cut_line_too_thick', ['max' => self::f($a['min_stroke_mm'], 3), 'limit' => self::f((float) $p['hairline_max_mm'], 3)]);
        }
    }

    public static function f(float $v, int $dec = 1): string
    {
        return rtrim(rtrim(number_format($v, $dec, '.', ''), '0'), '.');
    }
}
