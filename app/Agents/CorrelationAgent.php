<?php

declare(strict_types=1);

namespace App\Agents;

use App\AI\Context\AnalysisContext;
use App\AI\PromptGuard;

/**
 * Agente de correlación: sugiere relaciones Riesgo↔Evidencia, Riesgo↔Criterio
 * y Evidencia↔Criterio para toda la auditoría y señala brechas de cobertura.
 * Una relación sugerida NO implica cumplimiento, incumplimiento ni validación.
 */
final class CorrelationAgent extends AbstractAgent
{
    private const MAX_SUGGESTIONS = 12;

    public function meta(): array
    {
        return [
            'slug' => 'correlation_analyst',
            'name' => 'Agente de correlación',
            'description' => 'Analiza el conjunto de riesgos, evidencias y criterios de una auditoría para sugerir relaciones no registradas e identificar brechas de cobertura.',
            'agent_type' => 'correlation',
            'target_type' => 'audit',
            'version' => '1.0.0',
        ];
    }

    public function systemPrompt(): string
    {
        return "Eres un asistente que analiza relaciones entre riesgos, evidencias y criterios de una auditoría.\n"
            . "Sugiere como máximo 12 relaciones nuevas (risk_evidence, risk_criteria, evidence_criteria) que no estén ya registradas, con una justificación breve basada en el contexto, e identifica riesgos sin evidencia y evidencias sin relación.\n"
            . "Una relación sugerida no implica cumplimiento ni incumplimiento. draft_sections debe ser una lista vacía.\n\n" . $this->baseRules();
    }

    public function userPrompt(AnalysisContext $ctx, PromptGuard $guard): string
    {
        $bodies = [];
        foreach ($ctx->evidence as $e) {
            if ($e['body'] !== '') {
                $bodies[] = $guard->wrapUntrusted('Extracto de ' . $e['code'] . ' (id ' . $e['id'] . ')', $e['body']);
            }
        }
        return "Analiza las relaciones de la auditoría.\n\n" . $this->commonPromptSections($ctx)
            . ($bodies ? "\n\n## Extractos de evidencias\n" . implode("\n", $bodies) : '');
    }

    public function simulate(AnalysisContext $ctx): array
    {
        $out = $this->emptyResult();
        $candidates = [];

        foreach ($ctx->risks as $r) {
            $riskText = implode(' ', [$r['name'], $r['description'], $r['asset'], $r['threat'], $r['vulnerability']]);
            foreach ($ctx->evidence as $e) {
                if ($ctx->pairExists('risk_evidence', $r['id'], $e['id'])) {
                    continue;
                }
                $terms = $this->shared($riskText, $e['name'] . ' ' . $e['description'] . ' ' . $e['body']);
                if (count($terms) >= 3) {
                    $candidates[] = [count($terms) + 0.5, 'risk_evidence', $r['id'], $e['id'], 'supports', $terms, $r['code'], $e['code']];
                }
            }
            foreach ($ctx->criteria as $c) {
                if ($ctx->pairExists('risk_criteria', $r['id'], $c['id'])) {
                    continue;
                }
                $terms = $this->shared($riskText, $c['name'] . ' ' . $c['description']);
                if (count($terms) >= 2) {
                    $candidates[] = [count($terms), 'risk_criteria', $r['id'], $c['id'], 'applicable_control', $terms, $r['code'], $c['code']];
                }
            }
        }
        foreach ($ctx->evidence as $e) {
            foreach ($ctx->criteria as $c) {
                if ($ctx->pairExists('evidence_criteria', $e['id'], $c['id'])) {
                    continue;
                }
                $terms = $this->shared($e['name'] . ' ' . $e['description'] . ' ' . $e['body'], $c['name'] . ' ' . $c['description']);
                if (count($terms) >= 3) {
                    $candidates[] = [count($terms), 'evidence_criteria', $e['id'], $c['id'], 'related', $terms, $e['code'], $c['code']];
                }
            }
        }
        usort($candidates, static fn ($a, $b) => $b[0] <=> $a[0]);
        foreach (array_slice($candidates, 0, self::MAX_SUGGESTIONS) as [, $table, $left, $right, $type, $terms, $lc, $rc]) {
            $out['suggested_relationships'][] = [
                'relation' => $table, 'left_id' => $left, 'right_id' => $right, 'relation_type' => $type,
                'rationale' => sprintf('%s y %s comparten los términos: %s.', $lc, $rc, implode(', ', array_slice($terms, 0, 6))),
            ];
        }

        // Brechas de cobertura
        $pairs = array_keys($ctx->existingPairs);
        $risksWithoutEvidence = [];
        foreach ($ctx->risks as $r) {
            $has = array_filter($pairs, static fn ($k) => str_starts_with($k, "risk_evidence:{$r['id']}:"));
            if (!$has) {
                $risksWithoutEvidence[] = $r['code'];
            }
        }
        $orphanEvidence = [];
        foreach ($ctx->evidence as $e) {
            $has = array_filter($pairs, static fn ($k) => preg_match("/^risk_evidence:\d+:{$e['id']}$/", $k) || str_starts_with($k, "evidence_criteria:{$e['id']}:"));
            if (!$has) {
                $orphanEvidence[] = $e['code'];
            }
        }
        if ($risksWithoutEvidence) {
            $out['observations'][] = ['text' => 'Riesgos sin evidencia relacionada: ' . implode(', ', $risksWithoutEvidence) . '.', 'severity' => 'attention'];
        }
        if ($orphanEvidence) {
            $out['observations'][] = ['text' => 'Evidencias sin ninguna relación registrada: ' . implode(', ', $orphanEvidence) . '.', 'severity' => 'info'];
        }

        $out['summary'] = sprintf(
            'Se analizaron %d riesgos, %d evidencias y %d criterios de la auditoría %s. Existen %d relaciones registradas y se proponen %d relaciones nuevas para revisión del auditor.',
            count($ctx->risks), count($ctx->evidence), count($ctx->criteria), $ctx->audit['code'], count($ctx->existingPairs), count($out['suggested_relationships'])
        );
        if ($risksWithoutEvidence) {
            $out['recommendations'][] = ['text' => 'Priorizar la obtención de evidencia para los riesgos sin cobertura.', 'rationale' => count($risksWithoutEvidence) . ' riesgo(s) carecen de evidencia relacionada.'];
        }
        if (!$ctx->criteria) {
            $out['missing_information'][] = 'La auditoría no tiene criterios de referencia asociados.';
        }
        $out['questions'][] = '¿Existen evidencias pendientes de cargar que cubran los riesgos sin relación?';
        $out['limitations'][] = self::LEXICAL_LIMITATION;
        $out['limitations'][] = 'Se consideran como máximo los primeros 1.500 caracteres de cada evidencia.';
        return $out;
    }
}
