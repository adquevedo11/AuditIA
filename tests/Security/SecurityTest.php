<?php

declare(strict_types=1);

use App\AI\Orchestrator;
use App\Core\Session;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AnalysisRepository;
use App\Repositories\AuditRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\RiskRepository;
use App\Security\AccessPolicy;
use App\Security\Csrf;
use App\Security\LoginThrottle;
use App\Security\PasswordPolicy;
use App\Security\UploadValidator;
use App\Services\AuditLogService;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\EvidenceService;
use App\Services\FileStorageService;
use App\Services\ReviewService;
use App\Services\RiskService;
use function Tests\{actAs, app, assertContains, assertFalse, assertSame, assertThrows, assertTrue, auditIdByCode, createOutsider, db, test, tmpUpload};

// ---------------------------------------------------------------- SQL injection
test('SQLi: payloads en búsqueda no devuelven filas ni rompen la consulta', function (): void {
    $payloads = ["' OR 1=1 --", "\" OR \"\"=\"", "1; DROP TABLE users; --", "%' UNION SELECT password_hash FROM users --", "\\'"];
    foreach ($payloads as $p) {
        assertSame(0, app(AuditRepository::class)->search(['q' => $p], null, 1, 10)['total'], "audits q={$p}");
        assertSame(0, app(RiskRepository::class)->search(['q' => $p], null, 1, 10)['total'], "risks q={$p}");
        assertSame(0, app(EvidenceRepository::class)->search(['q' => $p], null, 1, 10)['total'], "evidence q={$p}");
    }
    assertTrue((int) db()->scalar('SELECT COUNT(*) FROM users') > 0, 'la tabla users sigue existiendo');
});

test('SQLi: sort/dir maliciosos caen al orden por defecto (lista blanca)', function (): void {
    $repo = app(AuditRepository::class);
    $default = array_column($repo->search([], null, 1, 50)['items'], 'id');
    $evil = array_column($repo->search(['sort' => 'name; DROP TABLE audits --', 'dir' => 'desc; DELETE FROM users'], null, 1, 50)['items'], 'id');
    assertSame($default, $evil);
    app(RiskRepository::class)->search(['sort' => '(SELECT SLEEP(5))', 'dir' => 'x', 'status' => "' OR '1'='1", 'level' => "x' OR 1=1 #"], null, 1, 10);
    app(AnalysisRepository::class)->search(['status' => "' OR 1=1 --"], null, 1, 10);
    app(ActivityLogRepository::class)->search(['action' => "' OR 1=1 --", 'date_from' => "2026-01-01' OR '1'='1"], null, 1, 10);
});

test('SQLi: el filtro de estado inyectado no amplía resultados', function (): void {
    assertSame(0, app(RiskRepository::class)->search(['status' => "identified' OR '1'='1"], null, 1, 10)['total']);
});

// ---------------------------------------------------------------- IDOR / control de acceso
test('IDOR: usuario sin membresía no accede a auditorías ni recursos hijos (404)', function (): void {
    createOutsider('intruso@auditia.test');
    $audit = auditIdByCode('AUD-2026-001');
    $risk = (int) db()->scalar('SELECT id FROM risks WHERE audit_id = ? LIMIT 1', [$audit]);
    $ev = (int) db()->scalar("SELECT id FROM evidence WHERE audit_id = ? AND storage_name IS NOT NULL LIMIT 1", [$audit]);
    $analysis = (int) db()->scalar('SELECT id FROM ai_analyses WHERE audit_id = ? LIMIT 1', [$audit]);
    $suggestion = (int) db()->scalar("SELECT s.id FROM ai_suggestions s JOIN ai_analyses x ON x.id = s.analysis_id WHERE x.audit_id = ? AND s.status = 'pending' LIMIT 1", [$audit]);

    actAs('intruso@auditia.test');
    assertFalse(app(AccessPolicy::class)->canAccessAudit($audit));
    assertSame([], app(AccessPolicy::class)->accessibleAuditIds());
    assertThrows(NotFoundException::class, fn () => app(AuditService::class)->getAccessible($audit));
    assertThrows(NotFoundException::class, fn () => app(RiskService::class)->getAccessible($risk));
    assertThrows(NotFoundException::class, fn () => app(RiskService::class)->update($risk, []));
    assertThrows(NotFoundException::class, fn () => app(EvidenceService::class)->getAccessible($ev));
    assertThrows(NotFoundException::class, fn () => app(EvidenceService::class)->download($ev));
    assertThrows(NotFoundException::class, fn () => app(ReviewService::class)->getAnalysis($analysis));
    assertThrows(NotFoundException::class, fn () => app(ReviewService::class)->decide($suggestion, 'accept', null));
    assertThrows(NotFoundException::class, fn () => app(Orchestrator::class)->run('evidence_analyst', $ev));
    assertThrows(ValidationException::class, fn () => app(RiskService::class)->create(['audit_id' => '999999']));
    assertSame(0, app(AuditRepository::class)->search([], app(AccessPolicy::class)->accessibleAuditIds(), 1, 10)['total']);
});

