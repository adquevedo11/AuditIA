<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Config;

/** Política de contraseñas y hashing con el algoritmo más robusto disponible. */
final class PasswordPolicy
{
    /** @return string[] lista de incumplimientos (vacía si es válida) */
    public function violations(string $password, ?string $email = null): array
    {
        $cfg = Config::get('security.password');
        $errors = [];
        if (mb_strlen($password) < $cfg['min_length']) {
            $errors[] = "al menos {$cfg['min_length']} caracteres";
        }
        if ($cfg['require_upper'] && !preg_match('/\p{Lu}/u', $password)) {
            $errors[] = 'una letra mayúscula';
        }
        if ($cfg['require_lower'] && !preg_match('/\p{Ll}/u', $password)) {
            $errors[] = 'una letra minúscula';
        }
        if ($cfg['require_digit'] && !preg_match('/\d/', $password)) {
            $errors[] = 'un número';
        }
        if ($cfg['require_symbol'] && !preg_match('/[^\p{L}\d]/u', $password)) {
            $errors[] = 'un símbolo';
        }
        if ($email && stripos($password, (string) strstr($email, '@', true)) !== false) {
            $errors[] = 'no contener el nombre de usuario del correo';
        }
        return $errors;
    }

    public function hash(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($password, $algo);
    }

    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_needs_rehash($hash, $algo);
    }
}
