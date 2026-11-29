<?php

declare(strict_types=1);

namespace App\AI\Providers;

use App\Agents\AgentInterface;
use App\AI\Context\AnalysisContext;
use App\AI\Contracts\AIProviderInterface;
use App\AI\ProviderResult;

/**
 * Proveedor del MODO DEMOSTRACIÓN. No ejecuta ningún modelo de IA: delega en
 * el motor de simulación determinista de cada agente, que calcula la propuesta
 * con reglas explícitas sobre los datos reales. Se identifica siempre como tal.
 */
final class DemoProvider implements AIProviderInterface
{
    public function name(): string
    {
        return 'demo';
    }

    public function mode(): string
    {
        return 'demo';
    }

    public function model(): ?string
    {
        return 'motor-simulacion-determinista-v1';
    }

    public function generate(AgentInterface $agent, AnalysisContext $context, string $systemPrompt, string $userPrompt): ProviderResult
    {
        return new ProviderResult($agent->simulate($context), $this->model(), null, null, 1, [
            'note' => 'Simulación determinista: no se envió información a ningún proveedor externo.',
            'prompt_chars' => mb_strlen($systemPrompt) + mb_strlen($userPrompt),
        ]);
    }
}
