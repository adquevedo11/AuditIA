<?php
use App\Core\View;
use App\Models\AuditStatus;

$k = $data['kpis'];
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Buenos días' : ($hour < 19 ? 'Buenas tardes' : 'Buenas noches');
$actions = '';
if (can('audits.create')) {
    $actions .= '<a href="' . e(url('/audits/create')) . '" class="btn btn-primary">' . icon('plus') . 'Nueva auditoría</a>';
}
?>
<?= View::partial('components/page-header', [
    'eyebrow' => 'Resumen general', 'eyebrowIcon' => 'layout-dashboard',
    'title' => $greeting . ', ' . explode(' ', (string) $user['name'])[0],
    'subtitle' => 'Estado de sus auditorías, riesgos, evidencias y análisis asistidos. Todos los indicadores se calculan a partir de los datos registrados.',
    'actions' => $actions,
]) ?>

<section class="kpi-grid" aria-label="Indicadores principales">
    <a class="kpi" href="<?= e(url('/audits')) ?>"><span class="kpi-icon"><?= icon('clipboard-check') ?></span><span><div class="kpi-value"><?= e($k['audits_total']) ?></div><div class="kpi-label">Auditorías</div><div class="kpi-meta"><?= e($k['audits_active']) ?> activas · <?= e($k['audits_planning']) ?> en planificación · <?= e($k['audits_completed']) ?> finalizadas</div></span></a>
    <a class="kpi" href="<?= e(url('/risks')) ?>"><span class="kpi-icon tone-danger"><?= icon('shield-alert') ?></span><span><div class="kpi-value"><?= e($k['risks_total']) ?></div><div class="kpi-label">Riesgos identificados</div><div class="kpi-meta"><?= e($k['risks_pending_review']) ?> pendientes de revisión</div></span></a>
    <a class="kpi" href="<?= e(url('/evidence')) ?>"><span class="kpi-icon tone-info"><?= icon('folder-open') ?></span><span><div class="kpi-value"><?= e($k['evidence_total']) ?></div><div class="kpi-label">Evidencias cargadas</div><div class="kpi-meta"><?= e($k['evidence_pending_analysis']) ?> pendientes de análisis</div></span></a>
    <a class="kpi" href="<?= e(url('/ai')) ?>"><span class="kpi-icon tone-ai"><?= icon('sparkles') ?></span><span><div class="kpi-value"><?= e($k['analyses_total']) ?></div><div class="kpi-label">Análisis de IA ejecutados</div><div class="kpi-meta"><?= e($k['analyses_pending_review']) ?> pendientes de revisión</div></span></a>
    <a class="kpi" href="<?= e(url('/ai', ['status' => 'pending_review'])) ?>"><span class="kpi-icon tone-warning"><?= icon('list-checks') ?></span><span><div class="kpi-value"><?= e($k['suggestions_pending']) ?></div><div class="kpi-label">Recomendaciones por validar</div><div class="kpi-meta">Requieren decisión del auditor</div></span></a>
</section>

<section class="card ai-card mb-3" data-dismissible="onboarding-v1" aria-label="Primeros pasos">
    <div class="card-header">
        <div class="ai-header"><span class="ai-glyph"><?= icon('compass') ?></span><div><h2>Primeros pasos con <?= e(app_name()) ?></h2><div class="sub">Recorrido recomendado para una auditoría asistida. Puede ocultar esta guía en cualquier momento.</div></div></div>
        <button type="button" class="btn btn-ghost btn-sm" data-dismiss aria-label="Ocultar la guía de primeros pasos"><?= icon('x') ?>Ocultar</button>
    </div>
    <div class="card-body">
        <ol class="steps">
            <li><strong>Cree o abra una auditoría</strong> y defina objetivo, alcance y criterios de referencia. <a href="<?= e(url('/audits')) ?>">Auditorías</a></li>
            <li><strong>Registre los riesgos</strong>: el nivel se calcula con la matriz probabilidad × impacto. <a href="<?= e(url('/risks')) ?>">Riesgos</a></li>
            <li><strong>Cargue evidencias</strong>: se validan, se almacenan con huella SHA-256 y se extrae su texto. <a href="<?= e(url('/evidence')) ?>">Evidencias</a></li>
            <li><strong>Ejecute análisis asistidos</strong> desde la ficha de un riesgo o evidencia, o desde el Centro de IA. <a href="<?= e(url('/ai')) ?>">Centro de IA</a></li>
            <li><strong>Revise y decida</strong> cada sugerencia (aceptar, modificar o rechazar) y marque el análisis como revisado.</li>
            <li><strong>Consulte el reporte preliminar</strong> y la trazabilidad de todas las decisiones. <a href="<?= e(url('/traceability')) ?>">Trazabilidad</a></li>
        </ol>
    </div>
</section>

