/* SMART QR CODE GENERATOR — studio : aperçu en direct (rendu serveur), contrôles, enregistrement + test de lecture */
(function () {
  'use strict';
  const form = document.getElementById('qrForm');
  if (!form) return;
  const I = window.QR_I18N || {};
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const stage = $('#qrStage');
  const dynTypes = (form.dataset.dynamicTypes || '').split(',');
  let id = parseInt(form.dataset.id || '0', 10);
  let timer = null;
  let seq = 0;
  let dirty = false;
  let lastBlocking = false;

  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const csrf = () => (form.querySelector('input[name="_csrf"]') || {}).value || '';
  const fmt = (n, d) => Number(n).toLocaleString(document.documentElement.lang || 'fr', { maximumFractionDigits: d == null ? 1 : d });

  function currentType() { return $('#qr-type').value; }

  /* ---------- champs selon le type ---------- */
  function syncType() {
    const t = currentType();
    $$('.qr-type-fields').forEach((fs) => {
      const on = fs.dataset.type === t;
      fs.hidden = !on;
      fs.disabled = !on;
    });
    const dynRadio = $('#qr-mode-d');
    const help = $('#qr-mode-help');
    const canDyn = dynTypes.includes(t);
    if (dynRadio && !dynRadio.closest('fieldset').disabled) {
      if (!canDyn && dynRadio.checked) { $('#qr-mode-s').checked = true; }
      dynRadio.disabled = !canDyn || dynRadio.hasAttribute('data-forbidden');
    }
    const mode = (form.querySelector('input[name="mode"]:checked') || form.querySelector('input[name="mode"][type="hidden"]') || {}).value || 'static';
    if (help) help.textContent = !canDyn ? help.dataset.notweb : help.dataset[mode];
  }

  function syncGradient() {
    const on = $('#d-grad').value !== 'none';
    $$('[data-show-if="gradient"]').forEach((el) => { el.hidden = !on; });
  }

  function syncOutputs(el) {
    if (!el || !el.dataset.out) return;
    const o = document.getElementById(el.dataset.out);
    if (!o) return;
    o.textContent = el.dataset.pct ? Math.round(parseFloat(el.value) * 100) + ' %' : el.value + (el.dataset.unit || '');
  }

  /* ---------- couleurs des yeux liées au premier plan tant qu'elles n'ont pas été modifiées ---------- */
  const fg = $('#dc-fg');
  const eyes = [$('#dc-eye_color'), $('#dc-eye_inner_color')].filter(Boolean);
  eyes.forEach((e) => { e.dataset.linked = e.value.toLowerCase() === fg.value.toLowerCase() ? '1' : ''; e.addEventListener('input', () => { e.dataset.linked = ''; }); });
  fg.addEventListener('input', () => { eyes.forEach((e) => { if (e.dataset.linked) e.value = fg.value; }); });

  $$('.qr-swatch').forEach((b) => b.addEventListener('click', () => {
    const tgt = document.getElementById(b.dataset.target);
    if (!tgt) return;
    tgt.value = b.dataset.color;
    tgt.dispatchEvent(new Event('input', { bubbles: true }));
  }));

  /* ---------- aperçu ---------- */
  function schedule(delay) {
    dirty = true;
    clearTimeout(timer);
    timer = setTimeout(preview, delay == null ? 280 : delay);
  }

  function showFieldErrors(errs) {
    $$('[data-error-for]').forEach((el) => { el.hidden = true; el.textContent = ''; });
    $$('.qr-type-fields:not([hidden]) .is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    const fs = $('.qr-type-fields:not([hidden])');
    Object.entries(errs || {}).forEach(([f, msg]) => {
      const box = fs && fs.querySelector('[data-error-for="' + f + '"]');
      if (box) {
        box.hidden = false;
        box.textContent = msg;
        const inp = box.parentElement.querySelector('input,select,textarea');
        if (inp) inp.classList.add('is-invalid');
      }
    });
  }

  function renderChecks(r) {
    const ul = $('#qrChecks');
    const items = [];
    (r.errors || []).forEach((c) => items.push('<li><i class="bi bi-x-octagon-fill"></i><span>' + esc(c.text) + '</span></li>'));
    (r.warnings || []).forEach((c) => items.push('<li><i class="bi bi-exclamation-triangle-fill"></i><span>' + esc(c.text) + '</span></li>'));
    if (!items.length && !Object.keys(r.field_errors || {}).length) items.push('<li><i class="bi bi-check-circle-fill"></i><span>' + esc(I.no_issue) + '</span></li>');
    Object.values(r.field_errors || {}).forEach((m) => items.unshift('<li><i class="bi bi-x-octagon-fill"></i><span>' + esc(m) + '</span></li>'));
    ul.innerHTML = items.join('');
  }

  async function preview() {
    const my = ++seq;
    stage.classList.add('is-busy');
    const fd = new FormData(form);
    fd.set('id', String(id));
    try {
      const res = await fetch(form.dataset.preview, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf() }, credentials: 'same-origin' });
      const r = await res.json();
      if (my !== seq) return;
      stage.classList.remove('is-busy');
      if (!r.success) { stage.innerHTML = '<span class="text-danger small">' + esc(r.message || I.error) + '</span>'; return; }
      stage.innerHTML = r.svg || '<span class="text-body-secondary small">' + esc(I.invalid) + '</span>';
      const dm = r.dims;
      $('[data-dim="qr_mm"]').textContent = dm ? fmt(dm.qr_mm) + ' mm' : '—';
      $('[data-dim="total"]').textContent = dm ? fmt(dm.w_mm) + ' × ' + fmt(dm.h_mm) + ' mm' : '—';
      $('[data-dim="module_mm"]').textContent = dm ? fmt(dm.module_mm, 2) + ' mm' : '—';
      $('#qrSumType').textContent = (I.types || {})[r.type] || r.type;
      $('#qrSummary').textContent = r.summary || '—';
      $('#qrPayload').textContent = r.payload || '';
      $('#qrVersion').textContent = r.info && r.info.version ? (I.version || '%v').replace('%v', r.info.version).replace(/%n/g, r.info.modules).replace('%b', r.info.bytes) : '—';
      $('#qr-contrast').textContent = r.info && r.info.contrast ? fmt(r.info.contrast, 2) + ' : 1' : '—';
      showFieldErrors(r.field_errors);
      renderChecks(r);
      lastBlocking = (r.errors || []).length > 0 || Object.keys(r.field_errors || {}).length > 0;
      $('#qrSave').disabled = lastBlocking;
      if (dirty && id) {
        const v = $('#qrVerify');
        v.className = 'qr-verify none';
        v.innerHTML = '<i class="bi bi-pencil"></i> ' + esc(I.unsaved);
      }
    } catch (e) {
      if (my === seq) { stage.classList.remove('is-busy'); stage.innerHTML = '<span class="text-danger small">' + esc(I.error) + '</span>'; }
    }
  }

  /* ---------- enregistrement + test de lecture ---------- */
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (lastBlocking) return;
    const btn = $('#qrSave');
    const label = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + esc(I.saving);
    const fd = new FormData(form);
    try {
      const res = await fetch(form.dataset.save, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf() }, credentials: 'same-origin' });
      const r = await res.json();
      const v = $('#qrVerify');
      if (!r.success) {
        showFieldErrors(r.errors || {});
        v.className = 'qr-verify ko';
        v.innerHTML = '<i class="bi bi-x-octagon-fill text-danger"></i> ' + esc(r.message || I.error);
        return;
      }
      dirty = false;
      if (!id) {
        id = r.id;
        form.dataset.id = String(id);
        form.dataset.save = r.save_url;
        form.querySelector('input[name="id"]').value = String(id);
        try { history.replaceState(null, '', r.edit_url); } catch (e) { /* ignore */ }
        $$('fieldset', form).forEach((fs) => { if (fs.querySelector('input[name="mode"]')) fs.disabled = true; });
        const m = (form.querySelector('input[name="mode"]:checked') || {}).value || 'static';
        const h = document.createElement('input'); h.type = 'hidden'; h.name = 'mode'; h.value = m; form.appendChild(h);
        if (m === 'dynamic') { $('#qr-type').disabled = true; const ht = document.createElement('input'); ht.type = 'hidden'; ht.name = 'qr_type'; ht.value = currentType(); form.appendChild(ht); }
      }
      const rec = $('#qrRecord');
      rec.hidden = false;
      rec.href = r.url;
      const ok = !!r.ready;
      const ver = (r.verify || {}).decode || {};
      v.className = 'qr-verify ' + (ok ? 'ok' : 'ko');
      v.innerHTML = (ok ? '<i class="bi bi-patch-check-fill text-success"></i> ' + esc(I.verify_ok) : '<i class="bi bi-x-octagon-fill text-danger"></i> ' + esc(I.verify_fail))
        + (ver.ms != null ? '<br><small class="text-body-secondary">' + esc((I.decoded_in || '').replace('%ms', ver.ms).replace('%e', ver.engine || '')) + '</small>' : '');
      const ex = $('#qrExports');
      ex.hidden = !ok;
      $$('a[data-format]', ex).forEach((a) => {
        a.href = r.export_url + (r.export_url.includes('?') ? '&' : '?') + 'f=' + a.dataset.format;
      });
    } catch (e) {
      const v = $('#qrVerify');
      v.className = 'qr-verify ko';
      v.textContent = I.error;
    } finally {
      btn.disabled = lastBlocking;
      btn.innerHTML = label;
    }
  });

  /* ---------- envoi de logo / document ---------- */
  $$('input[type="file"][data-upload-kind]').forEach((inp) => inp.addEventListener('change', async () => {
    if (!inp.files.length) return;
    const fd = new FormData();
    fd.append('_csrf', csrf());
    fd.append('kind', inp.dataset.uploadKind);
    fd.append('file', inp.files[0]);
    const cust = $('#l-cust');
    if (cust && inp.dataset.uploadKind === 'logo') fd.append('customer_id', cust.value);
    try {
      const res = await fetch(form.dataset.upload, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf() }, credentials: 'same-origin' });
      const r = await res.json();
      if (!r.success) { alert(r.message || I.error); return; }
      const sel = inp.dataset.uploadKind === 'logo' ? $('#d-logo') : inp.closest('.input-group').querySelector('select');
      const opt = new Option(r.name, r.id, true, true);
      sel.add(opt);
      sel.value = String(r.id);
      schedule(0);
    } catch (e) { alert(I.error); } finally { inp.value = ''; }
  }));

  /* ---------- écouteurs ---------- */
  form.addEventListener('input', (e) => { syncOutputs(e.target); if (e.target.type !== 'file') schedule(); });
  form.addEventListener('change', (e) => {
    if (e.target.id === 'qr-type' || e.target.name === 'mode') syncType();
    if (e.target.id === 'd-grad') syncGradient();
    if (e.target.type !== 'file') schedule(0);
  });
  window.addEventListener('beforeunload', (e) => { if (dirty && id) { e.preventDefault(); e.returnValue = ''; } });

  syncType();
  syncGradient();
  dirty = false;
  preview().then(() => { dirty = false; });
})();
