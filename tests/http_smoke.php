<?php

declare(strict_types=1);

/**
 * AuditIA - Smoke test HTTP (requiere Apache + la BD principal sembrada).
 *
 *   php tests/http_smoke.php [BASE_URL]
 *   BASE_URL por defecto: http://localhost/AuditoIA
 *
 * Verifica: redirección sin sesión, cabeceras de seguridad, archivos internos
 * inaccesibles, CSRF en login, login, todas las rutas GET (200 sin errores PHP),
 * control RBAC del revisor (403) y logout.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$base = rtrim($argv[1] ?? 'http://localhost/AuditoIA', '/');
$root = dirname(__DIR__);

// --- Configuración desde .env (sin cargar la aplicación) ---
$env = [];
foreach (file($root . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    if ($line !== '' && $line[0] !== '#' && str_contains($line, '=')) {
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        $env[$k] = trim($v, "\"'");
    }
}
$password = $env['DEMO_USER_PASSWORD'] ?? '';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? '127.0.0.1', $env['DB_PORT'] ?? '3306', $env['DB_DATABASE'] ?? 'auditia'),
    $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$passed = 0;
$failed = [];
function check(bool $ok, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  OK    {$label}\n";
    } else {
        $failed[] = $label;
        echo "  FAIL  {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

/** @return array{status:int,headers:array<string,string>,body:string,location:?string} */
function http(string $method, string $url, ?string $jar, array $post = []): array
{
    $headers = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $h) use (&$headers): int {
            if (str_contains($h, ':')) {
                [$k, $v] = explode(':', $h, 2);
                $headers[strtolower(trim($k))] = trim($v);
            }
            return strlen($h);
        },
    ]);
    if ($jar !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $jar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $jar);
    }
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['status' => $status, 'headers' => $headers, 'body' => $body, 'location' => $headers['location'] ?? null];
}

function csrfFrom(string $html): ?string
{
    return preg_match('/name="_csrf"\s+value="([a-f0-9]{64})"/', $html, $m) ? $m[1] : null;
}

function hasPhpError(string $body): bool
{
    return (bool) preg_match('/Fatal error|Warning:|Notice:|Deprecated:|Parse error|Uncaught|Stack trace|PDOException|SQLSTATE/i', $body);
}

function login(string $base, string $jar, string $email, string $password): bool
{
    $page = http('GET', $base . '/login', $jar);
    $token = csrfFrom($page['body']);
    if ($token === null) {
        return false;
    }
    $r = http('POST', $base . '/login', $jar, ['_csrf' => $token, 'email' => $email, 'password' => $password]);
    return $r['status'] === 302 && !str_contains((string) $r['location'], '/login');
}

echo "AuditIA · smoke test HTTP contra {$base}\n\n";

// 1. Sin sesión
$jar = tempnam(sys_get_temp_dir(), 'auditia_jar');
$r = http('GET', $base . '/', $jar);
check($r['status'] === 302 && str_contains((string) $r['location'], '/login'), 'GET / sin sesión redirige a /login', "status {$r['status']} location {$r['location']}");

// 2. Cabeceras de seguridad
$r = http('GET', $base . '/login', $jar);
check($r['status'] === 200, 'GET /login responde 200', "status {$r['status']}");
foreach (['content-security-policy', 'x-frame-options', 'x-content-type-options', 'referrer-policy'] as $h) {
    check(isset($r['headers'][$h]), "Cabecera {$h} presente");
}
check(!isset($r['headers']['x-powered-by']) || !str_contains(strtolower($r['headers']['x-powered-by']), 'php'), 'X-Powered-By no revela PHP', $r['headers']['x-powered-by'] ?? '');
$cookie = $r['headers']['set-cookie'] ?? '';
check($cookie === '' || (stripos($cookie, 'httponly') !== false && stripos($cookie, 'samesite') !== false), 'Cookie de sesión HttpOnly + SameSite', $cookie);

