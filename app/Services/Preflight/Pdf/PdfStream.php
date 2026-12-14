<?php
declare(strict_types=1);

namespace App\Services\Preflight\Pdf;

/** Flux : dictionnaire + octets bruts (encore filtrés). */
final class PdfStream
{
    public ?string $decoded = null;

    public function __construct(public PdfDict $dict, public string $raw)
    {
    }
}
