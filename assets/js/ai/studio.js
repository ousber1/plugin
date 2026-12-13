/* =====================================================================
   HO CREATIVE — Assistant de design IA : outils de travail
   Générateur, retouche d'image, identité visuelle, réseaux sociaux, photo produit, rédaction.
   Toutes les générations passent par le serveur (fournisseur configuré, budget contrôlé) ;
   chaque résultat devient un nouveau fichier du projet : rien n'est jamais écrasé.
   ===================================================================== */
(function () {
  'use strict';
  var A = window.HocAI, B = A.B, T = A.T, esc = A.esc, $ = function (s, r) { return (r || document).querySelector(s); };
  var tool = B.tool;
  var gen = !!(B.can && B.can.generate);

  /* ---------- Polices (aperçus et compositions) ---------- */
  var FONT_CSS = 'https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;800&family=Montserrat:wght@400;600;800&family=Playfair+Display:wght@600;800&display=swap';
  if (!document.querySelector('link[data-ai-fonts]')) {
    var lk = document.createElement('link'); lk.rel = 'stylesheet'; lk.href = FONT_CSS; lk.setAttribute('data-ai-fonts', '1'); document.head.appendChild(lk);
  }
  function fontsReady() {
    return Promise.all(['800 40px Montserrat', '400 20px Montserrat', '800 40px Cairo', '400 20px Cairo'].map(function (f) { return document.fonts.load(f).catch(function () {}); }));
  }

  /* ---------- Statut, projet, modèle ---------- */
  var statusEl = $('#aiStatus');
  function status(text) {
    if (!statusEl) { return; }
    statusEl.classList.toggle('d-none', !text);
    if (text) { statusEl.querySelector('[data-text]').textContent = text; }
  }
  var busy = false;
  function lock(on) {
    busy = on;
    document.querySelectorAll('#aiRun, #aiAgain, #bLogoGo, [data-ai-act]').forEach(function (b) { b.disabled = on || !gen; });
  }

  function renderProjectBox() {
    var box = $('#aiProjectBox');
    if (!box) { return; }
    var p = B.project;
    if (!p) { box.innerHTML = '<div class="small text-body-secondary"><i class="bi bi-folder-plus"></i> ' + esc(T('project_auto')) + '</div>'; return; }
    box.innerHTML = '<div class="small text-body-secondary">' + esc(T('project')) + '</div>'
      + '<div class="fw-semibold"><a href="' + esc(p.url) + '">' + esc(p.number) + '</a> — ' + esc(p.title) + '</div>'
      + (p.customer ? '<div class="small"><i class="bi bi-person"></i> ' + esc(p.customer) + '</div>' : '')
      + '<div class="d-flex gap-1 mt-1"><a class="btn btn-sm btn-outline-secondary" href="' + esc(p.url) + '"><i class="bi bi-folder2-open"></i> ' + esc(T('open')) + '</a>'
      + '<a class="btn btn-sm btn-outline-secondary" href="' + esc(p.editor) + '"><i class="bi bi-vector-pen"></i> ' + esc(T('menu.editor')) + '</a></div>';
    ['#aiTitle', '#aiCust'].forEach(function (s) { var el = $(s); if (el) { el.closest('div.mb-2, div.mb-3').classList.add('d-none'); } });
  }
  document.addEventListener('ai:project', renderProjectBox);

  var modelSel = $('#aiModel');
  function fillModels(op) {
    if (!modelSel) { return; }
    var list = (B.caps && B.caps[op]) || [];
    modelSel.innerHTML = list.length ? list.map(function (m) { return '<option value="' + m.id + '">' + esc(m.label) + '</option>'; }).join('')
      : '<option value="">' + esc(T('no_model')) + '</option>';
    modelSel.dataset.op = op;
  }
  function modelFor(op) { return modelSel && modelSel.dataset.op === op && modelSel.value ? parseInt(modelSel.value, 10) : null; }

  function projectExtra(kind, more) {
    var title = $('#aiTitle'), cust = $('#aiCustId');
    return Object.assign({ kind: kind, title: title ? title.value.trim() : '', customer_id: cust && cust.value ? parseInt(cust.value, 10) : null }, more || {});
  }

  /* ---------- Demande (texte envoyé au modèle) : construite par le serveur, modifiable ---------- */
  var promptEl = $('#aiPrompt'), promptDirty = false;
  if (promptEl) { promptEl.addEventListener('input', function () { promptDirty = true; }); }
  async function buildPrompt(type, brief, force) {
    if (promptEl && promptDirty && !force && promptEl.value.trim()) { return promptEl.value.trim(); }
    var d = await A.api(A.link('prompt'), { body: { type: type, brief: brief } });
    if (promptEl) { promptEl.value = d.prompt; promptDirty = false; }
    return d.prompt;
  }

  function quality() { var q = $('#aiQuality'); return q ? q.value : 'auto'; }

  /* ---------- Résultats (cartes) ---------- */
  var results = $('#aiResults');
  var compareSel = new Set();
  function card(asset, extra) {
    var el = document.createElement('div');
    el.className = 'ai-card';
    el.dataset.id = asset.id;
    el.innerHTML = '<a class="ai-card-img" href="' + esc(asset.url) + '" target="_blank" rel="noopener"><img src="' + esc(asset.url) + '" alt="' + esc(asset.label || '') + '" loading="lazy"></a>'
      + '<div class="ai-card-body"><div class="d-flex justify-content-between gap-1"><span class="small fw-semibold text-truncate">' + esc(asset.label || T('asset_kind.' + asset.kind)) + '</span>'
      + '<span class="form-check m-0"><input class="form-check-input" type="checkbox" data-cmp aria-label="' + esc(T('compare')) + '"></span></div>'
      + '<div class="small text-body-secondary">' + (asset.w ? asset.w + ' × ' + asset.h + ' px' : 'SVG') + (asset.alpha ? ' · ' + esc(T('transparent')) : '') + '</div>'
      + (extra && extra.note ? '<div class="small text-warning-emphasis">' + esc(extra.note) + '</div>' : '')
      + '<div class="d-flex flex-wrap gap-1 mt-2" data-actions></div></div>';
    var act = el.querySelector('[data-actions]');
    function btn(icon, label, fn, cls) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'btn btn-sm ' + (cls || 'btn-outline-secondary'); b.title = label; b.setAttribute('aria-label', label);
      b.innerHTML = '<i class="bi ' + icon + '"></i>';
      b.addEventListener('click', function () { fn(b); });
      act.appendChild(b);
      return b;
    }
    btn(asset.favorite ? 'bi-star-fill text-warning' : 'bi-star', T('favorite'), async function (b) {
      try { var d = await A.api(A.link('assets/' + asset.id + '/favorite'), { method: 'POST' }); b.querySelector('i').className = 'bi ' + (d.favorite ? 'bi-star-fill text-warning' : 'bi-star'); }
      catch (e) { A.toast(e.message, 'danger'); }
    });
    if (gen && (B.caps.image_edit || []).length && asset.mime !== 'image/svg+xml') {
      var v = btn('bi-shuffle', T('variation'), function () { variation(asset); });
      v.setAttribute('data-ai-act', '1');
    }
    if (gen && asset.mime !== 'image/svg+xml') {
      btn('bi-brush', T('menu.image-editor'), function () { location.href = A.link('image-editor', { project: B.project.id, asset: asset.id }); });
    }
    btn('bi-vector-pen', T('to_editor'), function () { toEditor({ background: { assetId: asset.id } }); });
    btn('bi-download', T('download'), function () { location.href = A.withQuery(asset.url, { download: 1 }); });
    if (extra && extra.actions) { extra.actions(btn, el); }
    if (gen) {
      btn('bi-trash', T('delete'), async function () {
        if (!confirm(T('confirm_delete_file'))) { return; }
        try { await A.api(A.link('assets/' + asset.id + '/delete'), { method: 'POST' }); el.remove(); } catch (e) { A.toast(e.message, 'danger'); }
      }, 'btn-outline-danger');
    }
    el.querySelector('[data-cmp]').addEventListener('change', function (e) {
      if (e.target.checked) { compareSel.add(asset); } else { compareSel.forEach(function (a) { if (a.id === asset.id) { compareSel.delete(a); } }); }
      var cb = $('#aiCompareBtn'); if (cb) { cb.classList.toggle('d-none', compareSel.size < 2); }
    });
    return el;
  }
  function addResults(assets, extra) {
    if (!results) { return; }
    assets.slice().reverse().forEach(function (a) { results.prepend(card(a, extra)); });
    var em = $('#aiResultsEmpty'); if (em) { em.classList.add('d-none'); }
  }
  var cmpBtn = $('#aiCompareBtn');
  if (cmpBtn) {
    cmpBtn.addEventListener('click', function () {
      var list = Array.from(compareSel).slice(0, 4), col = 12 / Math.max(2, list.length);
      $('#aiCompareBody').innerHTML = list.map(function (a) {
        return '<div class="col-md-' + col + ' text-center"><img class="img-fluid ai-checker" src="' + esc(a.url) + '" alt=""><div class="small mt-1">' + esc(a.label || '') + ' · ' + a.w + '×' + a.h + '</div></div>';
      }).join('');
      bootstrap.Modal.getOrCreateInstance($('#aiCompareModal')).show();
    });
  }

  async function variation(asset) {
    if (busy) { return; }
    lock(true);
    try {
      var prompt = (await A.api(A.link('prompt'), { body: { type: 'edit', brief: { preset: 'variation', extra: '' } } })).prompt;
      var job = await A.runJob({ operation: 'image_edit', project_id: B.project.id, prompt: prompt, input_asset_ids: [asset.id],
        params: { n: 1, size: A.sizeFor(asset.w / Math.max(1, asset.h)), quality: quality() }, label: T('variation_of', { name: asset.label || '#' + asset.id }) }, status);
      addResults(job.assets);
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }

  /** Ouvre l'éditeur avec une mise en page de départ (images du projet, textes, couleurs). */
  function toEditor(starter, projectId) {
    var pid = projectId || (B.project && B.project.id);
    if (!pid) { return; }
    try { sessionStorage.setItem('aiStarter:' + pid, JSON.stringify(starter)); } catch (e) { /* stockage indisponible */ }
    location.href = A.link('projects/' + pid + '/editor');
  }

  /** Crée un projet de mise en page (format donné) et y recopie des fichiers (le logo, l'image…). */
  async function newDesignProject(format, title, copyAssets, brief) {
    var d = await A.api(B.urls.projects, { body: { kind: 'design', format: format, title: title, customer_id: B.project ? B.project.customer_id : null, brief: brief || null, category: null } });
    var map = {};
    for (var i = 0; i < (copyAssets || []).length; i++) {
      var src = copyAssets[i];
      var blob = await (await fetch(A.assetUrl(src.id), { credentials: 'same-origin' })).blob();
      var up = await A.upload(d.project.id, blob, { kind: src.kind || 'upload', label: src.label || '', operation: 'copy' });
      map[src.id] = up.asset.id;
    }
    return { project: d.project, map: map };
  }

  /* ---------- Chargement des fichiers d'un projet existant ---------- */
  function imageAssets() { return (B.assets || []).filter(function (a) { return a.mime !== 'image/svg+xml' && a.mime.indexOf('image/') === 0; }); }

  /* =====================================================================
     GÉNÉRATEUR
     ===================================================================== */
  function genBrief() {
    var fmt = $('#gFmt').selectedOptions[0], w = +fmt.dataset.w, h = +fmt.dataset.h, lang = $('#gLang').value;
    var pal = $('#gPalOn').checked ? Array.from(document.querySelectorAll('#gPal input')).map(function (i) { return i.value; }).join(', ') : '';
    var st = document.querySelector('input[name="gStyle"]:checked');
    return { brief: { category: $('#gCat').value, description: $('#gDesc').value.trim(), style: st ? st.value : '', palette: pal, audience: $('#gAud').value.trim(),
      brand: $('#gBrand').value.trim(), ratio: (Math.round(w / h * 100) / 100) + ':1 (' + w + '×' + h + ' ' + fmt.dataset.u + ')', allow_text: lang !== '', language: lang,
      instructions: $('#gInstr').value.trim() }, ratio: w / h, format: fmt.value };
  }
  var lastRun = null;
  async function genRun() {
    var g = genBrief();
    if (g.brief.description.length < 3) { A.toast(T('err.description'), 'warning'); $('#gDesc').focus(); return; }
    lock(true);
    try {
      var prompt = await buildPrompt('design', g.brief);
      var refs = Array.from($('#gRefs').files || []), logo = $('#gLogo').files[0], ids = [];
      var project = B.project;
      if (refs.length || logo || !project) {
        project = await A.ensureProject(projectExtra('generator', { category: g.brief.category, format: g.format }));
      }
      for (var i = 0; i < refs.length; i++) { status(T('uploading')); ids.push((await A.upload(project.id, refs[i], { kind: 'reference', label: T('reference') + ' ' + (i + 1) })).asset.id); }
      if (logo) { ids.push((await A.upload(project.id, logo, { kind: 'logo', label: T('logo') })).asset.id); }
      $('#gRefs').value = ''; $('#gLogo').value = '';
      var op = ids.length ? 'image_edit' : 'text_to_image';
      if (ids.length) {
        prompt += '\n' + (refs.length ? 'Use the first attached image(s) as visual reference for style, palette and composition. ' : '')
          + (logo ? 'Integrate the attached logo faithfully, without redrawing or altering it.' : '');
      }
      var n = parseInt(($('#aiN') || { value: 1 }).value, 10);
      lastRun = { operation: op, project_id: project.id, model_id: modelFor(op), prompt: prompt, input_asset_ids: ids,
        params: { n: n, size: A.sizeFor(g.ratio), quality: quality(), background: $('#aiTransparent') && $('#aiTransparent').checked ? 'transparent' : 'auto' }, asset_kind: 'generated' };
      await doRun(lastRun);
      A.api(A.link('projects/' + project.id + '/settings'), { body: { brief: g.brief } }).catch(function () {});
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }
  async function doRun(payload) {
    var job = await A.runJob(payload, status);
    addResults(job.assets);
    var again = $('#aiAgain'); if (again) { again.classList.remove('d-none'); }
    A.toast(T('done_n', { n: job.assets.length }));
    return job;
  }

  /* =====================================================================
     RETOUCHE D'IMAGE
     ===================================================================== */
  var IE = { original: null, source: null, result: null };
  var OP_FOR = { remove_bg: 'remove_bg', upscale: 'upscale', restore: 'restore' };
  function ieTool() { return document.querySelector('input[name="ieTool"]:checked').value; }
  function ieOp(t) {
    var op = OP_FOR[t] || 'image_edit';
    if (op === 'restore' && !(B.caps.restore || []).length) { op = 'image_edit'; }
    return op;
  }
  function ieRefresh() {
    var t = ieTool();
    document.querySelectorAll('.ai-opt').forEach(function (o) { o.classList.toggle('d-none', o.dataset.for !== t); });
    fillModels(ieOp(t));
    var mask = $('#ieMask'); if (mask) { mask.classList.toggle('d-none', t !== 'remove_object' || !IE.source); }
  }
  function ieMiniGrid() {
    var box = $('#ieAssets'); if (!box) { return; }
    var list = imageAssets();
    box.innerHTML = list.map(function (a) {
      return '<button type="button" class="ai-mini' + (IE.source && IE.source.id === a.id ? ' is-active' : '') + '" data-id="' + a.id + '" title="' + esc(a.label || '') + '"><img src="' + esc(a.url) + '" alt="' + esc(a.label || '') + '" loading="lazy"></button>';
    }).join('');
    box.querySelectorAll('button').forEach(function (b) {
      b.addEventListener('click', function () { var a = list.find(function (x) { return x.id === +b.dataset.id; }); ieSetSource(a, true); });
    });
  }
  function ieSetSource(asset, asOriginal) {
    if (asOriginal || !IE.original) { IE.original = asset; }
    IE.source = asset; IE.result = null;
    $('#ieEmpty').classList.add('d-none'); $('#ieStage').classList.remove('d-none');
    $('#ieBefore').src = asset.url; $('#ieAfter').src = asset.url;
    $('#ieInfo').textContent = (asset.label || '') + ' · ' + asset.w + ' × ' + asset.h + ' px';
    ['#ieUseResult', '#ieMain', '#ieToEditor'].forEach(function (s) { $(s).disabled = true; });
    $('#ieRestore').disabled = !(IE.original && IE.original.id !== asset.id);
    ieDownload(asset);
    ieSplit();
    ieMiniGrid();
    $('#ieBefore').onload = function () { maskReset(); ieRefresh(); };
  }
  function ieShowResult(asset) {
    IE.result = asset;
    if (!B.assets.some(function (a) { return a.id === asset.id; })) { B.assets.unshift(asset); }
    $('#ieAfter').src = asset.url;
    $('#ieInfo').textContent = T('ie.result_info', { w: asset.w, h: asset.h });
    ['#ieUseResult', '#ieMain', '#ieToEditor'].forEach(function (s) { $(s).disabled = false; });
    $('#ieRestore').disabled = false;
    ieDownload(asset);
    $('#ieSplit').value = 50; ieSplit();
    addResults([asset]);
  }
  function ieDownload(asset) {
    var a = $('#ieDownload'); a.href = A.withQuery(asset.url, { download: 1 }); a.classList.remove('disabled'); a.removeAttribute('aria-disabled');
  }
  function ieSplit() {
    var v = +$('#ieSplit').value, rtl = document.documentElement.dir === 'rtl' || B.dir === 'rtl';
    $('#ieAfterWrap').style.clipPath = rtl ? 'inset(0 ' + v + '% 0 0)' : 'inset(0 0 0 ' + v + '%)';
  }

  /* Masque peint à la main (zones à retoucher) */
  var mask = null, mctx = null, painting = false, painted = false;
  function maskReset() {
    mask = $('#ieMask'); if (!mask || !IE.source) { return; }
    var img = $('#ieBefore');
    mask.width = img.naturalWidth; mask.height = img.naturalHeight;
    mctx = mask.getContext('2d'); mctx.clearRect(0, 0, mask.width, mask.height); painted = false;
  }
  function maskPoint(e) {
    var r = mask.getBoundingClientRect();
    return { x: (e.clientX - r.left) / r.width * mask.width, y: (e.clientY - r.top) / r.height * mask.height, k: mask.width / r.width };
  }
  function maskPaint(e) {
    var p = maskPoint(e), size = +$('#ieBrush').value * p.k;
    mctx.fillStyle = 'rgba(239, 68, 68, .55)';
    mctx.beginPath(); mctx.arc(p.x, p.y, size / 2, 0, Math.PI * 2); mctx.fill();
    painted = true;
  }
  async function maskBlob() {
    var c = document.createElement('canvas'); c.width = mask.width; c.height = mask.height;
    var x = c.getContext('2d');
    x.fillStyle = '#000'; x.fillRect(0, 0, c.width, c.height);
    x.globalCompositeOperation = 'destination-out';
    x.drawImage(mask, 0, 0);
    return A.toBlob(c);
  }

  async function ieRun() {
    if (!IE.source) { A.toast(T('ie.pick_first'), 'warning'); return; }
    var t = ieTool(), op = ieOp(t), extra = $('#ieExtra').value.trim();
    lock(true);
    try {
      var payload = { operation: op, project_id: B.project.id, model_id: modelFor(op), input_asset_ids: [IE.source.id], asset_kind: 'edited', label: T('ie.' + t) };
      var size = A.sizeFor(IE.source.w / Math.max(1, IE.source.h));
      if (op === 'remove_bg') { payload.prompt = ''; }
      else if (op === 'upscale') { payload.params = { scale: +$('#ieScale').value }; }
      else if (op === 'restore') { payload.prompt = ''; }
      else {
        var preset = t === 'restore' ? 'restore' : t;
        if (t === 'replace_bg') { extra = $('#ieBg').value.trim() || extra; }
        payload.prompt = await buildPrompt('edit', { preset: preset, extra: extra }, true);
        payload.params = { n: 1, size: size, quality: quality(), background: t === 'isolate' ? 'transparent' : 'auto' };
      }
      if (t === 'remove_object') {
        if (!painted) { throw new Error(T('ie.mask_needed')); }
        var fd = new FormData();
        Object.keys(payload).forEach(function (k) { if (payload[k] != null && typeof payload[k] !== 'object') { fd.append(k, payload[k]); } });
        fd.append('params', JSON.stringify(payload.params)); fd.append('input_asset_ids', payload.input_asset_ids.join(','));
        fd.append('mask', await maskBlob(), 'mask.png');
        payload = fd;
      } else if (t === 'expand') {
        var ex = await ieExpandCanvas();
        var up = await A.upload(B.project.id, ex.image, { kind: 'upload', label: T('ie.expanded_canvas'), parent_id: IE.source.id, operation: 'expand_canvas' });
        payload.input_asset_ids = [up.asset.id];
        payload.params.size = A.sizeFor(ex.w / ex.h);
        var fd2 = new FormData();
        Object.keys(payload).forEach(function (k) { if (payload[k] != null && typeof payload[k] !== 'object') { fd2.append(k, payload[k]); } });
        fd2.append('params', JSON.stringify(payload.params)); fd2.append('input_asset_ids', payload.input_asset_ids.join(','));
        fd2.append('mask', ex.mask, 'mask.png');
        payload = fd2;
      }
      var job = await A.runJob(payload, status);
      if (!job.assets.length) { throw new Error(T('job.no_file')); }
      ieShowResult(job.assets[0]);
      if (t === 'remove_object') { maskReset(); }
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }
  async function ieExpandCanvas() {
    var img = await A.loadImage(IE.source.url), w = img.naturalWidth, h = img.naturalHeight;
    var pct = function (s) { return Math.max(0, Math.min(100, +$('#ieX_' + s).value || 0)) / 100; };
    var l = Math.round(w * pct('left')), r = Math.round(w * pct('right')), tp = Math.round(h * pct('top')), b = Math.round(h * pct('bottom'));
    if (!(l + r + tp + b)) { throw new Error(T('ie.expand_needed')); }
    var W = w + l + r, H = h + tp + b;
    var c = document.createElement('canvas'); c.width = W; c.height = H;
    c.getContext('2d').drawImage(img, l, tp);
    var m = document.createElement('canvas'); m.width = W; m.height = H;
    var mx = m.getContext('2d'); mx.fillStyle = '#000'; mx.fillRect(l, tp, w, h);
    return { image: await A.toBlob(c), mask: await A.toBlob(m), w: W, h: H };
  }

  /* Outils locaux (sans IA, gratuits) */
  async function ieLocal(kind) {
    if (!IE.source) { A.toast(T('ie.pick_first'), 'warning'); return; }
    lock(true);
    try {
      var img = await A.loadImage(IE.source.url), w = img.naturalWidth, h = img.naturalHeight, c = document.createElement('canvas'), x, label, opn;
      if (kind === 'color') {
        c.width = w; c.height = h; x = c.getContext('2d');
        var v = function (k) { return +$('#ieL_' + k).value; };
        x.filter = 'brightness(' + (100 + v('brightness')) + '%) contrast(' + (100 + v('contrast')) + '%) saturate(' + (100 + v('saturation')) + '%)';
        x.drawImage(img, 0, 0); x.filter = 'none';
        var warm = v('warmth');
        if (warm) {
          var d = x.getImageData(0, 0, w, h), p = d.data, k = warm * 0.35;
          for (var i = 0; i < p.length; i += 4) { p[i] = Math.max(0, Math.min(255, p[i] + k)); p[i + 2] = Math.max(0, Math.min(255, p[i + 2] - k)); }
          x.putImageData(d, 0, 0);
        }
        label = T('ie.local_color_label'); opn = 'local_color';
      } else if (kind === 'resize') {
        if (w * 2 > 12000 || h * 2 > 12000) { throw new Error(T('ie.too_big')); }
        c.width = w * 2; c.height = h * 2; x = c.getContext('2d');
        x.imageSmoothingEnabled = true; x.imageSmoothingQuality = 'high';
        x.drawImage(img, 0, 0, w * 2, h * 2);
        label = T('ie.resize_label'); opn = 'local_resize';
      } else {
        c.width = w; c.height = h; x = c.getContext('2d'); x.drawImage(img, 0, 0);
        floodTransparent(x, w, h, +$('#ieTol').value);
        label = T('ie.flat_label'); opn = 'local_bg';
      }
      var blob = await A.toBlob(c);
      var up = await A.upload(B.project.id, blob, { kind: 'edited', label: label, parent_id: IE.source.id, operation: opn });
      ieShowResult(up.asset);
    } catch (e) { A.toast(e.message, 'danger'); } finally { lock(false); }
  }
  /** Fond uni rendu transparent par remplissage depuis les bords (tolérance en distance RVB). */
  function floodTransparent(ctx, w, h, tol) {
    var d = ctx.getImageData(0, 0, w, h), p = d.data, seen = new Uint8Array(w * h), stack = [];
    var ref = [p[0], p[1], p[2]], t2 = tol * tol * 3;
    for (var x = 0; x < w; x++) { stack.push(x, (h - 1) * w + x); }
    for (var y = 0; y < h; y++) { stack.push(y * w, y * w + w - 1); }
    while (stack.length) {
      var i = stack.pop();
      if (seen[i]) { continue; }
      seen[i] = 1;
      var o = i * 4, dr = p[o] - ref[0], dg = p[o + 1] - ref[1], db = p[o + 2] - ref[2];
      if (dr * dr + dg * dg + db * db > t2) { continue; }
      p[o + 3] = 0;
      var px = i % w;
      if (px > 0) { stack.push(i - 1); } if (px < w - 1) { stack.push(i + 1); }
      if (i >= w) { stack.push(i - w); } if (i < w * (h - 1)) { stack.push(i + w); }
    }
    // Lissage du contour : un pixel opaque voisin d'une zone effacée devient semi-transparent
    var edge = [];
    for (var j = 0; j < w * h; j++) {
      if (p[j * 4 + 3] === 0) { continue; }
      var jx = j % w;
      if ((jx > 0 && p[(j - 1) * 4 + 3] === 0) || (jx < w - 1 && p[(j + 1) * 4 + 3] === 0) || (j >= w && p[(j - w) * 4 + 3] === 0) || (j < w * (h - 1) && p[(j + w) * 4 + 3] === 0)) { edge.push(j); }
    }
    edge.forEach(function (j2) { p[j2 * 4 + 3] = 170; });
    ctx.putImageData(d, 0, 0);
  }

  async function ieUpload(file) {
    lock(true);
    try {
      var project = await A.ensureProject(projectExtra('image'));
      var up = await A.upload(project.id, file, { kind: 'upload', label: file.name.replace(/\.[^.]+$/, '') });
      B.assets.unshift(up.asset);
      ieSetSource(up.asset, true);
    } catch (e) { A.toast(e.message, 'danger'); } finally { lock(false); $('#ieFile').value = ''; }
  }

  function initImageEditor() {
    document.querySelectorAll('input[name="ieTool"]').forEach(function (r) { r.addEventListener('change', ieRefresh); });
    $('#ieFile').addEventListener('change', function () { if (this.files[0]) { ieUpload(this.files[0]); } });
    $('#ieSplit').addEventListener('input', ieSplit);
    $('#ieMaskClear').addEventListener('click', maskReset);
    var m = $('#ieMask');
    m.addEventListener('pointerdown', function (e) { if (!mctx) { return; } painting = true; m.setPointerCapture(e.pointerId); maskPaint(e); });
    m.addEventListener('pointermove', function (e) { if (painting) { maskPaint(e); } });
    m.addEventListener('pointerup', function () { painting = false; });
    $('#ieUseResult').addEventListener('click', function () { if (IE.result) { ieSetSource(IE.result, false); } });
    $('#ieRestore').addEventListener('click', function () { if (IE.original) { ieSetSource(IE.original, true); } });
    $('#ieMain').addEventListener('click', async function () {
      if (!IE.result || !confirm(T('confirm_main'))) { return; }
      var fd = new FormData(); fd.append('asset_id', IE.result.id);
      try { await A.api(A.link('projects/' + B.project.id + '/main'), { body: fd }); A.toast(T('msg.main_set')); } catch (e) { A.toast(e.message, 'danger'); }
    });
    $('#ieToEditor').addEventListener('click', function () { if (IE.result) { toEditor({ background: { assetId: IE.result.id, fit: 'contain' } }); } });
    $('#ieLocalColor').addEventListener('click', function () { ieLocal('color'); });
    $('#ieLocalResize').addEventListener('click', function () { ieLocal('resize'); });
    $('#ieLocalBg').addEventListener('click', function () { ieLocal('flat'); });
    ieMiniGrid();
    var start = B.asset && imageAssets().find(function (a) { return a.id === B.asset; });
    if (start) { ieSetSource(start, true); } else if (B.project && B.project.main_asset_id) {
      var main = imageAssets().find(function (a) { return a.id === B.project.main_asset_id; }); if (main) { ieSetSource(main, true); }
    }
    ieRefresh();
  }

  /* =====================================================================
     IDENTITÉ VISUELLE
     ===================================================================== */
  var BR = null;
  function brBrief() {
    return { name: $('#bName').value.trim(), activity: $('#bAct').value.trim(), values: $('#bVal').value.trim(), audience: $('#bAud').value.trim(),
      style: $('#bStyle').value, language: $('#bLang').value, colors: $('#bColors').value.trim() };
  }
  function safeFont(f) { return /^[A-Za-z0-9 ]{2,40}$/.test(f || '') ? f : null; }
  function loadFonts(list) {
    var fams = list.map(safeFont).filter(Boolean);
    if (!fams.length) { return; }
    var href = 'https://fonts.googleapis.com/css2?' + fams.map(function (f) { return 'family=' + encodeURIComponent(f).replace(/%20/g, '+') + ':wght@400;700'; }).join('&') + '&display=swap';
    var l = document.createElement('link'); l.rel = 'stylesheet'; l.href = href; document.head.appendChild(l);
  }
  function brRender(d) {
    BR = d;
    var board = $('#bBoard'), name = $('#bName').value.trim() || (d.names[0] && d.names[0].name) || '';
    loadFonts((d.typography || []).map(function (t) { return t.font; }));
    board.innerHTML = '<div class="row g-3">'
      + '<div class="col-md-6"><div class="card card-body h-100"><h3 class="h6 fw-bold">' + esc(T('br.names')) + '</h3><div class="vstack gap-1">'
      + (d.names || []).map(function (n, i) { return '<button type="button" class="btn btn-sm btn-outline-dark text-start" data-name="' + i + '"><strong>' + esc(n.name) + '</strong><div class="small text-body-secondary">' + esc(n.rationale) + '</div></button>'; }).join('')
      + '</div></div></div>'
      + '<div class="col-md-6"><div class="card card-body h-100"><h3 class="h6 fw-bold">' + esc(T('palette')) + '</h3><div class="ai-swatches">'
      + (d.palette || []).map(function (c) { var hex = /^#[0-9a-f]{6}$/i.test(c.hex) ? c.hex : '#999999'; return '<button type="button" class="ai-swatch" data-hex="' + esc(hex) + '" title="' + esc(T('copy')) + '"><span style="background:' + hex + '"></span><strong>' + esc(hex) + '</strong><small>' + esc(c.name) + ' — ' + esc(c.role) + '</small></button>'; }).join('')
      + '</div></div></div>'
      + '<div class="col-md-6"><div class="card card-body h-100"><h3 class="h6 fw-bold">' + esc(T('br.typography')) + '</h3>'
      + (d.typography || []).map(function (t) { var f = safeFont(t.font); return '<div class="mb-2"><div class="small text-body-secondary">' + esc(t.role) + ' · ' + esc(t.font) + '</div><div class="fs-4"' + (f ? ' style="font-family:\'' + f + '\'"' : '') + '>' + esc(name || 'HO CREATIVE') + '</div><div class="small">' + esc(t.reason) + '</div></div>'; }).join('')
      + '</div></div>'
      + '<div class="col-md-6"><div class="card card-body h-100"><h3 class="h6 fw-bold">' + esc(T('br.taglines')) + '</h3><ul class="mb-2">'
      + (d.taglines || []).map(function (t) { return '<li dir="auto">' + esc(t) + '</li>'; }).join('') + '</ul>'
      + '<h3 class="h6 fw-bold">' + esc(T('br.concept')) + '</h3><p class="small mb-0" dir="auto">' + esc(d.concept || '') + '</p></div></div>'
      + '<div class="col-12"><div class="card card-body"><h3 class="h6 fw-bold">' + esc(T('br.logo_ideas')) + '</h3><div class="vstack gap-1">'
      + (d.logo_prompts || []).map(function (p, i) { return '<div class="d-flex gap-2 align-items-start"><span class="small flex-grow-1">' + esc(p) + '</span><button type="button" class="btn btn-sm btn-outline-dark text-nowrap" data-ai-act="1" data-logo="' + i + '"><i class="bi bi-gem"></i> ' + esc(T('br.logo_go')) + '</button></div>'; }).join('')
      + '</div></div></div></div>';
    board.querySelectorAll('[data-name]').forEach(function (b) { b.addEventListener('click', function () { $('#bName').value = d.names[+b.dataset.name].name; A.toast(T('br.name_set')); }); });
    board.querySelectorAll('[data-hex]').forEach(function (b) { b.addEventListener('click', function () { navigator.clipboard && navigator.clipboard.writeText(b.dataset.hex); A.toast(T('copied') + ' ' + b.dataset.hex); }); });
    board.querySelectorAll('[data-logo]').forEach(function (b) { b.addEventListener('click', function () { $('#bLogoPrompt').value = d.logo_prompts[+b.dataset.logo]; brLogo(); }); });
  }
  async function brRun() {
    var b = brBrief();
    if (b.activity.length < 3) { A.toast(T('br.activity_needed'), 'warning'); $('#bAct').focus(); return; }
    lock(true);
    try {
      var project = await A.ensureProject(projectExtra('branding', { category: 'logo', title: ($('#aiTitle') && $('#aiTitle').value.trim()) || (T('br.project') + ' ' + (b.name || b.activity)).slice(0, 180) }));
      var prompt = await buildPrompt('brand', b);
      var job = await A.runJob({ operation: 'text', project_id: project.id, model_id: modelFor('text'), prompt: prompt, schema: 'brand' }, status);
      if (!job.data) { throw new Error(T('job.no_data')); }
      brRender(job.data);
      A.api(A.link('projects/' + project.id + '/settings'), { body: { brief: Object.assign({}, b, { brand: job.data }) } }).catch(function () {});
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }
  async function brLogo() {
    var b = brBrief();
    if (!b.name && !b.activity) { A.toast(T('br.activity_needed'), 'warning'); return; }
    if (!(B.caps.text_to_image || []).length) { A.toast(T('no_provider_for', { op: T('op.text_to_image') }), 'warning'); return; }
    lock(true);
    try {
      var project = await A.ensureProject(projectExtra('branding', { category: 'logo' }));
      var pal = BR && BR.palette ? BR.palette.map(function (c) { return c.hex; }).join(', ') : b.colors;
      var prompt = (await A.api(A.link('prompt'), { body: { type: 'logo', brief: { name: b.name, activity: b.activity, style: b.style, palette: pal, instructions: $('#bLogoPrompt').value.trim() } } })).prompt;
      var job = await A.runJob({ operation: 'text_to_image', project_id: project.id, prompt: prompt, params: { n: 2, size: '1024x1024', quality: 'high', background: 'transparent' }, asset_kind: 'logo', label: T('br.logo_label') }, status);
      addResults(job.assets, logoExtra());
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }
  function logoExtra() {
    return {
      note: T('br.raster_note'),
      actions: function (btn, el) {
        var asset = B.assets.find(function (a) { return a.id === +el.dataset.id; }) || { id: +el.dataset.id, url: el.querySelector('img').src, label: '' };
        btn('bi-bezier2', T('br.vectorize'), function () { brVectorize(asset); });
        var mk = btn('bi-easel', T('br.mockups'), function () { brMockupMenu(asset, mk); });
      }
    };
  }
  async function brVectorize(asset) {
    if (!window.ImageTracer) { A.toast(T('err.lib'), 'danger'); return; }
    lock(true); status(T('br.tracing'));
    try {
      var img = await A.loadImage(asset.url), max = 1200, k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
      var c = document.createElement('canvas'); c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
      var x = c.getContext('2d'); x.drawImage(img, 0, 0, c.width, c.height);
      var data = x.getImageData(0, 0, c.width, c.height);
      var svg = window.ImageTracer.imagedataToSVG(data, { numberofcolors: 8, ltres: 0.5, qtres: 0.5, pathomit: 12, colorquantcycles: 3, blurradius: 0, strokewidth: 0, roundcoords: 2, viewbox: true });
      svg = svg.replace('<svg ', '<svg xmlns="http://www.w3.org/2000/svg" ').replace(/xmlns="http:\/\/www\.w3\.org\/2000\/svg" xmlns="http:\/\/www\.w3\.org\/2000\/svg"/, 'xmlns="http://www.w3.org/2000/svg"');
      var up = await A.upload(B.project.id, new Blob([svg], { type: 'image/svg+xml' }), { kind: 'vector', label: T('br.vector_label'), parent_id: asset.id, operation: 'auto_trace', filename: 'logo-vectorise.svg' });
      addResults([up.asset], { note: T('br.vector_note_card') });
      A.toast(T('br.vector_done'));
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }
  function brMockupMenu(asset, anchor) {
    var old = document.getElementById('aiMockMenu'); if (old) { old.remove(); }
    var m = document.createElement('div');
    m.id = 'aiMockMenu'; m.className = 'dropdown-menu show p-1'; m.style.position = 'absolute';
    var items = [['business_card', 'editor'], ['letterhead', 'editor'], ['social', 'editor'], ['packaging', 'ai'], ['signage', 'ai'], ['presentation', 'ai']];
    m.innerHTML = items.map(function (it) { return '<button type="button" class="dropdown-item small" data-mk="' + it[0] + '" data-way="' + it[1] + '">' + esc(T('br.mk.' + it[0])) + (it[1] === 'ai' ? ' <span class="badge text-bg-light border">IA</span>' : '') + '</button>'; }).join('');
    document.body.appendChild(m);
    var r = anchor.getBoundingClientRect();
    m.style.left = (r.left + window.scrollX) + 'px'; m.style.top = (r.bottom + window.scrollY + 4) + 'px';
    m.querySelectorAll('[data-mk]').forEach(function (b) { b.addEventListener('click', function () { m.remove(); brMockup(asset, b.dataset.mk, b.dataset.way); }); });
    setTimeout(function () { document.addEventListener('click', function close(e) { if (!m.contains(e.target)) { m.remove(); document.removeEventListener('click', close); } }); }, 0);
  }
  async function brMockup(asset, kind, way) {
    var b = brBrief(), name = b.name || (BR && BR.names && BR.names[0] && BR.names[0].name) || '';
    var palette = BR && BR.palette ? BR.palette.map(function (c) { return c.hex; }) : [];
    var fonts = BR && BR.typography ? BR.typography.map(function (t) { return safeFont(t.font); }).filter(Boolean) : [];
    lock(true);
    try {
      if (way === 'editor') {
        var fmt = { business_card: 'business_card', letterhead: 'a4', social: 'ig_post' }[kind];
        status(T('br.preparing'));
        var r = await newDesignProject(fmt, (name || T('br.project')) + ' — ' + T('br.mk.' + kind), [{ id: asset.id, kind: 'logo', label: T('logo') }], { brand_name: name, palette: palette, fonts: fonts });
        toEditor({ layout: kind, logo: { assetId: r.map[asset.id] }, palette: palette, fonts: fonts,
          texts: { name: name, tagline: BR && BR.taglines ? BR.taglines[0] : '', contact: [B.company.phone, B.company.website].filter(Boolean).join('  ·  ') } }, r.project.id);
        return;
      }
      var scenes = { packaging: 'a premium product packaging box and bag mockup', signage: 'a shop front sign and wall signage mockup', presentation: 'a brand identity presentation board with stationery mockups' };
      var prompt = 'Create a realistic ' + scenes[kind] + ' featuring exactly the provided logo. Reproduce the logo faithfully: same shapes, colours and lettering, no redrawing, no added text.'
        + (palette.length ? ' Brand colours: ' + palette.join(', ') + '.' : '') + ' Professional studio photography, clean composition.';
      var job = await A.runJob({ operation: 'image_edit', project_id: B.project.id, prompt: prompt, input_asset_ids: [asset.id], params: { n: 1, size: '1536x1024', quality: quality() }, asset_kind: 'generated', label: T('br.mk.' + kind) }, status);
      addResults(job.assets, { note: T('br.mockup_note') });
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }

  /* =====================================================================
     RÉSEAUX SOCIAUX
     ===================================================================== */
  function wrap(ctx, text, maxW) {
    var words = String(text || '').split(/\s+/), lines = [], line = '';
    words.forEach(function (w) { var t = line ? line + ' ' + w : w; if (ctx.measureText(t).width > maxW && line) { lines.push(line); line = w; } else { line = t; } });
    if (line) { lines.push(line); }
    return lines;
  }
  function hexA(hex, a) { var n = parseInt(hex.slice(1), 16); return 'rgba(' + (n >> 16 & 255) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')'; }
  /** Composition d'aperçu (même disposition que la mise en page de départ de l'éditeur). */
  function composeSocial(canvas, W, H, img, copy, o) {
    canvas.width = W; canvas.height = H;
    var x = canvas.getContext('2d'), s = Math.min(W, H);
    if (img) { var k = Math.max(W / img.naturalWidth, H / img.naturalHeight), iw = img.naturalWidth * k, ih = img.naturalHeight * k; x.drawImage(img, (W - iw) / 2, (H - ih) / 2, iw, ih); }
    else { x.fillStyle = o.c1; x.fillRect(0, 0, W, H); }
    var g = x.createLinearGradient(0, H * 0.35, 0, H); g.addColorStop(0, hexA(o.c1, 0)); g.addColorStop(1, hexA(o.c1, 0.88));
    x.fillStyle = g; x.fillRect(0, 0, W, H);
    var ar = A.hasArabic((copy.headline || '') + (copy.body || '')), fam = ar ? 'Cairo' : 'Montserrat', pad = s * 0.07;
    x.direction = ar ? 'rtl' : 'ltr'; x.textAlign = ar ? 'right' : 'left';
    var tx = ar ? W - pad : pad, y = H - pad;
    if (o.contact) { x.font = '400 ' + Math.round(s * 0.028) + 'px ' + fam; x.fillStyle = hexA(o.c3, 0.85); x.fillText(o.contact, tx, y); y -= s * 0.06; }
    if (copy.cta) {
      x.font = '800 ' + Math.round(s * 0.034) + 'px ' + fam;
      var cw = x.measureText(copy.cta).width + s * 0.06, ch = s * 0.07, cx = ar ? W - pad - cw : pad;
      x.fillStyle = o.c2; roundRect(x, cx, y - ch, cw, ch, ch / 2); x.fill();
      x.fillStyle = o.c1; x.textAlign = 'center'; x.fillText(copy.cta, cx + cw / 2, y - ch * 0.32); x.textAlign = ar ? 'right' : 'left';
      y -= ch + s * 0.035;
    }
    x.fillStyle = o.c3;
    var maxW = W - pad * 2;
    if (copy.body) {
      x.font = '400 ' + Math.round(s * 0.034) + 'px ' + fam;
      var bl = wrap(x, copy.body, maxW).slice(0, 3);
      for (var i = bl.length - 1; i >= 0; i--) { x.fillText(bl[i], tx, y); y -= s * 0.046; }
      y -= s * 0.012;
    }
    x.font = '800 ' + Math.round(s * 0.066) + 'px ' + fam;
    var hl = wrap(x, copy.headline, maxW).slice(0, 3);
    for (var j = hl.length - 1; j >= 0; j--) { x.fillText(hl[j], tx, y); y -= s * 0.078; }
    if (o.logo) { var lw = s * 0.18, lh = lw * o.logo.naturalHeight / o.logo.naturalWidth; x.drawImage(o.logo, ar ? pad : W - pad - lw, pad, lw, lh); }
  }
  function roundRect(x, l, t, w, h, r) { x.beginPath(); x.moveTo(l + r, t); x.arcTo(l + w, t, l + w, t + h, r); x.arcTo(l + w, t + h, l, t + h, r); x.arcTo(l, t + h, l, t, r); x.arcTo(l, t, l + w, t, r); x.closePath(); }

  async function socialRun() {
    var brief = $('#sBrief').value.trim();
    if (brief.length < 3) { A.toast(T('err.description'), 'warning'); $('#sBrief').focus(); return; }
    var fmt = $('#sFmt').selectedOptions[0], W = +fmt.dataset.w, H = +fmt.dataset.h, n = +$('#sN').value;
    var o = { c1: $('#sC1').value, c2: $('#sC2').value, c3: $('#sC3').value, contact: $('#sContact').checked ? $('#sContactText').value.trim() : '' };
    lock(true);
    try {
      var project = await A.ensureProject(projectExtra('social', { format: fmt.value, category: 'social' }));
      var logoAsset = null;
      if ($('#sLogo').files[0]) { logoAsset = (await A.upload(project.id, $('#sLogo').files[0], { kind: 'logo', label: T('logo') })).asset; $('#sLogo').value = ''; }
      var lang = $('#sLang').value;
      var copyPrompt = (await A.api(A.link('prompt'), { body: { type: 'copy', brief: { type: 'social_caption', language: lang, tone: $('#sTone').value, platform: $('#sPlat').value, length: 'short', variants: n, brief: brief } } })).prompt
        + '\nThe headline must fit on an image (max 8 words); the body max 25 words.';
      var visualPrompt = await buildPrompt('design', { category: 'social', description: $('#sVisual').value.trim() || brief, style: $('#sStyle').value, palette: [o.c1, o.c2, o.c3].join(', '),
        ratio: W + '×' + H + ' px', allow_text: false });
      var tasks = [A.runJob({ operation: 'text', project_id: project.id, prompt: copyPrompt, schema: 'copy' }, status)];
      if ((B.caps.text_to_image || []).length) {
        tasks.push(A.runJob({ operation: 'text_to_image', project_id: project.id, model_id: modelFor('text_to_image'), prompt: visualPrompt,
          params: { n: n, size: A.sizeFor(W / H), quality: quality() }, asset_kind: 'generated', label: T('so.visual_label') }, status));
      }
      var out = await Promise.all(tasks);
      var variants = (out[0].data && out[0].data.variants) || [];
      if (!variants.length) { throw new Error(T('job.no_data')); }
      var visuals = out[1] ? out[1].assets : [];
      await fontsReady();
      var logoImg = logoAsset ? await A.loadImage(logoAsset.url) : null;
      for (var i = 0; i < Math.max(n, 1); i++) {
        var v = variants[i % variants.length], vis = visuals.length ? visuals[i % visuals.length] : null;
        await socialCard(v, vis, logoAsset, logoImg, W, H, o, fmt.value);
      }
      $('#aiAgain').classList.remove('d-none');
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }
  async function socialCard(v, vis, logoAsset, logoImg, W, H, o, fmt) {
    var img = vis ? await A.loadImage(vis.url) : null, c = document.createElement('canvas');
    composeSocial(c, W, H, img, v, Object.assign({}, o, { logo: logoImg }));
    var el = document.createElement('div');
    el.className = 'ai-card ai-card-wide';
    var caption = [v.headline, v.body, v.cta, (v.hashtags || []).map(function (h) { return h.charAt(0) === '#' ? h : '#' + h; }).join(' ')].filter(Boolean).join('\n\n');
    el.innerHTML = '<div class="ai-card-img ai-social-prev"></div><div class="ai-card-body"><div class="small" dir="auto" style="white-space:pre-wrap">' + esc(caption) + '</div><div class="d-flex flex-wrap gap-1 mt-2" data-actions></div></div>';
    el.querySelector('.ai-social-prev').appendChild(c);
    var act = el.querySelector('[data-actions]');
    function b(icon, label, fn) { var x = document.createElement('button'); x.type = 'button'; x.className = 'btn btn-sm btn-outline-secondary'; x.innerHTML = '<i class="bi ' + icon + '"></i> ' + esc(label); x.addEventListener('click', fn); act.appendChild(x); }
    b('bi-vector-pen', T('to_editor'), async function () {
      try {
        var r = await newDesignProject(fmt, B.project.title + ' — ' + (v.headline || '').slice(0, 40), [vis, logoAsset].filter(Boolean).map(function (a) { return { id: a.id, kind: a.kind, label: a.label }; }));
        toEditor({ layout: 'social', background: vis ? { assetId: r.map[vis.id] } : null, logo: logoAsset ? { assetId: r.map[logoAsset.id] } : null, palette: [o.c1, o.c2, o.c3],
          texts: { headline: v.headline, body: v.body, cta: v.cta, contact: o.contact } }, r.project.id);
      } catch (e) { A.toast(e.message, 'danger'); }
    });
    b('bi-download', 'PNG', async function () { A.download(await A.toBlob(c), 'social-' + W + 'x' + H + '.png'); });
    b('bi-clipboard', T('copy_caption'), function () { navigator.clipboard && navigator.clipboard.writeText(caption); A.toast(T('copied')); });
    results.prepend(el);
  }

  /* =====================================================================
     PHOTO PRODUIT
     ===================================================================== */
  var PR = { product: null, cutout: null, backgrounds: [] };
  var SCENES = { marble: 'white marble surface with soft reflections', wood: 'warm natural oak wooden table', nature: 'moss, stones and leaves in a fresh natural setting', kitchen: 'bright modern kitchen counter',
    beach: 'sand and turquoise sea in summer light', podium: 'minimal pastel studio with a round podium', riad: 'Moroccan riad with zellige tiles and arches', festive: 'festive setting with bokeh lights',
    bathroom: 'spa bathroom shelf with towels and plants', tech: 'dark tech desk with subtle neon accents' };
  var LIGHTS = { soft: 'soft diffused studio light', golden: 'warm golden hour sunlight', spot: 'dramatic spotlight with deep shadows', daylight: 'bright natural daylight', neon: 'colourful neon rim light' };
  function prGrid() {
    var box = $('#pAssets'); if (!box) { return; }
    var list = imageAssets();
    box.innerHTML = list.map(function (a) { return '<button type="button" class="ai-mini' + (PR.product && PR.product.id === a.id ? ' is-active' : '') + '" data-id="' + a.id + '"><img src="' + esc(a.url) + '" alt="' + esc(a.label || '') + '" loading="lazy"></button>'; }).join('');
    box.querySelectorAll('button').forEach(function (b) { b.addEventListener('click', function () { PR.product = list.find(function (x) { return x.id === +b.dataset.id; }); PR.cutout = null; prGrid(); }); });
  }
  async function prRun() {
    lock(true);
    try {
      if ($('#pFile').files[0]) {
        var project0 = await A.ensureProject(projectExtra('product', { category: 'packaging' }));
        PR.product = (await A.upload(project0.id, $('#pFile').files[0], { kind: 'upload', label: T('pr.product_label') })).asset;
        B.assets.unshift(PR.product); PR.cutout = null; $('#pFile').value = ''; prGrid();
      }
      if (!PR.product) { throw new Error(T('pr.photo_needed')); }
      var mode = $('#pCut').value;
      if (!PR.cutout || PR.cutKey !== PR.product.id + ':' + mode) {
        if (mode === 'ai') {
          if (!(B.caps.remove_bg || []).length) { throw new Error(T('pr.no_remove_bg')); }
          var cj = await A.runJob({ operation: 'remove_bg', project_id: B.project.id, input_asset_ids: [PR.product.id], asset_kind: 'edited', label: T('pr.cut_label') }, status);
          PR.cutout = cj.assets[0];
        } else if (mode === 'local') {
          var img = await A.loadImage(PR.product.url), c = document.createElement('canvas'); c.width = img.naturalWidth; c.height = img.naturalHeight;
          var x = c.getContext('2d'); x.drawImage(img, 0, 0); floodTransparent(x, c.width, c.height, 30);
          PR.cutout = (await A.upload(B.project.id, await A.toBlob(c), { kind: 'edited', label: T('pr.cut_local_label'), parent_id: PR.product.id, operation: 'local_bg' })).asset;
        } else { PR.cutout = PR.product; }
        PR.cutKey = PR.product.id + ':' + mode;
        if (PR.cutout !== PR.product) { addResults([PR.cutout]); }
      }
      var sc = document.querySelector('input[name="pScene"]:checked').value, ratio = +$('#pRatio').value;
      var prompt = await buildPrompt('product', { scene: $('#pCustom').value.trim() || SCENES[sc], style: $('#pStyle').value, lighting: LIGHTS[$('#pLight').value] });
      var bj = await A.runJob({ operation: 'text_to_image', project_id: B.project.id, model_id: modelFor('text_to_image'), prompt: prompt,
        params: { n: +$('#pN').value, size: A.sizeFor(ratio), quality: quality() }, asset_kind: 'generated', label: T('pr.bg_label') }, status);
      PR.backgrounds = bj.assets;
      var cut = await A.loadImage(PR.cutout.url);
      for (var i = 0; i < bj.assets.length; i++) { await prComposite(bj.assets[i], cut); }
      if ($('#pBlend').checked && (B.caps.image_edit || []).length) {
        var blend = await A.runJob({ operation: 'image_edit', project_id: B.project.id, input_asset_ids: [PR.cutout.id], params: { n: 1, size: A.sizeFor(ratio), quality: quality() },
          prompt: 'Place exactly this product, unchanged (same shape, colours, label text and logo), into: ' + prompt, asset_kind: 'generated', label: T('pr.blend_label') }, status);
        addResults(blend.assets, { note: T('pr.blend_note') });
      }
      $('#aiAgain').classList.remove('d-none');
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }
  /** Composition : fond généré + produit détouré posé tel quel (pixels du produit inchangés) + ombre douce. */
  async function prComposite(bgAsset, cut) {
    var bg = await A.loadImage(bgAsset.url), c = document.createElement('canvas'), W = bg.naturalWidth, H = bg.naturalHeight;
    function draw() {
      c.width = W; c.height = H;
      var x = c.getContext('2d'); x.drawImage(bg, 0, 0);
      var s = +$('#pScale').value / 100, k = Math.min(W * s / cut.naturalWidth, H * s / cut.naturalHeight), w = cut.naturalWidth * k, h = cut.naturalHeight * k;
      var bottom = H * (+$('#pY').value / 100), left = (W - w) / 2, top = bottom - h;
      if ($('#pShadow').checked) {
        x.save(); x.filter = 'blur(' + Math.round(w * 0.06) + 'px)'; x.fillStyle = 'rgba(0,0,0,.38)';
        x.beginPath(); x.ellipse(W / 2, bottom - h * 0.01, w * 0.46, h * 0.045 + 4, 0, 0, Math.PI * 2); x.fill(); x.restore();
      }
      x.drawImage(cut, left, top, w, h);
    }
    draw();
    var el = document.createElement('div'); el.className = 'ai-card';
    el.innerHTML = '<div class="ai-card-img ai-social-prev"></div><div class="ai-card-body"><div class="small fw-semibold">' + esc(T('pr.composite')) + '</div><div class="small text-body-secondary">' + W + ' × ' + H + ' px</div><div class="d-flex flex-wrap gap-1 mt-2" data-actions></div></div>';
    el.querySelector('.ai-social-prev').appendChild(c);
    var act = el.querySelector('[data-actions]'), saved = null;
    function b(icon, label, fn) { var x = document.createElement('button'); x.type = 'button'; x.className = 'btn btn-sm btn-outline-secondary'; x.title = label; x.innerHTML = '<i class="bi ' + icon + '"></i> ' + esc(label); x.addEventListener('click', fn); act.appendChild(x); return x; }
    b('bi-arrow-repeat', T('pr.recompose'), function () { draw(); saved = null; });
    async function save() {
      if (saved) { return saved; }
      saved = (await A.upload(B.project.id, await A.toBlob(c), { kind: 'render', label: T('pr.composite'), parent_id: PR.cutout.id, operation: 'product_composite' })).asset;
      B.assets.unshift(saved);
      return saved;
    }
    b('bi-save', T('save'), async function () { try { await save(); A.toast(T('msg.saved')); } catch (e) { A.toast(e.message, 'danger'); } });
    b('bi-download', 'PNG', async function () { A.download(await A.toBlob(c), 'photo-produit.png'); });
    b('bi-vector-pen', T('to_editor'), async function () { try { var a = await save(); toEditor({ background: { assetId: a.id } }); } catch (e) { A.toast(e.message, 'danger'); } });
    results.prepend(el);
  }

  /* =====================================================================
     RÉDACTION
     ===================================================================== */
  async function copyRun() {
    var brief = $('#cBrief').value.trim();
    if (brief.length < 3) { A.toast(T('err.description'), 'warning'); $('#cBrief').focus(); return; }
    lock(true);
    try {
      var b = { type: $('#cType').value, language: $('#cLang').value, tone: $('#cTone').value, platform: $('#cPlat').value, length: $('#cLen').value, variants: +$('#cN').value, audience: $('#cAud').value.trim(), brief: brief };
      var prompt = await buildPrompt('copy', b);
      var job = await A.runJob({ operation: 'text', project_id: B.project ? B.project.id : null, model_id: modelFor('text'), prompt: prompt, schema: 'copy' }, status);
      var vs = (job.data && job.data.variants) || [];
      if (!vs.length) { throw new Error(T('job.no_data')); }
      copyRender(vs, b);
      $('#aiAgain').classList.remove('d-none');
    } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); }
  }
  function copyRender(vs, b) {
    var out = $('#cOut');
    if (out.querySelector('.text-center')) { out.innerHTML = ''; }
    var stamp = document.createElement('div');
    stamp.className = 'small text-body-secondary mt-2';
    stamp.textContent = T('cw.type.' + b.type) + ' · ' + T('lang.' + b.language) + ' · ' + T('tone.' + b.tone) + ' · ' + new Date().toLocaleTimeString();
    var frag = document.createDocumentFragment();
    frag.appendChild(stamp);
    vs.forEach(function (v, i) {
      var tags = (v.hashtags || []).map(function (h) { return h.charAt(0) === '#' ? h : '#' + h; }).join(' ');
      var all = [v.headline, v.body, v.cta, tags].filter(Boolean).join('\n\n');
      var el = document.createElement('div');
      el.className = 'card card-body';
      el.innerHTML = '<div class="d-flex justify-content-between gap-2"><span class="badge text-bg-light border">' + (i + 1) + '</span><div class="d-flex gap-1" data-actions></div></div>'
        + '<div dir="auto"><h3 class="h5 fw-bold mt-2">' + esc(v.headline) + '</h3><p class="mb-2" style="white-space:pre-wrap">' + esc(v.body) + '</p>'
        + (v.cta ? '<p class="fw-semibold mb-1">' + esc(v.cta) + '</p>' : '') + (tags ? '<p class="small text-primary mb-0">' + esc(tags) + '</p>' : '') + '</div>';
      var act = el.querySelector('[data-actions]');
      function btn(icon, label, fn) { var x = document.createElement('button'); x.type = 'button'; x.className = 'btn btn-sm btn-outline-secondary'; x.innerHTML = '<i class="bi ' + icon + '"></i> ' + esc(label); x.addEventListener('click', fn); act.appendChild(x); }
      btn('bi-clipboard', T('copy'), function () { navigator.clipboard && navigator.clipboard.writeText(all); A.toast(T('copied')); });
      if (gen) {
        btn('bi-vector-pen', T('to_editor'), async function () {
          try {
            var fmt = ['instagram', 'facebook', 'tiktok', 'whatsapp'].indexOf(b.platform) >= 0 ? 'ig_post' : 'a5';
            var r = await newDesignProject(fmt, (v.headline || T('menu.copywriter')).slice(0, 120), []);
            toEditor({ layout: fmt === 'ig_post' ? 'social' : 'flyer', palette: ['#0b0b0c', '#d4a017', '#ffffff'], texts: { headline: v.headline, body: v.body, cta: v.cta, contact: [B.company.phone, B.company.website].filter(Boolean).join('  ·  ') } }, r.project.id);
          } catch (e) { A.toast(e.message, 'danger'); }
        });
      }
      frag.appendChild(el);
    });
    out.prepend(frag);
  }

  /* =====================================================================
     Démarrage
     ===================================================================== */
  var runs = { generator: genRun, 'image-editor': ieRun, branding: brRun, social: socialRun, product: prRun, copywriter: copyRun };
  var mainOp = { generator: 'text_to_image', 'image-editor': 'image_edit', branding: 'text', social: 'text_to_image', product: 'text_to_image', copywriter: 'text' }[tool];
  fillModels(mainOp);
  renderProjectBox();
  var run = $('#aiRun');
  if (run) { run.addEventListener('click', function () { if (!busy) { runs[tool](); } }); }
  var again = $('#aiAgain');
  if (again) {
    again.addEventListener('click', async function () {
      if (busy) { return; }
      if (tool === 'generator' && lastRun) { lock(true); try { await doRun(lastRun); } catch (e) { A.toast(e.message, 'danger'); } finally { status(null); lock(false); } }
      else { runs[tool](); }
    });
  }
  var pb = $('#aiPromptBuild');
  if (pb) {
    pb.addEventListener('click', async function () {
      try {
        if (tool === 'generator') { await buildPrompt('design', genBrief().brief, true); }
        else if (tool === 'branding') { await buildPrompt('brand', brBrief(), true); }
        else if (tool === 'copywriter') { await buildPrompt('copy', { type: $('#cType').value, language: $('#cLang').value, tone: $('#cTone').value, platform: $('#cPlat').value, length: $('#cLen').value, variants: +$('#cN').value, audience: $('#cAud').value, brief: $('#cBrief').value }, true); }
        else if (tool === 'product') { var sc = document.querySelector('input[name="pScene"]:checked').value; await buildPrompt('product', { scene: $('#pCustom').value.trim() || SCENES[sc], style: $('#pStyle').value, lighting: LIGHTS[$('#pLight').value] }, true); }
        else if (tool === 'social') { await buildPrompt('design', { category: 'social', description: $('#sVisual').value.trim() || $('#sBrief').value.trim(), style: $('#sStyle').value, allow_text: false }, true); }
        else { var t = ieTool(); await buildPrompt('edit', { preset: t, extra: t === 'replace_bg' ? $('#ieBg').value : $('#ieExtra').value }, true); }
      } catch (e) { A.toast(e.message, 'danger'); }
    });
  }
  if (tool === 'image-editor') { initImageEditor(); }
  if (tool === 'product') { prGrid(); }
  if (tool === 'branding') {
    $('#bLogoGo').addEventListener('click', function () { if (!busy) { brLogo(); } });
    var saved = B.project && B.project.brief && B.project.brief.brand;
    if (saved) { ['name', 'activity', 'values', 'audience', 'colors'].forEach(function (k) { var el = $('#b' + { name: 'Name', activity: 'Act', values: 'Val', audience: 'Aud', colors: 'Colors' }[k]); if (el && B.project.brief[k]) { el.value = B.project.brief[k]; } }); brRender(saved); }
  }
  // Fichiers déjà produits dans ce projet (hors outil de retouche qui a sa propre liste)
  if (results && B.project && tool !== 'copywriter') {
    var kinds = { generator: ['generated', 'edited'], branding: ['logo', 'vector', 'generated'], social: ['generated'], product: ['render', 'edited', 'generated'], 'image-editor': ['edited'] }[tool] || [];
    var list = (B.assets || []).filter(function (a) { return kinds.indexOf(a.kind) >= 0; }).slice(0, 24);
    list.reverse().forEach(function (a) { results.prepend(card(a, tool === 'branding' && a.kind === 'logo' ? logoExtra() : null)); });
  }
  if (results && !results.children.length) { var em = $('#aiResultsEmpty'); if (em) { em.classList.remove('d-none'); } }
})();
