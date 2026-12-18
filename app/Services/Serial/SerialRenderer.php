<?php
declare(strict_types=1);

namespace App\Services\Serial;

use App\Services\BonDesigner\BonRenderer;
use App\Services\BonDesigner\Pdf\PdfWriter;

/**
 * Rendu PDF des tickets / cartes numérotés.
 *
 * Repère d'une carte : millimètres, origine en haut à gauche du format fini ; le fond perdu déborde en négatif.
 * Les éléments constants d'une face (fonds, logo, textes fixes) sont dessinés une seule fois dans un XObject
 * partagé ; seuls numéro, QR, code-barres et données variables sont dessinés pour chaque copie : 10 000 copies
 * restent rapides et légères.
 *
 * Sur la feuille, chaque copie est placée par une matrice (translation, rotation de 90°), découpée à son fond perdu.
 * Le verso est calculé à partir du recto pour que chaque verso tombe exactement derrière son recto
 * (retournement bord long ou bord court). Repères de coupe et de repérage en couleur de repérage (« All ») ;
 * traits de découpe, rainage et perforation dans un calque PDF séparé, en tons directs (CutContour, DieCut, Perf, Fold).
 */
final class SerialRenderer
{
    private const K = 72 / 25.4;

    private BonRenderer $card;
    private array $forms = [];
    private array $warnings = [];
    private ?string $layerCut = null;

    /**
     * @param array $ctx company, batch, batch_name, date, total, product, verify_base
     */
    public function __construct(private PdfWriter $pdf, private array $tpl, private array $ctx = [])
    {
        $this->card = (new BonRenderer($pdf))->setPageHeight((float) $tpl['h']);
        $this->ctx += ['company' => [], 'batch' => '', 'batch_name' => '', 'date' => date('d/m/Y'), 'total' => 0, 'product' => '', 'verify_base' => ''];
    }

    public function warnings(): array
    {
        return array_values(array_unique(array_merge($this->warnings, $this->card->warnings())));
    }

    private static function n(float $v): string
    {
        return PdfWriter::n($v);
    }

    // ------------------------------------------------------------------ Placeholders

