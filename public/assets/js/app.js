/* AuditIA — interacción de interfaz (sin dependencias, compatible con CSP script-src 'self'). */
(function () {
  'use strict';

  const $ = (sel, ctx = document) => ctx.querySelector(sel);
  const $$ = (sel, ctx = document) => Array.from(ctx.querySelectorAll(sel));
  const readJson = (id) => {
    const el = document.getElementById(id);
    if (!el) return null;
    try { return JSON.parse(el.textContent); } catch (e) { return null; }
  };
  const icons = () => { if (window.lucide) window.lucide.createIcons(); };

  /* ---------- Toasts ---------- */
  const toastStack = () => {
    let stack = $('.toast-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.className = 'toast-stack';
      stack.setAttribute('role', 'status');
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }
    return stack;
  };
  const toast = (type, message) => {
    const map = { success: 'check-circle-2', error: 'alert-octagon', warning: 'alert-triangle', info: 'info' };
    const el = document.createElement('div');
    el.className = 'toast t-' + type;
    const icon = document.createElement('i');
    icon.setAttribute('data-lucide', map[type] || 'info');
    const text = document.createElement('div');
    text.textContent = message; // textContent: nunca se interpreta HTML
    const close = document.createElement('button');
    close.className = 'toast-close';
    close.type = 'button';
    close.setAttribute('aria-label', 'Cerrar notificación');
    close.innerHTML = '<i data-lucide="x"></i>';
    el.append(icon, text, close);
    toastStack().appendChild(el);
    icons();
    const remove = () => { el.classList.add('is-leaving'); setTimeout(() => el.remove(), 220); };
    close.addEventListener('click', remove);
    setTimeout(remove, type === 'error' ? 9000 : 5500);
  };
  window.AuditIA = { toast };

  /* ---------- Sidebar móvil ---------- */
  const initSidebar = () => {
    $$('[data-sidebar-toggle]').forEach((btn) => btn.addEventListener('click', () => {
      const open = document.body.classList.toggle('sidebar-open');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }));
    const backdrop = $('.sidebar-backdrop');
    if (backdrop) backdrop.addEventListener('click', () => document.body.classList.remove('sidebar-open'));
  };

  /* ---------- Dropdowns ---------- */
  const initDropdowns = () => {
    $$('[data-dropdown]').forEach((dd) => {
      const trigger = $('[data-dropdown-trigger]', dd);
      if (!trigger) return;
      trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        const open = !dd.classList.contains('is-open');
        $$('[data-dropdown].is-open').forEach((o) => { o.classList.remove('is-open'); const t = $('[data-dropdown-trigger]', o); if (t) t.setAttribute('aria-expanded', 'false'); });
        dd.classList.toggle('is-open', open);
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    });
    document.addEventListener('click', (e) => {
      $$('[data-dropdown].is-open').forEach((dd) => { if (!dd.contains(e.target)) dd.classList.remove('is-open'); });
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        $$('[data-dropdown].is-open').forEach((dd) => dd.classList.remove('is-open'));
        document.body.classList.remove('sidebar-open');
      }
    });
  };

  /* ---------- Modales ---------- */
  const initModals = () => {
    $$('[data-modal-open]').forEach((btn) => btn.addEventListener('click', () => {
      const dlg = document.getElementById(btn.getAttribute('data-modal-open'));
      if (dlg && typeof dlg.showModal === 'function') {
        // Prefijar campos del modal desde data-* del botón
        $$('[data-fill]', dlg).forEach((input) => {
          const key = input.getAttribute('data-fill');
          if (btn.dataset[key] !== undefined) input.value = btn.dataset[key];
        });
        dlg.showModal();
        const first = $('input:not([type=hidden]), select, textarea', dlg);
        if (first) first.focus();
      }
    }));
    $$('[data-modal-close]').forEach((btn) => btn.addEventListener('click', () => {
      const dlg = btn.closest('dialog');
      if (dlg) dlg.close();
    }));
    $$('dialog.modal').forEach((dlg) => dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); }));
  };

  /* ---------- Confirmaciones (sin alert/confirm nativos) ---------- */
  const initConfirm = () => {
    const dlg = document.getElementById('confirm-dialog');
    if (!dlg) return;
    let pendingForm = null;
    const reasonWrap = $('#confirm-reason-wrap', dlg);
    const reason = $('#confirm-reason', dlg);
    $$('form[data-confirm]').forEach((form) => form.addEventListener('submit', (e) => {
      if (form.dataset.confirmed === '1') return;
      e.preventDefault();
      pendingForm = form;
      $('#confirm-title', dlg).textContent = form.dataset.confirmTitle || 'Confirmar acción';
      $('#confirm-message', dlg).textContent = form.dataset.confirm;
      const needsReason = form.hasAttribute('data-confirm-reason');
      reasonWrap.hidden = !needsReason;
      reason.value = '';
      reason.required = needsReason;
      $('#confirm-label', dlg).textContent = form.dataset.confirmReasonLabel || 'Motivo';
      const ok = $('#confirm-ok', dlg);
      ok.className = 'btn ' + (form.dataset.confirmTone === 'danger' ? 'btn-danger' : 'btn-primary');
      ok.textContent = form.dataset.confirmButton || 'Confirmar';
      dlg.showModal();
      (needsReason ? reason : ok).focus();
    }));
    $('#confirm-ok', dlg).addEventListener('click', () => {
      if (!pendingForm) return;
      if (!reasonWrap.hidden) {
        if (reason.value.trim().length < 3) { reason.setAttribute('aria-invalid', 'true'); reason.focus(); return; }
        const field = pendingForm.dataset.confirmReason || 'comment';
        let hidden = pendingForm.querySelector('input[name="' + field + '"]');
        if (!hidden) { hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = field; pendingForm.appendChild(hidden); }
        hidden.value = reason.value.trim();
      }
      pendingForm.dataset.confirmed = '1';
      dlg.close();
      if (typeof pendingForm.requestSubmit === 'function') pendingForm.requestSubmit(); else pendingForm.submit();
    });
  };

  /* ---------- Validación y estados de carga ---------- */
  const initForms = () => {
    $$('form').forEach((form) => {
      form.addEventListener('submit', (e) => {
        if (form.hasAttribute('data-confirm') && form.dataset.confirmed !== '1') return;
        if (!form.hasAttribute('novalidate-js') && !form.checkValidity()) {
          e.preventDefault();
          form.classList.add('was-validated');
          const invalid = $(':invalid:not(fieldset)', form);
          if (invalid) {
            invalid.focus();
            toast('warning', invalid.validationMessage || 'Revise los campos obligatorios.');
          }
          return;
        }
        const btn = e.submitter || $('button[type=submit]', form);
        if (btn && !btn.hasAttribute('data-no-loading')) {
          btn.classList.add('is-loading');
          if (btn.dataset.loadingText) btn.lastChild && (btn.lastChild.textContent = ' ' + btn.dataset.loadingText);
        }
        if (form.hasAttribute('data-ai-run')) {
          const overlay = document.getElementById('ai-loading');
          if (overlay) overlay.classList.add('is-visible');
        }
      });
    });
    // Autoenvío de filtros
    $$('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form && el.form.submit()));
  };

  /* ---------- Carga de archivos ---------- */
  const initFileInputs = () => {
    $$('[data-file-drop]').forEach((zone) => {
      const input = $('input[type=file]', zone);
      const info = $('.file-info', zone);
      const max = parseInt(zone.dataset.maxBytes || '0', 10);
      const allowed = (zone.dataset.allowed || '').split(',').filter(Boolean);
      const show = () => {
        const f = input.files && input.files[0];
        if (!f) { info.textContent = ''; return; }
        const ext = f.name.split('.').pop().toLowerCase();
        const kb = f.size / 1024;
        const size = kb > 1024 ? (kb / 1024).toFixed(1) + ' MB' : kb.toFixed(0) + ' KB';
        info.textContent = f.name + ' · ' + size;
        input.setCustomValidity('');
        if (allowed.length && allowed.indexOf(ext) === -1) input.setCustomValidity('Formato no permitido. Use: ' + allowed.join(', ').toUpperCase());
        else if (max && f.size > max) input.setCustomValidity('El archivo supera el tamaño máximo permitido.');
        if (input.validationMessage) toast('warning', input.validationMessage);
      };
      input.addEventListener('change', show);
      ['dragenter', 'dragover'].forEach((ev) => zone.addEventListener(ev, (e) => { e.preventDefault(); zone.classList.add('is-dragover'); }));
      ['dragleave', 'drop'].forEach((ev) => zone.addEventListener(ev, () => zone.classList.remove('is-dragover')));
      zone.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; show(); } });
    });
  };

  /* ---------- Campos condicionales por tipo de evidencia ---------- */
  const initConditional = () => {
    $$('[data-toggle-source]').forEach((select) => {
      const update = () => {
        const v = select.value;
        $$('[data-show-when]').forEach((el) => {
          const values = el.getAttribute('data-show-when').split(',');
          el.hidden = values.indexOf(v) === -1 && values.indexOf('*') === -1;
        });
      };
      select.addEventListener('change', update);
      update();
    });
  };

  /* ---------- Cálculo en vivo de la matriz de riesgo ---------- */
  const initRiskCalc = () => {
    const form = $('[data-risk-form]');
    const levels = readJson('risk-levels');
    if (!form || !levels) return;
    const p = $('[name=probability]', form);
    const i = $('[name=impact]', form);
    const box = $('[data-risk-score]', form);
    const label = $('[data-risk-label]', form);
    const desc = $('[data-risk-desc]', form);
    const preview = $('.risk-preview', form);
    const update = () => {
      const score = (parseInt(p.value, 10) || 0) * (parseInt(i.value, 10) || 0);
      const level = levels.find((l) => score >= l.min && score <= l.max);
      box.textContent = score || '—';
      label.textContent = level ? level.label + ' (' + level.min + '–' + level.max + ')' : 'Seleccione probabilidad e impacto';
      desc.textContent = level ? level.description : 'El nivel se calcula como probabilidad × impacto según la matriz configurada.';
      preview.style.setProperty('--risk-color', level ? level.color : '#94a3b8');
    };
    p.addEventListener('change', update);
    i.addEventListener('change', update);
    update();
  };

  /* ---------- Barras de progreso ---------- */
  const initProgress = () => {
    $$('.progress[data-value] > span').forEach((bar) => {
      const v = Math.max(0, Math.min(100, parseInt(bar.parentElement.dataset.value, 10) || 0));
      bar.style.width = v + '%';
    });
  };

  /* ---------- Gráficos del dashboard ---------- */
  const initCharts = () => {
    const data = readJson('dashboard-charts');
    if (!data || !window.Chart) return;
    const Chart = window.Chart;
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.color = '#64748b';
    Chart.defaults.plugins.legend.labels.boxWidth = 10;
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    const palette = ['#1f7a8c', '#1d63d6', '#b45309', '#15803d', '#94a3b8', '#6b4ce6', '#0e6aa8', '#c62828', '#ca8a04'];
    const make = (id, cfg) => { const el = document.getElementById(id); if (el) new Chart(el, cfg); };
    const empty = (arr) => !arr.length || arr.every((d) => !d.value);
    const emptyNote = (id) => { const el = document.getElementById(id); if (el) el.parentElement.innerHTML = '<div class="empty"><p>Sin datos suficientes para graficar.</p></div>'; };

    if (empty(data.audits)) emptyNote('chart-audits'); else make('chart-audits', {
      type: 'doughnut',
      data: { labels: data.audits.map((d) => d.label), datasets: [{ data: data.audits.map((d) => d.value), backgroundColor: ['#0e6aa8', '#1d63d6', '#b45309', '#15803d', '#94a3b8'], borderWidth: 2, borderColor: '#fff' }] },
      options: { maintainAspectRatio: false, cutout: '68%', plugins: { legend: { position: 'right' } } },
    });
    if (empty(data.risks)) emptyNote('chart-risks'); else make('chart-risks', {
      type: 'bar',
      data: { labels: data.risks.map((d) => d.label), datasets: [{ label: 'Riesgos', data: data.risks.map((d) => d.value), backgroundColor: data.risks.map((d) => d.color), borderRadius: 6, maxBarThickness: 46 }] },
      options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f6' } }, x: { grid: { display: false } } } },
    });
    if (empty(data.evidence)) emptyNote('chart-evidence'); else make('chart-evidence', {
      type: 'bar',
      data: { labels: data.evidence.map((d) => d.label), datasets: [{ label: 'Evidencias', data: data.evidence.map((d) => d.value), backgroundColor: palette, borderRadius: 6, maxBarThickness: 22 }] },
      options: { indexAxis: 'y', maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f6' } }, y: { grid: { display: false } } } },
    });
    if (data.activity) {
      if (empty(data.activity)) emptyNote('chart-activity'); else make('chart-activity', {
        type: 'line',
        data: { labels: data.activity.map((d) => d.label), datasets: [{ label: 'Eventos', data: data.activity.map((d) => d.value), borderColor: '#6b4ce6', backgroundColor: 'rgba(107,76,230,.12)', fill: true, tension: .3, pointRadius: 3 }] },
        options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef2f6' } }, x: { grid: { display: false } } } },
      });
    }
    if (empty(data.progress)) emptyNote('chart-progress'); else make('chart-progress', {
      type: 'bar',
      data: { labels: data.progress.map((d) => d.label), datasets: [{ label: 'Progreso (%)', data: data.progress.map((d) => d.value), backgroundColor: '#1f7a8c', borderRadius: 6, maxBarThickness: 34 }] },
      options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, max: 100, ticks: { callback: (v) => v + '%' }, grid: { color: '#eef2f6' } }, x: { grid: { display: false } } } },
    });
  };

  /* ---------- Filtro de opciones en selectores largos ---------- */
  const initSelectFilter = () => {
    $$('[data-filter-select]').forEach((input) => {
      const select = document.getElementById(input.dataset.filterSelect);
      if (!select) return;
      input.addEventListener('input', () => {
        const term = input.value.trim().toLowerCase();
        $$('option', select).forEach((opt) => {
          if (!opt.value) return;
          opt.hidden = term !== '' && opt.textContent.toLowerCase().indexOf(term) === -1;
        });
        $$('optgroup', select).forEach((g) => { g.hidden = $$('option', g).every((o) => o.hidden); });
      });
    });
  };

  /* ---------- Ejecución asíncrona de análisis con progreso real ---------- */
  const initAnalysisRunner = () => {
    const box = $('[data-analysis-runner]');
    if (!box || !window.fetch) return;
    const stateText = { pending: 'En espera', running: 'En curso…', done: 'Completado', failed: 'Error' };
    const render = (progress) => {
      Object.keys(progress || {}).forEach((key) => {
        const li = $('[data-step="' + key + '"]', box);
        if (!li) return;
        const st = progress[key].status;
        li.className = 'is-' + st;
        $('.step-state', li).textContent = stateText[st] + (progress[key].at ? ' · ' + progress[key].at : '');
      });
    };
    if (box.dataset.status === 'pending') {
      fetch(box.dataset.executeUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'X-CSRF-Token': box.dataset.csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      }).catch(() => { /* el sondeo detecta el resultado o el worker lo completará */ });
    }
    let failures = 0;
    const poll = () => {
      fetch(box.dataset.statusUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then((r) => r.json())
        .then((data) => {
          render(data.progress);
          if (data.status !== 'pending' && data.status !== 'running') { setTimeout(() => window.location.reload(), 500); return; }
          setTimeout(poll, 700);
        })
        .catch(() => { if (++failures < 20) setTimeout(poll, 1500); });
    };
    setTimeout(poll, 300);
  };

  /* ---------- Bloques ocultables (preferencia local del usuario) ---------- */
  const initDismissible = () => {
    $$('[data-dismissible]').forEach((el) => {
      const key = 'auditia.dismissed.' + el.dataset.dismissible;
      try { if (window.localStorage.getItem(key) === '1') { el.hidden = true; return; } } catch (e) { /* almacenamiento no disponible */ }
      const btn = $('[data-dismiss]', el);
      if (btn) btn.addEventListener('click', () => {
        el.hidden = true;
        try { window.localStorage.setItem(key, '1'); } catch (e) { /* sin persistencia */ }
      });
    });
  };

  /* ---------- Mensajes flash del servidor → toasts ---------- */
  const initFlash = () => {
    const flash = readJson('flash-data');
    if (!flash) return;
    ['success', 'error', 'warning', 'info'].forEach((type) => { if (flash[type]) toast(type, flash[type]); });
  };

  document.addEventListener('DOMContentLoaded', () => {
    icons();
    initSidebar();
    initDropdowns();
    initModals();
    initConfirm();
    initForms();
    initFileInputs();
    initConditional();
    initRiskCalc();
    initProgress();
    initCharts();
    initSelectFilter();
    initAnalysisRunner();
    initDismissible();
    initFlash();
  });
})();
