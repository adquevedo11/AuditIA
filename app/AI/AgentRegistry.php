<?php

declare(strict_types=1);

namespace App\AI;

use App\Agents\AgentInterface;
use App\Agents\ConsolidationAgent;
use App\Agents\CorrelationAgent;
use App\Agents\EvidenceAnalysisAgent;
use App\Agents\RiskAnalysisAgent;
use App\Core\Container;
use App\Exceptions\BusinessRuleException;
use App\Repositories\AgentRepository;

/**
 * Registro de agentes. Agregar un agente nuevo solo requiere implementar
 * AgentInterface y añadir su clase aquí: el orquestador, la interfaz y la
 * persistencia son genéricos.
 */
final class AgentRegistry
{
    private const AGENTS = [
        RiskAnalysisAgent::class,
        EvidenceAnalysisAgent::class,
        CorrelationAgent::class,
        ConsolidationAgent::class,
    ];

    /** @var array<string,AgentInterface>|null */
    private ?array $agents = null;

    public function __construct(private AgentRepository $repo)
    {
    }

    /** @return array<string,AgentInterface> */
    public function all(): array
    {
        if ($this->agents === null) {
            $this->agents = [];
            foreach (self::AGENTS as $class) {
                $agent = Container::getInstance()->get($class);
                $this->agents[$agent->meta()['slug']] = $agent;
            }
        }
        return $this->agents;
    }

    public function get(string $slug): AgentInterface
    {
        $agent = $this->all()[$slug] ?? null;
        if ($agent === null) {
            throw new BusinessRuleException('El agente solicitado no existe.');
        }
        return $agent;
    }

    /** Agente activo + su registro en BD. @return array{0:AgentInterface,1:array} */
    public function getActive(string $slug): array
    {
        $agent = $this->get($slug);
        $row = $this->repo->findBySlug($slug);
        if (!$row) {
            $this->sync();
            $row = $this->repo->findBySlug($slug);
        }
        if (!$row || $row['status'] !== 'active') {
            throw new BusinessRuleException('El agente «' . $agent->meta()['name'] . '» está desactivado por configuración.');
        }
        return [$agent, $row];
    }

    /** Sincroniza los metadatos declarados en código con la tabla ai_agents. */
    public function sync(): void
    {
        foreach ($this->all() as $agent) {
            $this->repo->upsert($agent->meta());
        }
    }

    /** Agentes aplicables a un tipo de elemento. @return AgentInterface[] */
    public function forTarget(string $targetType): array
    {
        return array_values(array_filter($this->all(), static fn ($a) => $a->meta()['target_type'] === $targetType));
    }
}