<?php if (can('audits.create') || can('risks.manage') || can('evidence.manage') || can('ai.run')): ?>
<section class="card mb-3" aria-label="Acciones rápidas">
    <div class="card-body row" style="padding:14px 20px">
        <span class="label" style="margin-right:6px">Acciones rápidas</span>
        <?php if (can('audits.create')): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/audits/create')) ?>"><?= icon('clipboard-plus') ?>Crear auditoría</a><?php endif; ?>
        <?php if (can('risks.manage')): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/risks/create')) ?>"><?= icon('shield-plus') ?>Registrar riesgo</a><?php endif; ?>
        <?php if (can('evidence.manage')): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/evidence/create')) ?>"><?= icon('upload') ?>Cargar evidencia</a><?php endif; ?>
        <?php if (can('ai.run')): ?><a class="btn btn-ai btn-sm" href="<?= e(url('/ai')) ?>"><?= icon('sparkles') ?>Iniciar análisis</a><?php endif; ?>
    </div>
</section>
<?php endif; ?>

<div class="grid grid-2">
    <section class="card">
        <div class="card-header"><h2><?= icon('pie-chart') ?>Auditorías por estado</h2></div>
        <div class="card-body"><div class="chart-box"><canvas id="chart-audits" aria-label="Gráfico de auditorías por estado" role="img"></canvas></div></div>
    </section>
    <section class="card">
        <div class="card-header"><h2><?= icon('bar-chart-3') ?>Riesgos por nivel</h2><span class="sub">Matriz probabilidad × impacto</span></div>
        <div class="card-body"><div class="chart-box"><canvas id="chart-risks" aria-label="Gráfico de riesgos por nivel" role="img"></canvas></div></div>
    </section>
    <section class="card">
        <div class="card-header"><h2><?= icon('files') ?>Evidencias por categoría</h2></div>
        <div class="card-body"><div class="chart-box"><canvas id="chart-evidence" aria-label="Gráfico de evidencias por categoría" role="img"></canvas></div></div>
    </section>
    <section class="card">
        <div class="card-header"><h2><?= icon('trending-up') ?>Progreso de auditorías</h2><span class="sub">Calculado por criterios funcionales</span></div>
        <div class="card-body"><div class="chart-box"><canvas id="chart-progress" aria-label="Gráfico de progreso de auditorías" role="img"></canvas></div></div>
    </section>
</div>

<section class="card mt-3">
    <div class="card-header"><h2><?= icon('activity') ?>Actividad de los últimos 14 días</h2><span class="sub">Eventos registrados en la trazabilidad de sus auditorías</span></div>
    <div class="card-body"><div class="chart-box sm"><canvas id="chart-activity" aria-label="Gráfico de actividad diaria de los últimos 14 días" role="img"></canvas></div></div>
</section>

<div class="grid grid-main-side mt-3">
    <section class="card">
        <div class="card-header">
            <h2><?= icon('clipboard-list') ?>Auditorías recientes</h2>
            <a href="<?= e(url('/audits')) ?>" class="btn btn-ghost btn-sm">Ver todas<?= icon('arrow-right') ?></a>
        </div>
        <?php if (!$data['recent_audits']): ?>
            <?= View::partial('components/empty-state', ['icon' => 'clipboard-list', 'title' => 'Aún no hay auditorías', 'text' => 'Cree la primera auditoría para comenzar.', 'action' => can('audits.create') ? '<a class="btn btn-primary btn-sm" href="' . e(url('/audits/create')) . '">' . icon('plus') . 'Nueva auditoría</a>' : '']) ?>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Auditoría</th><th class="hide-sm">Responsable</th><th>Estado</th><th class="hide-sm">Periodo</th><th>Progreso</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($data['recent_audits'] as $a): ?>
                    <tr>
                        <td><a class="cell-title" href="<?= e(url('/audits/' . $a['id'])) ?>"><?= e(truncate($a['name'], 60)) ?></a><span class="cell-sub"><?= e($a['code']) ?> · <?= e($a['auditee_organization']) ?></span></td>
                        <td class="hide-sm"><?= e($a['responsible_name']) ?></td>
                        <td><?= status_badge(AuditStatus::class, $a['status']) ?></td>
                        <td class="hide-sm nowrap text-sm"><?= e(format_date($a['start_date'])) ?> – <?= e(format_date($a['end_date'])) ?></td>
                        <td><div class="progress-inline"><div class="progress" data-value="<?= e($a['progress']) ?>"><span></span></div><span class="pct"><?= e($a['progress']) ?>%</span></div></td>
                        <td class="actions"><a class="btn btn-secondary btn-xs" href="<?= e(url('/audits/' . $a['id'])) ?>">Abrir<?= icon('arrow-right') ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>
    <section class="card">
        <div class="card-header"><h2><?= icon('activity') ?>Actividad reciente</h2><?php if (can('logs.view')): ?><a href="<?= e(url('/traceability')) ?>" class="btn btn-ghost btn-sm">Trazabilidad</a><?php endif; ?></div>
        <div class="card-body" style="padding-top:6px;padding-bottom:6px"><?= View::partial('components/activity', ['events' => $data['activity']]) ?></div>
    </section>
</div>

<?= json_script('dashboard-charts', $data['charts']) ?>
