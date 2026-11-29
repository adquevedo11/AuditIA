<?php

declare(strict_types=1);

namespace App\Repositories;

final class RiskRepository extends BaseRepository
{
    protected string $table = 'risks';
    protected array $fillable = [
        'audit_id', 'code', 'name', 'description', 'category', 'asset_process', 'threat', 'vulnerability',
        'consequence', 'probability', 'impact', 'score', 'risk_level_id', 'treatment', 'treatment_plan',
        'responsible_id', 'risk_owner', 'status', 'identified_at', 'observations', 'is_demo', 'created_by', 'deleted_at',
    ];

    private const BASE_SELECT = 'SELECT r.*, l.code AS level_code, l.label AS level_label, l.color AS level_color,
            a.code AS audit_code, a.name AS audit_name, a.status AS audit_status, u.name AS responsible_name
        FROM risks r
        JOIN risk_levels l ON l.id = r.risk_level_id
        JOIN audits a ON a.id = r.audit_id
        LEFT JOIN users u ON u.id = r.responsible_id';

    private const SORTS = [
        'code' => 'r.code', 'name' => 'r.name', 'score' => 'r.score', 'status' => 'r.status',
        'audit' => 'a.code', 'identified' => 'r.identified_at', 'created' => 'r.created_at',
    ];

    /** @param int[]|null $auditIds */
    public function search(array $f, ?array $auditIds, int $page, int $perPage): array
    {
        [$where, $params] = $this->filters($f, $auditIds);
        $order = $this->orderBy($f['sort'] ?? null, $f['dir'] ?? null, self::SORTS, 'r.score');
        $count = "SELECT COUNT(*) FROM risks r JOIN audits a ON a.id = r.audit_id JOIN risk_levels l ON l.id = r.risk_level_id {$where}";
        return $this->paginate(self::BASE_SELECT . " {$where}{$order}, r.code ASC", $count, $params, $page, $perPage);
    }

    /** Datos para la matriz (agregado probabilidad x impacto). */
    public function matrix(array $f, ?array $auditIds): array
    {
        [$where, $params] = $this->filters($f, $auditIds);
        return $this->db->select(
            "SELECT r.probability, r.impact, COUNT(*) AS n, GROUP_CONCAT(r.code ORDER BY r.code SEPARATOR ', ') AS codes
             FROM risks r JOIN audits a ON a.id = r.audit_id JOIN risk_levels l ON l.id = r.risk_level_id {$where}
             GROUP BY r.probability, r.impact",
            $params
        );
    }

    private function filters(array $f, ?array $auditIds): array
    {
        $clauses = ['r.deleted_at IS NULL', 'a.deleted_at IS NULL'];
        $params = [];
        $this->scope('r.audit_id', $auditIds, $clauses, $params);
        if (!empty($f['audit_id'])) {
            $clauses[] = 'r.audit_id = ?';
            $params[] = (int) $f['audit_id'];
        }
        if (!empty($f['status'])) {
            $clauses[] = 'r.status = ?';
            $params[] = $f['status'];
        }
        if (!empty($f['level'])) {
            $clauses[] = 'l.code = ?';
            $params[] = $f['level'];
        }
        if (!empty($f['category'])) {
            $clauses[] = 'r.category = ?';
            $params[] = $f['category'];
        }
        if (!empty($f['q'])) {
            $clauses[] = '(r.name LIKE ? OR r.code LIKE ? OR r.asset_process LIKE ?)';
            $like = $this->like((string) $f['q']);
            array_push($params, $like, $like, $like);
        }
        return [$this->whereSql($clauses), $params];
    }

    public function findWithDetails(int $id): ?array
    {
        return $this->db->first(self::BASE_SELECT . ' WHERE r.id = ? AND r.deleted_at IS NULL', [$id]);
    }

    public function forAudit(int $auditId): array
    {
        return $this->db->select(self::BASE_SELECT . ' WHERE r.audit_id = ? AND r.deleted_at IS NULL ORDER BY r.score DESC, r.code', [$auditId]);
    }

    public function codeExists(int $auditId, string $code, ?int $exceptId = null): bool
    {
        return (bool) $this->db->scalar('SELECT 1 FROM risks WHERE audit_id = ? AND code = ? AND id <> ?', [$auditId, $code, $exceptId ?? 0]);
    }

    public function nextCode(int $auditId): string
    {
        $n = (int) $this->db->scalar('SELECT COUNT(*) FROM risks WHERE audit_id = ?', [$auditId]) + 1;
        do {
            $code = 'R-' . str_pad((string) $n++, 3, '0', STR_PAD_LEFT);
        } while ($this->codeExists($auditId, $code));
        return $code;
    }

    /** @param int[]|null $auditIds */
    public function countByLevel(?array $auditIds): array
    {
        $clauses = ['r.deleted_at IS NULL'];
        $params = [];
        $this->scope('r.audit_id', $auditIds, $clauses, $params);
        return $this->db->select(
            'SELECT l.code, l.label, l.color, COUNT(r.id) AS n FROM risk_levels l
             LEFT JOIN risks r ON r.risk_level_id = l.id AND ' . implode(' AND ', $clauses) . '
             GROUP BY l.id, l.code, l.label, l.color, l.sort_order ORDER BY l.sort_order',
            $params
        );
    }

    /** @param int[]|null $auditIds */
    public function countByStatus(?array $auditIds, ?int $auditId = null): array
    {
        $clauses = ['deleted_at IS NULL'];
        $params = [];
        $this->scope('audit_id', $auditIds, $clauses, $params);
        if ($auditId) {
            $clauses[] = 'audit_id = ?';
            $params[] = $auditId;
        }
        $rows = $this->db->select('SELECT status, COUNT(*) AS n FROM risks' . $this->whereSql($clauses) . ' GROUP BY status', $params);
        return array_column($rows, 'n', 'status');
    }

    /** Opciones para selectores dentro de una auditoría. */
    public function optionsForAudit(int $auditId): array
    {
        return $this->db->select('SELECT id, code, name FROM risks WHERE audit_id = ? AND deleted_at IS NULL ORDER BY code', [$auditId]);
    }
}
