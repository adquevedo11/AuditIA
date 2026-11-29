<?php /** Matriz de riesgo 5x5. Variables: $grid, $levels, $compact? */ ?>
<div class="matrix" role="table" aria-label="Matriz de riesgo probabilidad por impacto">
    <?php foreach ($grid as $row): ?>
        <div class="matrix-axis" role="rowheader" title="Impacto <?= e($row[0]['impact']) ?>"><?= e($row[0]['impact']) ?></div>
        <?php foreach ($row as $cell): ?>
            <div class="matrix-cell<?= $cell['count'] ? ' has' : '' ?>" role="cell" style="--cell:<?= e($cell['level']['color']) ?>"
                 title="Probabilidad <?= e($cell['probability']) ?> × Impacto <?= e($cell['impact']) ?> = <?= e($cell['score']) ?> (<?= e($cell['level']['label']) ?>)<?= $cell['codes'] ? ' — ' . e($cell['codes']) : '' ?>">
                <span class="score"><?= e($cell['score']) ?></span>
                <?= $cell['count'] ? e($cell['count']) : '' ?>
                <span class="sr-only"><?= e($cell['count']) ?> riesgos, nivel <?= e($cell['level']['label']) ?></span>
            </div>
        <?php endforeach; ?>
    <?php endforeach; ?>
    <div></div>
    <?php for ($p = 1; $p <= 5; $p++): ?><div class="matrix-axis"><?= e($p) ?></div><?php endfor; ?>
</div>
<div class="row-between mt-1 text-xs muted"><span>↑ Impacto</span><span>Probabilidad →</span></div>
<div class="matrix-legend">
    <?php foreach ($levels as $l): ?>
        <span><i style="--c:<?= e($l['color']) ?>"></i><?= e($l['label']) ?> (<?= e($l['min_score']) ?>–<?= e($l['max_score']) ?>)</span>
    <?php endforeach; ?>
</div>
