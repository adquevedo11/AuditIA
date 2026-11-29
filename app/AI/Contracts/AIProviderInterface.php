<?php

declare(strict_types=1);

namespace App\AI\Contracts;

use App\Agents\AgentInterface;
use App\AI\Context\AnalysisContext;
use App\AI\ProviderResult;

/**
 * Contrato de proveedor de IA. Los módulos funcionales nunca dependen de un
 * proveedor concreto: el orquestador obtiene la implementación de ProviderFactory.
 */
interface AIProviderInterface
{
    /** Identificador del proveedor (demo, anthropic...). */
    public function name(): string;

    /** 'demo' (simulación, sin modelo) o 'live' (modelo real). */
    public function mode(): string;

    public function model(): ?string;

    /**
     * Genera una propuesta estructurada. Lanza AIException ante errores.
     */
    public function generate(AgentInterface $agent, AnalysisContext $context, string $systemPrompt, string $userPrompt): ProviderResult;
}
