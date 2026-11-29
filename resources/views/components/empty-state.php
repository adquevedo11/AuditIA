<?php /** Variables: $icon, $title, $text, $action? (HTML) */ ?>
<div class="empty">
    <div class="empty-icon"><?= icon($icon ?? 'inbox') ?></div>
    <h3><?= e($title) ?></h3>
    <?php if (!empty($text)): ?><p><?= e($text) ?></p><?php endif; ?>
    <?= $action ?? '' ?>
</div>