test('IDOR: el revisor no accede a AUD-2026-002 (no es miembro) pero sí a AUD-2026-001', function (): void {
    actAs('revisor@auditia.test');
    assertFalse(app(AccessPolicy::class)->canAccessAudit(auditIdByCode('AUD-2026-002')));
    assertTrue(app(AccessPolicy::class)->canAccessAudit(auditIdByCode('AUD-2026-001')));
    assertThrows(NotFoundException::class, fn () => app(AuditService::class)->getAccessible(auditIdByCode('AUD-2026-002')));
});

test('RBAC: el revisor no tiene permisos de creación; el administrador accede a todo', function (): void {
    $u = actAs('revisor@auditia.test');
    $auth = app(\App\Security\Auth::class);
    assertFalse($auth->can('audits.create'));
    assertFalse($auth->can('risks.manage'));
    assertTrue($auth->can('ai.review'));
    actAs('admin@auditia.test');
    assertSame(null, app(AccessPolicy::class)->accessibleAuditIds());
    assertTrue(app(AccessPolicy::class)->canAccessAudit(auditIdByCode('AUD-2026-002')));
});

test('Evidencia restringida: solo responsable/creador/admin puede descargar', function (): void {
    $ev = (int) db()->scalar("SELECT id FROM evidence WHERE classification = 'restricted' AND storage_name IS NOT NULL LIMIT 1");
    actAs('revisor@auditia.test');
    assertThrows(\App\Exceptions\ForbiddenException::class, fn () => app(EvidenceService::class)->download($ev));
    assertSame(1, (int) db()->scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'evidence.download_denied' AND entity_id = ?", [$ev]));
});

// ---------------------------------------------------------------- Cargas de archivos
test('Upload: rechaza extensiones y contenidos peligrosos', function (): void {
    $v = app(UploadValidator::class);
    $cases = [
        ['shell.php', 'hola'],
        ['informe.php.txt', 'texto normal'],
        ['nota.txt', "<?php system(\$_GET['c']); ?>"],
        ['nota2.txt', "<script>alert(1)</script>"],
        ['falso.pdf', 'esto no es un PDF'],
        ['vacio.txt', ''],
        ['imagen.png', 'GIF89a no es png'],
        ['pagina.html', '<html></html>'],
        ['imagen.svg', '<svg></svg>'],
    ];
    foreach ($cases as [$name, $content]) {
        assertThrows(ValidationException::class, fn () => $v->validate(tmpUpload($name, $content)), "debe rechazar {$name}");
    }
    assertThrows(ValidationException::class, fn () => $v->validate(['name' => 'x.txt', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE]));
});

test('Upload: rechaza archivos que superan el tamaño máximo', function (): void {
    $max = app(UploadValidator::class)->maxBytes();
    $file = tmpUpload('grande.txt', '');
    $h = fopen($file['tmp_name'], 'wb');
    $chunk = str_repeat('a', 1024 * 1024);
    for ($i = 0; $i <= intdiv($max, 1024 * 1024); $i++) {
        fwrite($h, $chunk);
    }
    fclose($h);
    $e = assertThrows(ValidationException::class, fn () => app(UploadValidator::class)->validate($file));
    assertContains('tamaño', implode(' ', $e->errors()));
    unlink($file['tmp_name']);
});

test('Upload: acepta TXT válido y sanea el nombre original (path traversal)', function (): void {
    $meta = app(UploadValidator::class)->validate(tmpUpload('informe.txt', 'Contenido válido de prueba'));
    assertSame('txt', $meta['extension']);
    assertSame('text/plain', $meta['mime']);
    $name = app(UploadValidator::class)->sanitizeOriginalName('..\\..\\windows/system32/<script>evil.txt');
    assertFalse(str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, '<'), $name);
});

test('FileStorage: path() rechaza traversal y nombres no generados', function (): void {
    $fs = app(FileStorageService::class);
    foreach (['../.env', '..\\..\\app\\bootstrap.php', 'evil.php', str_repeat('a', 60) . '.php', '/etc/passwd', str_repeat('g', 60) . '.txt'] as $bad) {
        assertThrows(\RuntimeException::class, fn () => $fs->path($bad), "debe rechazar {$bad}");
    }
    assertFalse($fs->exists('../.env'));
});

