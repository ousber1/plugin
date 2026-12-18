<?php
declare(strict_types=1);

namespace App\Services\BonDesigner\Pdf;

/**
 * Mise en forme de l'arabe (formes contextuelles isolée / initiale / médiane / finale, ligatures lam-alif)
 * et ordre d'affichage bidirectionnel simplifié (arabe de droite à gauche, latin et chiffres de gauche à droite,
 * neutres résolus selon leurs voisins, parenthèses inversées en contexte arabe).
 *
 * Un élément est [code affiché, texte source] : le texte source sert à la table ToUnicode du PDF
 * (copier-coller et recherche corrects).
 */
final class TextShaper
{
    /** code → [isolée, finale, initiale, médiane] (null = forme absente) ; 2 formes = lettre qui ne lie pas à gauche */
    private const FORMS = [
        0x0621 => [0xFE80], 0x0622 => [0xFE81, 0xFE82], 0x0623 => [0xFE83, 0xFE84], 0x0624 => [0xFE85, 0xFE86],
        0x0625 => [0xFE87, 0xFE88], 0x0626 => [0xFE89, 0xFE8A, 0xFE8B, 0xFE8C], 0x0627 => [0xFE8D, 0xFE8E],
        0x0628 => [0xFE8F, 0xFE90, 0xFE91, 0xFE92], 0x0629 => [0xFE93, 0xFE94], 0x062A => [0xFE95, 0xFE96, 0xFE97, 0xFE98],
        0x062B => [0xFE99, 0xFE9A, 0xFE9B, 0xFE9C], 0x062C => [0xFE9D, 0xFE9E, 0xFE9F, 0xFEA0], 0x062D => [0xFEA1, 0xFEA2, 0xFEA3, 0xFEA4],
        0x062E => [0xFEA5, 0xFEA6, 0xFEA7, 0xFEA8], 0x062F => [0xFEA9, 0xFEAA], 0x0630 => [0xFEAB, 0xFEAC], 0x0631 => [0xFEAD, 0xFEAE],
        0x0632 => [0xFEAF, 0xFEB0], 0x0633 => [0xFEB1, 0xFEB2, 0xFEB3, 0xFEB4], 0x0634 => [0xFEB5, 0xFEB6, 0xFEB7, 0xFEB8],
        0x0635 => [0xFEB9, 0xFEBA, 0xFEBB, 0xFEBC], 0x0636 => [0xFEBD, 0xFEBE, 0xFEBF, 0xFEC0], 0x0637 => [0xFEC1, 0xFEC2, 0xFEC3, 0xFEC4],
        0x0638 => [0xFEC5, 0xFEC6, 0xFEC7, 0xFEC8], 0x0639 => [0xFEC9, 0xFECA, 0xFECB, 0xFECC], 0x063A => [0xFECD, 0xFECE, 0xFECF, 0xFED0],
        0x0641 => [0xFED1, 0xFED2, 0xFED3, 0xFED4], 0x0642 => [0xFED5, 0xFED6, 0xFED7, 0xFED8], 0x0643 => [0xFED9, 0xFEDA, 0xFEDB, 0xFEDC],
        0x0644 => [0xFEDD, 0xFEDE, 0xFEDF, 0xFEE0], 0x0645 => [0xFEE1, 0xFEE2, 0xFEE3, 0xFEE4], 0x0646 => [0xFEE5, 0xFEE6, 0xFEE7, 0xFEE8],
        0x0647 => [0xFEE9, 0xFEEA, 0xFEEB, 0xFEEC], 0x0648 => [0xFEED, 0xFEEE], 0x0649 => [0xFEEF, 0xFEF0],
        0x064A => [0xFEF1, 0xFEF2, 0xFEF3, 0xFEF4],
        // Lettres complémentaires (darija, noms étrangers)
        0x067E => [0xFB56, 0xFB57, 0xFB58, 0xFB59], 0x0686 => [0xFB7A, 0xFB7B, 0xFB7C, 0xFB7D], 0x0698 => [0xFB8A, 0xFB8B],
        0x06A4 => [0xFB6A, 0xFB6B, 0xFB6C, 0xFB6D], 0x06A9 => [0xFB8E, 0xFB8F, 0xFB90, 0xFB91], 0x06AF => [0xFB92, 0xFB93, 0xFB94, 0xFB95],
        0x06CC => [0xFBFC, 0xFBFD, 0xFBFE, 0xFBFF],
    ];
    /** lam + alif → [isolée, finale] */
    private const LAM_ALEF = [0x0622 => [0xFEF5, 0xFEF6], 0x0623 => [0xFEF7, 0xFEF8], 0x0625 => [0xFEF9, 0xFEFA], 0x0627 => [0xFEFB, 0xFEFC]];
    private const MIRROR = [0x28 => 0x29, 0x29 => 0x28, 0x5B => 0x5D, 0x5D => 0x5B, 0x7B => 0x7D, 0x7D => 0x7B, 0x3C => 0x3E, 0x3E => 0x3C, 0xAB => 0xBB, 0xBB => 0xAB];

