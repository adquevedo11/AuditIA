<?php
use App\Core\View;
use App\Models\AnalysisStatus;
use App\Models\AuditStatus;
use App\Models\Catalog;
use App\Models\EvidenceStatus;
use App\Models\RelationStatus;
use App\Models\RiskStatus;

$id = (int) $audit['id'];
$base = '/audits/' . $id;
$pendingReviewAnalyses = count(array_filter($analyses, static fn ($a) => $a['status'] === 'pending_review'));
$risksWithoutEvidence = [];
foreach ($risks as $r) {
    $has = false;
    foreach ($relations as $rel) {
        if ($rel['rel_table'] === 'risk_evidence' && (int) $rel['left_id'] === (int) $r['id'] && $rel['status'] !== 'rejected') { $has = true; break; }
    }
    if (!$has) { $risksWithoutEvidence[] = $r['code']; }
}
$evidencePending = ($evidenceStatus['registered'] ?? 0) + ($evidenceStatus['pending_analysis'] ?? 0) + ($evidenceStatus['pending_review'] ?? 0);
$riskPending = ($riskStatus['identified'] ?? 0) + ($riskStatus['pending_review'] ?? 0);
$tabs = [
    'summary' => ['Resumen', 'layout-dashboard', null],
    'risks' => ['Riesgos', 'shield-alert', count($risks)],
    'evidence' => ['Evidencias', 'folder-open', count($evidence)],
    'criteria' => ['Criterios', 'list-checks', count($criteria)],
    'analyses' => ['Análisis IA', 'sparkles', count($analyses)],
    'relations' => ['Relaciones', 'git-compare-arrows', $allRelationsCount],
    'history' => ['Historial', 'history', null],
];
?>
<div class="page-header">
    <div style="min-width:0">
        <div class="eyebrow"><?= icon('clipboard-check') ?><span class="mono"><?= e($audit['code']) ?></span> · <?= e(Catalog::label(Catalog::AUDIT_TYPES, $audit['audit_type'])) ?></div>
        <h1><?= e($audit['name']) ?></h1>
        <div class="row mt-2 text-sm muted">
            <?= status_badge(AuditStatus::class, $audit['status']) ?>
            <span><?= icon('building-2') ?> <?php if ($audit['organization_id'] && can('organizations.view')): ?><a href="<?= e(url('/organizations/' . $audit['organization_id'])) ?>"><?= e($audit['auditee_organization']) ?></a><?php else: ?><?= e($audit['auditee_organization']) ?><?php endif; ?></span>
            <span><?= icon('user') ?> <?= e($audit['responsible_name']) ?></span>
            <span><?= icon('calendar') ?> <?= e(format_date($audit['start_date'])) ?> – <?= e(format_date($audit['end_date'])) ?></span>
        </div>
    </div>
    <div class="page-actions">
        <?php if (can('reports.view')): ?><a class="btn btn-secondary" href="<?= e(url($base . '/report')) ?>"><?= icon('file-text') ?>Reporte preliminar</a><a class="btn btn-secondary" href="<?= e(url($base . '/report/pdf')) ?>" aria-label="Descargar el reporte preliminar en PDF"><?= icon('file-down') ?>PDF</a><?php endif; ?>
        <?php if (can('audits.edit') && $writable): ?><a class="btn btn-secondary" href="<?= e(url($base . '/edit')) ?>"><?= icon('pencil') ?>Editar</a><?php endif; ?>
        <?php if (can('audits.status')): ?>
            <?= View::partial('components/status-actions', ['statusClass' => AuditStatus::class, 'current' => $audit['status'], 'action' => url($base . '/status'), 'reasonFor' => ['archived', 'completed', 'planning', 'in_progress']]) ?>
        <?php endif; ?>
    </div>
</div>

