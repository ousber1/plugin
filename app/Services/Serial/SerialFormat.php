<?php
declare(strict_types=1);

namespace App\Services\Serial;

/**
 * Mise en forme des numéros de série selon une série (motif, préfixe, suffixe, séparateur, chiffres, pas…).
 *
 * Jetons du motif :
 *   {prefix} {suffix} {sep}           textes de la série
 *   {n}                              numéro (complété de zéros selon « chiffres » si le remplissage est actif)
 *   {yyyy} {yy} {mm} {dd}            date de génération
 *   {check}                          chiffre de contrôle (Luhn) du numéro
 *   {rand}                           code aléatoire (longueur et alphabet de la série)
 *
 * Formats du numéro : numeric (1, 2, 3…), alpha (A…Z, AA, AB… : bijectif base 26), base36 (0-9A-Z).
 * Mode « random » : {n} est remplacé par un code aléatoire unique (CSPRNG) — jamais devinable ni réutilisé.
 */
final class SerialFormat
{
    public const FORMATS = ['numeric', 'alpha', 'base36'];
    public const MODES = ['sequential', 'random'];
    public const CHARSETS = [
        'numeric' => '0123456789',
        'alpha' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
        'alnum' => '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ',
        // Sans caractères ambigus (0/O, 1/I/L, 5/S, 2/Z, 8/B) : saisie manuelle fiable
        'safe' => '34679ACDEFGHJKMNPQRTUVWXY',
    ];
    public const DEFAULT_PATTERN = '{prefix}{n}{suffix}';

    /** Numéro (valeur entière) d'un élément de la série. */
    public static function value(array $s, int $index): int
    {
        return (int) $s['first'] + $index * max(1, (int) ($s['step'] ?? 1));
    }

    public static function format(array $s, int $n, ?\DateTimeInterface $date = null, ?string $random = null): string
    {
        $date ??= new \DateTimeImmutable();
        $digits = max(1, min(18, (int) ($s['digits'] ?? 6)));
        $pad = !isset($s['pad']) || (bool) $s['pad'];
        $mode = $s['mode'] ?? 'sequential';
        if ($mode === 'random') {
            $num = $random ?? self::random($s);
        } else {
            $num = match ($s['num_format'] ?? 'numeric') {
                'alpha' => self::alpha($n),
                'base36' => strtoupper(base_convert((string) $n, 10, 36)),
                default => (string) $n,
            };
            if ($pad && strlen($num) < $digits) {
                $num = str_repeat(($s['num_format'] ?? 'numeric') === 'alpha' ? 'A' : '0', $digits - strlen($num)) . $num;
            }
        }
        $pattern = trim((string) ($s['pattern'] ?? '')) ?: self::DEFAULT_PATTERN;
        if (!str_contains($pattern, '{n}') && !str_contains($pattern, '{rand}')) {
            $pattern .= '{n}';
        }
        return strtr($pattern, [
            '{prefix}' => (string) ($s['prefix'] ?? ''),
            '{suffix}' => (string) ($s['suffix'] ?? ''),
            '{sep}' => (string) ($s['separator'] ?? '-'),
            '{n}' => $num,
            '{yyyy}' => $date->format('Y'),
            '{yy}' => $date->format('y'),
            '{mm}' => $date->format('m'),
            '{dd}' => $date->format('d'),
            '{check}' => (string) self::luhn((string) $n),
            '{rand}' => $mode === 'random' ? $num : self::random($s),
        ]);
    }

    /** Code aléatoire cryptographiquement sûr. */
    public static function random(array $s): string
    {
        $alphabet = self::CHARSETS[$s['charset'] ?? 'safe'] ?? self::CHARSETS['safe'];
        $len = max(4, min(32, (int) ($s['random_length'] ?? 8)));
        $out = '';
        $max = strlen($alphabet) - 1;
        for ($i = 0; $i < $len; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }

    /** Bijectif base 26 : 1 → A, 26 → Z, 27 → AA. */
    public static function alpha(int $n): string
    {
        if ($n < 1) {
            return 'A';
        }
        $s = '';
        while ($n > 0) {
            $n--;
            $s = chr(65 + $n % 26) . $s;
            $n = intdiv($n, 26);
        }
        return $s;
    }

    /** Chiffre de contrôle de Luhn (mod 10) d'une suite de chiffres. */
    public static function luhn(string $digits): int
    {
        $digits = preg_replace('/\D/', '', $digits) ?? '';
        $sum = 0;
        $double = true;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = (int) $digits[$i];
            if ($double) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $double = !$double;
        }
        return (10 - $sum % 10) % 10;
    }

    /** Nombre de codes aléatoires possibles (pour refuser une série trop petite pour la quantité demandée). */
    public static function randomSpace(array $s): float
    {
        $alphabet = self::CHARSETS[$s['charset'] ?? 'safe'] ?? self::CHARSETS['safe'];
        return strlen($alphabet) ** max(4, min(32, (int) ($s['random_length'] ?? 8)));
    }

    /** Jeton de vérification imprévisible (base 62, ~143 bits). */
    public static function token(): string
    {
        $a = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $out = '';
        for ($i = 0; $i < 24; $i++) {
            $out .= $a[random_int(0, 61)];
        }
        return $out;
    }
}
