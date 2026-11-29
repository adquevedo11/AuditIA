<?php /* El error se muestra en línea en el formulario; el resto como toast. */ $flashData = array_filter(['success' => flash('success'), 'warning' => flash('warning'), 'info' => flash('info')]); ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title ?? 'Acceso') ?> · <?= e(app_name()) ?></title>
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<?= $content ?>
<?= json_script('flash-data', $flashData) ?>
<script src="<?= e(asset('vendor/lucide.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
