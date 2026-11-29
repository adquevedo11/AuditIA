<?php $items = notifications(); ?>
<header class="topbar">
    <button type="button" class="icon-btn topbar-toggle" data-sidebar-toggle aria-label="Abrir menú" aria-expanded="false"><?= icon('menu') ?></button>
    <nav class="breadcrumbs" aria-label="Ruta de navegación">
        <a href="<?= e(url('/')) ?>"><?= icon('home') ?><span class="sr-only">Inicio</span></a>
        <?php foreach ($breadcrumbs as $i => $crumb): ?>
            <span class="sep" aria-hidden="true"><?= icon('chevron-right') ?></span>
            <?php if ($i === array_key_last($breadcrumbs) || empty($crumb[1])): ?>
                <span aria-current="page" class="truncate"><?= e($crumb[0]) ?></span>
            <?php else: ?>
                <a href="<?= e($crumb[1]) ?>" class="truncate"><?= e($crumb[0]) ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <div class="topbar-actions">
        <div class="dropdown" data-dropdown>
            <button type="button" class="icon-btn" data-dropdown-trigger aria-haspopup="true" aria-expanded="false" aria-label="Notificaciones (<?= count($items) ?>)">
                <?= icon('bell') ?>
                <?php if ($items): ?><span class="badge-dot"><?= count($items) ?></span><?php endif; ?>
            </button>
            <div class="dropdown-menu wide" role="menu">
                <div class="dropdown-head">Tareas pendientes</div>
                <?php if (!$items): ?>
                    <div class="empty" style="padding:18px"><p class="mb-0">No hay tareas pendientes.</p></div>
                <?php endif; ?>
                <?php foreach ($items as $n): ?>
                    <a class="dropdown-item" href="<?= e($n['url']) ?>" role="menuitem">
                        <span class="kpi-icon tone-<?= e($n['tone']) ?>" style="width:30px;height:30px"><?= icon($n['icon']) ?></span>
                        <span><?= e($n['text']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="dropdown" data-dropdown>
            <button type="button" class="user-chip" data-dropdown-trigger aria-haspopup="true" aria-expanded="false">
                <span class="avatar"><?= e(initials($user['name'] ?? '')) ?></span>
                <span class="who"><?= e($user['name'] ?? '') ?><small><?= e($user['role_name'] ?? '') ?></small></span>
                <?= icon('chevron-down') ?>
            </button>
            <div class="dropdown-menu" role="menu">
                <div class="dropdown-head"><?= e($user['email'] ?? '') ?></div>
                <a class="dropdown-item" href="<?= e(url('/settings')) ?>" role="menuitem"><?= icon('user-cog') ?>Mi cuenta y configuración</a>
                <div class="dropdown-sep"></div>
                <form method="post" action="<?= e(url('/logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="dropdown-item" role="menuitem" data-no-loading><?= icon('log-out') ?>Cerrar sesión</button>
                </form>
            </div>
        </div>
    </div>
</header>
