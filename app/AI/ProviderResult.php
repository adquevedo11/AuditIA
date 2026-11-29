<?php

declare(strict_types=1);

namespace App\AI;

/** Resultado bruto de un proveedor, antes de la validación del backend. */
final class ProviderResult
{
    public function __construct(
        public array $data,
        public ?string $model = null,
        public ?int $tokensIn = null,
        public ?int $tokensOut = null,
        public int $attempts = 1,
        public array $meta = []
    ) {
    }
}
