<?php
use App\Core\View;
use App\Models\Catalog;
use App\Models\RiskStatus;

$actions = can('risks.manage') ? '<a href="' . e(url('/risks/create')) . '" class="btn btn-primary">' . icon('plus') . 'Registrar riesgo</a>' : '';
$hasFilters = (bool) array_filter(array_diff_key($filters, ['sort' => 1, 'dir' => 1]));
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Gestión', 'eyebrowIcon' => 'shield-alert', 'title' => 'Riesgos', 'subtitle' => 'Riesgos de las auditorías a las que tiene acceso, evaluados con la matriz de probabilidad × impacto (5×5).', 'actions' => $actions]) ?>

<section class="kpi-grid">
    <?php foreach ($byLevel as $l): ?>
        <a class="kpi" href="<?= e(url('/risks', ['level' => $l['code']])) ?>">
            <span class="kpi-icon" style="background:color-mix(in srgb, <?= e($l['color']) ?> 12%, white);color:<?= e($l['color']) ?>"><?= icon('shield-alert') ?></span>
            <span><div class="kpi-value"><?= e($l['n']) ?></div><div class="kpi-label">Nivel <?= e(mb_strtolower($l['label'])) ?></div></span>
        </a>
    <?php endforeach; ?>
</section>

<section class="card">
    <form method="get" class="filters" role="search">
        <input type="hidden" name="view" value="<?= e($viewMode) ?>">
        <div class="field grow"><label for="q">Buscar</label><div class="search-input"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Código, nombre o activo" maxlength="100"></div></div>
        <div class="field"><label for="audit_id">Auditoría</label>
            <select id="audit_id" name="audit_id" data-autosubmit><option value="">Todas</option>
                <?php foreach ($auditOptions as $a): ?><option value="<?= e($a['id']) ?>"<?= selected($a['id'], $filters['audit_id']) ?>><?= e($a['code']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="level">Nivel</label>
            <select id="level" name="level" data-autosubmit><option value="">Todos</option>
                <?php foreach ($levels as $l): ?><option value="<?= e($l['code']) ?>"<?= selected($l['code'], $filters['level']) ?>><?= e($l['label']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="status">Estado</label>
            <select id="status" name="status" data-autosubmit><option value="">Todos</option>
                <?php foreach (RiskStatus::options() as $k => $v): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['status']) ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-secondary" type="submit" data-no-loading><?= icon('filter') ?>Filtrar</button>
        <?php if ($hasFilters): ?><a href="<?= e(url('/risks', ['view' => $viewMode])) ?>" class="btn btn-ghost">Limpiar</a><?php endif; ?>
        <div class="row" style="margin-left:auto" role="group" aria-label="Vista">
            <a href="<?= e(query_url(['view' => 'table'])) ?>" class="btn btn-sm <?= $viewMode === 'table' ? 'btn-primary' : 'btn-secondary' ?>"><?= icon('table') ?>Tabla</a>
            <a href="<?= e(query_url(['view' => 'matrix'])) ?>" class="btn btn-sm <?= $viewMode === 'matrix' ? 'btn-primary' : 'btn-secondary' ?>"><?= icon('grid-3x3') ?>Matriz</a>
        </div>
    </form>

    <?php if ($viewMode === 'matrix'): ?>
        <div class="card-body grid grid-2" style="align-items:start">
            <div><?= View::partial('components/risk-matrix', ['grid' => $grid, 'levels' => $levels]) ?></div>
            <div>
                <h3 class="mb-2">Metodología</h3>
                <p class="text-sm muted">El valor del riesgo es el producto de la probabilidad (1–5) por el impacto (1–5). El nivel se deriva de bandas configurables que cubren los valores del 1 al 25 sin solapes. Pase el cursor sobre cada celda para ver los riesgos que contiene.</p>
                <table class="table table-compact"><thead><tr><th>Nivel</th><th>Rango</th><th>Criterio</th></tr></thead><tbody>
                    <?php foreach ($levels as $l): ?><tr><td><?= risk_level_badge($l['label'], $l['color']) ?></td><td class="mono"><?= e($l['min_score']) ?>–<?= e($l['max_score']) ?></td><td class="text-sm"><?= e($l['description']) ?></td></tr><?php endforeach; ?>
                </tbody></table>
            </div>
        </div>
    <?php elseif (!$page['items']): ?>
        <?= View::partial('components/empty-state', ['icon' => 'shield', 'title' => $hasFilters ? 'Sin resultados' : 'No hay riesgos', 'text' => $hasFilters ? 'Ningún riesgo coincide con los filtros.' : 'Registre riesgos desde el espacio de trabajo de una auditoría.']) ?>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th><?= sort_link('code', 'Código') ?></th><th><?= sort_link('name', 'Riesgo') ?></th><th class="hide-sm"><?= sort_link('audit', 'Auditoría') ?></th><th><?= sort_link('score', 'Nivel') ?></th><th class="hide-sm">Tratamiento</th><th><?= sort_link('status', 'Estado') ?></th><th class="hide-sm">Responsable</th></tr></thead>
            <tbody>
            <?php foreach ($page['items'] as $r): ?>
                <tr>
                    <td class="mono"><?= e($r['code']) ?></td>
                    <td><a class="cell-title" href="<?= e(url('/risks/' . $r['id'])) ?>"><?= e($r['name']) ?></a><span class="cell-sub"><?= e($r['category']) ?><?= $r['asset_process'] ? ' · ' . e($r['asset_process']) : '' ?></span></td>
                    <td class="hide-sm"><a class="text-sm" href="<?= e(url('/audits/' . $r['audit_id'])) ?>"><?= e($r['audit_code']) ?></a></td>
                    <td><?= risk_level_badge($r['level_label'], $r['level_color'], (int) $r['score']) ?></td>
                    <td class="hide-sm text-sm"><?= e(Catalog::label(Catalog::TREATMENTS, $r['treatment'])) ?></td>
                    <td><?= status_badge(RiskStatus::class, $r['status']) ?></td>
                    <td class="hide-sm text-sm"><?= e($r['responsible_name'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?= View::partial('components/pagination', ['page' => $page]) ?>
    <?php endif; ?>
</section>
