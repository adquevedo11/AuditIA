<?php

declare(strict_types=1);

namespace App\AI\Retrieval;

use App\Core\Database;
use App\Repositories\ChunkRepository;

/**
 * Recuperación léxica con ponderación tipo BM25 simplificada:
 *  1. Filtrado por metadatos (fuentes activas, criterios vigentes).
 *  2. Candidatos = fragmentos autorizados + fichas de criterios (código, nombre, descripción).
 *  3. Puntuación = Σ idf(término) para los términos de la consulta presentes,
 *     normalizada por longitud; refuerzo para criterios asociados a la auditoría.
 * Devuelve los términos coincidentes para que la relevancia sea explicable.
 */
final class KeywordRetriever implements RetrieverInterface
{
    private const MIN_SCORE = 1.2;

    public function __construct(private ChunkRepository $chunks, private Database $db)
    {
    }

    public function strategy(): string
    {
        return 'lexical_bm25_lite_v1';
    }

    public function retrieve(string $query, array $options = []): array
    {
        $limit = (int) ($options['limit'] ?? 6);
        $boost = array_flip(array_map('intval', $options['boost_criteria'] ?? []));
        $queryTerms = array_unique(TextAnalyzer::tokenize($query));
        if (!$queryTerms) {
            return [];
        }

        $candidates = $this->candidates();
        if (!$candidates) {
            return [];
        }

        // Frecuencia documental para idf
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
            if ($score >= self::MIN_SCORE) {
                $scored[] = ['c' => $c, 'score' => $score, 'matched' => $matched];
            }
        }
        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);

        // Un único fragmento por criterio para diversificar el contexto
        $out = [];
        $seenCriteria = [];
        foreach ($scored as $row) {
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
                array_slice($row['matched'], 0, 8)
            );
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    private function candidates(): array
    {
        $out = [];
        foreach ($this->chunks->candidates(null) as $k) {
            $label = trim(($k['source_code'] ?? '') . ' ' . ($k['criterion_code'] ? '· ' . $k['criterion_code'] . ' ' . $k['criterion_name'] : ($k['section'] ? '· ' . $k['section'] : '')));
            $out[] = [
                'chunk_id' => (int) $k['id'], 'source_id' => (int) $k['source_id'],
                'criterion_id' => $k['criterion_id'] !== null ? (int) $k['criterion_id'] : null,
                'label' => $label, 'version' => $k['source_version'], 'content' => $k['content'],
                'text' => $k['content'] . ' ' . $k['keywords'] . ' ' . ($k['criterion_name'] ?? ''),
            ];
        }
        // Fichas de criterios (descripción propia registrada en el catálogo)
        $criteria = $this->db->select(
            "SELECT c.id, c.code, c.name, c.description, c.category, c.version, s.id AS source_id, s.code AS source_code, s.version AS source_version
             FROM criteria c LEFT JOIN knowledge_sources s ON s.id = c.source_id
             WHERE c.deleted_at IS NULL AND c.status = 'active' AND (s.id IS NULL OR s.status = 'active') LIMIT 500"
        );
        foreach ($criteria as $c) {
            $out[] = [
                'chunk_id' => null, 'source_id' => $c['source_id'] !== null ? (int) $c['source_id'] : null,
                'criterion_id' => (int) $c['id'],
                'label' => trim(($c['source_code'] ?? 'Interno') . ' · ' . $c['code'] . ' ' . $c['name']),
                'version' => $c['source_version'] ?? $c['version'],
                'content' => $c['name'] . ($c['description'] ? '. ' . $c['description'] : ''),
                'text' => $c['name'] . ' ' . $c['name'] . ' ' . $c['description'] . ' ' . $c['category'],
            ];
        }
        return $out;
    }
}
