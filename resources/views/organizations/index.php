<?php
use App\Core\View;

$actions = can('organizations.manage') ? '<a href="' . e(url('/organizations/create')) . '" class="btn btn-primary">' . icon('plus') . 'Nueva organización</a>' : '';
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Catálogo', 'eyebrowIcon' => 'building-2', 'title' => 'Organizaciones auditadas', 'subtitle' => 'Entidades sujetas a auditoría. Los conteos solo incluyen las auditorías a las que usted tiene acceso.', 'actions' => $actions]) ?>

<section class="card">
    <form method="get" class="filters" role="search">
        <div class="field grow"><label for="q">Buscar</label><div class="search-input"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Nombre, identificador o sector" maxlength="100"></div></div>
        <div class="field"><label for="status">Estado</label>
            <select id="status" name="status" data-autosubmit><option value="">Todos</option><option value="active"<?= selected('active', $filters['status']) ?>>Activa</option><option value="inactive"<?= selected('inactive', $filters['status']) ?>>Inactiva</option></select></div>
        <button class="btn btn-secondary" type="submit" data-no-loading><?= icon('filter') ?>Filtrar</button>
        <?php if (array_filter($filters)): ?><a href="<?= e(url('/organizations')) ?>" class="btn btn-ghost">Limpiar</a><?php endif; ?>
    </form>
    <?php if (!$page['items']): ?>
        <?= View::partial('components/empty-state', ['icon' => 'building-2', 'title' => 'Sin organizaciones', 'text' => 'Registre las organizaciones que serán auditadas.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Organización</th><th class="hide-sm">Identificador</th><th class="hide-sm">Sector</th><th class="hide-sm">Ubicación</th><th>Auditorías</th><th>Riesgos altos/críticos</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($page['items'] as $o): ?>
            <tr>
                <td><a class="cell-title" href="<?= e(url('/organizations/' . $o['id'])) ?>"><?= e($o['name']) ?></a><?php if ($o['is_demo']): ?> <?= badge('Ficticia', 'neutral') ?><?php endif; ?></td>
                <td class="hide-sm mono text-sm"><?= e($o['identifier'] ?: '—') ?></td>
                <td class="hide-sm text-sm"><?= e($o['sector'] ?: '—') ?></td>
                <td class="hide-sm text-sm"><?= e(trim(($o['city'] ? $o['city'] . ', ' : '') . ($o['country'] ?? ''), ', ') ?: '—') ?></td>
                <td class="text-sm"><?= e($o['audits_count']) ?><span class="cell-sub"><?= e($o['active_count']) ?> en curso</span></td>
                <td><?= (int) $o['high_risks'] ? badge($o['high_risks'] . ' riesgos', 'danger', 'shield-alert') : '<span class="muted text-sm">—</span>' ?></td>
                <td><?= $o['status'] === 'active' ? badge('Activa', 'success') : badge('Inactiva', 'neutral') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= View::partial('components/pagination', ['page' => $page]) ?>
    <?php endif; ?>
</section>
