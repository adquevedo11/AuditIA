<?php
use App\Core\View;
use App\Services\ActivityPresenter;

$headerActions = can('logs.verify') ? '<form method="post" action="' . e(url('/traceability/verify')) . '">' . csrf_field() . '<button type="submit" class="btn btn-primary">' . icon('shield-check') . 'Verificar integridad</button></form>' : '';
$resultBadge = ['success' => ['Éxito', 'success'], 'failure' => ['Fallo', 'danger'], 'denied' => ['Denegado', 'warning']];
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Control', 'eyebrowIcon' => 'fingerprint', 'title' => 'Trazabilidad', 'subtitle' => 'Registro inmutable de actividades. Cada evento se encadena con SHA-256 al anterior; la base de datos impide modificarlo o eliminarlo.', 'actions' => $headerActions]) ?>

<div class="alert alert-info mb-3"><?= icon('lock') ?><div>Este registro es información sensible y de solo lectura. No contiene contraseñas, tokens, secretos ni contenido documental. <?= auth_user()['role_slug'] !== 'admin' ? 'Se muestran sus eventos y los de las auditorías a las que tiene acceso.' : '' ?></div></div>

<section class="card">
    <form method="get" class="filters">
        <div class="field"><label for="audit_id">Auditoría</label><select id="audit_id" name="audit_id" data-autosubmit><option value="">Todas</option><?php foreach ($auditOptions as $a): ?><option value="<?= e($a['id']) ?>"<?= selected($a['id'], $filters['audit_id']) ?>><?= e($a['code']) ?></option><?php endforeach; ?></select></div>
        <?php if ($users): ?><div class="field"><label for="user_id">Usuario</label><select id="user_id" name="user_id" data-autosubmit><option value="">Todos</option><?php foreach ($users as $u): ?><option value="<?= e($u['id']) ?>"<?= selected($u['id'], $filters['user_id']) ?>><?= e($u['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="field"><label for="action">Acción</label><select id="action" name="action" data-autosubmit><option value="">Todas</option><?php foreach ($actions as $act): ?><option value="<?= e($act) ?>"<?= selected($act, $filters['action']) ?>><?= e(ActivityPresenter::label($act)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="result">Resultado</label><select id="result" name="result" data-autosubmit><option value="">Todos</option><?php foreach ($resultBadge as $k => [$l]): ?><option value="<?= e($k) ?>"<?= selected($k, $filters['result']) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="date_from">Desde</label><input type="date" id="date_from" name="date_from" value="<?= e($filters['date_from']) ?>"></div>
        <div class="field"><label for="date_to">Hasta</label><input type="date" id="date_to" name="date_to" value="<?= e($filters['date_to']) ?>"></div>
        <button class="btn btn-secondary" type="submit" data-no-loading><?= icon('filter') ?>Filtrar</button>
        <?php if (array_filter($filters)): ?><a class="btn btn-ghost" href="<?= e(url('/traceability')) ?>">Limpiar</a><?php endif; ?>
    </form>
    <?php if (!$page['items']): ?>
        <?= View::partial('components/empty-state', ['icon' => 'fingerprint', 'title' => 'Sin eventos', 'text' => 'No hay eventos que coincidan con los filtros.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>#</th><th>Fecha</th><th>Usuario</th><th>Acción</th><th class="hide-sm">Entidad</th><th>Resultado</th><th class="hide-sm">IP</th><th class="hide-sm">Detalle</th><th class="hide-sm">Hash</th></tr></thead>
        <tbody>
        <?php foreach ($page['items'] as $ev): [$rl, $rt] = $resultBadge[$ev['result']]; $meta = json_decode((string) $ev['metadata'], true) ?: []; ?>
            <tr>
                <td class="mono text-xs"><?= e($ev['id']) ?></td>
                <td class="nowrap text-sm"><?= e(format_datetime($ev['created_at'])) ?></td>
                <td class="text-sm"><?= e($ev['user_name'] ?? 'Sistema') ?></td>
                <td class="text-sm"><strong><?= e(ActivityPresenter::label($ev['action'])) ?></strong><span class="cell-sub mono"><?= e($ev['action']) ?></span></td>
                <td class="hide-sm text-sm nowrap"><?= e($ev['entity_type'] ?? '—') ?><?= $ev['entity_id'] ? ' #' . e($ev['entity_id']) : '' ?></td>
                <td><?= badge($rl, $rt) ?></td>
                <td class="hide-sm mono text-xs"><?= e($ev['ip_address'] ?? '—') ?></td>
                <td class="hide-sm text-xs" style="max-width:280px"><span class="mono" style="word-break:break-word"><?= e(truncate(json_encode($meta, JSON_UNESCAPED_UNICODE) ?: '', 160)) ?></span></td>
                <td class="hide-sm mono text-xs" title="<?= e($ev['hash']) ?>"><?= e(substr($ev['hash'], 0, 10)) ?>…</td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= View::partial('components/pagination', ['page' => $page]) ?>
    <?php endif; ?>
</section>
