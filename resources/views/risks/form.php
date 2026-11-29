<?php
use App\Core\View;
use App\Models\Catalog;

$v = static fn (string $k, $d = '') => old($k, $risk[$k] ?? $d);
$action = $isEdit ? url('/risks/' . $risk['id']) : url('/risks');
?>
<?= View::partial('components/page-header', ['eyebrow' => $isEdit ? $risk['code'] : 'Nuevo riesgo', 'eyebrowIcon' => 'shield-plus', 'title' => $title, 'subtitle' => 'El nivel del riesgo se deriva automáticamente de la matriz configurada (probabilidad × impacto); no se asigna manualmente.']) ?>

<?php if (!$auditOptions && !$isEdit): ?>
    <div class="alert alert-warning"><?= icon('alert-triangle') ?><div>No tiene auditorías en estado editable. Cree una auditoría o solicite acceso a una existente.</div></div>
<?php else: ?>
<form method="post" action="<?= e($action) ?>" class="card" data-risk-form>
    <?= csrf_field() ?>
    <div class="card-body">
        <section class="form-section">
            <h3>Identificación</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="audit_id">Auditoría <span class="req">*</span></label>
                    <?php if ($isEdit): ?>
                        <input type="text" value="<?= e($risk['audit_code'] . ' · ' . $risk['audit_name']) ?>" disabled>
                        <input type="hidden" name="audit_id" value="<?= e($risk['audit_id']) ?>">
                    <?php else: ?>
                        <select id="audit_id" name="audit_id" required<?= error_attrs('audit_id') ?>>
                            <option value="">Seleccione…</option>
                            <?php foreach ($auditOptions as $a): ?><option value="<?= e($a['id']) ?>"<?= selected($a['id'], $v('audit_id')) ?>><?= e($a['code'] . ' · ' . truncate($a['name'], 70)) ?></option><?php endforeach; ?>
                        </select><?= error_message('audit_id') ?>
                    <?php endif; ?>
                </div>
                <div class="field">
                    <label for="code">Código</label>
                    <input type="text" id="code" name="code" value="<?= e($v('code')) ?>" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9._\-]*" placeholder="Se genera automáticamente (R-00X)"<?= error_attrs('code') ?>><?= error_message('code') ?>
                </div>
                <div class="field span-2">
                    <label for="name">Nombre del riesgo <span class="req">*</span></label>
                    <input type="text" id="name" name="name" value="<?= e($v('name')) ?>" required minlength="3" maxlength="200"<?= error_attrs('name') ?>><?= error_message('name') ?>
                </div>
                <div class="field">
                    <label for="category">Categoría <span class="req">*</span></label>
                    <select id="category" name="category" required>
                        <?php foreach (Catalog::RISK_CATEGORIES as $c): ?><option value="<?= e($c) ?>"<?= selected($c, $v('category')) ?>><?= e($c) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="asset_process">Activo o proceso asociado</label>
                    <input type="text" id="asset_process" name="asset_process" value="<?= e($v('asset_process')) ?>" maxlength="200">
                </div>
                <div class="field span-2">
                    <label for="description">Descripción</label>
                    <textarea id="description" name="description" maxlength="5000" rows="2"><?= e($v('description')) ?></textarea>
                </div>
                <div class="field"><label for="threat">Amenaza</label><textarea id="threat" name="threat" maxlength="3000" rows="2"><?= e($v('threat')) ?></textarea></div>
                <div class="field"><label for="vulnerability">Vulnerabilidad</label><textarea id="vulnerability" name="vulnerability" maxlength="3000" rows="2"><?= e($v('vulnerability')) ?></textarea></div>
                <div class="field span-2"><label for="consequence">Consecuencia</label><textarea id="consequence" name="consequence" maxlength="3000" rows="2"><?= e($v('consequence')) ?></textarea></div>
            </div>
        </section>
        <section class="form-section">
            <h3>Evaluación (matriz 5×5)</h3>
            <p>Seleccione probabilidad e impacto; el valor y el nivel se calculan con la metodología vigente.</p>
            <div class="form-grid">
                <div class="field">
                    <label for="probability">Probabilidad <span class="req">*</span></label>
                    <select id="probability" name="probability" required>
                        <?php foreach ($probability as $s): ?><option value="<?= e($s['value']) ?>"<?= selected($s['value'], $v('probability')) ?> title="<?= e($s['description']) ?>"><?= e($s['value'] . ' — ' . $s['label']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="impact">Impacto <span class="req">*</span></label>
                    <select id="impact" name="impact" required>
                        <?php foreach ($impact as $s): ?><option value="<?= e($s['value']) ?>"<?= selected($s['value'], $v('impact')) ?> title="<?= e($s['description']) ?>"><?= e($s['value'] . ' — ' . $s['label']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field span-2">
                    <div class="risk-preview" aria-live="polite">
                        <div class="score-box" data-risk-score>—</div>
                        <div><strong data-risk-label>—</strong><div class="text-sm muted" data-risk-desc></div></div>
                    </div>
                </div>
            </div>
        </section>
        <section class="form-section">
            <h3>Tratamiento y seguimiento</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="treatment">Tratamiento <span class="req">*</span></label>
                    <select id="treatment" name="treatment" required>
                        <?php foreach (Catalog::TREATMENTS as $k => $l): ?><option value="<?= e($k) ?>"<?= selected($k, $v('treatment')) ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="identified_at">Fecha de identificación <span class="req">*</span></label>
                    <input type="date" id="identified_at" name="identified_at" value="<?= e($v('identified_at')) ?>" required<?= error_attrs('identified_at') ?>><?= error_message('identified_at') ?>
                </div>
                <div class="field span-2"><label for="treatment_plan">Plan de tratamiento</label><textarea id="treatment_plan" name="treatment_plan" maxlength="5000" rows="2"><?= e($v('treatment_plan')) ?></textarea></div>
                <div class="field">
                    <label for="responsible_id">Responsable del seguimiento</label>
                    <select id="responsible_id" name="responsible_id">
                        <option value="">Sin asignar</option>
                        <?php foreach ($users as $u): ?><option value="<?= e($u['id']) ?>"<?= selected($u['id'], $v('responsible_id')) ?>><?= e($u['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field"><label for="risk_owner">Propietario del riesgo (organización auditada)</label><input type="text" id="risk_owner" name="risk_owner" value="<?= e($v('risk_owner')) ?>" maxlength="150"></div>
                <div class="field span-2"><label for="observations">Observaciones</label><textarea id="observations" name="observations" maxlength="5000" rows="2"><?= e($v('observations')) ?></textarea></div>
            </div>
        </section>
        <div class="form-actions">
            <a href="<?= e($isEdit ? url('/risks/' . $risk['id']) : url('/risks')) ?>" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><?= icon('save') ?><?= $isEdit ? 'Guardar cambios' : 'Registrar riesgo' ?></button>
        </div>
    </div>
</form>
<?= json_script('risk-levels', $levelsConfig) ?>
<?php endif; ?>
