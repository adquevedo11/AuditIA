<?php
use App\Core\View;
use App\Models\Catalog;

$actions = can('criteria.manage') ? '<a href="' . e(url('/criteria/create')) . '" class="btn btn-primary">' . icon('plus') . 'Nuevo criterio</a>' : '';
$hasFilters = (bool) array_filter($filters);
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Catálogo', 'eyebrowIcon' => 'list-checks', 'title' => 'Criterios y controles', 'subtitle' => 'Normas, controles, requisitos, políticas y procedimientos de referencia. Para normas protegidas solo se registran referencias y descripciones propias.', 'actions' => $actions]) ?>

<div class="alert alert-info mb-3"><?= icon('copyright') ?><div><strong>Uso responsable de referencias normativas.</strong> El catálogo no reproduce textos de normas ISO/IEC protegidas por derechos de autor: registra el identificador, una descripción propia y la ubicación de consulta del ejemplar oficial.</div></div>

<section class="card">
    <form method="get" class="filters" role="search">
        <div class="field grow"><label for="q">Buscar</label><div class="search-input"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Código, nombre o descripción" maxlength="100"></div></div>
        <div class="field"><label for="source_id">Fuente</label>
            <select id="source_id" name="source_id" data-autosubmit><option value="">Todas</option>
                <?php foreach ($sources as $s): ?><option value="<?= e($s['id']) ?>"<?= selected($s['id'], $filters['source_id']) ?>><?= e($s['code']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="type">Tipo</label>
            <select id="type" name="type" data-autosubmit><option value="">Todos</option>
                <?php foreach (Catalog::CRITERION_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['type']) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="category">Categoría</label>
            <select id="category" name="category" data-autosubmit><option value="">Todas</option>
                <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"<?= selected($c, $filters['category']) ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-secondary" type="submit" data-no-loading><?= icon('filter') ?>Filtrar</button>
        <?php if ($hasFilters): ?><a href="<?= e(url('/criteria')) ?>" class="btn btn-ghost">Limpiar</a><?php endif; ?>
    </form>
    <?php if (!$page['items']): ?>
        <?= View::partial('components/empty-state', ['icon' => 'list-checks', 'title' => 'Sin criterios', 'text' => 'No hay criterios que coincidan con los filtros.']) ?>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Fuente</th><th>Código</th><th>Criterio</th><th class="hide-sm">Tipo</th><th class="hide-sm">Categoría</th><th class="hide-sm">Uso</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach ($page['items'] as $c): [$sl, $st] = Catalog::CRITERION_STATUS[$c['status']]; ?>
                <tr>
                    <td><span class="tag"><?= e($c['source_code'] ?? 'Interno') ?></span></td>
                    <td class="mono nowrap"><?= e($c['code']) ?></td>
                    <td><a class="cell-title" href="<?= e(url('/criteria/' . $c['id'])) ?>"><?= e($c['name']) ?></a><span class="cell-sub"><?= e(truncate($c['description'], 110)) ?></span></td>
                    <td class="hide-sm text-sm"><?= e(Catalog::label(Catalog::CRITERION_TYPES, $c['criterion_type'])) ?></td>
                    <td class="hide-sm text-sm"><?= e($c['category'] ?? '—') ?></td>
                    <td class="hide-sm text-sm nowrap"><?= e($c['audits_count']) ?> aud. · <?= e($c['chunks_count']) ?> frag.</td>
                    <td><?= badge($sl, $st) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?= View::partial('components/pagination', ['page' => $page]) ?>
    <?php endif; ?>
</section>
