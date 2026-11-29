<?php

declare(strict_types=1);

namespace App\Repositories;

/** Fuentes de referencia de la base de conocimiento. */
final class SourceRepository extends BaseRepository
{
    protected string $table = 'knowledge_sources';
    protected array $fillable = [
        'code', 'name', 'source_type', 'version', 'publisher', 'description', 'reference_location',
        'license_note', 'status', 'is_demo', 'created_by',
    ];

    public function allWithCounts(array $f = []): array
    {
        $clauses = [];
        $params = [];
        if (!empty($f['type'])) {
            $clauses[] = 's.source_type = ?';
            $params[] = $f['type'];
        }
        if (!empty($f['q'])) {
            $clauses[] = '(s.name LIKE ? OR s.code LIKE ?)';
            $like = $this->like((string) $f['q']);
            array_push($params, $like, $like);
        }
        return $this->db->select(
            'SELECT s.*,
                (SELECT COUNT(*) FROM criteria c WHERE c.source_id = s.id AND c.deleted_at IS NULL) AS criteria_count,
                (SELECT COUNT(*) FROM knowledge_chunks k WHERE k.source_id = s.id) AS chunks_count
             FROM knowledge_sources s' . $this->whereSql($clauses) . ' ORDER BY s.status, s.code',
            $params
        );
    }

    public function options(): array
    {
        return $this->db->select("SELECT id, code, name, version FROM knowledge_sources WHERE status = 'active' ORDER BY code");
    }

    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        return (bool) $this->db->scalar('SELECT 1 FROM knowledge_sources WHERE code = ? AND id <> ?', [$code, $exceptId ?? 0]);
    }

    public function criteriaOf(int $sourceId): array
    {
        return $this->db->select('SELECT id, code, name, criterion_type, status FROM criteria WHERE source_id = ? AND deleted_at IS NULL ORDER BY code', [$sourceId]);
    }

    public function stats(): array
    {
        return $this->db->first(
            "SELECT (SELECT COUNT(*) FROM knowledge_sources WHERE status = 'active') AS sources,
                    (SELECT COUNT(*) FROM knowledge_chunks) AS chunks,
                    (SELECT COUNT(*) FROM criteria WHERE deleted_at IS NULL) AS criteria,
                    (SELECT COUNT(*) FROM ai_analysis_references) AS references_used"
        ) ?? [];
    }
}
