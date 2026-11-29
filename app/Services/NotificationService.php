<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\AnalysisRepository;
use App\Security\AccessPolicy;
use App\Security\Auth;

/**
 * Notificaciones del encabezado: tareas pendientes reales del usuario,
 * calculadas a partir de los datos (no hay notificaciones ficticias).
 */
final class NotificationService
{
    private ?array $cache = null;

    public function __construct(private Database $db, private AnalysisRepository $analyses, private AccessPolicy $policy, private Auth $auth)
    {
    }

    /** @return array<int,array{icon:string,text:string,url:string,tone:string}> */
    public function forCurrentUser(): array
    {
        if ($this->cache !== null || !$this->auth->check()) {
            return $this->cache ?? [];
        }
        $scope = $this->policy->accessibleAuditIds();
        $items = [];
        $pendingAnalyses = $this->countIn("SELECT COUNT(*) FROM ai_analyses WHERE status = 'pending_review'", 'audit_id', $scope);
        if ($pendingAnalyses) {
            $items[] = ['icon' => 'sparkles', 'tone' => 'ai', 'text' => "{$pendingAnalyses} análisis de IA pendientes de revisión", 'url' => url('/ai', ['status' => 'pending_review'])];
        }
        $pendingSuggestions = $this->analyses->pendingSuggestionsTotal($scope);
        if ($pendingSuggestions) {
            $items[] = ['icon' => 'list-checks', 'tone' => 'warning', 'text' => "{$pendingSuggestions} sugerencias esperan su decisión", 'url' => url('/ai', ['status' => 'pending_review'])];
        }
        $evidence = $this->countIn("SELECT COUNT(*) FROM evidence WHERE deleted_at IS NULL AND status = 'pending_review'", 'audit_id', $scope);
        if ($evidence) {
            $items[] = ['icon' => 'file-search', 'tone' => 'warning', 'text' => "{$evidence} evidencias pendientes de validación", 'url' => url('/evidence', ['status' => 'pending_review'])];
        }
        $risks = $this->countIn("SELECT COUNT(*) FROM risks WHERE deleted_at IS NULL AND status = 'pending_review'", 'audit_id', $scope);
        if ($risks) {
            $items[] = ['icon' => 'shield-alert', 'tone' => 'warning', 'text' => "{$risks} riesgos pendientes de revisión", 'url' => url('/risks', ['status' => 'pending_review'])];
        }
        return $this->cache = $items;
    }

    private function countIn(string $sql, string $column, ?array $scope): int
    {
        if ($scope === null) {
            return (int) $this->db->scalar($sql);
        }
        if (!$scope) {
            return 0;
        }
        return (int) $this->db->scalar($sql . " AND {$column} IN (" . implode(',', array_fill(0, count($scope), '?')) . ')', $scope);
    }
}
