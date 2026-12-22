<?php
declare(strict_types=1);

namespace App\Services\Nfc;

/** Erreurs de saisie par champ (clé → message traduit). */
final class NfcValidationException extends \DomainException
{
    public function __construct(public readonly array $errors)
    {
        parent::__construct(t('nfc.err.invalid_fields', ['n' => count($errors)]));
    }
}
