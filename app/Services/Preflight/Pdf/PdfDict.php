<?php
declare(strict_types=1);

namespace App\Services\Preflight\Pdf;

/** Dictionnaire PDF ; clés sans la barre oblique. */
final class PdfDict
{
    /** @param array<string,mixed> $e */
    public function __construct(public array $e = [])
    {
    }

    public function get(string $k): mixed
    {
        return $this->e[$k] ?? null;
    }

    public function has(string $k): bool
    {
        return array_key_exists($k, $this->e);
    }

    /** Nom (sans /) d'une entrée, ou null. */
    public function name(string $k): ?string
    {
        $v = $this->e[$k] ?? null;
        return $v instanceof PdfName ? $v->name : null;
    }
}
