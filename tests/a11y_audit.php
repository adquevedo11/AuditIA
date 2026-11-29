<?php

declare(strict_types=1);

/**
 * AuditIA — Auditoría automática de accesibilidad (apoyo a U-10, WCAG 2.1 AA).
 *
 *   php tests/a11y_audit.php [BASE_URL]
 *
 * Revisa todas las pantallas GET autenticadas:
 *  - Controles de formulario con nombre accesible (label[for], aria-label, label envolvente).
 *  - Botones y enlaces con nombre accesible (texto, aria-label o title).
 *  - IDs duplicados, atributo lang, un único h1, imágenes con alt.
 * Además calcula el contraste WCAG de los pares de color del sistema de diseño.
 * No sustituye una revisión con lector de pantalla ni pruebas con usuarios.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Env;

$BASE = rtrim($argv[1] ?? 'http://localhost/AuditoIA', '/');
$jar = tempnam(sys_get_temp_dir(), 'a11y');
$http = static function (string $method, string $url, array $data = []) use ($jar): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 30]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, $body];
};
[, $login] = $http('GET', $BASE . '/login');
preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $login, $m);
$http('POST', $BASE . '/login', ['_csrf' => $m[1] ?? '', 'email' => 'admin@auditia.test', 'password' => (string) Env::get('DEMO_USER_PASSWORD')]);

$c = Config::get('database');
$pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['database']), $c['username'], $c['password']);
$id = static fn (string $t) => (int) $pdo->query("SELECT MIN(id) FROM {$t}")->fetchColumn();
$pages = ['/login' => 'login', '/', '/audits', '/audits/create', '/audits/' . $id('audits'), '/audits/' . $id('audits') . '?tab=relations',
    '/audits/' . $id('audits') . '/report', '/risks', '/risks?view=matrix', '/risks/create', '/risks/' . $id('risks'), '/evidence', '/evidence/create',
    '/evidence/' . $id('evidence'), '/criteria', '/criteria/create', '/criteria/' . $id('criteria'), '/knowledge', '/knowledge/search?q=copias',
    '/knowledge/sources/' . $id('knowledge_sources'), '/ai', '/ai/analyses/' . $id('ai_analyses'), '/traceability', '/settings',
    '/settings?tab=platform', '/settings?tab=methodology', '/settings?tab=agents', '/settings?tab=users'];

$issues = [];
$total = 0;
foreach ($pages as $path => $v) {
    $path = is_int($path) ? $v : $path;
    [$status, $html] = $path === '/login' ? [200, $login] : $http('GET', $BASE . $path);
    $total++;
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    $xp = new DOMXPath($doc);
    $add = static function (string $msg) use (&$issues, $path): void { $issues[$path][] = $msg; };
    if ($status !== 200) { $add("HTTP {$status}"); continue; }
    if (!$xp->query('//html[@lang]')->length) { $add('Falta atributo lang en <html>'); }
    $h1 = $xp->query('//h1')->length;
    if ($h1 !== 1) { $add("Debe haber un único h1 (hay {$h1})"); }
    $ids = [];
    foreach ($xp->query('//*[@id]') as $el) { $ids[$el->getAttribute('id')] = ($ids[$el->getAttribute('id')] ?? 0) + 1; }
    foreach ($ids as $k => $n) { if ($n > 1) { $add("ID duplicado: {$k} ({$n})"); } }
    foreach ($xp->query('//input[not(@type="hidden")] | //select | //textarea') as $el) {
        $idAttr = $el->getAttribute('id');
        $named = $el->getAttribute('aria-label') !== '' || $el->getAttribute('aria-labelledby') !== ''
            || ($idAttr !== '' && $xp->query('//label[@for="' . $idAttr . '"]')->length)
            || $xp->query('ancestor::label', $el)->length;
        if (!$named) { $add('Control sin etiqueta: <' . $el->nodeName . ' name="' . $el->getAttribute('name') . '">'); }
    }
    foreach ($xp->query('//button | //a[@href]') as $el) {
        $text = trim(preg_replace('/\s+/', ' ', $el->textContent));
        if ($text === '' && $el->getAttribute('aria-label') === '' && $el->getAttribute('title') === '') {
            $add('Botón/enlace sin nombre accesible: ' . mb_substr($doc->saveHTML($el), 0, 90));
        }
    }
    foreach ($xp->query('//img[not(@alt)]') as $el) { $add('Imagen sin alt'); }
}

// Contraste WCAG de los pares de color del sistema de diseño (texto sobre fondo)
$lum = static function (string $hex): float {
    $rgb = array_map(static fn ($h) => hexdec($h) / 255, str_split(ltrim($hex, '#'), 2));
    $lin = array_map(static fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);
    return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
};
$ratio = static function (string $a, string $b) use ($lum): float {
    [$l1, $l2] = [max($lum($a), $lum($b)), min($lum($a), $lum($b))];
    return round(($l1 + 0.05) / ($l2 + 0.05), 2);
};
$pairs = [
    'Texto principal / fondo' => ['#0f1b2d', '#f3f5f8', 4.5], 'Texto secundario (muted) / tarjeta' => ['#64748b', '#ffffff', 4.5],
    'Botón primario (texto blanco)' => ['#ffffff', '#1d63d6', 4.5], 'Enlace / tarjeta' => ['#1d63d6', '#ffffff', 4.5],
    'Badge éxito' => ['#15803d', '#ecfdf3', 4.5], 'Badge advertencia' => ['#b45309', '#fff8eb', 4.5], 'Badge error' => ['#c62828', '#fef2f2', 4.5],
    'Badge info' => ['#0e6aa8', '#eff8ff', 4.5], 'Badge IA' => ['#6b4ce6', '#f2efff', 4.5],
    'Menú lateral (texto)' => ['#c4d7de', '#0b2f3c', 4.5], 'Menú lateral (etiquetas de sección)' => ['#6f97a5', '#0b2f3c', 3.0],
    'Texto en botón de IA (sobre violeta)' => ['#ffffff', '#6b4ce6', 4.5],
];

echo "AuditIA — auditoría automática de accesibilidad ({$total} pantallas)\n\n";
$n = 0;
foreach ($issues as $p => $list) {
    echo "  {$p}\n";
    foreach (array_unique($list) as $i) { echo "     - {$i}\n"; $n++; }
}
if (!$issues) { echo "  Sin incidencias estructurales en las {$total} pantallas.\n"; }
echo "\nContraste (WCAG 2.1: 4,5:1 texto normal; 3:1 texto grande/etiquetas)\n";
$fails = 0;
foreach ($pairs as $name => [$fg, $bg, $min]) {
    $r = $ratio($fg, $bg);
    $ok = $r >= $min;
    $fails += $ok ? 0 : 1;
    printf("  %s %-42s %5.2f:1 (mín. %.1f)\n", $ok ? 'OK  ' : 'FAIL', $name, $r, $min);
}
printf("\nIncidencias estructurales: %d · pares de contraste insuficientes: %d\n", $n, $fails);
@unlink($jar);
exit($n + $fails === 0 ? 0 : 1);
