<?php
use App\Core\View;
use App\Models\AuditStatus;
use App\Models\Catalog;

$actions = can('audits.create') ? '<a href="' . e(url('/audits/create')) . '" class="btn btn-primary">' . icon('plus') . 'Nueva auditoría</a>' : '';
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Gestión', 'eyebrowIcon' => 'clipboard-check', 'title' => 'Auditorías', 'subtitle' => 'Auditorías a las que tiene acceso. El progreso se calcula a partir de la planificación, la evaluación de riesgos, la revisión de evidencias, la cobertura y la revisión humana de la IA.', 'actions' => $actions]) ?>

<section class="card">
    <form method="get" class="filters" role="search">
        <div class="field grow">
            <label for="q">Buscar</label>
            <div class="search-input"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Código, nombre u organización" maxlength="100"></div>
        </div>
        <div class="field">
            <label for="status">Estado</label>
            <select id="status" name="status" data-autosubmit>
                <option value="">Todos</option>
                <?php foreach (AuditStatus::options() as $k => $v): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['status']) ?>><?= e($v) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="organization_id">Organización</label>
            <select id="organization_id" name="organization_id" data-autosubmit>
                <option value="">Todas</option>
                <?php foreach ($organizations as $o): ?><option value="<?= e($o['id']) ?>"<?= selected($o['id'], $filters['organization_id']) ?>><?= e(truncate($o['name'], 40)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="type">Tipo</label>
            <select id="type" name="type" data-autosubmit>
                <option value="">Todos</option>
                <?php foreach (Catalog::AUDIT_TYPES as $k => $v): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['type']) ?>><?= e($v) ?></option><?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-secondary" data-no-loading><?= icon('filter') ?>Filtrar</button>
        <?php if (array_filter($filters)): ?><a href="<?= e(url('/audits')) ?>" class="btn btn-ghost">Limpiar</a><?php endif; ?>
    </form>

    <?php if (!$page['items']): ?>
        <?= View::partial('components/empty-state', ['icon' => 'clipboard-list', 'title' => array_filter($filters) ? 'Sin resultados' : 'No hay auditorías', 'text' => array_filter($filters) ? 'Ninguna auditoría coincide con los filtros aplicados.' : 'Cree una auditoría para comenzar a trabajar.', 'action' => can('audits.create') && !array_filter($filters) ? '<a class="btn btn-primary btn-sm" href="' . e(url('/audits/create')) . '">' . icon('plus') . 'Nueva auditoría</a>' : '']) ?>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th><?= sort_link('code', 'Código') ?></th>
                <th><?= sort_link('name', 'Auditoría') ?></th>
                <th class="hide-sm">Tipo</th>
                <th class="hide-sm">Responsable</th>
                <th class="hide-sm"><?= sort_link('start', 'Inicio') ?></th>
                <th class="hide-sm"><?= sort_link('end', 'Fin estimado') ?></th>
                <th><?= sort_link('status', 'Estado') ?></th>
                <th>Progreso</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($page['items'] as $a): $pct = $progress[(int) $a['id']]['percent'] ?? 0; ?>
                <tr>
                    <td class="mono nowrap"><?= e($a['code']) ?></td>
                    <td><a class="cell-title" href="<?= e(url('/audits/' . $a['id'])) ?>"><?= e(truncate($a['name'], 70)) ?></a><span class="cell-sub"><?= e($a['auditee_organization']) ?></span></td>
                    <td class="hide-sm text-sm"><?= e(Catalog::label(Catalog::AUDIT_TYPES, $a['audit_type'])) ?></td>
                    <td class="hide-sm text-sm"><?= e($a['responsible_name']) ?></td>
                    <td class="hide-sm text-sm nowrap"><?= e(format_date($a['start_date'])) ?></td>
                    <td class="hide-sm text-sm nowrap"><?= e(format_date($a['end_date'])) ?></td>
                    <td><?= status_badge(AuditStatus::class, $a['status']) ?></td>
                    <td><div class="progress-inline"><div class="progress" data-value="<?= e($pct) ?>"><span></span></div><span class="pct"><?= e($pct) ?>%</span></div></td>
                    <td class="actions">
                        <a class="btn btn-secondary btn-xs" href="<?= e(url('/audits/' . $a['id'])) ?>" title="Espacio de trabajo"><?= icon('layout-panel-left') ?><span class="hide-sm">Abrir</span></a>
                        <?php if (can('audits.edit') && AuditStatus::isEditable($a['status'])): ?>
                            <a class="btn btn-ghost btn-xs" href="<?= e(url('/audits/' . $a['id'] . '/edit')) ?>" aria-label="Editar <?= e($a['code']) ?>"><?= icon('pencil') ?></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <?= View::partial('components/pagination', ['page' => $page]) ?>
</section>
