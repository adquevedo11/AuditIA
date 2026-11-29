<?php
use App\Core\View;
use App\Models\Catalog;
use App\Models\RiskStatus;

$id = (int) $risk['id'];
$canStatus = can('risks.manage') || can('risks.validate');
?>
<div class="page-header">
    <div style="min-width:0">
        <div class="eyebrow"><?= icon('shield-alert') ?><span class="mono"><?= e($risk['code']) ?></span> · <a href="<?= e(url('/audits/' . $risk['audit_id'])) ?>"><?= e($risk['audit_code']) ?></a></div>
        <h1><?= e($risk['name']) ?></h1>
        <div class="row mt-2"><?= risk_level_badge($risk['level_label'], $risk['level_color'], (int) $risk['score']) ?><?= status_badge(RiskStatus::class, $risk['status']) ?><span class="tag"><?= e($risk['category']) ?></span></div>
    </div>
    <div class="page-actions">
        <?php if ($writable && can('risks.manage') && $risk['status'] !== 'closed'): ?><a class="btn btn-secondary" href="<?= e(url('/risks/' . $id . '/edit')) ?>"><?= icon('pencil') ?>Editar</a><?php endif; ?>
        <?php if ($writable && $canStatus): ?>
            <?= View::partial('components/status-actions', ['statusClass' => RiskStatus::class, 'current' => $risk['status'], 'action' => url('/risks/' . $id . '/status'), 'reasonFor' => ['validated', 'closed']]) ?>
        <?php endif; ?>
        <?php if ($writable && can('risks.manage') && !in_array($risk['status'], ['validated', 'closed'], true)): ?>
            <form method="post" action="<?= e(url('/risks/' . $id . '/delete')) ?>" data-confirm="El riesgo se eliminará de forma lógica (se conserva en la trazabilidad)." data-confirm-tone="danger" data-confirm-button="Eliminar">
                <?= csrf_field() ?><button class="btn btn-outline-danger" type="submit"><?= icon('trash-2') ?>Eliminar</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-main-side">
    <div class="stack">
        <section class="card">
            <div class="card-header"><h2><?= icon('file-text') ?>Descripción del riesgo</h2></div>
            <div class="card-body">
                <dl class="dl">
                    <dt>Descripción</dt><dd><?= $risk['description'] ? e_nl($risk['description']) : '<span class="muted">—</span>' ?></dd>
                    <dt>Activo o proceso</dt><dd><?= e($risk['asset_process'] ?: '—') ?></dd>
                    <dt>Amenaza</dt><dd><?= $risk['threat'] ? e_nl($risk['threat']) : '<span class="muted">No descrita</span>' ?></dd>
                    <dt>Vulnerabilidad</dt><dd><?= $risk['vulnerability'] ? e_nl($risk['vulnerability']) : '<span class="muted">No descrita</span>' ?></dd>
                    <dt>Consecuencia</dt><dd><?= $risk['consequence'] ? e_nl($risk['consequence']) : '<span class="muted">No descrita</span>' ?></dd>
                </dl>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h2><?= icon('wrench') ?>Tratamiento y seguimiento</h2></div>
            <div class="card-body">
                <dl class="dl">
                    <dt>Tratamiento</dt><dd><?= e(Catalog::label(Catalog::TREATMENTS, $risk['treatment'])) ?></dd>
                    <dt>Plan</dt><dd><?= $risk['treatment_plan'] ? e_nl($risk['treatment_plan']) : '<span class="muted">Sin plan documentado</span>' ?></dd>
                    <dt>Responsable</dt><dd><?= e($risk['responsible_name'] ?? '—') ?></dd>
                    <dt>Propietario</dt><dd><?= e($risk['risk_owner'] ?: '—') ?></dd>
                    <dt>Identificado</dt><dd><?= e(format_date($risk['identified_at'])) ?></dd>
                    <dt>Observaciones</dt><dd><?= $risk['observations'] ? e_nl($risk['observations']) : '—' ?></dd>
                </dl>
            </div>
        </section>
        <section class="card">
            <div class="card-header">
                <div><h2><?= icon('git-compare-arrows') ?>Criterios y evidencias relacionados</h2><div class="sub">Relaciones manuales y sugerencias de IA aceptadas por el auditor.</div></div>
                <?php if ($writable && can('relations.manage')): ?>
                <div class="row">
                    <button type="button" class="btn btn-secondary btn-sm" data-modal-open="rel-criterion"><?= icon('list-checks') ?>Asociar criterio</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-modal-open="rel-evidence"><?= icon('file-text') ?>Asociar evidencia</button>
                </div>
                <?php endif; ?>
            </div>
            <?= View::partial('components/relations-list', ['relations' => $relations, 'writable' => $writable]) ?>
        </section>
        <section class="card">
            <div class="card-header"><h2><?= icon('history') ?>Historial del riesgo</h2></div>
            <div class="card-body"><?= View::partial('components/activity', ['events' => $activity]) ?></div>
        </section>
    </div>
    <aside class="stack">
        <section class="card">
            <div class="card-header"><h2><?= icon('grid-3x3') ?>Evaluación</h2></div>
            <div class="card-body">
                <div class="risk-preview mb-3" style="--risk-color:<?= e($risk['level_color']) ?>">
                    <div class="score-box"><?= e($risk['score']) ?></div>
                    <div><strong><?= e($risk['level_label']) ?></strong><div class="text-sm muted">Probabilidad <?= e($risk['probability']) ?> × Impacto <?= e($risk['impact']) ?></div></div>
                </div>
                <?= View::partial('components/risk-matrix', ['grid' => $grid, 'levels' => $levels]) ?>
            </div>
        </section>
        <?= View::partial('components/ai-panel', ['agents' => $agents, 'targetId' => $id, 'analyses' => $analyses, 'writable' => $writable]) ?>
    </aside>
</div>

<?php if ($writable && can('relations.manage')): ?>
    <?= View::partial('components/relation-modal', ['id' => 'rel-criterion', 'table' => 'risk_criteria', 'title' => 'Asociar criterio al riesgo ' . $risk['code'], 'leftId' => $id, 'rightOptions' => $criteriaOptions, 'rightLabel' => 'Criterio']) ?>
    <?= View::partial('components/relation-modal', ['id' => 'rel-evidence', 'table' => 'risk_evidence', 'title' => 'Asociar evidencia al riesgo ' . $risk['code'], 'leftId' => $id, 'rightOptions' => $evidenceOptions, 'rightLabel' => 'Evidencia']) ?>
<?php endif; ?>
