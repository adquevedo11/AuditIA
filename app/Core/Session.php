<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Gestión segura de sesiones: cookies HttpOnly/SameSite/Secure, modo estricto,
 * expiración por inactividad y absoluta, regeneración de ID y mensajes flash.
 */
final class Session
{
    private static bool $started = false;

    public static function start(bool $https = false): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            return;
        }
        $cfg = Config::get('security.session');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        session_name($cfg['name']);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => Request::basePath($_SERVER) . '/',
            'secure' => $cfg['secure_cookie'] || $https,
            'httponly' => true,
            'samesite' => $cfg['same_site'],
        ]);
        session_start();
        self::$started = true;
        $expired = self::enforceTimeouts((int) $cfg['idle_minutes'], (int) $cfg['absolute_minutes']);
        self::ageFlash();
        if ($expired) {
            // Tras rotar los flash: el aviso debe sobrevivir a la redirección hacia /login
            $_SESSION['_flash_next']['warning'] = 'Su sesión expiró por inactividad. Inicie sesión de nuevo.';
        }
    }

    /** @return bool true si la sesión autenticada expiró y se destruyó */
    private static function enforceTimeouts(int $idleMinutes, int $absoluteMinutes): bool
    {
        $now = time();
        $last = $_SESSION['_last_activity'] ?? null;
        $created = $_SESSION['_created_at'] ?? null;
        $expired = ($last !== null && $now - $last > $idleMinutes * 60)
            || ($created !== null && $now - $created > $absoluteMinutes * 60);
        $didExpire = $expired && isset($_SESSION['user_id']);
        if ($didExpire) {
            self::destroy();
            session_start();
        }
        $_SESSION['_last_activity'] = $now;
        $_SESSION['_created_at'] ??= $now;
        return $didExpire;
    }

    /** Indica si hay un mensaje flash pendiente para la siguiente petición. */
    public static function hasNextFlash(string $key): bool
    {
        return isset($_SESSION['_flash_next'][$key]);
    }

    /** Los mensajes flash viven exactamente una petición. */
    private static function ageFlash(): void
    {
        $_SESSION['_flash_now'] = $_SESSION['_flash_next'] ?? [];
        $_SESSION['_flash_next'] = [];
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['_created_at'] = time();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash_next'][$key] = $value;
    }

    public static function getFlash(string $key, mixed $default = null): mixed
    {
        return $_SESSION['_flash_now'][$key] ?? $default;
    }

    /** Escribe y libera el bloqueo de la sesión (peticiones largas que no la modifican). */
    public static function close(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /** Abre una sesión nueva y vacía tras destroy() (p. ej. para el mensaje de cierre de sesión). */
    public static function reopen(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
            session_start();
            session_regenerate_id(true);
        }
        $_SESSION['_created_at'] = time();
        $_SESSION['_last_activity'] = time();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'secure' => $p['secure'],
                'httponly' => true,
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
