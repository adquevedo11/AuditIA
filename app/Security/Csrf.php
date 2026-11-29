<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Session;

/** Tokens CSRF sincronizados con la sesión (patrón synchronizer token). */
final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf_token');
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            Session::set('_csrf_token', $token);
        }
        return $token;
    }

    public static function validate(?string $token): bool
    {
        $expected = Session::get('_csrf_token');
        return is_string($expected) && is_string($token) && $token !== '' && hash_equals($expected, $token);
    }

    /** Se rota tras autenticarse para evitar fijación del token. */
    public static function rotate(): void
    {
        Session::set('_csrf_token', bin2hex(random_bytes(32)));
    }
}