    /** Valeurs d'exemple (aperçu du concepteur, contrôles). */
    public static function sampleRecord(array $tpl, int $seq = 1): array
    {
        $data = [];
        foreach ($tpl['fields'] ?? [] as $k => $f) {
            $data[$k] = ($f['sample'] ?? '') !== '' ? $f['sample'] : (($f['default'] ?? '') !== '' ? $f['default'] : $f['label']);
        }
        return ['serial' => 'HC-' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT), 'seq' => $seq, 'number' => $seq, 'token' => 'Ab3dE5fG7hJ9kL1mN2pQ4rS6',
            'verify_url' => 'https://exemple.ma/v/Ab3dE5fG7hJ9kL1mN2pQ4rS6', 'data' => $data];
    }

    public static function sampleResolve(string $text, array $tpl): string
    {
        $r = new \ReflectionClass(self::class);
        /** @var self $tmp */
        $tmp = $r->newInstanceWithoutConstructor();
        $tmp->ctx = ['company' => \App\Services\BonDesigner\BonCompany::profile(), 'batch' => 'SER-2026-0001', 'batch_name' => 'Lot', 'date' => date('d/m/Y'), 'total' => 1000, 'product' => '', 'verify_base' => ''];
        $tmp->tpl = $tpl;
        return $tmp->resolve($text, self::sampleRecord($tpl));
    }

    public function resolve(string $text, ?array $rec): string
    {
        if (!str_contains($text, '{')) {
            return $text;
        }
        $c = $this->ctx['company'] ?? [];
        $fields = $this->tpl['fields'] ?? [];
        return (string) preg_replace_callback('/\{([a-z0-9_.]+)\}/i', function ($m) use ($c, $rec, $fields) {
            $k = strtolower($m[1]);
            if (str_starts_with($k, 'company.')) {
                return (string) ($c[substr($k, 8)] ?? '');
            }
            if (str_starts_with($k, 'field.')) {
                $fk = substr($k, 6);
                $v = $rec['data'][$fk] ?? '';
                if ((string) $v === '') {
                    $v = $fields[$fk]['default'] ?? '';
                }
                return self::display((string) $v, $fields[$fk]['type'] ?? 'text');
            }
            return match ($k) {
                'serial' => (string) ($rec['serial'] ?? ''),
                'seq' => (string) ($rec['seq'] ?? ''),
                'number' => (string) ($rec['number'] ?? ''),
                'token', 'code' => (string) ($rec['token'] ?? ''),
                'verify_url' => (string) ($rec['verify_url'] ?? ''),
                'batch' => (string) $this->ctx['batch'],
                'batch_name' => (string) $this->ctx['batch_name'],
                'date' => (string) $this->ctx['date'],
                'total' => (string) $this->ctx['total'],
                'product' => (string) $this->ctx['product'],
                default => $m[0],
            };
        }, $text);
    }

    /** Date AAAA-MM-JJ affichée JJ/MM/AAAA ; montants avec deux décimales. */
    public static function display(string $v, string $type): string
    {
        if ($type === 'date' && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            return $m[3] . '/' . $m[2] . '/' . $m[1];
        }
        if ($type === 'money' && is_numeric(str_replace([' ', ','], ['', '.'], $v))) {
            return number_format((float) str_replace([' ', ','], ['', '.'], $v), 2, ',', ' ');
        }
        return $v;
    }

    private static function isDynamic(array $el): bool
    {
        return (bool) preg_match(SerialTemplates::DYNAMIC, SerialTemplates::content($el));
    }

    // ------------------------------------------------------------------ QR

    public static function qrMatrix(string $text, string $ecc = 'M'): ?array
    {
        if ($text === '') {
            return null;
        }
        if (!class_exists(\chillerlan\QRCode\QRCode::class)) {
            require_once BASE_PATH . '/vendor/autoload.php';
        }
        try {
            $level = match ($ecc) {
                'L' => \chillerlan\QRCode\Common\EccLevel::L,
                'Q' => \chillerlan\QRCode\Common\EccLevel::Q,
                'H' => \chillerlan\QRCode\Common\EccLevel::H,
                default => \chillerlan\QRCode\Common\EccLevel::M,
            };
            $opt = new \chillerlan\QRCode\QROptions(['eccLevel' => $level, 'addQuietzone' => false]);
            return (new \chillerlan\QRCode\QRCode($opt))->addByteSegment($text)->getQRMatrix()->getMatrix(true);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Taille de la matrice (modules), 0 si le contenu ne tient pas. */
    public static function qrSize(string $text, string $ecc = 'M'): int
    {
        $m = self::qrMatrix($text, $ecc);
        return $m ? count($m) : 0;
    }

    private function fillColor(?string $hex, bool $kBlack): string
    {
        if ($kBlack && ($hex === null || strtolower($hex) === '#000000')) {
            return '0 0 0 1 k';
        }
        return ($this->card->color($hex ?? '#000000', $this->ctx) ?? '0 0 0') . ' rg';
    }

    private function y(float $mm): float
    {
        return ((float) $this->tpl['h'] - $mm) * self::K;
    }

    private function qr(array $el, string $text, ?array &$meta = null): string
    {
        $p = $el['props'];
        $m = self::qrMatrix($text, $p['ecc']);
        if (!$m) {
            $this->warnings[] = 'qr:' . $el['id'];
            return '';
        }
        $n = count($m);
        $q = (int) $p['quiet'];
        $side = min($el['w'], $el['h']);
        $mod = $side / ($n + 2 * $q);
        $meta = ['modules' => $n, 'module_mm' => $mod];
        $ox = $el['x'] + ($el['w'] - $side) / 2;
        $oy = $el['y'] + ($el['h'] - $side) / 2;
        $s = "q\n";
        if ($p['bg']) {
            $s .= ($this->card->color($p['bg'], $this->ctx) ?? '1 1 1') . ' rg ' . self::n($ox * self::K) . ' ' . self::n($this->y($oy + $side)) . ' ' . self::n($side * self::K) . ' ' . self::n($side * self::K) . " re f\n";
        }
        $s .= $this->fillColor($p['color'], $p['k_black']) . "\n";
        $x0 = $ox + $q * $mod;
        $y0 = $oy + $q * $mod;
        foreach ($m as $r => $row) {
            $c = 0;
            while ($c < $n) {
                if (!$row[$c]) {
                    $c++;
                    continue;
                }
                $start = $c;
                while ($c < $n && $row[$c]) {
                    $c++;
                }
                $s .= self::n(($x0 + $start * $mod) * self::K) . ' ' . self::n($this->y($y0 + ($r + 1) * $mod)) . ' ' . self::n(($c - $start) * $mod * self::K) . ' ' . self::n($mod * self::K + 0.02) . " re\n";
            }
        }
        return $s . "f\nQ\n";
    }

    // ------------------------------------------------------------------ Code-barres

    private function barcode(array $el, string $text): string
    {
        $p = $el['props'];
        try {
            $enc = Barcode::encode($p['symbology'], $text);
        } catch (\DomainException $e) {
            throw new \DomainException('« ' . ($el['name'] ?: 'Code-barres') . ' » : ' . $e->getMessage());
        }
        $modules = $enc['modules'];
        $quiet = $p['quiet'] ? $enc['quiet'] : 0;
        $total = strlen($modules) + 2 * $quiet;
        $mod = $el['w'] / $total;
        $textH = $p['text'] ? min(3.6, $el['h'] * 0.3) : 0;
        $barH = $el['h'] - $textH;
        $guardExtra = $enc['guards'] ? min($textH * 0.6, 1.6) : 0;
        $s = "q\n";
        if ($p['bg']) {
            $s .= ($this->card->color($p['bg'], $this->ctx) ?? '1 1 1') . ' rg ' . self::n($el['x'] * self::K) . ' ' . self::n($this->y($el['y'] + $el['h'])) . ' ' . self::n($el['w'] * self::K) . ' ' . self::n($el['h'] * self::K) . " re f\n";
        }
        $s .= $this->fillColor($p['color'], $p['k_black']) . "\n";
        $len = strlen($modules);
        $i = 0;
        while ($i < $len) {
            if ($modules[$i] !== '1') {
                $i++;
                continue;
            }
            $start = $i;
            $guard = !empty($enc['guards'][$i]);
            while ($i < $len && $modules[$i] === '1' && (!empty($enc['guards'][$i]) === $guard)) {
                $i++;
            }
            $h = $barH + ($guard ? $guardExtra : 0);
            $x = $el['x'] + ($quiet + $start) * $mod;
            // Légère réduction de la largeur des barres (engraissement de l'encre)
            $bw = max(0.01, ($i - $start) * $mod - min(0.02, $mod * 0.08));
            $s .= self::n($x * self::K) . ' ' . self::n($this->y($el['y'] + $h)) . ' ' . self::n($bw * self::K) . ' ' . self::n($h * self::K) . " re\n";
        }
        $s .= "f\nQ\n";
        if ($p['text']) {
            $s .= $this->card->textBox($enc['text'], $el['x'], $el['y'] + $barH, $el['w'], $textH,
                ['size' => max(4, $textH * self::K * 0.78), 'align' => 'center', 'valign' => 'middle', 'lh' => 1.0, 'font' => 'mono', 'color' => $p['color'] ?? '#000000'], $this->ctx);
        }
        return $s;
    }

    // ------------------------------------------------------------------ Éléments

    private function element(array $el, ?array $rec): string
    {
        $p = $el['props'];
        switch ($el['type']) {
            case 'qrcode':
                return $this->qr($el, $this->resolve($p['content'], $rec));
            case 'barcode':
                return $this->barcode($el, $this->resolve($p['content'], $rec));
            case 'text':
            case 'serial':
            case 'field':
                $el['type'] = 'text';
                $el['props']['text'] = $this->resolve((string) $p['text'], $rec);
                return $this->card->element($el, ['company' => $this->ctx['company'], 'page_settings' => ['accent' => 'brand']]);
            default:
                return $this->card->element($el, ['company' => $this->ctx['company'], 'page_settings' => ['accent' => 'brand']]);
        }
    }

    /** Fond (couleur / image) d'une face, sur toute la zone de fond perdu. */
    private function background(int $side): string
    {
        $sd = $this->tpl['sides'][$side];
        $b = (float) $this->tpl['settings']['bleed'];
        $w = (float) $this->tpl['w'];
        $h = (float) $this->tpl['h'];
        $s = '';
        if ($sd['bg']) {
            $c = $this->card->color($sd['bg'], $this->ctx);
            if ($c) {
                $s .= 'q ' . $c . ' rg ' . self::n(-$b * self::K) . ' ' . self::n(-$b * self::K) . ' ' . self::n(($w + 2 * $b) * self::K) . ' ' . self::n(($h + 2 * $b) * self::K) . " re f Q\n";
            }
        }
        if ($sd['bg_image']) {
            $s .= $this->card->element(['id' => 'bg' . $side, 'type' => 'image', 'x' => -$b, 'y' => -$b, 'w' => $w + 2 * $b, 'h' => $h + 2 * $b,
                'props' => ['src' => $sd['bg_image'], 'fit' => 'cover', 'align' => 'center']], ['company' => $this->ctx['company']]);
        }
        return $s;
    }

    /** XObject des éléments constants d'une face. */
    private function staticForm(int $side): string
    {
        if (!isset($this->forms[$side])) {
            $s = $this->background($side);
            foreach ($this->tpl['sides'][$side]['elements'] as $el) {
                if (!$el['hidden'] && !self::isDynamic($el)) {
                    $s .= $this->element($el, null);
                }
            }
            $b = (float) $this->tpl['settings']['bleed'] * self::K;
            $w = (float) $this->tpl['w'] * self::K;
            $h = (float) $this->tpl['h'] * self::K;
            $this->forms[$side] = $this->pdf->form($s, $w, $h, [-$b - 1, -$b - 1, $w + $b + 1, $h + $b + 1]);
        }
        return $this->forms[$side];
    }

    /** Contenu d'une face pour un enregistrement (repère de la carte, points). */
    public function face(int $side, array $rec, ?array &$codes = null): string
    {
        $s = 'q /' . $this->staticForm($side) . " Do Q\n";
        $codes = [];
        foreach ($this->tpl['sides'][$side]['elements'] as $el) {
            if ($el['hidden'] || !self::isDynamic($el)) {
                continue;
            }
            $s .= $this->element($el, $rec);
        }
        return $s;
    }

    /** Valeurs exactes des QR et codes-barres d'un enregistrement (pour la base et la vérification). */
    public function codes(array $rec): array
    {
        $out = ['qr' => [], 'barcode' => []];
        foreach ($this->tpl['sides'] as $si => $side) {
            if ($si === 1 && !$this->tpl['settings']['double']) {
                continue;
            }
            foreach ($side['elements'] as $el) {
                if ($el['hidden']) {
                    continue;
                }
                if ($el['type'] === 'qrcode') {
                    $payload = $this->resolve($el['props']['content'], $rec);
                    $n = self::qrSize($payload, $el['props']['ecc']);
                    if ($n === 0) {
                        throw new \DomainException('QR « ' . ($el['name'] ?: $el['id']) . ' » : contenu trop long pour un QR code (' . mb_strlen($payload) . ' caractères).');
                    }
                    $out['qr'][$el['id']] = ['payload' => $payload, 'ecc' => $el['props']['ecc'], 'modules' => $n];
                } elseif ($el['type'] === 'barcode') {
                    $v = $this->resolve($el['props']['content'], $rec);
                    try {
                        $enc = Barcode::encode($el['props']['symbology'], $v);
                    } catch (\DomainException $e) {
                        throw new \DomainException('N° ' . $rec['seq'] . ' (' . $rec['serial'] . ') — code-barres « ' . ($el['name'] ?: $el['id']) . ' » : ' . $e->getMessage());
                    }
                    $out['barcode'][$el['id']] = ['symbology' => $el['props']['symbology'], 'value' => $enc['value']];
                }
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ Finition (repère de la carte)

    private function roundRectPath(float $x, float $y, float $w, float $h, float $r): string
    {
        // Rectangle (mm, repère carte haut-gauche) → chemin PDF
        $X = fn(float $v): string => self::n($v * self::K);
        $Y = fn(float $v): string => self::n($this->y($v));
        $r = max(0.0, min($r, $w / 2, $h / 2));
        if ($r < 0.05) {
            return $X($x) . ' ' . $Y($y + $h) . ' ' . self::n($w * self::K) . ' ' . self::n($h * self::K) . " re\n";
        }
        $k = 0.5523 * $r;
        $x2 = $x + $w;
        $y2 = $y + $h;
        return $X($x + $r) . ' ' . $Y($y) . " m\n" . $X($x2 - $r) . ' ' . $Y($y) . " l\n"
            . $X($x2 - $r + $k) . ' ' . $Y($y) . ' ' . $X($x2) . ' ' . $Y($y + $r - $k) . ' ' . $X($x2) . ' ' . $Y($y + $r) . " c\n"
            . $X($x2) . ' ' . $Y($y2 - $r) . " l\n"
            . $X($x2) . ' ' . $Y($y2 - $r + $k) . ' ' . $X($x2 - $r + $k) . ' ' . $Y($y2) . ' ' . $X($x2 - $r) . ' ' . $Y($y2) . " c\n"
            . $X($x + $r) . ' ' . $Y($y2) . " l\n"
            . $X($x + $r - $k) . ' ' . $Y($y2) . ' ' . $X($x) . ' ' . $Y($y2 - $r + $k) . ' ' . $X($x) . ' ' . $Y($y2 - $r) . " c\n"
            . $X($x) . ' ' . $Y($y + $r) . " l\n"
            . $X($x) . ' ' . $Y($y + $r - $k) . ' ' . $X($x + $r - $k) . ' ' . $Y($y) . ' ' . $X($x + $r) . ' ' . $Y($y) . " c\nh\n";
    }

    /** Lignes de finition de la carte (mm, repère carte) : ['type' => cut|perf|fold, 'path' => [...]] */
    public static function finishLines(array $tpl, array $fin): array
    {
        $w = (float) $tpl['w'];
        $h = (float) $tpl['h'];
        $lines = [];
        $cut = $fin['cut'] ?? 'straight';
        if ($cut !== 'none') {
            $off = in_array($cut, ['kiss', 'die'], true) ? max(-5.0, min((float) ($fin['cut_offset'] ?? 0), (float) $tpl['settings']['bleed'])) : 0.0;
            $r = max((float) ($fin['corner_radius'] ?? 0), (float) ($tpl['settings']['radius'] ?? 0));
            $lines[] = ['type' => 'cut', 'rect' => [-$off, -$off, $w + 2 * $off, $h + 2 * $off, $r > 0 ? $r + $off : 0]];
        }
        $stub = $tpl['settings']['stub'] ?? [];
        if (!empty($stub['enabled']) && !empty($stub['perforation']) && !empty($fin['perforation'] ?? true)) {
            $sz = (float) $stub['size'];
            $lines[] = ['type' => 'perf', 'line' => match ($stub['side']) {
                'left' => [$sz, 0, $sz, $h],
                'top' => [0, $sz, $w, $sz],
                'bottom' => [0, $h - $sz, $w, $h - $sz],
                default => [$w - $sz, 0, $w - $sz, $h],
            }];
        }
        $fold = ($fin['fold'] ?? 'none') !== 'none' ? $fin['fold'] : ($tpl['settings']['fold'] ?? 'none');
        if ($fold === 'h') {
            $lines[] = ['type' => 'fold', 'line' => [0, $h / 2, $w, $h / 2]];
        } elseif ($fold === 'v') {
            $lines[] = ['type' => 'fold', 'line' => [$w / 2, 0, $w / 2, $h]];
        }
        return $lines;
    }

    public const SPOTS = [
        'cut' => ['CutContour', [0, 1, 0, 0]],
        'die' => ['DieCut', [0, 1, 1, 0]],
        'perf' => ['Perf', [1, 0, 0, 0]],
        'fold' => ['Fold', [0, 0, 1, 0]],
    ];

    private function finishing(array $fin): string
    {
        $lines = self::finishLines($this->tpl, $fin);
        if (!$lines) {
            return '';
        }
        $this->layerCut ??= $this->pdf->layer('Découpe / perforation / rainage (ne pas imprimer)');
        $sw = max(0.1, (float) ($fin['cut_stroke'] ?? 0.25));
        $s = '/OC /' . $this->layerCut . " BDC\nq " . self::n($sw) . " w\n";
        foreach ($lines as $l) {
            $kind = $l['type'] === 'cut' && ($fin['cut'] ?? '') === 'die' ? 'die' : $l['type'];
            [$spotName, $cmyk] = self::SPOTS[$kind];
            if ($kind === 'cut' && !empty($fin['cut_color'])) {
                $spotName = (string) $fin['cut_color'];
            }
            $cs = $this->pdf->spot($spotName, $cmyk);
            $s .= '/' . $cs . ' CS 1 SCN ';
            if ($l['type'] === 'perf') {
                $s .= '[' . self::n(3 * self::K) . ' ' . self::n(1 * self::K) . '] 0 d ';
            } elseif ($l['type'] === 'fold') {
                $s .= '[' . self::n(2 * self::K) . ' ' . self::n(2 * self::K) . '] 0 d ';
            } else {
                $s .= '[] 0 d ';
            }
            if (isset($l['rect'])) {
                [$x, $y, $w, $h, $r] = $l['rect'];
                $s .= $this->roundRectPath($x, $y, $w, $h, $r) . "S\n";
            } else {
                [$x1, $y1, $x2, $y2] = $l['line'];
                $s .= self::n($x1 * self::K) . ' ' . self::n($this->y($y1)) . ' m ' . self::n($x2 * self::K) . ' ' . self::n($this->y($y2)) . " l S\n";
            }
        }
        return $s . "Q\nEMC\n";
    }

    // ------------------------------------------------------------------ Placement

    /** Matrice recto d'un emplacement (mm, feuille haut-gauche) → [a, b, c, d, e, f] en points. */
    public static function frontMatrix(array $slot, float $sheetH): array
    {
        $K = self::K;
        if ((int) $slot['rot'] === 90) {
            return [0.0, 1.0, -1.0, 0.0, ($slot['x'] + $slot['w']) * $K, ($sheetH - $slot['y'] - $slot['h']) * $K];
        }
        return [1.0, 0.0, 0.0, 1.0, $slot['x'] * $K, ($sheetH - $slot['y'] - $slot['h']) * $K];
    }

    /**
     * Matrice verso : le verso de chaque carte tombe derrière son recto une fois la feuille retournée.
     * long : feuille retournée sur le bord long (X ↦ L − X), carte tournée gauche-droite ;
     * short : retournement bord court (Y ↦ H − Y), carte tournée haut-bas.
     */
    public static function backMatrix(array $front, float $cardW, float $cardH, float $sheetW, float $sheetH, string $flip): array
    {
        [$a, $b, $c, $d, $e, $f] = $front;
        $K = self::K;
        $W = $cardW * $K;
        $H = $cardH * $K;
        if ($flip === 'short') {
            return [$a, -$b, -$c, $d, $c * $H + $e, $sheetH * $K - $d * $H - $f];
        }
        return [$a, -$b, -$c, $d, $sheetW * $K - $a * $W - $e, $b * $W + $f];
    }

    /** Une copie placée sur la feuille : matrice, découpe au fond perdu, face, finition. */
    public function place(array $matrix, int $side, ?array $rec, array $fin, bool $cutOnly = false): string
    {
        $b = (float) $this->tpl['settings']['bleed'] * self::K;
        $w = (float) $this->tpl['w'] * self::K;
        $h = (float) $this->tpl['h'] * self::K;
        $s = "q\n" . implode(' ', array_map(static fn($v) => self::n((float) $v), $matrix)) . " cm\n";
        if (!$cutOnly && $rec) {
            $s .= "q\n" . self::n(-$b) . ' ' . self::n(-$b) . ' ' . self::n($w + 2 * $b) . ' ' . self::n($h + 2 * $b) . " re W n\n" . $this->face($side, $rec) . "Q\n";
        }
        if ($side === 0) {
            $s .= $this->finishing($fin);
        }
        return $s . "Q\n";
    }

    // ------------------------------------------------------------------ Feuille

    /**
     * Contenu d'une feuille.
     * @param array $layout résultat de SheetLayout (slots, sheet_w, sheet_h, area)
     * @param array $recs   enregistrement (ou null) par emplacement, dans l'ordre des emplacements
     * @param array $opt    side (0 | 1), flip, fin (finition), marks (bool), reg (bool), slug (texte), cut_only
     */
    public function sheet(array $layout, array $recs, array $opt): string
    {
        $sw = (float) $layout['sheet_w'];
        $sh = (float) $layout['sheet_h'];
        $side = (int) ($opt['side'] ?? 0);
        $fin = (array) ($opt['fin'] ?? []);
        $cutOnly = !empty($opt['cut_only']);
        $s = '';
        $slots = [];
        foreach ($layout['slots'] as $i => $slot) {
            $front = self::frontMatrix($slot, $sh);
            if ($side === 1) {
                $m = self::backMatrix($front, (float) $this->tpl['w'], (float) $this->tpl['h'], $sw, $sh, (string) ($opt['flip'] ?? 'long'));
                $slots[] = SheetLayout::backSlot($slot, $sw, $sh, (string) ($opt['flip'] ?? 'long'));
            } else {
                $m = $front;
                $slots[] = $slot;
            }
            $rec = $recs[$i] ?? null;
            if ($rec === null && !$cutOnly) {
                continue;
            }
            if ($cutOnly && $rec === null) {
                continue;
            }
            $s .= $this->place($m, $side, $rec, $side === 0 ? $fin : [], $cutOnly);
        }
        if (!$cutOnly && !empty($opt['marks'])) {
            $s .= $this->cropMarks($slots, (float) $this->tpl['settings']['bleed'], $sh);
        }
        if (!$cutOnly && !empty($opt['reg'])) {
            $s .= $this->registration($layout, $sh);
        }
        if (!$cutOnly && !empty($opt['slug']) && ($sh - $layout['area']['y'] - $layout['area']['h']) >= 3.5) {
            $sheetR = (new BonRenderer($this->pdf))->setPageHeight($sh);
            $s .= $sheetR->textBox((string) $opt['slug'], $layout['area']['x'], $sh - ($sh - $layout['area']['y'] - $layout['area']['h']) + 0.4, $layout['area']['w'], 3,
                ['size' => 5.5, 'color' => '#333333', 'align' => 'left', 'valign' => 'top', 'lh' => 1.0, 'font' => 'mono'], ['company' => []]);
        }
        return $s;
    }

    private function cropMarks(array $slots, float $bleed, float $sheetH): string
    {
        $cs = $this->pdf->spot('All', [1, 1, 1, 1]);
        $off = $bleed + 1.0;
        $len = 4.0;
        $boxes = [];
        foreach ($slots as $sl) {
            $boxes[] = [$sl['x'] - $bleed, $sl['y'] - $bleed, $sl['x'] + $sl['w'] + $bleed, $sl['y'] + $sl['h'] + $bleed];
        }
        $hits = static function (float $x1, float $y1, float $x2, float $y2) use ($boxes): bool {
            [$ax, $bx] = [min($x1, $x2), max($x1, $x2)];
            [$ay, $by] = [min($y1, $y2), max($y1, $y2)];
            foreach ($boxes as [$l, $t, $r, $b]) {
                if ($ax < $r - 0.01 && $bx > $l + 0.01 && $ay < $b - 0.01 && $by > $t + 0.01) {
                    return true;
                }
            }
            return false;
        };
        $s = "q /" . $cs . ' CS 1 SCN ' . self::n(0.25) . " w [] 0 d\n";
        $seen = [];
        foreach ($slots as $sl) {
            $xs = [$sl['x'], $sl['x'] + $sl['w']];
            $ys = [$sl['y'], $sl['y'] + $sl['h']];
            foreach ($ys as $yy) {
                foreach ([[$sl['x'] - $off, $sl['x'] - $off - $len], [$sl['x'] + $sl['w'] + $off, $sl['x'] + $sl['w'] + $off + $len]] as [$a, $b]) {
                    $k = 'h' . round($yy, 2) . ':' . round($a, 2);
                    if (!isset($seen[$k]) && !$hits($a, $yy, $b, $yy) && min($a, $b) >= 0) {
                        $seen[$k] = true;
                        $s .= self::n($a * self::K) . ' ' . self::n(($sheetH - $yy) * self::K) . ' m ' . self::n($b * self::K) . ' ' . self::n(($sheetH - $yy) * self::K) . " l\n";
                    }
                }
            }
            foreach ($xs as $xx) {
                foreach ([[$sl['y'] - $off, $sl['y'] - $off - $len], [$sl['y'] + $sl['h'] + $off, $sl['y'] + $sl['h'] + $off + $len]] as [$a, $b]) {
                    $k = 'v' . round($xx, 2) . ':' . round($a, 2);
                    if (!isset($seen[$k]) && !$hits($xx, $a, $xx, $b) && min($a, $b) >= 0) {
                        $seen[$k] = true;
                        $s .= self::n($xx * self::K) . ' ' . self::n(($sheetH - $a) * self::K) . ' m ' . self::n($xx * self::K) . ' ' . self::n(($sheetH - $b) * self::K) . " l\n";
                    }
                }
            }
        }
        return $s . "S\nQ\n";
    }

    /** Croix de repérage au milieu des marges assez larges (≥ 7 mm). */
    private function registration(array $layout, float $sheetH): string
    {
        $cs = $this->pdf->spot('All', [1, 1, 1, 1]);
        $a = $layout['area'];
        $sw = (float) $layout['sheet_w'];
        $pts = [];
        if ($a['y'] >= 7) {
            $pts[] = [$sw / 2, $a['y'] / 2];
        }
        if ($sheetH - $a['y'] - $a['h'] >= 7) {
            $pts[] = [$sw / 2, $sheetH - ($sheetH - $a['y'] - $a['h']) / 2];
        }
        if ($a['x'] >= 7) {
            $pts[] = [$a['x'] / 2, $sheetH / 2];
        }
        if ($sw - $a['x'] - $a['w'] >= 7) {
            $pts[] = [$sw - ($sw - $a['x'] - $a['w']) / 2, $sheetH / 2];
        }
        if (!$pts) {
            return '';
        }
        $r = 2.2;
        $k = 0.5523 * $r;
        $s = 'q /' . $cs . ' CS 1 SCN ' . self::n(0.3) . " w\n";
        foreach ($pts as [$x, $y]) {
            $X = fn(float $v): string => self::n($v * self::K);
            $Y = fn(float $v): string => self::n(($sheetH - $v) * self::K);
            $s .= $X($x + $r) . ' ' . $Y($y) . ' m ' . $X($x + $r) . ' ' . $Y($y - $k) . ' ' . $X($x + $k) . ' ' . $Y($y - $r) . ' ' . $X($x) . ' ' . $Y($y - $r) . ' c '
                . $X($x - $k) . ' ' . $Y($y - $r) . ' ' . $X($x - $r) . ' ' . $Y($y - $k) . ' ' . $X($x - $r) . ' ' . $Y($y) . ' c '
                . $X($x - $r) . ' ' . $Y($y + $k) . ' ' . $X($x - $k) . ' ' . $Y($y + $r) . ' ' . $X($x) . ' ' . $Y($y + $r) . ' c '
                . $X($x + $k) . ' ' . $Y($y + $r) . ' ' . $X($x + $r) . ' ' . $Y($y + $k) . ' ' . $X($x + $r) . ' ' . $Y($y) . " c S\n"
                . $X($x - 3.5) . ' ' . $Y($y) . ' m ' . $X($x + 3.5) . ' ' . $Y($y) . " l S\n"
                . $X($x) . ' ' . $Y($y - 3.5) . ' m ' . $X($x) . ' ' . $Y($y + 3.5) . " l S\n";
        }
        return $s . "Q\n";
    }

    // ------------------------------------------------------------------ Fichier individuel

    /** Une copie seule : page = format fini + fond perdu (TrimBox au format fini). */
    public function addIndividual(array $rec, bool $withBack, array $fin = []): void
    {
        $b = (float) $this->tpl['settings']['bleed'];
        $w = (float) $this->tpl['w'];
        $h = (float) $this->tpl['h'];
        $pw = ($w + 2 * $b) * self::K;
        $ph = ($h + 2 * $b) * self::K;
        $boxes = ['trim' => [$b * self::K, $b * self::K, ($w + $b) * self::K, ($h + $b) * self::K], 'bleed' => [0, 0, $pw, $ph]];
        $m = [1, 0, 0, 1, $b * self::K, $b * self::K];
        $this->pdf->addPage($pw, $ph, $this->place($m, 0, $rec, $fin), $boxes);
        if ($withBack) {
            $this->pdf->addPage($pw, $ph, $this->place($m, 1, $rec, []), $boxes);
        }
    }

    // ------------------------------------------------------------------ SVG de découpe

    /**
     * Chemins de découpe d'une feuille en SVG (mm réels) pour les traceurs / logiciels de découpe.
     * Un calque (groupe) par type : CutContour / DieCut, Perf, Fold.
     */
    public static function cutSvg(array $tpl, array $layout, array $fin, string $title = ''): string
    {
        $sw = (float) $layout['sheet_w'];
        $sh = (float) $layout['sheet_h'];
        $w = (float) $tpl['w'];
        $h = (float) $tpl['h'];
        $map = static function (array $slot, float $u, float $v) use ($w): array {
            if ((int) $slot['rot'] === 90) {
                return [$slot['x'] + $v, $slot['y'] + $w - $u];
            }
            return [$slot['x'] + $u, $slot['y'] + $v];
        };
        $f = static fn(float $v): string => rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
        $groups = ['cut' => '', 'perf' => '', 'fold' => ''];
        $lines = self::finishLines($tpl, $fin);
        foreach ($layout['slots'] as $slot) {
            foreach ($lines as $l) {
                if (isset($l['rect'])) {
                    [$x, $y, $rw, $rh, $r] = $l['rect'];
                    [$ax, $ay] = $map($slot, $x, $y);
                    [$bx, $by] = $map($slot, $x + $rw, $y + $rh);
                    $groups['cut'] .= '<rect x="' . $f(min($ax, $bx)) . '" y="' . $f(min($ay, $by)) . '" width="' . $f(abs($bx - $ax)) . '" height="' . $f(abs($by - $ay)) . '"'
                        . ($r > 0 ? ' rx="' . $f($r) . '" ry="' . $f($r) . '"' : '') . "/>\n";
                } else {
                    [$x1, $y1, $x2, $y2] = $l['line'];
                    [$ax, $ay] = $map($slot, $x1, $y1);
                    [$bx, $by] = $map($slot, $x2, $y2);
                    $groups[$l['type']] .= '<line x1="' . $f($ax) . '" y1="' . $f($ay) . '" x2="' . $f($bx) . '" y2="' . $f($by) . "\"/>\n";
                }
            }
        }
        $cutName = ($fin['cut'] ?? '') === 'die' ? 'DieCut' : ((string) ($fin['cut_color'] ?? '') ?: 'CutContour');
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" width="' . $f($sw) . 'mm" height="' . $f($sh) . 'mm" viewBox="0 0 ' . $f($sw) . ' ' . $f($sh) . '">' . "\n"
            . '<title>' . htmlspecialchars($title, ENT_XML1) . "</title>\n";
        if ($groups['cut'] !== '') {
            $out .= '<g id="' . htmlspecialchars($cutName, ENT_XML1) . '" fill="none" stroke="#ff00ff" stroke-width="0.1">' . "\n" . $groups['cut'] . "</g>\n";
        }
        if ($groups['perf'] !== '') {
            $out .= '<g id="Perf" fill="none" stroke="#00a0ff" stroke-width="0.1" stroke-dasharray="3 1">' . "\n" . $groups['perf'] . "</g>\n";
        }
        if ($groups['fold'] !== '') {
            $out .= '<g id="Fold" fill="none" stroke="#ffd400" stroke-width="0.1" stroke-dasharray="2 2">' . "\n" . $groups['fold'] . "</g>\n";
        }
        return $out . "</svg>\n";
    }
}
