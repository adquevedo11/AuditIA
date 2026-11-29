<?php
use App\Core\View;
use App\Models\Catalog;

$tabs = ['profile' => ['Mi cuenta', 'user-cog', true]];
$tabs['platform'] = ['Plataforma', 'sliders-horizontal', can('settings.manage')];
$tabs['methodology'] = ['Metodología de riesgo', 'grid-3x3', true];
$tabs['agents'] = ['Agentes e IA', 'bot', true];
$tabs['users'] = ['Usuarios y roles', 'users', can('users.manage')];
if (!($tabs[$tab][2] ?? false)) { $tab = 'profile'; }
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Control', 'eyebrowIcon' => 'settings', 'title' => 'Configuración', 'subtitle' => 'Configuración del usuario y de la plataforma. Los cambios quedan registrados en la trazabilidad.']) ?>

<nav class="tabs" aria-label="Secciones de configuración">
    <?php foreach ($tabs as $k => [$l, $ic, $visible]): if (!$visible) continue; ?>
        <a href="<?= e(url('/settings', ['tab' => $k === 'profile' ? null : $k])) ?>" class="<?= $tab === $k ? 'is-active' : '' ?>"><?= icon($ic) ?><?= e($l) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'profile'): ?>
<div class="grid grid-2" style="align-items:start">
    <section class="card">
        <div class="card-header"><h2><?= icon('id-card') ?>Perfil</h2></div>
        <div class="card-body">
            <div class="row mb-3"><span class="avatar" style="width:48px;height:48px;font-size:1rem"><?= e(initials($user['name'])) ?></span><div><strong><?= e($user['name']) ?></strong><div class="text-sm muted"><?= e($user['email']) ?></div></div></div>
            <dl class="dl">
                <dt>Rol</dt><dd><?= e($user['role_name']) ?></dd>
                <dt>Cargo</dt><dd><?= e($user['job_title'] ?: '—') ?></dd>
                <dt>Último acceso</dt><dd><?= e(format_datetime($user['last_login_at'])) ?></dd>
                <dt>Permisos</dt><dd><?php foreach ($permissions as $p): ?><span class="tag" style="margin:2px"><?= e($p) ?></span><?php endforeach; ?></dd>
            </dl>
        </div>
    </section>
    <section class="card">
        <div class="card-header"><h2><?= icon('key-round') ?>Cambiar contraseña</h2></div>
        <form method="post" action="<?= e(url('/settings/password')) ?>" class="card-body stack" style="gap:14px">
            <?= csrf_field() ?>
            <div class="field"><label for="current_password">Contraseña actual</label><input type="password" id="current_password" name="current_password" required autocomplete="current-password"<?= error_attrs('current_password') ?>><?= error_message('current_password') ?></div>
            <div class="field"><label for="new_password">Nueva contraseña</label><input type="password" id="new_password" name="new_password" required minlength="12" maxlength="200" autocomplete="new-password"<?= error_attrs('new_password') ?>><?= error_message('new_password') ?><span class="hint">Mínimo 12 caracteres, con mayúsculas, minúsculas, números y símbolos.</span></div>
            <div class="field"><label for="new_password_confirmation">Confirmar nueva contraseña</label><input type="password" id="new_password_confirmation" name="new_password_confirmation" required minlength="12" maxlength="200" autocomplete="new-password"<?= error_attrs('new_password_confirmation') ?>><?= error_message('new_password_confirmation') ?></div>
            <div><button type="submit" class="btn btn-primary"><?= icon('save') ?>Actualizar contraseña</button></div>
        </form>
    </section>
</div>

