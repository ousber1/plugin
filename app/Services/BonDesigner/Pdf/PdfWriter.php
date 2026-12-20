<?php
declare(strict_types=1);

namespace App\Services\BonDesigner\Pdf;

/**
 * Écriture PDF 1.7 minimale et rapide pour les bons : polices TrueType incorporées en sous-ensemble
 * (Identity-H, table ToUnicode), images JPEG / PNG (avec transparence), XObjects de formulaire partagés,
 * flux compressés. Une seule table de ressources est partagée par toutes les pages.
 * Le document demande une impression sans mise à l'échelle (PrintScaling /None).
 */
final class PdfWriter
{
    public const FONT_FILES = [
        'sans' => 'DejaVuSans.ttf', 'sans-bold' => 'DejaVuSans-Bold.ttf', 'sans-italic' => 'DejaVuSans-Oblique.ttf',
        'sans-bolditalic' => 'DejaVuSans-BoldOblique.ttf', 'serif' => 'DejaVuSerif.ttf', 'serif-bold' => 'DejaVuSerif-Bold.ttf',
        'mono' => 'DejaVuSansMono.ttf',
    ];

    private array $pages = [];
    /** @var array<string,array{name:string,font:TtfFont,glyphs:array<int,string>}> */
    private array $fonts = [];
    private array $images = [];
    private array $forms = [];
    private int $imgSeq = 0;
    /** @var array<string,array{name:string,cmyk:float[]}> tons directs (Separation) */
    private array $spots = [];
    /** @var array<string,string> calques (groupes de contenu optionnel) : nom affiché => ressource */
    private array $layers = [];
    /** @var array<string,string> polices ajoutées (clé => chemin TTF), ex. polices client de la papeterie */
    private array $extraFonts = [];
    public string $producer = 'HO CREATIVE Bon Designer';

