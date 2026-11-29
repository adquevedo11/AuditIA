<?php
/**
 * Panel de análisis IA para un elemento: ejecutar agente + historial.
 * Variables: $agents (AgentInterface[]), $targetId, $analyses, $writable
 */
use App\Models\AnalysisStatus;
?>
<section class="card ai-card">
    <div class="card-header">
        <div class="ai-header"><span class="ai-glyph"><?= icon('sparkles') ?></span><div><h3>Análisis asistido</h3><div class="sub">El agente propone; usted revisa y decide.</div></div></div>
        <?= is_demo_ai() ? badge('Modo demostración', 'warning', 'flask-conical') : badge('Proveedor real', 'success', 'plug') ?>
    </div>
    <div class="card-body">
        <?php if ($writable && can('ai.run')): ?>
            <?php foreach ($agents as $agent): $m = $agent->meta(); ?>
                <form method="post" action="<?= e(url('/ai/run')) ?>" data-ai-run class="mb-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="agent" value="<?= e($m['slug']) ?>">
                    <input type="hidden" name="target_id" value="<?= e($targetId) ?>">
                    <button type="submit" class="btn btn-ai btn-block" data-no-loading><?= icon('wand-sparkles') ?>Ejecutar <?= e(mb_strtolower($m['name'])) ?></button>
                </form>
            <?php endforeach; ?>
            <p class="text-xs muted mb-0"><?= is_demo_ai() ? 'Modo demostración: el resultado lo calcula un motor de reglas determinista sobre los datos registrados; no se ejecuta un modelo de IA.' : 'Se enviará un contexto minimizado al proveedor configurado.' ?></p>
        <?php elseif (!$writable): ?>
            <p class="text-sm muted mb-0">La auditoría no admite nuevos análisis en su estado actual.</p>
        <?php endif; ?>
        <?php if ($analyses): ?>
            <div class="dropdown-sep" style="margin:14px 0"></div>
            <div class="label mb-2">Historial de análisis</div>
            <?php foreach ($analyses as $a): ?>
                <a href="<?= e(url('/ai/analyses/' . $a['id'])) ?>" class="dropdown-item" style="padding:8px 6px">
                    <?= icon('file-search') ?>
                    <span style="flex:1;min-width:0"><span class="text-sm">#<?= e($a['id']) ?> · <?= e(format_datetime($a['created_at'])) ?></span><span class="cell-sub" style="display:block;font-size:.72rem;color:var(--muted)"><?= e($a['agent_name']) ?><?= $a['pending_suggestions'] ? ' · ' . e($a['pending_suggestions']) . ' pendientes' : '' ?></span></span>
                    <?= status_badge(AnalysisStatus::class, $a['status']) ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