<?php elseif ($tab === 'platform'): ?>
<section class="card">
    <div class="card-header"><h2><?= icon('sliders-horizontal') ?>Parámetros de la plataforma</h2></div>
    <form method="post" action="<?= e(url('/settings/platform')) ?>" class="card-body">
        <?= csrf_field() ?>
        <div class="form-grid">
            <?php foreach ($settings as $s): ?>
                <div class="field <?= $s['value_type'] === 'text' ? 'span-2' : '' ?>">
                    <?php if ($s['value_type'] === 'bool'): ?>
                        <label class="check"><input type="checkbox" name="<?= e($s['setting_key']) ?>" value="1"<?= checked($s['setting_value'] === '1') ?><?= (int) $s['is_editable'] ? '' : ' disabled' ?>><span><strong><?= e($s['label']) ?></strong><span class="hint" style="display:block"><?= e($s['description']) ?></span></span></label>
                    <?php else: ?>
                        <label for="s-<?= e($s['setting_key']) ?>"><?= e($s['label']) ?></label>
                        <?php if ($s['value_type'] === 'text'): ?>
                            <textarea id="s-<?= e($s['setting_key']) ?>" name="<?= e($s['setting_key']) ?>" maxlength="2000" rows="3"<?= (int) $s['is_editable'] ? '' : ' disabled' ?>><?= e($s['setting_value']) ?></textarea>
                        <?php else: ?>
                            <input type="<?= $s['value_type'] === 'int' ? 'number' : 'text' ?>" id="s-<?= e($s['setting_key']) ?>" name="<?= e($s['setting_key']) ?>" value="<?= e($s['setting_value']) ?>" maxlength="200"<?= $s['value_type'] === 'int' ? ' min="1" max="50"' : '' ?><?= (int) $s['is_editable'] ? '' : ' disabled' ?><?= error_attrs($s['setting_key']) ?>>
                        <?php endif; ?>
                        <span class="hint"><?= e($s['description']) ?></span><?= error_message($s['setting_key']) ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="form-actions"><button type="submit" class="btn btn-primary"><?= icon('save') ?>Guardar configuración</button></div>
    </form>
</section>
<div class="alert alert-info mt-3"><?= icon('server-cog') ?><div>Los secretos (credenciales de base de datos, API keys) y los parámetros de seguridad (sesión, límites de intentos) se configuran exclusivamente mediante variables de entorno (.env), nunca desde la interfaz.</div></div>

<?php elseif ($tab === 'methodology'): ?>
<div class="grid grid-main-side">
    <section class="card">
        <div class="card-header"><div><h2><?= icon('grid-3x3') ?>Bandas de nivel de riesgo</h2><div class="sub">Valor = probabilidad × impacto (1–25). Las bandas deben ser contiguas y cubrir 1–25 sin solapes.</div></div></div>
        <form method="post" action="<?= e(url('/settings/risk-levels')) ?>" class="card-body">
            <?= csrf_field() ?>
            <?= error_message('levels') ?>
            <div class="table-wrap"><table class="table table-compact">
                <thead><tr><th>Código</th><th>Etiqueta</th><th>Desde</th><th>Hasta</th><th>Color</th><th>Descripción</th></tr></thead>
                <tbody>
                <?php foreach ($levels as $l): $dis = can('settings.manage') ? '' : ' disabled'; ?>
                    <tr>
                        <td class="mono"><?= e($l['code']) ?></td>
                        <td><input type="text" name="levels[<?= e($l['id']) ?>][label]" value="<?= e($l['label']) ?>" maxlength="40" required aria-label="Etiqueta <?= e($l['code']) ?>"<?= $dis ?>></td>
                        <td><input type="number" name="levels[<?= e($l['id']) ?>][min_score]" value="<?= e($l['min_score']) ?>" min="1" max="25" required style="width:76px" aria-label="Desde"<?= $dis ?>></td>
                        <td><input type="number" name="levels[<?= e($l['id']) ?>][max_score]" value="<?= e($l['max_score']) ?>" min="1" max="25" required style="width:76px" aria-label="Hasta"<?= $dis ?>></td>
                        <td><input type="color" name="levels[<?= e($l['id']) ?>][color]" value="<?= e($l['color']) ?>" aria-label="Color" style="width:52px;padding:2px;min-height:34px"<?= $dis ?>></td>
                        <td><input type="text" name="levels[<?= e($l['id']) ?>][description]" value="<?= e($l['description']) ?>" maxlength="255" aria-label="Descripción"<?= $dis ?>></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php if (can('settings.manage')): ?>
                <div class="form-actions"><button type="submit" class="btn btn-primary" data-confirm-skip><?= icon('save') ?>Guardar metodología</button></div>
                <p class="text-xs muted">Los riesgos existentes conservan su nivel hasta que se reevalúen (edición); el cambio queda registrado.</p>
            <?php endif; ?>
        </form>
    </section>
    <aside class="card">
        <div class="card-header"><h3><?= icon('ruler') ?>Escalas</h3></div>
        <div class="card-body">
            <div class="label mb-2">Probabilidad</div>
            <?php foreach ($probability as $p): ?><div class="text-sm mb-2"><strong><?= e($p['value']) ?> · <?= e($p['label']) ?></strong><div class="text-xs muted"><?= e($p['description']) ?></div></div><?php endforeach; ?>
            <div class="label mb-2 mt-3">Impacto</div>
            <?php foreach ($impact as $p): ?><div class="text-sm mb-2"><strong><?= e($p['value']) ?> · <?= e($p['label']) ?></strong><div class="text-xs muted"><?= e($p['description']) ?></div></div><?php endforeach; ?>
        </div>
    </aside>
