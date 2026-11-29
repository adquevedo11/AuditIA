<?php
/**
 * Vista gráfica de relaciones (SVG generado en el servidor, sin JavaScript).
 * Tres columnas: riesgos · evidencias · criterios. Las aristas se colorean por
 * estado y se discontinúan si la relación fue sugerida por IA.
 * Variables: $risks, $evidence, $criteria, $relations
 */
$relations = array_values(array_filter($relations, static fn ($r) => $r['status'] !== 'rejected'));
$critIds = [];
foreach ($relations as $r) {
    if ($r['right_type'] === 'criterion') {
        $critIds[(int) $r['right_id']] = true;
    }
}
$columns = [
    'risk' => array_map(static fn ($r) => ['id' => (int) $r['id'], 'code' => $r['code'], 'name' => $r['name'], 'color' => $r['level_color'] ?? '#64748b'], $risks),
    'evidence' => array_map(static fn ($e) => ['id' => (int) $e['id'], 'code' => $e['code'], 'name' => $e['name'], 'color' => '#0e6aa8'], $evidence),
    'criterion' => array_values(array_map(static fn ($c) => ['id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'color' => '#6b4ce6'],
        array_filter($criteria, static fn ($c) => isset($critIds[(int) $c['id']])))),
];
// Criterios relacionados que no están entre los criterios de la auditoría
foreach ($relations as $r) {
    if ($r['right_type'] === 'criterion' && !in_array((int) $r['right_id'], array_column($columns['criterion'], 'id'), true)) {
        $columns['criterion'][] = ['id' => (int) $r['right_id'], 'code' => $r['right_code'], 'name' => $r['right_name'], 'color' => '#6b4ce6'];
    }
}
$titles = ['risk' => 'Riesgos', 'evidence' => 'Evidencias', 'criterion' => 'Criterios'];
$x = ['risk' => 20, 'evidence' => 330, 'criterion' => 640];
$w = 240;
$h = 34;
$gap = 12;
$top = 44;
$rows = max(1, ...array_values(array_map('count', $columns))); // array_values: PHP 8.0 no desempaqueta claves de texto
$height = $top + $rows * ($h + $gap) + 10;
$pos = [];
foreach ($columns as $type => $nodes) {
    foreach ($nodes as $i => $n) {
        $pos[$type . ':' . $n['id']] = ['x' => $x[$type], 'y' => $top + $i * ($h + $gap)];
    }
}
$statusColor = ['accepted' => '#1d63d6', 'modified' => '#0e6aa8', 'validated' => '#15803d', 'suggested' => '#6b4ce6'];
?>
<?php if (!$relations): ?>
    <?= \App\Core\View::partial('components/empty-state', ['icon' => 'network', 'title' => 'Sin relaciones que graficar', 'text' => 'Cree relaciones o acepte sugerencias de IA para visualizar la cobertura.']) ?>
<?php else: ?>
<div class="graph-wrap">
<svg class="relation-graph" viewBox="0 0 900 <?= (int) $height ?>" role="img" aria-labelledby="graph-title graph-desc" preserveAspectRatio="xMidYMin meet">
    <title id="graph-title">Grafo de relaciones de la auditoría</title>
    <desc id="graph-desc"><?= e(count($relations)) ?> relaciones entre <?= e(count($columns['risk'])) ?> riesgos, <?= e(count($columns['evidence'])) ?> evidencias y <?= e(count($columns['criterion'])) ?> criterios. El detalle accesible está en la tabla de relaciones.</desc>
    <?php foreach ($titles as $type => $t): ?>
        <text x="<?= $x[$type] ?>" y="22" class="g-col"><?= e($t) ?> (<?= count($columns[$type]) ?>)</text>
    <?php endforeach; ?>
    <g class="g-edges">
    <?php foreach ($relations as $r):
        $a = $pos[$r['left_type'] . ':' . $r['left_id']] ?? null;
        $b = $pos[$r['right_type'] . ':' . $r['right_id']] ?? null;
        if (!$a || !$b) { continue; }
        $x1 = $a['x'] + $w; $y1 = $a['y'] + $h / 2; $x2 = $b['x']; $y2 = $b['y'] + $h / 2;
        $skip = $r['rel_table'] === 'risk_criteria';
        $cx = $skip ? 40 : 45;
        $path = $skip
            ? sprintf('M%.1f %.1f C %.1f %.1f, %.1f %.1f, %.1f %.1f', $x1, $y1, $x1 + 160, $y1 - 60, $x2 - 160, $y2 - 60, $x2, $y2)
            : sprintf('M%.1f %.1f C %.1f %.1f, %.1f %.1f, %.1f %.1f', $x1, $y1, $x1 + $cx, $y1, $x2 - $cx, $y2, $x2, $y2);
        $color = $statusColor[$r['status']] ?? '#94a3b8'; ?>
        <path d="<?= $path ?>" stroke="<?= $color ?>" class="g-edge<?= $r['origin'] === 'ai_suggested' ? ' is-ai' : '' ?><?= $skip ? ' is-skip' : '' ?>">
            <title><?= e($r['left_code'] . ' → ' . $r['right_code'] . ' · ' . \App\Models\RelationStatus::label($r['status']) . ($r['origin'] === 'ai_suggested' ? ' · sugerida por IA' : ' · manual')) ?></title>
        </path>
    <?php endforeach; ?>
    </g>
    <?php foreach ($columns as $type => $nodes): foreach ($nodes as $n): $p = $pos[$type . ':' . $n['id']];
        $href = url(['risk' => '/risks/', 'evidence' => '/evidence/', 'criterion' => '/criteria/'][$type] . $n['id']); ?>
        <a href="<?= e($href) ?>" class="g-node">
            <title><?= e($n['code'] . ' · ' . $n['name']) ?></title>
            <rect x="<?= $p['x'] ?>" y="<?= $p['y'] ?>" width="<?= $w ?>" height="<?= $h ?>" rx="8"></rect>
            <rect x="<?= $p['x'] ?>" y="<?= $p['y'] ?>" width="5" height="<?= $h ?>" rx="2" fill="<?= e($n['color']) ?>"></rect>
            <text x="<?= $p['x'] + 14 ?>" y="<?= $p['y'] + 21 ?>"><tspan class="g-code"><?= e($n['code']) ?></tspan> <?= e(truncate($n['name'], 26)) ?></text>
        </a>
    <?php endforeach; endforeach; ?>
</svg>
</div>
<div class="matrix-legend">
    <span><i style="--c:#1d63d6"></i>Aceptada</span>
    <span><i style="--c:#0e6aa8"></i>Modificada</span>
    <span><i style="--c:#15803d"></i>Validada</span>
    <span><svg width="26" height="8" aria-hidden="true"><line x1="0" y1="4" x2="26" y2="4" stroke="#6b4ce6" stroke-width="2" stroke-dasharray="5 3"/></svg>Origen IA (aceptada por el auditor)</span>
    <span><svg width="26" height="8" aria-hidden="true"><line x1="0" y1="4" x2="26" y2="4" stroke="#64748b" stroke-width="2"/></svg>Origen manual</span>
</div>
<?php endif; ?>
