<?php
use App\Core\View;
use App\Models\Catalog;

$v = static fn (string $k, $d = '') => old($k, $source[$k] ?? $d);
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Base de conocimiento', 'eyebrowIcon' => 'library', 'title' => $title, 'subtitle' => 'Registre la fuente, su versión y dónde consultarla. Indique las condiciones de uso del contenido.']) ?>
<form method="post" action="<?= e($isEdit ? url('/knowledge/sources/' . $source['id']) : url('/knowledge/sources')) ?>" class="card">
    <?= csrf_field() ?>
    <div class="card-body">
        <div class="form-grid">
            <div class="field"><label for="code">Código <span class="req">*</span></label><input type="text" id="code" name="code" value="<?= e($v('code')) ?>" required maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9._\-]*"<?= error_attrs('code') ?>><?= error_message('code') ?></div>
            <div class="field"><label for="source_type">Tipo <span class="req">*</span></label><select id="source_type" name="source_type" required><?php foreach (Catalog::SOURCE_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= selected($k, $v('source_type')) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
            <div class="field span-2"><label for="name">Nombre <span class="req">*</span></label><input type="text" id="name" name="name" value="<?= e($v('name')) ?>" required minlength="3" maxlength="200"<?= error_attrs('name') ?>><?= error_message('name') ?></div>
            <div class="field"><label for="version">Versión</label><input type="text" id="version" name="version" value="<?= e($v('version')) ?>" maxlength="40"></div>
            <div class="field"><label for="publisher">Editor / emisor</label><input type="text" id="publisher" name="publisher" value="<?= e($v('publisher')) ?>" maxlength="120"></div>
            <div class="field span-2"><label for="description">Descripción</label><textarea id="description" name="description" maxlength="5000" rows="3"><?= e($v('description')) ?></textarea></div>
            <div class="field span-2"><label for="reference_location">Ubicación de consulta</label><input type="text" id="reference_location" name="reference_location" value="<?= e($v('reference_location')) ?>" maxlength="500" placeholder="URL o ubicación del ejemplar oficial"></div>
            <div class="field span-2"><label for="license_note">Nota de derechos / licencia</label><input type="text" id="license_note" name="license_note" value="<?= e($v('license_note')) ?>" maxlength="500"></div>
            <div class="field"><label for="status">Estado <span class="req">*</span></label><select id="status" name="status"><option value="active"<?= selected('active', $v('status')) ?>>Activa</option><option value="inactive"<?= selected('inactive', $v('status')) ?>>Inactiva (no se usa en la recuperación)</option></select></div>
        </div>
        <div class="form-actions">
            <a href="<?= e($isEdit ? url('/knowledge/sources/' . $source['id']) : url('/knowledge')) ?>" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><?= icon('save') ?>Guardar</button>
        </div>
    </div>
</form>
