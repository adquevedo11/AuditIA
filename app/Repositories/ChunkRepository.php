<?php

declare(strict_types=1);

namespace App\Repositories;

/** Fragmentos autorizados para recuperación contextual (RAG). */
final class ChunkRepository extends BaseRepository
{
    protected string $table = 'knowledge_chunks';
    protected array $fillable = ['source_id', 'criterion_id', 'chunk_index', 'section', 'content', 'keywords', 'content_hash', 'token_count', 'embedding', 'embedding_model', 'created_by'];

    public function forSource(int $sourceId): array
    {
        return $this->db->select(
            'SELECT k.*, c.code AS criterion_code, c.name AS criterion_name FROM knowledge_chunks k
             LEFT JOIN criteria c ON c.id = k.criterion_id WHERE k.source_id = ? ORDER BY c.code, k.chunk_index',
            [$sourceId]
        );
    }

    public function forCriterion(int $criterionId): array
    {
        return $this->db->select('SELECT * FROM knowledge_chunks WHERE criterion_id = ? ORDER BY chunk_index', [$criterionId]);
    }

    public function hashExists(int $sourceId, string $hash): bool
    {
        return (bool) $this->db->scalar('SELECT 1 FROM knowledge_chunks WHERE source_id = ? AND content_hash = ?', [$sourceId, $hash]);
    }

    public function nextIndex(int $sourceId, ?int $criterionId): int
    {
        return (int) $this->db->scalar(
            'SELECT COALESCE(MAX(chunk_index), -1) + 1 FROM knowledge_chunks WHERE source_id = ? AND ' . ($criterionId ? 'criterion_id = ?' : 'criterion_id IS NULL'),
            $criterionId ? [$sourceId, $criterionId] : [$sourceId]
        );
    }

    /** Fragmentos sin vector o con vector de otro modelo (para reindexar). */
    public function needingEmbedding(string $model): array
    {
        return $this->db->select('SELECT id, content, keywords FROM knowledge_chunks WHERE embedding IS NULL OR embedding_model IS NULL OR embedding_model <> ?', [$model]);
    }

    public function delete(int $id): int
    {
        return $this->db->execute('DELETE FROM knowledge_chunks WHERE id = ?', [$id]);
    }

    /**
     * Candidatos para la recuperación: filtrado por metadatos (fuentes activas,
     * criterios vigentes y, opcionalmente, restringido a ciertos criterios).
     * @param int[]|null $criterionIds
     */
    public function candidates(?array $criterionIds, int $limit = 400): array
    {
        $clauses = ["s.status = 'active'", "(c.id IS NULL OR (c.deleted_at IS NULL AND c.status = 'active'))"];
        $params = [];
        if ($criterionIds !== null) {
            if (!$criterionIds) {
                return [];
            }
            $clauses[] = 'k.criterion_id IN (' . $this->placeholders($criterionIds) . ')';
            array_push($params, ...$criterionIds);
        }
        return $this->db->select(
            'SELECT k.id, k.source_id, k.criterion_id, k.section, k.content, k.keywords, k.embedding, k.embedding_model,
                    s.code AS source_code, s.name AS source_name, s.version AS source_version,
                    c.code AS criterion_code, c.name AS criterion_name
             FROM knowledge_chunks k JOIN knowledge_sources s ON s.id = k.source_id
             LEFT JOIN criteria c ON c.id = k.criterion_id' . $this->whereSql($clauses) . ' ORDER BY k.id LIMIT ' . (int) $limit,
            $params
        );
    }
}
