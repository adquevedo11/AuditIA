<?php

declare(strict_types=1);

namespace App\AI\Retrieval;

/**
 * Contrato de recuperación contextual (RAG). La implementación de la fase 1
 * es léxica; una futura implementación vectorial/híbrida solo debe cumplir
 * este contrato sin cambiar el orquestador ni los agentes.
 */
interface RetrieverInterface
{
    /**
     * @param string $query texto de consulta construido a partir del elemento analizado
     * @param array{boost_criteria?:int[],limit?:int} $options
     * @return RetrievedFragment[] ordenados por relevancia descendente
     */
    public function retrieve(string $query, array $options = []): array;

    /** Identificador de la estrategia (se registra en la trazabilidad del análisis). */
    public function strategy(): string;
}