// 3. Archivos internos inaccesibles
foreach (['/.env', '/.env.example', '/app/bootstrap.php', '/config/database.php', '/storage/uploads/', '/storage/logs/', '/database/migrations/001_identity_and_config.sql', '/composer.json', '/bin/console', '/routes/web.php'] as $path) {
    $r = http('GET', $base . $path, null);
    $leak = $r['status'] === 200 && (str_contains($r['body'], 'DB_PASSWORD') || str_contains($r['body'], 'CREATE TABLE') || str_contains($r['body'], '<?php') || str_contains($r['body'], 'Index of'));
    check(!$leak && $r['status'] !== 200 || ($r['status'] === 200 && !$leak && str_contains($r['body'], '<!DOCTYPE')), "{$path} no expone contenido interno", "status {$r['status']}");
}

// 4. CSRF
$r = http('POST', $base . '/login', $jar, ['email' => 'auditor@auditia.test', 'password' => $password]);
check(in_array($r['status'], [403, 419], true), 'POST /login sin _csrf → 419/403 (no 500)', "status {$r['status']}");
$r = http('POST', $base . '/login', $jar, ['_csrf' => str_repeat('a', 64), 'email' => 'auditor@auditia.test', 'password' => $password]);
check(in_array($r['status'], [403, 419], true), 'POST /login con _csrf falso → 419/403 (no 500)', "status {$r['status']}");

// 5. Credenciales erróneas: mensaje genérico
$page = http('GET', $base . '/login', $jar);
$r = http('POST', $base . '/login', $jar, ['_csrf' => (string) csrfFrom($page['body']), 'email' => 'noexiste@auditia.test', 'password' => 'x']);
check($r['status'] === 302 && str_contains((string) $r['location'], '/login'), 'Login con credenciales inválidas vuelve a /login');

// 6. Login correcto
@unlink($jar);
$jar = tempnam(sys_get_temp_dir(), 'auditia_jar');
check(login($base, $jar, 'auditor@auditia.test', $password), 'Login de auditor@auditia.test');