</div>

<?php elseif ($tab === 'agents'): ?>
<section class="card mb-3">
    <div class="card-header"><h2><?= icon('plug') ?>Proveedor de IA</h2><?= $ai['provider'] === 'demo' ? badge('Modo demostración', 'warning', 'flask-conical') : badge('Proveedor real', 'success', 'plug') ?></div>
    <div class="card-body">
        <dl class="dl">
            <dt>Proveedor</dt><dd class="mono"><?= e($ai['provider']) ?></dd>
            <dt>Modelo</dt><dd class="mono"><?= e($ai['provider'] === 'demo' ? 'motor-simulacion-determinista-v1 (no es un modelo de IA)' : $ai['model']) ?></dd>
            <dt>API key</dt><dd><?= $ai['key_configured'] ? badge('Configurada (no se muestra)', 'success', 'key-round') : badge('No configurada', 'neutral') ?></dd>
            <dt>Redacción de datos personales</dt><dd><?= $ai['redact'] ? 'Activada' : 'Desactivada' ?></dd>
            <dt>Envío de contenido de evidencias</dt><dd><?= $ai['send_content'] ? 'Permitido' : 'No permitido (solo metadatos al proveedor externo)' ?></dd>
            <dt>Límite de uso</dt><dd><?= e($ai['rate']) ?> análisis por usuario cada 10 minutos · timeout <?= e($ai['timeout']) ?> s</dd>
            <dt>Recuperación contextual</dt><dd class="mono"><?= e($ai['rag']) ?></dd>
            <dt>OCR de imágenes</dt><dd><?= $ocr->available() ? badge('Activo: ' . $ocr->name(), 'success', 'scan-text') : badge('No configurado: las imágenes se registran sin texto', 'neutral', 'scan-text') ?></dd>
        </dl>
        <p class="text-xs muted mt-2 mb-0">Se configura mediante variables de entorno (AI_PROVIDER, AI_API_KEY, AI_MODEL, AI_REDACT_PII, AI_SEND_EVIDENCE_CONTENT, RAG_STRATEGY, OCR_PROVIDER, OCR_TESSERACT_PATH).</p>
    </div>
</section>
<section class="card">
    <div class="card-header"><div><h2><?= icon('bot') ?>Registro de agentes</h2><div class="sub">Los agentes no disponen de herramientas: no ejecutan código ni comandos, no acceden a archivos ni modifican datos.</div></div></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Agente</th><th class="hide-sm">Tipo / objetivo</th><th>Versión</th><th class="hide-sm">Ejecuciones</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($agents as $a): ?>
            <tr>
                <td><strong><?= e($a['name']) ?></strong><span class="cell-sub mono"><?= e($a['slug']) ?></span><span class="cell-sub"><?= e(truncate($a['description'], 140)) ?></span></td>
                <td class="hide-sm text-sm"><?= e(Catalog::label(Catalog::ANALYSIS_TYPES, $a['agent_type'])) ?> · <?= e(Catalog::TARGET_TYPES[$a['target_type']]) ?></td>
                <td class="mono">v<?= e($a['version']) ?></td>
                <td class="hide-sm text-sm"><?= e($a['executions']) ?><span class="cell-sub"><?= $a['last_execution'] ? 'Última: ' . e(format_datetime($a['last_execution'])) : '' ?></span></td>
                <td><?= $a['status'] === 'active' ? badge('Activo', 'success') : badge('Inactivo', 'neutral') ?></td>
                <td class="actions">
                    <?php if (can('settings.manage')): ?>
                    <form method="post" action="<?= e(url('/settings/agents/' . $a['id'] . '/toggle')) ?>" data-confirm="Se <?= $a['status'] === 'active' ? 'desactivará' : 'activará' ?> el agente «<?= e($a['name']) ?>»."><?= csrf_field() ?><button type="submit" class="btn btn-secondary btn-xs"><?= $a['status'] === 'active' ? icon('pause') . 'Desactivar' : icon('play') . 'Activar' ?></button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<?php elseif ($tab === 'users'): ?>