    public function __construct(private string $title = 'Document', private ?string $fontDir = null)
    {
        $this->fontDir ??= (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4)) . '/assets/fonts/bon';
    }

    public static function mm(float $v): float
    {
        return $v * 72 / 25.4;
    }

    public static function n(float $v): string
    {
        $s = number_format($v, 3, '.', '');
        $s = rtrim(rtrim($s, '0'), '.');
        return $s === '-0' || $s === '' ? '0' : $s;
    }

    /** Ajoute une police TrueType utilisable sous la clé $key (incorporée en sous-ensemble comme les autres). */
    public function registerFont(string $key, string $path): void
    {
        if (is_file($path)) {
            $this->extraFonts[$key] = $path;
        }
    }

    public function hasFont(string $key): bool
    {
        return isset(self::FONT_FILES[$key]) || isset($this->extraFonts[$key]);
    }

    public function fontObject(string $key): TtfFont
    {
        if (isset($this->extraFonts[$key])) {
            return TtfFont::load($this->extraFonts[$key]);
        }
        if (!isset(self::FONT_FILES[$key])) {
            $key = 'sans';
        }
        return TtfFont::load($this->fontDir . '/' . self::FONT_FILES[$key]);
    }

    /** Nom de ressource (/F1…) d'une police ; l'enregistre au besoin. */
    public function fontName(string $key): string
    {
        if (!$this->hasFont($key)) {
            $key = 'sans';
        }
        if (!isset($this->fonts[$key])) {
            $this->fonts[$key] = ['name' => 'F' . (count($this->fonts) + 1), 'font' => $this->fontObject($key), 'glyphs' => []];
        }
        return $this->fonts[$key]['name'];
    }

    /** Encode des glyphes (gid => texte source) en chaîne hexadécimale pour Tj ; mémorise l'usage. */
    public function encode(string $key, array $glyphs): string
    {
        $this->fontName($key);
        $hex = '';
        foreach ($glyphs as [$gid, $src]) {
            $hex .= sprintf('%04X', $gid);
            if (!isset($this->fonts[$key]['glyphs'][$gid])) {
                // Ligature arabe (lam-alef) : texte de remplacement en ordre visuel, pour que les lecteurs qui
                // réordonnent les lignes de droite à gauche restituent l'ordre logique au copier-coller
                if (mb_strlen((string) $src) > 1 && preg_match('/^[\x{0600}-\x{06FF}]+$/u', (string) $src)) {
                    $src = implode('', array_reverse(mb_str_split((string) $src)));
                }
                $this->fonts[$key]['glyphs'][$gid] = $src;
            }
        }
        return '<' . $hex . '>';
    }

    /**
     * Image (fichier JPEG / PNG / WEBP / GIF). Retourne [nom, largeur px, hauteur px] ou null si illisible.
     */
    public function image(string $path): ?array
    {
        $key = 'f:' . $path;
        if (isset($this->images[$key])) {
            return [$this->images[$key]['name'], $this->images[$key]['w'], $this->images[$key]['h']];
        }
        $info = @getimagesize($path);
        if (!$info) {
            return null;
        }
        [$w, $h, $type] = $info;
        $img = ['name' => 'Im' . (++$this->imgSeq), 'w' => $w, 'h' => $h, 'smask' => null];
        if ($type === IMAGETYPE_JPEG && ($info['channels'] ?? 3) !== 4) {
            $img['data'] = (string) file_get_contents($path);
            $img['filter'] = 'DCTDecode';
            $img['cs'] = ($info['channels'] ?? 3) === 1 ? 'DeviceGray' : 'DeviceRGB';
            $img['bpc'] = 8;
        } else {
            $gd = match ($type) {
                IMAGETYPE_PNG => @imagecreatefrompng($path),
                IMAGETYPE_GIF => @imagecreatefromgif($path),
                IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
                IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
                default => false,
            };
            if (!$gd) {
                return null;
            }
            if (!imageistruecolor($gd)) {
                imagepalettetotruecolor($gd);
            }
            $rgb = '';
            $alpha = '';
            $hasAlpha = false;
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $c = imagecolorat($gd, $x, $y);
                    $rgb .= chr(($c >> 16) & 0xFF) . chr(($c >> 8) & 0xFF) . chr($c & 0xFF);
                    $a = ($c >> 24) & 0x7F;
                    if ($a) {
                        $hasAlpha = true;
                    }
                    $alpha .= chr(255 - (int) round($a * 255 / 127));
                }
            }
            imagedestroy($gd);
            $img['data'] = (string) gzcompress($rgb, 6);
            $img['filter'] = 'FlateDecode';
            $img['cs'] = 'DeviceRGB';
            $img['bpc'] = 8;
            if ($hasAlpha) {
                $img['smask'] = (string) gzcompress($alpha, 6);
            }
        }
        $this->images[$key] = $img;
        return [$img['name'], $w, $h];
    }

    /** XObject de formulaire réutilisable (contenu en points, origine en bas à gauche). */
    public function form(string $content, float $w, float $h, ?array $bbox = null): string
    {
        $name = 'X' . (count($this->forms) + 1);
        $this->forms[$name] = ['content' => $content, 'w' => $w, 'h' => $h, 'bbox' => $bbox];
        return $name;
    }

    /**
     * Ton direct (espace Separation, repli CMJN) : nom de ressource à utiliser avec « /CSn CS 1 SCN »
     * (contour) ou « /CSn cs 1 scn » (fond). Exemple : CutContour pour les traceurs de découpe.
     */
    public function spot(string $name, array $cmyk = [0, 1, 0, 0]): string
    {
        $name = preg_replace('/[^A-Za-z0-9_-]/', '', $name) ?: 'Spot';
        if (!isset($this->spots[$name])) {
            $this->spots[$name] = ['name' => 'CS' . (count($this->spots) + 1), 'cmyk' => array_map('floatval', array_pad(array_slice($cmyk, 0, 4), 4, 0))];
        }
        return $this->spots[$name]['name'];
    }

    /** Calque PDF (OCG) : nom de ressource à utiliser avec « /OC /OCn BDC … EMC ». */
    public function layer(string $name): string
    {
        if (!isset($this->layers[$name])) {
            $this->layers[$name] = 'OC' . (count($this->layers) + 1);
        }
        return $this->layers[$name];
    }

    /**
     * Page en points. $boxes (facultatif) : ['trim' => [x0, y0, x1, y1], 'bleed' => [...]] en points.
     */
    public function addPage(float $wPt, float $hPt, string $content, array $boxes = []): int
    {
        $this->pages[] = ['w' => $wPt, 'h' => $hPt, 'content' => $content, 'boxes' => $boxes];
        return count($this->pages);
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    public function output(): string
    {
        $objs = [];
        $add = function (string $body) use (&$objs): int {
            $objs[] = $body;
            return count($objs);
        };
        $stream = function (string $dict, string $data, bool $compress = true) use ($add): int {
            if ($compress) {
                $data = (string) gzcompress($data, 6);
                $dict .= '/Filter/FlateDecode';
            }
            return $add('<<' . $dict . '/Length ' . strlen($data) . ">>\nstream\n" . $data . "\nendstream");
        };

        // Polices
        $fontRefs = [];
        foreach ($this->fonts as $key => $f) {
            /** @var TtfFont $font */
            $font = $f['font'];
            $glyphs = $f['glyphs'] ?: [0 => ''];
            ksort($glyphs);
            $tag = substr(strtoupper(hash('crc32b', $key . implode(',', array_keys($glyphs)))), 0, 6);
            $tag = strtr($tag, '0123456789', 'GHIJKLMNOP');
            $base = $tag . '+' . $font->name;
            $file = $font->subset(array_keys($glyphs));
            $fileId = $stream('/Length1 ' . strlen($file), $file);
            $scale = 1000 / $font->unitsPerEm;
            $flags = 32 | ($font->italicAngle != 0 ? 64 : 0);
            $desc = $add('<</Type/FontDescriptor/FontName/' . $base . '/Flags ' . $flags
                . '/FontBBox[' . implode(' ', array_map(static fn($v) => (int) round($v * $scale), $font->bbox)) . ']'
                . '/ItalicAngle ' . self::n($font->italicAngle) . '/Ascent ' . (int) round($font->ascent * 1000)
                . '/Descent ' . (int) round($font->descent * 1000) . '/CapHeight ' . (int) round($font->capHeight * 1000)
                . '/StemV 80/FontFile2 ' . $fileId . ' 0 R>>');
            $w = '';
            foreach ($glyphs as $gid => $_) {
                $w .= $gid . '[' . (int) round($font->width($gid)) . ']';
            }
            $cid = $add('<</Type/Font/Subtype/CIDFontType2/BaseFont/' . $base
                . '/CIDSystemInfo<</Registry(Adobe)/Ordering(Identity)/Supplement 0>>/FontDescriptor ' . $desc
                . ' 0 R/DW 600/W[' . $w . ']/CIDToGIDMap/Identity>>');
            $cmap = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo<</Registry(Adobe)/Ordering(UCS)/Supplement 0>> def\n"
                . "/CMapName/Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000><FFFF>\nendcodespacerange\n";
            $entries = [];
            foreach ($glyphs as $gid => $src) {
                if ($src === '') {
                    continue;
                }
                $entries[] = sprintf('<%04X>', $gid) . '<' . strtoupper(bin2hex(mb_convert_encoding($src, 'UTF-16BE', 'UTF-8'))) . '>';
            }
            foreach (array_chunk($entries, 100) as $chunk) {
                $cmap .= count($chunk) . " beginbfchar\n" . implode("\n", $chunk) . "\nendbfchar\n";
            }
            $cmap .= "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
            $tu = $stream('', $cmap);
            $fontRefs[$f['name']] = $add('<</Type/Font/Subtype/Type0/BaseFont/' . $base . '/Encoding/Identity-H/DescendantFonts[' . $cid . ' 0 R]/ToUnicode ' . $tu . ' 0 R>>');
        }

        // Images
        $imgRefs = [];
        foreach ($this->images as $img) {
            $sm = '';
            if ($img['smask'] !== null) {
                $smId = $stream('/Type/XObject/Subtype/Image/Width ' . $img['w'] . '/Height ' . $img['h'] . '/ColorSpace/DeviceGray/BitsPerComponent 8/Filter/FlateDecode', $img['smask'], false);
                $sm = '/SMask ' . $smId . ' 0 R';
            }
            $imgRefs[$img['name']] = $stream('/Type/XObject/Subtype/Image/Width ' . $img['w'] . '/Height ' . $img['h'] . '/ColorSpace/' . $img['cs']
                . '/BitsPerComponent ' . $img['bpc'] . '/Filter/' . $img['filter'] . $sm, $img['data'], false);
        }

        // Ressources partagées (le dictionnaire des formulaires est ajouté ensuite : les formulaires s'y réfèrent)
        $res = '/ProcSet[/PDF/Text/ImageB/ImageC]';
        if ($this->spots) {
            $cs = '';
            foreach ($this->spots as $sn => $sp) {
                [$c, $m, $y, $k] = $sp['cmyk'];
                $fn = $add('<</FunctionType 2/Domain[0 1]/C0[0 0 0 0]/C1[' . self::n($c) . ' ' . self::n($m) . ' ' . self::n($y) . ' ' . self::n($k) . ']/N 1>>');
                $cs .= '/' . $sp['name'] . ' ' . $add('[/Separation/' . $sn . '/DeviceCMYK ' . $fn . ' 0 R]') . ' 0 R';
            }
            $res .= '/ColorSpace<<' . $cs . '>>';
        }
        $ocgRefs = [];
        if ($this->layers) {
            $props = '';
            foreach ($this->layers as $ln => $rn) {
                $id = $add('<</Type/OCG/Name<FEFF' . strtoupper(bin2hex(mb_convert_encoding($ln, 'UTF-16BE', 'UTF-8'))) . '>>>');
                $ocgRefs[] = $id;
                $props .= '/' . $rn . ' ' . $id . ' 0 R';
            }
            $res .= '/Properties<<' . $props . '>>';
        }
        if ($fontRefs) {
            $res .= '/Font<<' . implode('', array_map(static fn($n, $id) => '/' . $n . ' ' . $id . ' 0 R', array_keys($fontRefs), $fontRefs)) . '>>';
        }
        $xo = [];
        foreach ($imgRefs as $n => $id) {
            $xo[] = '/' . $n . ' ' . $id . ' 0 R';
        }
        $baseRes = $add('<<' . $res . ($xo ? '/XObject<<' . implode('', $xo) . '>>' : '') . '>>');
        foreach ($this->forms as $n => $f) {
            $xo[] = '/' . $n . ' ' . $stream('/Type/XObject/Subtype/Form/BBox[' . ($f['bbox'] ? implode(' ', array_map(static fn($v) => self::n((float) $v), $f['bbox'])) : '0 0 ' . self::n($f['w']) . ' ' . self::n($f['h'])) . ']/Resources ' . $baseRes . ' 0 R', $f['content']) . ' 0 R';
        }
        $resId = $add('<<' . $res . ($xo ? '/XObject<<' . implode('', $xo) . '>>' : '') . '>>');

        $pagesId = count($objs) + 1 + 2 * count($this->pages);
        $kids = [];
        foreach ($this->pages as $p) {
            $c = $stream('', $p['content']);
            $box = static fn(array $b): string => '[' . implode(' ', array_map(static fn($v) => self::n((float) $v), $b)) . ']';
            $trim = isset($p['boxes']['trim']) ? $box($p['boxes']['trim']) : '[0 0 ' . self::n($p['w']) . ' ' . self::n($p['h']) . ']';
            $bleed = isset($p['boxes']['bleed']) ? '/BleedBox' . $box($p['boxes']['bleed']) : '';
            $kids[] = $add('<</Type/Page/Parent ' . $pagesId . ' 0 R/MediaBox[0 0 ' . self::n($p['w']) . ' ' . self::n($p['h'])
                . ']/TrimBox' . $trim . $bleed . '/Resources ' . $resId . ' 0 R/Contents ' . $c . ' 0 R>>');
        }
        $realPages = $add('<</Type/Pages/Count ' . count($kids) . '/Kids[' . implode(' ', array_map(static fn($k) => $k . ' 0 R', $kids)) . ']>>');
        if ($realPages !== $pagesId) {
            throw new \LogicException('Numérotation des objets PDF incohérente.');
        }
        $oc = '';
        if ($ocgRefs) {
            $list = implode(' ', array_map(static fn($i) => $i . ' 0 R', $ocgRefs));
            $oc = '/OCProperties<</OCGs[' . $list . ']/D<</Order[' . $list . ']/ON[' . $list . ']>>>>';
        }
        $catalog = $add('<</Type/Catalog/Pages ' . $realPages . ' 0 R' . $oc . '/ViewerPreferences<</PrintScaling/None/PickTrayByPDFSize true/DisplayDocTitle true>>>>');
        $title = '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($this->title, 'UTF-16BE', 'UTF-8'))) . '>';
        $info = $add('<</Title' . $title . '/Producer(' . preg_replace('/[()\\\\]/', '', $this->producer) . ')/CreationDate(D:' . date('YmdHis') . ')>>');

        $out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $out .= sprintf("%010d 00000 n \n", $o);
        }
        $out .= 'trailer<</Size ' . (count($objs) + 1) . '/Root ' . $catalog . ' 0 R/Info ' . $info . " 0 R>>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $out;
    }
}
