<?php

declare(strict_types=1);

namespace App\Repositories;

/** Persistencia de análisis de IA, referencias, sugerencias y decisiones. */
final class AnalysisRepository extends BaseRepository
{
    protected string $table = 'ai_analyses';
    protected array $fillable = [
        'uuid', 'audit_id', 'agent_id', 'analysis_type', 'target_type', 'target_id', 'status', 'execution_mode',
        'provider', 'model', 'agent_version', 'input_snapshot', 'result', 'error_code', 'error_message', 'attempts',
        'duration_ms', 'tokens_in', 'tokens_out', 'metadata', 'progress', 'current_step', 'parent_id', 'requested_by', 'reviewed_by',
        'reviewed_at', 'started_at', 'completed_at',
    ];

    /** Nombre legible del elemento analizado, resuelto en SQL. */
    private const TARGET_LABEL = "CASE x.target_type
            WHEN 'risk' THEN (SELECT CONCAT(r.code, ' · ', r.name) FROM risks r WHERE r.id = x.target_id)
            WHEN 'evidence' THEN (SELECT CONCAT(e.code, ' · ', e.name) FROM evidence e WHERE e.id = x.target_id)
            ELSE (SELECT CONCAT(a2.code, ' · ', a2.name) FROM audits a2 WHERE a2.id = x.target_id) END";

    public function search(array $f, ?array $auditIds, int $page, int $perPage): array
    {
        $clauses = [];
        $params = [];
        $this->scope('x.audit_id', $auditIds, $clauses, $params);
        foreach (['audit_id' => 'x.audit_id', 'status' => 'x.status', 'type' => 'x.analysis_type', 'mode' => 'x.execution_mode'] as $key => $col) {
            if (!empty($f[$key])) {
                $clauses[] = "{$col} = ?";
                $params[] = $f[$key];
            }
        }
        $where = $this->whereSql($clauses);
        $select = 'SELECT x.id, x.uuid, x.audit_id, x.analysis_type, x.target_type, x.target_id, x.status, x.execution_mode, x.provider,
                x.model, x.agent_version, x.duration_ms, x.error_message, x.created_at, x.completed_at, x.reviewed_at,
                g.name AS agent_name, a.code AS audit_code, u.name AS requested_by_name, ' . self::TARGET_LABEL . ' AS target_label,
                (SELECT COUNT(*) FROM ai_suggestions s WHERE s.analysis_id = x.id AND s.status = \'pending\') AS pending_suggestions
            FROM ai_analyses x JOIN ai_agents g ON g.id = x.agent_id JOIN audits a ON a.id = x.audit_id JOIN users u ON u.id = x.requested_by'
            . $where . ' ORDER BY x.id DESC';
        return $this->paginate($select, 'SELECT COUNT(*) FROM ai_analyses x' . $where, $params, $page, $perPage);
    }

    public function findWithDetails(int $id): ?array
    {
        return $this->db->first(
            'SELECT x.*, g.name AS agent_name, g.slug AS agent_slug, a.code AS audit_code, a.name AS audit_name, a.status AS audit_status,
                    u.name AS requested_by_name, rv.name AS reviewed_by_name, ' . self::TARGET_LABEL . ' AS target_label
             FROM ai_analyses x JOIN ai_agents g ON g.id = x.agent_id JOIN audits a ON a.id = x.audit_id
             JOIN users u ON u.id = x.requested_by LEFT JOIN users rv ON rv.id = x.reviewed_by
             WHERE x.id = ?',
            [$id]
        );
    }

    public function forTarget(string $targetType, int $targetId, int $limit = 10): array
    {
        return $this->db->select(
            'SELECT x.id, x.analysis_type, x.status, x.execution_mode, x.created_at, g.name AS agent_name,
                (SELECT COUNT(*) FROM ai_suggestions s WHERE s.analysis_id = x.id AND s.status = \'pending\') AS pending_suggestions
             FROM ai_analyses x JOIN ai_agents g ON g.id = x.agent_id
             WHERE x.target_type = ? AND x.target_id = ? ORDER BY x.id DESC LIMIT ' . (int) $limit,
            [$targetType, $targetId]
        );
    }

    public function forAudit(int $auditId): array
    {
        return $this->search(['audit_id' => $auditId], null, 1, 100)['items'];
    }

    /**
     * Reclama atómicamente un análisis pendiente para ejecutarlo.
     * Evita ejecuciones duplicadas (navegador + worker, dobles clics).
     */
    public function claim(int $id): bool
    {
        return $this->db->execute(
            "UPDATE ai_analyses SET status = 'running', started_at = ? WHERE id = ? AND status = 'pending'",
            [date('Y-m-d H:i:s'), $id]
        ) === 1;
    }

    /** Análisis pendientes desde hace más de $seconds segundos (para el worker). */
    public function pendingOlderThan(int $seconds, int $limit = 10): array
    {
        return $this->db->select(
            "SELECT id, requested_by FROM ai_analyses WHERE status = 'pending' AND created_at <= ? ORDER BY id LIMIT " . (int) $limit,
            [date('Y-m-d H:i:s', time() - $seconds)]
        );
    }

    /** Ejecuciones interrumpidas (en 'running' más de $seconds segundos). */
    public function staleRunning(int $seconds): array
    {
        return $this->db->select(
            "SELECT id, audit_id FROM ai_analyses WHERE status = 'running' AND started_at <= ?",
            [date('Y-m-d H:i:s', time() - $seconds)]
        );
    }

    public function countRecentByUser(int $userId, int $minutes): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM ai_analyses WHERE requested_by = ? AND created_at >= ?',
            [$userId, date('Y-m-d H:i:s', time() - $minutes * 60)]
        );
    }

