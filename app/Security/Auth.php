<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Session;
use App\Repositories\UserRepository;

/**
 * Estado de autenticación de la petición actual. El usuario se recarga desde
 * la BD en cada petición: una cuenta desactivada pierde el acceso de inmediato.
 */
final class Auth
{
    private ?array $user = null;
    private bool $loaded = false;

    /** @var string[] */
    private array $permissions = [];

    public function __construct(private UserRepository $users)
    {
    }

    public function user(): ?array
    {
        if (!$this->loaded) {
            $this->loaded = true;
            $id = Session::get('user_id');
            if (is_int($id)) {
                $this->user = $this->users->findActiveWithRole($id);
                if ($this->user === null) {
                    Session::destroy();
                } else {
                    $this->permissions = $this->users->permissionsForRole((int) $this->user['role_id']);
                }
            }
        }
        return $this->user;
    }

    public function id(): ?int
    {
        $user = $this->user();
        return $user ? (int) $user['id'] : null;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function isAdmin(): bool
    {
        return ($this->user()['role_slug'] ?? null) === 'admin';
    }

    public function can(string $permission): bool
    {
        $this->user();
        return in_array($permission, $this->permissions, true);
    }

    /** @return string[] */
    public function permissions(): array
    {
        $this->user();
        return $this->permissions;
    }

    /** Inicia la sesión: regenera el ID (anti fijación) y rota el token CSRF. */
    public function login(int $userId): void
    {
        Session::regenerate();
        Session::set('user_id', $userId);
        Csrf::rotate();
        $this->loaded = false;
        $this->user = null;
    }

    public function logout(): void
    {
        Session::destroy();
        $this->user = null;
        $this->permissions = [];
        $this->loaded = true;
    }

    /** Solo para pruebas y procesos de consola (seeders). */
    public function actAs(?array $user, array $permissions = []): void
    {
        $this->user = $user;
        $this->permissions = $permissions;
        $this->loaded = true;
    }
}
