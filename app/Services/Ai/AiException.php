<?php
declare(strict_types=1);

namespace App\Services\Ai;

/** Erreur d'un fournisseur d'IA ou de la file des tâches (message affichable, sans secret ni chemin). */
final class AiException extends \RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'provider_error', int $httpStatus = 0)
    {
        parent::__construct($message, $httpStatus);
    }
}
