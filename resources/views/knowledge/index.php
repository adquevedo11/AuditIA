<?php
use App\Core\View;
use App\Models\Catalog;

$actions = '<a href="' . e(url('/knowledge/search')) . '" class="btn btn-secondary">' . icon('flask-conical') . 'Probar recuperación</a>';
if (can('knowledge.manage')) {
    $actions .= '<a href="' . e(url('/knowledge/sources/create')) . '" class="btn btn-primary">' . icon('plus') . 'Nueva fuente</a>';
}
?>
<?= View::partial('components/page-header', ['eyebrow' => 'RAG', 'eyebrowIcon' => 'library', 'title' => 'Base de conocimiento', 'subtitle' => 'Fuentes autorizadas que los agentes pueden consultar. Solo se recupera el contexto relevante para cada análisis, nunca la totalidad de los documentos.', 'actions' => $actions]) ?>

<section class="kpi-grid">
    <div class="kpi"><span class="kpi-icon"><?= icon('library') ?></span><span><div class="kpi-value"><?= e($stats['sources'] ?? 0) ?></div><div class="kpi-label">Fuentes activas</div></span></div>
    <div class="kpi"><span class="kpi-icon tone-info"><?= icon('list-checks') ?></span><span><div class="kpi-value"><?= e($stats['criteria'] ?? 0) ?></div><div class="kpi-label">Criterios catalogados</div></span></div>
    <div class="kpi"><span class="kpi-icon tone-success"><?= icon('puzzle') ?></span><span><div class="kpi-value"><?= e($stats['chunks'] ?? 0) ?></div><div class="kpi-label">Fragmentos autorizados</div></span></div>
    <div class="kpi"><span class="kpi-icon tone-ai"><?= icon('quote') ?></span><span><div class="kpi-value"><?= e($stats['references_used'] ?? 0) ?></div><div class="kpi-label">Referencias registradas en análisis</div></span></div>
</section>

<section class="card mb-3">
    <div class="card-header"><h2><?= icon('workflow') ?>Flujo de recuperación contextual (fase 1)</h2></div>
    <div class="card-body">
        <div class="rel-line" style="gap:6px">
            <?php foreach (['Registrar fuente', 'Versión y referencia', 'Contenido autorizado', 'Fragmentación', 'Metadatos y palabras clave', 'Recuperación léxica + filtros', 'Contexto del agente', 'Referencias registradas'] as $i => $step): ?>
                <?php if ($i): ?><span class="rel-arrow"><?= icon('chevron-right') ?></span><?php endif; ?>
                <span class="rel-node"><?= e(($i + 1) . '. ' . $step) ?></span>
            <?php endforeach; ?>
        </div>
        <p class="text-sm muted mt-2 mb-0">Estrategia actual: recuperación léxica con ponderación tipo BM25 y filtrado por metadatos. La arquitectura (RetrieverInterface) permite incorporar embeddings, bases vectoriales y recuperación híbrida sin cambiar los agentes.</p>
    </div>
</section>

<section class="card">
    <form method="get" class="filters">
        <div class="field grow"><label for="q">Buscar fuente</label><div class="search-input"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($filters['q']) ?>" maxlength="100"></div></div>
        <div class="field"><label for="type">Tipo</label><select id="type" name="type" data-autosubmit><option value="">Todos</option><?php foreach (Catalog::SOURCE_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['type']) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-secondary" type="submit" data-no-loading><?= icon('filter') ?>Filtrar</button>
    </form>
    <?php if (!$sources): ?>
        <?= View::partial('components/empty-state', ['icon' => 'library', 'title' => 'Sin fuentes', 'text' => 'Registre normas, marcos, políticas o procedimientos de referencia.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Código</th><th>Fuente</th><th class="hide-sm">Tipo</th><th class="hide-sm">Versión</th><th>Contenido</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($sources as $s): ?>
            <tr>
                <td class="mono"><?= e($s['code']) ?></td>
                <td><a class="cell-title" href="<?= e(url('/knowledge/sources/' . $s['id'])) ?>"><?= e($s['name']) ?></a><span class="cell-sub"><?= e($s['publisher']) ?></span></td>
                <td class="hide-sm text-sm"><?= e(Catalog::label(Catalog::SOURCE_TYPES, $s['source_type'])) ?></td>
                <td class="hide-sm text-sm"><?= e($s['version'] ?: '—') ?></td>
                <td class="text-sm nowrap"><?= e($s['criteria_count']) ?> criterios · <?= e($s['chunks_count']) ?> fragmentos</td>
                <td><?= $s['status'] === 'active' ? badge('Activa', 'success') : badge('Inactiva', 'neutral') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
