<?php
declare(strict_types=1);

namespace App\Services\Preflight;

/**
 * Inspection SVG sécurisée : DOM sans accès réseau ni entités externes.
 * Refuse les fichiers actifs (script, gestionnaires on*, javascript:, foreignObject, entités).
 * Lit le format physique (unités → mm), les textes non vectorisés (polices), les images liées ou
 * incorporées (résolution effective), les tracés de découpe (CutContour / magenta) et l'épaisseur des traits.
 */
final class SvgInspector
{
    private const UNIT_MM = ['mm' => 1.0, 'cm' => 10.0, 'in' => 25.4, 'pt' => 25.4 / 72, 'pc' => 25.4 / 6, 'px' => 25.4 / 96, '' => 25.4 / 96];

    public static function analyze(string $path, string $cutSpot = 'CutContour'): array
    {
        $r = ['width_mm' => null, 'height_mm' => null, 'unit' => null, 'viewbox' => null, 'texts' => 0, 'fonts' => [],
            'images' => [], 'external' => [], 'cut_paths' => 0, 'paths' => 0, 'min_stroke_mm' => null, 'colors' => [],
            'unsafe' => [], 'problems' => [], 'opacity' => false];
        $xml = (string) file_get_contents($path);
        if (preg_match('/<!ENTITY/i', $xml)) {
            $r['unsafe'][] = 'entity';
            return $r;
        }
        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$ok || !$dom->documentElement || strtolower($dom->documentElement->localName) !== 'svg') {
            $r['problems'][] = 'corrupt';
            return $r;
        }
        $root = $dom->documentElement;
        $vb = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')));
        $vb = count($vb) === 4 && is_numeric($vb[2]) && (float) $vb[2] > 0 ? array_map('floatval', $vb) : null;
        $r['viewbox'] = $vb;
        $wmm = self::len($root->getAttribute('width'), $r['unit']);
        $hmm = self::len($root->getAttribute('height'), $r['unit']);
        if ($wmm === null && $vb) {
            $wmm = $vb[2] * 25.4 / 96;
            $hmm = $vb[3] * 25.4 / 96;
            $r['unit'] = 'viewBox';
        }
        $r['width_mm'] = $wmm !== null ? round($wmm, 2) : null;
        $r['height_mm'] = $hmm !== null ? round($hmm, 2) : null;
        $userToMm = ($vb && $wmm) ? $wmm / $vb[2] : 25.4 / 96;

