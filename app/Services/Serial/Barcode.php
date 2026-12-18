<?php
declare(strict_types=1);

namespace App\Services\Serial;

use App\Services\BonDesigner\Pdf\Code128;

/**
 * Codes-barres linéaires : Code 128 (jeux B et C automatiques), Code 39, EAN-13, EAN-8, UPC-A, ITF-14.
 * encode() retourne les modules (chaîne de 0 / 1, 1 = barre), les modules de garde (EAN / UPC, barres allongées),
 * le texte lisible et la zone de silence minimale (en modules). Les chiffres de contrôle GS1 sont calculés
 * ou vérifiés ; un contenu invalide lève une \DomainException explicite.
 */
final class Barcode
{
    public const TYPES = [
        'code128' => 'Code 128',
        'code39' => 'Code 39',
        'ean13' => 'EAN-13',
        'ean8' => 'EAN-8',
        'upca' => 'UPC-A',
        'itf14' => 'ITF-14',
    ];

    /** X minimal (largeur d'un module, mm) recommandé pour une lecture fiable en impression numérique. */
    public const MIN_X = ['code128' => 0.25, 'code39' => 0.25, 'ean13' => 0.264, 'ean8' => 0.264, 'upca' => 0.264, 'itf14' => 0.495];

    private const C39 = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn', '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn',
        '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw', '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn', 'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw',
        'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn', 'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn',
        'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn', 'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww',
        'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn', 'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn',
        'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw', 'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '$' => 'nwnwnwnnn', '/' => 'nwnwnnnwn', '+' => 'nwnnnwnwn',
        '%' => 'nnnwnwnwn', '*' => 'nwnnwnwnn',
    ];
    private const EAN_L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
    private const EAN_G = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];
    private const EAN_R = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];
    private const EAN_PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];
    private const ITF = ['nnwwn', 'wnnnw', 'nwnnw', 'wwnnn', 'nnwnw', 'wnwnn', 'nwwnn', 'nnnww', 'wnnwn', 'nwnwn'];

    /** Chiffre de contrôle GS1 (EAN, UPC, ITF-14) des chiffres fournis sans la clé. */
    public static function gs1Check(string $digits): int
    {
        $sum = 0;
        $len = strlen($digits);
        for ($i = 0; $i < $len; $i++) {
            $sum += (int) $digits[$len - 1 - $i] * ($i % 2 === 0 ? 3 : 1);
        }
        return (10 - $sum % 10) % 10;
    }

    /** Contenu normalisé (clé ajoutée si absente) ou exception explicite. */
    public static function normalize(string $type, string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            throw new \DomainException('Contenu du code-barres vide.');
        }
        $gs1 = ['ean13' => 13, 'ean8' => 8, 'upca' => 12, 'itf14' => 14];
        if (isset($gs1[$type])) {
            $len = $gs1[$type];
            if (!ctype_digit($text)) {
                throw new \DomainException(self::TYPES[$type] . ' : chiffres uniquement (« ' . mb_substr($text, 0, 30) . ' »).');
            }
            if (strlen($text) === $len - 1) {
                return $text . self::gs1Check($text);
            }
            if (strlen($text) !== $len) {
                throw new \DomainException(self::TYPES[$type] . ' : ' . ($len - 1) . ' ou ' . $len . ' chiffres attendus, ' . strlen($text) . ' reçus.');
            }
            if ((int) $text[$len - 1] !== self::gs1Check(substr($text, 0, -1))) {
                throw new \DomainException(self::TYPES[$type] . ' : clé de contrôle incorrecte (attendue : ' . self::gs1Check(substr($text, 0, -1)) . ').');
            }
            return $text;
        }
        if ($type === 'code39') {
            $up = strtoupper($text);
            if (preg_match('/[^0-9A-Z\-. $\/+%]/', $up)) {
                throw new \DomainException('Code 39 : caractères autorisés 0-9, A-Z, espace et - . $ / + %.');
            }
            return $up;
        }
        if ($type === 'code128') {
            if (preg_match('/[^\x20-\x7E]/', $text)) {
                throw new \DomainException('Code 128 : caractères ASCII imprimables uniquement (pas d\'accents ni d\'arabe).');
            }
            if (strlen($text) > 80) {
                throw new \DomainException('Code 128 : 80 caractères au maximum.');
            }
            return $text;
        }
        throw new \DomainException('Symbologie inconnue : ' . $type);
    }

    /**
     * @return array{modules:string, guards:array<int,bool>, text:string, quiet:int, type:string}
     */
    public static function encode(string $type, string $text): array
    {
        $v = self::normalize($type, $text);
        $guards = [];
        switch ($type) {
            case 'code128':
                $modules = self::runsToModules(self::code128($v));
                $quiet = 10;
                $human = $v;
                break;
            case 'code39':
                $m = '';
                foreach (str_split('*' . $v . '*') as $i => $ch) {
                    if ($i > 0) {
                        $m .= '0';
                    }
                    foreach (str_split(self::C39[$ch]) as $j => $e) {
                        $m .= str_repeat($j % 2 === 0 ? '1' : '0', $e === 'w' ? 3 : 1);
                    }
                }
                $modules = $m;
                $quiet = 10;
                $human = '*' . $v . '*';
                break;
            case 'ean13':
            case 'upca':
                $digits = $type === 'upca' ? '0' . $v : $v;
                $parity = self::EAN_PARITY[(int) $digits[0]];
                $m = '101';
                for ($i = 1; $i <= 6; $i++) {
                    $m .= $parity[$i - 1] === 'L' ? self::EAN_L[(int) $digits[$i]] : self::EAN_G[(int) $digits[$i]];
                }
                $m .= '01010';
                for ($i = 7; $i <= 12; $i++) {
                    $m .= self::EAN_R[(int) $digits[$i]];
                }
                $m .= '101';
                $modules = $m;
                $guards = self::guardMask(95, [[0, 3], [45, 50], [92, 95]], $type === 'upca' ? [[3, 10], [85, 92]] : []);
                $quiet = $type === 'upca' ? 9 : 11;
                $human = $type === 'upca'
                    ? $v[0] . ' ' . substr($v, 1, 5) . ' ' . substr($v, 6, 5) . ' ' . $v[11]
                    : $v[0] . ' ' . substr($v, 1, 6) . ' ' . substr($v, 7, 6);
                break;
            case 'ean8':
                $m = '101';
                for ($i = 0; $i < 4; $i++) {
                    $m .= self::EAN_L[(int) $v[$i]];
                }
                $m .= '01010';
                for ($i = 4; $i < 8; $i++) {
                    $m .= self::EAN_R[(int) $v[$i]];
                }
                $m .= '101';
                $modules = $m;
                $guards = self::guardMask(67, [[0, 3], [31, 36], [64, 67]]);
                $quiet = 7;
                $human = substr($v, 0, 4) . ' ' . substr($v, 4, 4);
                break;
            case 'itf14':
                $m = '1010';
                for ($i = 0; $i < 14; $i += 2) {
                    $a = self::ITF[(int) $v[$i]];
                    $b = self::ITF[(int) $v[$i + 1]];
                    for ($k = 0; $k < 5; $k++) {
                        $m .= str_repeat('1', $a[$k] === 'w' ? 3 : 1) . str_repeat('0', $b[$k] === 'w' ? 3 : 1);
                    }
                }
                $m .= '11101';
                $modules = $m;
                $quiet = 10;
                $human = $v[0] . ' ' . substr($v, 1, 2) . ' ' . substr($v, 3, 5) . ' ' . substr($v, 8, 5) . ' ' . $v[13];
                break;
            default:
                throw new \DomainException('Symbologie inconnue : ' . $type);
        }
        return ['modules' => $modules, 'guards' => $guards, 'text' => $human, 'quiet' => $quiet, 'type' => $type, 'value' => $v];
    }

    private static function guardMask(int $n, array $ranges, array $extra = []): array
    {
        $mask = array_fill(0, $n, false);
        foreach (array_merge($ranges, $extra) as [$a, $b]) {
            for ($i = $a; $i < $b; $i++) {
                $mask[$i] = true;
            }
        }
        return $mask;
    }

    private static function runsToModules(array $widths): string
    {
        $m = '';
        foreach ($widths as $i => $w) {
            $m .= str_repeat($i % 2 === 0 ? '1' : '0', $w);
        }
        return $m;
    }

    /** Code 128 : jeu C (paires de chiffres, plus dense) pour un contenu numérique de longueur paire, sinon jeu B. */
    private static function code128(string $v): array
    {
        if (strlen($v) >= 4 && strlen($v) % 2 === 0 && ctype_digit($v)) {
            $codes = [105];
            foreach (str_split($v, 2) as $pair) {
                $codes[] = (int) $pair;
            }
            $sum = 105;
            foreach (array_slice($codes, 1) as $i => $c) {
                $sum += $c * ($i + 1);
            }
            $codes[] = $sum % 103;
            $codes[] = 106;
            $ref = new \ReflectionClassConstant(Code128::class, 'P');
            $p = $ref->getValue();
            $out = [];
            foreach ($codes as $c) {
                foreach (str_split($p[$c]) as $w) {
                    $out[] = (int) $w;
                }
            }
            return $out;
        }
        return Code128::widths($v);
    }

    /**
     * Contrôle de qualité d'impression d'un code-barres placé dans une boîte (mm).
     * @return string[] avertissements (vides = conforme)
     */
    public static function quality(string $type, array $enc, float $wMm, float $hMm, bool $quietIncluded): array
    {
        $warn = [];
        $n = strlen($enc['modules']) + ($quietIncluded ? 2 * $enc['quiet'] : 0);
        $x = $wMm / max(1, $n);
        $min = self::MIN_X[$type] ?? 0.25;
        if ($x < $min) {
            $warn[] = sprintf('Module trop fin : %.3f mm (minimum conseillé %.3f mm). Élargissez le code-barres à %.1f mm au moins.', $x, $min, $min * $n);
        }
        $barH = $hMm;
        if (in_array($type, ['code128', 'code39'], true) && $barH < max(5.0, 0.15 * $wMm)) {
            $warn[] = sprintf('Barres trop courtes : %.1f mm (au moins %.1f mm conseillés).', $barH, max(5.0, 0.15 * $wMm));
        }
        if (in_array($type, ['ean13', 'upca'], true) && $barH < 69.24 * $x * 0.5) {
            $warn[] = sprintf('Hauteur EAN / UPC faible : %.1f mm pour un module de %.3f mm.', $barH, $x);
        }
        if (!$quietIncluded) {
            $warn[] = 'Zone de silence désactivée : laissez ' . $enc['quiet'] . ' modules vides de chaque côté.';
        }
        return $warn;
    }
}
