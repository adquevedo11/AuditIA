<?php
use App\Core\View;
use App\Models\AnalysisStatus;
use App\Models\Catalog;
use App\Models\SuggestionStatus;

$id = (int) $analysis['id'];
[$typeLabel, $typeIcon] = Catalog::ANALYSIS_TYPES[$analysis['analysis_type']];
$isDemo = $analysis['execution_mode'] === 'demo';
$canDecide = $writable && can('ai.review') && $analysis['status'] === 'pending_review';
$pending = count(array_filter($suggestions, static fn ($s) => $s['status'] === 'pending'));
$sevIcon = ['warning' => 'shield-alert', 'attention' => 'alert-triangle', 'info' => 'info'];
$actionLabels = ['accept' => 'Aceptó', 'modify' => 'Modificó', 'reject' => 'Rechazó', 'comment' => 'Comentó', 'mark_reviewed' => 'Marcó como revisado', 'rerun' => 'Solicitó nuevo análisis'];
$list = static function (array $items, string $empty) {
    if (!$items) { return '<p class="muted text-sm mb-0">' . e($empty) . '</p>'; }
    return '<ul class="bullet-list">' . implode('', array_map(static fn ($i) => '<li>' . e($i) . '</li>', $items)) . '</ul>';
};
?>
<div class="page-header">
    <div style="min-width:0">
        <div class="eyebrow"><?= icon($typeIcon) ?><?= e($typeLabel) ?> · Análisis #<?= e($id) ?></div>
        <h1><?= e($analysis['target_label']) ?></h1>
        <div class="row mt-2">
            <?= status_badge(AnalysisStatus::class, $analysis['status']) ?>
            <?= $isDemo ? badge('Modo demostración · simulación', 'warning', 'flask-conical') : badge('Proveedor real · ' . $analysis['model'], 'success', 'plug') ?>
            <?= badge('Requiere revisión humana', 'ai', 'user-check') ?>
        </div>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e($targetUrl) ?>"><?= icon('arrow-up-right') ?>Ir al elemento</a>
        <?php if ($writable && can('ai.run') && !in_array($analysis['status'], ['pending', 'running'], true)): ?>
            <form method="post" action="<?= e(url('/ai/analyses/' . $id . '/rerun')) ?>" data-ai-run data-confirm="Se ejecutará un nuevo análisis del mismo elemento, vinculado a este. El actual se conserva." data-confirm-button="Ejecutar">
                <?= csrf_field() ?><button type="submit" class="btn btn-secondary" data-no-loading><?= icon('refresh-cw') ?>Solicitar nuevo análisis</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($isDemo): ?>
    <div class="alert alert-warning mb-3"><?= icon('flask-conical') ?><div><strong>Resultado de simulación (modo demostración).</strong> Este análisis lo generó el motor determinista del agente a partir de reglas explícitas y coincidencia léxica sobre los datos registrados. No se ejecutó ningún modelo de IA ni se envió información a terceros.</div></div>
<?php endif; ?>

<?php if (in_array($analysis['status'], ['pending', 'running'], true)): $steps = json_decode((string) $analysis['progress'], true) ?: []; ?>
    <section class="card ai-card" data-analysis-runner data-status="<?= e($analysis['status']) ?>"
             data-execute-url="<?= e(url('/ai/analyses/' . $id . '/execute')) ?>" data-status-url="<?= e(url('/ai/analyses/' . $id . '/status')) ?>"
             data-csrf="<?= e(csrf_token()) ?>" aria-live="polite">
        <div class="card-header"><div class="ai-header"><span class="ai-glyph"><?= icon('loader') ?></span><div><h2>Análisis en curso</h2><div class="sub">El orquestador ejecuta el análisis en segundo plano. Esta página se actualiza sola al terminar.</div></div></div></div>
        <div class="card-body">
            <ol class="progress-steps">
                <?php foreach ($steps as $key => $s): ?>
                    <li data-step="<?= e($key) ?>" class="is-<?= e($s['status']) ?>"><span class="step-dot"></span><span class="step-label"><?= e($s['label']) ?></span><span class="step-state text-xs muted"></span></li>
                <?php endforeach; ?>
            </ol>
            <noscript>
                <form method="post" action="<?= e(url('/ai/analyses/' . $id . '/execute')) ?>" class="mt-3"><?= csrf_field() ?><button type="submit" class="btn btn-ai"><?= icon('play') ?>Ejecutar ahora</button></form>
            </noscript>
            <p class="text-xs muted mt-2 mb-0">Si cierra esta página, el análisis puede completarse con el worker de consola (<span class="mono">php bin/console ai:work</span>).</p>
        </div>
    </section>
