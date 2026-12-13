<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

/** Numéros au format WhatsApp (international, chiffres seulement). Maroc par défaut : 06… → 2126… */
final class WaPhone
{
    public static function normalize(?string $phone): string
    {
        $d = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        } elseif (str_starts_with($d, '0') && strlen($d) === 10) {
            $d = '212' . substr($d, 1);
        }
        return strlen($d) >= 8 && strlen($d) <= 15 ? $d : '';
    }

    /** Affichage lisible : +212 6 12 34 56 78 */
    public static function format(string $waId): string
    {
        if (str_starts_with($waId, '212') && strlen($waId) === 12) {
            return '+212 ' . substr($waId, 3, 1) . ' ' . implode(' ', str_split(substr($waId, 4), 2));
        }
        return '+' . $waId;
    }

    /** Les 9 derniers chiffres (comparaison avec les numéros saisis librement dans la fiche client). */
    public static function tail(string $waId): string
    {
        return substr($waId, -9);
    }

    /** Expression SQL qui retire les séparateurs courants d'une colonne de téléphone (compatible MySQL 5.7). */
    public static function sqlDigits(string $col): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE({$col}, ''), ' ', ''), '.', ''), '-', ''), '+', ''), '(', ''), ')', '')";
    }
}
