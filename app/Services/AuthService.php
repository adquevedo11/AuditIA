<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\ValidationException;
use App\Repositories\UserRepository;
use App\Security\Auth;
use App\Security\LoginThrottle;
use App\Security\PasswordPolicy;

/** Casos de uso de autenticación y gestión de credenciales. */
final class AuthService
{
    /** Hash ficticio para igualar tiempos cuando el usuario no existe (evita enumeración). */
    private const DUMMY_HASH = '$2y$10$usesomesillystringforsaltuJ0t9G7v6Fh2zZ5l7c3n1q8w0e2r4t6';

    public function __construct(
        private UserRepository $users,
        private Auth $auth,
        private LoginThrottle $throttle,
        private PasswordPolicy $passwords,
        private AuditLogService $log
    ) {
    }

    /**
     * @return bool true si la autenticación fue correcta
     * @throws BusinessRuleException si la cuenta está temporalmente bloqueada
     */
    public function attempt(string $email, string $password, string $ip): bool
    {
        $email = mb_strtolower(trim($email));
        $lock = $this->throttle->lockoutSeconds($email, $ip);
        if ($lock > 0) {
            $this->log->log('auth.login_blocked', 'user', null, null, ['ip' => $ip], 'denied');
            throw new BusinessRuleException('Demasiados intentos fallidos. Espere ' . max(1, (int) ceil($lock / 60)) . ' minuto(s) antes de volver a intentarlo.');
        }

        $user = $this->users->findByEmail($email);
        $valid = $this->passwords->verify($password, $user['password_hash'] ?? self::DUMMY_HASH);

        if (!$user || !$valid || $user['status'] !== 'active') {
            $this->throttle->record($email, $ip, false);
            $this->log->log('auth.login_failed', 'user', $user ? (int) $user['id'] : null, null, ['motivo' => !$user ? 'credenciales' : ($valid ? 'cuenta_inactiva' : 'credenciales')], 'failure', $user ? (int) $user['id'] : null);
            return false;
        }

        $this->throttle->record($email, $ip, true);
        if ($this->passwords->needsRehash($user['password_hash'])) {
            $this->users->update((int) $user['id'], ['password_hash' => $this->passwords->hash($password)]);
        }
        $this->users->update((int) $user['id'], ['last_login_at' => date('Y-m-d H:i:s')]);
        $this->auth->login((int) $user['id']);
        $this->log->log('auth.login', 'user', (int) $user['id'], null, [], 'success', (int) $user['id']);
        return true;
    }

    public function logout(): void
    {
        $id = $this->auth->id();
        if ($id !== null) {
            $this->log->log('auth.logout', 'user', $id, null, [], 'success', $id);
        }
        $this->auth->logout();
    }

    public function changePassword(int $userId, string $current, string $new, string $confirm): void
    {
        $hash = $this->users->passwordHash($userId);
        if ($hash === null || !$this->passwords->verify($current, $hash)) {
            $this->log->log('auth.password_change_failed', 'user', $userId, null, [], 'failure');
            throw new ValidationException(['current_password' => 'La contraseña actual no es correcta.']);
        }
        if ($new !== $confirm) {
            throw new ValidationException(['new_password_confirmation' => 'La confirmación no coincide.']);
        }
        $user = $this->users->find($userId);
        $violations = $this->passwords->violations($new, $user['email'] ?? null);
        if ($violations) {
            throw new ValidationException(['new_password' => 'La contraseña debe tener: ' . implode(', ', $violations) . '.']);
        }
        if ($this->passwords->verify($new, $hash)) {
            throw new ValidationException(['new_password' => 'La nueva contraseña debe ser diferente de la actual.']);
        }
        $this->users->update($userId, ['password_hash' => $this->passwords->hash($new), 'password_changed_at' => date('Y-m-d H:i:s')]);
        $this->log->log('auth.password_changed', 'user', $userId);
    }
}
