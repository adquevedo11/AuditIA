<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\UserRepository;
use App\Security\Auth;
use App\Security\PasswordPolicy;
use App\Validators\Validator;

/** Gestión básica de usuarios (administración). */
final class UserService
{
    public function __construct(private UserRepository $users, private PasswordPolicy $passwords, private Auth $auth, private AuditLogService $log)
    {
    }

    public function create(array $input): int
    {
        $roles = array_column($this->users->roles(), 'id', 'slug');
        $data = Validator::validate($input, [
            'name' => 'required|string|min:3|max:120',
            'email' => 'required|email|max:190',
            'job_title' => 'nullable|string|max:120',
            'role' => 'required|in:' . implode(',', array_keys($roles)),
            'password' => 'required|string|max:200',
        ], ['name' => 'Nombre', 'email' => 'Correo', 'job_title' => 'Cargo', 'role' => 'Rol', 'password' => 'Contraseña inicial']);
        $email = mb_strtolower($data['email']);
        if ($this->users->findByEmail($email)) {
            throw new ValidationException(['email' => 'Ya existe un usuario con ese correo.']);
        }
        $violations = $this->passwords->violations($data['password'], $email);
        if ($violations) {
            throw new ValidationException(['password' => 'La contraseña debe tener: ' . implode(', ', $violations) . '.']);
        }
        $id = $this->users->insert([
            'role_id' => (int) $roles[$data['role']], 'name' => $data['name'], 'email' => $email,
            'password_hash' => $this->passwords->hash($data['password']), 'job_title' => $data['job_title'],
            'status' => 'active', 'password_changed_at' => date('Y-m-d H:i:s'),
        ]);
        $this->log->log('settings.user_created', 'user', $id, null, ['rol' => $data['role']]);
        return $id;
    }

    public function setStatus(int $id, string $status): void
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new ValidationException(['status' => 'Estado no válido.']);
        }
        $user = $this->users->find($id);
        if (!$user) {
            throw new NotFoundException();
        }
        if ($id === $this->auth->id()) {
            throw new BusinessRuleException('No puede desactivar su propia cuenta.');
        }
        $this->users->update($id, ['status' => $status]);
        $this->log->log('settings.user_status', 'user', $id, null, ['estado_anterior' => $user['status'], 'estado_nuevo' => $status]);
    }
}
