<?php
declare(strict_types=1);

namespace App\Services\Preflight\Pdf;

/**
 * Analyse d'un PDF pour l'impression : boîtes de page, polices (incorporées ou non), images (résolution effective
 * calculée à partir de leur taille réelle de placement), espaces colorimétriques (RVB, CMJN, gris, tons directs,
 * Lab, ICC), transparence, surimpression (dont blanc en surimpression), zone peinte (fond perdu), texte proche
 * des bords, épaisseurs de trait, liens externes (OPI, XObject de référence) et anomalies de structure.
 *
 * Toutes les mesures sont en points PDF (1/72 po) dans le repère de la page ; converties en mm dans le rapport.
 */
final class PdfInspector
{
    private const MAX_OPS = 3_000_000;
    private const PROCESS = ['Cyan', 'Magenta', 'Yellow', 'Black'];

    private PdfDocument $doc;
    private int $ops = 0;
    private bool $truncated = false;
    /** @var array<string,array> polices par identifiant d'objet ou nom */
    private array $fonts = [];
    /** @var array<string,array> images par identifiant */
    private array $images = [];
    /** @var array<string,array> */
    private array $spots = [];
    private array $colorUse = [];
    private array $external = [];
    /** @var array<int,array> résultats de la page en cours */
    private array $pg = [];
    private int $pageNo = 0;
    private array $csCache = [];

    public function __construct(string $data)
    {
        $this->doc = new PdfDocument($data);
    }

    public static function mm(float $pt): float
    {
        return round($pt * 25.4 / 72, 2);
    }

    /** @return array<string,mixed> */
    public function analyze(): array
    {
        $d = $this->doc;
        $info = $d->dict($d->trailer?->get('Info'));
        $meta = [];
        foreach (['Title', 'Creator', 'Producer'] as $k) {
            $v = $info ? $d->resolve($info->get($k)) : null;
            if ($v instanceof PdfString) {
                $meta[strtolower($k)] = mb_substr($v->text(), 0, 200);
            }
        }
        $root = $d->root();
        $outputIntent = null;
        foreach ($root ? $d->arr($root->get('OutputIntents')) : [] as $oi) {
            $oid = $d->dict($oi);
            if ($oid) {
                $cond = $d->resolve($oid->get('OutputConditionIdentifier'));
                $outputIntent = ['subtype' => $oid->name('S'), 'condition' => $cond instanceof PdfString ? mb_substr($cond->text(), 0, 120) : null];
                break;
            }
        }
        $pdfx = null;
        $gts = $info ? $d->resolve($info->get('GTS_PDFXVersion')) : null;
        if ($gts instanceof PdfString) {
            $pdfx = mb_substr($gts->text(), 0, 40);
        }

        $pages = [];
        $pagesRaw = $d->encrypted ? [] : $d->pages();
        if ($d->encrypted) {
            // Les dimensions restent lisibles (dictionnaires non chiffrés)
            $pagesRaw = $d->pages();
        }
        foreach ($pagesRaw as $i => $p) {
            $this->pageNo = $i + 1;
            $dict = $p['dict'];
            $media = $p['media'] ?? [0, 0, 612, 792];
            $crop = self::clip($p['crop'] ?? $media, $media);
            $trim = $d->box($dict->get('TrimBox'));
            $bleed = $d->box($dict->get('BleedBox'));
            $art = $d->box($dict->get('ArtBox'));
            $this->pg = ['painted' => null, 'painted_edges' => [], 'text' => [], 'strokes' => [], 'transparency' => [], 'overprint' => 0, 'white_op' => 0,
                'registration' => 0, 'images' => 0, 'colors' => []];
            $group = $d->dict($dict->get('Group'));
            if ($group && $group->name('S') === 'Transparency') {
                $this->pg['transparency']['group'] = true;
            }
            $annots = count($d->arr($dict->get('Annots')));
            $this->collectFonts($p['resources']);
            foreach ($this->xobjectFonts($p['resources']) as $r) {
                $this->collectFonts($r);
            }
            if (!$d->encrypted) {
                try {
                    $content = $d->pageContent($dict);
                    $this->run($content, $p['resources'], [1, 0, 0, 1, 0, 0], 0, null);
                } catch (PdfException $e) {
                    $d->problems[] = 'content';
                }
            }
            $view = $trim ? self::clip($trim, $crop) : $crop;
            $rot = (($p['rotate'] % 360) + 360) % 360;
            $w = $view[2] - $view[0];
            $h = $view[3] - $view[1];
            if ($rot === 90 || $rot === 270) {
                [$w, $h] = [$h, $w];
            }
            $pages[] = [
                'n' => $i + 1, 'media' => $media, 'crop' => $crop, 'trim' => $trim, 'bleed' => $bleed, 'art' => $art, 'rotate' => $rot,
                'w_mm' => self::mm($w), 'h_mm' => self::mm($h), 'media_w_mm' => self::mm($media[2] - $media[0]), 'media_h_mm' => self::mm($media[3] - $media[1]),
                'painted' => $this->pg['painted'], 'text' => array_slice($this->pg['text'], 0, 400), 'strokes' => $this->strokeSummary(),
                'transparency' => array_keys($this->pg['transparency']), 'overprint' => $this->pg['overprint'], 'white_overprint' => $this->pg['white_op'],
                'registration' => $this->pg['registration'], 'colors' => array_keys($this->pg['colors']), 'annotations' => $annots,
            ];
        }
        $colors = array_keys($this->colorUse);
        return [
            'version' => $d->version, 'encrypted' => $d->encrypted, 'objects' => $d->objectCount(), 'meta' => $meta,
            'output_intent' => $outputIntent, 'pdfx' => $pdfx,
            'pages' => $pages, 'fonts' => array_values($this->fonts), 'images' => array_values($this->images),
            'colors' => $colors, 'spots' => array_values($this->spots), 'external' => array_values(array_unique($this->external)),
            'problems' => array_values(array_unique($d->problems)), 'truncated' => $this->truncated,
        ];
    }

