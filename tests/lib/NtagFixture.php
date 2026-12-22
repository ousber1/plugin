<?php
declare(strict_types=1);

namespace Tests;

use App\Services\Nfc\NfcNdef;

/**
 * Puce NTAG21x simulée POUR LES TESTS uniquement : produit les octets qu'un vrai lecteur renverrait
 * (GET_VERSION, page 2 avec verrous, CC page 3, relecture à partir de la page 4). Le serveur les analyse
 * exactement comme ceux d'un lecteur réel. Ne remplace pas un essai sur matériel.
 */
final class NtagFixture
{
    public const VERSION = ['ntag213' => 0x0F, 'ntag215' => 0x11, 'ntag216' => 0x13];
    public const CC = ['ntag213' => 0x12, 'ntag215' => 0x3E, 'ntag216' => 0x6D];

    public static function uid(): string
    {
        return '04' . strtoupper(bin2hex(random_bytes(6)));
    }

    /** Rapport du pont après écriture + relecture. $readUrl : URL réellement relue (null = celle écrite). */
    public static function report(array $task, string $uid, string $model = 'ntag213', ?string $readUrl = null, bool $locked = false, bool $writeOk = true): array
    {
        $u = $readUrl ?? ($task['url'] ?? null);
        $bytes = $u !== null ? NfcNdef::encodeUri($u)['hex'] : '0300FE00';
        return ['programming_job_id' => $task['programming_job_id'], 'unit_id' => $task['unit_id'] ?? null, 'uid' => $uid,
            'version_hex' => sprintf('0004040201%02X%02X03', 0x00, self::VERSION[$model]),
            'lock_hex' => '8848' . ($locked ? 'FFFF' : '0000'), 'cc_hex' => sprintf('E110%02X00', self::CC[$model]),
            'write_ok' => $writeOk, 'readback_hex' => $bytes, 'duration_ms' => 420];
    }
}
