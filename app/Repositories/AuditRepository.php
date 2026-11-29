<?php

declare(strict_types=1);

namespace App\Repositories;

final class AuditRepository extends BaseRepository
{
    protected string $table = 'audits';
    protected array $fillable = [
        'code', 'name', 'description', 'auditee_organization', 'organization_id', 'objective', 'scope', 'audit_type',
        'start_date', 'end_date', 'responsible_id', 'status', 'reference_notes', 'observations',
        'is_demo', 'created_by', 'deleted_at',
    ];

    private const SORTS = [
        'code' => 'a.code', 'name' => 'a.name', 'organization' => 'a.auditee_organization',
        'start' => 'a.start_date', 'end' => 'a.end_date', 'status' => 'a.status', 'created' => 'a.created_at',
    ];

    /** @param int[]|null $auditIds */
    public function search(array $f, ?array $auditIds, int $page, int $perPage): array
    {
        $clauses = ['a.deleted_at IS NULL'];
        $params = [];
        $this->scope('a.id', $auditIds, $clauses, $params);
        if (!empty($f['q'])) {
            $clauses[] = '(a.name LIKE ? OR a.code LIKE ? OR a.auditee_organization LIKE ?)';
            $like = $this->like((string) $f['q']);
            array_push($params, $like, $like, $like);
        }
        if (!empty($f['status'])) {
            $clauses[] = 'a.status = ?';
            $params[] = $f['status'];
        }
        if (!empty($f['organization_id'])) {
            $clauses[] = 'a.organization_id = ?';
            $params[] = (int) $f['organization_id'];
        }
        if (!empty($f['type'])) {
            $clauses[] = 'a.audit_type = ?';
            $params[] = $f['type'];
        }
        $where = $this->whereSql($clauses);
        $order = $this->orderBy($f['sort'] ?? null, $f['dir'] ?? null, self::SORTS, 'a.created_at');
        $select = "SELECT a.*, u.name AS responsible_name FROM audits a JOIN users u ON u.id = a.responsible_id {$where}{$order}";
        return $this->paginate($select, "SELECT COUNT(*) FROM audits a {$where}", $params, $page, $perPage);
    }

    public function findWithDetails(int $id): ?array
    {
        return $this->db->first(
            'SELECT a.*, u.name AS responsible_name, c.name AS creator_name
             FROM audits a JOIN users u ON u.id = a.responsible_id JOIN users c ON c.id = a.created_by
             WHERE a.id = ? AND a.deleted_at IS NULL',
            [$id]
        );
    }

    public function findActive(int $id): ?array
    {
        return $this->db->first('SELECT * FROM audits WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        return (bool) $this->db->scalar('SELECT 1 FROM audits WHERE code = ? AND id <> ?', [$code, $exceptId ?? 0]);
    }

    public function nextCode(): string
    {
        $prefix = 'AUD-' . date('Y') . '-';
        $last = $this->db->scalar('SELECT code FROM audits WHERE code LIKE ? ORDER BY code DESC LIMIT 1', [$prefix . '%']);
        $n = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;
        return $prefix . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    public function members(int $auditId): array
    {
        return $this->db->select(
            'SELECT m.user_id, m.member_role, u.name, u.job_title, r.name AS role_name
             FROM audit_members m JOIN users u ON u.id = m.user_id JOIN roles r ON r.id = u.role_id
             WHERE m.audit_id = ? ORDER BY FIELD(m.member_role, "lead","auditor","reviewer","observer"), u.name',
            [$auditId]
        );
    }

    /** @param array<int,string> $members user_id => member_role */
    public function syncMembers(int $auditId, array $members, int $addedBy): void
    {
        $this->db->execute('DELETE FROM audit_members WHERE audit_id = ?', [$auditId]);
        foreach ($members as $userId => $role) {
            $this->db->execute(
                'INSERT INTO audit_members (audit_id, user_id, member_role, added_by) VALUES (?, ?, ?, ?)',
                [$auditId, $userId, $role, $addedBy]
            );
        }
    }

    public function criteria(int $auditId): array
    {
        return $this->db->select(
            'SELECT c.*, s.name AS source_name, s.code AS source_code, ac.notes AS audit_notes, ac.added_at
             FROM audit_criteria ac JOIN criteria c ON c.id = ac.criterion_id
             LEFT JOIN knowledge_sources s ON s.id = c.source_id
             WHERE ac.audit_id = ? ORDER BY s.code, c.code',
            [$auditId]
        );
    }

    /** @return int[] */
    public function criterionIds(int $auditId): array
    {
        return array_map('intval', array_column($this->db->select('SELECT criterion_id FROM audit_criteria WHERE audit_id = ?', [$auditId]), 'criterion_id'));
    }

    public function attachCriterion(int $auditId, int $criterionId, int $userId, ?string $notes = null): bool
    {
        return $this->db->execute(
            'INSERT IGNORE INTO audit_criteria (audit_id, criterion_id, notes, added_by) VALUES (?, ?, ?, ?)',
            [$auditId, $criterionId, $notes, $userId]
        ) > 0;
    }

    public function detachCriterion(int $auditId, int $criterionId): bool
    {
        return $this->db->execute('DELETE FROM audit_criteria WHERE audit_id = ? AND criterion_id = ?', [$auditId, $criterionId]) > 0;
    }

    /** @param int[]|null $auditIds */
    public function countByStatus(?array $auditIds): array
    {
        $clauses = ['deleted_at IS NULL'];
        $params = [];
        $this->scope('id', $auditIds, $clauses, $params);
        $rows = $this->db->select('SELECT status, COUNT(*) AS n FROM audits' . $this->whereSql($clauses) . ' GROUP BY status', $params);
        return array_column($rows, 'n', 'status');
    }

    /** @param int[]|null $auditIds */
    public function recent(?array $auditIds, int $limit = 5): array
    {
        $clauses = ['a.deleted_at IS NULL'];
        $params = [];
        $this->scope('a.id', $auditIds, $clauses, $params);
        return $this->db->select(
            'SELECT a.*, u.name AS responsible_name FROM audits a JOIN users u ON u.id = a.responsible_id'
            . $this->whereSql($clauses) . ' ORDER BY a.updated_at DESC LIMIT ' . (int) $limit,
            $params
        );
    }

    /**
     * Auditorías para selectores. $writableOnly excluye finalizadas/archivadas.
     * @param int[]|null $auditIds
     */
    public function options(?array $auditIds, bool $writableOnly = true): array
    {
        $clauses = ['deleted_at IS NULL'];
        $params = [];
        if ($writableOnly) {
            $clauses[] = "status IN ('planning','in_progress','in_review')";
        }
        $this->scope('id', $auditIds, $clauses, $params);
        return $this->db->select('SELECT id, code, name, status FROM audits' . $this->whereSql($clauses) . ' ORDER BY code DESC', $params);
    }
}
