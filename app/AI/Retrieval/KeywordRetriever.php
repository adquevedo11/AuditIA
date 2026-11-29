<?php

declare(strict_types=1);

namespace App\AI\Retrieval;

/**
 * Recuperación léxica con ponderación tipo BM25 simplificada:
 *  1. Filtrado por metadatos (fuentes activas, criterios vigentes).
 *  2. Candidatos = fragmentos autorizados + fichas de criterios (código, nombre, descripción).
 *  3. Puntuación = Σ idf(término) para los términos de la consulta presentes,
 *     normalizada por longitud; refuerzo para criterios asociados a la auditoría.
 * Devuelve los términos coincidentes para que la relevancia sea explicable.
 */
final class KeywordRetriever extends AbstractRetriever
{
    private const MIN_SCORE = 1.2;

    public function strategy(): string
    {
        return 'lexical_bm25_lite_v1';
    }

    public function rank(string $query, array $options = []): array
    {
        $boost = array_flip(array_map('intval', $options['boost_criteria'] ?? []));
        $minScore = (float) ($options['min_score'] ?? self::MIN_SCORE);
        $queryTerms = array_unique(TextAnalyzer::tokenize($query));
        $candidates = $this->candidates->all();
        if (!$queryTerms || !$candidates) {
            return [];
        }

        $docTerms = [];
        $df = [];
        foreach ($candidates as $i => $c) {
            $terms = TextAnalyzer::termFrequencies($c['text']);
            $docTerms[$i] = $terms;
            foreach (array_keys($terms) as $t) {
                $df[$t] = ($df[$t] ?? 0) + 1;
            }
        }
        $n = count($candidates);

        $scored = [];
        foreach ($candidates as $i => $c) {
            $terms = $docTerms[$i];
            $matched = [];
            $score = 0.0;
            foreach ($queryTerms as $t) {
                if (isset($terms[$t])) {
                    $idf = log(1 + ($n - $df[$t] + 0.5) / ($df[$t] + 0.5));
                    $score += $idf * (1 + log($terms[$t]));
                    $matched[] = $t;
                }
            }
            if (count($matched) < 2) {
                continue; // exigir al menos dos términos en común reduce falsos positivos
            }
            $score /= sqrt(max(1, array_sum($terms)) / 40);
            if ($c['criterion_id'] !== null && isset($boost[$c['criterion_id']])) {
                $score *= 1.25;
            }
            if ($score >= $minScore) {
                $scored[] = ['c' => $c, 'score' => $score, 'matched' => $matched, 'details' => ['lexical_score' => round($score, 3)]];
            }
        }
        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);
        return $scored;
    }
}