    private function strokeSummary(): ?array
    {
        $w = $this->pg['strokes'];
        if (!$w) {
            return null;
        }
        return ['min_mm' => self::mm(min($w)), 'max_mm' => self::mm(max($w)), 'count' => count($w)];
    }

    private static function clip(array $a, array $b): array
    {
        $r = [max($a[0], $b[0]), max($a[1], $b[1]), min($a[2], $b[2]), min($a[3], $b[3])];
        return $r[2] > $r[0] && $r[3] > $r[1] ? $r : $a;
    }

    /* ------------------------------------------------------------------ Interprétation du contenu */

    private static function mul(array $m, array $n): array
    {
        return [
            $m[0] * $n[0] + $m[1] * $n[2], $m[0] * $n[1] + $m[1] * $n[3],
            $m[2] * $n[0] + $m[3] * $n[2], $m[2] * $n[1] + $m[3] * $n[3],
            $m[4] * $n[0] + $m[5] * $n[2] + $n[4], $m[4] * $n[1] + $m[5] * $n[3] + $n[5],
        ];
    }

    private static function pt(array $m, float $x, float $y): array
    {
        return [$m[0] * $x + $m[2] * $y + $m[4], $m[1] * $x + $m[3] * $y + $m[5]];
    }

    private static function bboxOf(array $m, float $x0, float $y0, float $x1, float $y1): array
    {
        $p = [self::pt($m, $x0, $y0), self::pt($m, $x1, $y0), self::pt($m, $x0, $y1), self::pt($m, $x1, $y1)];
        $xs = array_column($p, 0);
        $ys = array_column($p, 1);
        return [min($xs), min($ys), max($xs), max($ys)];
    }

    private static function union(?array $a, array $b): array
    {
        return $a ? [min($a[0], $b[0]), min($a[1], $b[1]), max($a[2], $b[2]), max($a[3], $b[3])] : $b;
    }

    private static function inter(?array $clip, array $b): ?array
    {
        if (!$clip) {
            return $b;
        }
        $r = [max($clip[0], $b[0]), max($clip[1], $b[1]), min($clip[2], $b[2]), min($clip[3], $b[3])];
        return $r[2] > $r[0] && $r[3] > $r[1] ? $r : null;
    }

    private function paint(?array $bbox, array $gs): void
    {
        if ($bbox === null) {
            return;
        }
        $b = self::inter($gs['clip'], $bbox);
        if ($b && ($b[2] - $b[0]) * ($b[3] - $b[1]) > 0.01) {
            $this->pg['painted'] = self::union($this->pg['painted'], $b);
        }
    }

