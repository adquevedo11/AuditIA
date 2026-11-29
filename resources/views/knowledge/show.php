<?php
use App\Core\View;
use App\Models\Catalog;

$actions = '';
if (can('knowledge.manage')) {
    $actions .= '<a class="btn btn-secondary" href="' . e(url('/knowledge/sources/' . $source['id'] . '/edit')) . '">' . icon('pencil') . 'Editar</a>';
    $actions .= '<button type="button" class="btn btn-primary" data-modal-open="fragment-modal">' . icon('plus') . 'Añadir contenido autorizado</button>';
}
if (can('criteria.manage')) {
    $actions .= '<a class="btn btn-secondary" href="' . e(url('/criteria/create', ['source_id' => $source['id']])) . '">' . icon('list-plus') . 'Nuevo criterio</a>';
}
?>
<?= View::partial('components/page-header', ['eyebrow' => Catalog::label(Catalog::SOURCE_TYPES, $source['source_type']), 'eyebrowIcon' => 'library', 'title' => $source['name'], 'subtitle' => trim(($source['code'] ?? '') . ($source['version'] ? ' · versión ' . $source['version'] : '')), 'actions' => $actions]) ?>
<div class="grid grid-main-side">
    <div class="stack">
        <section class="card">
            <div class="card-header"><div><h2><?= icon('puzzle') ?>Fragmentos autorizados (<?= count($chunks) ?>)</h2><div class="sub">Fragmentos con metadatos (criterio, sección, palabras clave) disponibles para la recuperación.</div></div></div>
            <div class="card-body">
                <?php if (!$chunks): ?><?= View::partial('components/empty-state', ['icon' => 'puzzle', 'title' => 'Sin fragmentos', 'text' => 'Incorpore contenido propio o autorizado para enriquecer el contexto de los agentes.']) ?><?php endif; ?>
                <?php foreach ($chunks as $ch): ?>
                    <div class="ref">
                        <div class="ref-head">
                            <span><?= $ch['criterion_code'] ? e($ch['criterion_code'] . ' · ' . $ch['criterion_name']) : e($ch['section'] ?: 'General') ?></span>
                            <?php if (can('knowledge.manage')): ?>
                            <form method="post" action="<?= e(url('/knowledge/fragments/' . $ch['id'] . '/delete')) ?>" data-confirm="Se eliminará el fragmento de la base de conocimiento." data-confirm-tone="danger" data-confirm-button="Eliminar">
                                <?= csrf_field() ?><button type="submit" class="btn btn-ghost btn-xs" aria-label="Eliminar fragmento"><?= icon('trash-2') ?></button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <p><?= e($ch['content']) ?></p>
                        <div class="text-xs muted mt-1"><?= icon('tags') ?> <?= e($ch['keywords']) ?> · <?= e($ch['token_count']) ?> palabras · SHA-256 <?= e(substr($ch['content_hash'], 0, 12)) ?>…</div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
    <aside class="stack">
        <section class="card">
            <div class="card-header"><h3><?= icon('info') ?>Ficha de la fuente</h3><?= $source['status'] === 'active' ? badge('Activa', 'success') : badge('Inactiva', 'neutral') ?></div>
            <div class="card-body">
                <dl class="dl stacked">
                    <dt>Editor</dt><dd><?= e($source['publisher'] ?: '—') ?></dd>
                    <dt>Descripción</dt><dd><?= $source['description'] ? e_nl($source['description']) : '—' ?></dd>
                    <dt>Ubicación de consulta</dt><dd><?= e($source['reference_location'] ?: '—') ?></dd>
                    <dt>Derechos / licencia</dt><dd><?= e($source['license_note'] ?: '—') ?></dd>
                </dl>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3><?= icon('list-checks') ?>Criterios (<?= count($criteria) ?>)</h3></div>
            <div class="card-body" style="padding:8px">
                <?php foreach ($criteria as $c): ?><a class="dropdown-item" href="<?= e(url('/criteria/' . $c['id'])) ?>"><span class="mono text-sm"><?= e($c['code']) ?></span><span class="text-sm truncate"><?= e($c['name']) ?></span></a><?php endforeach; ?>
                <?php if (!$criteria): ?><p class="muted text-sm" style="padding:8px">Sin criterios asociados.</p><?php endif; ?>
            </div>
        </section>
    </aside>
</div>

<?php if (can('knowledge.manage')): ?>
<dialog class="modal lg" id="fragment-modal" aria-labelledby="fragment-title">
    <form method="post" action="<?= e(url('/knowledge/sources/' . $source['id'] . '/fragments')) ?>">
        <?= csrf_field() ?>
        <div class="modal-header"><h2 id="fragment-title">Añadir contenido autorizado</h2><button type="button" class="icon-btn" data-modal-close aria-label="Cerrar"><?= icon('x') ?></button></div>
        <div class="modal-body stack" style="gap:14px">
            <div class="alert alert-warning"><?= icon('copyright') ?><div>Incorpore solo contenido propio o con autorización de uso. El texto se fragmenta (~120 palabras con solapamiento) y se indexa con palabras clave.</div></div>
            <div class="form-grid">
                <div class="field"><label for="fr-criterion">Criterio asociado</label><select id="fr-criterion" name="criterion_id"><option value="">General (sin criterio)</option><?php foreach ($criteria as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['code'] . ' · ' . $c['name']) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="fr-section">Sección</label><input type="text" id="fr-section" name="section" maxlength="120"></div>
            </div>
            <div class="field"><label for="fr-content">Contenido <span class="req">*</span></label><textarea id="fr-content" name="content" required minlength="20" maxlength="20000" rows="8"></textarea></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancelar</button><button type="submit" class="btn btn-primary"><?= icon('plus') ?>Incorporar</button></div>
    </form>
</dialog>
<?php endif; ?>
