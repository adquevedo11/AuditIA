<?php
use App\Core\View;
use App\Models\Catalog;

$v = static fn (string $k, $d = '') => old($k, $audit[$k] ?? $d);
$selCriteria = array_map('intval', (array) old('criteria_ids', $selectedCriteria));
$selMembers = array_map('intval', (array) old('member_ids', $selectedMembers));
$action = $isEdit ? url('/audits/' . $audit['id']) : url('/audits');
?>
<?= View::partial('components/page-header', ['eyebrow' => $isEdit ? $audit['code'] : 'Nueva auditoría', 'eyebrowIcon' => 'clipboard-plus', 'title' => $title, 'subtitle' => 'Defina el objetivo, el alcance, el periodo y los criterios de referencia. Los campos marcados con * son obligatorios.']) ?>

<form method="post" action="<?= e($action) ?>" class="card">
    <?= csrf_field() ?>
    <div class="card-body">
        <section class="form-section">
            <h3>Identificación</h3>
            <p>Datos generales de la auditoría y de la organización auditada.</p>
            <div class="form-grid">
                <div class="field">
                    <label for="code">Código <span class="req">*</span></label>
                    <input type="text" id="code" name="code" value="<?= e($v('code')) ?>" required maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9._\-]*"<?= error_attrs('code') ?>>
                    <span class="hint">Identificador único, p. ej. AUD-2026-004.</span><?= error_message('code') ?>
                </div>
                <div class="field">
                    <label for="audit_type">Tipo de auditoría <span class="req">*</span></label>
                    <select id="audit_type" name="audit_type" required<?= error_attrs('audit_type') ?>>
                        <?php foreach (Catalog::AUDIT_TYPES as $k => $label): ?><option value="<?= e($k) ?>"<?= selected($k, $v('audit_type')) ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select><?= error_message('audit_type') ?>
                </div>
                <div class="field span-2">
                    <label for="name">Nombre <span class="req">*</span></label>
                    <input type="text" id="name" name="name" value="<?= e($v('name')) ?>" required minlength="3" maxlength="200"<?= error_attrs('name') ?>><?= error_message('name') ?>
                </div>
                <div class="field span-2">
                    <label for="organization_id">Organización auditada <span class="req">*</span></label>
                    <select id="organization_id" name="organization_id" required<?= error_attrs('organization_id') ?>>
                        <option value="">Seleccione una organización del catálogo…</option>
                        <?php foreach ($organizations as $o): ?><option value="<?= e($o['id']) ?>"<?= selected($o['id'], $v('organization_id')) ?>><?= e($o['name'] . ($o['sector'] ? ' — ' . $o['sector'] : '')) ?></option><?php endforeach; ?>
                    </select><?= error_message('organization_id') ?>
                    <span class="hint">¿No aparece? <?php if (can('organizations.manage')): ?><a href="<?= e(url('/organizations/create')) ?>">Registre la organización</a> en el catálogo.<?php else: ?>Solicite su alta en el catálogo de organizaciones.<?php endif; ?></span>
                </div>
                <div class="field span-2">
                    <label for="description">Descripción</label>
                    <textarea id="description" name="description" maxlength="5000" rows="3"><?= e($v('description')) ?></textarea>
                </div>
            </div>
        </section>
        <section class="form-section">
            <h3>Objetivo, alcance y periodo</h3>
            <p>El objetivo y el alcance forman parte del cálculo del progreso de planificación.</p>
            <div class="form-grid">
                <div class="field span-2">
                    <label for="objective">Objetivo</label>
                    <textarea id="objective" name="objective" maxlength="5000" rows="3"><?= e($v('objective')) ?></textarea>
                </div>
                <div class="field span-2">
                    <label for="scope">Alcance</label>
                    <textarea id="scope" name="scope" maxlength="5000" rows="3"><?= e($v('scope')) ?></textarea>
                </div>
                <div class="field">
                    <label for="start_date">Fecha de inicio <span class="req">*</span></label>
                    <input type="date" id="start_date" name="start_date" value="<?= e($v('start_date')) ?>" required<?= error_attrs('start_date') ?>><?= error_message('start_date') ?>
                </div>
                <div class="field">
                    <label for="end_date">Fecha de finalización <span class="req">*</span></label>
                    <input type="date" id="end_date" name="end_date" value="<?= e($v('end_date')) ?>" required<?= error_attrs('end_date') ?>><?= error_message('end_date') ?>
                </div>
            </div>
        </section>
        <section class="form-section">
            <h3>Equipo</h3>
            <p>El responsable se incorpora automáticamente como auditor líder. Solo el equipo asignado puede acceder a la auditoría.</p>
            <div class="form-grid">
                <div class="field">
                    <label for="responsible_id">Responsable <span class="req">*</span></label>
                    <select id="responsible_id" name="responsible_id" required<?= error_attrs('responsible_id') ?>>
                        <option value="">Seleccione…</option>
                        <?php foreach ($users as $u): ?><option value="<?= e($u['id']) ?>"<?= selected($u['id'], $v('responsible_id', auth_user()['id'])) ?>><?= e($u['name'] . ' — ' . $u['role_name']) ?></option><?php endforeach; ?>
                    </select><?= error_message('responsible_id') ?>
                </div>
                <?php if (!$isEdit): ?>
                <div class="field">
                    <label for="status">Estado inicial</label>
                    <select id="status" name="status">
                        <option value="planning"<?= selected('planning', $v('status')) ?>>Planificación</option>
                        <option value="in_progress"<?= selected('in_progress', $v('status')) ?>>En ejecución</option>
                    </select>
                </div>
                <?php endif; ?>
                <div class="field span-2">
                    <span class="label">Equipo auditor</span>
                    <div class="check-list">
                        <?php foreach ($users as $u): ?>
                            <label class="check"><input type="checkbox" name="member_ids[]" value="<?= e($u['id']) ?>"<?= checked(in_array((int) $u['id'], $selMembers, true)) ?>><span><?= e($u['name']) ?><span class="cell-sub" style="display:block;font-size:.72rem;color:var(--muted)"><?= e($u['role_name']) ?></span></span></label>
                        <?php endforeach; ?>
                    </div><?= error_message('member_ids') ?>
                </div>
            </div>
        </section>
        <section class="form-section">
            <h3>Criterios de referencia</h3>
            <p>Seleccione los criterios, controles o requisitos del catálogo contra los que se auditará.</p>
            <div class="check-list">
                <?php foreach ($criteriaOptions as $c): ?>
                    <label class="check"><input type="checkbox" name="criteria_ids[]" value="<?= e($c['id']) ?>"<?= checked(in_array((int) $c['id'], $selCriteria, true)) ?>><span><strong class="mono"><?= e(($c['source_code'] ? $c['source_code'] . ' ' : '') . $c['code']) ?></strong> <?= e($c['name']) ?></span></label>
                <?php endforeach; ?>
            </div><?= error_message('criteria_ids') ?>
            <div class="form-grid mt-2">
                <div class="field span-2">
                    <label for="reference_notes">Notas sobre los criterios de referencia</label>
                    <textarea id="reference_notes" name="reference_notes" maxlength="3000" rows="2"><?= e($v('reference_notes')) ?></textarea>
                </div>
                <div class="field span-2">
                    <label for="observations">Observaciones</label>
                    <textarea id="observations" name="observations" maxlength="5000" rows="2"><?= e($v('observations')) ?></textarea>
                </div>
            </div>
        </section>
        <div class="form-actions">
            <a href="<?= e($isEdit ? url('/audits/' . $audit['id']) : url('/audits')) ?>" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary" data-loading-text="Guardando…"><?= icon('save') ?><?= $isEdit ? 'Guardar cambios' : 'Crear auditoría' ?></button>
        </div>
    </div>
</form>