    /** Exécute un flux de contenu (page ou formulaire). */
    private function run(string $content, ?PdfDict $res, array $ctm, int $depth, ?array $clip): void
    {
        if ($depth > 12) {
            return;
        }
        $gs = ['ctm' => $ctm, 'lw' => 1.0, 'fill' => ['gray', [0.0]], 'stroke' => ['gray', [0.0]], 'op' => false, 'opFill' => false, 'clip' => $clip];
        $stack = [];
        $path = null;
        $pendingClip = false;
        $tm = $tlm = [1, 0, 0, 1, 0, 0];
        $fs = 0.0;
        $tl = 0.0;
        $font2 = false;
        $ops = [];
        $s = $content;
        $len = strlen($s);
        $p = 0;
        $ws = " \t\r\n\f\0";
        while ($p < $len) {
            $p += strspn($s, $ws, $p);
            if ($p >= $len) {
                break;
            }
            $c = $s[$p];
            if ($c === '%') {
                $p += strcspn($s, "\r\n", $p);
                continue;
            }
            if (($c >= '0' && $c <= '9') || $c === '-' || $c === '+' || $c === '.') {
                $n = strspn($s, '0123456789.-+', $p);
                $ops[] = (float) substr($s, $p, $n);
                $p += max(1, $n);
                continue;
            }
            if ($c === '/') {
                $p++;
                $n = strcspn($s, $ws . '()<>[]{}/%', $p);
                $ops[] = new PdfName(substr($s, $p, $n));
                $p += $n;
                continue;
            }
            if ($c === '(') {
                $ops[] = new PdfString(PdfDocument::literal($s, $p));
                continue;
            }
            if ($c === '[' || $c === '<') {
                try {
                    $ops[] = PdfDocument::parse($s, $p);
                } catch (PdfException) {
                    $p++;
                }
                continue;
            }
            if ($c === ']' || $c === '>' || $c === '{' || $c === '}' || $c === ')') {
                $p++;
                continue;
            }
            $n = strcspn($s, $ws . '()<>[]{}/%', $p);
            $op = substr($s, $p, max(1, $n));
            $p += max(1, $n);
            if (++$this->ops > self::MAX_OPS) {
                $this->truncated = true;
                return;
            }
            switch ($op) {
                case 'true': case 'false': case 'null':
                    $ops[] = $op === 'true';
                    continue 2;
                case 'q':
                    $stack[] = $gs;
                    break;
                case 'Q':
                    if ($stack) {
                        $gs = array_pop($stack);
                    }
                    break;
                case 'cm':
                    if (count($ops) >= 6) {
                        $m = array_map('floatval', array_slice($ops, -6));
                        $gs['ctm'] = self::mul($m, $gs['ctm']);
                    }
                    break;
                case 'w':
                    $gs['lw'] = (float) (end($ops) ?: 0);
                    break;
                case 'gs':
                    $this->extGState(end($ops), $res, $gs);
                    break;
                // Couleurs
                case 'g': case 'G': case 'rg': case 'RG': case 'k': case 'K':
                    $type = ['g' => 'gray', 'G' => 'gray', 'rg' => 'rgb', 'RG' => 'rgb', 'k' => 'cmyk', 'K' => 'cmyk'][$op];
                    $vals = array_map('floatval', array_slice($ops, $type === 'gray' ? -1 : ($type === 'rgb' ? -3 : -4)));
                    $this->useColor(['type' => $type]);
                    if (ctype_lower($op)) {
                        $gs['fill'] = [$type, $vals];
                    } else {
                        $gs['stroke'] = [$type, $vals];
                    }
                    break;
                case 'cs': case 'CS':
                    $cs = $this->colorSpace(end($ops), $res);
                    if (ctype_lower($op)) {
                        $gs['fill'] = [$cs['type'], [], $cs];
                    } else {
                        $gs['stroke'] = [$cs['type'], [], $cs];
                    }
                    break;
                case 'sc': case 'scn': case 'SC': case 'SCN':
                    $key = ctype_lower($op[0]) ? 'fill' : 'stroke';
                    $cs = $gs[$key][2] ?? ['type' => $gs[$key][0]];
                    if (($cs['type'] ?? '') === 'pattern' && end($ops) instanceof PdfName) {
                        $this->pattern(end($ops), $res);
                    } else {
                        $this->useColor($cs);
                    }
                    $gs[$key] = [$cs['type'], array_map('floatval', array_filter($ops, 'is_float')), $cs];
                    break;
                case 'sh':
                    $sh = $this->doc->dict($this->resource($res, 'Shading', end($ops)));
                    if ($sh) {
                        $this->useColor($this->colorSpace($sh->get('ColorSpace'), $res));
                        $this->paint($gs['clip'] ?? null, $gs);
                    }
                    break;
                // Tracés
                case 'm': case 'l':
                    if (count($ops) >= 2) {
                        [$x, $y] = self::pt($gs['ctm'], (float) $ops[count($ops) - 2], (float) $ops[count($ops) - 1]);
                        $path = self::union($path, [$x, $y, $x, $y]);
                    }
                    break;
                case 'c': case 'v': case 'y':
                    $nums = array_values(array_filter($ops, static fn($v) => is_float($v)));
                    for ($k = 0; $k + 1 < count($nums); $k += 2) {
                        [$x, $y] = self::pt($gs['ctm'], $nums[$k], $nums[$k + 1]);
                        $path = self::union($path, [$x, $y, $x, $y]);
                    }
                    break;
                case 're':
                    if (count($ops) >= 4) {
                        [$x, $y, $w, $h] = array_map('floatval', array_slice($ops, -4));
                        $path = self::union($path, self::bboxOf($gs['ctm'], $x, $y, $x + $w, $y + $h));
                    }
                    break;
                case 'W': case 'W*':
                    $pendingClip = true;
                    break;
                case 'n':
                    if ($pendingClip && $path) {
                        $gs['clip'] = self::inter($gs['clip'], $path) ?? [0, 0, 0, 0];
                    }
                    $path = null;
                    $pendingClip = false;
                    break;
                case 'f': case 'F': case 'f*': case 'B': case 'B*': case 'b': case 'b*': case 'S': case 's':
                    $fill = !in_array($op, ['S', 's'], true);
                    $stroke = !in_array($op, ['f', 'F', 'f*'], true);
                    if ($path) {
                        $white = $fill && self::isWhite($gs['fill']);
                        if ($fill && $gs['opFill'] && $white) {
                            $this->pg['white_op']++;
                        }
                        if ($stroke) {
                            $scale = sqrt(abs($gs['ctm'][0] * $gs['ctm'][3] - $gs['ctm'][1] * $gs['ctm'][2])) ?: 1;
                            if (count($this->pg['strokes']) < 20000) {
                                $this->pg['strokes'][] = $gs['lw'] * $scale;
                            }
                            if ($gs['op'] && self::isWhite($gs['stroke'])) {
                                $this->pg['white_op']++;
                            }
                        }
                        if (!($white && !$stroke)) {
                            $half = $stroke ? $gs['lw'] / 2 : 0;
                            $this->paint([$path[0] - $half, $path[1] - $half, $path[2] + $half, $path[3] + $half], $gs);
                        }
                        if ($pendingClip) {
                            $gs['clip'] = self::inter($gs['clip'], $path) ?? [0, 0, 0, 0];
                        }
                    }
                    $path = null;
                    $pendingClip = false;
                    break;
                // Images et formulaires
                case 'Do':
                    $this->xobject(end($ops), $res, $gs, $depth);
                    break;
                case 'BI':
                    $this->inlineImage($s, $p, $gs);
                    break;
                // Texte
                case 'BT':
                    $tm = $tlm = [1, 0, 0, 1, 0, 0];
                    break;
                case 'Tf':
                    $fs = (float) end($ops);
                    $fname = $ops[count($ops) - 2] ?? null;
                    $fd = $fname instanceof PdfName ? $this->doc->dict($this->resource($res, 'Font', $fname)) : null;
                    $font2 = $fd && $fd->name('Subtype') === 'Type0';
                    break;
                case 'TL':
                    $tl = (float) end($ops);
                    break;
                case 'Tm':
                    if (count($ops) >= 6) {
                        $tm = $tlm = array_map('floatval', array_slice($ops, -6));
                    }
                    break;
                case 'Td': case 'TD':
                    if (count($ops) >= 2) {
                        [$tx, $ty] = [(float) $ops[count($ops) - 2], (float) $ops[count($ops) - 1]];
                        if ($op === 'TD') {
                            $tl = -$ty;
                        }
                        $tlm = self::mul([1, 0, 0, 1, $tx, $ty], $tlm);
                        $tm = $tlm;
                    }
                    break;
                case 'T*':
                    $tlm = self::mul([1, 0, 0, 1, 0, -$tl], $tlm);
                    $tm = $tlm;
                    break;
                case 'Tj': case "'": case '"': case 'TJ':
                    if ($op !== 'Tj' && $op !== 'TJ') {
                        $tlm = self::mul([1, 0, 0, 1, 0, -$tl], $tlm);
                        $tm = $tlm;
                    }
                    $arg = end($ops);
                    $chars = 0;
                    if ($arg instanceof PdfString) {
                        $chars = strlen($arg->bytes);
                    } elseif (is_array($arg)) {
                        foreach ($arg as $x) {
                            if ($x instanceof PdfString) {
                                $chars += strlen($x->bytes);
                            }
                        }
                    }
                    if ($font2) {
                        $chars = intdiv($chars, 2);
                    }
                    if ($chars > 0 && $fs != 0.0) {
                        $trm = self::mul($tm, $gs['ctm']);
                        $wText = $chars * abs($fs) * 0.5;
                        $bb = self::bboxOf($trm, 0, -0.2 * abs($fs), $wText, 0.8 * abs($fs));
                        $bb = self::inter($gs['clip'], $bb) ?? null;
                        if ($bb) {
                            $size = abs($fs) * sqrt(abs($trm[0] * $trm[3] - $trm[1] * $trm[2])) / max(abs($fs), 0.0001);
                            if (count($this->pg['text']) < 2000) {
                                $this->pg['text'][] = ['bbox' => array_map(static fn($v) => round($v, 2), $bb), 'size_pt' => round($size, 2)];
                            }
                            $this->paint($bb, $gs);
                            if ($gs['opFill'] && self::isWhite($gs['fill'])) {
                                $this->pg['white_op']++;
                            }
                        }
                        // Avancée approximative
                        $tm = self::mul([1, 0, 0, 1, $wText, 0], $tm);
                    }
                    break;
            }
            $ops = [];
        }
    }