    public function countByStatus(?array $auditIds, ?int $auditId = null): array
    {
        $clauses = [];
        $params = [];
        $this->scope('audit_id', $auditIds, $clauses, $params);
        if ($auditId) {
            $clauses[] = 'audit_id = ?';
            $params[] = $auditId;
        }
        $rows = $this->db->select('SELECT status, COUNT(*) AS n FROM ai_analyses' . $this->whereSql($clauses) . ' GROUP BY status', $params);
        return array_column($rows, 'n', 'status');
    }

    // ---------- Referencias ----------
    public function insertReference(array $ref): void
    {
        $this->db->execute(
            'INSERT INTO ai_analysis_references (analysis_id, source_id, criterion_id, chunk_id, reference_label, source_version, fragment, relevance_score, cited_by_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ref['analysis_id'], $ref['source_id'], $ref['criterion_id'], $ref['chunk_id'], $ref['reference_label'],
             $ref['source_version'], $ref['fragment'], $ref['relevance_score'], $ref['cited_by_agent'] ? 1 : 0]
        );
    }

    public function references(int $analysisId): array
    {
        return $this->db->select(
            'SELECT r.*, s.code AS source_code, s.name AS source_name, c.code AS criterion_code
             FROM ai_analysis_references r LEFT JOIN knowledge_sources s ON s.id = r.source_id LEFT JOIN criteria c ON c.id = r.criterion_id
             WHERE r.analysis_id = ? ORDER BY r.cited_by_agent DESC, r.relevance_score DESC',
            [$analysisId]
        );
    }

    // ---------- Sugerencias ----------
    public function insertSuggestion(array $s): int
    {
        $this->db->execute(
            'INSERT INTO ai_suggestions (analysis_id, suggestion_type, title, detail, payload) VALUES (?, ?, ?, ?, ?)',
            [$s['analysis_id'], $s['suggestion_type'], $s['title'], $s['detail'], $s['payload']]
        );
        return $this->db->lastInsertId();
    }

    public function suggestions(int $analysisId): array
    {
        return $this->db->select(
            'SELECT s.*, u.name AS decided_by_name FROM ai_suggestions s LEFT JOIN users u ON u.id = s.decided_by
             WHERE s.analysis_id = ? ORDER BY FIELD(s.suggestion_type, \'relationship\',\'criterion\',\'risk\',\'recommendation\',\'question\'), s.id',
            [$analysisId]
        );
    }

    public function findSuggestion(int $id): ?array
    {
        return $this->db->first(
            'SELECT s.*, x.audit_id, x.status AS analysis_status, x.target_type, x.target_id FROM ai_suggestions s
             JOIN ai_analyses x ON x.id = s.analysis_id WHERE s.id = ?',
            [$id]
        );
    }

    public function updateSuggestion(int $id, array $data): void
    {
        $this->db->execute(
            'UPDATE ai_suggestions SET status = ?, auditor_note = ?, modified_payload = ?, decided_by = ?, decided_at = ? WHERE id = ? AND status = \'pending\'',
            [$data['status'], $data['auditor_note'], $data['modified_payload'], $data['decided_by'], $data['decided_at'], $id]
        );
    }

    public function pendingSuggestionCount(int $analysisId): int
    {
        return (int) $this->db->scalar("SELECT COUNT(*) FROM ai_suggestions WHERE analysis_id = ? AND status = 'pending'", [$analysisId]);
    }

    public function pendingSuggestionsTotal(?array $auditIds, ?int $auditId = null): int
    {
        $clauses = ["s.status = 'pending'"];
        $params = [];
        $this->scope('x.audit_id', $auditIds, $clauses, $params);
        if ($auditId) {
            $clauses[] = 'x.audit_id = ?';
            $params[] = $auditId;
        }
        return (int) $this->db->scalar('SELECT COUNT(*) FROM ai_suggestions s JOIN ai_analyses x ON x.id = s.analysis_id' . $this->whereSql($clauses), $params);
    }

    public function suggestionStats(int $auditId): array
    {
        $rows = $this->db->select(
            'SELECT s.status, COUNT(*) AS n FROM ai_suggestions s JOIN ai_analyses x ON x.id = s.analysis_id WHERE x.audit_id = ? GROUP BY s.status',
            [$auditId]
        );
        return array_column($rows, 'n', 'status');
    }

    public function decidedSuggestionsForAudit(int $auditId): array
    {
        return $this->db->select(
            "SELECT s.*, x.analysis_type, x.target_type, x.target_id, x.execution_mode, u.name AS decided_by_name
             FROM ai_suggestions s JOIN ai_analyses x ON x.id = s.analysis_id LEFT JOIN users u ON u.id = s.decided_by
             WHERE x.audit_id = ? AND s.status <> 'pending' ORDER BY s.decided_at DESC",
            [$auditId]
        );
    }

    // ---------- Revisiones ----------
    public function insertReview(array $r): void
    {
        $this->db->execute(
            'INSERT INTO ai_reviews (analysis_id, suggestion_id, user_id, action, element_label, previous_state, new_state, comment)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$r['analysis_id'], $r['suggestion_id'] ?? null, $r['user_id'], $r['action'], $r['element_label'] ?? null,
             $r['previous_state'] ?? null, $r['new_state'] ?? null, $r['comment'] ?? null]
        );
    }

    public function reviews(int $analysisId): array
    {
        return $this->db->select(
            'SELECT r.*, u.name AS user_name FROM ai_reviews r JOIN users u ON u.id = r.user_id WHERE r.analysis_id = ? ORDER BY r.id DESC',
            [$analysisId]
        );
    }
}
