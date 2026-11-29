<?php

declare(strict_types=1);

/**
 * AuditIA — Evaluación de la recuperación contextual (RAG).
 *
 *   php tests/rag_eval.php [--markdown]
 *
 * Compara las estrategias léxica, vectorial (local, no semántica) e híbrida
 * (RRF) sobre un conjunto de consultas etiquetadas con los criterios
 * relevantes del catálogo de demostración. Métricas:
 *   - Recall@k: fracción de criterios relevantes recuperados entre los k primeros.
 *   - MRR: media del inverso del rango del primer criterio relevante.
 *   - Éxito@1: la primera referencia es relevante.
 * Las consultas se redactaron con vocabulario distinto del catálogo
 * (sinónimos, paráfrasis), para no favorecer artificialmente la coincidencia literal.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/bootstrap.php';

use App\AI\Retrieval\HybridRetriever;
use App\AI\Retrieval\KeywordRetriever;
use App\AI\Retrieval\VectorRetriever;
use App\Core\Container;
use App\Core\Database;

$K = 5;
// consulta => criterios relevantes (FUENTE:código)
$queries = [
    'Siguen activas las cuentas de exempleados en el directorio después de su retiro' => ['ISO27001:A.5.18', 'PROC-AC-002:PROC-3', 'POL-SI-001:POL-5'],
    'No se hacen pruebas de restauración de los respaldos de los servidores' => ['ISO27001:A.8.13', 'POL-SI-001:POL-7', 'NIST-CSF:PR.DS-11'],
    'Parches críticos pendientes en servidores publicados en internet' => ['ISO27001:A.8.8', 'NIST-CSF:ID.RA-01'],
    'Los administradores entran sin doble factor y con claves cortas' => ['ISO27001:A.5.17', 'POL-SI-001:POL-4'],
    'Los logs de los servidores se borran a los siete días y no permiten investigar' => ['ISO27001:A.8.15', 'ISO27001:A.5.24'],
    'El contrato con el proveedor de la nube no obliga a notificar incidentes' => ['ISO27001:A.5.19'],
    'No hay un procedimiento definido para responder a incidentes de seguridad' => ['ISO27001:A.5.24'],
    'El personal no recibe capacitación sobre phishing ni concienciación' => ['ISO27001:A.6.3'],
    'No existe una metodología documentada para valorar los riesgos y sus propietarios' => ['ISO27001:6.1.2'],
    'El plan de tratamiento del riesgo no define responsables, plazos ni indicadores' => ['ISO31000:6.5'],
    'Revisión trimestral de usuarios y privilegios de los sistemas' => ['POL-SI-001:POL-5', 'ISO27001:A.5.18', 'NIST-CSF:PR.AA-05'],
    'Verificar la evidencia antes de aceptarla y registrar su fuente' => ['ISO19011:6.4.7'],
];

$db = Container::getInstance()->get(Database::class);
$map = [];
foreach ($db->select('SELECT c.id, CONCAT(s.code, ":", c.code) AS k FROM criteria c JOIN knowledge_sources s ON s.id = c.source_id') as $r) {
    $map[$r['k']] = (int) $r['id'];
}
$strategies = [
    'Léxica (BM25 simplificado)' => Container::getInstance()->get(KeywordRetriever::class),
    'Vectorial (hash local, no semántica)' => Container::getInstance()->get(VectorRetriever::class),
    'Híbrida (RRF)' => Container::getInstance()->get(HybridRetriever::class),
];

$summary = [];
$perQuery = [];
foreach ($strategies as $name => $retriever) {
    $recall = $mrr = $hit1 = $prec = $returned = 0.0;
    foreach ($queries as $q => $expected) {
        $relevant = array_filter(array_map(static fn ($k) => $map[$k] ?? null, $expected));
        $got = array_map(static fn ($f) => $f->criterionId, $retriever->retrieve($q, ['limit' => $K]));
        $found = array_intersect($relevant, $got);
        $recall += count($found) / max(1, count($relevant));
        $rr = 0.0;
        foreach ($got as $pos => $cid) {
            if (in_array($cid, $relevant, true)) { $rr = 1 / ($pos + 1); break; }
        }
        $mrr += $rr;
        $hit1 += $rr >= 1.0 ? 1 : 0; // 1/1 es entero en PHP: comparación no estricta
        $prec += count($found) / $K;
        $returned += count($got);
        $perQuery[$q][$name] = count($found) . '/' . count($relevant);
    }
    $n = count($queries);
    $summary[$name] = [round($recall / $n, 3), round($prec / $n, 3), round($mrr / $n, 3), round($hit1 / $n, 3), round($returned / $n, 1)];
}

$md = in_array('--markdown', $argv, true);
echo $md
    ? "| Estrategia | Recall@{$K} | Precisión@{$K} | MRR | Éxito@1 | Resultados medios |\n|---|---|---|---|---|---|\n"
    : sprintf("Evaluación RAG (%d consultas, k=%d)\n\n%-38s %9s %12s %7s %8s %10s\n", count($queries), $K, 'Estrategia', "Recall@{$K}", "Precisión@{$K}", 'MRR', 'Éxito@1', 'Resultados');
foreach ($summary as $name => [$r, $p, $m, $h, $avg]) {
    echo $md
        ? sprintf("| %s | %.3f | %.3f | %.3f | %.3f | %.1f |\n", $name, $r, $p, $m, $h, $avg)
        : sprintf("%-38s %9.3f %12.3f %7.3f %8.3f %10.1f\n", $name, $r, $p, $m, $h, $avg);
}
echo $md ? "\n| Consulta | " . implode(' | ', array_keys($strategies)) . " |\n|---|" . str_repeat('---|', count($strategies)) . "\n" : "\nDetalle (relevantes recuperados / relevantes):\n";
foreach ($perQuery as $q => $row) {
    echo $md ? '| ' . $q . ' | ' . implode(' | ', $row) . " |\n" : sprintf("  %-82s %s\n", mb_strimwidth($q, 0, 80, '…'), implode('  ', $row));
}