// ---------------------------------------------------------------- CSRF, contraseñas, fuerza bruta
test('CSRF: tokens vacíos, nulos o erróneos son rechazados', function (): void {
    $token = Csrf::token();
    assertSame(64, strlen($token));
    assertTrue(Csrf::validate($token));
    assertFalse(Csrf::validate(''));
    assertFalse(Csrf::validate(null));
    assertFalse(Csrf::validate(str_repeat('0', 64)));
    Csrf::rotate();
    assertFalse(Csrf::validate($token), 'token anterior inválido tras rotación');
    Session::forget('_csrf_token');
    assertFalse(Csrf::validate($token));
});

test('Política de contraseñas y hashing', function (): void {
    $p = app(PasswordPolicy::class);
    assertTrue(count($p->violations('corta')) >= 3);
    assertTrue(count($p->violations('todominusculas123!')) > 0);
    assertSame([], $p->violations('Segura#Clave2026'));
    assertTrue(count($p->violations('Laura#Segura2026', 'laura@auditia.test')) > 0, 'no debe contener el usuario');
    $hash = $p->hash('Segura#Clave2026');
    assertFalse(str_contains($hash, 'Segura'));
    assertTrue($p->verify('Segura#Clave2026', $hash));
    assertFalse($p->verify('otra', $hash));
});

test('Fuerza bruta: bloqueo tras N intentos fallidos y sin fuga de la contraseña en logs', function (): void {
    $svc = app(AuthService::class);
    $ip = '203.0.113.' . random_int(1, 200);
    $max = (int) \App\Core\Config::get('security.login.max_attempts', 5);
    $secret = 'ClaveFiltrada#' . bin2hex(random_bytes(3));
    for ($i = 0; $i < $max; $i++) {
        assertFalse($svc->attempt('auditor@auditia.test', $secret, $ip));
    }
    assertThrows(BusinessRuleException::class, fn () => $svc->attempt('auditor@auditia.test', $secret, $ip));
    assertTrue(app(LoginThrottle::class)->lockoutSeconds('auditor@auditia.test', $ip) > 0);
    assertSame(0, (int) db()->scalar('SELECT COUNT(*) FROM activity_logs WHERE metadata LIKE ? OR user_agent LIKE ?', ["%{$secret}%", "%{$secret}%"]));
    assertSame(0, (int) db()->scalar('SELECT COUNT(*) FROM login_attempts WHERE identifier_hash LIKE ?', ['%auditor%']), 'el correo se guarda como hash');
    foreach (glob(BASE_PATH . '/storage/logs/*.log') ?: [] as $f) {
        assertFalse(str_contains((string) file_get_contents($f), $secret), "contraseña en {$f}");
    }
    // Usuario inexistente: misma respuesta (sin enumeración)
    assertFalse($svc->attempt('noexiste@auditia.test', 'Cualquiera#123', '198.51.100.7'));
});

// ---------------------------------------------------------------- Trazabilidad
test('Trazabilidad: metadatos sensibles se omiten', function (): void {
    app(AuditLogService::class)->log('test.sensitive', null, null, null, ['password' => 'x1', 'api_key' => 'x2', 'contexto' => 'visible']);
    $meta = (string) db()->scalar("SELECT metadata FROM activity_logs WHERE action = 'test.sensitive' ORDER BY id DESC LIMIT 1");
    assertFalse(str_contains($meta, 'x1') || str_contains($meta, 'x2'));
    assertContains('visible', $meta);
});

test('Trazabilidad: la cadena de hashes es válida', function (): void {
    $r = app(AuditLogService::class)->verifyChain();
    assertTrue($r['valid'], 'roto en ' . var_export($r['broken_at'], true));
    assertTrue($r['checked'] > 10);
});

test('Trazabilidad: UPDATE y DELETE bloqueados por triggers', function (): void {
    assertThrows(\PDOException::class, fn () => db()->execute("UPDATE activity_logs SET action = 'manipulado' WHERE id = 1"));
    assertThrows(\PDOException::class, fn () => db()->execute('DELETE FROM activity_logs WHERE id = 1'));
});

// Este caso debe ser el último: elimina el trigger en la BD de pruebas.
test('Trazabilidad: verifyChain detecta manipulación directa en la BD', function (): void {
    db()->execute('DROP TRIGGER IF EXISTS trg_activity_logs_no_update');
    $target = (int) db()->scalar('SELECT id FROM activity_logs ORDER BY id LIMIT 1 OFFSET 5');
    db()->execute("UPDATE activity_logs SET action = 'manipulado' WHERE id = ?", [$target]);
    $r = app(AuditLogService::class)->verifyChain();
    assertFalse($r['valid']);
    assertSame($target, $r['broken_at']);
});
