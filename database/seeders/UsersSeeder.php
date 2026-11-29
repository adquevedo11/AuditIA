<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;
use App\Core\Env;
use App\Security\PasswordPolicy;

/** Usuarios ficticios (dominio .test reservado, sin datos personales reales). */
final class UsersSeeder
{
    public const USERS = [
        ['admin', 'Administrador AuditIA', 'admin@auditia.test', 'Administrador de la plataforma (usuario de prueba)'],
        ['auditor', 'Laura Méndez', 'auditor@auditia.test', 'Auditora líder (usuario de prueba)'],
        ['auditor', 'Andrés Torres', 'auditor2@auditia.test', 'Auditor de TI (usuario de prueba)'],
        ['reviewer', 'Carlos Rivas', 'revisor@auditia.test', 'Revisor de calidad (usuario de prueba)'],
    ];

    public function __construct(private Database $db, private PasswordPolicy $passwords)
    {
    }

    public function run(): void
    {
        $password = (string) Env::get('DEMO_USER_PASSWORD', '');
        $generated = false;
        if ($password === '' || $this->passwords->violations($password)) {
            $password = 'Demo-' . bin2hex(random_bytes(5)) . '#A1';
            $generated = true;
        }
        $hash = $this->passwords->hash($password);
        foreach (self::USERS as [$role, $name, $email, $title]) {
            $this->db->execute(
                "INSERT INTO users (role_id, name, email, password_hash, job_title, status, is_demo, password_changed_at)
                 SELECT id, ?, ?, ?, ?, 'active', 1, NOW() FROM roles WHERE slug = ?",
                [$name, $email, $hash, $title, $role]
            );
        }
        echo '   Usuarios: ' . implode(', ', array_column(self::USERS, 2)) . "\n";
        echo $generated
            ? "   Contraseña generada para todos los usuarios de prueba: {$password}\n"
            : "   Contraseña: la definida en DEMO_USER_PASSWORD (.env)\n";
    }
}
