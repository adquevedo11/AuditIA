<?php

declare(strict_types=1);

namespace App\AI\Retrieval;

use App\Core\Database;
use App\Repositories\ChunkRepository;

/**
 * Conjunto de candidatos para la recuperación, filtrado por metadatos
 * (fuentes activas, criterios vigentes): fragmentos autorizados + fichas
 * de criterios. Compartido por las estrategias léxica, vectorial e híbrida.
 */
final class KnowledgeCandidates
{
    /** @var array<int,array>|null */
    private ?array $cache = null;

    public function __construct(private ChunkRepository $chunks, private Database $db)
    {
    }

    /**
     * @return array<int,array{key:string,chunk_id:?int,source_id:?int,criterion_id:?int,label:string,version:?string,content:string,text:string,embedding:?array}>
     */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        $out = [];
        foreach ($this->chunks->candidates(null) as $k) {
            $label = trim(($k['source_code'] ?? '') . ' ' . ($k['criterion_code'] ? '· ' . $k['criterion_code'] . ' ' . $k['criterion_name'] : ($k['section'] ? '· ' . $k['section'] : '')));
            $out[] = [
                'key' => 'chunk:' . $k['id'],
                'chunk_id' => (int) $k['id'], 'source_id' => (int) $k['source_id'],
                'criterion_id' => $k['criterion_id'] !== null ? (int) $k['criterion_id'] : null,
                'label' => $label, 'version' => $k['source_version'], 'content' => $k['content'],
                'text' => $k['content'] . ' ' . $k['keywords'] . ' ' . ($k['criterion_name'] ?? ''),
                'embedding' => isset($k['embedding']) && $k['embedding'] !== null ? (json_decode((string) $k['embedding'], true) ?: null) : null,
                'embedding_model' => $k['embedding_model'] ?? null,
            ];
        }
        $criteria = $this->db->select(
            "SELECT c.id, c.code, c.name, c.description, c.category, c.version, s.id AS source_id, s.code AS source_code, s.version AS source_version
             FROM criteria c LEFT JOIN knowledge_sources s ON s.id = c.source_id
             WHERE c.deleted_at IS NULL AND c.status = 'active' AND (s.id IS NULL OR s.status = 'active') LIMIT 500"
        );
        foreach ($criteria as $c) {
            $out[] = [
                'key' => 'criterion:' . $c['id'],
                'chunk_id' => null, 'source_id' => $c['source_id'] !== null ? (int) $c['source_id'] : null,
                'criterion_id' => (int) $c['id'],
                'label' => trim(($c['source_code'] ?? 'Interno') . ' · ' . $c['code'] . ' ' . $c['name']),
                'version' => $c['source_version'] ?? $c['version'],
                'content' => $c['name'] . ($c['description'] ? '. ' . $c['description'] : ''),
                'text' => $c['name'] . ' ' . $c['name'] . ' ' . $c['description'] . ' ' . $c['category'],
                'embedding' => null,
                'embedding_model' => null,
            ];
        }
        return $this->cache = $out;
    }

    public function reset(): void
    {
        $this->cache = null;
    }
}