<section class="card mb-3">
    <div class="card-body row" style="gap:24px;padding:16px 20px">
        <div style="flex:1;min-width:220px">
            <div class="row-between text-sm mb-2"><strong>Progreso de la auditoría</strong><strong><?= e($progress['percent']) ?>%</strong></div>
            <div class="progress lg" data-value="<?= e($progress['percent']) ?>"><span></span></div>
        </div>
        <div class="row" style="gap:20px">
            <span class="text-sm"><strong class="kpi-value" style="font-size:1.2rem"><?= count($risks) ?></strong> riesgos</span>
            <span class="text-sm"><strong class="kpi-value" style="font-size:1.2rem"><?= count($evidence) ?></strong> evidencias</span>
            <span class="text-sm"><strong class="kpi-value" style="font-size:1.2rem"><?= count($criteria) ?></strong> criterios</span>
            <span class="text-sm"><strong class="kpi-value" style="font-size:1.2rem"><?= count($analyses) ?></strong> análisis</span>
            <span class="text-sm"><strong class="kpi-value" style="font-size:1.2rem;color:var(--warning)"><?= e($pendingSuggestions) ?></strong> decisiones pendientes</span>
        </div>
    </div>
</section>

<nav class="tabs" aria-label="Secciones de la auditoría">
    <?php foreach ($tabs as $key => [$label, $ico, $count]): ?>
        <a href="<?= e(url($base, ['tab' => $key === 'summary' ? null : $key])) ?>" class="<?= $tab === $key ? 'is-active' : '' ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= icon($ico) ?><?= e($label) ?><?php if ($count !== null): ?><span class="count"><?= e($count) ?></span><?php endif; ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'summary'): ?>
