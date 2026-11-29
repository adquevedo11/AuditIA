<?php
use App\Core\View;
use App\Models\AnalysisStatus;
use App\Models\Catalog;

$typeIcon = ['risk' => 'shield-alert', 'evidence' => 'file-search', 'audit' => 'clipboard-check'];
?>
<div class="page-header">
    <div>
        <div class="eyebrow"><?= icon('sparkles') ?>Asistentes especializados</div>
        <h1>Centro de análisis IA</h1>
        <p>Ejecute agentes especializados, consulte qué analizaron, qué fuentes usaron y qué decidió el auditor. <strong>El agente procesa y propone; el auditor revisa, valida y decide.</strong></p>
    </div>
</div>

<?php if (is_demo_ai()): ?>
<div class="alert alert-warning mb-3"><?= icon('flask-conical') ?><div><strong>Modo demostración activo.</strong> No hay un proveedor de IA configurado. Los análisis los ejecuta un motor de simulación determinista basado en reglas explícitas y coincidencia léxica sobre los datos registrados. Ningún resultado se presenta como generado por un modelo de IA real. Para usar un proveedor real configure <span class="mono">AI_PROVIDER</span> y <span class="mono">AI_API_KEY</span> en el archivo .env.</div></div>
<?php endif; ?>

<section class="kpi-grid">
    <a class="kpi" href="<?= e(url('/ai')) ?>"><span class="kpi-icon tone-ai"><?= icon('sparkles') ?></span><span><div class="kpi-value"><?= e(array_sum($stats)) ?></div><div class="kpi-label">Análisis ejecutados</div></span></a>
    <a class="kpi" href="<?= e(url('/ai', ['status' => 'pending_review'])) ?>"><span class="kpi-icon tone-warning"><?= icon('user-check') ?></span><span><div class="kpi-value"><?= e($stats['pending_review'] ?? 0) ?></div><div class="kpi-label">Pendientes de revisión</div></span></a>
    <a class="kpi" href="<?= e(url('/ai', ['status' => 'reviewed'])) ?>"><span class="kpi-icon tone-success"><?= icon('check-check') ?></span><span><div class="kpi-value"><?= e($stats['reviewed'] ?? 0) ?></div><div class="kpi-label">Revisados por el auditor</div></span></a>
    <div class="kpi"><span class="kpi-icon tone-info"><?= icon('list-checks') ?></span><span><div class="kpi-value"><?= e($pendingSuggestions) ?></div><div class="kpi-label">Sugerencias por decidir</div></span></div>
    <a class="kpi" href="<?= e(url('/ai', ['status' => 'failed'])) ?>"><span class="kpi-icon tone-danger"><?= icon('alert-octagon') ?></span><span><div class="kpi-value"><?= e($stats['failed'] ?? 0) ?></div><div class="kpi-label">Con error</div></span></a>
</section>

