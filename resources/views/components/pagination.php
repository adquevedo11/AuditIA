<?php /** Variables: $page (resultado de paginate) */ ?>
<?php if ($page['total'] > 0): ?>
<div class="pagination">
    <span>Mostrando <?= e(($page['page'] - 1) * $page['per_page'] + 1) ?>–<?= e(min($page['total'], $page['page'] * $page['per_page'])) ?> de <?= e($page['total']) ?></span>
    <?php if ($page['pages'] > 1): ?>
    <nav aria-label="Paginación">
        <?php if ($page['page'] > 1): ?>
            <a href="<?= e(query_url(['page' => $page['page'] - 1])) ?>" aria-label="Página anterior"><?= icon('chevron-left') ?></a>
        <?php else: ?><span class="page is-disabled"><?= icon('chevron-left') ?></span><?php endif; ?>
        <?php for ($i = max(1, $page['page'] - 2); $i <= min($page['pages'], $page['page'] + 2); $i++): ?>
            <?php if ($i === $page['page']): ?>
                <span class="page is-current" aria-current="page"><?= e($i) ?></span>
            <?php else: ?>
                <a href="<?= e(query_url(['page' => $i])) ?>"><?= e($i) ?></a>
            <?php endif; ?>
        <?php endfor; ?>
        <?php if ($page['page'] < $page['pages']): ?>
            <a href="<?= e(query_url(['page' => $page['page'] + 1])) ?>" aria-label="Página siguiente"><?= icon('chevron-right') ?></a>
        <?php else: ?><span class="page is-disabled"><?= icon('chevron-right') ?></span><?php endif; ?>
    </nav>
    <?php endif; ?>
</div>
<?php endif; ?>
