<?php
/**
 * Lista de relaciones con origen, estado y acciones de revisión.
 * Variables: $relations, $writable, $showBoth (mostrar ambos extremos), $perspective ('risk'|'evidence'|null)
 */
use App\Models\Catalog;
use App\Models\RelationStatus;

$typeIcon = ['risk' => 'shield-alert', 'evidence' => 'file-text', 'criterion' => 'list-checks'];
$typeUrl = ['risk' => '/risks/', 'evidence' => '/evidence/', 'criterion' => '/criteria/'];
?>
<?php if (!$relations): ?>
    <?= \App\Core\View::partial('components/empty-state', ['icon' => 'git-compare-arrows', 'title' => 'Sin relaciones', 'text' => 'Relacione manualmente este elemento o ejecute un análisis de IA para obtener sugerencias.']) ?>
<?php else: ?>
<div class="table-wrap">
<table class="table table-compact">
    <thead><tr><th>Relación</th><th>Tipo</th><th>Origen</th><th>Estado</th><th class="hide-sm">Registro</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($relations as $rel): ?>
        <tr>
            <td>
                <div class="rel-line">
                    <a class="rel-node" href="<?= e(url($typeUrl[$rel['left_type']] . $rel['left_id'])) ?>" title="<?= e($rel['left_name']) ?>"><?= icon($typeIcon[$rel['left_type']]) ?><?= e($rel['left_code']) ?></a>
                    <span class="rel-arrow"><?= icon('arrow-left-right') ?></span>
                    <a class="rel-node" href="<?= e(url($typeUrl[$rel['right_type']] . $rel['right_id'])) ?>" title="<?= e($rel['right_name']) ?>"><?= icon($typeIcon[$rel['right_type']]) ?><span class="truncate"><?= e($rel['right_code'] . ' ' . truncate($rel['right_name'], 40)) ?></span></a>
                </div>
                <?php if ($rel['rationale']): ?><span class="cell-sub"><?= e(truncate($rel['rationale'], 160)) ?></span><?php endif; ?>
            </td>
            <td class="text-sm"><?= e(Catalog::label(Catalog::RELATION_TYPES[$rel['rel_table']], $rel['relation_type'])) ?></td>
            <td>
                <?php [$ol, $ot, $oi] = Catalog::RELATION_ORIGINS[$rel['origin']]; ?>
                <?= badge($ol, $ot, $oi) ?>
                <?php if ($rel['analysis_id']): ?><a class="cell-sub" href="<?= e(url('/ai/analyses/' . $rel['analysis_id'])) ?>">Análisis #<?= e($rel['analysis_id']) ?></a><?php endif; ?>
            </td>
            <td><?= status_badge(RelationStatus::class, $rel['status']) ?></td>
            <td class="hide-sm text-sm"><?= e($rel['created_by_name']) ?><span class="cell-sub"><?= e(format_datetime($rel['created_at'])) ?><?= $rel['reviewed_by_name'] ? ' · revisó ' . e($rel['reviewed_by_name']) : '' ?></span></td>
            <td class="actions">
                <?php if ($writable && can('relations.manage')): ?>
                    <?php if (in_array($rel['status'], ['accepted', 'modified'], true) && can('relations.validate')): ?>
                        <form method="post" action="<?= e(url('/relations/' . $rel['rel_table'] . '/' . $rel['id'] . '/status')) ?>" style="display:inline">
                            <?= csrf_field() ?><input type="hidden" name="status" value="validated">
                            <button class="btn btn-xs btn-success" type="submit" title="Validar relación"><?= icon('shield-check') ?>Validar</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($rel['status'] !== 'validated'): ?>
                        <form method="post" action="<?= e(url('/relations/' . $rel['rel_table'] . '/' . $rel['id'] . '/delete')) ?>" style="display:inline"
                              data-confirm="Se eliminará la relación entre <?= e($rel['left_code']) ?> y <?= e($rel['right_code']) ?>. La acción queda registrada." data-confirm-tone="danger" data-confirm-button="Eliminar">
                            <?= csrf_field() ?>
                            <button class="btn btn-xs btn-ghost" type="submit" aria-label="Eliminar relación"><?= icon('trash-2') ?></button>
                        </form>
                    <?php elseif (can('relations.validate')): ?>
                        <form method="post" action="<?= e(url('/relations/' . $rel['rel_table'] . '/' . $rel['id'] . '/status')) ?>" style="display:inline"
                              data-confirm="La relación volverá a estado «Aceptada» para nueva revisión." data-confirm-reason="comment">
                            <?= csrf_field() ?><input type="hidden" name="status" value="accepted">
                            <button class="btn btn-xs btn-ghost" type="submit" title="Reabrir revisión"><?= icon('rotate-ccw') ?></button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
