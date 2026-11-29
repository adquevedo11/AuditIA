<?php
use App\Core\View;
use App\Models\Catalog;

$v = static fn (string $k, $d = '') => old($k, $criterion[$k] ?? $d);
?>
<?= View::partial('components/page-header', ['eyebrow' => 'Catálogo', 'eyebrowIcon' => 'list-checks', 'title' => $title, 'subtitle' => 'Registre la referencia y una descripción propia. No copie textos de normas protegidas sin autorización.']) ?>
<form method="post" action="<?= e($isEdit ? url('/criteria/' . $criterion['id']) : url('/criteria')) ?>" class="card">
    <?= csrf_field() ?>
    <div class="card-body">
        <div class="form-grid">
            <div class="field">
                <label for="source_id">Fuente</label>
                <select id="source_id" name="source_id"><option value="">Criterio interno (sin fuente)</option>
                    <?php foreach ($sources as $s): ?><option value="<?= e($s['id']) ?>"<?= selected($s['id'], $v('source_id')) ?>><?= e($s['code'] . ' · ' . truncate($s['name'], 60) . ($s['version'] ? ' (' . $s['version'] . ')' : '')) ?></option><?php endforeach; ?></select>
            </div>
            <div class="field">
                <label for="code">Código o identificador <span class="req">*</span></label>
                <input type="text" id="code" name="code" value="<?= e($v('code')) ?>" required maxlength="60"<?= error_attrs('code') ?>><?= error_message('code') ?>
            </div>
            <div class="field span-2"><label for="name">Nombre <span class="req">*</span></label><input type="text" id="name" name="name" value="<?= e($v('name')) ?>" required minlength="3" maxlength="255"<?= error_attrs('name') ?>><?= error_message('name') ?></div>
            <div class="field span-2"><label for="description">Descripción (redacción propia)</label><textarea id="description" name="description" maxlength="5000" rows="3"><?= e($v('description')) ?></textarea></div>
            <div class="field"><label for="criterion_type">Tipo <span class="req">*</span></label>
                <select id="criterion_type" name="criterion_type" required><?php foreach (Catalog::CRITERION_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= selected($k, $v('criterion_type')) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="status">Estado <span class="req">*</span></label>
                <select id="status" name="status" required><?php foreach (Catalog::CRITERION_STATUS as $k => [$l]): ?><option value="<?= e($k) ?>"<?= selected($k, $v('status')) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="version">Versión</label><input type="text" id="version" name="version" value="<?= e($v('version')) ?>" maxlength="40"></div>
            <div class="field"><label for="category">Categoría</label><input type="text" id="category" name="category" value="<?= e($v('category')) ?>" maxlength="120"></div>
            <div class="field"><label for="reference">Referencia documental</label><input type="text" id="reference" name="reference" value="<?= e($v('reference')) ?>" maxlength="255"></div>
            <div class="field"><label for="section">Página o sección</label><input type="text" id="section" name="section" value="<?= e($v('section')) ?>" maxlength="120"></div>
            <div class="field span-2"><label for="notes">Notas</label><textarea id="notes" name="notes" maxlength="5000" rows="2"><?= e($v('notes')) ?></textarea></div>
            <div class="field span-2">
                <label for="authorized_fragment">Fragmento autorizado para la base de conocimiento (opcional)</label>
                <textarea id="authorized_fragment" name="authorized_fragment" maxlength="4000" rows="3" placeholder="Texto propio o con autorización de uso. Se fragmenta y se usa en la recuperación contextual de los agentes."><?= e(old('authorized_fragment')) ?></textarea>
                <span class="hint">Requiere una fuente. No incluya texto protegido por derechos de autor sin autorización.</span>
            </div>
        </div>
        <div class="form-actions">
            <a href="<?= e($isEdit ? url('/criteria/' . $criterion['id']) : url('/criteria')) ?>" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><?= icon('save') ?>Guardar</button>
        </div>
    </div>
</form>
