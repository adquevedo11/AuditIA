<?php

declare(strict_types=1);

use App\AI\Retrieval\Embeddings\LocalHashEmbedding;
use App\AI\Retrieval\HybridRetriever;
use App\AI\Retrieval\KeywordRetriever;
use App\AI\Retrieval\VectorRetriever;
use function Tests\{app, assertSame, assertTrue, test};

test('Embedding local: determinista, normalizado (L2 = 1) y de 512 dimensiones', function (): void {
    $e = new LocalHashEmbedding();
    $a = $e->embed('Gestión de contraseñas de cuentas privilegiadas');
    $b = $e->embed('Gestión de contraseñas de cuentas privilegiadas');
    assertSame($a, $b);
    assertSame(512, count($a));
    $norm = sqrt(array_sum(array_map(static fn ($v) => $v * $v, $a)));
    assertTrue(abs($norm - 1.0) < 0.001, 'el vector debe estar normalizado');
});

test('Embedding local: variantes morfológicas más similares que textos no relacionados', function (): void {
    $e = new LocalHashEmbedding();
    $q = $e->embed('autenticación de administradores');
    $morph = LocalHashEmbedding::cosine($q, $e->embed('autenticar a los administradores del sistema'));
    $unrelated = LocalHashEmbedding::cosine($q, $e->embed('copias de respaldo semestrales cifradas'));
    assertTrue($morph > $unrelated + 0.1, "coseno morfológico {$morph} debe superar al no relacionado {$unrelated}");
});

test('Recuperación híbrida: combina rangos (RRF) y conserva el detalle de cada estrategia', function (): void {
    $query = 'cuentas de usuarios desvinculados que siguen activas';
    $hybrid = app(HybridRetriever::class)->retrieve($query, ['limit' => 5]);
    assertTrue(count($hybrid) > 0);
    assertTrue(isset($hybrid[0]->details['rrf']), 'cada referencia híbrida debe incluir su puntuación RRF');
    $lexicalTop = app(KeywordRetriever::class)->retrieve($query, ['limit' => 1]);
    $vectorTop = app(VectorRetriever::class)->retrieve($query, ['limit' => 1]);
    $hybridCriteria = array_map(static fn ($f) => $f->criterionId, $hybrid);
    foreach ([$lexicalTop, $vectorTop] as $top) {
        if ($top) {
            assertTrue(in_array($top[0]->criterionId, $hybridCriteria, true), 'el primer resultado de cada estrategia debe estar entre los 5 híbridos');
        }
    }
    // Un criterio por referencia (diversificación)
    $ids = array_filter($hybridCriteria);
    assertSame(count($ids), count(array_unique($ids)));
});
