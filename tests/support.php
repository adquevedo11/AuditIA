<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Container;
use App\Core\Database;
use App\Repositories\UserRepository;
use App\Security\AccessPolicy;
use App\Security\Auth;
use RuntimeException;
use Throwable;

/** Registro de casos de prueba. */
final class TestRegistry
{
    public static string $currentGroup = '';
    /** @var array<int,array{0:string,1:string,2:callable}> */
    public static array $tests = [];
}

final class AssertionFailed extends RuntimeException
{
}

function test(string $name, callable $fn): void
{
    TestRegistry::$tests[] = [TestRegistry::$currentGroup, $name, $fn];
}

function assertTrue(mixed $condition, string $message = 'Se esperaba verdadero'): void
{
    if ($condition !== true) {
        throw new AssertionFailed($message);
    }
}

function assertFalse(mixed $condition, string $message = 'Se esperaba falso'): void
{
    if ($condition !== false) {
        throw new AssertionFailed($message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionFailed(($message ? $message . ' — ' : '') . 'esperado ' . var_export($expected, true) . ', obtenido ' . var_export($actual, true));
    }
}

function assertContains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        throw new AssertionFailed(($message ? $message . ' — ' : '') . "no contiene «{$needle}»");
    }
}

/**
 * Exige que el callable lance una excepción de la clase indicada.
 * @return Throwable la excepción capturada
 */
function assertThrows(string $class, callable $fn, string $message = ''): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $class) {
            return $e;
        }
        throw new AssertionFailed(($message ? $message . ' — ' : '') . "se esperaba {$class}, se lanzó " . get_class($e) . ': ' . $e->getMessage());
    }
    throw new AssertionFailed(($message ? $message . ' — ' : '') . "se esperaba {$class} y no se lanzó ninguna excepción");
}

function app(string $class): object
{
    return Container::getInstance()->get($class);
}

function db(): Database
{
    return app(Database::class);
}

/** Simula un usuario autenticado (igual que DemoScenarioSeeder) y limpia la caché de autorización. */
function actAs(string $email): array
{
    $users = app(UserRepository::class);
    $row = $users->findByEmail($email);
    if (!$row) {
        throw new RuntimeException("Usuario de prueba inexistente: {$email}");
    }
    $user = $users->findActiveWithRole((int) $row['id']);
    app(Auth::class)->actAs($user, $users->permissionsForRole((int) $user['role_id']));
    clearPolicyCache();
    return $user;
}

function resetAuth(): void
{
    app(Auth::class)->actAs(null);
    clearPolicyCache();
}

/** AccessPolicy cachea por auditoría (no por usuario): se limpia al cambiar de usuario. */
function clearPolicyCache(): void
{
    $policy = app(AccessPolicy::class);
    $prop = new \ReflectionProperty($policy, 'cache');
    $prop->setAccessible(true);
    $prop->setValue($policy, []);
}

function auditIdByCode(string $code): int
{
    return (int) db()->scalar('SELECT id FROM audits WHERE code = ?', [$code]);
}

function uniq(string $prefix): string
{
    return strtoupper($prefix . '-' . substr(bin2hex(random_bytes(4)), 0, 6));
}

/** Crea un archivo temporal y devuelve una entrada estilo $_FILES. */
function tmpUpload(string $name, string $content): array
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'auditia_tests';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $path = $dir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(6)) . '_' . basename($name);
    file_put_contents($path, $content);
    return ['name' => $name, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];
}

/** Crea un usuario auditor sin membresía en ninguna auditoría. */
function createOutsider(string $email, string $role = 'auditor'): int
{
    $existing = app(UserRepository::class)->findByEmail($email);
    if ($existing) {
        return (int) $existing['id'];
    }
    $roleId = (int) db()->scalar('SELECT id FROM roles WHERE slug = ?', [$role]);
    return app(UserRepository::class)->insert([
        'role_id' => $roleId, 'name' => 'Usuario externo de prueba', 'email' => $email,
        'password_hash' => password_hash('Prueba#Segura2026', PASSWORD_BCRYPT), 'status' => 'active', 'is_demo' => 1,
    ]);
}

/** Datos mínimos válidos para crear una auditoría. */
function auditInput(array $overrides = []): array
{
    $responsible = (string) db()->scalar("SELECT id FROM users WHERE email = 'auditor@auditia.test'");
    if (!db()->scalar("SELECT 1 FROM organizations WHERE name = 'Organización de prueba'")) {
        db()->execute("INSERT INTO organizations (name, status) VALUES ('Organización de prueba', 'active')");
    }
    return $overrides + [
        'code' => uniq('TST'), 'name' => 'Auditoría de prueba automatizada', 'auditee_organization' => 'Organización de prueba',
        'objective' => 'Verificar copias de seguridad y restauración.', 'scope' => 'Plataforma de respaldo.',
        'audit_type' => 'internal', 'start_date' => '2026-01-01', 'end_date' => '2026-03-31',
        'responsible_id' => $responsible, 'criteria_ids' => [], 'member_ids' => [],
    ];
}

function riskInput(int $auditId, array $overrides = []): array
{
    return $overrides + [
        'audit_id' => (string) $auditId, 'code' => uniq('R'), 'name' => 'Copias de seguridad sin pruebas de restauración',
        'category' => 'Continuidad del negocio', 'asset_process' => 'Plataforma de respaldo', 'threat' => 'Pérdida de datos por ransomware',
        'vulnerability' => 'No se realizan pruebas de restauración de copias de seguridad', 'consequence' => 'Imposibilidad de recuperar información',
        'probability' => '3', 'impact' => '5', 'treatment' => 'mitigate', 'identified_at' => '2026-01-10',
    ];
}

function evidenceInput(int $auditId, array $overrides = []): array
{
    return $overrides + [
        'audit_id' => (string) $auditId, 'code' => uniq('EV'), 'name' => 'Registro de copias de seguridad',
        'evidence_type' => 'record', 'source_origin' => 'Consola de respaldo', 'obtained_at' => '2026-01-15', 'classification' => 'internal',
    ];
}
