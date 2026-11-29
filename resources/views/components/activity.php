<?php
/** Lista de actividad (eventos de trazabilidad). Variables: $events */
$map = [
    'auth' => ['log-in', 'neutral'], 'audit' => ['clipboard-check', 'primary'], 'risk' => ['shield-alert', 'primary'],
    'evidence' => ['folder-open', 'primary'], 'ai' => ['sparkles', 'ai'], 'relation' => ['git-compare-arrows', 'primary'],
    'criterion' => ['list-checks', 'neutral'], 'knowledge' => ['library', 'neutral'], 'settings' => ['settings', 'neutral'],
    'security' => ['shield-x', 'danger'], 'report' => ['file-text', 'neutral'],
];
?>
<?php if (empty($events)): ?>
    <?= \App\Core\View::partial('components/empty-state', ['icon' => 'history', 'title' => 'Sin actividad', 'text' => 'Todavía no hay eventos registrados.']) ?>
<?php else: ?>
<ul class="timeline">
    <?php foreach ($events as $ev): ?>
        <?php
        $prefix = explode('.', $ev['action'])[0];
        [$ico, $tone] = $map[$prefix] ?? ['activity', 'neutral'];
        if ($ev['result'] !== 'success') { $tone = 'danger'; }
        if (str_ends_with($ev['action'], 'accepted') || str_ends_with($ev['action'], 'reviewed') || str_contains($ev['action'], 'validated')) { $tone = 'success'; }
        ?>
        <li>
            <span class="t-icon tone-<?= e($tone) ?>"><?= icon($ico) ?></span>
            <div class="t-body">
                <div><strong><?= e(\App\Services\ActivityPresenter::describe($ev)) ?></strong></div>
                <div class="t-meta"><?= e($ev['user_name'] ?? 'Sistema') ?> · <span title="<?= e(format_datetime($ev['created_at'])) ?>"><?= e(time_ago($ev['created_at'])) ?></span></div>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