// 7. Todas las rutas GET con IDs reales
$ids = [
    'audits' => (int) $pdo->query("SELECT id FROM audits WHERE code = 'AUD-2026-001'")->fetchColumn(),
    'risks' => (int) $pdo->query("SELECT r.id FROM risks r JOIN audits a ON a.id = r.audit_id WHERE a.code = 'AUD-2026-001' AND r.deleted_at IS NULL ORDER BY r.id LIMIT 1")->fetchColumn(),
    'evidence' => (int) $pdo->query("SELECT e.id FROM evidence e JOIN audits a ON a.id = e.audit_id WHERE a.code = 'AUD-2026-001' AND e.deleted_at IS NULL AND e.storage_name IS NOT NULL AND e.classification <> 'restricted' ORDER BY e.id LIMIT 1")->fetchColumn(),
    'criteria' => (int) $pdo->query('SELECT id FROM criteria WHERE deleted_at IS NULL ORDER BY id LIMIT 1')->fetchColumn(),
    'knowledge/sources' => (int) $pdo->query('SELECT id FROM knowledge_sources ORDER BY id LIMIT 1')->fetchColumn(),
    'ai/analyses' => (int) $pdo->query("SELECT x.id FROM ai_analyses x JOIN audits a ON a.id = x.audit_id WHERE a.code = 'AUD-2026-001' ORDER BY x.id LIMIT 1")->fetchColumn(),
    'organizations' => (int) $pdo->query("SELECT organization_id FROM audits WHERE code = 'AUD-2026-001'")->fetchColumn(),
];
$routesSrc = (string) file_get_contents($root . '/routes/web.php');
preg_match_all("/\\\$r->get\\('([^']+)'/", $routesSrc, $m);
foreach ($m[1] as $route) {
    if ($route === '/login') {
        continue;
    }
    $path = $route;
    if (str_contains($path, '{id}')) {
        $prefix = '';
        foreach (array_keys($ids) as $p) {
            if (str_starts_with(ltrim($route, '/'), $p . '/')) {
                $prefix = $p;
            }
        }
        if ($prefix === '' || !$ids[$prefix]) {
            check(false, "GET {$route}", 'sin ID de prueba disponible');
            continue;
        }
        $path = str_replace('{id}', (string) $ids[$prefix], $route);
    }
    $r = http('GET', $base . $path, $jar);
    $isDownload = str_ends_with($route, '/download');
    $ok = $r['status'] === 200 && ($isDownload ? str_contains($r['headers']['content-disposition'] ?? '', 'attachment') : !hasPhpError($r['body']));
    check($ok, "GET {$path}", "status {$r['status']}" . (hasPhpError($r['body']) ? ' (contiene error PHP)' : ''));
}
$r = http('GET', $base . '/knowledge/search?q=' . rawurlencode('copias de seguridad'), $jar);
check($r['status'] === 200 && !hasPhpError($r['body']), 'GET /knowledge/search?q=copias de seguridad');
$r = http('GET', $base . '/audits?q=' . rawurlencode("' OR 1=1 --") . '&sort=' . rawurlencode('name;DROP TABLE x') . '&dir=asc', $jar);
check($r['status'] === 200 && !hasPhpError($r['body']), 'GET /audits con payload SQLi en filtros no rompe');
$r = http('GET', $base . '/audits?q=' . rawurlencode('<script>alert(1)</script>'), $jar);
check(!str_contains($r['body'], '<script>alert(1)</script>'), 'XSS reflejado en búsqueda escapado');
$r = http('GET', $base . '/ruta-inexistente', $jar);
check($r['status'] === 404 && !hasPhpError($r['body']), 'Ruta inexistente → 404 sin trazas', "status {$r['status']}");
$r = http('GET', $base . '/audits/99999999', $jar);
check($r['status'] === 404, 'Auditoría inexistente → 404', "status {$r['status']}");

// Logout
$dash = http('GET', $base . '/', $jar);
$token = csrfFrom($dash['body']);
$r = http('POST', $base . '/logout', $jar, ['_csrf' => (string) $token]);
check($r['status'] === 302, 'POST /logout', "status {$r['status']}");
$r = http('GET', $base . '/', $jar);
check($r['status'] === 302 && str_contains((string) $r['location'], '/login'), 'Tras logout la sesión queda invalidada');
@unlink($jar);

// 8. RBAC: revisor
$jar = tempnam(sys_get_temp_dir(), 'auditia_jar');
check(login($base, $jar, 'revisor@auditia.test', $password), 'Login de revisor@auditia.test');
$r = http('GET', $base . '/audits/create', $jar);
check($r['status'] === 403, 'Revisor: GET /audits/create → 403', "status {$r['status']}");
$r = http('GET', $base . '/settings', $jar);
check($r['status'] === 200, 'Revisor: GET /settings (perfil) → 200', "status {$r['status']}");
$aud2 = (int) $pdo->query("SELECT id FROM audits WHERE code = 'AUD-2026-002'")->fetchColumn();
$r = http('GET', $base . '/audits/' . $aud2, $jar);
check($r['status'] === 404, 'Revisor: auditoría ajena (AUD-2026-002) → 404 (IDOR)', "status {$r['status']}");
$dash = http('GET', $base . '/', $jar);
$r = http('POST', $base . '/audits', $jar, ['_csrf' => (string) csrfFrom($dash['body']), 'name' => 'x']);
check($r['status'] === 403, 'Revisor: POST /audits → 403', "status {$r['status']}");
@unlink($jar);

$total = $passed + count($failed);
echo "\nTotal: {$total}  Correctas: {$passed}  Fallidas: " . count($failed) . "\n";
exit($failed ? 1 : 0);
