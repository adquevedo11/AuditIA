<?php
/**
 * Modal para crear una relación manual.
 * Variables: $id (id del modal), $table, $leftId (fijo) o $leftOptions, $rightOptions, $title
 */
use App\Models\Catalog;

$types = Catalog::RELATION_TYPES[$table];
?>
<dialog class="modal" id="<?= e($id) ?>" aria-labelledby="<?= e($id) ?>-title">
    <form method="post" action="<?= e(url('/relations')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="relation" value="<?= e($table) ?>">
        <div class="modal-header">
            <h2 id="<?= e($id) ?>-title"><?= e($title) ?></h2>
            <button type="button" class="icon-btn" data-modal-close aria-label="Cerrar"><?= icon('x') ?></button>
        </div>
        <div class="modal-body stack" style="gap:14px">
            <?php if (isset($leftId)): ?>
                <input type="hidden" name="left_id" value="<?= e($leftId) ?>">
            <?php else: ?>
                <div class="field">
                    <label for="<?= e($id) ?>-left"><?= e($leftLabel ?? 'Elemento de origen') ?> <span class="req">*</span></label>
                    <select id="<?= e($id) ?>-left" name="left_id" required>
                        <option value="">Seleccione…</option>
                        <?php foreach ($leftOptions as $o): ?><option value="<?= e($o['id']) ?>"><?= e($o['code'] . ' · ' . $o['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <?php if (isset($rightId)): ?>
                <input type="hidden" name="right_id" value="<?= e($rightId) ?>">
            <?php else: ?>
                <div class="field">
                    <label for="<?= e($id) ?>-right"><?= e($rightLabel ?? 'Elemento destino') ?> <span class="req">*</span></label>
                    <select id="<?= e($id) ?>-right" name="right_id" required>
                        <option value="">Seleccione…</option>
                        <?php foreach ($rightOptions as $o): ?><option value="<?= e($o['id']) ?>"><?= e(($o['source_code'] ?? '') ? $o['source_code'] . ' · ' : '') ?><?= e($o['code'] . ' · ' . $o['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="field">
                <label for="<?= e($id) ?>-type">Tipo de relación</label>
                <select id="<?= e($id) ?>-type" name="relation_type">
                    <?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="<?= e($id) ?>-rat">Justificación</label>
                <textarea id="<?= e($id) ?>-rat" name="rationale" maxlength="2000" rows="3" placeholder="Por qué se relacionan estos elementos"></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close>Cancelar</button>
            <button type="submit" class="btn btn-primary"><?= icon('link') ?>Crear relación</button>
        </div>
    </form>
</dialog>
