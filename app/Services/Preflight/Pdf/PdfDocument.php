<?php
declare(strict_types=1);

namespace App\Services\Preflight\Pdf;

/**
 * Lecteur PDF autonome (PHP pur, sans extension ni outil serveur : compatible hébergement mutualisé).
 *
 * Les objets sont repérés par balayage « n g obj » (robuste aux tables xref abîmées et aux mises à jour
 * incrémentales : la dernière définition l'emporte), y compris ceux rangés dans des flux d'objets (/ObjStm).
 * Les flux sont décodés à la demande (Flate avec prédicteurs PNG, ASCIIHex, ASCII85, RunLength), avec des
 * plafonds de taille contre les « bombes » de décompression. Les PDF chiffrés sont détectés : leur contenu
 * n'est pas lisible sans clé et l'inspection le signale.
 */
final class PdfDocument
{
    public const MAX_STREAM = 96 * 1024 * 1024;
    private const WS = " \t\r\n\f\0";
    private const DELIM = "()<>[]{}/%";

    public string $version = '';
    public bool $hasEof = false;
    public bool $encrypted = false;
    public ?PdfDict $trailer = null;
    /** @var list<string> anomalies de structure (fichier abîmé) */
    public array $problems = [];

    /** @var array<int,array{0:int,1:int|null,2:int|null}> num => [ordre, position directe, (flux conteneur, index)] */
    private array $index = [];
    /** @var array<int,mixed> */
    private array $cache = [];
    /** @var array<int,array<int,int>> objets compressés : conteneur => [num => position relative] */
    private array $objStm = [];
    /** @var array<int,string> flux d'objets décodés */
    private array $objStmData = [];

    public function __construct(private readonly string $data)
    {
        if (!preg_match('/%PDF-(\d\.\d)/', substr($data, 0, 1024), $m)) {
            throw new PdfException('En-tête %PDF absent : ce n\'est pas un fichier PDF.');
        }
        $this->version = $m[1];
        $this->hasEof = str_contains(substr($data, -2048), '%%EOF');
        if (!$this->hasEof) {
            $this->problems[] = 'eof';
        }
        $this->scan();
    }

    /* ------------------------------------------------------------------ Index des objets */

    private function scan(): void
    {
        preg_match_all('/(?<![0-9])(\d{1,8})[ \t\r\n\f\0]+(\d{1,5})[ \t\r\n\f\0]+obj\b/', $this->data, $m, PREG_OFFSET_CAPTURE);
        $order = 0;
        foreach ($m[0] as $i => $whole) {
            $num = (int) $m[1][$i][0];
            $this->index[$num] = [++$order, $whole[1] + strlen($whole[0]), null];
        }
        if (!$this->index) {
            throw new PdfException('Aucun objet PDF lisible : fichier vide ou corrompu.');
        }
        // Flux d'objets compressés (PDF 1.5+)
        foreach ($this->index as $num => [$ord, $pos]) {
            $head = substr($this->data, (int) $pos, 400);
            if (!str_contains($head, '/ObjStm')) {
                continue;
            }
            $v = $this->object($num);
            if (!$v instanceof PdfStream || $v->dict->name('Type') !== 'ObjStm') {
                continue;
            }
            try {
                $dec = $this->decode($v);
            } catch (PdfException) {
                $this->problems[] = 'objstm';
                continue;
            }
            $n = (int) $v->dict->get('N');
            $first = (int) $v->dict->get('First');
            $pairs = preg_split('/\s+/', trim(substr($dec, 0, $first))) ?: [];
            $this->objStmData[$num] = $dec;
            for ($k = 0; $k + 1 < count($pairs) && $k / 2 < $n; $k += 2) {
                $inner = (int) $pairs[$k];
                // Une définition directe plus récente (mise à jour incrémentale) garde la priorité
                if (isset($this->index[$inner]) && $this->index[$inner][2] === null && $this->index[$inner][0] > $ord) {
                    continue;
                }
                $this->objStm[$num][$inner] = $first + (int) $pairs[$k + 1];
                $this->index[$inner] = [$ord, null, $num];
                unset($this->cache[$inner]);
            }
        }
        // Trailer : dernier dictionnaire « trailer » et/ou dernier flux /XRef
        $tr = null;
        if (preg_match_all('/trailer[ \t\r\n\f\0]*<</', $this->data, $tm, PREG_OFFSET_CAPTURE)) {
            $last = end($tm[0]);
            $p = $last[1] + 7;
            $tr = $this->parseValueAt($p);
        }
        $xref = null;
        foreach ($this->index as $num => [, $pos]) {
            if ($pos !== null && str_contains(substr($this->data, $pos, 300), '/XRef')) {
                $v = $this->object($num);
                if ($v instanceof PdfStream && $v->dict->name('Type') === 'XRef') {
                    $xref = $v->dict;
                }
            }
        }
        $this->trailer = $tr instanceof PdfDict ? $tr : $xref;
        if ($tr instanceof PdfDict && $xref && !$tr->has('Root')) {
            $this->trailer = $xref;
        }
        if (!$this->trailer || !$this->trailer->has('Root')) {
            // Dernier recours : chercher le catalogue
            foreach (array_keys($this->index) as $num) {
                $v = $this->object($num);
                if ($v instanceof PdfDict && $v->name('Type') === 'Catalog') {
                    $this->trailer = new PdfDict(['Root' => new PdfRef($num)]);
                    $this->problems[] = 'trailer';
                    break;
                }
            }
        }
        if (!$this->trailer || !$this->trailer->has('Root')) {
            throw new PdfException('Catalogue du document introuvable : fichier corrompu.');
        }
        $this->encrypted = $this->trailer->has('Encrypt');
    }

