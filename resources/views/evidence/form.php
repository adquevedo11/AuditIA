<?php
use App\Core\View;
use App\Models\Catalog;

$v = static fn (string $k, $d = '') => old($k, $item[$k] ?? $d);
$action = $isEdit ? url('/evidence/' . $item['id']) : url('/evidence');
?>
<?= View::partial('components/page-header', ['eyebrow' => $isEdit ? $item['code'] : 'Nueva evidencia', 'eyebrowIcon' => 'upload', 'title' => $title, 'subtitle' => 'Registre archivos, enlaces o evidencias textuales. El contenido se trata siempre como información no confiable.']) ?>

<?php if (!$auditOptions && !$isEdit): ?>
    <div class="alert alert-warning"><?= icon('alert-triangle') ?><div>No tiene auditorías en estado editable.</div></div>
<?php else: ?>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="card">
    <?= csrf_field() ?>
    <div class="card-body">
        <section class="form-section">
            <h3>Datos de la evidencia</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="audit_id">Auditoría <span class="req">*</span></label>
                    <?php if ($isEdit): ?>
                        <input type="text" value="<?= e($item['audit_code'] . ' · ' . $item['audit_name']) ?>" disabled><input type="hidden" name="audit_id" value="<?= e($item['audit_id']) ?>">
                    <?php else: ?>
                        <select id="audit_id" name="audit_id" required<?= error_attrs('audit_id') ?>>
                            <option value="">Seleccione…</option>
                            <?php foreach ($auditOptions as $a): ?><option value="<?= e($a['id']) ?>"<?= selected($a['id'], $v('audit_id')) ?>><?= e($a['code'] . ' · ' . truncate($a['name'], 70)) ?></option><?php endforeach; ?>
                        </select><?= error_message('audit_id') ?>
                    <?php endif; ?>
                </div>
                <div class="field">
                    <label for="code">Código</label>
                    <input type="text" id="code" name="code" value="<?= e($v('code')) ?>" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9._\-]*" placeholder="Se genera automáticamente (EV-00X)"<?= error_attrs('code') ?>><?= error_message('code') ?>
                </div>
                <div class="field span-2">
                    <label for="name">Nombre <span class="req">*</span></label>
                    <input type="text" id="name" name="name" value="<?= e($v('name')) ?>" required minlength="3" maxlength="200"<?= error_attrs('name') ?>><?= error_message('name') ?>
                </div>
                <div class="field">
                    <label for="evidence_type">Tipo <span class="req">*</span></label>
                    <select id="evidence_type" name="evidence_type" required data-toggle-source>
                        <?php foreach (Catalog::EVIDENCE_TYPES as $k => [$l]): ?><option value="<?= e($k) ?>"<?= selected($k, $v('evidence_type')) ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="classification">Clasificación <span class="req">*</span></label>
                    <select id="classification" name="classification" required>
                        <?php foreach (Catalog::CLASSIFICATIONS as $k => [$l]): ?><option value="<?= e($k) ?>"<?= selected($k, $v('classification')) ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                    <span class="hint">«Restringida» limita la descarga al responsable de la evidencia.</span>
                </div>
                <div class="field"><label for="source_origin">Origen / fuente</label><input type="text" id="source_origin" name="source_origin" value="<?= e($v('source_origin')) ?>" maxlength="200" placeholder="Área, sistema o persona que la entregó"></div>
                <div class="field"><label for="obtained_at">Fecha de obtención</label><input type="date" id="obtained_at" name="obtained_at" value="<?= e($v('obtained_at')) ?>"<?= error_attrs('obtained_at') ?>><?= error_message('obtained_at') ?></div>
                <div class="field">
                    <label for="responsible_id">Responsable</label>
                    <select id="responsible_id" name="responsible_id"><option value="">Sin asignar</option>
                        <?php foreach ($users as $u): ?><option value="<?= e($u['id']) ?>"<?= selected($u['id'], $v('responsible_id', auth_user()['id'])) ?>><?= e($u['name']) ?></option><?php endforeach; ?></select>
                </div>
                <div class="field span-2"><label for="description">Descripción</label><textarea id="description" name="description" maxlength="5000" rows="2"><?= e($v('description')) ?></textarea></div>
            </div>
        </section>
        <section class="form-section">
            <h3>Contenido</h3>
            <p>Adjunte un archivo, un enlace o un contenido textual (al menos uno).</p>
            <?php if (!$isEdit): ?>
            <div class="field mb-3" data-show-when="document,record,screenshot,config_file,report,interview,text,other">
                <label class="label" for="file">Archivo</label>
                <div class="file-drop" data-file-drop data-max-bytes="<?= e($maxBytes) ?>" data-allowed="<?= e(implode(',', $allowed)) ?>">
                    <?= icon('upload-cloud') ?>
                    <div class="text-sm"><strong>Arrastre un archivo aquí</strong> o selecciónelo</div>
                    <div class="text-xs muted">Formatos: <?= e(strtoupper(implode(', ', $allowed))) ?> · Máximo <?= e(format_bytes($maxBytes)) ?></div>
                    <input type="file" id="file" name="file" aria-describedby="file-hint" accept=".<?= e(implode(',.', $allowed)) ?>"<?= error_attrs('file') ?>>
                    <div class="file-info" aria-live="polite"></div>
                </div>
                <?= error_message('file') ?>
                <span class="hint" id="file-hint">El archivo se valida por extensión, tipo MIME real, firma y contenido; se almacena con un nombre aleatorio fuera del directorio público.</span>
            </div>
            <?php elseif ($item['original_name']): ?>
                <div class="alert alert-info mb-3"><?= icon('paperclip') ?><div>Archivo actual: <strong><?= e($item['original_name']) ?></strong>. Por integridad, el archivo de una evidencia no se reemplaza; registre una nueva evidencia si dispone de otra versión.</div></div>
            <?php endif; ?>
            <div class="form-grid">
                <div class="field span-2" data-show-when="link,document,report,other,screenshot,config_file,record">
                    <label for="external_url">Enlace (URL)</label>
                    <input type="url" id="external_url" name="external_url" value="<?= e($v('external_url')) ?>" maxlength="500" placeholder="https://"<?= error_attrs('external_url') ?>><?= error_message('external_url') ?>
                </div>
                <div class="field span-2" data-show-when="text,interview,other,record">
                    <label for="text_content">Contenido textual</label>
                    <textarea id="text_content" name="text_content" maxlength="50000" rows="6"<?= error_attrs('text_content') ?>><?= e($v('text_content')) ?></textarea><?= error_message('text_content') ?>
                    <span class="hint">Para entrevistas, notas o evidencias textuales. Evite registrar datos personales innecesarios.</span>
                </div>
                <div class="field span-2"><label for="observations">Observaciones</label><textarea id="observations" name="observations" maxlength="5000" rows="2"><?= e($v('observations')) ?></textarea></div>
            </div>
        </section>
        <div class="form-actions">
            <a href="<?= e($isEdit ? url('/evidence/' . $item['id']) : url('/evidence')) ?>" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><?= icon('save') ?><?= $isEdit ? 'Guardar cambios' : 'Registrar evidencia' ?></button>
        </div>
    </div>
</form>
<?php endif; ?>
