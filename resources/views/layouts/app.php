<?php
/** @var string $content */
$user = auth_user();
$title = $title ?? 'Panel';
$flashData = array_filter([
    'success' => flash('success'), 'error' => flash('error'),
    'warning' => flash('warning'), 'info' => flash('info'),
]);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · <?= e(app_name()) ?></title>
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Saltar al contenido</a>
<?php if (setting('demo_banner', false)): ?>
    <div class="demo-banner no-print" role="note"><?= icon('flask-conical') ?> Entorno de demostración académica: todos los datos son ficticios.</div>
<?php endif; ?>
<div class="app-shell">
    <?= \App\Core\View::partial('components/sidebar', ['user' => $user]) ?>
    <div class="sidebar-backdrop" aria-hidden="true"></div>
    <div class="main">
        <?= \App\Core\View::partial('components/topbar', ['user' => $user, 'breadcrumbs' => $breadcrumbs ?? []]) ?>
        <main class="content" id="main-content" tabindex="-1">
            <?= $content ?>
        </main>
    </div>
</div>

<dialog class="modal" id="confirm-dialog" aria-labelledby="confirm-title">
    <div class="modal-header">
        <h2 id="confirm-title">Confirmar acción</h2>
        <button type="button" class="icon-btn" data-modal-close aria-label="Cerrar"><?= icon('x') ?></button>
    </div>
    <div class="modal-body">
        <p id="confirm-message"></p>
        <div class="field mt-2" id="confirm-reason-wrap" hidden>
            <label for="confirm-reason" id="confirm-label">Motivo</label>
            <textarea id="confirm-reason" maxlength="2000" rows="3"></textarea>
            <span class="hint">Quedará registrado en la trazabilidad.</span>
        </div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-modal-close>Cancelar</button>
        <button type="button" class="btn btn-primary" id="confirm-ok">Confirmar</button>
    </div>
</dialog>

<div class="loading-overlay" id="ai-loading" role="alertdialog" aria-live="assertive" aria-label="Ejecutando análisis">
    <div class="loading-card">
        <div class="spinner"></div>
        <h3>Ejecutando análisis asistido…</h3>
        <p><?= is_demo_ai() ? 'Modo demostración: el motor de simulación determinista está procesando el contexto.' : 'El orquestador está construyendo el contexto y consultando al proveedor de IA.' ?></p>
    </div>
</div>

<?= json_script('flash-data', $flashData) ?>
<script src="<?= e(asset('vendor/lucide.min.js')) ?>"></script>
<?php if (!empty($charts)): ?>
<script src="<?= e(asset('vendor/chart.umd.min.js')) ?>"></script>
<?php endif; ?>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