    public function objectCount(): int
    {
        return count($this->index);
    }

    /** Objet n (valeur, dictionnaire ou flux). */
    public function object(int $num): mixed
    {
        if (array_key_exists($num, $this->cache)) {
            return $this->cache[$num];
        }
        $this->cache[$num] = null; // garde contre les cycles
        $e = $this->index[$num] ?? null;
        if (!$e) {
            return null;
        }
        if ($e[1] !== null) {
            $p = $e[1];
            try {
                $v = $this->parseValueAt($p);
            } catch (PdfException) {
                $this->problems[] = 'object';
                return null;
            }
            if ($v instanceof PdfDict) {
                $q = $p;
                $this->skipWs($this->data, $q);
                if (substr($this->data, $q, 6) === 'stream') {
                    $q += 6;
                    if (($this->data[$q] ?? '') === "\r") {
                        $q++;
                    }
                    if (($this->data[$q] ?? '') === "\n") {
                        $q++;
                    }
                    $len = $v->get('Length');
                    $len = $len instanceof PdfRef ? $this->directLength($len->num) : (is_int($len) ? $len : -1);
                    if ($len < 0 || $q + $len > strlen($this->data) || !preg_match('/^[\r\n \t]*endstream/', substr($this->data, $q + $len, 40))) {
                        $end = strpos($this->data, 'endstream', $q);
                        if ($end === false) {
                            $this->problems[] = 'stream';
                            $end = strlen($this->data);
                        }
                        $raw = rtrim(substr($this->data, $q, $end - $q), "\r\n");
                    } else {
                        $raw = substr($this->data, $q, $len);
                    }
                    $v = new PdfStream($v, $raw);
                }
            }
        } else {
            $cont = (int) $e[2];
            $rel = $this->objStm[$cont][$num] ?? null;
            $buf = $this->objStmData[$cont] ?? null;
            if ($rel === null || $buf === null) {
                return null;
            }
            try {
                $v = self::parseIn($buf, $rel);
            } catch (PdfException) {
                $this->problems[] = 'object';
                return null;
            }
        }
        return $this->cache[$num] = $v;
    }

    /** Longueur d'un flux donnée par une référence (sans récursion dans un flux). */
    private function directLength(int $num): int
    {
        $e = $this->index[$num] ?? null;
        if (!$e || $e[1] === null) {
            $v = $e ? $this->object($num) : null;
            return is_int($v) ? $v : -1;
        }
        $p = $e[1];
        try {
            $v = $this->parseValueAt($p);
        } catch (PdfException) {
            return -1;
        }
        return is_int($v) ? $v : -1;
    }

