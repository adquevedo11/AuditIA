<?php

declare(strict_types=1);

/**
 * AuditIA - Runner de pruebas sin dependencias externas.
 *
 *   php tests/run.php            Ejecuta todas las pruebas (Unit, Integration, Security)
 *   php tests/run.php Security   Ejecuta solo un grupo
 *
 * Usa una base de datos SEPARADA (auditia_test) que se recrea en cada ejecución.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

// La BD de pruebas se fija ANTES de cargar la aplicación (Env::get prioriza getenv).
putenv('DB_DATABASE=auditia_test');
putenv('AI_PROVIDER=demo');

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/bootstrap.php';
require BASE_PATH . '/database/Migrator.php';
foreach (glob(BASE_PATH . '/database/seeders/*.php') as $seederFile) {
    require_once $seederFile;
}
require __DIR__ . '/support.php';

use App\Core\Container;
use Database\Migrator;
use Database\Seeders\DatabaseSeeder;

$isTty = function_exists('stream_isatty') && @stream_isatty(STDOUT);
$color = static fn (string $code, string $text): string => $isTty ? "\033[{$code}m{$text}\033[0m" : $text;

echo $color('1', "AuditIA · pruebas automatizadas") . " (BD: auditia_test)\n";
echo "Preparando base de datos de pruebas...\n";
ob_start();
try {
    $migrator = new Migrator(BASE_PATH . '/database/migrations');
    $migrator->dropAll();
    $migrator->migrate();
    Container::getInstance()->get(DatabaseSeeder::class)->run();
} catch (Throwable $e) {
    ob_end_clean();
    fwrite(STDERR, "No se pudo preparar la BD de pruebas: " . $e->getMessage() . "\n");
    exit(2);
}
ob_end_clean();
\App\Core\Container::getInstance()->get(\App\Security\Auth::class)->actAs(null);

$only = $argv[1] ?? null;
foreach (['Unit', 'Integration', 'Security'] as $group) {
    if ($only !== null && strcasecmp($only, $group) !== 0) {
        continue;
    }
    $files = glob(__DIR__ . "/{$group}/*.php") ?: [];
    sort($files);
    foreach ($files as $file) {
        Tests\TestRegistry::$currentGroup = $group . '/' . basename($file, '.php');
        require $file;
    }
}

$passed = 0;
$failed = [];
$currentGroup = null;
foreach (Tests\TestRegistry::$tests as [$group, $name, $fn]) {
    if ($group !== $currentGroup) {
        echo "\n" . $color('1;36', $group) . "\n";
        $currentGroup = $group;
    }
    try {
        $fn();
        $passed++;
        echo '  ' . $color('32', 'OK  ') . " {$name}\n";
    } catch (Throwable $e) {
        $failed[] = "{$group} › {$name}";
        $detail = $e instanceof Tests\AssertionFailed ? $e->getMessage() : get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
        echo '  ' . $color('31', 'FAIL') . " {$name}\n       " . $color('31', $detail) . "\n";
    } finally {
        Tests\resetAuth();
    }
}

$total = $passed + count($failed);
echo "\n" . str_repeat('─', 60) . "\n";
echo "Total: {$total}  " . $color('32', "Correctas: {$passed}") . '  ' . ($failed ? $color('31', 'Fallidas: ' . count($failed)) : 'Fallidas: 0') . "\n";
foreach ($failed as $f) {
    echo $color('31', "  ✗ {$f}") . "\n";
}
exit($failed ? 1 : 0);
