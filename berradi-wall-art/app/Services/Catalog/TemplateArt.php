<?php

declare(strict_types=1);

namespace App\Services\Catalog;

/**
 * Original product illustrations (v3.4) for the "linge brodé & lampes LED" templates: embroidered bathrobes and
 * towels, LED photo lamps, moon lamps, name night-lights… drawn with GD only (no external pictures), so the shop
 * has a clean visual from day one. They are presentation drawings, not photos: the owner replaces them with photos
 * of his own production when he has them.
 *
 * The same scenes, animated (embroidery written letter by letter, LED colours changing), give the short
 * presentation videos made by bin/make-template-media.php.
 *
 * All coordinates are on a 1000 × 1000 canvas; the picture is drawn K times larger then reduced (smooth edges).
 */
final class TemplateArt
{
    public const SCENES = [
        'robe_couple', 'robe_hooded', 'robe_kids', 'robe_satin', 'towels', 'spa_box',
        'led_plaque', 'led_moon', 'led_heart', 'led_name', 'led_lightbox', 'led_crystal',
    ];

    /** Colour names used in the options of the templates → RGB hex. */
    public const COLORS = [
        'blanc' => 'F6F3EE', 'white' => 'F6F3EE', 'ivoire' => 'EFE6D2', 'gris' => 'B9BCC2', 'gris perle' => 'C9CBD0',
        'marine' => '2E3B5B', 'bleu marine' => '2E3B5B', 'bleu ciel' => 'A9CFEA', 'rose' => 'F2C1CC', 'rose poudré' => 'EBC3C3',
        'champagne' => 'E9D5B0', 'beige' => 'DCCBB0', 'sauge' => 'B5C4AE', 'noir' => '2A2A2E',
    ];

    /** Thread / LED colours. */
    public const THREADS = ['or' => 'C9A14A', 'argent' => 'B8BEC6', 'blanc' => 'FFFFFF', 'noir' => '1E1E22', 'marine' => '233257', 'rose' => 'E07A9A', 'bordeaux' => '7B1E34'];
    public const LEDS = ['warm' => 'FFC978', 'pink' => 'FF5FA8', 'blue' => '4FB8FF', 'violet' => 'B074FF', 'green' => '57F09A', 'red' => 'FF4D4D', 'ice' => 'DDF3FF'];

    private \GdImage $im;
    private float $s;
    private int $px;

    public function __construct(private int $size = 1000, private int $k = 2)
    {
        if (!extension_loaded('gd')) {
            throw new \RuntimeException('GD extension is required to draw the template pictures');
        }
        $this->px = $size * $k;
        $this->s = $this->px / 1000;
        $this->im = imagecreatetruecolor($this->px, $this->px);
        imagealphablending($this->im, true);
    }