    private static function isWhite(array $c): bool
    {
        [$type, $v] = $c;
        if (!$v) {
            return false;
        }
        return match ($type) {
            'gray' => abs($v[0] - 1) < 0.001,
            'rgb' => count($v) === 3 && min($v) > 0.999,
            'cmyk' => count($v) === 4 && max($v) < 0.001,
            default => false,
        };
    }

    private function resource(?PdfDict $res, string $cat, mixed $name): mixed
    {
        if (!$res || !$name instanceof PdfName) {
            return null;
        }
        $d = $this->doc->dict($res->get($cat));
        return $d?->get($name->name);
    }

    private function extGState(mixed $name, ?PdfDict $res, array &$gs): void
    {
        $g = $this->doc->dict($this->resource($res, 'ExtGState', $name));
        if (!$g) {
            return;
        }
        $ca = $this->doc->num($g->get('ca'));
        $CA = $this->doc->num($g->get('CA'));
        if (($ca !== null && $ca < 0.999) || ($CA !== null && $CA < 0.999)) {
            $this->pg['transparency']['opacity'] = true;
        }
        $sm = $this->doc->resolve($g->get('SMask'));
        if ($sm !== null && !($sm instanceof PdfName && $sm->name === 'None')) {
            $this->pg['transparency']['softmask'] = true;
        }
        $bm = $this->doc->resolve($g->get('BM'));
        $bmName = $bm instanceof PdfName ? $bm->name : (is_array($bm) && ($bm[0] ?? null) instanceof PdfName ? $bm[0]->name : null);
        if ($bmName !== null && !in_array($bmName, ['Normal', 'Compatible'], true)) {
            $this->pg['transparency']['blend'] = true;
        }
        $OP = $this->doc->resolve($g->get('OP'));
        $op = $this->doc->resolve($g->get('op'));
        if (is_bool($OP)) {
            $gs['op'] = $OP;
            $gs['opFill'] = is_bool($op) ? $op : $OP;
        } elseif (is_bool($op)) {
            $gs['opFill'] = $op;
        }
        if ($gs['op'] || $gs['opFill']) {
            $this->pg['overprint']++;
        }
    }

