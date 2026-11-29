<?php

declare(strict_types=1);

namespace App\Repositories;

final class UserRepository extends BaseRepository
{
    protected string $table = 'users';
    protected array $fillable = ['role_id', 'name', 'email', 'password_hash', 'job_title', 'status', 'is_demo', 'last_login_at', 'password_changed_at'];

    public function findByEmail(string $email): ?array
    {
        return $this->db->first('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    /** Usuario activo con su rol (sin el hash de contraseña). */
    public function findActiveWithRole(int $id): ?array
    {
        return $this->db->first(
            "SELECT u.id, u.name, u.email, u.job_title, u.status, u.is_demo, u.last_login_at, u.role_id,
                    r.slug AS role_slug, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.status = 'active'",
            [$id]
        );
    }

    /** @return string[] */
    public function permissionsForRole(int $roleId): array
    {
        $rows = $this->db->select(
            'SELECT p.slug FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?',
            [$roleId]
        );
        return array_column($rows, 'slug');
    }

    public function all(): array
    {
        return $this->db->select(
            'SELECT u.id, u.name, u.email, u.job_title, u.status, u.is_demo, u.last_login_at, u.created_at, r.name AS role_name, r.slug AS role_slug
             FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.name'
        );
    }

    /** Usuarios activos para selectores (responsables, miembros). */
    public function activeOptions(): array
    {
        return $this->db->select(
            "SELECT u.id, u.name, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = 'active' ORDER BY u.name"
        );
    }

    public function isActive(int $id): bool
    {
        return (bool) $this->db->scalar("SELECT 1 FROM users WHERE id = ? AND status = 'active'", [$id]);
    }

    public function roles(): array
    {
        return $this->db->select('SELECT id, slug, name, description FROM roles ORDER BY id');
    }

    public function passwordHash(int $id): ?string
    {
        $hash = $this->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$id]);
        return $hash === null ? null : (string) $hash;
    }
}
