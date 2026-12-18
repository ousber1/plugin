<?php
declare(strict_types=1);

namespace App\Services\BonDesigner\Pdf;

/**
 * Police TrueType : lecture des tables utiles (cmap, hmtx, head, hhea, OS/2, post), largeurs des glyphes
 * et sous-ensemble pour l'incorporation PDF (les identifiants de glyphes sont conservés : les glyphes
 * inutilisés sont vidés, la table glyf / loca est reconstruite).
 */
final class TtfFont
{
    public string $name;
    public int $unitsPerEm = 1000;
    public float $ascent = 0.9;
    public float $descent = -0.2;
    public float $capHeight = 0.7;
    public float $italicAngle = 0.0;
    public array $bbox = [0, -200, 1000, 900];
    public int $numGlyphs = 0;

    /** @var array<int,int> code Unicode → glyphe */
    private array $cmap = [];
    /** @var array<int,int> largeur (unités) par glyphe */
    private array $advances = [];
    private array $tables = [];
    private bool $longLoca = false;

    private static array $cache = [];

    public static function load(string $path): self
    {
        return self::$cache[$path] ??= new self($path);
    }

    private function __construct(private string $path)
    {
        $data = @file_get_contents($path);
        if ($data === false || strlen($data) < 12) {
            throw new \RuntimeException('Police introuvable : ' . basename($path));
        }
        $this->data = $data;
        $n = $this->u16(4);
        for ($i = 0; $i < $n; $i++) {
            $o = 12 + 16 * $i;
            $this->tables[substr($data, $o, 4)] = [$this->u32($o + 8), $this->u32($o + 12)];
        }
        foreach (['head', 'hhea', 'maxp', 'hmtx', 'cmap', 'loca', 'glyf'] as $req) {
            if (!isset($this->tables[$req])) {
                throw new \RuntimeException('Police TrueType incomplète (' . $req . ') : ' . basename($path));
            }
        }
        $this->name = preg_replace('/[^A-Za-z0-9-]/', '', pathinfo($path, PATHINFO_FILENAME)) ?: 'Font';
        $h = $this->tables['head'][0];
        $this->unitsPerEm = $this->u16($h + 18);
        $this->bbox = [$this->s16($h + 36), $this->s16($h + 38), $this->s16($h + 40), $this->s16($h + 42)];
        $this->longLoca = $this->s16($h + 50) === 1;
        $hh = $this->tables['hhea'][0];
        $this->ascent = $this->s16($hh + 4) / $this->unitsPerEm;
        $this->descent = $this->s16($hh + 6) / $this->unitsPerEm;
        $numH = $this->u16($hh + 34);
        $this->numGlyphs = $this->u16($this->tables['maxp'][0] + 4);
        if (isset($this->tables['OS/2'])) {
            $os = $this->tables['OS/2'][0];
            if ($this->u16($os) >= 2 && $this->tables['OS/2'][1] >= 90) {
                $this->capHeight = $this->s16($os + 88) / $this->unitsPerEm;
            }
        }
        if (isset($this->tables['post'])) {
            $p = $this->tables['post'][0];
            $this->italicAngle = $this->s16($p + 4) + $this->u16($p + 6) / 65536;
        }
        $hm = $this->tables['hmtx'][0];
        $last = 0;
        for ($g = 0; $g < $this->numGlyphs; $g++) {
            if ($g < $numH) {
                $last = $this->u16($hm + 4 * $g);
            }
            $this->advances[$g] = $last;
        }
        $this->readCmap();
    }

    private string $data;

    private function u16(int $o): int
    {
        return (ord($this->data[$o]) << 8) | ord($this->data[$o + 1]);
    }

    private function s16(int $o): int
    {
        $v = $this->u16($o);
        return $v >= 0x8000 ? $v - 0x10000 : $v;
    }

    private function u32(int $o): int
    {
        return (int) unpack('N', substr($this->data, $o, 4))[1];
    }

    private function readCmap(): void
    {
        $base = $this->tables['cmap'][0];
        $n = $this->u16($base + 2);
        $best = null;
        $bestScore = -1;
        for ($i = 0; $i < $n; $i++) {
            $pid = $this->u16($base + 4 + 8 * $i);
            $eid = $this->u16($base + 6 + 8 * $i);
            $off = $base + $this->u32($base + 8 + 8 * $i);
            $fmt = $this->u16($off);
            $score = ($fmt === 12 ? 10 : ($fmt === 4 ? 5 : 0)) + ($pid === 3 ? 2 : ($pid === 0 ? 1 : 0)) + ($eid === 10 ? 1 : 0);
            if (($fmt === 4 || $fmt === 12) && $score > $bestScore) {
                $best = $off;
                $bestScore = $score;
            }
        }
        if ($best === null) {
            return;
        }
        if ($this->u16($best) === 12) {
            $groups = $this->u32($best + 12);
            for ($i = 0; $i < $groups; $i++) {
                $o = $best + 16 + 12 * $i;
                $start = $this->u32($o);
                $end = $this->u32($o + 4);
                $g = $this->u32($o + 8);
                if ($end - $start > 70000) {
                    continue;
                }
                for ($c = $start; $c <= $end; $c++) {
                    $this->cmap[$c] = $g + ($c - $start);
                }
            }
            return;
        }
        $segX2 = $this->u16($best + 6);
        $seg = $segX2 >> 1;
        $ends = $best + 14;
        $starts = $ends + $segX2 + 2;
        $deltas = $starts + $segX2;
        $ranges = $deltas + $segX2;
        for ($i = 0; $i < $seg; $i++) {
            $end = $this->u16($ends + 2 * $i);
            $start = $this->u16($starts + 2 * $i);
            $delta = $this->s16($deltas + 2 * $i);
            $ro = $this->u16($ranges + 2 * $i);
            if ($start === 0xFFFF) {
                continue;
            }
            for ($c = $start; $c <= $end; $c++) {
                if ($ro === 0) {
                    $g = ($c + $delta) & 0xFFFF;
                } else {
                    $addr = $ranges + 2 * $i + $ro + 2 * ($c - $start);
                    $g = $this->u16($addr);
                    if ($g !== 0) {
                        $g = ($g + $delta) & 0xFFFF;
                    }
                }
                if ($g !== 0) {
                    $this->cmap[$c] = $g;
                }
            }
        }
    }

