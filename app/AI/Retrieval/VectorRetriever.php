<?php

declare(strict_types=1);

namespace App\AI\Retrieval;

use App\AI\Retrieval\Embeddings\EmbeddingProviderInterface;

/**
 * Recuperación vectorial por similitud coseno. Usa el vector almacenado del
 * fragmento si fue generado con el mismo modelo; si no, lo calcula al vuelo
 * (las fichas de criterios se vectorizan siempre en el momento).
 */
final class VectorRetriever extends AbstractRetriever
{
    private const MIN_SIMILARITY = 0.12;

    public function __construct(KnowledgeCandidates $candidates, private EmbeddingProviderInterface $embedder)
    {
        parent::__construct($candidates);
    }

    public function strategy(): string
    {
        return 'vector_' . $this->embedder->model();
    }

    public function rank(string $query, array $options = []): array
    {
        $min = (float) ($options['min_similarity'] ?? self::MIN_SIMILARITY);
        $boost = array_flip(array_map('intval', $options['boost_criteria'] ?? []));
        $q = $this->embedder->embed($query);
        if (!array_filter($q)) {
            return [];
        }
        $model = $this->embedder->model();
        $queryTerms = array_unique(TextAnalyzer::tokenize($query));
        $scored = [];
        foreach ($this->candidates->all() as $c) {
            $vec = ($c['embedding'] && ($c['embedding_model'] ?? null) === $model) ? $c['embedding'] : $this->embedder->embed($c['text']);
            $sim = Embeddings\LocalHashEmbedding::cosine($q, $vec);
            if ($c['criterion_id'] !== null && isset($boost[$c['criterion_id']])) {
                $sim *= 1.1;
            }
            if ($sim >= $min) {
                $matched = array_values(array_intersect($queryTerms, array_unique(TextAnalyzer::tokenize($c['text']))));
                $scored[] = ['c' => $c, 'score' => $sim, 'matched' => $matched, 'details' => ['vector_similarity' => round($sim, 3)]];
            }
        }
        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);
        return $scored;
    }
}
