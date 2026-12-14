<?php
declare(strict_types=1);

namespace App\Services\Preflight\Pdf;

/**
 * Copie corrigée d'un PDF, en restant vectoriel : chaque page source devient un formulaire (XObject Form)
 * avec toutes ses ressources copiées, placé sur une nouvelle page.
 *
 * Modes :
 *  - « mirror » : fond perdu ajouté par symétrie des bords (le contenu proche du massicot est reflété dans la
 *    zone de fond perdu ; le format fini et le contenu ne bougent pas) ;
 *  - « scale »  : le contenu est agrandi depuis le centre pour couvrir le fond perdu (le format fini ne change
 *    pas mais le contenu est légèrement agrandi et rogné : à réserver aux fonds sans texte au bord) ;
 *  - « boxes »  : aucun ajout ; le fond perdu existe déjà dans la page : on définit TrimBox / BleedBox.
 *
 * Le fichier source n'est jamais modifié. Les annotations (liens, commentaires) ne sont pas reprises.
 */
final class PdfBleedWriter
{
    private array $objects = [];   // num => contenu sérialisé (sans « obj/endobj »)
    private array $map = [];       // num source => num cible
    private int $next = 1;

    public function __construct(private readonly PdfDocument $src)
    {
        if ($src->encrypted) {
            throw new PdfException('Document chiffré : correction impossible sans le mot de passe.');
        }
    }