    /** Espace colorimétrique : type et éventuels noms de tons directs. */
    private function colorSpace(mixed $cs, ?PdfDict $res, int $depth = 0): array
    {
        $v = $this->doc->resolve($cs);
        if ($v instanceof PdfName) {
            $map = ['DeviceRGB' => 'rgb', 'RGB' => 'rgb', 'DeviceCMYK' => 'cmyk', 'CMYK' => 'cmyk', 'DeviceGray' => 'gray', 'G' => 'gray', 'Pattern' => 'pattern'];
            if (isset($map[$v->name])) {
                return ['type' => $map[$v->name]];
            }
            if ($depth === 0 && $res) {
                $d = $this->doc->dict($res->get('ColorSpace'));
                if ($d && $d->has($v->name)) {
                    return $this->colorSpace($d->get($v->name), $res, $depth + 1);
                }
            }
            return ['type' => 'unknown'];
        }
        if (!is_array($v) || !$v || $depth > 6) {
            return ['type' => 'unknown'];
        }
        $family = $this->doc->resolve($v[0]);
        $family = $family instanceof PdfName ? $family->name : '';
        switch ($family) {
            case 'ICCBased':
                $st = $this->doc->resolve($v[1] ?? null);
                $n = $st instanceof PdfStream ? (int) ($this->doc->num($st->dict->get('N')) ?? 3) : 3;
                return ['type' => [1 => 'gray', 3 => 'rgb', 4 => 'cmyk'][$n] ?? 'unknown', 'icc' => true];
            case 'CalRGB':
                return ['type' => 'rgb'];
            case 'CalGray':
                return ['type' => 'gray'];
            case 'Lab':
                return ['type' => 'lab'];
            case 'Indexed': case 'I':
                $b = $this->colorSpace($v[1] ?? null, $res, $depth + 1);
                return $b + ['indexed' => true];
            case 'Pattern':
                return ['type' => 'pattern'];
            case 'Separation':
                $nm = $this->doc->resolve($v[1] ?? null);
                $name = $nm instanceof PdfName ? $nm->name : '?';
                if ($name === 'All') {
                    return ['type' => 'registration'];
                }
                if ($name === 'None') {
                    return ['type' => 'none'];
                }
                if (in_array($name, self::PROCESS, true)) {
                    return ['type' => 'cmyk'];
                }
                return ['type' => 'spot', 'names' => [$name]];
            case 'DeviceN':
                $names = [];
                foreach ($this->doc->arr($v[1] ?? null) as $x) {
                    $x = $this->doc->resolve($x);
                    if ($x instanceof PdfName && !in_array($x->name, array_merge(self::PROCESS, ['None', 'All']), true)) {
                        $names[] = $x->name;
                    }
                }
                return $names ? ['type' => 'spot', 'names' => $names] : ['type' => 'cmyk'];
        }
        return ['type' => 'unknown'];
    }

