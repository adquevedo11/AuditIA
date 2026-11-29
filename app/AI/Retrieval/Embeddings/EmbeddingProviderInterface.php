<?php

declare(strict_types=1);

namespace App\AI\Retrieval\Embeddings;

/**
 * Contrato de generación de vectores (embeddings). La implementación incluida
 * es local y no semántica; un proveedor de embeddings semánticos (servicio
 * externo o modelo local) solo debe cumplir este contrato.
 */
interface EmbeddingProviderInterface
{
    /** Identificador del modelo de vectorización (se registra con cada vector). */
    public function model(): string;

    public function dimensions(): int;

    /** Vector L2-normalizado del texto. @return float[] */
    public function embed(string $text): array;
}
