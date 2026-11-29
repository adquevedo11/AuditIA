<?php
$sections = [
    'Operación' => [
        ['/', 'Dashboard', 'layout-dashboard', null],
        ['/audits', 'Auditorías', 'clipboard-check', 'audits.view'],
        ['/organizations', 'Organizaciones', 'building-2', 'organizations.view'],
        ['/risks', 'Riesgos', 'shield-alert', 'risks.view'],
        ['/evidence', 'Evidencias', 'folder-open', 'evidence.view'],
    ],
    'Conocimiento e IA' => [
        ['/criteria', 'Criterios y controles', 'list-checks', 'criteria.view'],
        ['/ai', 'Centro de análisis IA', 'sparkles', 'ai.view'],
        ['/knowledge', 'Base de conocimiento', 'library', 'knowledge.view'],
    ],
    'Control' => [
        ['/traceability', 'Trazabilidad', 'fingerprint', 'logs.view'],
        ['/settings', 'Configuración', 'settings', null],
    ],
];
$pendingAi = 0;
foreach (notifications() as $n) {
    if ($n['tone'] === 'ai') {
        $pendingAi = (int) $n['text'];
    }
}
?>
<aside class="sidebar" aria-label="Navegación principal">
    <a href="<?= e(url('/')) ?>" class="brand">
        <span class="brand-mark"><?= icon('scan-search') ?></span>
        <span class="brand-text"><span class="brand-name"><?= e(app_name()) ?></span><span class="brand-tag"><?= e(setting('platform_tagline', 'Auditoría asistida por IA')) ?></span></span>
    </a>
    <nav class="nav">
        <?php foreach ($sections as $label => $items): ?>
            <?php $visible = array_filter($items, static fn ($i) => $i[3] === null || can($i[3])); ?>
            <?php if (!$visible) continue; ?>
            <div class="nav-label"><?= e($label) ?></div>
            <?php foreach ($visible as [$path, $text, $ico]): ?>
                <a href="<?= e(url($path)) ?>" class="<?= nav_active($path) ?>">
                    <?= icon($ico) ?><span><?= e($text) ?></span>
                    <?php if ($path === '/ai' && $pendingAi > 0): ?><span class="nav-count is-ai" title="Análisis pendientes de revisión"><?= e($pendingAi) ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
        <?php if (is_demo_ai()): ?>
            <div class="ai-mode" title="No se ejecuta ningún modelo de IA real">
                <span class="dot"></span>
                <span><strong>IA en modo demostración</strong>Motor de simulación determinista. No se usa un modelo real.</span>
            </div>
        <?php else: ?>
            <div class="ai-mode is-live">
                <span class="dot"></span>
                <span><strong>IA conectada</strong>Proveedor: <?= e(\App\Core\Config::get('ai.provider')) ?> · <?= e(\App\Core\Config::get('ai.model')) ?></span>
            </div>
        <?php endif; ?>
    </div>
</aside>