<div class="grid grid-main-side">
    <section class="card">
        <div class="card-header"><h2><?= icon('users') ?>Usuarios</h2></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Usuario</th><th>Rol</th><th class="hide-sm">Último acceso</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><strong><?= e($u['name']) ?></strong><?= $u['is_demo'] ? ' ' . badge('Prueba', 'neutral') : '' ?><span class="cell-sub"><?= e($u['email']) ?></span></td>
                    <td class="text-sm"><?= e($u['role_name']) ?></td>
                    <td class="hide-sm text-sm"><?= e(format_datetime($u['last_login_at'])) ?></td>
                    <td><?= $u['status'] === 'active' ? badge('Activo', 'success') : badge(ucfirst($u['status']), 'neutral') ?></td>
                    <td class="actions">
                        <?php if ((int) $u['id'] !== (int) auth_user()['id']): ?>
                        <form method="post" action="<?= e(url('/settings/users/' . $u['id'] . '/status')) ?>" data-confirm="Se <?= $u['status'] === 'active' ? 'desactivará' : 'activará' ?> la cuenta de <?= e($u['name']) ?>. Una cuenta desactivada pierde el acceso de inmediato." data-confirm-tone="<?= $u['status'] === 'active' ? 'danger' : 'primary' ?>">
                            <?= csrf_field() ?><input type="hidden" name="status" value="<?= $u['status'] === 'active' ? 'inactive' : 'active' ?>">
                            <button type="submit" class="btn btn-secondary btn-xs"><?= $u['status'] === 'active' ? 'Desactivar' : 'Activar' ?></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <aside class="stack">
        <section class="card">
            <div class="card-header"><h3><?= icon('user-plus') ?>Nuevo usuario</h3></div>
            <form method="post" action="<?= e(url('/settings/users')) ?>" class="card-body stack" style="gap:12px">
                <?= csrf_field() ?>
                <div class="field"><label for="u-name">Nombre</label><input type="text" id="u-name" name="name" required minlength="3" maxlength="120" value="<?= e(old('name')) ?>"<?= error_attrs('name') ?>><?= error_message('name') ?></div>
                <div class="field"><label for="u-email">Correo</label><input type="email" id="u-email" name="email" required maxlength="190" value="<?= e(old('email')) ?>"<?= error_attrs('email') ?>><?= error_message('email') ?></div>
                <div class="field"><label for="u-title">Cargo</label><input type="text" id="u-title" name="job_title" maxlength="120" value="<?= e(old('job_title')) ?>"></div>
                <div class="field"><label for="u-role">Rol</label><select id="u-role" name="role" required><?php foreach ($roles as $r): ?><option value="<?= e($r['slug']) ?>"<?= selected($r['slug'], old('role', 'auditor')) ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="u-pass">Contraseña inicial</label><input type="password" id="u-pass" name="password" required minlength="12" maxlength="200" autocomplete="new-password"<?= error_attrs('password') ?>><?= error_message('password') ?></div>
                <button type="submit" class="btn btn-primary"><?= icon('user-plus') ?>Crear usuario</button>
            </form>
        </section>
        <section class="card">
            <div class="card-header"><h3><?= icon('shield') ?>Roles</h3></div>
            <div class="card-body"><?php foreach ($roles as $r): ?><div class="mb-2"><strong class="text-sm"><?= e($r['name']) ?></strong><div class="text-xs muted"><?= e($r['description']) ?></div></div><?php endforeach; ?></div>
        </section>
    </aside>
</div>
<?php endif; ?>
