<?php

declare(strict_types=1);

namespace App\AI\Retrieval;

/**
 * Recuperación híbrida: combina el ranking léxico y el vectorial mediante
 * Reciprocal Rank Fusion (Cormack, Clarke y Büttcher, 2009):
 *     RRF(d) = Σ_estrategias 1 / (k + rango(d)),  k = 60
 * RRF no requiere normalizar puntuaciones heterogéneas (BM25 vs. coseno) y
 * premia los candidatos que aparecen bien situados en ambas listas.
 */
final class HybridRetriever extends AbstractRetriever
{
    private const K = 60;

    public function __construct(KnowledgeCandidates $candidates, private KeywordRetriever $lexical, private VectorRetriever $vector)
    {
        parent::__construct($candidates);
    }

    public function strategy(): string
    {
        return 'hybrid_rrf_v1(' . $this->lexical->strategy() . '+' . $this->vector->strategy() . ')';
    }

    public function rank(string $query, array $options = []): array
    {
        $fused = [];
        foreach (['lexical' => $this->lexical->rank($query, $options), 'vector' => $this->vector->rank($query, $options)] as $name => $ranking) {
            foreach ($ranking as $pos => $row) {
                $key = $row['c']['key'];
                if (!isset($fused[$key])) {
                    $fused[$key] = ['c' => $row['c'], 'score' => 0.0, 'matched' => [], 'details' => []];
                }
                $fused[$key]['score'] += 1 / (self::K + $pos + 1);
                $fused[$key]['matched'] = array_values(array_unique(array_merge($fused[$key]['matched'], $row['matched'])));
                $fused[$key]['details'][$name . '_rank'] = $pos + 1;
                $fused[$key]['details'] += $row['details'];
            }
        }
        // Escala legible: 1,0 = primera posición en ambas listas
        $max = 2 / (self::K + 1);
        foreach ($fused as &$row) {
            $row['details']['rrf'] = round($row['score'], 5);
            $row['score'] = $row['score'] / $max;
        }
        unset($row);
        $list = array_values($fused);
        usort($list, static fn ($a, $b) => $b['score'] <=> $a['score']);
        return $list;
    }
}
