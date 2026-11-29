<?php
use App\Core\View;
use App\Models\AuditStatus;
use App\Models\Catalog;

[$sl, $st] = Catalog::CRITERION_STATUS[$criterion['status']];
$actions = can('criteria.manage') ? '<a class="btn btn-secondary" href="' . e(url('/criteria/' . $criterion['id'] . '/edit')) . '">' . icon('pencil') . 'Editar</a>' : '';
?>
<?= View::partial('components/page-header', ['eyebrow' => ($criterion['source_code'] ?? 'Criterio interno') . ' · ' . $criterion['code'], 'eyebrowIcon' => 'list-checks', 'title' => $criterion['name'], 'actions' => $actions]) ?>
<div class="grid grid-main-side">
    <div class="stack">
        <section class="card">
            <div class="card-header"><h2><?= icon('info') ?>Ficha del criterio</h2><?= badge($sl, $st) ?></div>
            <div class="card-body">
                <dl class="dl">
                    <dt>Descripción</dt><dd><?= $criterion['description'] ? e_nl($criterion['description']) : '—' ?></dd>
                    <dt>Tipo</dt><dd><?= e(Catalog::label(Catalog::CRITERION_TYPES, $criterion['criterion_type'])) ?></dd>
                    <dt>Fuente</dt><dd><?php if ($criterion['source_id']): ?><a href="<?= e(url('/knowledge/sources/' . $criterion['source_id'])) ?>"><?= e($criterion['source_name']) ?></a><?php else: ?>Criterio interno<?php endif; ?></dd>
                    <dt>Versión</dt><dd><?= e($criterion['version'] ?: ($criterion['source_version'] ?? '—')) ?></dd>
                    <dt>Referencia</dt><dd><?= e($criterion['reference'] ?: '—') ?></dd>
                    <dt>Página / sección</dt><dd><?= e($criterion['section'] ?: '—') ?></dd>
                    <dt>Categoría</dt><dd><?= e($criterion['category'] ?: '—') ?></dd>
                    <dt>Ubicación de consulta</dt><dd><?= e($criterion['reference_location'] ?? '—') ?></dd>
                    <dt>Notas</dt><dd><?= $criterion['notes'] ? e_nl($criterion['notes']) : '—' ?></dd>
                </dl>
                <?php if (!empty($criterion['license_note'])): ?><div class="alert alert-info mt-3"><?= icon('copyright') ?><div><?= e($criterion['license_note']) ?></div></div><?php endif; ?>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><div><h2><?= icon('library') ?>Fragmentos autorizados</h2><div class="sub">Contenido disponible para la recuperación contextual (RAG).</div></div></div>
            <div class="card-body">
                <?php if (!$chunks): ?><p class="muted mb-0">Sin fragmentos. La ficha del criterio (nombre y descripción) también se usa en la recuperación.</p><?php endif; ?>
                <?php foreach ($chunks as $ch): ?><div class="ref"><div class="ref-head"><span><?= e($ch['section'] ?: 'Fragmento #' . $ch['chunk_index']) ?></span><span class="text-xs muted"><?= e($ch['token_count']) ?> palabras</span></div><p><?= e($ch['content']) ?></p></div><?php endforeach; ?>
            </div>
        </section>
    </div>
    <aside class="card">
        <div class="card-header"><h3><?= icon('clipboard-check') ?>Auditorías que lo usan</h3></div>
        <div class="card-body">
            <?php if (!$audits): ?><p class="muted mb-0 text-sm">No está asociado a auditorías visibles para usted.</p><?php endif; ?>
            <?php foreach ($audits as $a): ?><a class="dropdown-item" href="<?= e(url('/audits/' . $a['id'])) ?>"><span style="flex:1"><span class="mono text-sm"><?= e($a['code']) ?></span><span class="cell-sub" style="display:block;font-size:.72rem;color:var(--muted)"><?= e(truncate($a['name'], 50)) ?></span></span><?= status_badge(AuditStatus::class, $a['status']) ?></a><?php endforeach; ?>
        </div>
    </aside>
</div>
