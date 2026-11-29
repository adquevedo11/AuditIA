<?php

declare(strict_types=1);

namespace App\Agents;

use App\AI\Context\AnalysisContext;
use App\AI\PromptGuard;

/**
 * Contrato de un agente especializado. Los agentes NO tienen herramientas:
 * no ejecutan código, no acceden al sistema de archivos ni a la BD, no
 * modifican datos. Reciben un contexto autorizado y devuelven una propuesta
 * estructurada que siempre requiere revisión humana.
 */
interface AgentInterface
{
    /** @return array{slug:string,name:string,description:string,agent_type:string,target_type:string,version:string} */
    public function meta(): array;

    /** Prompt de sistema versionado con las reglas del agente. */
    public function systemPrompt(): string;

    /** Mensaje de usuario: contexto estructurado + contenido no confiable delimitado. */
    public function userPrompt(AnalysisContext $context, PromptGuard $guard): string;

    /** Esquema JSON de salida exigido al proveedor y validado por el backend. */
    public function outputSchema(): array;

    /**
     * Motor de simulación determinista (modo demostración): calcula la propuesta
     * con reglas explícitas a partir de los datos reales. No es un modelo de IA.
     */
    public function simulate(AnalysisContext $context): array;

    /** Herramientas/capacidades permitidas (documentación de seguridad). */
    public function allowedCapabilities(): array;
}