<?php elseif ($analysis['status'] === 'failed'): ?>
    <div class="alert alert-danger"><?= icon('alert-octagon') ?><div><strong>El análisis no pudo completarse</strong>Código: <span class="mono"><?= e($analysis['error_code']) ?></span> — <?= e($analysis['error_message']) ?></div></div>
<?php else: ?>

<div class="grid grid-main-side">
    <div class="stack">
        <section class="card ai-card">
            <div class="card-header"><div class="ai-header"><span class="ai-glyph"><?= icon('sparkles') ?></span><div><h2>Resumen preliminar</h2><div class="sub">Propuesta del agente — no constituye una conclusión de auditoría.</div></div></div></div>
            <div class="card-body"><p class="prose mb-0"><?= e_nl($result['summary'] ?? '') ?></p></div>
        </section>

        <?php if (!empty($result['observations']) || !empty($result['inconsistencies'])): ?>
        <section class="card">
            <div class="card-header"><h2><?= icon('eye') ?>Observaciones e inconsistencias</h2></div>
            <div class="card-body">
                <?php foreach ($result['observations'] ?? [] as $o): ?>
                    <div class="obs sev-<?= e($o['severity']) ?>"><?= icon($sevIcon[$o['severity']] ?? 'info') ?><div><span class="sr-only">Severidad <?= e($o['severity']) ?>: </span><?= e($o['text']) ?></div></div>
                <?php endforeach; ?>
                <?php foreach ($result['inconsistencies'] ?? [] as $i): ?>
                    <div class="obs sev-attention"><?= icon('git-pull-request-closed') ?><div><strong>Posible inconsistencia:</strong> <?= e($i) ?></div></div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php if (!empty($result['draft_sections'])): ?>
        <section class="card">
            <div class="card-header"><div><h2><?= icon('file-pen') ?>Borrador de consolidación</h2><div class="sub">BORRADOR sujeto a revisión: organiza solo información revisada por el auditor.</div></div></div>
            <div class="card-body">
                <?php foreach ($result['draft_sections'] as $s): ?><h3 class="mt-2 mb-2"><?= e($s['title']) ?></h3><p class="prose"><?= e_nl($s['content']) ?></p><?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <section class="card">
            <div class="card-header">
                <div><h2><?= icon('list-checks') ?>Sugerencias para su decisión</h2><div class="sub">Cada sugerencia se acepta, modifica o rechaza individualmente. Nada se aplica sin su decisión. Por trazabilidad, una decisión registrada no se puede deshacer; si acepta una relación por error, puede eliminarla después desde la pestaña Relaciones (queda registrado).</div></div>
                <?= $pending ? badge($pending . ' pendientes', 'warning', 'clock') : badge('Todas decididas', 'success', 'check') ?>
            </div>
            <div class="card-body">
                <?php if (!$suggestions): ?><p class="muted mb-0">El agente no generó sugerencias accionables.</p><?php endif; ?>
                <?php foreach ($suggestions as $s): $payload = json_decode((string) $s['payload'], true) ?: []; $mod = json_decode((string) $s['modified_payload'], true) ?: []; ?>
                    <article class="suggestion<?= $s['status'] !== 'pending' ? ' is-decided' : '' ?>">
                        <div class="suggestion-head">
                            <div>
                                <?= $s['suggestion_type'] === 'relationship' ? badge('Relación sugerida', 'ai', 'git-compare-arrows') : badge('Recomendación', 'primary', 'lightbulb') ?>
                                <?php if ($s['suggestion_type'] === 'relationship'): ?><span class="tag"><?= e(Catalog::label(Catalog::RELATION_TYPES[$payload['relation']] ?? [], $mod['relation_type'] ?? $payload['relation_type'])) ?></span><?php endif; ?>
                                <div class="suggestion-title mt-1"><?= e($s['title']) ?></div>
                                <?php if ($s['detail']): ?><div class="suggestion-detail"><?= e($s['detail']) ?></div><?php endif; ?>
                            </div>
                            <?= status_badge(SuggestionStatus::class, $s['status']) ?>
                        </div>
                        <?php if ($s['status'] !== 'pending'): ?>
                            <div class="suggestion-decision"><?= icon('user-check') ?> <?= e(SuggestionStatus::label($s['status'])) ?> por <strong><?= e($s['decided_by_name']) ?></strong> el <?= e(format_datetime($s['decided_at'])) ?><?= isset($mod['text']) ? ' · Texto final: «' . e($mod['text']) . '»' : '' ?><?= $s['auditor_note'] ? ' · Nota: ' . e($s['auditor_note']) : '' ?></div>
                        <?php elseif ($canDecide): ?>
                            <div class="suggestion-actions">
                                <form method="post" action="<?= e(url('/ai/suggestions/' . $s['id'] . '/decide')) ?>">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="accept">
                                    <button type="submit" class="btn btn-success btn-xs"><?= icon('check') ?>Aceptar</button>
                                </form>
                                <button type="button" class="btn btn-secondary btn-xs" data-modal-open="modify-<?= e($s['id']) ?>"><?= icon('pencil') ?>Modificar</button>
                                <form method="post" action="<?= e(url('/ai/suggestions/' . $s['id'] . '/decide')) ?>" data-confirm="Rechazará esta sugerencia. Indique el motivo: quedará registrado." data-confirm-title="Rechazar sugerencia" data-confirm-reason="note" data-confirm-reason-label="Motivo del rechazo (obligatorio)" data-confirm-tone="danger" data-confirm-button="Rechazar">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="reject">
                                    <button type="submit" class="btn btn-outline-danger btn-xs"><?= icon('x') ?>Rechazar</button>
                                </form>
                            </div>
                            <dialog class="modal" id="modify-<?= e($s['id']) ?>" aria-labelledby="modify-<?= e($s['id']) ?>-t">
                                <form method="post" action="<?= e(url('/ai/suggestions/' . $s['id'] . '/decide')) ?>">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="modify">
                                    <div class="modal-header"><h2 id="modify-<?= e($s['id']) ?>-t">Modificar sugerencia</h2><button type="button" class="icon-btn" data-modal-close aria-label="Cerrar"><?= icon('x') ?></button></div>
                                    <div class="modal-body stack" style="gap:14px">
                                        <p class="text-sm"><?= e($s['title']) ?></p>
                                        <?php if ($s['suggestion_type'] === 'relationship'): ?>
                                            <div class="field"><label for="rt-<?= e($s['id']) ?>">Tipo de relación</label>
                                                <select id="rt-<?= e($s['id']) ?>" name="relation_type" required>
                                                    <?php foreach (Catalog::RELATION_TYPES[$payload['relation']] as $k => $l): ?><option value="<?= e($k) ?>"<?= selected($k, $payload['relation_type']) ?>><?= e($l) ?></option><?php endforeach; ?>
                                                </select></div>
                                        <?php else: ?>
                                            <div class="field"><label for="tx-<?= e($s['id']) ?>">Texto de la recomendación</label><textarea id="tx-<?= e($s['id']) ?>" name="text" required minlength="5" maxlength="2000" rows="4"><?= e($payload['text'] ?? $s['title']) ?></textarea></div>
                                        <?php endif; ?>
                                        <div class="field"><label for="nt-<?= e($s['id']) ?>">Nota del auditor</label><textarea id="nt-<?= e($s['id']) ?>" name="note" maxlength="2000" rows="2"></textarea></div>
                                    </div>
                                    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancelar</button><button type="submit" class="btn btn-primary"><?= icon('check') ?>Aceptar con cambios</button></div>
                                </form>
                            </dialog>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="grid grid-2">
            <section class="card"><div class="card-header"><h3><?= icon('file-question') ?>Información faltante</h3></div><div class="card-body"><?= $list($result['missing_information'] ?? [], 'No se identificó información faltante.') ?></div></section>
            <section class="card"><div class="card-header"><h3><?= icon('message-circle-question') ?>Preguntas para el auditor</h3></div><div class="card-body"><?= $list($result['questions'] ?? [], 'Sin preguntas.') ?></div></section>
        </div>
        <?php if (!empty($result['relevant_elements'])): ?>
            <section class="card"><div class="card-header"><h3><?= icon('highlighter') ?>Elementos relevantes identificados</h3></div><div class="card-body"><?= $list($result['relevant_elements'], '') ?></div></section>
        <?php endif; ?>

        <section class="card">
            <div class="card-header"><div><h2><?= icon('quote') ?>Referencias recuperadas</h2><div class="sub">Fragmentos de la base de conocimiento incluidos en el contexto. Las marcadas como citadas fueron utilizadas por el agente.</div></div></div>
            <div class="card-body">
                <?php if (!$references): ?><p class="muted mb-0">No se recuperaron referencias relevantes: el agente no dispuso de contexto normativo para este análisis.</p><?php endif; ?>
                <?php foreach ($references as $r): ?>
                    <div class="ref<?= $r['cited_by_agent'] ? ' is-cited' : '' ?>">
                        <div class="ref-head"><span><?= e($r['reference_label']) ?></span><span class="row"><?= $r['cited_by_agent'] ? badge('Citada', 'ai', 'quote') : badge('Recuperada', 'neutral') ?></span></div>
                        <p><?= e($r['fragment']) ?></p>
                        <div class="text-xs muted mt-1">Fuente <?= e($r['source_code'] ?? '—') ?><?= $r['source_version'] ? ' · versión ' . e($r['source_version']) : '' ?> · relevancia léxica <?= e($r['relevance_score']) ?> · recuperada <?= e(format_datetime($r['retrieved_at'])) ?><?php if ($r['criterion_id']): ?> · <a href="<?= e(url('/criteria/' . $r['criterion_id'])) ?>">ver criterio</a><?php endif; ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3><?= icon('triangle-alert') ?>Limitaciones del análisis</h3></div>
            <div class="card-body">
                <?= $list($result['limitations'] ?? [], 'Sin limitaciones declaradas.') ?>
                <div class="alert alert-info mt-2"><?= icon('info') ?><div><strong>Indicador de confianza:</strong> <?= e($result['confidence_note'] ?? 'No disponible.') ?></div></div>
            </div>
        </section>
    </div>

    <aside class="stack">
        <section class="card">
            <div class="card-header"><h3><?= icon('user-check') ?>Revisión del auditor</h3></div>
            <div class="card-body">
                <?php if ($analysis['status'] === 'reviewed'): ?>
                    <div class="alert alert-success"><?= icon('check-check') ?><div><strong>Revisado</strong>por <?= e($analysis['reviewed_by_name']) ?> el <?= e(format_datetime($analysis['reviewed_at'])) ?></div></div>
                <?php elseif ($canDecide): ?>
                    <form method="post" action="<?= e(url('/ai/analyses/' . $id . '/reviewed')) ?>" class="mb-3" data-confirm="Marcará el análisis como revisado. Esta decisión queda registrada y cierra la revisión." data-confirm-button="Marcar como revisado">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-success btn-block"<?= $pending ? ' disabled title="Decida primero todas las sugerencias"' : '' ?>><?= icon('check-check') ?>Marcar como revisado</button>
                        <?php if ($pending): ?><p class="text-xs muted mt-1 mb-0">Decida las <?= e($pending) ?> sugerencias pendientes para cerrar la revisión.</p><?php endif; ?>
                    </form>
                <?php endif; ?>
                <?php if ($writable && can('ai.review')): ?>
                    <form method="post" action="<?= e(url('/ai/analyses/' . $id . '/comment')) ?>">
                        <?= csrf_field() ?>
                        <div class="field"><label for="comment">Registrar observación</label><textarea id="comment" name="comment" required minlength="3" maxlength="2000" rows="3"></textarea></div>
                        <button type="submit" class="btn btn-secondary btn-sm mt-2"><?= icon('message-square-plus') ?>Guardar observación</button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3><?= icon('scroll-text') ?>Registro de decisiones</h3></div>
            <div class="card-body">
                <?php if (!$reviews): ?><p class="muted text-sm mb-0">Aún no hay decisiones registradas.</p><?php endif; ?>
                <ul class="timeline">
                    <?php foreach ($reviews as $rv): ?>
                        <li>
                            <span class="t-icon tone-<?= in_array($rv['action'], ['accept', 'mark_reviewed'], true) ? 'success' : ($rv['action'] === 'reject' ? 'danger' : 'primary') ?>"><?= icon(['accept' => 'check', 'modify' => 'pencil', 'reject' => 'x', 'comment' => 'message-square', 'mark_reviewed' => 'check-check', 'rerun' => 'refresh-cw'][$rv['action']]) ?></span>
                            <div class="t-body">
                                <div><strong><?= e($rv['user_name']) ?></strong> <?= e(mb_strtolower($actionLabels[$rv['action']])) ?><?= $rv['element_label'] ? ': ' . e(truncate($rv['element_label'], 70)) : '' ?></div>
                                <?php if ($rv['previous_state'] !== $rv['new_state']): ?><div class="t-meta"><?= e($rv['previous_state']) ?> → <?= e($rv['new_state']) ?></div><?php endif; ?>
                                <?php if ($rv['comment']): ?><div class="text-sm">«<?= e($rv['comment']) ?>»</div><?php endif; ?>
                                <div class="t-meta"><?= e(format_datetime($rv['created_at'])) ?></div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3><?= icon('cpu') ?>Ejecución y contexto</h3></div>
            <div class="card-body">
                <dl class="dl stacked text-sm">
                    <dt>Auditoría</dt><dd><a href="<?= e(url('/audits/' . $analysis['audit_id'])) ?>"><?= e($analysis['audit_code']) ?></a></dd>
                    <dt>Agente</dt><dd><?= e($analysis['agent_name']) ?> · v<?= e($analysis['agent_version']) ?></dd>
                    <dt>Proveedor / modelo</dt><dd><?= e($analysis['provider']) ?> · <?= e($analysis['model']) ?></dd>
                    <dt>Solicitado por</dt><dd><?= e($analysis['requested_by_name']) ?> · <?= e(format_datetime($analysis['created_at'])) ?></dd>
                    <dt>Duración / intentos</dt><dd><?= e($analysis['duration_ms']) ?> ms · <?= e($analysis['attempts']) ?> intento(s)<?= $analysis['tokens_in'] ? ' · ' . e($analysis['tokens_in']) . ' / ' . e($analysis['tokens_out']) . ' tokens' : '' ?></dd>
                    <dt>Contexto enviado</dt><dd><?= e($snapshot['context_items']['risks'] ?? 0) ?> riesgos, <?= e($snapshot['context_items']['evidence'] ?? 0) ?> evidencias, <?= e($snapshot['context_items']['criteria'] ?? 0) ?> criterios<?= !empty($snapshot['untrusted_text_chars']) ? ', ' . e($snapshot['untrusted_text_chars']) . ' caracteres de contenido no confiable' : '' ?></dd>
                    <dt>Inyección de instrucciones</dt><dd><?= !empty($snapshot['injection_patterns_detected']) ? badge($snapshot['injection_patterns_detected'] . ' patrón(es) detectado(s) y neutralizado(s)', 'danger', 'shield-alert') : badge('No detectada', 'success', 'shield-check') ?></dd>
                    <dt>Recuperación</dt><dd class="mono"><?= e($snapshot['retrieval_strategy'] ?? '—') ?></dd>
                    <?php if ($analysis['parent_id']): ?><dt>Reanálisis de</dt><dd><a href="<?= e(url('/ai/analyses/' . $analysis['parent_id'])) ?>">Análisis #<?= e($analysis['parent_id']) ?></a></dd><?php endif; ?>
                    <dt>Identificador</dt><dd class="mono text-xs"><?= e($analysis['uuid']) ?></dd>
                </dl>
            </div>
        </section>
    </aside>
</div>
<?php endif; ?>
