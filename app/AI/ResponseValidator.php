<?php

declare(strict_types=1);

namespace App\AI;

use App\AI\Context\AnalysisContext;
use App\Exceptions\AIException;
use App\Models\Catalog;
use App\Repositories\RelationRepository;

/**
 * Validación y saneamiento de la respuesta de cualquier proveedor:
 *  - Estructura y tipos conforme al esquema; límites de tamaño.
 *  - Anti-alucinación: se descartan referencias que no se recuperaron
 *    y relaciones con identificadores ajenos al contexto o ya existentes.
 *  - Se fuerza requires_human_review = true y confidence_indicator = null.
 * El contenido resultante se almacena y muestra siempre como texto plano escapado.
 */
final class ResponseValidator
{
    private const MAX_ITEMS = 20;
    private const MAX_TEXT = 1500;

    public function __construct(private PromptGuard $guard)
    {
    }

    public function validate(array $data, AnalysisContext $ctx): array
    {
        if (!isset($data['summary']) || !is_string($data['summary']) || trim($data['summary']) === '') {
            throw new AIException('La respuesta del agente no contiene un resumen válido.', 'invalid_response', true);
        }
        $dropped = ['relationships' => 0, 'references' => 0];

        $out = [
            'summary' => $this->text($data['summary'], 3000),
            'observations' => [],
            'inconsistencies' => $this->strings($data['inconsistencies'] ?? []),
            'relevant_elements' => $this->strings($data['relevant_elements'] ?? []),
            'missing_information' => $this->strings($data['missing_information'] ?? []),
            'suggested_relationships' => [],
            'recommendations' => [],
            'questions' => $this->strings($data['questions'] ?? []),
            'limitations' => $this->strings($data['limitations'] ?? []),
            'source_references' => [],
            'draft_sections' => [],
        ];

        foreach (array_slice($this->list($data['observations'] ?? []), 0, self::MAX_ITEMS) as $o) {
            if (is_array($o) && isset($o['text']) && is_string($o['text'])) {
                $sev = in_array($o['severity'] ?? '', ['info', 'attention', 'warning'], true) ? $o['severity'] : 'info';
                $out['observations'][] = ['text' => $this->text($o['text']), 'severity' => $sev];
            }
        }
        foreach (array_slice($this->list($data['recommendations'] ?? []), 0, self::MAX_ITEMS) as $r) {
            if (is_array($r) && isset($r['text']) && is_string($r['text']) && trim($r['text']) !== '') {
                $out['recommendations'][] = ['text' => $this->text($r['text']), 'rationale' => $this->text((string) ($r['rationale'] ?? ''))];
            }
        }
        foreach (array_slice($this->list($data['draft_sections'] ?? []), 0, 12) as $s) {
            if (is_array($s) && isset($s['title'], $s['content'])) {
                $out['draft_sections'][] = ['title' => $this->text((string) $s['title'], 200), 'content' => $this->text((string) $s['content'], 6000)];
            }
        }

        // Relaciones: solo IDs presentes en el contexto, tipo válido, no duplicadas ni existentes
        $seen = [];
        foreach ($this->list($data['suggested_relationships'] ?? []) as $rel) {
            $valid = is_array($rel) && isset($rel['relation'], $rel['left_id'], $rel['right_id'])
                && isset(RelationRepository::TABLES[$rel['relation']]);
            if ($valid) {
                [, $leftType, , $rightType] = RelationRepository::TABLES[$rel['relation']];
                $left = (int) $rel['left_id'];
                $right = (int) $rel['right_id'];
                $valid = in_array($left, $ctx->allowedIds($leftType), true)
                    && in_array($right, $ctx->allowedIds($rightType), true)
                    && !$ctx->pairExists($rel['relation'], $left, $right)
                    && !isset($seen["{$rel['relation']}:{$left}:{$right}"]);
                // Las relaciones del análisis deben involucrar al elemento analizado (salvo análisis de auditoría)
                if ($valid && $ctx->targetType !== 'audit') {
                    $valid = ($leftType === $ctx->targetType && $left === $ctx->targetId) || ($rightType === $ctx->targetType && $right === $ctx->targetId);
                }
            }
            if (!$valid || count($out['suggested_relationships']) >= self::MAX_ITEMS) {
                $dropped['relationships']++;
                continue;
            }
            $seen["{$rel['relation']}:{$left}:{$right}"] = true;
            $types = Catalog::RELATION_TYPES[$rel['relation']];
            $out['suggested_relationships'][] = [
                'relation' => $rel['relation'],
                'left_id' => $left,
                'right_id' => $right,
                'relation_type' => isset($types[$rel['relation_type'] ?? '']) ? $rel['relation_type'] : array_key_first($types),
                'rationale' => $this->text((string) ($rel['rationale'] ?? '')),
            ];
        }

        // Referencias: solo las efectivamente recuperadas
        foreach ($this->strings($data['source_references'] ?? []) as $refId) {
            if ($ctx->referenceById($refId) !== null) {
                $out['source_references'][] = $refId;
            } else {
                $dropped['references']++;
            }
        }
        $out['source_references'] = array_values(array_unique($out['source_references']));

        if ($dropped['references']) {
            $out['limitations'][] = "Se descartaron {$dropped['references']} referencia(s) citadas por el agente que no estaban en el contexto recuperado.";
        }
        if ($dropped['relationships']) {
            $out['limitations'][] = "Se descartaron {$dropped['relationships']} relación(es) propuestas no válidas (identificadores ajenos al contexto, duplicadas o ya existentes).";
        }
        foreach ($ctx->notes as $note) {
            if (!in_array($note, $out['limitations'], true) && !in_array($note, $out['missing_information'], true)) {
                $out['limitations'][] = $note;
            }
        }
        $out['requires_human_review'] = true;
        $out['confidence_indicator'] = null;
        $out['validation'] = $dropped;
        return $out;
    }

    private function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    private function strings(mixed $value): array
    {
        $out = [];
        foreach (array_slice($this->list($value), 0, self::MAX_ITEMS) as $item) {
            if (is_string($item) && trim($item) !== '') {
                $out[] = $this->text($item);
            }
        }
        return $out;
    }

    private function text(string $value, int $max = self::MAX_TEXT): string
    {
        return $this->guard->clean(strip_tags($value), $max);
    }
}