    /**
     * @param array<int,array{x0:float,y0:float,x1:float,y1:float}> $trims format fini de chaque page (points, repère source) ; absent = TrimBox ou CropBox
     * @return string octets du nouveau PDF
     */
    public function build(string $mode, float $bleedPt, array $trims = []): string
    {
        if (!in_array($mode, ['mirror', 'scale', 'boxes'], true)) {
            throw new PdfException('Mode de correction inconnu.');
        }
        $pages = $this->src->pages();
        if (!$pages) {
            throw new PdfException('Aucune page à corriger.');
        }
        $catalogNum = $this->alloc();
        $pagesNum = $this->alloc();
        $kids = [];
        foreach ($pages as $i => $p) {
            $media = $p['media'] ?? [0, 0, 612, 792];
            $crop = $p['crop'] ?? $media;
            $trimBox = $this->src->box($p['dict']->get('TrimBox'));
            $t = isset($trims[$i]) ? [$trims[$i]['x0'], $trims[$i]['y0'], $trims[$i]['x1'], $trims[$i]['y1']] : ($trimBox ?? $crop);
            $w = $t[2] - $t[0];
            $h = $t[3] - $t[1];
            if ($w <= 1 || $h <= 1) {
                throw new PdfException('Format de page invalide (page ' . ($i + 1) . ').');
            }
            if ($mode !== 'boxes' && ($bleedPt > $w / 2 || $bleedPt > $h / 2)) {
                throw new PdfException('Fond perdu plus grand que la moitié de la page.');
            }
            // Formulaire = page source (boîte visible = CropBox, qui peut contenir un fond perdu partiel)
            $content = gzcompress($this->src->pageContent($p['dict']), 6);
            $res = $p['resources'] ? $this->copy($p['resources']) : '<<>>';
            $group = $this->src->dict($p['dict']->get('Group'));
            $formDict = '<< /Type /XObject /Subtype /Form /FormType 1 /BBox ' . self::rect($crop) . ' /Resources ' . $res
                . ($group ? ' /Group ' . $this->copy($group) : '') . ' /Filter /FlateDecode /Length ' . strlen($content) . ' >>';
            $formNum = $this->alloc();
            $this->objects[$formNum] = $formDict . "\nstream\n" . $content . "\nendstream";

            $ops = [];
            if ($mode === 'boxes') {
                $newMedia = [0, 0, $crop[2] - $crop[0], $crop[3] - $crop[1]];
                $ops[] = self::cm([1, 0, 0, 1, -$crop[0], -$crop[1]]) . ' /Fm Do';
                $trim = [$t[0] - $crop[0], $t[1] - $crop[1], $t[2] - $crop[0], $t[3] - $crop[1]];
                $bleedBox = [max(0, $trim[0] - $bleedPt), max(0, $trim[1] - $bleedPt), min($newMedia[2], $trim[2] + $bleedPt), min($newMedia[3], $trim[3] + $bleedPt)];
            } else {
                $b = $bleedPt;
                $newMedia = [0, 0, $w + 2 * $b, $h + 2 * $b];
                $trim = [$b, $b, $b + $w, $b + $h];
                $bleedBox = $newMedia;
                $place = [1, 0, 0, 1, $b - $t[0], $b - $t[1]];
                if ($mode === 'mirror') {
                    // 8 zones : 4 bords + 4 coins, chacune reflétée par rapport au bord de coupe et découpée
                    $L = $b;
                    $R = $b + $w;
                    $B = $b;
                    $T = $b + $h;
                    $zones = [
                        [[0, $B, $L, $T], [-1, 0, 0, 1, 2 * $L, 0]],
                        [[$R, $B, $R + $b, $T], [-1, 0, 0, 1, 2 * $R, 0]],
                        [[$L, 0, $R, $B], [1, 0, 0, -1, 0, 2 * $B]],
                        [[$L, $T, $R, $T + $b], [1, 0, 0, -1, 0, 2 * $T]],
                        [[0, 0, $L, $B], [-1, 0, 0, -1, 2 * $L, 2 * $B]],
                        [[$R, 0, $R + $b, $B], [-1, 0, 0, -1, 2 * $R, 2 * $B]],
                        [[0, $T, $L, $T + $b], [-1, 0, 0, -1, 2 * $L, 2 * $T]],
                        [[$R, $T, $R + $b, $T + $b], [-1, 0, 0, -1, 2 * $R, 2 * $T]],
                    ];
                    $e = 0.4; // recouvrement vers l'intérieur : évite un filet blanc d'anticrénelage au bord de coupe
                    foreach ($zones as [$z, $m]) {
                        if ($z[2] == $L) { $z[2] += $e; }
                        if ($z[0] == $R) { $z[0] -= $e; }
                        if ($z[3] == $B) { $z[3] += $e; }
                        if ($z[1] == $T) { $z[1] -= $e; }
                        $ops[] = 'q ' . self::num($z[0]) . ' ' . self::num($z[1]) . ' ' . self::num($z[2] - $z[0]) . ' ' . self::num($z[3] - $z[1]) . ' re W n '
                            . self::cm($m) . ' ' . self::cm($place) . ' /Fm Do Q';
                    }
                    // Page d'origine par-dessus (son éventuel fond perdu partiel est conservé)
                    $ops[] = 'q ' . self::cm($place) . ' /Fm Do Q';
                } else {
                    $s = max(($w + 2 * $b) / $w, ($h + 2 * $b) / $h);
                    $cx = $b + $w / 2;
                    $cy = $b + $h / 2;
                    $ops[] = 'q 0 0 ' . self::num($newMedia[2]) . ' ' . self::num($newMedia[3]) . ' re W n '
                        . self::cm([$s, 0, 0, $s, $cx - $s * $cx, $cy - $s * $cy]) . ' ' . self::cm($place) . ' /Fm Do Q';
                }
            }
            $stream = gzcompress(implode("\n", $ops), 6);
            $contentNum = $this->alloc();
            $this->objects[$contentNum] = '<< /Filter /FlateDecode /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
            $pageNum = $this->alloc();
            $this->objects[$pageNum] = '<< /Type /Page /Parent ' . $pagesNum . ' 0 R /MediaBox ' . self::rect($newMedia)
                . ' /TrimBox ' . self::rect($trim) . ' /BleedBox ' . self::rect($bleedBox)
                . ($p['rotate'] ? ' /Rotate ' . (int) $p['rotate'] : '')
                . ' /Resources << /XObject << /Fm ' . $formNum . ' 0 R >> >>'
                . ($group ? ' /Group << /S /Transparency /CS /DeviceCMYK >>' : '')
                . ' /Contents ' . $contentNum . ' 0 R >>';
            $kids[] = $pageNum . ' 0 R';
        }
        $this->objects[$pagesNum] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $root = $this->src->root();
        $oi = $root ? $root->get('OutputIntents') : null;
        $this->objects[$catalogNum] = '<< /Type /Catalog /Pages ' . $pagesNum . ' 0 R' . ($oi !== null ? ' /OutputIntents ' . $this->copy($oi) : '') . ' >>';
        $infoNum = $this->alloc();
        $this->objects[$infoNum] = '<< /Producer (HO CREATIVE Preflight) /CreationDate (D:' . date('YmdHis') . ') >>';

        $out = "%PDF-1.6\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        ksort($this->objects);
        foreach ($this->objects as $num => $body) {
            $offsets[$num] = strlen($out);
            $out .= $num . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $max = max(array_keys($this->objects));
        $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($n = 1; $n <= $max; $n++) {
            $out .= isset($offsets[$n]) ? sprintf("%010d 00000 n \n", $offsets[$n]) : "0000000000 65535 f \n";
        }
        $out .= 'trailer << /Size ' . ($max + 1) . ' /Root ' . $catalogNum . ' 0 R /Info ' . $infoNum . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $out;
    }

    private function alloc(): int
    {
        return $this->next++;
    }

    /* ------------------------------------------------------------------ Copie d'objets */

    /** Sérialise une valeur source, en recopiant récursivement les objets référencés. */
    private function copy(mixed $v, int $depth = 0): string
    {
        if ($depth > 200) {
            throw new PdfException('Structure trop profonde.');
        }
        if ($v instanceof PdfRef) {
            if (!isset($this->map[$v->num])) {
                $n = $this->alloc();
                $this->map[$v->num] = $n;
                $obj = $this->src->object($v->num);
                if ($obj instanceof PdfStream) {
                    $this->objects[$n] = $this->copyDict($obj->dict, $depth, ['Length' => strlen($obj->raw)]) . "\nstream\n" . $obj->raw . "\nendstream";
                } else {
                    $this->objects[$n] = $this->copy($obj, $depth + 1);
                }
            }
            return $this->map[$v->num] . ' 0 R';
        }
        if ($v instanceof PdfStream) {
            // Flux direct (cas rare) : devient un objet indirect
            $n = $this->alloc();
            $this->objects[$n] = $this->copyDict($v->dict, $depth, ['Length' => strlen($v->raw)]) . "\nstream\n" . $v->raw . "\nendstream";
            return $n . ' 0 R';
        }
        if ($v instanceof PdfDict) {
            return $this->copyDict($v, $depth);
        }
        if (is_array($v)) {
            return '[' . implode(' ', array_map(fn($x) => $this->copy($x, $depth + 1), $v)) . ']';
        }
        if ($v instanceof PdfName) {
            return self::name($v->name);
        }
        if ($v instanceof PdfString) {
            return '<' . bin2hex($v->bytes) . '>';
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if ($v === null) {
            return 'null';
        }
        return self::num((float) $v, is_int($v));
    }

    private function copyDict(PdfDict $d, int $depth, array $override = []): string
    {
        $parts = [];
        foreach ($d->e as $k => $val) {
            // Liens vers l'arborescence d'origine : non repris
            if (in_array($k, ['Parent', 'P', 'StructParent', 'StructParents', 'Annots', 'B'], true) || array_key_exists($k, $override)) {
                continue;
            }
            $parts[] = self::name($k) . ' ' . $this->copy($val, $depth + 1);
        }
        foreach ($override as $k => $val) {
            $parts[] = self::name($k) . ' ' . $val;
        }
        return '<< ' . implode(' ', $parts) . ' >>';
    }

    private static function name(string $n): string
    {
        return '/' . preg_replace_callback('/[^!-~]|[#()<>\[\]{}\/%]/', static fn($m) => sprintf('#%02X', ord($m[0])), $n);
    }

    public static function num(float $v, bool $int = false): string
    {
        if ($int || floor($v) == $v && abs($v) < 1e12) {
            return (string) (int) $v;
        }
        return rtrim(rtrim(sprintf('%.5F', $v), '0'), '.');
    }

    private static function rect(array $r): string
    {
        return '[' . implode(' ', array_map([self::class, 'num'], array_map('floatval', $r))) . ']';
    }

    private static function cm(array $m): string
    {
        return implode(' ', array_map(static fn($v) => self::num((float) $v), $m)) . ' cm';
    }
}
