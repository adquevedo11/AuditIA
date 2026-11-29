<?php use App\Core\View; ?>
<?= View::partial('components/page-header', ['eyebrow' => 'Base de conocimiento', 'eyebrowIcon' => 'flask-conical', 'title' => 'Prueba de recuperación contextual', 'subtitle' => 'Escriba un texto (por ejemplo, la descripción de un riesgo) para comparar qué fragmentos recibiría un agente con cada estrategia y por qué.']) ?>
<section class="card mb-3">
    <form method="get" class="card-body row">
        <div class="field" style="flex:1;min-width:260px"><label for="q">Consulta</label><input type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="500" placeholder="p. ej. los administradores entran sin doble factor" required></div>
        <button type="submit" class="btn btn-primary" style="align-self:flex-end"><?= icon('search') ?>Recuperar</button>
    </form>
    <div class="card-footer text-xs muted">Estrategia activa para los agentes: <strong><?= e($strategy) ?></strong> (variable <span class="mono">RAG_STRATEGY</span>). La vectorización local usa n-gramas por <em>hashing</em>: capta variaciones morfológicas, pero no es semántica.</div>
</section>
<?php if ($q !== ''): ?>
<div class="grid grid-3" style="align-items:start">
    <?php foreach ($results as $key => $set): ?>
    <section class="card<?= $key === $active ? ' ai-card' : '' ?>">
        <div class="card-header">
            <div><h3><?= icon($key === 'hybrid' ? 'merge' : ($key === 'lexical' ? 'text-search' : 'radar')) ?><?= e($set['label']) ?></h3><div class="sub mono"><?= e($set['strategy']) ?></div></div>
            <?= $key === $active ? badge('Activa', 'ai') : '' ?>
        </div>
        <div class="card-body">
            <?php if (!$set['items']): ?>
                <p class="muted text-sm mb-0">Sin fragmentos suficientemente relevantes. En ese caso el agente declara que no dispone de información suficiente.</p>
            <?php endif; ?>
            <?php foreach ($set['items'] as $r): $d = $r->details; ?>
                <div class="ref">
                    <div class="ref-head"><span><?= e($r->refId . ' · ' . truncate($r->label, 70)) ?></span></div>
                    <p><?= e(truncate($r->content, 220)) ?></p>
                    <div class="text-xs muted mt-1">
                        <?php if (isset($d['lexical_rank']) || isset($d['lexical_score'])): ?>Léxica: <?= isset($d['lexical_rank']) ? 'rango ' . e($d['lexical_rank']) . ' · ' : '' ?>puntuación <?= e($d['lexical_score'] ?? '—') ?> · <?php endif; ?>
                        <?php if (isset($d['vector_rank']) || isset($d['vector_similarity'])): ?>Vectorial: <?= isset($d['vector_rank']) ? 'rango ' . e($d['vector_rank']) . ' · ' : '' ?>coseno <?= e($d['vector_similarity'] ?? '—') ?> · <?php endif; ?>
                        <?php if (isset($d['rrf'])): ?>RRF <?= e($d['rrf']) ?> · <?php endif; ?>
                        <?= $r->matchedTerms ? 'Términos: ' . e(implode(', ', $r->matchedTerms)) : 'Sin términos exactos en común' ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>
</div>
<p class="text-xs muted mt-2">Las puntuaciones son relativas a la consulta y a la estrategia; no son probabilidades ni indicadores de confianza. Evaluación comparativa reproducible: <span class="mono">php tests/rag_eval.php</span>.</p>
<?php endif; ?>
