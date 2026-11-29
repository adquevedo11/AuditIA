<?php

declare(strict_types=1);

namespace App\AI\Retrieval\Embeddings;

use App\AI\Retrieval\TextAnalyzer;

/**
 * Vectorización local por "feature hashing" con signo (Weinberger et al., 2009):
 *  - Rasgos: palabras normalizadas (peso 1) y n-gramas de 3 caracteres con
 *    marcas de borde (peso 0,5), lo que aproxima variaciones morfológicas
 *    (contraseña/contraseñas, autenticación/autenticar).
 *  - Frecuencia sublineal (1 + log tf), proyección a 512 dimensiones y
 *    normalización L2 (la similitud coseno es el producto escalar).
 *
 * LIMITACIÓN: no es un modelo semántico. No relaciona sinónimos sin raíz
 * común (p. ej. «backup» y «copia de seguridad»). Se usa para demostrar la
 * arquitectura vectorial e híbrida sin depender de servicios externos.
 */
final class LocalHashEmbedding implements EmbeddingProviderInterface
{
    private const DIM = 512;
    private const NGRAM_WEIGHT = 0.5;

    public function model(): string
    {
        return 'local-hash-ngram-512-v1';
    }

    public function dimensions(): int
    {
        return self::DIM;
    }

    public function embed(string $text): array
    {
        $features = [];
        foreach (TextAnalyzer::tokenize($text, false) as $word) {
            $features['w:' . $word] = ($features['w:' . $word] ?? 0) + 1.0;
            $padded = '<' . $word . '>';
            $len = strlen($padded);
            for ($i = 0; $i + 3 <= $len; $i++) {
                $g = 'g:' . substr($padded, $i, 3);
                $features[$g] = ($features[$g] ?? 0) + self::NGRAM_WEIGHT;
            }
        }
        $vec = array_fill(0, self::DIM, 0.0);
        foreach ($features as $feature => $tf) {
            $h = crc32($feature);
            $sign = (crc32($feature . '#') & 1) === 1 ? 1.0 : -1.0;
            $vec[$h % self::DIM] += $sign * (1 + log(1 + $tf));
        }
        $norm = sqrt(array_sum(array_map(static fn ($v) => $v * $v, $vec)));
        if ($norm > 0) {
            foreach ($vec as $i => $v) {
                $vec[$i] = round($v / $norm, 6);
            }
        }
        return $vec;
    }

    /** Similitud coseno entre vectores normalizados. */
    public static function cosine(array $a, array $b): float
    {
        $sum = 0.0;
        $n = min(count($a), count($b));
        for ($i = 0; $i < $n; $i++) {
            $sum += $a[$i] * $b[$i];
        }
        return $sum;
    }
}
