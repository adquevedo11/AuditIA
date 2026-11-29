<?php
use App\Core\View;

$v = static fn (string $k, $d = '') => old($k, $org[$k] ?? $d);
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Catálogo', 'eyebrowIcon' => 'building-2', 'title' => $title, 'subtitle' => 'Datos de identificación de la organización auditada. Evite registrar datos personales innecesarios del contacto.']) ?>
<form method="post" action="<?= e($isEdit ? url('/organizations/' . $org['id']) : url('/organizations')) ?>" class="card">
    <?= csrf_field() ?>
    <div class="card-body">
        <div class="form-grid">
            <div class="field span-2"><label for="name">Nombre <span class="req">*</span></label><input type="text" id="name" name="name" value="<?= e($v('name')) ?>" required minlength="2" maxlength="200"<?= error_attrs('name') ?>><?= error_message('name') ?>
                <?php if ($isEdit): ?><span class="hint">Las auditorías existentes conservan el nombre que tenía la organización en su momento (instantánea histórica).</span><?php endif; ?></div>
            <div class="field"><label for="identifier">Identificador (NIT/CIF)</label><input type="text" id="identifier" name="identifier" value="<?= e($v('identifier')) ?>" maxlength="60" pattern="[A-Za-z0-9.\-]+"<?= error_attrs('identifier') ?>><?= error_message('identifier') ?></div>
            <div class="field"><label for="sector">Sector</label><input type="text" id="sector" name="sector" value="<?= e($v('sector')) ?>" maxlength="120"></div>
            <div class="field"><label for="country">País</label><input type="text" id="country" name="country" value="<?= e($v('country')) ?>" maxlength="80"></div>
            <div class="field"><label for="city">Ciudad</label><input type="text" id="city" name="city" value="<?= e($v('city')) ?>" maxlength="120"></div>
            <div class="field"><label for="contact_name">Persona o cargo de contacto</label><input type="text" id="contact_name" name="contact_name" value="<?= e($v('contact_name')) ?>" maxlength="150"></div>
            <div class="field"><label for="contact_email">Correo de contacto</label><input type="email" id="contact_email" name="contact_email" value="<?= e($v('contact_email')) ?>" maxlength="190"<?= error_attrs('contact_email') ?>><?= error_message('contact_email') ?></div>
            <div class="field span-2"><label for="description">Descripción</label><textarea id="description" name="description" maxlength="3000" rows="3"><?= e($v('description')) ?></textarea></div>
            <div class="field"><label for="status">Estado <span class="req">*</span></label><select id="status" name="status"><option value="active"<?= selected('active', $v('status')) ?>>Activa</option><option value="inactive"<?= selected('inactive', $v('status')) ?>>Inactiva (no disponible para nuevas auditorías)</option></select><?= error_message('status') ?></div>
        </div>
        <div class="form-actions">
            <a href="<?= e($isEdit ? url('/organizations/' . $org['id']) : url('/organizations')) ?>" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><?= icon('save') ?>Guardar</button>
        </div>
    </div>
</form>