    private function useColor(array $cs): void
    {
        $t = $cs['type'] ?? 'unknown';
        if ($t === 'registration') {
            $this->pg['registration']++;
            return;
        }
        if (in_array($t, ['unknown', 'pattern', 'none'], true)) {
            return;
        }
        $this->colorUse[$t] = true;
        $this->pg['colors'][$t] = true;
        foreach ($cs['names'] ?? [] as $n) {
            $this->spots[$n] ??= ['name' => $n, 'pages' => []];
            $this->spots[$n]['pages'][$this->pageNo] = $this->pageNo;
        }
    }

    private function pattern(PdfName $name, ?PdfDict $res): void
    {
        $pd = $this->doc->dict($this->resource($res, 'Pattern', $name));
        if (!$pd) {
            return;
        }
        $sh = $this->doc->dict($pd->get('Shading'));
        if ($sh) {
            $this->useColor($this->colorSpace($sh->get('ColorSpace'), $res));
        }
        $pres = $this->doc->dict($pd->get('Resources'));
        if ($pres) {
            $this->collectFonts($pres);
        }
    }

    private function collectFonts(?PdfDict $res): void
    {
        $fd = $res ? $this->doc->dict($res->get('Font')) : null;
        if (!$fd) {
            return;
        }
        foreach ($fd->e as $key => $ref) {
            $id = $ref instanceof PdfRef ? 'o' . $ref->num : 'n' . $key . md5(serialize($ref));
            if (isset($this->fonts[$id])) {
                $this->fonts[$id]['pages'][$this->pageNo] = $this->pageNo;
                continue;
            }
            $f = $this->doc->dict($ref);
            if (!$f) {
                continue;
            }
            $sub = $f->name('Subtype') ?? '?';
            $base = $f->name('BaseFont') ?? ($sub === 'Type3' ? 'Type3 ' . $key : (string) $key);
            $desc = $this->doc->dict($f->get('FontDescriptor'));
            $cid = null;
            if ($sub === 'Type0') {
                $df = $this->doc->arr($f->get('DescendantFonts'));
                $cid = $this->doc->dict($df[0] ?? null);
                $desc = $cid ? $this->doc->dict($cid->get('FontDescriptor')) : null;
            }
            $embedded = $sub === 'Type3' || ($desc && ($desc->has('FontFile') || $desc->has('FontFile2') || $desc->has('FontFile3')));
            $this->fonts[$id] = [
                'name' => preg_replace('/^[A-Z]{6}\+/', '', $base), 'subtype' => $sub . ($cid ? '/' . ($cid->name('Subtype') ?? '') : ''),
                'embedded' => (bool) $embedded, 'subset' => (bool) preg_match('/^[A-Z]{6}\+/', $base), 'pages' => [$this->pageNo => $this->pageNo],
            ];
        }
    }

