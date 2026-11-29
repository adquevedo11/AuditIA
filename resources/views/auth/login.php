<div class="auth-page">
    <section class="auth-hero" aria-hidden="true">
        <div class="brand">
            <span class="brand-mark"><?= icon('scan-search') ?></span>
            <span class="brand-text"><span class="brand-name"><?= e(app_name()) ?></span><span class="brand-tag"><?= e(setting('platform_tagline', 'Auditoría asistida por IA')) ?></span></span>
        </div>
        <div>
            <h1>Auditorías más rigurosas, con agentes de IA que proponen y auditores que deciden.</h1>
            <p>Gestione riesgos, evidencias y criterios en un único espacio de trabajo, con análisis preliminares trazables y revisión humana obligatoria.</p>
            <ul class="auth-points">
                <li><?= icon('shield-check') ?><span>Seguridad desde el diseño: control de acceso por auditoría, trazabilidad encadenada e inmutable.</span></li>
                <li><?= icon('sparkles') ?><span>Agentes especializados con contexto mínimo, referencias verificables y defensa frente a inyección de instrucciones.</span></li>
                <li><?= icon('user-check') ?><span>Cada sugerencia se acepta, modifica o rechaza de forma explícita y queda registrada.</span></li>
            </ul>
        </div>
        <p class="auth-quote">El agente procesa y propone; el auditor revisa, valida y decide.</p>
    </section>
    <section class="auth-form-wrap">
        <div class="auth-card">
            <h2>Iniciar sesión</h2>
            <p class="muted">Acceda con su cuenta corporativa.</p>
            <?php if ($msg = flash('error')): ?>
                <div class="alert alert-danger mb-3" role="alert"><?= icon('alert-octagon') ?><div><?= e($msg) ?></div></div>
            <?php endif; ?>
            <form method="post" action="<?= e(url('/login')) ?>" autocomplete="on">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="email">Correo electrónico</label>
                    <input type="email" id="email" name="email" value="<?= e(old('email')) ?>" required maxlength="190" autocomplete="username" autofocus>
                </div>
                <div class="field">
                    <label for="password">Contraseña</label>
                    <input type="password" id="password" name="password" required maxlength="200" autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-primary btn-block" data-loading-text="Verificando…"><?= icon('log-in') ?>Entrar</button>
            </form>
        </div>
    </section>
</div>
