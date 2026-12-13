<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

/** Erreur de l'API WhatsApp Cloud, avec le code Meta et l'indication « nouvel essai possible ». */
final class WaException extends \RuntimeException
{
    /** Codes Meta temporaires : limite de débit, indisponibilité, erreur générique. */
    private const RETRYABLE = ['1', '2', '4', '17', '80007', '130429', '131000', '131016', '131048', '131056', '133004'];

    public function __construct(string $message, public readonly string $metaCode = '', public readonly int $httpStatus = 0)
    {
        parent::__construct($message);
    }

    public function retryable(): bool
    {
        return $this->metaCode === 'network' || $this->httpStatus === 429 || $this->httpStatus >= 500
            || in_array($this->metaCode, self::RETRYABLE, true);
    }
}
