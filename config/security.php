<?php

use App\Core\Env;

return [
    'session' => [
        'name' => Env::get('SESSION_NAME', 'auditia_session'),
        'idle_minutes' => (int) Env::get('SESSION_IDLE_MINUTES', 30),
        'absolute_minutes' => (int) Env::get('SESSION_ABSOLUTE_MINUTES', 480),
        'secure_cookie' => Env::get('SESSION_SECURE_COOKIE', false) === true,
        'same_site' => 'Lax',
    ],
    'login' => [
        'max_attempts' => (int) Env::get('LOGIN_MAX_ATTEMPTS', 5),
        'lockout_minutes' => (int) Env::get('LOGIN_LOCKOUT_MINUTES', 15),
    ],
    'password' => [
        'min_length' => 12,
        'require_upper' => true,
        'require_lower' => true,
        'require_digit' => true,
        'require_symbol' => true,
    ],
    // Content Security Policy: los scripts solo se cargan desde el propio origen.
    'csp' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
];
