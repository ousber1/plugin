/* SMART STATIONERY — fiche création : chiffrage, aperçu d'imposition, check-list, exports PNG / JPEG, calculateur. */
(function () {
  'use strict';
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const csrf = () => ($('input[name="_csrf"]') || {}).value || '';
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const L = (window.ST_I18N || {});
  const tr = (k, d) => L[k] || d;
  const money = (v) => (Number(v) || 0).toLocaleString('fr-MA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' DH';
  const num = (v, d = 0) => (Number(v) || 0).toLocaleString('fr-MA', { maximumFractionDigits: d });

  async function post(url, data) {
    const fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) Object.entries(data || {}).forEach(([k, v]) => fd.append(k, v));
    if (!fd.has('_csrf')) fd.append('_csrf', csrf());
    const r = await fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' });
    let j = null;
    try { j = await r.json(); } catch (e) { j = { success: false, message: 'HTTP ' + r.status }; }
    return j;
  }
  window.StPost = post;

  /* ---------------- Exports PNG / JPEG (300 dpi) depuis le SVG serveur ---------------- */
  async function raster(root, type) {
    const w = parseFloat(root.dataset.w), h = parseFloat(root.dataset.h);
    const dpi = 300, px = (mm) => Math.round(mm / 25.4 * dpi);
    const res = await fetch(root.dataset.svg, { credentials: 'same-origin' });
    if (!res.ok) { alert('SVG : HTTP ' + res.status); return; }
    const svg = await res.text();
    const img = new Image();
    const url = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));
    await new Promise((ok, ko) => { img.onload = ok; img.onerror = ko; img.src = url; });
    const c = document.createElement('canvas');
    c.width = px(w); c.height = px(h);
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
    ctx.drawImage(img, 0, 0, c.width, c.height);
    URL.revokeObjectURL(url);
    c.toBlob((b) => {
      const a = document.createElement('a');
      a.href = URL.createObjectURL(b); a.download = root.dataset.name + (type === 'png' ? '.png' : '.jpg');
      document.body.appendChild(a); a.click(); a.remove();
    }, type === 'png' ? 'image/png' : 'image/jpeg', 0.95);
  }
  const design = $('#stDesign');
  if (design) $$('[data-raster]').forEach((b) => b.addEventListener('click', () => raster(design, b.dataset.raster).catch((e) => alert(e.message || e))));

  /* ---------------- Chiffrage ---------------- */
  function costTable(j) {
    let h = '<div class="table-responsive"><table class="table table-sm st-cost align-middle"><thead><tr><th>' + esc(tr('item', 'Poste')) + '</th><th class="text-end">' + esc(tr('qty', 'Qté'))
      + '</th><th class="text-end">' + esc(tr('unit', 'P.U.')) + '</th><th class="text-end">' + esc(tr('total', 'Total')) + '</th></tr></thead><tbody>';
    j.lines.forEach((l) => {
      h += '<tr><td>' + esc(j.labels[l.key] || l.key) + (l.detail ? '<small class="text-body-secondary d-block">' + esc(l.detail) + '</small>' : '') + '</td><td class="text-end">' + num(l.qty, 2)
        + '</td><td class="text-end">' + num(l.unit, 4) + '</td><td class="text-end">' + money(l.total) + '</td></tr>';
    });
    h += '</tbody><tfoot><tr><th colspan="3">' + esc(tr('total_cost', 'Coût de revient')) + '</th><th class="text-end">' + money(j.total_cost) + '</th></tr>'
      + '<tr><td colspan="3">' + esc(tr('suggested', 'Prix conseillé')) + ' (' + num(j.margin_percent, 1) + ' %)</td><td class="text-end">' + money(j.suggested_price) + '</td></tr>'
      + '<tr class="table-primary"><th colspan="3">' + esc(tr('final', 'Prix de vente HT')) + (j.override_reason ? ' <small>(' + esc(j.override_reason) + ')</small>' : '') + '</th><th class="text-end">' + money(j.final_price) + '</th></tr>'
      + '<tr><td colspan="3">' + esc(tr('profit', 'Marge brute')) + ' — ' + num(j.real_margin, 1) + ' %</td><td class="text-end ' + (j.profit < 0 ? 'text-danger' : 'text-success') + '">' + money(j.profit) + '</td></tr>'
      + '</tfoot></table></div>';
    const c = j.calc || {};
    h += '<div class="row g-2 small">'
      + [['per_unit', money(j.per_unit_price) + ' / ' + money(j.per_unit_cost)], ['per_document', num(j.per_document_cost, 4) + ' DH'], ['per_copy', num(j.per_copy_cost, 4) + ' DH'],
        ['sheets', num(c.total_sheets) + ' (' + num(c.per_sheet) + '/f)'], ['hours', num(j.hours, 2) + ' h']].map(([k, v]) => '<div class="col-sm-6 col-lg-4"><div class="border rounded p-2"><div class="text-body-secondary">'
        + esc(tr('k_' + k, k)) + '</div><b>' + v + '</b></div></div>').join('') + '</div>';
    if (j.catalog_price !== null && j.catalog_price !== undefined) h += '<p class="small mt-2 mb-0"><i class="bi bi-tag"></i> ' + esc(tr('catalog', 'Prix catalogue POS')) + ' : <b>' + money(j.catalog_price) + '</b></p>';
    (j.warnings || []).forEach((w) => { h += '<div class="alert alert-warning py-1 px-2 small mt-2 mb-0">' + esc(w) + '</div>'; });
    return h;
  }
  const costing = $('#stCosting');
  if (costing) {
    const form = $('#stCostForm'), out = $('#stCostResult');
    const run = async (save) => {
      const fd = new FormData(form);
      if (save) fd.append('save', '1');
      out.style.opacity = .5;
      const j = await post(costing.dataset.url, fd);
      out.style.opacity = 1;
      if (!j.success) { out.innerHTML = '<div class="alert alert-danger">' + esc(j.message) + '</div>'; return; }
      out.innerHTML = (j.saved ? '<div class="alert alert-success py-2">' + esc(tr('saved', 'Enregistré')) + '</div>' : '') + costTable(j);
    };
    $$('[data-cost]', form).forEach((b) => b.addEventListener('click', () => run(b.dataset.cost === '1')));
    run(false);
  }
  window.StCostTable = costTable;

  /* ---------------- Calculateur rapide ---------------- */
  const calc = $('#stCalc');
  if (calc) {
    const form = $('#stCalcForm'), out = $('#stCalcResult');
    const toggle = () => {
      const opt = form.document_type_id.selectedOptions[0];
      const carnet = opt && opt.dataset.carnet === '1';
      $$('[data-carnet-only]', form).forEach((el) => { el.hidden = !carnet; });
      $$('[data-single-only]', form).forEach((el) => { el.hidden = carnet; });
    };
    const run = async () => {
      out.style.opacity = .5;
      const j = await post(calc.dataset.url, new FormData(form));
      out.style.opacity = 1;
      out.innerHTML = j.success ? '<p class="small text-body-secondary">' + esc(j.format) + '</p>' + costTable(j) : '<div class="alert alert-danger">' + esc(j.message) + '</div>';
    };
    form.addEventListener('change', (e) => { if (e.target.name === 'document_type_id') toggle(); run(); });
    form.addEventListener('submit', (e) => { e.preventDefault(); run(); });
    toggle(); run();
  }

  /* ---------------- Imposition : aperçu ---------------- */
  const imp = $('#stImpose');
  if (imp) {
    const form = $('#stImposeForm'), info = $('#stImposeInfo'), prev = $('#stSheetPreview');
    let t = null;
    const run = async () => {
      const fd = new FormData(form);
      fd.delete('_csrf');
      const j = await post(imp.dataset.url, fd);
      if (!j.success) { info.innerHTML = '<div class="alert alert-danger py-1">' + esc(j.message) + '</div>'; prev.innerHTML = ''; return; }
      info.innerHTML = '<b>' + num(j.per_sheet) + '</b> ' + esc(tr('per_sheet', 'poses / feuille')) + ' (' + j.cols + ' × ' + j.rows + ') · <b>' + num(j.sheets * (j.copies || 1)) + '</b> '
        + esc(tr('sheets', 'feuilles')) + ' · ' + num(j.utilization, 1) + ' %';
      const maxW = Math.min(prev.clientWidth || 500, 520), k = maxW / j.sheet_w;
      let h = '<div class="st-sheet" style="width:' + (j.sheet_w * k) + 'px;height:' + (j.sheet_h * k) + 'px">';
      j.slots.forEach((s, i) => { h += '<div class="slot" style="left:' + (s.x * k) + 'px;top:' + (s.y * k) + 'px;width:' + (s.w * k) + 'px;height:' + (s.h * k) + 'px"><small style="font-size:9px">' + (i + 1) + (s.rotated ? ' ↻' : '') + '</small></div>'; });
      prev.innerHTML = h + '</div>';
    };
    form.addEventListener('input', () => { clearTimeout(t); t = setTimeout(run, 250); });
    run();
  }

  /* ---------------- Check-list de production ---------------- */
  const cl = $('#stChecklist');
  if (cl) {
    $$('input[data-key]', cl).forEach((cb) => cb.addEventListener('change', async () => {
      const j = await post(cl.dataset.url, { key: cb.dataset.key, on: cb.checked ? '1' : '0' });
      if (!j.success) { cb.checked = !cb.checked; alert(j.message); }
    }));
  }

  /* ---------------- Carnet : nombre d'exemplaires ---------------- */
  const cn = $('#stCopiesN');
  if (cn) {
    const upd = () => $$('.st-copy-row').forEach((r) => { r.hidden = Number(r.dataset.i) >= Number(cn.value || 1); });
    cn.addEventListener('input', upd);
  }
})();
