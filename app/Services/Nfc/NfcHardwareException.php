<?php
declare(strict_types=1);

namespace App\Services\Nfc;

/** Erreur matérielle ou de vérification avec un code stable (journal de programmation, réponse au pont). */
final class NfcHardwareException extends \DomainException
{
    public function __construct(public readonly string $codeName, string $message)
    {
        parent::__construct($message);
    }
}
