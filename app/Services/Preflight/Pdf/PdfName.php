<?php
declare(strict_types=1);

namespace App\Services\Preflight\Pdf;

/** Nom PDF (/Name). */
final class PdfName
{
    public function __construct(public readonly string $name)
    {
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
