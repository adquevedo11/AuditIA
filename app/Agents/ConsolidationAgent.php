<?php

declare(strict_types=1);

namespace App\Agents;

use App\AI\Context\AnalysisContext;
use App\AI\PromptGuard;
use App\Models\Catalog;
use App\Models\EvidenceStatus;
use App\Models\RiskStatus;

/**
 * Agente de consolidación: organiza la información YA REVISADA por el auditor
 * en un borrador estructurado. Nunca emite conclusiones ni certificaciones.
 */
final class ConsolidationAgent extends AbstractAgent
{
    public function meta(): array
    {
        return [
            'slug' => 'consolidation_assistant',
            'name' => 'Agente de consolidación',
            'description' => 'Organiza los resultados revisados de una auditoría (riesgos, evidencias, relaciones confirmadas y decisiones del auditor) en un borrador preliminar sujeto a revisión.',
            'agent_type' => 'consolidation',
            'target_type' => 'audit',
            'version' => '1.0.0',
        ];
    }

    public function systemPrompt(): string
    {
        return "Eres un asistente que organiza información de auditoría ya revisada por el auditor en un BORRADOR preliminar.\n"
            . "Utiliza solo relaciones confirmadas y decisiones registradas por el auditor. Estructura draft_sections con títulos claros. No formules conclusiones de cumplimiento, opiniones de auditoría ni certificaciones; señala elementos pendientes.\n"
            . "suggested_relationships debe ser una lista vacía.\n\n" . $this->baseRules();
    }

    public function userPrompt(AnalysisContext $ctx, PromptGuard $guard): string
    {
        return "Prepara un borrador de consolidación preliminar.\n\n## Estado revisado\n"
            . json_encode($ctx->extra, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n" . $this->commonPromptSections($ctx);
    }

    public function simulate(AnalysisContext $ctx): array
    {
        $out = $this->emptyResult();
        $x = $ctx->extra;
        $risks = array_values($ctx->risks);
        usort($risks, static fn ($a, $b) => $b['score'] <=> $a['score']);

        $out['summary'] = sprintf(
            'BORRADOR de consolidación preliminar de la auditoría %s «%s». Incluye %d riesgos, %d evidencias y %d relaciones confirmadas por el auditor. No constituye una conclusión de auditoría.',
            $ctx->audit['code'], $ctx->audit['name'], count($ctx->risks), count($ctx->evidence), count($x['relations_confirmed'])
        );

        $out['draft_sections'][] = [
            'title' => 'Contexto y alcance',
            'content' => trim('Organización auditada: ' . $ctx->audit['organization'] . '. Periodo: ' . $ctx->audit['start_date'] . ' a ' . $ctx->audit['end_date'] . '. '
                . ($ctx->audit['objective'] ? 'Objetivo: ' . $this->short($ctx->audit['objective'], 400) . ' ' : '')
                . ($ctx->audit['scope'] ? 'Alcance: ' . $this->short($ctx->audit['scope'], 400) : '')),
        ];

        $lines = [];
        foreach (array_slice($risks, 0, 8) as $r) {
            $lines[] = sprintf('%s %s — nivel %s (%d), estado: %s.', $r['code'], $r['name'], $r['level'], $r['score'], RiskStatus::label($r['status']));
        }
        $out['draft_sections'][] = ['title' => 'Riesgos priorizados', 'content' => $lines ? implode("\n", $lines) : 'No hay riesgos registrados.'];

        $statusLines = [];
        foreach ($x['evidence_status'] as $status => $n) {
            $statusLines[] = EvidenceStatus::label($status) . ": {$n}";
        }
        $coverage = [];
        foreach ($x['relations_confirmed'] as $rel) {
            if ($rel['rel_table'] === 'risk_evidence') {
                $coverage[] = "{$rel['left_code']} ← {$rel['right_code']} (" . Catalog::label(Catalog::RELATION_TYPES['risk_evidence'], $rel['relation_type']) . ')';
            }
        }
        $out['draft_sections'][] = [
            'title' => 'Evidencias y cobertura',
            'content' => 'Estado de las evidencias: ' . ($statusLines ? implode('; ', $statusLines) : 'sin evidencias') . ".\n"
                . ($coverage ? "Relaciones riesgo–evidencia confirmadas:\n" . implode("\n", array_slice($coverage, 0, 15)) : 'No hay relaciones riesgo–evidencia confirmadas.'),
        ];

        $accepted = array_filter($x['decided_suggestions'], static fn ($s) => $s['suggestion_type'] === 'recommendation' && in_array($s['status'], ['accepted', 'modified'], true));
        $recLines = [];
        foreach ($accepted as $s) {
            $payload = json_decode((string) ($s['modified_payload'] ?: $s['payload']), true) ?: [];
            $recLines[] = '• ' . ($payload['text'] ?? $s['title']) . ($s['status'] === 'modified' ? ' (modificada por el auditor)' : '');
        }
        $out['draft_sections'][] = [
            'title' => 'Observaciones y recomendaciones aceptadas por el auditor',
            'content' => $recLines ? implode("\n", array_slice($recLines, 0, 15)) : 'El auditor no ha aceptado recomendaciones todavía.',
        ];

        $pending = [];
        $pendingRisks = ($x['risk_status']['identified'] ?? 0) + ($x['risk_status']['in_analysis'] ?? 0) + ($x['risk_status']['pending_review'] ?? 0);
        if ($pendingRisks) {
            $pending[] = "{$pendingRisks} riesgo(s) sin validar.";
        }
        $pendingEvidence = ($x['evidence_status']['registered'] ?? 0) + ($x['evidence_status']['pending_analysis'] ?? 0) + ($x['evidence_status']['pending_review'] ?? 0) + ($x['evidence_status']['analyzed'] ?? 0);
        if ($pendingEvidence) {
            $pending[] = "{$pendingEvidence} evidencia(s) sin decisión de validación.";
        }
        if ($x['pending_suggestions']) {
            $pending[] = "{$x['pending_suggestions']} sugerencia(s) de IA pendientes de decisión.";
        }
        if ($n = (int) ($x['analysis_status']['pending_review'] ?? 0)) {
            $pending[] = "{$n} análisis de IA pendientes de revisión.";
        }
        $out['draft_sections'][] = ['title' => 'Elementos pendientes', 'content' => $pending ? implode("\n", $pending) : 'No se identifican elementos pendientes en el registro.'];

        foreach ($pending as $p) {
            $out['observations'][] = ['text' => $p, 'severity' => 'attention'];
        }
        if ($pending) {
            $out['recommendations'][] = ['text' => 'Resolver los elementos pendientes antes de preparar el informe definitivo.', 'rationale' => 'El borrador solo refleja información revisada.'];
        }
        $out['limitations'][] = 'El borrador solo organiza información registrada y decisiones del auditor; no evalúa la suficiencia ni la calidad de la evidencia.';
        return $out;
    }
}