    /** Résout une référence (jusqu'à 10 niveaux). */
    public function resolve(mixed $v): mixed
    {
        for ($i = 0; $i < 10 && $v instanceof PdfRef; $i++) {
            $v = $this->object($v->num);
        }
        return $v instanceof PdfRef ? null : $v;
    }

    public function dict(mixed $v): ?PdfDict
    {
        $v = $this->resolve($v);
        return $v instanceof PdfStream ? $v->dict : ($v instanceof PdfDict ? $v : null);
    }

    /** @return list<mixed> */
    public function arr(mixed $v): array
    {
        $v = $this->resolve($v);
        return is_array($v) ? $v : [];
    }

    public function num(mixed $v): ?float
    {
        $v = $this->resolve($v);
        return is_int($v) || is_float($v) ? (float) $v : null;
    }

    public function root(): ?PdfDict
    {
        return $this->dict($this->trailer?->get('Root'));
    }

    /* ------------------------------------------------------------------ Pages */

    /**
     * Pages dans l'ordre, avec attributs hérités (MediaBox, CropBox, Resources, Rotate).
     * @return list<array{dict:PdfDict,ref:?int,media:?array,crop:?array,resources:?PdfDict,rotate:int}>
     */
    public function pages(int $max = 5000): array
    {
        $out = [];
        $seen = [];
        $root = $this->root();
        $walk = function (mixed $node, array $inh, int $depth) use (&$walk, &$out, &$seen, $max): void {
            if ($depth > 40 || count($out) >= $max) {
                return;
            }
            $ref = $node instanceof PdfRef ? $node->num : null;
            if ($ref !== null) {
                if (isset($seen[$ref])) {
                    $this->problems[] = 'pagetree';
                    return;
                }
                $seen[$ref] = true;
            }
            $d = $this->dict($node);
            if (!$d) {
                $this->problems[] = 'pagetree';
                return;
            }
            foreach (['MediaBox', 'CropBox', 'Resources', 'Rotate'] as $k) {
                if ($d->has($k)) {
                    $inh[$k] = $d->get($k);
                }
            }
            $type = $d->name('Type');
            if ($type === 'Pages' || ($type === null && $d->has('Kids'))) {
                foreach ($this->arr($d->get('Kids')) as $kid) {
                    $walk($kid, $inh, $depth + 1);
                }
                return;
            }
            $out[] = ['dict' => $d, 'ref' => $ref, 'media' => $this->box($inh['MediaBox'] ?? null), 'crop' => $this->box($inh['CropBox'] ?? null),
                'resources' => $this->dict($inh['Resources'] ?? null), 'rotate' => (int) ($this->num($inh['Rotate'] ?? 0) ?? 0)];
        };
        if ($root) {
            $walk($root->get('Pages'), [], 0);
        }
        return $out;
    }

    /** Rectangle normalisé [x0, y0, x1, y1] ou null. */
    public function box(mixed $v): ?array
    {
        $a = $this->arr($v);
        if (count($a) !== 4) {
            return null;
        }
        $n = array_map(fn($x) => $this->num($x), $a);
        if (in_array(null, $n, true)) {
            return null;
        }
        return [min($n[0], $n[2]), min($n[1], $n[3]), max($n[0], $n[2]), max($n[1], $n[3])];
    }

    /** Contenu décodé d'une page (flux concaténés). */
    public function pageContent(PdfDict $page): string
    {
        $c = $this->resolve($page->get('Contents'));
        $parts = [];
        if ($c instanceof PdfStream) {
            $parts[] = $c;
        } elseif (is_array($c)) {
            foreach ($c as $x) {
                $s = $this->resolve($x);
                if ($s instanceof PdfStream) {
                    $parts[] = $s;
                }
            }
        }
        $out = '';
        foreach ($parts as $s) {
            $out .= $this->decode($s) . "\n";
        }
        return $out;
    }

    /* ------------------------------------------------------------------ Filtres */

    /** @return list<string> noms des filtres d'un flux */
    public function filters(PdfStream $s): array
    {
        $f = $this->resolve($s->dict->get('Filter'));
        $list = $f instanceof PdfName ? [$f] : (is_array($f) ? $f : []);
        return array_values(array_map(fn($x) => (string) $this->resolve($x), array_filter($list, fn($x) => $this->resolve($x) instanceof PdfName)));
    }

