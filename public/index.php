<?php

declare(strict_types=1);

/**
 * AuditIA - Front controller.
 * Único punto de entrada HTTP de la aplicación.
 */

define('BASE_PATH', dirname(__DIR__));

$app = require BASE_PATH . '/app/bootstrap.php';
$app->handleHttp();
