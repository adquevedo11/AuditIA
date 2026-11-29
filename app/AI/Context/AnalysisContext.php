<?php

declare(strict_types=1);

namespace App\AI\Context;

use App\AI\Retrieval\RetrievedFragment;

/**
 * Contexto mínimo y autorizado que recibe un agente. Solo contiene la
 * información necesaria para el análisis solicitado (minimización).
 */
final class AnalysisContext
{
    public string $agentSlug = '';
    public string $targetType = '';
    public int $targetId = 0;
    public string $mode = 'demo';
    public array $audit = [];
    public array $target = [];
    /** @var array<int,array> */
    public array $risks = [];
    /** @var array<int,array> */
    public array $evidence = [];
    /** @var array<int,array> */
    public array $criteria = [];
    /** @var int[] */
    public array $auditCriterionIds = [];
    /** @var array<string,string> "tabla:izq:der" => estado */
    public array $existingPairs = [];
    /** @var RetrievedFragment[] */
    public array $references = [];
    public ?string $untrustedText = null;
    /** @var string[] */
    public array $injectionFindings = [];
    /** @var string[] notas de minimización/limitación que se trasladan al resultado */
    public array $notes = [];
    /** Datos adicionales para agentes de nivel auditoría (consolidación). */
    public array $extra = [];
    public string $retrievalStrategy = '';

    /** @return int[] */
    public function allowedIds(string $type): array
    {
        return match ($type) {
            'risk' => array_map('intval', array_keys($this->risks)),
            'evidence' => array_map('intval', array_keys($this->evidence)),
            'criterion' => array_map('intval', array_keys($this->criteria)),
            default => [],
        };
    }

    public function pairExists(string $table, int $left, int $right): bool
    {
        return isset($this->existingPairs["{$table}:{$left}:{$right}"]);
    }

    public function label(string $type, int $id): string
    {
        $item = match ($type) {
            'risk' => $this->risks[$id] ?? null,
            'evidence' => $this->evidence[$id] ?? null,
            'criterion' => $this->criteria[$id] ?? null,
            default => null,
        };
        return $item ? trim(($item['code'] ?? '') . ' ' . ($item['name'] ?? '')) : "#{$id}";
    }

    public function referenceById(string $refId): ?RetrievedFragment
    {
        foreach ($this->references as $ref) {
            if ($ref->refId === $refId) {
                return $ref;
            }
        }
        return null;
    }

    /** Instantánea minimizada para trazabilidad (sin textos completos). */
    public function snapshot(): array
    {
        return [
            'target' => ['type' => $this->targetType, 'id' => $this->targetId, 'code' => $this->target['code'] ?? null],
            'audit' => ['id' => $this->audit['id'] ?? null, 'code' => $this->audit['code'] ?? null],
            'context_items' => ['risks' => count($this->risks), 'evidence' => count($this->evidence), 'criteria' => count($this->criteria)],
            'untrusted_text_chars' => $this->untrustedText !== null ? mb_strlen($this->untrustedText) : 0,
            'injection_patterns_detected' => count($this->injectionFindings),
            'references' => array_map(static fn ($r) => $r->refId . ' ' . $r->label, $this->references),
            'retrieval_strategy' => $this->retrievalStrategy,
            'minimization_notes' => $this->notes,
        ];
    }
}