    /** Décode un flux (filtres de données ; les filtres d'image DCT/JPX/JBIG2/CCITT sont laissés tels quels). */
    public function decode(PdfStream $s): string
    {
        if ($s->decoded !== null) {
            return $s->decoded;
        }
        if ($this->encrypted) {
            throw new PdfException('Document chiffré : contenu illisible sans mot de passe.');
        }
        $data = $s->raw;
        $filters = $this->filters($s);
        $parms = $this->resolve($s->dict->get('DecodeParms'));
        foreach ($filters as $i => $f) {
            $p = is_array($parms) ? $this->dict($parms[$i] ?? null) : $this->dict($parms);
            switch ($f) {
                case 'FlateDecode': case 'Fl':
                    $out = @gzuncompress($data, self::MAX_STREAM);
                    if ($out === false) {
                        $out = @gzinflate(substr($data, 2), self::MAX_STREAM);
                    }
                    if ($out === false) {
                        // Flux tronqué : on récupère ce qui peut l'être
                        $ctx = @inflate_init(ZLIB_ENCODING_DEFLATE);
                        $out = $ctx ? (string) @inflate_add($ctx, substr($data, 2), ZLIB_SYNC_FLUSH) : '';
                        if ($out === '') {
                            throw new PdfException('Flux compressé illisible.');
                        }
                        $this->problems[] = 'flate';
                    }
                    $data = $p ? $this->predictor($out, $p) : $out;
                    break;
                case 'ASCIIHexDecode': case 'AHx':
                    $h = preg_replace('/[^0-9A-Fa-f]/', '', explode('>', $data)[0]) ?? '';
                    $data = (string) hex2bin(strlen($h) % 2 ? $h . '0' : $h);
                    break;
                case 'ASCII85Decode': case 'A85':
                    $data = self::ascii85($data);
                    break;
                case 'RunLengthDecode': case 'RL':
                    $data = self::runLength($data);
                    break;
                case 'LZWDecode': case 'LZW':
                    $data = self::lzw($data);
                    break;
                default:
                    // Filtres d'image : données conservées brutes, on s'arrête là
                    return $s->decoded = $data;
            }
            if (strlen($data) > self::MAX_STREAM) {
                throw new PdfException('Flux trop volumineux une fois décompressé.');
            }
        }
        return $s->decoded = $data;
    }

    private function predictor(string $data, PdfDict $p): string
    {
        $pred = (int) ($this->num($p->get('Predictor')) ?? 1);
        if ($pred < 10) {
            return $data;
        }
        $colors = (int) ($this->num($p->get('Colors')) ?? 1);
        $bpc = (int) ($this->num($p->get('BitsPerComponent')) ?? 8);
        $cols = (int) ($this->num($p->get('Columns')) ?? 1);
        $bpp = max(1, intdiv($colors * $bpc + 7, 8));
        $row = intdiv($colors * $bpc * $cols + 7, 8);
        $out = '';
        $prev = str_repeat("\0", $row);
        $len = strlen($data);
        for ($i = 0; $i + $row < $len + 1 && $i < $len; $i += $row + 1) {
            $type = ord($data[$i]);
            $line = substr($data, $i + 1, $row);
            $line = str_pad($line, $row, "\0");
            $cur = '';
            for ($x = 0; $x < $row; $x++) {
                $a = $x >= $bpp ? ord($cur[$x - $bpp]) : 0;
                $b = ord($prev[$x]);
                $c = $x >= $bpp ? ord($prev[$x - $bpp]) : 0;
                $v = ord($line[$x]);
                $v = match ($type) {
                    1 => $v + $a, 2 => $v + $b, 3 => $v + intdiv($a + $b, 2),
                    4 => $v + (($pa = abs($b - $c)) <= ($pb = abs($a - $c)) && $pa <= abs($a + $b - 2 * $c) ? $a : ($pb <= abs($a + $b - 2 * $c) ? $b : $c)),
                    default => $v,
                };
                $cur .= chr($v & 0xFF);
            }
            $out .= $cur;
            $prev = $cur;
        }
        return $out;
    }

