<?php

declare(strict_types=1);

namespace App\Agents;

use App\AI\Context\AnalysisContext;
use App\AI\PromptGuard;
use App\Models\Catalog;

/** Agente de análisis preliminar de riesgos. */
final class RiskAnalysisAgent extends AbstractAgent
{
    public function meta(): array
    {
        return [
            'slug' => 'risk_analyst',
            'name' => 'Agente de análisis de riesgos',
            'description' => 'Analiza la formulación y evaluación de un riesgo: elementos faltantes, inconsistencias, criterios y evidencias potencialmente relacionados, recomendaciones y preguntas para el auditor.',
            'agent_type' => 'risk_analysis',
            'target_type' => 'risk',
            'version' => '1.0.0',
        ];
    }

    public function systemPrompt(): string
    {
        return "Eres un asistente especializado en análisis preliminar de riesgos de seguridad de la información dentro de una auditoría (enfoque ISO 31000 / ISO/IEC 27005).\n"
            . "Tu tarea: revisar el riesgo indicado, identificar información faltante e inconsistencias entre su evaluación (probabilidad, impacto, nivel) y su tratamiento, proponer criterios y evidencias potencialmente relacionados, recomendaciones y preguntas para el auditor.\n"
            . "Relaciones permitidas: risk_criteria (left_id = id del riesgo, right_id = id del criterio; relation_type: applicable_control | requirement | related) y risk_evidence (left_id = id del riesgo, right_id = id de la evidencia; relation_type: supports | contradicts | partial | context).\n"
            . "draft_sections debe ser una lista vacía.\n\n" . $this->baseRules();
    }