    public static function fontDir(): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts');
    }

    // ------------------------------------------------------------------ primitives (1000-unit coordinates)

    private function u(float $v): int
    {
        return (int) round($v * $this->s);
    }

    /** @return array{0:int,1:int,2:int} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /** @param array{0:int,1:int,2:int}|string $c */
    private function col(array|string $c, int $alpha = 0): int
    {
        $c = is_string($c) ? self::rgb($c) : $c;
        return imagecolorallocatealpha($this->im, max(0, min(255, $c[0])), max(0, min(255, $c[1])), max(0, min(255, $c[2])), max(0, min(127, $alpha)));
    }

    /** @return array{0:int,1:int,2:int} */
    private static function shade(string $hex, float $f): array
    {
        [$r, $g, $b] = self::rgb($hex);
        if ($f >= 0) {
            return [(int) ($r + (255 - $r) * $f), (int) ($g + (255 - $g) * $f), (int) ($b + (255 - $b) * $f)];
        }
        return [(int) ($r * (1 + $f)), (int) ($g * (1 + $f)), (int) ($b * (1 + $f))];
    }

    /** @return array{0:int,1:int,2:int} */
    private static function mix(string $a, string $b, float $t): array
    {
        $x = self::rgb($a);
        $y = self::rgb($b);
        return [(int) ($x[0] + ($y[0] - $x[0]) * $t), (int) ($x[1] + ($y[1] - $x[1]) * $t), (int) ($x[2] + ($y[2] - $x[2]) * $t)];
    }

    private static function hex(array $rgb): string
    {
        return sprintf('%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]);
    }

    /** @param list<array{0:float,1:float}> $pts */
    private function poly(array $pts, int $color): void
    {
        $flat = [];
        foreach ($pts as [$x, $y]) {
            $flat[] = $this->u($x);
            $flat[] = $this->u($y);
        }
        imagefilledpolygon($this->im, $flat, $color);
    }

    /** @param list<array{0:float,1:float}> $pts */
    private function outline(array $pts, int $color, float $thick = 2, bool $closed = true): void
    {
        imagesetthickness($this->im, max(1, $this->u($thick)));
        $n = count($pts);
        for ($i = 0; $i < $n - ($closed ? 0 : 1); $i++) {
            [$x1, $y1] = $pts[$i];
            [$x2, $y2] = $pts[($i + 1) % $n];
            imageline($this->im, $this->u($x1), $this->u($y1), $this->u($x2), $this->u($y2), $color);
        }
        imagesetthickness($this->im, 1);
    }

    private function ellipse(float $cx, float $cy, float $w, float $h, int $color): void
    {
        imagefilledellipse($this->im, $this->u($cx), $this->u($cy), max(1, $this->u($w)), max(1, $this->u($h)), $color);
    }

    private function rect(float $x1, float $y1, float $x2, float $y2, int $color, float $r = 0): void
    {
        if ($r <= 0) {
            imagefilledrectangle($this->im, $this->u($x1), $this->u($y1), $this->u($x2), $this->u($y2), $color);
            return;
        }
        $r = min($r, ($x2 - $x1) / 2, ($y2 - $y1) / 2);
        imagefilledrectangle($this->im, $this->u($x1 + $r), $this->u($y1), $this->u($x2 - $r), $this->u($y2), $color);
        imagefilledrectangle($this->im, $this->u($x1), $this->u($y1 + $r), $this->u($x1 + $r) - 1, $this->u($y2 - $r), $color);
        imagefilledrectangle($this->im, $this->u($x2 - $r) + 1, $this->u($y1 + $r), $this->u($x2), $this->u($y2 - $r), $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            $this->ellipse($cx, $cy, $r * 2, $r * 2, $color);
        }
    }

    private function line(float $x1, float $y1, float $x2, float $y2, int $color, float $thick = 2): void
    {
        imagesetthickness($this->im, max(1, $this->u($thick)));
        imageline($this->im, $this->u($x1), $this->u($y1), $this->u($x2), $this->u($y2), $color);
        imagesetthickness($this->im, 1);
    }

    /** Vertical gradient over a rectangle. */
    private function gradient(string $top, string $bottom, float $y0 = 0, float $y1 = 1000, float $x0 = 0, float $x1 = 1000): void
    {
        $a = $this->u($y0);
        $b = max($a + 1, $this->u($y1));
        for ($y = $a; $y <= $b; $y++) {
            $c = self::mix($top, $bottom, ($y - $a) / ($b - $a));
            imageline($this->im, $this->u($x0), $y, $this->u($x1), $y, $this->col($c));
        }
    }

    /** Soft light: stacked translucent ellipses, centre opacity ≈ $opacity. */
    private function glow(float $cx, float $cy, float $w, float $h, string $hex, float $opacity = .6, int $steps = 26): void
    {
        $p = 1 - (1 - min(.98, $opacity)) ** (1 / $steps);
        $alpha = (int) round(127 * (1 - $p));
        $c = $this->col($hex, $alpha);
        for ($i = 0; $i < $steps; $i++) {
            $f = 1 - $i / $steps;
            $this->ellipse($cx, $cy, $w * $f, $h * $f, $c);
        }
    }

    private function font(string $name): ?string
    {
        $f = self::fontDir() . '/' . $name;
        return is_file($f) ? $f : null;
    }

    /** Centered text; returns its width in units (0 when no font). */
    private function text(string $s, float $size, float $cx, float $baseline, int $color, string $font = 'DejaVuSerif-BoldItalic.ttf', float $angle = 0): float
    {
        $f = $this->font($font);
        if ($f === null || $s === '') {
            return 0;
        }
        $px = $size * $this->s;
        $box = imagettfbbox($px, $angle, $f, $s);
        $w = $box[2] - $box[0];
        imagettftext($this->im, $px, $angle, (int) round($cx * $this->s - $w / 2), $this->u($baseline), $color, $f, $s);
        return $w / $this->s;
    }

    /** @param list<array{0:float,1:float}> $poly */
    private static function inside(float $x, float $y, array $poly): bool
    {
        $in = false;
        $n = count($poly);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = $poly[$i];
            [$xj, $yj] = $poly[$j];
            if ((($yi > $y) !== ($yj > $y)) && ($x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 1e-9) + $xi)) {
                $in = !$in;
            }
        }
        return $in;
    }

    /** Fabric texture inside a polygon: small loops (terry) or a grid (waffle). @param list<array{0:float,1:float}> $poly */
    private function texture(array $poly, string $hex, string $kind = 'terry'): void
    {
        $xs = array_column($poly, 0);
        $ys = array_column($poly, 1);
        $dark = $this->col(self::shade($hex, -.09), 40);
        $light = $this->col(self::shade($hex, .25), 70);
        $step = $kind === 'waffle' ? 14 : 9;
        for ($y = min($ys); $y <= max($ys); $y += $step) {
            for ($x = min($xs); $x <= max($xs); $x += $step) {
                $jx = $kind === 'terry' ? (($x * 7 + $y * 13) % 5) - 2 : 0;
                if (!self::inside($x + $jx, $y, $poly)) {
                    continue;
                }
                if ($kind === 'waffle') {
                    $this->rect($x + 2, $y + 2, $x + $step - 3, $y + $step - 3, $dark);
                } else {
                    $this->ellipse($x + $jx, $y, 3.2, 3.2, (int) (($x + $y) / $step) % 3 === 0 ? $light : $dark);
                }
            }
        }
    }

    /** @return list<array{0:float,1:float}> */
    private static function heart(float $cx, float $cy, float $w): array
    {
        $pts = [];
        for ($i = 0; $i < 72; $i++) {
            $t = 2 * M_PI * $i / 72;
            $x = 16 * sin($t) ** 3;
            $y = 13 * cos($t) - 5 * cos(2 * $t) - 2 * cos(3 * $t) - cos(4 * $t);
            $pts[] = [$cx + $x * $w / 34, $cy - $y * $w / 34];
        }
        return $pts;
    }

    /** Upper half of an ellipse closed by its diameter (shoulders of a portrait). @return list<array{0:float,1:float}> */
    private static function dome(float $cx, float $base, float $w, float $h): array
    {
        $pts = [];
        for ($i = 0; $i <= 24; $i++) {
            $a = M_PI * $i / 24;
            $pts[] = [$cx - cos($a) * $w / 2, $base - sin($a) * $h];
        }
        return $pts;
    }

    // ------------------------------------------------------------------ shared pieces

    private function studio(string $top = 'F4EEE6', string $bottom = 'E3D6C4', float $floor = 820): void
    {
        $this->gradient($top, $bottom, 0, $floor);
        $this->gradient(self::hex(self::shade($bottom, -.05)), self::hex(self::shade($bottom, -.14)), $floor, 1000);
    }

    private function night(string $glowHex): void
    {
        $this->gradient('15161C', '0C0C10', 0, 1000);
        $this->glow(500, 560, 1100, 900, $glowHex, .22, 20);
        $this->rect(0, 800, 1000, 1000, $this->col('0A0A0D', 30));
    }

    private function hanger(float $cx, float $top, float $scale): void
    {
        $wood = $this->col('A9824F');
        $metal = $this->col('8F949B');
        imagesetthickness($this->im, max(1, $this->u(6 * $scale)));
        imagearc($this->im, $this->u($cx), $this->u($top + 18 * $scale), $this->u(36 * $scale), $this->u(36 * $scale), 180, 360, $metal);
        imagesetthickness($this->im, 1);
        $this->line($cx, $top + 18 * $scale, $cx, $top + 52 * $scale, $metal, 6 * $scale);
        $this->poly([[$cx - 165 * $scale, $top + 98 * $scale], [$cx, $top + 50 * $scale], [$cx + 165 * $scale, $top + 98 * $scale], [$cx + 160 * $scale, $top + 110 * $scale], [$cx, $top + 64 * $scale], [$cx - 160 * $scale, $top + 110 * $scale]], $wood);
    }

    /** A portrait in line engraving (for LED lamps): two people, light lines on the glowing plate. */
    private function engravedCouple(float $cx, float $cy, float $r, int $line, int $fill): void
    {
        // left person (long hair), right person
        $this->ellipse($cx - $r * .62, $cy - $r * .05, $r * 1.15, $r * 1.55, $fill);
        foreach ([[-$r * .62, 0], [$r * .62, -$r * .12]] as $i => [$dx, $dy]) {
            $x = $cx + $dx;
            $y = $cy + $dy;
            $this->poly(self::dome($x, $y + $r * 1.55, $r * 1.7, $r * .85), $fill);
            $this->outline(self::dome($x, $y + $r * 1.55, $r * 1.7, $r * .85), $line, 3, false);
            $this->ellipse($x, $y, $r * .82, $r * .98, $fill);
            imagesetthickness($this->im, max(1, $this->u(3)));
            imageellipse($this->im, $this->u($x), $this->u($y), $this->u($r * .82), $this->u($r * .98), $line);
            imagesetthickness($this->im, 1);
            if ($i === 0) {
                imagesetthickness($this->im, max(1, $this->u(3)));
                imagearc($this->im, $this->u($x), $this->u($y + $r * .15), $this->u($r * 1.15), $this->u($r * 1.55), 180, 360, $line);
                imagesetthickness($this->im, 1);
            }
        }
        // small heart between them
        $this->poly(self::heart($cx, $cy - $r * .95, $r * .45), $line);
    }

    private function woodBase(float $cx, float $y, float $w, float $h): void
    {
        $this->ellipse($cx, $y + $h + 8, $w * 1.15, 40, $this->col('000000', 80));
        $this->rect($cx - $w / 2, $y, $cx + $w / 2, $y + $h, $this->col('6E4B2C'), 10);
        $this->rect($cx - $w / 2, $y, $cx + $w / 2, $y + $h * .28, $this->col('8A5F38'), 8);
        $g = $this->col('4D331D', 70);
        for ($i = 1; $i < 5; $i++) {
            $yy = $y + $h * .3 + $i * ($h * .7 / 5);
            $this->line($cx - $w / 2 + 14, $yy, $cx + $w / 2 - 14, $yy + (($i % 2) ? 3 : -3), $g, 2);
        }
        $this->ellipse($cx + $w / 2 - 40, $y + $h * .62, 14, 14, $this->col('FFCF7A', 20));
    }

    // ------------------------------------------------------------------ bathrobe

    /**
     * One bathrobe hanging, front view. $o: color, thread, text, hood, ears, satin, waffle, reveal (0–1 of the text).
     */
    private function robe(float $cx, float $top, float $sc, array $o): void
    {
        $base = (string) ($o['color'] ?? 'F6F3EE');
        $p = fn (float $x, float $y): array => [$cx + $x * $sc, $top + $y * $sc];
        $map = fn (array $pts): array => array_map(fn ($q) => $p($q[0], $q[1]), $pts);
        $main = $this->col($base);
        $dark = $this->col(self::shade($base, -.12));
        $darker = $this->col(self::shade($base, -.22));
        $satin = !empty($o['satin']);
        $kind = !empty($o['waffle']) ? 'waffle' : 'terry';

        if (!empty($o['hood'])) {
            $this->ellipse($p(0, 40)[0], $p(0, 40)[1], 270 * $sc, 230 * $sc, $darker);
            if (!empty($o['ears'])) {
                foreach ([-1, 1] as $sx) {
                    $this->ellipse($p($sx * 100, -50)[0], $p(0, -50)[1], 80 * $sc, 80 * $sc, $dark);
                    $this->ellipse($p($sx * 100, -50)[0], $p(0, -50)[1], 44 * $sc, 44 * $sc, $this->col(self::shade($base, .35)));
                }
            }
        }
        $wide = $satin ? 1.25 : 1.0;
        $body = $map([[-150, 40], [150, 40], [205, 700], [-205, 700]]);
        $sleeveL = $map([[-150, 42], [-210, 70], [-300 * $wide, 430], [-215, 470], [-165, 220]]);
        $sleeveR = $map([[150, 42], [210, 70], [300 * $wide, 430], [215, 470], [165, 220]]);
        foreach ([$sleeveL, $sleeveR] as $s) {
            $this->poly($s, $dark);
            if (!$satin) {
                $this->texture($s, self::hex(self::shade($base, -.12)), $kind);
            }
        }
        // cuffs
        $this->poly($map([[-300 * $wide, 430], [-215, 470], [-222, 440], [-292 * $wide, 404]]), $darker);
        $this->poly($map([[300 * $wide, 430], [215, 470], [222, 440], [292 * $wide, 404]]), $darker);
        $this->poly($body, $main);
        if ($satin) {
            for ($i = 0; $i < 6; $i++) {
                $x = -170 + $i * 70;
                $this->poly($map([[$x, 60], [$x + 22, 60], [$x + 40, 700], [$x + 12, 700]]), $this->col('FFFFFF', 95));
            }
        } else {
            $this->texture($body, $base, $kind);
        }
        // inside back of the collar
        $this->poly($map([[-58, 34], [58, 34], [0, 190]]), $darker);
        // shawl collar: right band (under), then left band (over)
        $this->poly($map([[95, 30], [55, 30], [-12, 330], [-48, 300]]), $dark);
        $left = $map([[-95, 30], [-55, 30], [30, 420], [-10, 440]]);
        $this->poly($left, $this->col(self::shade($base, -.05)));
        $this->outline($left, $this->col(self::shade($base, -.18), 50), 2);
        // front edge of the overlapping panel
        $this->line($p(30, 420)[0], $p(30, 420)[1], $p(48, 700)[0], $p(48, 700)[1], $darker, 3 * $sc);
        // folds
        $fold = $this->col(self::shade($base, -.2), 85);
        foreach ([-120, -60, 110, 160] as $x) {
            $this->line($p($x, 470)[0], $p($x, 470)[1], $p($x * 1.15, 690)[0], $p($x * 1.15, 690)[1], $fold, 5 * $sc);
        }
        // hem
        $this->poly($map([[-205, 700], [205, 700], [202, 674], [-202, 674]]), $dark);
        // pockets
        foreach ([-1, 1] as $sx) {
            $pk = $map([[$sx * 70, 505], [$sx * 168, 505], [$sx * 174, 600], [$sx * 76, 600]]);
            $this->outline($pk, $this->col(self::shade($base, -.2), 40), 3 * $sc);
        }
        // belt
        $belt = $map([[-185, 430], [185, 430], [188, 462], [-188, 462]]);
        $this->poly($belt, $dark);
        if (!$satin) {
            $this->texture($belt, self::hex(self::shade($base, -.12)), $kind);
        }
        $this->ellipse($p(36, 446)[0], $p(36, 446)[1], 46 * $sc, 40 * $sc, $darker);
        $this->poly($map([[22, 450], [44, 452], [30, 610], [6, 604]]), $dark);
        $this->poly($map([[40, 450], [58, 448], [92, 590], [70, 598]]), $dark);

        // embroidery on the chest (robe's left side, viewer's right)
        $text = (string) ($o['text'] ?? '');
        if ($text !== '') {
            $reveal = (float) ($o['reveal'] ?? 1);
            $n = (int) ceil(mb_strlen($text) * max(0, min(1, $reveal)));
            $shown = mb_substr($text, 0, $n);
            $thread = (string) ($o['thread'] ?? 'C9A14A');
            $size = (float) ($o['text_size'] ?? 34) * $sc;
            [$tx, $ty] = $p(112, 270);
            if ($shown !== '') {
                $this->text($shown, $size, $tx + 1.5 * $sc, $ty + 2 * $sc, $this->col(self::shade($thread, -.45), 60));
                $this->text($shown, $size, $tx, $ty, $this->col($thread));
            }
            if (!empty($o['subtext']) && $reveal >= 1) {
                $this->text((string) $o['subtext'], $size * .42, $tx, $ty + $size * 1.05, $this->col($thread), 'DejaVuSans.ttf');
            }
        }
    }

    // ------------------------------------------------------------------ scenes

    /** Draw a scene. $t (0–1) animates it (videos); pictures use the default. */
    public function scene(string $name, array $o = [], float $t = 1.0): self
    {
        match ($name) {
            'robe_couple' => $this->robeCouple($o, $t),
            'robe_hooded' => $this->robeSingle($o + ['hood' => true], $t),
            'robe_kids' => $this->robeSingle($o + ['hood' => true, 'ears' => true, 'kids' => true], $t),
            'robe_satin' => $this->robeSingle($o + ['satin' => true, 'bg' => ['F7EEEC', 'E9D6D2']], $t),
            'towels' => $this->towels($o, $t),
            'spa_box' => $this->spaBox($o, $t),
            'led_plaque' => $this->ledPlaque($o, $t),
            'led_moon' => $this->ledMoon($o, $t),
            'led_heart' => $this->ledHeart($o, $t),
            'led_name' => $this->ledName($o, $t),
            'led_lightbox' => $this->ledLightbox($o, $t),
            'led_crystal' => $this->ledCrystal($o, $t),
            default => throw new \InvalidArgumentException('Unknown scene ' . $name),
        };
        return $this;
    }

    private function robeSingle(array $o, float $t): void
    {
        [$a, $b] = $o['bg'] ?? ['F4EEE6', 'E3D6C4'];
        $this->studio($a, $b);
        $sc = !empty($o['kids']) ? 1.0 : 1.12;
        $top = !empty($o['kids']) ? 190 : 120;
        $this->ellipse(500, 905, 560, 46, $this->col('000000', 105));
        $this->hanger(500, $top - 110 * $sc, $sc);
        $this->robe(500, $top, $sc, $o + ['reveal' => $t]);
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge']);
        }
    }

    private function robeCouple(array $o, float $t): void
    {
        $this->studio('F3EDE4', 'DFD2BF');
        $this->rect(40, 108, 960, 120, $this->col('8F949B'));
        $this->ellipse(500, 905, 820, 50, $this->col('000000', 105));
        $c2 = (string) ($o['color2'] ?? $o['color'] ?? 'F6F3EE');
        foreach ([[285, (string) ($o['color'] ?? 'F6F3EE'), (string) ($o['text'] ?? ''), 0.0], [715, $c2, (string) ($o['text2'] ?? ''), .25]] as [$x, $c, $txt, $delay]) {
            $this->hanger($x, 95, .78);
            $this->robe($x, 190, .78, ['color' => $c, 'text' => $txt, 'thread' => $o['thread'] ?? 'C9A14A', 'subtext' => $o['subtext'] ?? '', 'reveal' => max(0, min(1, ($t - $delay) / .75)), 'waffle' => !empty($o['waffle']), 'text_size' => 40]);
        }
        $this->poly(self::heart(500, 470, 46), $this->col((string) ($o['thread'] ?? 'C9A14A'), 20));
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge']);
        }
    }

    private function towels(array $o, float $t): void
    {
        $this->studio('EEF1EF', 'D8DFDA', 760);
        $base = (string) ($o['color'] ?? 'F6F3EE');
        $thread = (string) ($o['thread'] ?? 'C9A14A');
        $this->rect(150, 760, 850, 790, $this->col('B08D62'), 6);
        $this->ellipse(500, 800, 760, 30, $this->col('000000', 100));
        foreach ([[760, 640, 0], [640, 560, 1], [535, 470, 2]] as [$bottom, $w, $i]) {
            $h = $i === 2 ? 105 : 120;
            $c = $i === 1 && !empty($o['color2']) ? (string) $o['color2'] : $base;
            $x1 = 500 - $w / 2;
            $x2 = 500 + $w / 2;
            $this->rect($x1, $bottom - $h, $x2, $bottom, $this->col(self::shade($c, -.06)), 22);
            $face = [[$x1 + 4, $bottom - $h + 4], [$x2 - 4, $bottom - $h + 4], [$x2 - 4, $bottom - 6], [$x1 + 4, $bottom - 6]];
            $this->texture($face, $c);
            $this->rect($x1, $bottom - $h * .38, $x2, $bottom - $h * .22, $this->col(self::shade($c, -.16)), 2);
            $this->line($x1 + 10, $bottom - 3, $x2 - 10, $bottom - 3, $this->col(self::shade($c, -.25), 40), 3);
        }
        $text = (string) ($o['text'] ?? '');
        $n = (int) ceil(mb_strlen($text) * max(0, min(1, $t)));
        if ($n > 0) {
            $shown = mb_substr($text, 0, $n);
            $this->text($shown, 52, 501.5, 493, $this->col(self::shade($thread, -.45), 60));
            $this->text($shown, 52, 500, 491, $this->col($thread));
        }
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge']);
        }
    }

    private function spaBox(array $o, float $t): void
    {
        $this->studio('F5EFE7', 'E2D4C2', 780);
        $thread = (string) ($o['thread'] ?? 'C9A14A');
        $this->ellipse(500, 850, 860, 60, $this->col('000000', 100));
        // box
        $this->rect(150, 430, 850, 840, $this->col('C9A27A'), 8);
        $this->rect(170, 450, 830, 820, $this->col('EAE0D1'), 6);
        // folded robe (left) + towel roll + candle
        $robe = [[200, 480], [560, 480], [560, 800], [200, 800]];
        $this->rect(200, 480, 560, 800, $this->col(self::shade((string) ($o['color'] ?? 'F6F3EE'), -.04)), 18);
        $this->texture($robe, (string) ($o['color'] ?? 'F6F3EE'));
        $this->poly([[280, 480], [480, 480], [380, 600]], $this->col(self::shade((string) ($o['color'] ?? 'F6F3EE'), -.14)));
        $text = (string) ($o['text'] ?? '');
        $n = (int) ceil(mb_strlen($text) * max(0, min(1, $t)));
        if ($n > 0) {
            $this->text(mb_substr($text, 0, $n), 44, 380, 700, $this->col($thread));
        }
        $this->rect(590, 500, 800, 610, $this->col(self::shade((string) ($o['color2'] ?? 'B5C4AE'), -.05)), 50);
        $this->texture([[600, 510], [790, 510], [790, 600], [600, 600]], (string) ($o['color2'] ?? 'B5C4AE'));
        $this->ellipse(700, 555, 70, 90, $this->col(self::shade((string) ($o['color2'] ?? 'B5C4AE'), -.2)));
        // candle
        $this->rect(620, 650, 780, 790, $this->col('F2EDE4'), 10);
        $this->rect(620, 690, 780, 740, $this->col('D7C3A1'));
        $this->line(700, 650, 700, 628, $this->col('3A3A3A'), 3);
        $this->glow(700, 600, 120, 150, 'FFC978', .55, 16);
        $this->ellipse(700, 608, 20, 40, $this->col('FFD27F'));
        // lid leaning behind
        $this->poly([[180, 430], [820, 430], [760, 170], [240, 170]], $this->col('B98F66'));
        $this->rect(380, 170, 620, 430, $this->col('E9D6B4', 30));
        $this->text((string) ($o['lid'] ?? 'Pour toi'), 46, 500, 320, $this->col('6B4A2B'));
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge']);
        }
    }

    private function ledColor(array $o, float $t): string
    {
        if (!empty($o['cycle'])) {
            $list = array_values(self::LEDS);
            $pos = $t * count($list);
            $i = (int) floor($pos) % count($list);
            return self::hex(self::mix($list[$i], $list[($i + 1) % count($list)], $pos - floor($pos)));
        }
        return (string) ($o['led'] ?? self::LEDS['warm']);
    }

    private function ledPlaque(array $o, float $t): void
    {
        $led = $this->ledColor($o, $t);
        $this->night($led);
        $pulse = !empty($o['cycle']) ? .85 + .15 * sin($t * 2 * M_PI * 2) : 1;
        $this->glow(500, 470, 760, 820, $led, .35 * $pulse, 22);
        $plate = [[290, 760], [290, 280], [320, 220], [500, 180], [680, 220], [710, 280], [710, 760]];
        $this->poly($plate, $this->col($led, 108));
        $this->outline($plate, $this->col(self::shade($led, .35), 10), 5);
        $line = $this->col(self::shade($led, .55), 0);
        $fill = $this->col($led, 90);
        $this->engravedCouple(500, 420, 110, $line, $fill);
        $this->text((string) ($o['text'] ?? 'Salma & Omar'), 44, 500, 655, $line);
        $this->text((string) ($o['subtext'] ?? '14 · 02 · 2026'), 24, 500, 705, $line, 'DejaVuSans.ttf');
        $this->woodBase(500, 760, 520, 90);
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge'], true);
        }
    }

    private function ledHeart(array $o, float $t): void
    {
        $led = $this->ledColor($o + ['led' => self::LEDS['pink']], $t);
        $this->night($led);
        $this->glow(500, 450, 820, 780, $led, .4, 22);
        $heart = self::heart(500, 440, 520);
        $this->poly($heart, $this->col($led, 105));
        $this->outline($heart, $this->col(self::shade($led, .3), 0), 6);
        $line = $this->col(self::shade($led, .6), 0);
        $this->engravedCouple(500, 400, 90, $line, $this->col($led, 92));
        $this->text((string) ($o['text'] ?? 'Pour toi, Salma'), 38, 500, 600, $line);
        $this->woodBase(500, 735, 420, 85);
        $this->text((string) ($o['subtext'] ?? 'Je t’aime'), 26, 500, 790, $this->col('F3D9B8'), 'DejaVuSans.ttf');
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge'], true);
        }
    }

    private function ledMoon(array $o, float $t): void
    {
        $this->night('FFE3B0');
        $glow = (string) ($o['led'] ?? 'FFE3B0');
        if (!empty($o['cycle'])) {
            $glow = $this->ledColor($o, $t);
        }
        $cx = 500;
        $cy = 440;
        $r = 270;
        $this->glow($cx, $cy, $r * 3.1, $r * 3.1, $glow, .4, 22);
        // sphere with soft shading
        for ($i = 0; $i < 30; $i++) {
            $f = 1 - $i / 30;
            $c = self::mix(self::hex(self::shade($glow, -.38)), self::hex(self::shade($glow, .6)), $i / 30);
            $this->ellipse($cx - $i * 2.4, $cy - $i * 2.4, $r * 2 * $f + 40 * (1 - $f), $r * 2 * $f + 40 * (1 - $f), $this->col($c));
        }
        // craters
        foreach ([[-110, -90, 70], [80, -140, 46], [120, 60, 84], [-60, 110, 52], [-160, 40, 34], [20, -20, 30], [170, -40, 28]] as [$dx, $dy, $d]) {
            $this->ellipse($cx + $dx, $cy + $dy, $d, $d * .9, $this->col(self::shade($glow, -.3), 70));
            $this->ellipse($cx + $dx + 4, $cy + $dy + 4, $d * .7, $d * .6, $this->col(self::shade($glow, .4), 95));
        }
        // the photo, printed inside the moon (silhouette)
        $this->engravedCouple($cx, $cy - 20, 82, $this->col(self::shade($glow, -.55), 30), $this->col(self::shade($glow, -.45), 70));
        $this->text((string) ($o['text'] ?? 'Notre lune · 2026'), 30, $cx, $cy + 190, $this->col(self::shade($glow, -.6), 20));
        // wooden cradle
        $this->ellipse($cx, 800, 380, 50, $this->col('000000', 70));
        $this->poly([[$cx - 150, 790], [$cx + 150, 790], [$cx + 110, 700], [$cx - 110, 700]], $this->col('7A5432'));
        $this->ellipse($cx, 700, 220, 40, $this->col('8E6440'));
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge'], true);
        }
    }

    private function ledName(array $o, float $t): void
    {
        $led = $this->ledColor($o + ['led' => self::LEDS['pink']], $t);
        $this->night($led);
        // clear acrylic board
        $this->rect(170, 230, 830, 700, $this->col('FFFFFF', 118), 26);
        $this->outline([[170, 230], [830, 230], [830, 700], [170, 700]], $this->col('FFFFFF', 100), 2);
        foreach ([[220, 280], [790, 300], [250, 650], [770, 640]] as [$x, $y]) {
            $this->ellipse($x, $y, 16, 16, $this->col('D9D9D9', 40));
        }
        $name = (string) ($o['text'] ?? 'Lina');
        $n = (int) ceil(mb_strlen($name) * max(0, min(1, $t * 1.6)));
        $shown = mb_substr($name, 0, max(1, $n));
        $size = mb_strlen($name) > 6 ? 120 : 170;
        // tube glow: wide blurred strokes then the bright tube
        for ($i = 6; $i >= 1; $i--) {
            $this->text($shown, $size, 500 + $i * .1, 540, $this->col($led, 118 - $i * 1), 'DejaVuSerif-BoldItalic.ttf');
        }
        $this->glow(500, 480, 700, 330, $led, .5, 20);
        $this->text($shown, $size, 500, 540, $this->col(self::shade($led, .55)));
        // stars
        foreach ([[300, 330, 36], [700, 360, 28], [690, 600, 22]] as [$x, $y, $s]) {
            $star = [];
            for ($i = 0; $i < 10; $i++) {
                $a = -M_PI / 2 + $i * M_PI / 5;
                $rr = $i % 2 ? $s * .42 : $s;
                $star[] = [$x + cos($a) * $rr, $y + sin($a) * $rr];
            }
            $this->glow($x, $y, $s * 4, $s * 4, $led, .35, 10);
            $this->poly($star, $this->col(self::shade($led, .55)));
        }
        $this->rect(440, 700, 560, 790, $this->col('2B2B30'), 8);
        $this->line(500, 790, 500, 830, $this->col('3A3A40'), 6);
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge'], true);
        }
    }

    private function ledLightbox(array $o, float $t): void
    {
        $led = $this->ledColor($o + ['led' => 'FFE8C2'], $t);
        $this->studio('2B2A30', '1B1A1F', 800);
        $this->glow(500, 450, 900, 800, $led, .25, 18);
        $this->ellipse(500, 845, 760, 50, $this->col('000000', 60));
        $this->rect(170, 160, 830, 830, $this->col('1A1A1C'), 18);
        $this->rect(200, 190, 800, 800, $this->col('2E2A27'), 6);
        $this->rect(220, 210, 780, 780, $this->col(self::shade($led, -.05)), 4);
        // printed photo: sunset + silhouettes
        $this->gradient(self::hex(self::mix($led, 'F28C5B', .55)), self::hex(self::mix($led, 'F7D18A', .4)), 230, 620, 230, 770);
        $this->ellipse(500, 600, 230, 230, $this->col('FFF1D0', 30));
        $this->rect(230, 600, 770, 640, $this->col('6F4F3A'));
        $sil = $this->col('3A2A22');
        $this->engravedCouple(500, 520, 60, $sil, $sil);
        $this->rect(230, 640, 770, 770, $this->col('FFFFFF', 20));
        $this->text((string) ($o['text'] ?? 'Salma & Omar'), 44, 500, 708, $this->col('3B2C22'));
        $this->text((string) ($o['subtext'] ?? 'Depuis le 14 février 2022'), 22, 500, 748, $this->col('6F5A48'), 'DejaVuSans.ttf');
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge'], true);
        }
    }

    private function ledCrystal(array $o, float $t): void
    {
        $led = $this->ledColor($o + ['led' => self::LEDS['ice']], $t);
        $this->night($led);
        $this->glow(500, 520, 700, 760, $led, .35, 20);
        // cube (front face + top + side)
        $f = [[330, 330], [640, 330], [640, 700], [330, 700]];
        $top = [[330, 330], [640, 330], [700, 280], [390, 280]];
        $side = [[640, 330], [700, 280], [700, 650], [640, 700]];
        $this->poly($side, $this->col(self::shade($led, -.2), 100));
        $this->poly($top, $this->col(self::shade($led, .3), 100));
        $this->poly($f, $this->col($led, 112));
        foreach ([$f, $top, $side] as $face) {
            $this->outline($face, $this->col('FFFFFF', 40), 3);
        }
        // 3D engraving: dotted silhouettes
        $dot = $this->col('FFFFFF', 15);
        foreach ([[440, 0], [545, -18]] as [$x, $dy]) {
            for ($a = 0; $a < 360; $a += 9) {
                $this->ellipse($x + cos(deg2rad($a)) * 38, 470 + $dy + sin(deg2rad($a)) * 46, 5, 5, $dot);
            }
            foreach (self::dome($x, 640 + $dy, 160, 90) as $i => [$px, $py]) {
                if ($i % 2 === 0) {
                    $this->ellipse($px, $py, 5, 5, $dot);
                }
            }
            for ($k = 0; $k < 60; $k++) {
                $this->ellipse($x - 30 + (($k * 37) % 60), 445 + $dy + (($k * 53) % 60), 2.4, 2.4, $this->col('FFFFFF', 70));
            }
        }
        $this->text((string) ($o['text'] ?? 'Salma & Omar'), 30, 485, 680, $this->col('FFFFFF', 20));
        // LED base
        $this->ellipse(515, 760, 520, 60, $this->col('000000', 60));
        $this->rect(290, 700, 740, 760, $this->col('1E1E22'), 8);
        $this->rect(290, 700, 740, 712, $this->col(self::shade($led, .2), 20), 4);
        if (!empty($o['badge'])) {
            $this->badge((string) $o['badge'], true);
        }
    }

    /** Small label in a corner (e.g. "Exemple de personnalisation"). */
    private function badge(string $label, bool $dark = false): void
    {
        $f = $this->font('DejaVuSans-Bold.ttf');
        if ($f === null) {
            return;
        }
        $size = 20 * $this->s;
        $box = imagettfbbox($size, 0, $f, $label);
        $w = ($box[2] - $box[0]) / $this->s;
        $this->rect(40, 40, 40 + $w + 44, 92, $this->col($dark ? 'FFFFFF' : '1F1F23', $dark ? 100 : 20), 26);
        imagettftext($this->im, $size, 0, $this->u(62), $this->u(75), $this->col($dark ? 'FFFFFF' : 'FFFFFF'), $f, $label);
    }

    // ------------------------------------------------------------------ output

    /** The picture at its final size; $zoom > 1 crops towards ($fx, $fy) (0–1). */
    public function image(float $zoom = 1.0, float $fx = .5, float $fy = .5, ?int $outW = null, ?int $outH = null): \GdImage
    {
        $outW ??= $this->size;
        $outH ??= $this->size;
        $out = imagecreatetruecolor($outW, $outH);
        $cw = $this->px / $zoom;
        $ch = $cw * $outH / $outW;
        $x = max(0, min($this->px - $cw, $fx * $this->px - $cw / 2));
        $y = max(0, min($this->px - $ch, $fy * $this->px - $ch / 2));
        imagecopyresampled($out, $this->im, 0, 0, (int) $x, (int) $y, $outW, $outH, (int) $cw, (int) $ch);
        return $out;
    }

    /** Write a caption strip at the bottom of a final image (videos). */
    public static function caption(\GdImage $img, string $text, float $opacity = 1.0): void
    {
        $f = self::fontDir() . '/DejaVuSans-Bold.ttf';
        if (!is_file($f) || $text === '' || $opacity <= 0) {
            return;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $size = $w * .032;
        $box = imagettfbbox($size, 0, $f, $text);
        $tw = $box[2] - $box[0];
        $a = (int) (127 - 70 * $opacity);
        imagefilledrectangle($img, (int) (($w - $tw) / 2 - $size), (int) ($h - $size * 3.4), (int) (($w + $tw) / 2 + $size), (int) ($h - $size * 1.4), imagecolorallocatealpha($img, 20, 20, 24, $a));
        imagettftext($img, $size, 0, (int) (($w - $tw) / 2), (int) ($h - $size * 1.95), imagecolorallocatealpha($img, 255, 255, 255, (int) (127 - 127 * $opacity)), $f, $text);
    }

    public function save(string $path, float $zoom = 1.0, float $fx = .5, float $fy = .5, int $quality = 86): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
        $img = $this->image($zoom, $fx, $fy);
        imageinterlace($img, true);
        imagejpeg($img, $path, $quality);
        imagedestroy($img);
    }
}

