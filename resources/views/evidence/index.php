<?php
use App\Core\View;
use App\Models\Catalog;
use App\Models\EvidenceStatus;

$actions = can('evidence.manage') ? '<a href="' . e(url('/evidence/create')) . '" class="btn btn-primary">' . icon('upload') . 'Cargar evidencia</a>' : '';
$hasFilters = (bool) array_filter(array_diff_key($filters, ['sort' => 1, 'dir' => 1]));
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Repositorio', 'eyebrowIcon' => 'folder-open', 'title' => 'Evidencias', 'subtitle' => 'Documentos, registros, enlaces y evidencias textuales. Los archivos se almacenan fuera del directorio público, con nombre aleatorio y huella SHA-256.', 'actions' => $actions]) ?>

<section class="kpi-grid">
    <?php foreach (['registered', 'pending_analysis', 'pending_review', 'validated'] as $s): ?>
        <a class="kpi" href="<?= e(url('/evidence', ['status' => $s])) ?>">
            <span class="kpi-icon tone-<?= e(EvidenceStatus::tone($s) === 'neutral' ? 'info' : EvidenceStatus::tone($s)) ?>"><?= icon(EvidenceStatus::icon($s)) ?></span>
            <span><div class="kpi-value"><?= e($byStatus[$s] ?? 0) ?></div><div class="kpi-label"><?= e(EvidenceStatus::label($s)) ?></div></span>
        </a>
    <?php endforeach; ?>
</section>

<section class="card">
    <form method="get" class="filters" role="search">
        <div class="field grow"><label for="q">Buscar</label><div class="search-input"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Código, nombre, archivo u origen" maxlength="100"></div></div>
        <div class="field"><label for="audit_id">Auditoría</label>
            <select id="audit_id" name="audit_id" data-autosubmit><option value="">Todas</option>
                <?php foreach ($auditOptions as $a): ?><option value="<?= e($a['id']) ?>"<?= selected($a['id'], $filters['audit_id']) ?>><?= e($a['code']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="type">Tipo</label>
            <select id="type" name="type" data-autosubmit><option value="">Todos</option>
                <?php foreach (Catalog::EVIDENCE_TYPES as $k => [$l]): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['type']) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="status">Estado</label>
            <select id="status" name="status" data-autosubmit><option value="">Todos</option>
                <?php foreach (EvidenceStatus::options() as $k => $v): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['status']) ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="classification">Clasificación</label>
            <select id="classification" name="classification" data-autosubmit><option value="">Todas</option>
                <?php foreach (Catalog::CLASSIFICATIONS as $k => [$l]): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['classification']) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-secondary" type="submit" data-no-loading><?= icon('filter') ?>Filtrar</button>
        <?php if ($hasFilters): ?><a href="<?= e(url('/evidence')) ?>" class="btn btn-ghost">Limpiar</a><?php endif; ?>
    </form>
    <?php if (!$page['items']): ?>
        <?= View::partial('components/empty-state', ['icon' => 'folder', 'title' => $hasFilters ? 'Sin resultados' : 'No hay evidencias', 'text' => $hasFilters ? 'Ninguna evidencia coincide con los filtros.' : 'Cargue evidencias desde aquí o desde el espacio de trabajo de una auditoría.']) ?>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th><?= sort_link('code', 'Código') ?></th><th><?= sort_link('name', 'Evidencia') ?></th><th class="hide-sm"><?= sort_link('type', 'Tipo') ?></th><th class="hide-sm"><?= sort_link('audit', 'Auditoría') ?></th><th class="hide-sm">Clasificación</th><th class="hide-sm"><?= sort_link('obtained', 'Obtenida') ?></th><th><?= sort_link('status', 'Estado') ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($page['items'] as $ev): [$tl, $ti] = Catalog::EVIDENCE_TYPES[$ev['evidence_type']]; [$cl, $ct] = Catalog::CLASSIFICATIONS[$ev['classification']]; ?>
                <tr>
                    <td class="mono"><?= e($ev['code']) ?></td>
                    <td><a class="cell-title" href="<?= e(url('/evidence/' . $ev['id'])) ?>"><?= e($ev['name']) ?></a>
                        <span class="cell-sub"><?php if ($ev['original_name']): ?><?= icon('paperclip') ?> <?= e($ev['original_name']) ?> · <?= e(format_bytes($ev['file_size'] !== null ? (int) $ev['file_size'] : null)) ?><?php elseif ($ev['external_url']): ?><?= icon('link') ?> Enlace externo<?php else: ?><?= icon('type') ?> Contenido textual<?php endif; ?></span></td>
                    <td class="hide-sm text-sm nowrap"><?= icon($ti) ?> <?= e($tl) ?></td>
                    <td class="hide-sm"><a class="text-sm" href="<?= e(url('/audits/' . $ev['audit_id'])) ?>"><?= e($ev['audit_code']) ?></a></td>
                    <td class="hide-sm"><?= badge($cl, $ct) ?></td>
                    <td class="hide-sm text-sm nowrap"><?= e(format_date($ev['obtained_at'])) ?></td>
                    <td><?= status_badge(EvidenceStatus::class, $ev['status']) ?></td>
                    <td class="actions">
                        <?php if ($ev['original_name'] && can('evidence.download')): ?><a class="btn btn-ghost btn-xs" href="<?= e(url('/evidence/' . $ev['id'] . '/download')) ?>" aria-label="Descargar <?= e($ev['code']) ?>"><?= icon('download') ?></a><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?= View::partial('components/pagination', ['page' => $page]) ?>
    <?php endif; ?>
</section>
