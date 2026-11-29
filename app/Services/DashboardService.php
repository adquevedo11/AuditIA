<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditStatus;
use App\Models\Catalog;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AnalysisRepository;
use App\Repositories\AuditRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\RiskRepository;
use App\Security\AccessPolicy;

/** Indicadores del dashboard, todos calculados desde la base de datos. */
final class DashboardService
{
    public function __construct(
        private AuditRepository $audits,
        private RiskRepository $risks,
        private EvidenceRepository $evidence,
        private AnalysisRepository $analyses,
        private ActivityLogRepository $logs,
        private ProgressService $progress,
        private AccessPolicy $policy
    ) {
    }

    public function data(int $viewerId): array
    {
        $scope = $this->policy->accessibleAuditIds();
        $auditStatus = $this->audits->countByStatus($scope);
        $riskStatus = $this->risks->countByStatus($scope);
        $evidenceStatus = $this->evidence->countByStatus($scope);
        $analysisStatus = $this->analyses->countByStatus($scope);
        $recent = $this->audits->recent($scope, 6);
        $progress = $this->progress->forAudits(array_column($recent, 'id'));

        $kpis = [
            'audits_total' => array_sum($auditStatus),
            'audits_active' => (int) (($auditStatus['in_progress'] ?? 0) + ($auditStatus['in_review'] ?? 0)),
            'audits_planning' => (int) ($auditStatus['planning'] ?? 0),
            'audits_completed' => (int) ($auditStatus['completed'] ?? 0),
            'risks_total' => array_sum($riskStatus),
            'risks_pending_review' => (int) ($riskStatus['pending_review'] ?? 0),
            'evidence_total' => array_sum($evidenceStatus),
            'evidence_pending_analysis' => (int) (($evidenceStatus['registered'] ?? 0) + ($evidenceStatus['pending_analysis'] ?? 0)),
            'analyses_total' => (int) (array_sum($analysisStatus) - ($analysisStatus['failed'] ?? 0)),
            'suggestions_pending' => $this->analyses->pendingSuggestionsTotal($scope),
            'analyses_pending_review' => (int) ($analysisStatus['pending_review'] ?? 0),
        ];

        $charts = [
            'audits' => array_map(static fn ($k) => ['label' => AuditStatus::label($k), 'value' => (int) ($auditStatus[$k] ?? 0)], AuditStatus::keys()),
            'risks' => array_map(static fn ($l) => ['label' => $l['label'], 'value' => (int) $l['n'], 'color' => $l['color']], $this->risks->countByLevel($scope)),
            'evidence' => array_map(
                static fn ($k, $n) => ['label' => Catalog::label(Catalog::EVIDENCE_TYPES, (string) $k), 'value' => (int) $n],
                array_keys($ec = $this->evidence->countByType($scope)), $ec
            ),
            'progress' => array_map(static fn ($a) => ['label' => $a['code'], 'value' => $progress[(int) $a['id']]['percent'] ?? 0], $recent),
            'activity' => array_map(
                static fn ($d, $n) => ['label' => date('d/m', (int) strtotime($d)), 'value' => $n],
                array_keys($daily = $this->logs->dailyCounts(14, $scope, $viewerId)), $daily
            ),
        ];

        return [
            'kpis' => $kpis,
            'charts' => $charts,
            'recent_audits' => array_map(static fn ($a) => $a + ['progress' => $progress[(int) $a['id']]['percent'] ?? 0], $recent),
            'activity' => $this->logs->recent(10, $scope, null, $viewerId),
        ];
    }
}
