<?php
declare(strict_types=1);

namespace App\Services\Preflight\Pdf;

/** Chaîne PDF (littérale ou hexadécimale), octets décodés. */
final class PdfString
{
    public function __construct(public readonly string $bytes, public readonly bool $hex = false)
    {
    }

    /** Texte lisible (UTF-16BE avec BOM, sinon PDFDocEncoding ≈ Latin-1). */
    public function text(): string
    {
        $b = $this->bytes;
        if (str_starts_with($b, "\xFE\xFF")) {
            return (string) @mb_convert_encoding(substr($b, 2), 'UTF-8', 'UTF-16BE');
        }
        return mb_check_encoding($b, 'UTF-8') ? $b : (string) @mb_convert_encoding($b, 'UTF-8', 'ISO-8859-1');
    }
}
