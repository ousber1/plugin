<?php
declare(strict_types=1);

namespace App\Services\Qr;

/** Erreurs de saisie par champ (codes traduits par t('qr.err.<code>')). */
final class QrValidationException extends \DomainException
{
    public function __construct(public readonly array $errors)
    {
        $msgs = [];
        foreach ($errors as $field => $code) {
            $msgs[] = ($field !== '_' ? t('qr.f.' . $field) . ' : ' : '') . t('qr.err.' . $code);
        }
        parent::__construct(implode(' · ', $msgs));
    }

    /** Messages traduits par champ, pour l'affichage sous chaque champ du formulaire. */
    public function messages(): array
    {
        return array_map(static fn($c) => t('qr.err.' . $c), $this->errors);
    }
}
