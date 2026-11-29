<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Cálculo del progreso de una auditoría a partir de criterios funcionales
 * explícitos (no porcentajes arbitrarios). Cada componente tiene un peso y
 * una razón de cumplimiento entre 0 y 1:
 *
 *  1. Planificación (15): objetivo, alcance y al menos un criterio de referencia.
 *  2. Evaluación de riesgos (25): avance ponderado por estado de cada riesgo.
 *  3. Revisión de evidencias (25): avance ponderado por estado de cada evidencia.
 *  4. Cobertura (20): % de riesgos con al menos una evidencia relacionada y aceptada.
 *  5. Revisión humana de IA (15): % de análisis revisados por el auditor.
 *     Si no hay análisis, el componente no aplica y los pesos se renormalizan
 *     (el uso de IA es opcional).
 */
final class ProgressService
{
    public const RISK_WEIGHTS = [
        'identified' => 0.0, 'in_analysis' => 0.25, 'in_treatment' => 0.5,
        'pending_review' => 0.75, 'validated' => 1.0, 'closed' => 1.0,
    ];

    public const EVIDENCE_WEIGHTS = [
        'registered' => 0.0, 'pending_analysis' => 0.25, 'analyzed' => 0.5,
        'pending_review' => 0.6, 'validated' => 1.0, 'rejected' => 1.0,
    ];

    public function __construct(private Database $db)
    {
    }

    /**
     * @param int[] $auditIds
     * @return array<int,array{percent:int,components:array}>
     */
    public function forAudits(array $auditIds): array
    {
        $auditIds = array_values(array_unique(array_map('intval', $auditIds)));
        if (!$auditIds) {
            return [];
        }
        $in = implode(',', array_fill(0, count($auditIds), '?'));

        $audits = $this->db->select("SELECT a.id, a.objective, a.scope, (SELECT COUNT(*) FROM audit_criteria ac WHERE ac.audit_id = a.id) AS criteria_count FROM audits a WHERE a.id IN ({$in})", $auditIds);
        $risks = $this->group("SELECT audit_id, status, COUNT(*) AS n FROM risks WHERE deleted_at IS NULL AND audit_id IN ({$in}) GROUP BY audit_id, status", $auditIds);
        $evidence = $this->group("SELECT audit_id, status, COUNT(*) AS n FROM evidence WHERE deleted_at IS NULL AND status <> 'archived' AND audit_id IN ({$in}) GROUP BY audit_id, status", $auditIds);
        $analyses = $this->group("SELECT audit_id, status, COUNT(*) AS n FROM ai_analyses WHERE status <> 'failed' AND audit_id IN ({$in}) GROUP BY audit_id, status", $auditIds);
        $covered = array_column($this->db->select(
            "SELECT r.audit_id, COUNT(DISTINCT r.id) AS n FROM risks r JOIN risk_evidence re ON re.risk_id = r.id
             WHERE r.deleted_at IS NULL AND re.status IN ('accepted','modified','validated') AND r.audit_id IN ({$in}) GROUP BY r.audit_id",
            $auditIds
        ), 'n', 'audit_id');

        $result = [];
        foreach ($audits as $a) {
            $id = (int) $a['id'];
            $result[$id] = $this->compute($a, $risks[$id] ?? [], $evidence[$id] ?? [], $analyses[$id] ?? [], (int) ($covered[$id] ?? 0));
        }
        return $result;
    }

    public function forAudit(int $auditId): array
    {
        return $this->forAudits([$auditId])[$auditId] ?? ['percent' => 0, 'components' => []];
    }

    private function compute(array $audit, array $risks, array $evidence, array $analyses, int $coveredRisks): array
    {
        $planning = (trim((string) $audit['objective']) !== '' ? 1 : 0)
            + (trim((string) $audit['scope']) !== '' ? 1 : 0)
            + ((int) $audit['criteria_count'] > 0 ? 1 : 0);

        $totalRisks = array_sum($risks);
        $totalEvidence = array_sum($evidence);
        $totalAnalyses = array_sum($analyses);

        $components = [
            [
                'key' => 'planning', 'label' => 'Planificación', 'weight' => 15,
                'ratio' => $planning / 3,
                'detail' => "{$planning} de 3 elementos (objetivo, alcance, criterios)",
                'applies' => true,
            ],
            [
                'key' => 'risks', 'label' => 'Evaluación de riesgos', 'weight' => 25,
                'ratio' => $this->weighted($risks, self::RISK_WEIGHTS),
                'detail' => $totalRisks ? (($risks['validated'] ?? 0) + ($risks['closed'] ?? 0)) . " de {$totalRisks} riesgos validados o cerrados" : 'Sin riesgos registrados',
                'applies' => true,
            ],
            [
                'key' => 'evidence', 'label' => 'Revisión de evidencias', 'weight' => 25,
                'ratio' => $this->weighted($evidence, self::EVIDENCE_WEIGHTS),
                'detail' => $totalEvidence ? (($evidence['validated'] ?? 0) + ($evidence['rejected'] ?? 0)) . " de {$totalEvidence} evidencias con decisión" : 'Sin evidencias registradas',
                'applies' => true,
            ],
            [
                'key' => 'coverage', 'label' => 'Cobertura riesgo–evidencia', 'weight' => 20,
                'ratio' => $totalRisks ? $coveredRisks / $totalRisks : 0.0,
                'detail' => $totalRisks ? "{$coveredRisks} de {$totalRisks} riesgos con evidencia aceptada" : 'Sin riesgos registrados',
                'applies' => true,
            ],
            [
                'key' => 'ai_review', 'label' => 'Revisión humana de análisis IA', 'weight' => 15,
                'ratio' => $totalAnalyses ? ($analyses['reviewed'] ?? 0) / $totalAnalyses : 0.0,
                'detail' => $totalAnalyses ? ($analyses['reviewed'] ?? 0) . " de {$totalAnalyses} análisis revisados" : 'No aplica: no se han ejecutado análisis',
                'applies' => $totalAnalyses > 0,
            ],
        ];

        $earned = 0.0;
        $possible = 0;
        foreach ($components as $c) {
            if ($c['applies']) {
                $earned += $c['weight'] * $c['ratio'];
                $possible += $c['weight'];
            }
        }
        return ['percent' => $possible ? (int) round($earned / $possible * 100) : 0, 'components' => $components];
    }

    private function weighted(array $counts, array $weights): float
    {
        $total = array_sum($counts);
        if ($total === 0) {
            return 0.0;
        }
        $sum = 0.0;
        foreach ($counts as $status => $n) {
            $sum += ($weights[$status] ?? 0) * $n;
        }
        return $sum / $total;
    }

    /** @return array<int,array<string,int>> */
    private function group(string $sql, array $params): array
    {
        $out = [];
        foreach ($this->db->select($sql, $params) as $row) {
            $out[(int) $row['audit_id']][$row['status']] = (int) $row['n'];
        }
        return $out;
    }
}