        $all = $dom->getElementsByTagName('*');
        foreach ($all as $el) {
            $name = strtolower($el->localName);
            if (in_array($name, ['script', 'foreignobject', 'iframe', 'embed', 'object'], true)) {
                $r['unsafe'][] = $name;
            }
            foreach ($el->attributes ?? [] as $a) {
                $an = strtolower($a->name);
                if (str_starts_with($an, 'on')) {
                    $r['unsafe'][] = 'event';
                }
                if (in_array($an, ['href', 'xlink:href'], true) || $a->localName === 'href') {
                    if (preg_match('/^\s*(javascript|vbscript):/i', $a->value)) {
                        $r['unsafe'][] = 'javascript';
                    }
                }
            }
            $style = self::style($el);
            if ($name === 'text') {
                $r['texts']++;
                $f = trim(explode(',', $style['font-family'] ?? 'sans-serif')[0], " '\"");
                $r['fonts'][$f] = ($r['fonts'][$f] ?? 0) + 1;
            }
            if (in_array($name, ['path', 'rect', 'circle', 'ellipse', 'polygon', 'polyline', 'line'], true)) {
                $r['paths']++;
                $id = strtolower($el->getAttribute('id') . ' ' . $el->getAttribute('class') . ' ' . $el->getAttribute('inkscape:label'));
                $stroke = strtolower($style['stroke'] ?? '');
                $isCut = str_contains($id, strtolower($cutSpot)) || str_contains($id, 'cut') || in_array($stroke, ['#ff00ff', '#f0f', 'magenta', 'rgb(255,0,255)'], true);
                if ($isCut) {
                    $r['cut_paths']++;
                }
                if ($stroke !== '' && $stroke !== 'none') {
                    $sw = (float) ($style['stroke-width'] ?? 1) * $userToMm;
                    $r['min_stroke_mm'] = $r['min_stroke_mm'] === null ? $sw : min($r['min_stroke_mm'], $sw);
                }
            }
            foreach (['fill', 'stroke'] as $k) {
                if (!empty($style[$k]) && !in_array($style[$k], ['none', 'currentColor', 'inherit'], true) && !str_starts_with($style[$k], 'url(')) {
                    $r['colors'][strtolower($style[$k])] = true;
                }
            }
            if ((isset($style['opacity']) && (float) $style['opacity'] < 1) || (isset($style['fill-opacity']) && (float) $style['fill-opacity'] < 1) || $name === 'mask' || isset($style['mix-blend-mode'])) {
                $r['opacity'] = true;
            }
            if ($name === 'image') {
                $href = $el->getAttribute('href') ?: $el->getAttributeNS('http://www.w3.org/1999/xlink', 'href');
                $w = (float) $el->getAttribute('width') * $userToMm;
                $h = (float) $el->getAttribute('height') * $userToMm;
                if (preg_match('#^data:image/(png|jpe?g);base64,#i', $href, $m)) {
                    $bin = base64_decode(substr($href, strlen($m[0])), true);
                    $info = $bin !== false ? @getimagesizefromstring($bin) : false;
                    $px = $info ? [$info[0], $info[1]] : [0, 0];
                    $r['images'][] = ['w_px' => $px[0], 'h_px' => $px[1], 'w_mm' => round($w, 2), 'h_mm' => round($h, 2),
                        'ppi' => $w > 0 && $px[0] ? round($px[0] / ($w / 25.4)) : null];
                } elseif ($href !== '') {
                    $r['external'][] = mb_substr($href, 0, 160);
                }
            }
        }
        $r['unsafe'] = array_values(array_unique($r['unsafe']));
        $r['colors'] = array_slice(array_keys($r['colors']), 0, 40);
        if ($r['min_stroke_mm'] !== null) {
            $r['min_stroke_mm'] = round($r['min_stroke_mm'], 3);
        }
        return $r;
    }

    /** Longueur SVG → mm (null si absente ou en %). */
    private static function len(string $v, ?string &$unit): ?float
    {
        if (!preg_match('/^\s*([0-9.]+)\s*(mm|cm|in|pt|pc|px)?\s*$/i', $v, $m)) {
            return null;
        }
        $u = strtolower($m[2] ?? '');
        $unit = $u ?: 'px';
        return (float) $m[1] * self::UNIT_MM[$u];
    }

    private static function style(\DOMElement $el): array
    {
        $s = [];
        foreach (['fill', 'stroke', 'stroke-width', 'font-family', 'opacity', 'fill-opacity', 'mix-blend-mode'] as $a) {
            if ($el->hasAttribute($a)) {
                $s[$a] = trim($el->getAttribute($a));
            }
        }
        foreach (explode(';', $el->getAttribute('style')) as $decl) {
            if (str_contains($decl, ':')) {
                [$k, $v] = array_map('trim', explode(':', $decl, 2));
                $s[strtolower($k)] = $v;
            }
        }
        // Héritage simple depuis les groupes parents (police, trait)
        $p = $el->parentNode;
        while ($p instanceof \DOMElement && (!isset($s['font-family']) || !isset($s['stroke']))) {
            foreach (['font-family', 'stroke', 'stroke-width'] as $a) {
                if (!isset($s[$a]) && $p->hasAttribute($a)) {
                    $s[$a] = trim($p->getAttribute($a));
                }
            }
            $p = $p->parentNode;
        }
        return $s;
    }
}