<div class="grid grid-main-side">
    <div class="stack">
        <?php if ($writable): ?>
        <section class="card">
            <div class="card-body row" style="padding:14px 20px">
                <span class="label">Acciones rápidas</span>
                <?php if (can('risks.manage')): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/risks/create', ['audit_id' => $id])) ?>"><?= icon('shield-plus') ?>Nuevo riesgo</a><?php endif; ?>
                <?php if (can('evidence.manage')): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/evidence/create', ['audit_id' => $id])) ?>"><?= icon('upload') ?>Cargar evidencia</a><?php endif; ?>
                <?php if (can('ai.run')): ?><a class="btn btn-ai btn-sm" href="<?= e(url($base, ['tab' => 'analyses'])) ?>"><?= icon('sparkles') ?>Ejecutar análisis</a><?php endif; ?>
                <a class="btn btn-ghost btn-sm" href="<?= e(url($base, ['tab' => 'criteria'])) ?>"><?= icon('list-checks') ?>Consultar criterios</a>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($evidencePending || $riskPending || $pendingReviewAnalyses || $risksWithoutEvidence || !$criteria || !$audit['objective'] || !$audit['scope']): ?>
        <section class="card">
            <div class="card-header"><h2><?= icon('bell-ring') ?>Alertas de la auditoría</h2></div>
            <div class="card-body">
                <?php if ($pendingReviewAnalyses): ?><div class="alert alert-ai"><?= icon('sparkles') ?><div><strong><?= e($pendingReviewAnalyses) ?> análisis de IA sin revisión</strong>Las propuestas no se aplican hasta que el auditor las decide. <a href="<?= e(url($base, ['tab' => 'analyses'])) ?>">Revisar</a></div></div><?php endif; ?>
                <?php if ($evidencePending): ?><div class="alert alert-warning"><?= icon('folder-clock') ?><div><strong><?= e($evidencePending) ?> evidencias pendientes</strong>Registradas, pendientes de análisis o de validación.</div></div><?php endif; ?>
                <?php if ($riskPending): ?><div class="alert alert-warning"><?= icon('shield-alert') ?><div><strong><?= e($riskPending) ?> riesgos pendientes</strong>Identificados sin analizar o pendientes de revisión.</div></div><?php endif; ?>
                <?php if ($risksWithoutEvidence): ?><div class="alert alert-info"><?= icon('unlink') ?><div><strong>Riesgos sin evidencia relacionada</strong><?= e(implode(', ', $risksWithoutEvidence)) ?></div></div><?php endif; ?>
                <?php if (!$criteria || !$audit['objective'] || !$audit['scope']): ?><div class="alert alert-info"><?= icon('info') ?><div><strong>Información de planificación incompleta</strong><?= !$criteria ? 'Sin criterios de referencia. ' : '' ?><?= !$audit['objective'] ? 'Sin objetivo. ' : '' ?><?= !$audit['scope'] ? 'Sin alcance.' : '' ?></div></div><?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <details class="card collapsible">
            <summary class="card-header"><h2><?= icon('info') ?>Información general</h2><span class="collapse-hint text-xs muted">Mostrar / ocultar <?= icon('chevron-down') ?></span></summary>
            <div class="card-body">
                <dl class="dl">
                    <dt>Objetivo</dt><dd><?= $audit['objective'] ? e_nl($audit['objective']) : '<span class="muted">No definido</span>' ?></dd>
                    <dt>Alcance</dt><dd><?= $audit['scope'] ? e_nl($audit['scope']) : '<span class="muted">No definido</span>' ?></dd>
                    <dt>Descripción</dt><dd><?= $audit['description'] ? e_nl($audit['description']) : '<span class="muted">—</span>' ?></dd>
                    <dt>Criterios (notas)</dt><dd><?= $audit['reference_notes'] ? e_nl($audit['reference_notes']) : '<span class="muted">—</span>' ?></dd>
                    <dt>Observaciones</dt><dd><?= $audit['observations'] ? e_nl($audit['observations']) : '<span class="muted">—</span>' ?></dd>
                    <dt>Creada por</dt><dd><?= e($audit['creator_name']) ?> · <?= e(format_datetime($audit['created_at'])) ?></dd>
                </dl>
            </div>
        </details>

        <div class="grid grid-2">
            <section class="card">
                <div class="card-header"><h2><?= icon('grid-3x3') ?>Matriz de riesgos</h2></div>
                <div class="card-body"><?= View::partial('components/risk-matrix', ['grid' => $matrix, 'levels' => $levels]) ?></div>
            </section>
            <section class="card">
                <div class="card-header"><h2><?= icon('gauge') ?>Cálculo del progreso</h2></div>
                <div class="card-body progress-breakdown">
                    <?php foreach ($progress['components'] as $c): ?>
                        <div class="item">
                            <div class="row-between"><span><?= e($c['label']) ?> <span class="muted">(peso <?= e($c['weight']) ?>)</span></span><strong><?= $c['applies'] ? e((int) round($c['ratio'] * 100)) . '%' : 'N/A' ?></strong></div>
                            <div class="progress" data-value="<?= e($c['applies'] ? (int) round($c['ratio'] * 100) : 0) ?>"><span></span></div>
                            <div class="text-xs muted mt-1"><?= e($c['detail']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </div>
    <aside class="stack">
        <section class="card">
            <div class="card-header"><h2><?= icon('users') ?>Equipo</h2></div>
            <div class="card-body">
                <?php foreach ($members as $m): ?>
                    <div class="row" style="padding:6px 0">
                        <span class="avatar sm"><?= e(initials($m['name'])) ?></span>
                        <span style="flex:1"><span class="text-sm" style="font-weight:600"><?= e($m['name']) ?></span><span class="cell-sub" style="display:block;font-size:.72rem;color:var(--muted)"><?= e(Catalog::label(Catalog::MEMBER_ROLES, $m['member_role'])) ?></span></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h2><?= icon('activity') ?>Actividad reciente</h2><a class="btn btn-ghost btn-sm" href="<?= e(url($base, ['tab' => 'history'])) ?>">Ver todo</a></div>
            <div class="card-body" style="padding-top:6px;padding-bottom:6px"><?= View::partial('components/activity', ['events' => $activity]) ?></div>
        </section>
    </aside>
</div>

<?php elseif ($tab === 'risks'): ?>
<section class="card">
    <div class="card-header">
        <h2><?= icon('shield-alert') ?>Riesgos de la auditoría</h2>
        <?php if ($writable && can('risks.manage')): ?><a class="btn btn-primary btn-sm" href="<?= e(url('/risks/create', ['audit_id' => $id])) ?>"><?= icon('plus') ?>Nuevo riesgo</a><?php endif; ?>
    </div>
    <?php if (!$risks): ?>
        <?= View::partial('components/empty-state', ['icon' => 'shield', 'title' => 'Sin riesgos registrados', 'text' => 'Registre los riesgos identificados para evaluarlos con la matriz de probabilidad e impacto.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Código</th><th>Riesgo</th><th class="hide-sm">Categoría</th><th>Nivel</th><th class="hide-sm">Tratamiento</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($risks as $r): ?>
            <tr>
                <td class="mono"><?= e($r['code']) ?></td>
                <td><a class="cell-title" href="<?= e(url('/risks/' . $r['id'])) ?>"><?= e($r['name']) ?></a><span class="cell-sub"><?= e($r['asset_process']) ?></span></td>
                <td class="hide-sm text-sm"><?= e($r['category']) ?></td>
                <td><?= risk_level_badge($r['level_label'], $r['level_color'], (int) $r['score']) ?></td>
                <td class="hide-sm text-sm"><?= e(Catalog::label(Catalog::TREATMENTS, $r['treatment'])) ?></td>
                <td><?= status_badge(RiskStatus::class, $r['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php elseif ($tab === 'evidence'): ?>
<section class="card">
    <div class="card-header">
        <h2><?= icon('folder-open') ?>Evidencias de la auditoría</h2>
        <?php if ($writable && can('evidence.manage')): ?><a class="btn btn-primary btn-sm" href="<?= e(url('/evidence/create', ['audit_id' => $id])) ?>"><?= icon('upload') ?>Cargar evidencia</a><?php endif; ?>
    </div>
    <?php if (!$evidence): ?>
        <?= View::partial('components/empty-state', ['icon' => 'folder', 'title' => 'Sin evidencias', 'text' => 'Cargue documentos, registros, enlaces o evidencias textuales.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Código</th><th>Evidencia</th><th class="hide-sm">Tipo</th><th class="hide-sm">Clasificación</th><th class="hide-sm">Obtenida</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($evidence as $ev): [$tl, $ti] = Catalog::EVIDENCE_TYPES[$ev['evidence_type']]; [$cl, $ct] = Catalog::CLASSIFICATIONS[$ev['classification']]; ?>
            <tr>
                <td class="mono"><?= e($ev['code']) ?></td>
                <td><a class="cell-title" href="<?= e(url('/evidence/' . $ev['id'])) ?>"><?= e($ev['name']) ?></a><span class="cell-sub"><?= e($ev['original_name'] ?: ($ev['external_url'] ? 'Enlace externo' : 'Contenido textual')) ?></span></td>
                <td class="hide-sm text-sm"><?= icon($ti) ?> <?= e($tl) ?></td>
                <td class="hide-sm"><?= badge($cl, $ct) ?></td>
                <td class="hide-sm text-sm"><?= e(format_date($ev['obtained_at'])) ?></td>
                <td><?= status_badge(EvidenceStatus::class, $ev['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php elseif ($tab === 'criteria'): ?>
<section class="card">
    <div class="card-header">
        <div><h2><?= icon('list-checks') ?>Criterios de referencia</h2><div class="sub">Criterios, controles y requisitos contra los que se audita.</div></div>
        <?php if ($writable && can('audits.edit')): ?>
        <form method="post" action="<?= e(url($base . '/criteria')) ?>" class="row">
            <?= csrf_field() ?>
            <label for="criterion_id" class="sr-only">Criterio a asociar</label>
            <select id="criterion_id" name="criterion_id" required style="max-width:340px">
                <option value="">Asociar criterio del catálogo…</option>
                <?php $assigned = array_column($criteria, 'id'); foreach ($criteriaOptions as $c): if (in_array($c['id'], $assigned)) continue; ?>
                    <option value="<?= e($c['id']) ?>"><?= e(($c['source_code'] ? $c['source_code'] . ' ' : '') . $c['code'] . ' · ' . $c['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary btn-sm" type="submit"><?= icon('plus') ?>Asociar</button>
        </form>
        <?php endif; ?>
    </div>
    <?php if (!$criteria): ?>
        <?= View::partial('components/empty-state', ['icon' => 'list-checks', 'title' => 'Sin criterios asociados', 'text' => 'Asocie criterios del catálogo para orientar el análisis y las relaciones.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Fuente</th><th>Código</th><th>Criterio</th><th class="hide-sm">Tipo</th><th class="hide-sm">Categoría</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($criteria as $c): ?>
            <tr>
                <td><span class="tag"><?= e($c['source_code'] ?? 'Interno') ?></span></td>
                <td class="mono"><?= e($c['code']) ?></td>
                <td><a class="cell-title" href="<?= e(url('/criteria/' . $c['id'])) ?>"><?= e($c['name']) ?></a><span class="cell-sub"><?= e(truncate($c['description'], 120)) ?></span></td>
                <td class="hide-sm text-sm"><?= e(Catalog::label(Catalog::CRITERION_TYPES, $c['criterion_type'])) ?></td>
                <td class="hide-sm text-sm"><?= e($c['category']) ?></td>
                <td class="actions">
                    <?php if ($writable && can('audits.edit')): ?>
                    <form method="post" action="<?= e(url($base . '/criteria/' . $c['id'] . '/detach')) ?>" data-confirm="Se desvinculará el criterio <?= e($c['code']) ?> de la auditoría." data-confirm-tone="danger" data-confirm-button="Desvincular">
                        <?= csrf_field() ?><button class="btn btn-ghost btn-xs" type="submit" aria-label="Desvincular"><?= icon('unlink') ?></button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php elseif ($tab === 'analyses'): ?>
<div class="grid grid-main-side">
    <section class="card">
        <div class="card-header"><h2><?= icon('sparkles') ?>Análisis de la auditoría</h2><a href="<?= e(url('/ai', ['audit_id' => $id])) ?>" class="btn btn-ghost btn-sm">Centro de IA<?= icon('arrow-right') ?></a></div>
        <?php if (!$analyses): ?>
            <?= View::partial('components/empty-state', ['icon' => 'sparkles', 'title' => 'Sin análisis', 'text' => 'Ejecute un análisis desde un riesgo, una evidencia o a nivel de auditoría.']) ?>
        <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>#</th><th>Tipo / elemento</th><th class="hide-sm">Agente</th><th>Estado</th><th class="hide-sm">Fecha</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($analyses as $a): ?>
                <tr>
                    <td class="mono">#<?= e($a['id']) ?></td>
                    <td><span class="cell-title"><?= e(Catalog::label(Catalog::ANALYSIS_TYPES, $a['analysis_type'])) ?></span><span class="cell-sub"><?= e($a['target_label']) ?></span></td>
                    <td class="hide-sm text-sm"><?= e($a['agent_name']) ?><span class="cell-sub"><?= $a['execution_mode'] === 'demo' ? 'Modo demostración' : e($a['model']) ?></span></td>
                    <td><?= status_badge(AnalysisStatus::class, $a['status']) ?><?php if ($a['pending_suggestions']): ?><span class="cell-sub"><?= e($a['pending_suggestions']) ?> por decidir</span><?php endif; ?></td>
                    <td class="hide-sm text-sm"><?= e(format_datetime($a['created_at'])) ?></td>
                    <td class="actions"><a class="btn btn-secondary btn-xs" href="<?= e(url('/ai/analyses/' . $a['id'])) ?>">Ver</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <aside class="stack">
        <?= View::partial('components/ai-panel', ['agents' => $auditAgents, 'targetId' => $id, 'analyses' => [], 'writable' => $writable]) ?>
        <div class="alert alert-info"><?= icon('info') ?><div>Los análisis de <strong>riesgos</strong> y <strong>evidencias</strong> se ejecutan desde la ficha de cada elemento o desde el Centro de análisis IA.</div></div>
    </aside>
</div>

<?php elseif ($tab === 'relations'): ?>
<section class="card">
    <div class="card-header">
        <div><h2><?= icon('git-compare-arrows') ?>Relaciones entre riesgos, evidencias y criterios</h2><div class="sub">Origen manual o sugerido por IA; solo las relaciones aceptadas o validadas cuentan como cobertura.</div></div>
        <?php if ($writable && can('relations.manage')): ?>
        <div class="row">
            <button type="button" class="btn btn-secondary btn-sm" data-modal-open="rel-re"><?= icon('plus') ?>Riesgo ↔ Evidencia</button>
            <button type="button" class="btn btn-secondary btn-sm" data-modal-open="rel-rc"><?= icon('plus') ?>Riesgo ↔ Criterio</button>
            <button type="button" class="btn btn-secondary btn-sm" data-modal-open="rel-ec"><?= icon('plus') ?>Evidencia ↔ Criterio</button>
        </div>
        <?php endif; ?>
    </div>
    <form method="get" class="filters">
        <input type="hidden" name="tab" value="relations">
        <div class="field"><label for="rf-table">Tipo</label>
            <select id="rf-table" name="table" data-autosubmit><option value="">Todas</option>
                <option value="risk_evidence"<?= selected('risk_evidence', $_GET['table'] ?? '') ?>>Riesgo ↔ Evidencia</option>
                <option value="risk_criteria"<?= selected('risk_criteria', $_GET['table'] ?? '') ?>>Riesgo ↔ Criterio</option>
                <option value="evidence_criteria"<?= selected('evidence_criteria', $_GET['table'] ?? '') ?>>Evidencia ↔ Criterio</option>
            </select></div>
        <div class="field"><label for="rf-origin">Origen</label>
            <select id="rf-origin" name="origin" data-autosubmit><option value="">Todos</option>
                <?php foreach (Catalog::RELATION_ORIGINS as $k => $o): ?><option value="<?= e($k) ?>"<?= selected($k, $_GET['origin'] ?? '') ?>><?= e($o[0]) ?></option><?php endforeach; ?>
            </select></div>
        <div class="field"><label for="rf-status">Estado</label>
            <select id="rf-status" name="status" data-autosubmit><option value="">Todos</option>
                <?php foreach (RelationStatus::options() as $k => $v): ?><option value="<?= e($k) ?>"<?= selected($k, $_GET['status'] ?? '') ?>><?= e($v) ?></option><?php endforeach; ?>
            </select></div>
    </form>
    <?= View::partial('components/relations-list', ['relations' => $relations, 'writable' => $writable]) ?>
</section>
<details class="card collapsible mt-3" open>
    <summary class="card-header"><h2><?= icon('network') ?>Vista gráfica de la cobertura</h2><span class="collapse-hint text-xs muted">Mostrar / ocultar <?= icon('chevron-down') ?></span></summary>
    <div class="card-body"><?= View::partial('components/relation-graph', ['risks' => $risks, 'evidence' => $evidence, 'criteria' => $criteria, 'relations' => $relations]) ?></div>
</details>
<?php if ($writable && can('relations.manage')):
    $riskOpts = array_map(static fn ($r) => ['id' => $r['id'], 'code' => $r['code'], 'name' => $r['name']], $risks);
    $evOpts = array_map(static fn ($e) => ['id' => $e['id'], 'code' => $e['code'], 'name' => $e['name']], $evidence); ?>
    <?= View::partial('components/relation-modal', ['id' => 'rel-re', 'table' => 'risk_evidence', 'title' => 'Relacionar riesgo y evidencia', 'leftOptions' => $riskOpts, 'leftLabel' => 'Riesgo', 'rightOptions' => $evOpts, 'rightLabel' => 'Evidencia']) ?>
    <?= View::partial('components/relation-modal', ['id' => 'rel-rc', 'table' => 'risk_criteria', 'title' => 'Relacionar riesgo y criterio', 'leftOptions' => $riskOpts, 'leftLabel' => 'Riesgo', 'rightOptions' => $criteriaOptions, 'rightLabel' => 'Criterio']) ?>
    <?= View::partial('components/relation-modal', ['id' => 'rel-ec', 'table' => 'evidence_criteria', 'title' => 'Relacionar evidencia y criterio', 'leftOptions' => $evOpts, 'leftLabel' => 'Evidencia', 'rightOptions' => $criteriaOptions, 'rightLabel' => 'Criterio']) ?>
<?php endif; ?>

<?php else: ?>
<section class="card">
    <div class="card-header"><div><h2><?= icon('history') ?>Historial de la auditoría</h2><div class="sub">Últimos 100 eventos registrados en la trazabilidad para esta auditoría.</div></div>
        <?php if (can('logs.view')): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/traceability', ['audit_id' => $id])) ?>">Consulta avanzada<?= icon('arrow-right') ?></a><?php endif; ?></div>
    <div class="card-body"><?= View::partial('components/activity', ['events' => $activity]) ?></div>
</section>
<?php endif; ?>
