<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AnalysisRepository;
use App\Repositories\AuditRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\RelationRepository;
use App\Repositories\RiskRepository;

/**
 * Vista consolidada de resultados preliminares. Separa explícitamente:
 * información registrada, análisis generados por IA, recomendaciones
 * y decisiones del auditor. No presenta sugerencias como hallazgos definitivos.
 */
final class ReportService
{
    public function __construct(
        private AuditService $audits,
        private AuditRepository $auditRepo,
        private RiskRepository $risks,
        private EvidenceRepository $evidence,
        private RelationRepository $relations,
        private AnalysisRepository $analyses,
        private ProgressService $progress,
        private RiskMatrixService $matrix,
        private AuditLogService $log
    ) {
    }

    public function build(int $auditId): array
    {
        $audit = $this->audits->getAccessible($auditId);
        $risks = $this->risks->forAudit($auditId);
        $relations = $this->relations->forAudit($auditId);
        $analyses = $this->analyses->forAudit($auditId);
        $decided = $this->analyses->decidedSuggestionsForAudit($auditId);

        $coverage = [];
        foreach ($risks as $r) {
            $coverage[(int) $r['id']] = ['risk' => $r, 'evidence' => [], 'criteria' => []];
        }
        foreach ($relations as $rel) {
            if (!in_array($rel['status'], ['accepted', 'modified', 'validated'], true) || $rel['left_type'] !== 'risk') {
                continue;
            }
            $key = $rel['right_type'] === 'evidence' ? 'evidence' : 'criteria';
            if (isset($coverage[(int) $rel['left_id']])) {
                $coverage[(int) $rel['left_id']][$key][] = $rel;
            }
        }

        $this->log->log('report.viewed', 'audit', $auditId, $auditId);
        return [
            'audit' => $audit,
            'members' => $this->auditRepo->members($auditId),
            'criteria' => $this->auditRepo->criteria($auditId),
            'progress' => $this->progress->forAudit($auditId),
            'risks' => $risks,
            'matrix' => $this->matrix->grid($this->risks->matrix(['audit_id' => $auditId], null)),
            'levels' => $this->matrix->levels(),
            'evidence' => $this->evidence->forAudit($auditId),
            'coverage' => array_values($coverage),
            'relations' => $relations,
            'analyses' => $analyses,
            'accepted_recommendations' => array_values(array_filter($decided, static fn ($s) => $s['suggestion_type'] === 'recommendation' && $s['status'] !== 'rejected')),
            'rejected_suggestions' => array_values(array_filter($decided, static fn ($s) => $s['status'] === 'rejected')),
            'pending_suggestions' => $this->analyses->pendingSuggestionsTotal(null, $auditId),
            'generated_at' => date('Y-m-d H:i:s'),
        ];
    }
}
