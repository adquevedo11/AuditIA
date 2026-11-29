<?php

declare(strict_types=1);

namespace App\Services\Ocr;

/** OCR no configurado: las imágenes se registran sin texto extraído (sin simulación). */
final class NullOcr implements OcrProviderInterface
{
    public function name(): string
    {
        return 'none';
    }

    public function available(): bool
    {
        return false;
    }

    public function extract(string $path): ?string
    {
        return null;
    }
}
