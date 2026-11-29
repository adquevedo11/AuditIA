<?php

declare(strict_types=1);

namespace App\AI\Retrieval;

/**
 * Base de las estrategias de recuperación: cada una produce un ranking de
 * candidatos (rank) y esta clase lo convierte en referencias trazables,
 * diversificadas (un fragmento por criterio) y numeradas REF-n.
 */
abstract class AbstractRetriever implements RetrieverInterface
{
    public function __construct(protected KnowledgeCandidates $candidates)
    {
    }

    /**
     * Ranking ordenado por relevancia descendente.
     * @return array<int,array{c:array,score:float,matched:string[],details:array}>
     */
    abstract public function rank(string $query, array $options = []): array;

    public function retrieve(string $query, array $options = []): array
    {
        return $this->finalize($this->rank($query, $options), (int) ($options['limit'] ?? 6));
    }

    /** @return RetrievedFragment[] */
    protected function finalize(array $ranked, int $limit): array
    {
        $out = [];
        $seenCriteria = [];
        foreach ($ranked as $row) {
            $cid = $row['c']['criterion_id'];
            if ($cid !== null && isset($seenCriteria[$cid])) {
                continue;
            }
            if ($cid !== null) {
                $seenCriteria[$cid] = true;
            }
            $out[] = new RetrievedFragment(
                'REF-' . (count($out) + 1),
                $row['c']['chunk_id'],
                $row['c']['source_id'],
                $cid,
                $row['c']['label'],
                $row['c']['version'],
                mb_substr($row['c']['content'], 0, 900),
                round($row['score'], 3),
                array_slice($row['matched'], 0, 8),
                $row['details'] + ['strategy' => $this->strategy()]
            );
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}
