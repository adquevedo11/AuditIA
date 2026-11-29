<?php

declare(strict_types=1);

namespace App\Services\Ocr;

/** Contrato de reconocimiento óptico de caracteres para evidencias en imagen. */
interface OcrProviderInterface
{
    public function name(): string;

    /** Indica si el proveedor está configurado y operativo. */
    public function available(): bool;

    /** Texto reconocido o null si no se pudo reconocer. */
    public function extract(string $path): ?string;
}