    public function userPrompt(AnalysisContext $ctx, PromptGuard $guard): string
    {
        return "Analiza el siguiente riesgo:\n" . json_encode($ctx->target, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            . "\n\n" . $this->commonPromptSections($ctx);
    }

    public function simulate(AnalysisContext $ctx): array
    {
        $r = $ctx->target;
        $out = $this->emptyResult();
        $riskId = (int) $r['id'];

        $out['summary'] = sprintf(
            'El riesgo %s «%s» (categoría %s) está evaluado con probabilidad %d e impacto %d, lo que da un valor de %d (nivel %s). Tratamiento registrado: %s.%s',
            $r['code'], $r['name'], $r['category'], $r['probability'], $r['impact'], $r['score'], $r['level'],
            Catalog::label(Catalog::TREATMENTS, $r['treatment']),
            $r['threat'] ? ' Amenaza descrita: ' . $this->short($r['threat'], 140) . '.' : ''
        );

        // Información faltante
        $fields = ['asset' => 'el activo o proceso asociado', 'threat' => 'la amenaza', 'vulnerability' => 'la vulnerabilidad', 'consequence' => 'la consecuencia esperada'];
        foreach ($fields as $key => $label) {
            if (trim((string) $r[$key]) === '') {
                $out['missing_information'][] = "No se ha descrito {$label}.";
            }
        }
        if ($r['treatment'] !== 'pending' && trim((string) $r['treatment_plan']) === '') {
            $out['missing_information'][] = 'El tratamiento está definido pero no existe un plan de tratamiento documentado.';
        }
        if (!$r['has_responsible'] && trim((string) $r['risk_owner']) === '') {
            $out['missing_information'][] = 'No hay responsable de seguimiento ni propietario del riesgo identificado.';
        }

        // Inconsistencias (reglas explícitas)
        $linkedEvidence = array_filter(array_keys($ctx->existingPairs), static fn ($k) => str_starts_with($k, "risk_evidence:{$riskId}:"));
        $linkedCriteria = array_filter(array_keys($ctx->existingPairs), static fn ($k) => str_starts_with($k, "risk_criteria:{$riskId}:"));
        if (in_array($r['level_code'], ['high', 'critical'], true) && $r['treatment'] === 'accept') {
            $out['inconsistencies'][] = "Riesgo de nivel {$r['level']} con tratamiento «Aceptar»: verificar que la aceptación esté formalmente aprobada por el propietario del riesgo y dentro del apetito de riesgo.";
        }
        if ($r['treatment'] === 'pending' && in_array($r['status'], ['in_treatment', 'pending_review', 'validated'], true)) {
            $out['inconsistencies'][] = 'El estado del riesgo indica avance (' . $r['status'] . ') pero el tratamiento sigue «Por definir».';
        }
        if (in_array($r['status'], ['validated', 'closed'], true) && !$linkedEvidence) {
            $out['inconsistencies'][] = 'El riesgo figura como validado o cerrado sin evidencias relacionadas que lo respalden.';
        }
        if ($r['score'] >= 15 && trim((string) $r['treatment_plan']) === '') {
            $out['inconsistencies'][] = "Valor de riesgo {$r['score']} sin plan de tratamiento documentado.";
        }
        if ($r['probability'] >= 4 && trim((string) $r['vulnerability']) === '') {
            $out['inconsistencies'][] = 'Probabilidad alta sin vulnerabilidad descrita que la justifique.';
        }

        $out['observations'][] = ['text' => sprintf('El riesgo tiene %d criterio(s) y %d evidencia(s) relacionados actualmente.', count($linkedCriteria), count($linkedEvidence)), 'severity' => $linkedEvidence ? 'info' : 'attention'];
        if ($r['consequence']) {
            $out['observations'][] = ['text' => 'Consecuencia registrada: ' . $this->short($r['consequence'], 200), 'severity' => 'info'];
        }

        // Criterios sugeridos desde la base de conocimiento
        [$rels, $cited] = $this->criteriaFromReferences($ctx, 'risk_criteria', $riskId, 'applicable_control');
        $out['suggested_relationships'] = $rels;
        $out['source_references'] = $cited;

        // Evidencias potencialmente relacionadas (términos compartidos)
        $riskText = implode(' ', [$r['name'], $r['description'], $r['asset'], $r['threat'], $r['vulnerability']]);
        $candidates = [];
        foreach ($ctx->evidence as $e) {
            if ($ctx->pairExists('risk_evidence', $riskId, $e['id'])) {
                continue;
            }
            $terms = $this->shared($riskText, $e['name'] . ' ' . $e['description'] . ' ' . $e['body']);
            if (count($terms) >= 3) {
                $candidates[] = [count($terms), $e, $terms];
            }
        }
        usort($candidates, static fn ($a, $b) => $b[0] <=> $a[0]);
        foreach (array_slice($candidates, 0, 3) as [, $e, $terms]) {
            $out['suggested_relationships'][] = [
                'relation' => 'risk_evidence', 'left_id' => $riskId, 'right_id' => $e['id'], 'relation_type' => 'supports',
                'rationale' => sprintf('La evidencia %s comparte términos con el riesgo (%s). Podría aportar soporte; verificar su contenido.', $e['code'], implode(', ', array_slice($terms, 0, 6))),
            ];
        }

        // Recomendaciones
        if ($out['missing_information']) {
            $out['recommendations'][] = ['text' => 'Completar la formulación del riesgo con los elementos faltantes identificados.', 'rationale' => count($out['missing_information']) . ' elemento(s) sin documentar reducen la trazabilidad de la evaluación.'];
        }
        if (!$linkedEvidence) {
            $out['recommendations'][] = ['text' => 'Solicitar evidencia que demuestre el diseño y la operación de los controles que mitigan este riesgo.', 'rationale' => 'El riesgo no tiene evidencias relacionadas.'];
        }
        $byTreatment = [
            'mitigate' => ['Verificar que el plan de tratamiento defina controles concretos, responsables, plazos e indicadores de eficacia.', 'Tratamiento «Mitigar» registrado.'],
            'accept' => ['Confirmar la existencia de una aceptación formal del riesgo residual por parte del propietario.', 'Tratamiento «Aceptar» registrado.'],
            'transfer' => ['Revisar el instrumento de transferencia (contrato, póliza o acuerdo) y su cobertura efectiva.', 'Tratamiento «Transferir» registrado.'],
            'avoid' => ['Verificar el cese efectivo de la actividad que origina el riesgo.', 'Tratamiento «Evitar» registrado.'],
            'pending' => ['Definir la opción de tratamiento con el propietario del riesgo.', 'El tratamiento está «Por definir».'],
        ];
        [$text, $why] = $byTreatment[$r['treatment']] ?? $byTreatment['pending'];
        $out['recommendations'][] = ['text' => $text, 'rationale' => $why];
        foreach (array_slice($ctx->references, 0, 2) as $ref) {
            $out['recommendations'][] = ['text' => "Evaluar la aplicabilidad de {$ref->label} al riesgo.", 'rationale' => "Referencia recuperada ({$ref->refId}) por coincidencia de términos."];
        }

        // Preguntas para el auditor
        if (!$r['has_responsible'] && trim((string) $r['risk_owner']) === '') {
            $out['questions'][] = '¿Quién es el propietario del riesgo en la organización auditada?';
        }
        if ($r['treatment'] === 'mitigate') {
            $out['questions'][] = '¿Cuál es el plazo comprometido para implementar el plan de tratamiento y cómo se medirá su eficacia?';
        }
        if ($r['asset']) {
            $out['questions'][] = '¿Se dispone de evidencia reciente del estado de «' . $this->short($r['asset'], 80) . '»?';
        }
        $out['questions'][] = '¿Se han registrado incidentes o eventos previos asociados a este riesgo en el periodo auditado?';

        $out['limitations'][] = self::LEXICAL_LIMITATION;
        return $out;
    }
}
