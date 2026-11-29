<?php
$titles = [403 => 'Acceso denegado', 404 => 'Página no encontrada', 405 => 'Método no permitido', 419 => 'Sesión del formulario expirada', 429 => 'Demasiadas solicitudes', 500 => 'Error interno'];
$icons = [403 => 'shield-x', 404 => 'search-x', 405 => 'ban', 419 => 'timer-reset', 429 => 'gauge', 500 => 'server-crash'];
?>
<div class="error-card">
    <div class="error-code"><?= e($status) ?></div>
    <div class="empty-icon mt-3"><?= icon($icons[$status] ?? 'alert-triangle') ?></div>
    <h1 class="mt-2"><?= e($titles[$status] ?? 'Error') ?></h1>
    <p class="muted mt-2"><?= e($message) ?></p>
    <div class="row mt-3" style="justify-content:center">
        <a href="<?= e(url('/')) ?>" class="btn btn-primary"><?= icon('home') ?>Volver al inicio</a>
    </div>
</div>
