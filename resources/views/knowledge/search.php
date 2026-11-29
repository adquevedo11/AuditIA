<?php use App\Core\View; ?>
<?= View::partial('components/page-header', ['eyebrow' => 'Base de conocimiento', 'eyebrowIcon' => 'flask-conical', 'title' => 'Prueba de recuperación contextual', 'subtitle' => 'Escriba un texto (por ejemplo, la descripción de un riesgo) para ver qué fragmentos recibiría un agente y por qué. Útil para validar y explicar el RAG.']) ?>
<section class="card mb-3">
    <form method="get" class="card-body row">
        <div class="field" style="flex:1;min-width:260px"><label for="q">Consulta</label><input type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="500" placeholder="p. ej. cuentas de usuarios desvinculados activas sin revisión" required></div>
        <button type="submit" class="btn btn-primary" style="align-self:flex-end"><?= icon('search') ?>Recuperar</button>
    </form>
</section>
<?php if ($q !== ''): ?>
<section class="card">
    <div class="card-header"><h2><?= icon('list-ordered') ?>Resultados (<?= count($results) ?>)</h2><span class="tag">Estrategia: <?= e($strategy) ?></span></div>
    <div class="card-body">
        <?php if (!$results): ?>
            <?= View::partial('components/empty-state', ['icon' => 'search-x', 'title' => 'Sin fragmentos relevantes', 'text' => 'Ningún fragmento comparte al menos dos términos significativos con la consulta. En ese caso el agente indica que no dispone de información suficiente.']) ?>
        <?php endif; ?>
        <?php foreach ($results as $r): ?>
            <div class="ref">
                <div class="ref-head"><span><?= e($r->refId . ' · ' . $r->label) ?></span><span class="badge badge-ai">Relevancia <?= e(number_format($r->score, 2)) ?></span></div>
                <p><?= e($r->content) ?></p>
                <div class="text-xs muted mt-1">Términos coincidentes: <?= e(implode(', ', $r->matchedTerms)) ?><?= $r->sourceVersion ? ' · versión ' . e($r->sourceVersion) : '' ?><?= $r->chunkId ? ' · fragmento #' . e($r->chunkId) : ' · ficha del criterio' ?></div>
            </div>
        <?php endforeach; ?>
        <p class="text-xs muted mt-2 mb-0">La puntuación es un valor de relevancia léxica relativo a esta consulta; no es una probabilidad ni un indicador de confianza.</p>
    </div>
</section>
<?php endif; ?>
