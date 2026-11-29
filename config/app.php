<?php

use App\Core\Env;

return [
    'name' => Env::get('APP_NAME', 'AuditIA'),
    'env' => Env::get('APP_ENV', 'production'),
    // El modo debug nunca se activa en producción, aunque se configure.
    'debug' => Env::get('APP_DEBUG', false) === true && Env::get('APP_ENV', 'production') !== 'production',
    'url' => rtrim((string) Env::get('APP_URL', ''), '/'),
    'timezone' => Env::get('APP_TIMEZONE', 'UTC'),
    'version' => '1.0.0-fase1',
    'per_page' => 10,
];