    public function glyph(int $cp): int
    {
        return $this->cmap[$cp] ?? 0;
    }

    public function has(int $cp): bool
    {
        return isset($this->cmap[$cp]);
    }

    /** Largeur d'un glyphe en millièmes de cadratin. */
    public function width(int $gid): float
    {
        return ($this->advances[$gid] ?? 0) * 1000 / $this->unitsPerEm;
    }

    /**
     * Sous-ensemble : mêmes identifiants de glyphes, glyphes inutilisés vides. Les composants des
     * glyphes composés sont conservés. Seules les tables nécessaires à l'affichage sont gardées.
     *
     * @param int[] $glyphs
     */
    public function subset(array $glyphs): string
    {
        [$glyfOff] = $this->tables['glyf'];
        [$locaOff] = $this->tables['loca'];
        $loc = function (int $g) use ($locaOff): int {
            return $this->longLoca ? $this->u32($locaOff + 4 * $g) : $this->u16($locaOff + 2 * $g) * 2;
        };
        $keep = [];
        $stack = array_merge([0], array_values($glyphs));
        while ($stack) {
            $g = (int) array_pop($stack);
            if ($g < 0 || $g >= $this->numGlyphs || isset($keep[$g])) {
                continue;
            }
            $keep[$g] = true;
            $s = $loc($g);
            $e = $loc($g + 1);
            if ($e - $s < 10 || $this->s16($glyfOff + $s) >= 0) {
                continue;
            }
            // Glyphe composé : ajoute ses composants
            $p = $glyfOff + $s + 10;
            do {
                $flags = $this->u16($p);
                $comp = $this->u16($p + 2);
                if (!isset($keep[$comp])) {
                    $stack[] = $comp;
                }
                $p += 4 + (($flags & 1) ? 4 : 2);
                if ($flags & 8) {
                    $p += 2;
                } elseif ($flags & 0x40) {
                    $p += 4;
                } elseif ($flags & 0x80) {
                    $p += 8;
                }
            } while ($flags & 0x20);
        }
        $glyf = '';
        $offsets = [];
        for ($g = 0; $g < $this->numGlyphs; $g++) {
            $offsets[] = strlen($glyf);
            if (isset($keep[$g])) {
                $s = $loc($g);
                $chunk = substr($this->data, $glyfOff + $s, $loc($g + 1) - $s);
                $glyf .= $chunk . str_repeat("\0", (4 - strlen($chunk) % 4) % 4);
            }
        }
        $offsets[] = strlen($glyf);
        $loca = '';
        foreach ($offsets as $o) {
            $loca .= pack('N', $o);
        }
        $tables = [];
        foreach (['cmap', 'cvt ', 'fpgm', 'head', 'hhea', 'hmtx', 'maxp', 'name', 'OS/2', 'post', 'prep'] as $t) {
            if (isset($this->tables[$t])) {
                $tables[$t] = substr($this->data, $this->tables[$t][0], $this->tables[$t][1]);
            }
        }
        $tables['head'] = substr($tables['head'], 0, 8) . "\0\0\0\0" . substr($tables['head'], 12, 38) . "\0\1" . substr($tables['head'], 52);
        $tables['glyf'] = $glyf;
        $tables['loca'] = $loca;
        // post version 3 : pas de noms de glyphes
        if (isset($tables['post'])) {
            $tables['post'] = "\0\3\0\0" . substr($tables['post'], 4, 28);
        }
        ksort($tables, SORT_STRING);
        $n = count($tables);
        $es = (int) floor(log($n, 2));
        $sr = (2 ** $es) * 16;
        $out = pack('Nnnnn', 0x00010000, $n, $sr, $es, $n * 16 - $sr);
        $offset = 12 + 16 * $n;
        $dir = '';
        $body = '';
        foreach ($tables as $tag => $d) {
            $dir .= $tag . pack('NNN', self::checksum($d), $offset + strlen($body), strlen($d));
            $body .= $d . str_repeat("\0", (4 - strlen($d) % 4) % 4);
        }
        $font = $out . $dir . $body;
        // checkSumAdjustment
        $headPos = strpos($dir, 'head');
        $headOff = (int) unpack('N', substr($dir, $headPos + 8, 4))[1];
        $adj = (0xB1B0AFBA - self::checksum($font)) & 0xFFFFFFFF;
        return substr_replace($font, pack('N', $adj), $headOff + 8, 4);
    }

    private static function checksum(string $d): int
    {
        $d .= str_repeat("\0", (4 - strlen($d) % 4) % 4);
        $sum = 0;
        foreach (unpack('N*', $d) as $v) {
            $sum = ($sum + $v) & 0xFFFFFFFF;
        }
        return $sum;
    }
}
