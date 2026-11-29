<?php

declare(strict_types=1);

namespace App\Repositories;

final class CriterionRepository extends BaseRepository
{
    protected string $table = 'criteria';
    protected array $fillable = [
        'source_id', 'code', 'name', 'description', 'criterion_type', 'version', 'reference', 'section',
        'category', 'status', 'notes', 'is_demo', 'created_by', 'deleted_at',
    ];

    public function search(array $f, int $page, int $perPage): array
    {
        $clauses = ['c.deleted_at IS NULL'];
        $params = [];
        foreach (['type' => 'c.criterion_type', 'source_id' => 'c.source_id', 'status' => 'c.status', 'category' => 'c.category'] as $key => $col) {
            if (!empty($f[$key])) {
                $clauses[] = "{$col} = ?";
                $params[] = $f[$key];
            }
        }
        if (!empty($f['q'])) {
            $clauses[] = '(c.code LIKE ? OR c.name LIKE ? OR c.description LIKE ?)';
            $like = $this->like((string) $f['q']);
            array_push($params, $like, $like, $like);
        }
        $where = $this->whereSql($clauses);
        $select = "SELECT c.*, s.code AS source_code, s.name AS source_name,
                (SELECT COUNT(*) FROM audit_criteria ac WHERE ac.criterion_id = c.id) AS audits_count,
                (SELECT COUNT(*) FROM knowledge_chunks k WHERE k.criterion_id = c.id) AS chunks_count
            FROM criteria c LEFT JOIN knowledge_sources s ON s.id = c.source_id {$where} ORDER BY s.code, c.code";
        return $this->paginate($select, "SELECT COUNT(*) FROM criteria c {$where}", $params, $page, $perPage);
    }

    public function findWithSource(int $id): ?array
    {
        return $this->db->first(
            'SELECT c.*, s.code AS source_code, s.name AS source_name, s.version AS source_version, s.reference_location, s.license_note
             FROM criteria c LEFT JOIN knowledge_sources s ON s.id = c.source_id WHERE c.id = ? AND c.deleted_at IS NULL',
            [$id]
        );
    }

    public function activeOptions(): array
    {
        return $this->db->select(
            "SELECT c.id, c.code, c.name, s.code AS source_code FROM criteria c LEFT JOIN knowledge_sources s ON s.id = c.source_id
             WHERE c.deleted_at IS NULL AND c.status = 'active' ORDER BY s.code, c.code"
        );
    }

    /** @param int[] $ids */
    public function findMany(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        return $this->db->select(
            'SELECT c.*, s.code AS source_code, s.name AS source_name FROM criteria c LEFT JOIN knowledge_sources s ON s.id = c.source_id
             WHERE c.id IN (' . $this->placeholders($ids) . ') AND c.deleted_at IS NULL',
            array_values($ids)
        );
    }

    public function codeExists(?int $sourceId, string $code, ?int $exceptId = null): bool
    {
        return (bool) $this->db->scalar(
            'SELECT 1 FROM criteria WHERE code = ? AND id <> ? AND ' . ($sourceId ? 'source_id = ?' : 'source_id IS NULL'),
            $sourceId ? [$code, $exceptId ?? 0, $sourceId] : [$code, $exceptId ?? 0]
        );
    }

    public function categories(): array
    {
        return array_column($this->db->select('SELECT DISTINCT category FROM criteria WHERE category IS NOT NULL AND deleted_at IS NULL ORDER BY category'), 'category');
    }

    /** @param int[]|null $auditIds auditorías visibles para el usuario */
    public function auditsUsing(int $criterionId, ?array $auditIds): array
    {
        $clauses = ['ac.criterion_id = ?', 'a.deleted_at IS NULL'];
        $params = [$criterionId];
        $this->scope('a.id', $auditIds, $clauses, $params);
        return $this->db->select('SELECT a.id, a.code, a.name, a.status FROM audit_criteria ac JOIN audits a ON a.id = ac.audit_id' . $this->whereSql($clauses), $params);
    }

    public function countActive(): int
    {
        return (int) $this->db->scalar("SELECT COUNT(*) FROM criteria WHERE deleted_at IS NULL AND status = 'active'");
    }
}
