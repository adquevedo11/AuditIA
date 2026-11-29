<?php /** Componente: encabezado de página. Variables: $title, $subtitle?, $eyebrow?, $eyebrowIcon?, $actions? (HTML ya escapado) */ ?>
<div class="page-header">
    <div>
        <?php if (!empty($eyebrow)): ?><div class="eyebrow"><?= icon($eyebrowIcon ?? 'circle') ?><?= e($eyebrow) ?></div><?php endif; ?>
        <h1><?= e($title) ?></h1>
        <?php if (!empty($subtitle)): ?><p><?= e($subtitle) ?></p><?php endif; ?>
    </div>
    <?php if (!empty($actions)): ?><div class="page-actions"><?= $actions ?></div><?php endif; ?>
</div>
