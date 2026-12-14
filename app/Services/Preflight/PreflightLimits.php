<?php
declare(strict_types=1);

namespace App\Services\Preflight;

/** Garde-fous mémoire / taille pour l'hébergement mutualisé. */
final class PreflightLimits
{
    /** Octets encore disponibles sous memory_limit (null = illimité). */
    public static function freeMemory(): ?int
    {
        $l = trim((string) ini_get('memory_limit'));
        if ($l === '' || $l === '-1') {
            return null;
        }
        $n = (int) $l;
        $u = strtolower(substr($l, -1));
        $n *= match ($u) { 'g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10, default => 1 };
        return max(0, $n - memory_get_usage(true));
    }

    /** Une image de w×h pixels tient-elle en mémoire GD (≈ 5 octets / pixel + marge) ? */
    public static function gdFits(int $w, int $h, int $copies = 1): bool
    {
        if ($w <= 0 || $h <= 0 || $w * $h > 120_000_000) {
            return false;
        }
        $free = self::freeMemory();
        return $free === null || $w * $h * 5.2 * $copies + 8_000_000 < $free;
    }
}