    private static function ascii85(string $s): string
    {
        $s = preg_replace('/\s+/', '', $s) ?? '';
        if (str_starts_with($s, '<~')) {
            $s = substr($s, 2);
        }
        $end = strpos($s, '~>');
        if ($end !== false) {
            $s = substr($s, 0, $end);
        }
        $out = '';
        $tuple = [];
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $c = $s[$i];
            if ($c === 'z' && !$tuple) {
                $out .= "\0\0\0\0";
                continue;
            }
            $tuple[] = ord($c) - 33;
            if (count($tuple) === 5) {
                $n = (((($tuple[0] * 85 + $tuple[1]) * 85 + $tuple[2]) * 85 + $tuple[3]) * 85 + $tuple[4]);
                $out .= pack('N', $n & 0xFFFFFFFF);
                $tuple = [];
            }
        }
        if ($tuple) {
            $k = count($tuple);
            $tuple = array_pad($tuple, 5, 84);
            $n = (((($tuple[0] * 85 + $tuple[1]) * 85 + $tuple[2]) * 85 + $tuple[3]) * 85 + $tuple[4]);
            $out .= substr(pack('N', $n & 0xFFFFFFFF), 0, $k - 1);
        }
        return $out;
    }

    private static function runLength(string $s): string
    {
        $out = '';
        $i = 0;
        $len = strlen($s);
        while ($i < $len) {
            $n = ord($s[$i++]);
            if ($n === 128) {
                break;
            }
            if ($n < 128) {
                $out .= substr($s, $i, $n + 1);
                $i += $n + 1;
            } else {
                $out .= str_repeat($s[$i] ?? '', 257 - $n);
                $i++;
            }
        }
        return $out;
    }

    private static function lzw(string $s): string
    {
        $dict = [];
        for ($i = 0; $i < 256; $i++) {
            $dict[$i] = chr($i);
        }
        $next = 258;
        $bits = 9;
        $buf = 0;
        $nbits = 0;
        $prev = '';
        $out = '';
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $buf = ($buf << 8) | ord($s[$i]);
            $nbits += 8;
            while ($nbits >= $bits) {
                $code = ($buf >> ($nbits - $bits)) & ((1 << $bits) - 1);
                $nbits -= $bits;
                if ($code === 256) {
                    $dict = array_slice($dict, 0, 256);
                    $next = 258;
                    $bits = 9;
                    $prev = '';
                    continue;
                }
                if ($code === 257) {
                    return $out;
                }
                $entry = $dict[$code] ?? ($code === $next && $prev !== '' ? $prev . $prev[0] : '');
                $out .= $entry;
                if ($prev !== '' && $entry !== '') {
                    $dict[$next++] = $prev . $entry[0];
                }
                $prev = $entry;
                if ($next + 1 >= (1 << $bits) && $bits < 12) {
                    $bits++;
                }
                if (strlen($out) > self::MAX_STREAM) {
                    throw new PdfException('Flux LZW trop volumineux.');
                }
            }
        }
        return $out;
    }

    /* ------------------------------------------------------------------ Analyseur lexical */

    private function parseValueAt(int &$p): mixed
    {
        return self::parse($this->data, $p);
    }

    public static function parseIn(string $buf, int $p): mixed
    {
        return self::parse($buf, $p);
    }

    public static function skipWs(string $s, int &$p): void
    {
        $len = strlen($s);
        while ($p < $len) {
            $p += strspn($s, self::WS, $p);
            if ($p < $len && $s[$p] === '%') {
                $nl = strcspn($s, "\r\n", $p);
                $p += $nl;
                continue;
            }
            break;
        }
    }

    /** Lit une valeur à la position $p (avancée). */
    public static function parse(string $s, int &$p, int $depth = 0): mixed
    {
        if ($depth > 64) {
            throw new PdfException('Imbrication trop profonde.');
        }
        self::skipWs($s, $p);
        $len = strlen($s);
        if ($p >= $len) {
            throw new PdfException('Fin de fichier inattendue.');
        }
        $c = $s[$p];
        if ($c === '<' && ($s[$p + 1] ?? '') === '<') {
            $p += 2;
            $e = [];
            for ($guard = 0; $guard < 100000; $guard++) {
                self::skipWs($s, $p);
                if ($p >= $len) {
                    throw new PdfException('Dictionnaire non fermé.');
                }
                if ($s[$p] === '>' && ($s[$p + 1] ?? '') === '>') {
                    $p += 2;
                    return new PdfDict($e);
                }
                $k = self::parse($s, $p, $depth + 1);
                if (!$k instanceof PdfName) {
                    throw new PdfException('Clé de dictionnaire invalide.');
                }
                self::skipWs($s, $p);
                if ($s[$p] === '>' && ($s[$p + 1] ?? '') === '>') {
                    $e[$k->name] = null;
                    continue;
                }
                $e[$k->name] = self::parse($s, $p, $depth + 1);
            }
            throw new PdfException('Dictionnaire trop grand.');
        }
        if ($c === '[') {
            $p++;
            $a = [];
            for ($guard = 0; $guard < 1000000; $guard++) {
                self::skipWs($s, $p);
                if ($p >= $len) {
                    throw new PdfException('Tableau non fermé.');
                }
                if ($s[$p] === ']') {
                    $p++;
                    return $a;
                }
                $a[] = self::parse($s, $p, $depth + 1);
            }
            throw new PdfException('Tableau trop grand.');
        }
        if ($c === '/') {
            $p++;
            $n = strcspn($s, self::WS . self::DELIM, $p);
            $name = substr($s, $p, $n);
            $p += $n;
            if (str_contains($name, '#')) {
                $name = (string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', static fn($m) => chr(hexdec($m[1])), $name);
            }
            return new PdfName($name);
        }
        if ($c === '(') {
            return new PdfString(self::literal($s, $p));
        }
        if ($c === '<') {
            $end = strpos($s, '>', $p);
            if ($end === false) {
                throw new PdfException('Chaîne hexadécimale non fermée.');
            }
            $h = preg_replace('/[^0-9A-Fa-f]/', '', substr($s, $p + 1, $end - $p - 1)) ?? '';
            $p = $end + 1;
            return new PdfString((string) hex2bin(strlen($h) % 2 ? $h . '0' : $h), true);
        }
        if (preg_match('/\G[+\-]?(?:\d+\.?\d*|\.\d+)/', $s, $m, 0, $p)) {
            $tok = $m[0];
            $p += strlen($tok);
            if (ctype_digit($tok) && preg_match('/\G[ \t\r\n\f\0]+(\d+)[ \t\r\n\f\0]+R(?![A-Za-z0-9])/', $s, $r, 0, $p)) {
                $p += strlen($r[0]);
                return new PdfRef((int) $tok, (int) $r[1]);
            }
            return str_contains($tok, '.') ? (float) $tok : (int) $tok;
        }
        $n = strcspn($s, self::WS . self::DELIM, $p);
        $word = substr($s, $p, $n);
        $p += max(1, $n);
        return match ($word) {
            'true' => true, 'false' => false, 'null' => null,
            default => throw new PdfException('Jeton inattendu « ' . substr($word, 0, 20) . ' ».'),
        };
    }

    /** Chaîne littérale avec parenthèses imbriquées et échappements ; $p pointe sur « ( ». */
    public static function literal(string $s, int &$p): string
    {
        $p++;
        $depth = 1;
        $out = '';
        $len = strlen($s);
        while ($p < $len) {
            $chunk = strcspn($s, '()\\', $p);
            $out .= substr($s, $p, $chunk);
            $p += $chunk;
            if ($p >= $len) {
                break;
            }
            $c = $s[$p++];
            if ($c === '(') {
                $depth++;
                $out .= '(';
            } elseif ($c === ')') {
                if (--$depth === 0) {
                    return $out;
                }
                $out .= ')';
            } else {
                $e = $s[$p++] ?? '';
                if (ctype_digit($e) && $e < '8') {
                    $oct = $e;
                    for ($k = 0; $k < 2 && isset($s[$p]) && $s[$p] >= '0' && $s[$p] <= '7'; $k++) {
                        $oct .= $s[$p++];
                    }
                    $out .= chr(octdec($oct) & 0xFF);
                } else {
                    $out .= match ($e) { 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", "\r", "\n" => '', default => $e };
                    if ($e === "\r" && ($s[$p] ?? '') === "\n") {
                        $p++;
                    }
                }
            }
        }
        return $out;
    }
}
