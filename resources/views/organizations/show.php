<?php
use App\Core\View;
use App\Models\AuditStatus;
use App\Models\Catalog;

$actions = '';
if (can('organizations.manage')) {
    $actions .= '<a class="btn btn-secondary" href="' . e(url('/organizations/' . $org['id'] . '/edit')) . '">' . icon('pencil') . 'Editar</a>';
}
if (can('audits.create') && $org['status'] === 'active') {
    $actions .= '<a class="btn btn-primary" href="' . e(url('/audits/create')) . '">' . icon('plus') . 'Nueva auditoría</a>';
}
$totalRisks = array_sum(array_column($levels, 'n'));
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Organización auditada', 'eyebrowIcon' => 'building-2', 'title' => $org['name'], 'subtitle' => trim(($org['sector'] ?? '') . ($org['city'] ? ' · ' . $org['city'] : '') . ($org['country'] ? ', ' . $org['country'] : ''), ' ·,'), 'actions' => $actions]) ?>

<section class="kpi-grid">
    <div class="kpi"><span class="kpi-icon"><?= icon('clipboard-check') ?></span><span><div class="kpi-value"><?= count($audits) ?></div><div class="kpi-label">Auditorías visibles</div></span></div>
    <div class="kpi"><span class="kpi-icon tone-warning"><?= icon('play-circle') ?></span><span><div class="kpi-value"><?= count(array_filter($audits, static fn ($a) => AuditStatus::isEditable($a['status']))) ?></div><div class="kpi-label">En curso</div></span></div>
    <?php foreach ($levels as $l): ?>
        <div class="kpi"><span class="kpi-icon" style="background:color-mix(in srgb, <?= e($l['color']) ?> 12%, white);color:<?= e($l['color']) ?>"><?= icon('shield-alert') ?></span><span><div class="kpi-value"><?= e($l['n']) ?></div><div class="kpi-label">Riesgos <?= e(mb_strtolower($l['label'])) ?></div></span></div>
    <?php endforeach; ?>
</section>

<div class="grid grid-main-side">
    <section class="card">
        <div class="card-header"><h2><?= icon('clipboard-list') ?>Historial de auditorías</h2></div>
        <?php if (!$audits): ?>
            <?= View::partial('components/empty-state', ['icon' => 'clipboard-list', 'title' => 'Sin auditorías visibles', 'text' => 'No hay auditorías de esta organización a las que usted tenga acceso.']) ?>
        <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Auditoría</th><th class="hide-sm">Tipo</th><th class="hide-sm">Periodo</th><th>Estado</th><th>Progreso</th></tr></thead>
            <tbody>
            <?php foreach ($audits as $a): $pct = $progress[(int) $a['id']]['percent'] ?? 0; ?>
                <tr>
                    <td><a class="cell-title" href="<?= e(url('/audits/' . $a['id'])) ?>"><?= e(truncate($a['name'], 70)) ?></a><span class="cell-sub"><?= e($a['code']) ?> · <?= e($a['responsible_name']) ?></span></td>
                    <td class="hide-sm text-sm"><?= e(Catalog::label(Catalog::AUDIT_TYPES, $a['audit_type'])) ?></td>
                    <td class="hide-sm text-sm nowrap"><?= e(format_date($a['start_date'])) ?> – <?= e(format_date($a['end_date'])) ?></td>
                    <td><?= status_badge(AuditStatus::class, $a['status']) ?></td>
                    <td><div class="progress-inline"><div class="progress" data-value="<?= e($pct) ?>"><span></span></div><span class="pct"><?= e($pct) ?>%</span></div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($hiddenAudits > 0): ?><div class="card-footer text-xs muted"><?= e($hiddenAudits) ?> auditoría(s) adicionales de esta organización no son visibles con sus permisos.</div><?php endif; ?>
    </section>
    <aside class="stack">
        <section class="card">
            <div class="card-header"><h3><?= icon('info') ?>Ficha</h3><?= $org['status'] === 'active' ? badge('Activa', 'success') : badge('Inactiva', 'neutral') ?></div>
            <div class="card-body">
                <dl class="dl stacked">
                    <dt>Identificador</dt><dd class="mono"><?= e($org['identifier'] ?: '—') ?></dd>
                    <dt>Sector</dt><dd><?= e($org['sector'] ?: '—') ?></dd>
                    <dt>Contacto</dt><dd><?= e($org['contact_name'] ?: '—') ?><?= $org['contact_email'] ? '<br><span class="text-sm">' . e($org['contact_email']) . '</span>' : '' ?></dd>
                    <dt>Descripción</dt><dd><?= $org['description'] ? e_nl($org['description']) : '—' ?></dd>
                    <dt>Registrada</dt><dd><?= e(format_datetime($org['created_at'])) ?></dd>
                </dl>
            </div>
        </section>
        <?php if ($totalRisks): ?>
        <section class="card">
            <div class="card-header"><h3><?= icon('bar-chart-3') ?>Riesgos por nivel</h3></div>
            <div class="card-body progress-breakdown">
                <?php foreach ($levels as $l): $p = (int) round($l['n'] / $totalRisks * 100); ?>
                    <div class="item"><div class="row-between"><span><?= risk_level_badge($l['label'], $l['color']) ?></span><strong><?= e($l['n']) ?></strong></div><div class="progress" data-value="<?= e($p) ?>"><span></span></div></div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    </aside>
</div>
