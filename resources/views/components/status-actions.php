<?php
/**
 * Botones de transición de estado (solo las permitidas por la máquina de estados).
 * Variables: $statusClass, $current, $action (URL), $reasonFor (estados que exigen motivo), $label
 */
$allowed = $statusClass::allowedFrom($current);
$reasonFor = $reasonFor ?? [];
?>
<?php if ($allowed): ?>
<div class="dropdown" data-dropdown>
    <button type="button" class="btn btn-secondary" data-dropdown-trigger aria-haspopup="true" aria-expanded="false"><?= icon('git-branch') ?><?= e($label ?? 'Cambiar estado') ?><?= icon('chevron-down') ?></button>
    <div class="dropdown-menu" role="menu">
        <div class="dropdown-head">Transiciones permitidas</div>
        <?php foreach ($allowed as $to): ?>
            <form method="post" action="<?= e($action) ?>"
                  data-confirm="Se cambiará el estado de «<?= e($statusClass::label($current)) ?>» a «<?= e($statusClass::label($to)) ?>». El cambio quedará registrado en la trazabilidad."
                  data-confirm-title="Cambiar estado"
                  <?php if (in_array($to, $reasonFor, true)): ?>data-confirm-reason="comment" data-confirm-reason-label="Justificación (obligatoria)"<?php endif; ?>
                  data-confirm-tone="<?= in_array($to, ['rejected', 'archived'], true) ? 'danger' : 'primary' ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="<?= e($to) ?>">
                <button type="submit" class="dropdown-item" role="menuitem" data-no-loading><?= icon($statusClass::icon($to)) ?><?= e($statusClass::label($to)) ?></button>
            </form>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