    public static function codepoints(string $s): array
    {
        $out = [];
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            $out[] = mb_ord($ch, 'UTF-8');
        }
        return $out;
    }

    public static function isArabic(int $cp): bool
    {
        return ($cp >= 0x0600 && $cp <= 0x06FF) || ($cp >= 0x0750 && $cp <= 0x077F) || ($cp >= 0xFB50 && $cp <= 0xFDFF) || ($cp >= 0xFE70 && $cp <= 0xFEFF);
    }

    private static function isTransparent(int $cp): bool
    {
        return ($cp >= 0x064B && $cp <= 0x065F) || $cp === 0x0670;
    }

    /** Lettre arabe ou hébraïque (direction forte droite à gauche) ; les chiffres arabes sont traités en LTR. */
    private static function isStrongRtl(int $cp): bool
    {
        if ($cp >= 0x0660 && $cp <= 0x0669 || $cp >= 0x06F0 && $cp <= 0x06F9) {
            return false;
        }
        return self::isArabic($cp) || ($cp >= 0x0590 && $cp <= 0x05FF);
    }

    private static function isStrongLtr(int $cp): bool
    {
        if ($cp < 0x80) {
            return ($cp >= 0x41 && $cp <= 0x5A) || ($cp >= 0x61 && $cp <= 0x7A) || ($cp >= 0x30 && $cp <= 0x39);
        }
        if (self::isStrongRtl($cp)) {
            return false;
        }
        return ($cp >= 0xC0 && $cp <= 0x24F && $cp !== 0xD7 && $cp !== 0xF7) || ($cp >= 0x370 && $cp <= 0x52F)
            || ($cp >= 0x0660 && $cp <= 0x0669) || ($cp >= 0x06F0 && $cp <= 0x06F9) || ($cp >= 0x1E00 && $cp <= 0x1FFF);
    }

    /** Direction du paragraphe : première lettre forte (ltr par défaut). */
    public static function direction(string $text): string
    {
        foreach (self::codepoints($text) as $cp) {
            if (self::isStrongRtl($cp)) {
                return 'rtl';
            }
            if (self::isStrongLtr($cp)) {
                return 'ltr';
            }
        }
        return 'ltr';
    }

    public static function hasRtl(string $text): bool
    {
        return (bool) preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $text);
    }

    private static function type(int $cp): string
    {
        if (self::isTransparent($cp)) {
            return 'T';
        }
        if ($cp === 0x0640) {
            return 'C';
        }
        if (isset(self::FORMS[$cp])) {
            return count(self::FORMS[$cp]) === 4 ? 'D' : (count(self::FORMS[$cp]) === 2 ? 'R' : 'U');
        }
        return 'U';
    }

    /**
     * Formes contextuelles en ordre logique.
     * @return list<array{0:int,1:string}>
     */
    public static function shape(string $text): array
    {
        $cps = self::codepoints($text);
        $n = count($cps);
        $types = array_map([self::class, 'type'], $cps);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $cp = $cps[$i];
            $t = $types[$i];
            if ($t === 'U' || $t === 'T' || !isset(self::FORMS[$cp]) && $t !== 'C') {
                $out[] = [$cp, mb_chr($cp, 'UTF-8')];
                continue;
            }
            $p = $i - 1;
            while ($p >= 0 && $types[$p] === 'T') {
                $p--;
            }
            $joinPrev = $p >= 0 && ($types[$p] === 'D' || $types[$p] === 'C');
            if ($t === 'C') {
                $out[] = [$cp, mb_chr($cp, 'UTF-8')];
                continue;
            }
            // Ligature lam-alif
            if ($cp === 0x0644 && $i + 1 < $n && isset(self::LAM_ALEF[$cps[$i + 1]])) {
                $lig = self::LAM_ALEF[$cps[$i + 1]];
                $out[] = [$joinPrev ? $lig[1] : $lig[0], mb_chr($cp, 'UTF-8') . mb_chr($cps[$i + 1], 'UTF-8')];
                $i++;
                continue;
            }
            $q = $i + 1;
            while ($q < $n && $types[$q] === 'T') {
                $q++;
            }
            $joinNext = ($t === 'D') && $q < $n && in_array($types[$q], ['D', 'R', 'C'], true);
            $forms = self::FORMS[$cp];
            if ($t === 'U') {
                $f = $forms[0];
            } elseif ($joinPrev && $joinNext) {
                $f = $forms[3];
            } elseif ($joinPrev) {
                $f = $forms[1];
            } elseif ($joinNext) {
                $f = $forms[2];
            } else {
                $f = $forms[0];
            }
            $out[] = [$f, mb_chr($cp, 'UTF-8')];
        }
        return $out;
    }

    /**
     * Ordre visuel d'une ligne (après mise en forme). Niveaux : direction de base 0 (ltr) ou 1 (rtl) ;
     * arabe impair, latin / chiffres pair au-dessus du niveau de base.
     *
     * @param list<array{0:int,1:string}> $items
     * @return list<array{0:int,1:string}>
     */
    public static function visual(array $items, string $base): array
    {
        $n = count($items);
        if (!$n) {
            return [];
        }
        $rtlBase = $base === 'rtl';
        $cls = [];
        $hasRtl = false;
        foreach ($items as $k => [$cp]) {
            if (self::isStrongRtl($cp)) {
                $cls[$k] = 'R';
                $hasRtl = true;
            } elseif (self::isStrongLtr($cp)) {
                $cls[$k] = 'L';
            } else {
                $cls[$k] = 'N';
            }
        }
        if (!$hasRtl && !$rtlBase) {
            return $items;
        }
        // Neutres : direction des voisins forts s'ils concordent, sinon direction de base.
        // Exception : les signes entre deux chiffres (1,5 ; 10/12 ; 0661-00) restent dans le nombre.
        $resolved = $cls;
        for ($k = 0; $k < $n; $k++) {
            if ($cls[$k] !== 'N') {
                continue;
            }
            $a = $k - 1;
            while ($a >= 0 && $cls[$a] === 'N') {
                $a--;
            }
            $b = $k + 1;
            while ($b < $n && $cls[$b] === 'N') {
                $b++;
            }
            $left = $a >= 0 ? $cls[$a] : ($rtlBase ? 'R' : 'L');
            $right = $b < $n ? $cls[$b] : ($rtlBase ? 'R' : 'L');
            $resolved[$k] = $left === $right ? $left : ($rtlBase ? 'R' : 'L');
        }
        $levels = [];
        foreach ($resolved as $k => $c) {
            $levels[$k] = $rtlBase ? ($c === 'R' ? 1 : 2) : ($c === 'R' ? 1 : 0);
        }
        // Miroir des parenthèses en niveau impair
        foreach ($items as $k => $it) {
            if ($levels[$k] % 2 === 1 && isset(self::MIRROR[$it[0]])) {
                $items[$k][0] = self::MIRROR[$it[0]];
            }
        }
        // Règle L2 : inverse les suites de niveau >= l, du plus haut au plus bas niveau impair
        $order = range(0, $n - 1);
        $max = max($levels);
        $minOdd = $rtlBase ? 1 : 1;
        for ($l = $max; $l >= $minOdd; $l--) {
            $k = 0;
            while ($k < $n) {
                if ($levels[$order[$k]] >= $l) {
                    $s = $k;
                    while ($k < $n && $levels[$order[$k]] >= $l) {
                        $k++;
                    }
                    $seg = array_reverse(array_slice($order, $s, $k - $s));
                    array_splice($order, $s, $k - $s, $seg);
                } else {
                    $k++;
                }
            }
        }
        $out = [];
        foreach ($order as $k) {
            $out[] = $items[$k];
        }
        return $out;
    }
}
