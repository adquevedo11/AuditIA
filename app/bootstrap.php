<?php

declare(strict_types=1);

/**
 * Arranque de la aplicación: autoload, entorno, configuración y manejo de errores.
 * Lo usan tanto el front controller HTTP como la consola (bin/console) y las pruebas.
 */

use App\Core\Application;
use App\Core\Env;

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

// Autoload: Composer si está instalado; si no, autoloader PSR-4 equivalente.
$composerAutoload = BASE_PATH . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require $composerAutoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefixes = ['App\\' => BASE_PATH . '/app/', 'Tests\\' => BASE_PATH . '/tests/'];
        foreach ($prefixes as $prefix => $dir) {
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                continue;
            }
            $relative = substr($class, strlen($prefix));
            $file = $dir . str_replace('\\', '/', $relative) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    });
    require BASE_PATH . '/app/Helpers/functions.php';
}

Env::load(BASE_PATH . '/.env');

return Application::boot(BASE_PATH);