    private function xobject(mixed $name, ?PdfDict $res, array $gs, int $depth): void
    {
        $ref = $this->resource($res, 'XObject', $name);
        $x = $this->doc->resolve($ref);
        if (!$x instanceof PdfStream) {
            if ($name instanceof PdfName) {
                $this->external[] = 'XObject manquant : ' . $name->name;
            }
            return;
        }
        $d = $x->dict;
        if ($d->has('OPI')) {
            $this->external[] = 'Lien OPI (image basse définition à remplacer)';
        }
        if ($d->has('F')) {
            $f = $this->doc->resolve($d->get('F'));
            $this->external[] = 'Fichier externe : ' . ($f instanceof PdfString ? mb_substr($f->text(), 0, 120) : 'référence');
        }
        $sub = $d->name('Subtype');
        if ($sub === 'Image') {
            $id = $ref instanceof PdfRef ? 'o' . $ref->num : 'i' . md5($x->raw);
            $this->image($id, $d, $gs, $name instanceof PdfName ? $name->name : 'image');
            return;
        }
        if ($sub === 'Form') {
            if ($d->has('Ref')) {
                $this->external[] = 'Page importée d\'un autre PDF (XObject de référence)';
            }
            $matrix = $this->doc->arr($d->get('Matrix'));
            $m = count($matrix) === 6 ? array_map(fn($v) => (float) ($this->doc->num($v) ?? 0), $matrix) : [1, 0, 0, 1, 0, 0];
            $ctm = self::mul($m, $gs['ctm']);
            $bbox = $this->doc->box($d->get('BBox'));
            $clip = $bbox ? self::inter($gs['clip'], self::bboxOf($ctm, ...$bbox)) ?? [0, 0, 0, 0] : $gs['clip'];
            $group = $this->doc->dict($d->get('Group'));
            if ($group && $group->name('S') === 'Transparency') {
                $this->pg['transparency']['group'] = true;
            }
            $fres = $this->doc->dict($d->get('Resources')) ?? $res;
            $this->collectFonts($fres);
            try {
                $this->run($this->doc->decode($x), $fres, $ctm, $depth + 1, $clip);
            } catch (PdfException) {
                $this->doc->problems[] = 'content';
            }
        }
    }