<section class="card mb-3">
    <div class="card-header"><div><h2><?= icon('bot') ?>Agentes disponibles</h2><div class="sub">Cada agente es un componente desacoplado con prompt versionado, esquema de salida validado y sin herramientas de ejecución.</div></div></div>
    <div class="card-body">
        <div class="agent-grid">
            <?php foreach ($agents as $slug => $agent): $m = $agent->meta(); $row = $agentRows[$slug] ?? null; $active = $row && $row['status'] === 'active'; ?>
                <article class="agent-card">
                    <div class="row-between">
                        <span class="ai-glyph"><?= icon($typeIcon[$m['target_type']]) ?></span>
                        <?= $active ? badge('Activo', 'success') : badge('Inactivo', 'neutral') ?>
                    </div>
                    <h3><?= e($m['name']) ?></h3>
                    <p><?= e($m['description']) ?></p>
                    <div class="row text-xs muted"><span class="tag">v<?= e($m['version']) ?></span><span class="tag">Objetivo: <?= e(Catalog::TARGET_TYPES[$m['target_type']]) ?></span><span class="tag"><?= e((int) ($row['executions'] ?? 0)) ?> ejecuciones</span></div>
                    <?php if ($active && can('ai.run')): ?>
                        <button type="button" class="btn btn-ai btn-sm" data-modal-open="run-<?= e($slug) ?>"><?= icon('play') ?>Ejecutar</button>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header"><h2><?= icon('history') ?>Análisis realizados</h2></div>
    <form method="get" class="filters">
        <div class="field"><label for="f-audit">Auditoría</label><select id="f-audit" name="audit_id" data-autosubmit><option value="">Todas</option><?php foreach ($auditOptions as $a): ?><option value="<?= e($a['id']) ?>"<?= selected($a['id'], $filters['audit_id']) ?>><?= e($a['code']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="f-type">Tipo</label><select id="f-type" name="type" data-autosubmit><option value="">Todos</option><?php foreach (Catalog::ANALYSIS_TYPES as $k => [$l]): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['type']) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="f-status">Estado</label><select id="f-status" name="status" data-autosubmit><option value="">Todos</option><?php foreach (AnalysisStatus::options() as $k => $l): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['status']) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="f-mode">Modo</label><select id="f-mode" name="mode" data-autosubmit><option value="">Todos</option><option value="demo"<?= selected('demo', $filters['mode']) ?>>Demostración</option><option value="live"<?= selected('live', $filters['mode']) ?>>Proveedor real</option></select></div>
        <?php if (array_filter($filters)): ?><a href="<?= e(url('/ai')) ?>" class="btn btn-ghost">Limpiar</a><?php endif; ?>
    </form>
    <?php if (!$page['items']): ?>
        <?= View::partial('components/empty-state', ['icon' => 'sparkles', 'title' => 'Sin análisis', 'text' => 'Ejecute un agente para obtener un análisis preliminar.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>#</th><th>Análisis</th><th class="hide-sm">Auditoría</th><th class="hide-sm">Agente / modo</th><th>Estado</th><th class="hide-sm">Solicitado</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($page['items'] as $a): [$tl, $ti] = Catalog::ANALYSIS_TYPES[$a['analysis_type']]; ?>
            <tr>
                <td class="mono">#<?= e($a['id']) ?></td>
                <td><a class="cell-title" href="<?= e(url('/ai/analyses/' . $a['id'])) ?>"><?= icon($ti) ?> <?= e($tl) ?></a><span class="cell-sub"><?= e($a['target_label']) ?></span></td>
                <td class="hide-sm"><a class="text-sm" href="<?= e(url('/audits/' . $a['audit_id'])) ?>"><?= e($a['audit_code']) ?></a></td>
                <td class="hide-sm text-sm"><?= e($a['agent_name']) ?> <span class="muted">v<?= e($a['agent_version']) ?></span><span class="cell-sub"><?= $a['execution_mode'] === 'demo' ? 'Simulación determinista' : e($a['provider'] . ' · ' . $a['model']) ?> · <?= e($a['duration_ms'] !== null ? $a['duration_ms'] . ' ms' : '—') ?></span></td>
                <td><?= status_badge(AnalysisStatus::class, $a['status']) ?><?php if ($a['pending_suggestions']): ?><span class="cell-sub"><?= e($a['pending_suggestions']) ?> por decidir</span><?php endif; ?><?php if ($a['status'] === 'failed'): ?><span class="cell-sub" style="color:var(--danger)"><?= e(truncate($a['error_message'], 60)) ?></span><?php endif; ?></td>
                <td class="hide-sm text-sm"><?= e($a['requested_by_name']) ?><span class="cell-sub"><?= e(format_datetime($a['created_at'])) ?></span></td>
                <td class="actions"><a class="btn btn-secondary btn-xs" href="<?= e(url('/ai/analyses/' . $a['id'])) ?>"><?= $a['status'] === 'pending_review' ? 'Revisar' : 'Ver' ?></a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= View::partial('components/pagination', ['page' => $page]) ?>
    <?php endif; ?>
</section>

<?php if (can('ai.run')): foreach ($agents as $slug => $agent): $m = $agent->meta(); ?>
<dialog class="modal" id="run-<?= e($slug) ?>" aria-labelledby="run-<?= e($slug) ?>-title">
    <form method="post" action="<?= e(url('/ai/run')) ?>" data-ai-run>
        <?= csrf_field() ?>
        <input type="hidden" name="agent" value="<?= e($slug) ?>">
        <div class="modal-header"><h2 id="run-<?= e($slug) ?>-title"><?= e($m['name']) ?></h2><button type="button" class="icon-btn" data-modal-close aria-label="Cerrar"><?= icon('x') ?></button></div>
        <div class="modal-body stack" style="gap:14px">
            <p class="text-sm muted mb-0"><?= e($m['description']) ?></p>
            <div class="field">
                <label for="target-<?= e($slug) ?>"><?= e(Catalog::TARGET_TYPES[$m['target_type']]) ?> a analizar <span class="req">*</span></label>
                <div class="search-input"><?= icon('search') ?><input type="search" data-filter-select="target-<?= e($slug) ?>" placeholder="Filtrar por código o nombre…" aria-label="Filtrar elementos" maxlength="60"></div>
                <select id="target-<?= e($slug) ?>" name="target_id" required size="8">
                    <option value="">Seleccione…</option>
                    <?php foreach ($targets as $t): ?>
                        <?php if ($m['target_type'] === 'audit'): ?>
                            <option value="<?= e($t['audit']['id']) ?>"><?= e($t['audit']['code'] . ' · ' . truncate($t['audit']['name'], 70)) ?></option>
                        <?php else: $items = $m['target_type'] === 'risk' ? $t['risks'] : $t['evidence']; if (!$items) continue; ?>
                            <optgroup label="<?= e($t['audit']['code']) ?>">
                                <?php foreach ($items as $it): ?><option value="<?= e($it['id']) ?>"<?= selected($it['id'], ($preselect['agent'] ?? '') === $slug ? $preselect['target_id'] : '') ?>><?= e($it['code'] . ' · ' . truncate($it['name'], 70)) ?></option><?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <span class="hint">Solo se listan elementos de auditorías que admiten cambios.</span>
            </div>
            <div class="alert alert-ai"><?= icon('shield-check') ?><div>El orquestador construirá un contexto mínimo (elemento, auditoría, criterios y fragmentos relevantes). El contenido documental se trata como dato no confiable y el resultado quedará <strong>pendiente de su revisión</strong>.</div></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancelar</button><button type="submit" class="btn btn-ai" data-no-loading><?= icon('play') ?>Ejecutar análisis</button></div>
    </form>
</dialog>
<?php endforeach; endif; ?>