    private function image(string $id, PdfDict $d, array $gs, string $label): void
    {
        $w = (int) ($this->doc->num($d->get('Width')) ?? 0);
        $h = (int) ($this->doc->num($d->get('Height')) ?? 0);
        $m = $gs['ctm'];
        $wPt = hypot($m[0], $m[1]);
        $hPt = hypot($m[2], $m[3]);
        $mask = $this->doc->resolve($d->get('ImageMask')) === true;
        if (!isset($this->images[$id])) {
            $cs = $mask ? ['type' => 'mask'] : $this->colorSpace($d->get('ColorSpace'), null);
            $csRaw = $this->doc->resolve($d->get('ColorSpace'));
            if (!$mask && $csRaw instanceof PdfName && $cs['type'] === 'unknown') {
                $cs = ['type' => 'unknown'];
            }
            $this->images[$id] = [
                'name' => $label, 'width' => $w, 'height' => $h, 'bpc' => (int) ($this->doc->num($d->get('BitsPerComponent')) ?? 8),
                'color' => $cs['type'], 'icc' => !empty($cs['icc']), 'spots' => $cs['names'] ?? [],
                'smask' => $d->has('SMask') || $d->has('Mask'), 'mask' => $mask, 'placements' => [],
            ];
            if (!$mask) {
                $this->useColor($cs);
            }
            if ($d->has('SMask')) {
                $this->pg['transparency']['image'] = true;
            }
        }
        $this->pg['images']++;
        if ($wPt > 0.01 && $hPt > 0.01 && count($this->images[$id]['placements']) < 50) {
            $this->images[$id]['placements'][] = [
                'page' => $this->pageNo, 'w_mm' => self::mm($wPt), 'h_mm' => self::mm($hPt),
                'ppi_x' => round($w / ($wPt / 72), 1), 'ppi_y' => round($h / ($hPt / 72), 1),
            ];
        }
        $this->paint(self::bboxOf($m, 0, 0, 1, 1), $gs);
    }

    private function inlineImage(string $s, int &$p, array $gs): void
    {
        $props = [];
        for ($guard = 0; $guard < 200; $guard++) {
            PdfDocument::skipWs($s, $p);
            if (substr($s, $p, 2) === 'ID') {
                $p += 3;
                break;
            }
            try {
                $k = PdfDocument::parse($s, $p);
                $v = PdfDocument::parse($s, $p);
            } catch (PdfException) {
                return;
            }
            if ($k instanceof PdfName) {
                $props[$k->name] = $v;
            }
        }
        // Fin des données : « EI » isolé par des blancs
        if (preg_match('/[ \t\r\n\f\0]EI(?=[ \t\r\n\f\0]|$)/', $s, $m, PREG_OFFSET_CAPTURE, $p)) {
            $p = $m[0][1] + 3;
        } else {
            $p = strlen($s);
        }
        $d = new PdfDict([
            'Width' => $props['W'] ?? $props['Width'] ?? 0, 'Height' => $props['H'] ?? $props['Height'] ?? 0,
            'BitsPerComponent' => $props['BPC'] ?? $props['BitsPerComponent'] ?? 8, 'ColorSpace' => self::inlineCs($props['CS'] ?? $props['ColorSpace'] ?? null),
            'ImageMask' => $props['IM'] ?? $props['ImageMask'] ?? false,
        ]);
        $this->image('inline' . $this->pageNo . '_' . count($this->images), $d, $gs, 'image intégrée');
    }

    private static function inlineCs(mixed $cs): mixed
    {
        if ($cs instanceof PdfName) {
            return new PdfName(['G' => 'DeviceGray', 'RGB' => 'DeviceRGB', 'CMYK' => 'DeviceCMYK', 'I' => 'Indexed'][$cs->name] ?? $cs->name);
        }
        return $cs;
    }

    /** Ressources des formulaires (polices utilisées dans des XObject, même chiffrés). @return list<PdfDict> */
    private function xobjectFonts(?PdfDict $res, int $depth = 0): array
    {
        $out = [];
        $xo = $res && $depth < 6 ? $this->doc->dict($res->get('XObject')) : null;
        foreach ($xo ? $xo->e : [] as $ref) {
            $d = $this->doc->dict($ref);
            if ($d && $d->name('Subtype') === 'Form' && ($r = $this->doc->dict($d->get('Resources')))) {
                $out[] = $r;
                array_push($out, ...$this->xobjectFonts($r, $depth + 1));
            }
        }
        return $out;
    }
}
