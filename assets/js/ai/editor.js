/* =====================================================================
   HO CREATIVE — Éditeur de design (Fabric.js 5)

   Unités : document en millimètres (1 mm = 10 unités) ou en pixels (1 px = 1 unité).
   La page comprend le fond perdu ; le format fini (coupe) et la zone de sécurité sont
   dessinés en repères, jamais exportés. Les exports sont rendus à la résolution demandée
   à partir des calques (textes, images, formes) et gardent les dimensions physiques :
   PDF (TrimBox / BleedBox, traits de coupe), PNG (pHYs), TIFF (X/YResolution), JPG (JFIF),
   SVG (largeur / hauteur en mm).
   ===================================================================== */
(function () {
  'use strict';
  var A = window.HocAI, B = A.B, T = A.T, esc = A.esc, P = B.project, $ = function (s, r) { return (r || document).querySelector(s); };
  if (!window.fabric) { A.toast(T('err.lib'), 'danger'); return; }
  var RO = !!B.readonly;
  var MM = P.unit === 'mm', U = MM ? 10 : 1;
  var bleed = MM ? P.bleed : 0, safe = MM ? P.safe : 0;
  var docW = (P.width + 2 * bleed) * U, docH = (P.height + 2 * bleed) * U;
  var trim = { x: bleed * U, y: bleed * U, w: P.width * U, h: P.height * U };
  var PROPS = ['hocRole', 'assetId', 'hocLocked', 'name', 'selectable', 'evented', 'lockMovementX', 'lockMovementY', 'lockScalingX', 'lockScalingY', 'lockRotation', 'hasControls', 'direction'];
  var exporting = false, loading = false, dirty = false, sceneVersion = P.scene_version || 0, zoom = 1, showGuides = true;

  fabric.Object.prototype.set({ transparentCorners: false, cornerColor: '#ffffff', cornerStrokeColor: '#0b0b0c', borderColor: '#d4a017', cornerSize: 9, padding: 0 });
  fabric.Object.prototype.objectCaching = true;
  var canvas = new fabric.Canvas('edCanvas', { preserveObjectStacking: true, backgroundColor: '#ffffff', selection: !RO, stopContextMenu: true, enableRetinaScaling: true });

  /* ---------- Conversions ---------- */
  function toUser(v) { return MM ? v / U : v; }            // unités → mm / px
  function fromUser(v) { return MM ? v * U : v; }
  var unitLabel = MM ? 'mm' : 'px';
  function ptFromSize(s) { return MM ? s / U * 72 / 25.4 : s; }
  function sizeFromPt(pt) { return MM ? pt * 25.4 / 72 * U : pt; }
  function fmt(v, d) { return (Math.round(v * Math.pow(10, d || 1)) / Math.pow(10, d || 1)).toLocaleString(B.locale === 'ar' ? 'ar-MA' : 'fr-FR'); }
  $('#edDims').textContent = fmt(P.width) + ' × ' + fmt(P.height) + ' ' + unitLabel + (MM ? ' · ' + T('bleed') + ' ' + fmt(bleed) + ' mm · ' + P.dpi + ' dpi' : '');

  /* ---------- Zoom et repères ---------- */
  var stage = $('#edStage');
  function setZoom(z) {
    zoom = Math.max(0.02, Math.min(20, z));
    canvas.setZoom(zoom);
    canvas.setDimensions({ width: Math.round(docW * zoom), height: Math.round(docH * zoom) });
    $('#edZoomFit').textContent = Math.round(zoom * (MM ? 100 / U * (96 / 25.4) : 100)) + ' %';
    canvas.requestRenderAll();
  }
  function fit() { setZoom(Math.min((stage.clientWidth - 48) / docW, (stage.clientHeight - 48) / docH)); }
  $('#edZoomIn').addEventListener('click', function () { setZoom(zoom * 1.25); });
  $('#edZoomOut').addEventListener('click', function () { setZoom(zoom / 1.25); });
  $('#edZoomFit').addEventListener('click', fit);
  $('#edGuides').addEventListener('change', function () { showGuides = this.checked; canvas.requestRenderAll(); });
  window.addEventListener('resize', function () { clearTimeout(window.__edFit); window.__edFit = setTimeout(fit, 150); });

  canvas.on('after:render', function (e) {
    if (exporting || !showGuides) { return; }
    var ctx = e.ctx || canvas.contextContainer;
    ctx.save();
    ctx.setTransform(canvas.viewportTransform[0] * (canvas.getRetinaScaling ? canvas.getRetinaScaling() : 1), 0, 0, canvas.viewportTransform[3] * (canvas.getRetinaScaling ? canvas.getRetinaScaling() : 1), 0, 0);
    var lw = 1 / zoom;
    if (bleed > 0) {
      ctx.fillStyle = 'rgba(239, 68, 68, 0.10)';
      ctx.fillRect(0, 0, docW, trim.y); ctx.fillRect(0, trim.y + trim.h, docW, docH - trim.y - trim.h);
      ctx.fillRect(0, trim.y, trim.x, trim.h); ctx.fillRect(trim.x + trim.w, trim.y, docW - trim.x - trim.w, trim.h);
      ctx.strokeStyle = '#0ea5e9'; ctx.lineWidth = lw * 1.2; ctx.setLineDash([6 * lw, 4 * lw]);
      ctx.strokeRect(trim.x, trim.y, trim.w, trim.h);
    }
    if (safe > 0) {
      ctx.strokeStyle = '#d946ef'; ctx.lineWidth = lw; ctx.setLineDash([2 * lw, 3 * lw]);
      ctx.strokeRect(trim.x + safe * U, trim.y + safe * U, trim.w - 2 * safe * U, trim.h - 2 * safe * U);
    }
    ctx.restore();
  });

  /* ---------- Historique (annuler / rétablir) ---------- */
  var undo = [], redo = [], snapTimer = null;
  function serialize() { return canvas.toDatalessJSON(PROPS); }
  function snapshot() {
    if (loading) { return; }
    clearTimeout(snapTimer);
    snapTimer = setTimeout(function () {
      var s = JSON.stringify(serialize());
      if (undo[undo.length - 1] === s) { return; }
      undo.push(s); if (undo.length > 60) { undo.shift(); }
      redo = [];
      markDirty(); updateHistoryButtons();
    }, 120);
  }
  function updateHistoryButtons() { $('#edUndo').disabled = undo.length < 2 || RO; $('#edRedo').disabled = !redo.length || RO; }
  function restore(json) {
    loading = true;
    canvas.loadFromJSON(JSON.parse(json), function () { loading = false; applyLocks(); canvas.requestRenderAll(); refreshPanels(); markDirty(); });
  }
  $('#edUndo').addEventListener('click', function () { if (undo.length < 2) { return; } redo.push(undo.pop()); restore(undo[undo.length - 1]); updateHistoryButtons(); });
  $('#edRedo').addEventListener('click', function () { if (!redo.length) { return; } var s = redo.pop(); undo.push(s); restore(s); updateHistoryButtons(); });
  ['object:added', 'object:removed', 'object:modified', 'text:changed'].forEach(function (ev) { canvas.on(ev, function () { snapshot(); if (ev !== 'object:modified') { refreshLayers(); } }); });

  /* ---------- Enregistrement ---------- */
  var saveState = $('#edSaveState');
  function markDirty() { if (loading || RO) { return; } dirty = true; saveState.textContent = T('ed.unsaved'); }
  function sceneString() {
    var json = serialize();
    json.objects.forEach(function (o) { relSrc(o); });
    json.hoc = { unit: P.unit, width: P.width, height: P.height, bleed: bleed, U: U };
    return JSON.stringify(json);
  }
  function relSrc(o) {
    if (o.type === 'image' && o.assetId) { o.src = 'ai/assets/' + o.assetId + '/file'; }
    (o.objects || []).forEach(relSrc);
  }
  function absSrc(o) {
    if (o.type === 'image' && typeof o.src === 'string' && o.src.indexOf('ai/assets/') === 0) { o.src = A.link(o.src.slice(3)); }
    (o.objects || []).forEach(absSrc);
  }
  async function save(silent) {
    if (RO) { return true; }
    saveState.textContent = T('ed.saving');
    try {
      var d = await A.api(A.link('projects/' + P.id + '/scene'), { body: { scene: sceneString(), version: sceneVersion } });
      sceneVersion = d.version; dirty = false;
      saveState.textContent = T('ed.saved_at', { t: new Date().toLocaleTimeString().slice(0, 5) });
      return true;
    } catch (e) {
      saveState.textContent = T('ed.save_failed');
      if (!silent || e.status === 409) { A.toast(e.message, 'danger'); }
      return false;
    }
  }
  var saveBtn = $('#edSave'); if (saveBtn) { saveBtn.addEventListener('click', function () { save(false); }); }
  setInterval(function () { if (dirty && !exporting) { save(true); } }, 45000);
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  /* ---------- Verrouillage d'objets ---------- */
  function lockObj(o, on) {
    o.hocLocked = on;
    o.set({ lockMovementX: on, lockMovementY: on, lockScalingX: on, lockScalingY: on, lockRotation: on, hasControls: !on });
  }
  function applyLocks() {
    canvas.getObjects().forEach(function (o) {
      if (RO) { o.set({ selectable: false, evented: false }); }
      else if (o.hocLocked) { lockObj(o, true); }
    });
  }

  /* ---------- Ajout d'éléments ---------- */
  function center(o) {
    o.set({ left: trim.x + trim.w / 2, top: trim.y + trim.h / 2, originX: 'center', originY: 'center' });
    o.setCoords();
    var c = o.getCenterPoint(); o.set({ originX: 'left', originY: 'top' }); o.setPositionByOrigin(c, 'center', 'center');
  }
  function base() { return Math.min(trim.w, trim.h); }
  function textObj(text, opts) {
    var ar = A.hasArabic(text);
    var t = new fabric.Textbox(text, Object.assign({
      width: trim.w * 0.7, fontSize: base() * 0.08, fontFamily: ar ? 'Cairo' : 'Montserrat', fill: '#0b0b0c', textAlign: ar ? 'right' : 'left',
      direction: ar ? 'rtl' : 'ltr', lineHeight: 1.15, splitByGrapheme: false
    }, opts || {}));
    setTimeout(function () { ensureFonts([t]); }, 0);
    return t;
  }
  function add(kind) {
    var o, b = base(), accent = '#d4a017';
    switch (kind) {
      case 'heading': o = textObj(T('ed.sample_heading'), { fontSize: b * 0.1, fontWeight: 700 }); break;
      case 'body': o = textObj(T('ed.sample_body'), { fontSize: b * 0.045 }); break;
      case 'arabic': o = textObj('نص عربي قابل للتعديل', { fontSize: b * 0.07, fontFamily: 'Cairo', fontWeight: 700 }); break;
      case 'rect': o = new fabric.Rect({ width: b * 0.4, height: b * 0.25, fill: accent }); break;
      case 'roundrect': o = new fabric.Rect({ width: b * 0.4, height: b * 0.25, fill: accent, rx: b * 0.04, ry: b * 0.04 }); break;
      case 'circle': o = new fabric.Circle({ radius: b * 0.15, fill: accent }); break;
      case 'triangle': o = new fabric.Triangle({ width: b * 0.3, height: b * 0.26, fill: accent }); break;
      case 'line': o = new fabric.Line([0, 0, b * 0.5, 0], { stroke: '#0b0b0c', strokeWidth: MM ? 5 : 4 }); break;
      case 'star': o = new fabric.Polygon(star(5, b * 0.15, b * 0.065), { fill: accent }); break;
    }
    if (!o) { return; }
    center(o);
    canvas.add(o); canvas.setActiveObject(o); canvas.requestRenderAll();
  }
  function star(n, r1, r2) { var pts = []; for (var i = 0; i < n * 2; i++) { var r = i % 2 ? r2 : r1, a = Math.PI / n * i - Math.PI / 2; pts.push({ x: r * Math.cos(a), y: r * Math.sin(a) }); } return pts; }
  document.querySelectorAll('[data-add]').forEach(function (b) { b.addEventListener('click', function () { add(b.dataset.add); }); });

  function addImage(asset, opts) {
    return new Promise(function (resolve) {
      fabric.Image.fromURL(asset.url || A.assetUrl(asset.id), function (img) {
        if (!img || !img.width) { A.toast(T('err.image'), 'danger'); resolve(null); return; }
        img.assetId = asset.id;
        opts = opts || {};
        if (opts.fit === 'cover' || opts.fit === 'contain') {
          var k = (opts.fit === 'cover' ? Math.max : Math.min)(docW / img.width, docH / img.height);
          if (opts.fit === 'contain') { k = Math.min(trim.w / img.width, trim.h / img.height); }
          img.set({ scaleX: k, scaleY: k, left: (docW - img.width * k) / 2, top: (docH - img.height * k) / 2, hocRole: opts.role || 'background' });
        } else {
          var k2 = Math.min(trim.w * (opts.size || 0.5) / img.width, trim.h * (opts.size || 0.5) / img.height);
          img.set({ scaleX: k2, scaleY: k2 });
          if (opts.left != null) { img.set({ left: opts.left, top: opts.top }); } else { center(img); }
          if (opts.role) { img.hocRole = opts.role; }
        }
        canvas.add(img);
        if (opts.back) { canvas.sendToBack(img); } else { canvas.setActiveObject(img); }
        canvas.requestRenderAll();
        resolve(img);
      });
    });
  }

  /* ---------- Fichiers du projet ---------- */
  function renderAssets() {
    var box = $('#edAssets');
    var list = (B.assets || []).filter(function (a) { return a.mime.indexOf('image/') === 0 && a.kind !== 'render'; });
    box.innerHTML = list.length ? list.map(function (a) { return '<button type="button" class="ai-mini" data-id="' + a.id + '" title="' + esc(a.label || '') + '"><img src="' + esc(a.url) + '" alt="' + esc(a.label || '') + '" loading="lazy"></button>'; }).join('')
      : '<div class="small text-body-secondary">' + esc(T('files_empty')) + '</div>';
    box.querySelectorAll('[data-id]').forEach(function (b) {
      b.addEventListener('click', function () { if (RO) { return; } addImage(list.find(function (a) { return a.id === +b.dataset.id; })); });
    });
  }
  var up = $('#edUpload');
  if (up) {
    up.addEventListener('change', async function () {
      var f = up.files[0]; if (!f) { return; }
      try { var d = await A.upload(P.id, f, { kind: 'upload', label: f.name.replace(/\.[^.]+$/, '') }); B.assets.unshift(d.asset); renderAssets(); await addImage(d.asset); }
      catch (e) { A.toast(e.message, 'danger'); }
      up.value = '';
    });
  }

  /* ---------- Calques ---------- */
  function label(o) {
    if (o.type === 'textbox' || o.type === 'i-text' || o.type === 'text') { return (o.text || '').replace(/\s+/g, ' ').slice(0, 28) || T('ed.text'); }
    if (o.type === 'image') { var a = (B.assets || []).find(function (x) { return x.id === o.assetId; }); return (a && a.label) || T('ed.image'); }
    return T('ed.shape_' + ({ rect: 'rect', circle: 'circle', triangle: 'triangle', line: 'line', polygon: 'star' }[o.type] || 'rect'));
  }
  function icon(o) { return { textbox: 'bi-fonts', image: 'bi-image', rect: 'bi-square', circle: 'bi-circle', triangle: 'bi-triangle', line: 'bi-slash-lg', polygon: 'bi-star', group: 'bi-collection' }[o.type] || 'bi-square'; }
  function refreshLayers() {
    var box = $('#edLayers'), objs = canvas.getObjects().slice().reverse(), act = canvas.getActiveObjects();
    box.innerHTML = objs.map(function (o, i) {
      var idx = objs.length - 1 - i;
      return '<div class="ai-layer' + (act.indexOf(o) >= 0 ? ' is-active' : '') + '" data-i="' + idx + '"><i class="bi ' + icon(o) + '"></i><span class="flex-grow-1 text-truncate small">' + esc(label(o)) + '</span>'
        + '<button type="button" class="btn btn-sm btn-link p-0" data-l="vis" aria-label="' + esc(T('ed.visibility')) + '"><i class="bi ' + (o.visible === false ? 'bi-eye-slash' : 'bi-eye') + '"></i></button>'
        + '<button type="button" class="btn btn-sm btn-link p-0" data-l="lock" aria-label="' + esc(T('ed.lock')) + '"><i class="bi ' + (o.hocLocked ? 'bi-lock-fill' : 'bi-unlock') + '"></i></button>'
        + '<button type="button" class="btn btn-sm btn-link p-0" data-l="up" aria-label="' + esc(T('ed.forward')) + '"><i class="bi bi-chevron-up"></i></button>'
        + '<button type="button" class="btn btn-sm btn-link p-0" data-l="down" aria-label="' + esc(T('ed.backward')) + '"><i class="bi bi-chevron-down"></i></button></div>';
    }).join('') || '<div class="small text-body-secondary">' + esc(T('ed.no_layers')) + '</div>';
    box.querySelectorAll('.ai-layer').forEach(function (row) {
      var o = canvas.getObjects()[+row.dataset.i];
      row.addEventListener('click', function (e) {
        var b = e.target.closest('[data-l]');
        if (b && !RO) {
          if (b.dataset.l === 'vis') { o.visible = o.visible === false; }
          if (b.dataset.l === 'lock') { lockObj(o, !o.hocLocked); }
          if (b.dataset.l === 'up') { canvas.bringForward(o); }
          if (b.dataset.l === 'down') { canvas.sendBackwards(o); }
          canvas.requestRenderAll(); snapshot(); refreshLayers(); return;
        }
        if (!RO && o.visible !== false) { canvas.setActiveObject(o); canvas.requestRenderAll(); }
      });
    });
  }

  /* ---------- Propriétés ---------- */
  var propsBox = $('#edProps');
  function num(id, lbl, val, step, unit) {
    return '<div class="col-6"><label class="form-label small mb-0" for="' + id + '">' + esc(lbl) + '</label><div class="input-group input-group-sm"><input class="form-control" type="number" id="' + id + '" step="' + (step || 0.1) + '" value="' + (Math.round(val * 100) / 100) + '"' + (RO ? ' disabled' : '') + '>' + (unit ? '<span class="input-group-text">' + esc(unit) + '</span>' : '') + '</div></div>';
  }
  function bounds(o) { return o.getBoundingRect(true, true); }
  function refreshProps() {
    var o = canvas.getActiveObject();
    if (!o) { docProps(); return; }
    var r = bounds(o), isText = o.type === 'textbox', isImg = o.type === 'image', isShape = !isText && !isImg && o.type !== 'activeSelection' && o.type !== 'group';
    var h = '<h2 class="h6 fw-bold">' + esc(o.type === 'activeSelection' ? T('ed.selection', { n: o.size() }) : label(o)) + '</h2><div class="row g-2">'
      + num('pX', 'X', toUser(r.left - trim.x), MM ? 0.5 : 1, unitLabel) + num('pY', 'Y', toUser(r.top - trim.y), MM ? 0.5 : 1, unitLabel)
      + num('pW', T('width'), toUser(r.width), MM ? 0.5 : 1, unitLabel) + num('pH', T('height'), toUser(r.height), MM ? 0.5 : 1, unitLabel)
      + num('pA', T('ed.angle'), o.angle || 0, 1, '°') + num('pO', T('ed.opacity'), (o.opacity == null ? 1 : o.opacity) * 100, 5, '%') + '</div>';
    if (isText) {
      h += '<hr class="my-2"><div class="row g-2">'
        + '<div class="col-12"><label class="form-label small mb-0" for="pFont">' + esc(T('ed.font')) + '</label><select class="form-select form-select-sm" id="pFont"' + (RO ? ' disabled' : '') + '>'
        + (B.fonts || []).map(function (f) { return '<option' + (f === o.fontFamily ? ' selected' : '') + ' style="font-family:\'' + f + '\'">' + esc(f) + '</option>'; }).join('') + '</select></div>'
        + num('pSize', T('ed.size'), ptFromSize(o.fontSize), 0.5, MM ? 'pt' : 'px')
        + '<div class="col-6"><label class="form-label small mb-0" for="pColor">' + esc(T('ed.color')) + '</label><input type="color" class="form-control form-control-sm form-control-color w-100" id="pColor" value="' + toHex(o.fill) + '"' + (RO ? ' disabled' : '') + '></div>'
        + num('pLH', T('ed.line_height'), o.lineHeight, 0.05) + num('pCS', T('ed.letter_spacing'), o.charSpacing || 0, 10)
        + '<div class="col-12 btn-group btn-group-sm" role="group">'
        + tbtn('bold', 'bi-type-bold', o.fontWeight === 700 || o.fontWeight === 'bold') + tbtn('italic', 'bi-type-italic', o.fontStyle === 'italic') + tbtn('underline', 'bi-type-underline', o.underline)
        + tbtn('left', 'bi-text-left', o.textAlign === 'left') + tbtn('center', 'bi-text-center', o.textAlign === 'center') + tbtn('right', 'bi-text-right', o.textAlign === 'right') + tbtn('justify', 'bi-justify', o.textAlign === 'justify')
        + tbtn('rtl', 'bi-paragraph', o.direction === 'rtl') + '</div>'
        + (A.hasArabic(o.text) && o.charSpacing ? '<div class="col-12 small text-warning-emphasis">' + esc(T('ed.arabic_spacing')) + '</div>' : '')
        + '</div>';
    }
    if (isShape) {
      h += '<hr class="my-2"><div class="row g-2">'
        + '<div class="col-6"><label class="form-label small mb-0" for="pFill">' + esc(T('ed.fill')) + '</label><input type="color" class="form-control form-control-sm form-control-color w-100" id="pFill" value="' + toHex(o.fill) + '"' + (RO ? ' disabled' : '') + '></div>'
        + '<div class="col-6"><label class="form-label small mb-0" for="pStroke">' + esc(T('ed.stroke')) + '</label><input type="color" class="form-control form-control-sm form-control-color w-100" id="pStroke" value="' + toHex(o.stroke || '#000000') + '"' + (RO ? ' disabled' : '') + '></div>'
        + num('pSW', T('ed.stroke_width'), toUser(o.strokeWidth || 0), MM ? 0.1 : 1, unitLabel)
        + (o.type === 'rect' ? num('pR', T('ed.radius'), toUser(o.rx || 0), MM ? 0.5 : 1, unitLabel) : '') + '</div>';
    }
    if (isImg) {
      var dpi = effDpi(o);
      h += '<hr class="my-2"><div class="small">' + o.width + ' × ' + o.height + ' px' + (MM ? ' · <strong class="text-' + (dpi < B.minDpi * 0.6 ? 'danger' : dpi < B.minDpi ? 'warning-emphasis' : 'success') + '">' + Math.round(dpi) + ' dpi</strong> ' + esc(T('ed.effective')) : '') + '</div>'
        + '<div class="d-flex flex-wrap gap-1 mt-1"><button class="btn btn-sm btn-outline-secondary" data-op="flipX"' + (RO ? ' disabled' : '') + '><i class="bi bi-symmetry-vertical"></i></button>'
        + '<button class="btn btn-sm btn-outline-secondary" data-op="flipY"' + (RO ? ' disabled' : '') + '><i class="bi bi-symmetry-horizontal"></i></button>'
        + '<button class="btn btn-sm btn-outline-secondary" data-op="cover"' + (RO ? ' disabled' : '') + '>' + esc(T('ed.fill_page')) + '</button>'
        + '<button class="btn btn-sm btn-outline-secondary" data-op="native"' + (RO ? ' disabled' : '') + '>' + esc(T('ed.native_size')) + '</button></div>';
    }
    h += '<hr class="my-2"><div class="small fw-semibold mb-1">' + esc(T('ed.align_page')) + '</div><div class="btn-group btn-group-sm w-100 mb-2" role="group">'
      + ['al', 'ac', 'ar', 'at', 'am', 'ab'].map(function (k) { return '<button class="btn btn-outline-secondary" data-align="' + k + '" title="' + esc(T('ed.align_' + k)) + '" aria-label="' + esc(T('ed.align_' + k)) + '"' + (RO ? ' disabled' : '') + '><i class="bi ' + { al: 'bi-align-start', ac: 'bi-align-center', ar: 'bi-align-end', at: 'bi-align-top', am: 'bi-align-middle', ab: 'bi-align-bottom' }[k] + '"></i></button>'; }).join('')
      + '</div><div class="d-flex flex-wrap gap-1">'
      + abtn('front', 'bi-front', T('ed.front')) + abtn('back', 'bi-back', T('ed.back')) + abtn('dup', 'bi-copy', T('duplicate')) + abtn('lock', o.hocLocked ? 'bi-lock-fill' : 'bi-unlock', T('ed.lock')) + abtn('del', 'bi-trash', T('delete'), 'btn-outline-danger') + '</div>';
    propsBox.innerHTML = h;
    bindProps(o);
  }
  function tbtn(k, ic, on) { return '<button type="button" class="btn btn-outline-secondary' + (on ? ' active' : '') + '" data-t="' + k + '" aria-label="' + esc(T('ed.t_' + k)) + '" title="' + esc(T('ed.t_' + k)) + '"' + (RO ? ' disabled' : '') + '><i class="bi ' + ic + '"></i></button>'; }
  function abtn(k, ic, lbl, cls) { return '<button type="button" class="btn btn-sm ' + (cls || 'btn-outline-secondary') + '" data-a="' + k + '" title="' + esc(lbl) + '" aria-label="' + esc(lbl) + '"' + (RO ? ' disabled' : '') + '><i class="bi ' + ic + '"></i></button>'; }
  function toHex(c) {
    if (typeof c !== 'string') { return '#000000'; }
    try { return '#' + new fabric.Color(c).toHex().slice(0, 6); } catch (e) { return '#000000'; }
  }
  function effDpi(o) { var wIn = o.getScaledWidth() / U / 25.4; return wIn > 0 ? o.width / wIn : 0; }
  function val(id) { var el = $('#' + id); return el ? parseFloat(el.value) : NaN; }
  function bindProps(o) {
    function on(id, fn) { var el = $('#' + id); if (el) { el.addEventListener('change', function () { fn(el); o.setCoords(); canvas.requestRenderAll(); canvas.fire('object:modified', { target: o }); refreshProps(); }); } }
    on('pX', function () { var r = bounds(o); o.set('left', o.left + fromUser(val('pX')) + trim.x - r.left); });
    on('pY', function () { var r = bounds(o); o.set('top', o.top + fromUser(val('pY')) + trim.y - r.top); });
    on('pW', function () { var r = bounds(o), k = fromUser(val('pW')) / r.width; if (k > 0) { if (o.type === 'textbox') { o.set('width', o.width * k); } else { o.set({ scaleX: o.scaleX * k, scaleY: o.scaleY * k }); } } });
    on('pH', function () { var r = bounds(o), k = fromUser(val('pH')) / r.height; if (k > 0 && o.type !== 'textbox') { o.set({ scaleX: o.scaleX * k, scaleY: o.scaleY * k }); } });
    on('pA', function () { o.rotate(val('pA') || 0); });
    on('pO', function () { o.set('opacity', Math.max(0, Math.min(1, val('pO') / 100))); });
    on('pFont', function (el) { o.set('fontFamily', el.value); ensureFonts([o]); });
    on('pSize', function () { o.set('fontSize', sizeFromPt(Math.max(1, val('pSize')))); });
    on('pColor', function (el) { o.set('fill', el.value); });
    on('pLH', function () { o.set('lineHeight', Math.max(0.5, val('pLH'))); });
    on('pCS', function () { o.set('charSpacing', val('pCS') || 0); });
    on('pFill', function (el) { o.set('fill', el.value); });
    on('pStroke', function (el) { o.set('stroke', el.value); if (!o.strokeWidth) { o.set('strokeWidth', fromUser(MM ? 0.5 : 2)); } });
    on('pSW', function () { o.set('strokeWidth', fromUser(Math.max(0, val('pSW')))); });
    on('pR', function () { var r = fromUser(Math.max(0, val('pR'))); o.set({ rx: r, ry: r }); });
    propsBox.querySelectorAll('[data-t]').forEach(function (b) {
      b.addEventListener('click', function () {
        var k = b.dataset.t;
        if (k === 'bold') { o.set('fontWeight', o.fontWeight === 700 || o.fontWeight === 'bold' ? 400 : 700); }
        else if (k === 'italic') { o.set('fontStyle', o.fontStyle === 'italic' ? 'normal' : 'italic'); }
        else if (k === 'underline') { o.set('underline', !o.underline); }
        else if (k === 'rtl') { o.set('direction', o.direction === 'rtl' ? 'ltr' : 'rtl'); o.set('textAlign', o.direction === 'rtl' ? 'right' : 'left'); }
        else { o.set('textAlign', k); }
        o.initDimensions && o.initDimensions(); canvas.requestRenderAll(); canvas.fire('object:modified', { target: o }); refreshProps();
        if (k === 'bold' || k === 'italic') { ensureFonts([o]); }
      });
    });
    propsBox.querySelectorAll('[data-op]').forEach(function (b) {
      b.addEventListener('click', function () {
        var k = b.dataset.op;
        if (k === 'flipX') { o.set('flipX', !o.flipX); }
        if (k === 'flipY') { o.set('flipY', !o.flipY); }
        if (k === 'cover') { var s = Math.max(docW / o.width, docH / o.height); o.set({ angle: 0, scaleX: s, scaleY: s, left: (docW - o.width * s) / 2, top: (docH - o.height * s) / 2 }); }
        if (k === 'native' && MM) { var s2 = 25.4 / P.dpi * U; o.set({ scaleX: s2, scaleY: s2 }); }
        o.setCoords(); canvas.requestRenderAll(); canvas.fire('object:modified', { target: o }); refreshProps();
      });
    });
    propsBox.querySelectorAll('[data-align]').forEach(function (b) {
      b.addEventListener('click', function () {
        var r = bounds(o), k = b.dataset.align;
        if (k === 'al') { o.left += trim.x - r.left; } if (k === 'ar') { o.left += trim.x + trim.w - r.left - r.width; } if (k === 'ac') { o.left += trim.x + (trim.w - r.width) / 2 - r.left; }
        if (k === 'at') { o.top += trim.y - r.top; } if (k === 'ab') { o.top += trim.y + trim.h - r.top - r.height; } if (k === 'am') { o.top += trim.y + (trim.h - r.height) / 2 - r.top; }
        o.setCoords(); canvas.requestRenderAll(); canvas.fire('object:modified', { target: o }); refreshProps();
      });
    });
    propsBox.querySelectorAll('[data-a]').forEach(function (b) {
      b.addEventListener('click', function () { action(b.dataset.a, o); });
    });
  }
  function action(k, o) {
    o = o || canvas.getActiveObject(); if (!o || RO) { return; }
    if (k === 'front') { canvas.bringToFront(o); }
    if (k === 'back') { canvas.sendToBack(o); }
    if (k === 'lock') { (o.type === 'activeSelection' ? o.getObjects() : [o]).forEach(function (x) { lockObj(x, !o.hocLocked); }); o.hocLocked = !o.hocLocked; }
    if (k === 'del') { canvas.getActiveObjects().forEach(function (x) { canvas.remove(x); }); canvas.discardActiveObject(); }
    if (k === 'dup') {
      o.clone(function (c) {
        canvas.discardActiveObject();
        c.set({ left: c.left + fromUser(MM ? 3 : 20), top: c.top + fromUser(MM ? 3 : 20), evented: true });
        if (c.type === 'activeSelection') { c.canvas = canvas; c.forEachObject(function (x) { canvas.add(x); }); c.setCoords(); } else { canvas.add(c); }
        canvas.setActiveObject(c); canvas.requestRenderAll();
      }, PROPS);
    }
    canvas.requestRenderAll(); snapshot(); refreshPanels();
  }
  function docProps() {
    propsBox.innerHTML = '<h2 class="h6 fw-bold">' + esc(T('ed.document')) + '</h2>'
      + '<dl class="row small mb-2"><dt class="col-6 fw-normal text-body-secondary">' + esc(T('format')) + '</dt><dd class="col-6 mb-1">' + fmt(P.width) + ' × ' + fmt(P.height) + ' ' + unitLabel + '</dd>'
      + (MM ? '<dt class="col-6 fw-normal text-body-secondary">' + esc(T('bleed')) + '</dt><dd class="col-6 mb-1">' + fmt(bleed) + ' mm</dd><dt class="col-6 fw-normal text-body-secondary">' + esc(T('safe')) + '</dt><dd class="col-6 mb-1">' + fmt(safe) + ' mm</dd>'
        + '<dt class="col-6 fw-normal text-body-secondary">DPI</dt><dd class="col-6 mb-1">' + P.dpi + '</dd><dt class="col-6 fw-normal text-body-secondary">' + esc(T('color_mode')) + '</dt><dd class="col-6 mb-1">' + esc(T('color.' + P.color_mode)) + '</dd>' : '') + '</dl>'
      + '<label class="form-label small mb-0" for="dBg">' + esc(T('ed.background')) + '</label><input type="color" class="form-control form-control-sm form-control-color w-100 mb-2" id="dBg" value="' + toHex(canvas.backgroundColor || '#ffffff') + '"' + (RO ? ' disabled' : '') + '>'
      + '<div class="small text-body-secondary">' + esc(T('ed.doc_help')) + '</div>'
      + '<a class="small" href="' + esc(P.url) + '">' + esc(T('ed.change_format')) + '</a>';
    var bg = $('#dBg'); if (bg) { bg.addEventListener('change', function () { canvas.setBackgroundColor(bg.value, function () { canvas.requestRenderAll(); snapshot(); }); }); }
  }
  function refreshPanels() { refreshProps(); refreshLayers(); preflightSoon(); }
  canvas.on('selection:created', refreshPanels); canvas.on('selection:updated', refreshPanels); canvas.on('selection:cleared', refreshPanels);
  canvas.on('object:modified', function () { refreshProps(); preflightSoon(); });
  canvas.on('object:scaling', function (e) { if (e.target && e.target.type === 'textbox') { /* largeur du bloc */ } });

  /* ---------- Clavier ---------- */
  document.addEventListener('keydown', function (e) {
    var t = e.target, typing = /input|textarea|select/i.test(t.tagName) || (canvas.getActiveObject() && canvas.getActiveObject().isEditing);
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); save(false); return; }
    if (typing || RO) { return; }
    var o = canvas.getActiveObject();
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') { e.preventDefault(); $('#edUndo').click(); }
    else if ((e.ctrlKey || e.metaKey) && (e.key.toLowerCase() === 'y' || (e.shiftKey && e.key.toLowerCase() === 'z'))) { e.preventDefault(); $('#edRedo').click(); }
    else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'd' && o) { e.preventDefault(); action('dup'); }
    else if ((e.key === 'Delete' || e.key === 'Backspace') && o) { e.preventDefault(); action('del'); }
    else if (o && /^Arrow/.test(e.key)) {
      e.preventDefault();
      var step = fromUser(MM ? (e.shiftKey ? 5 : 0.5) : (e.shiftKey ? 10 : 1));
      if (e.key === 'ArrowLeft') { o.left -= step; } if (e.key === 'ArrowRight') { o.left += step; } if (e.key === 'ArrowUp') { o.top -= step; } if (e.key === 'ArrowDown') { o.top += step; }
      o.setCoords(); canvas.requestRenderAll(); canvas.fire('object:modified', { target: o });
    }
  });

  /* ---------- Contrôle d'impression ---------- */
  var pfTimer = null;
  function preflightSoon() { clearTimeout(pfTimer); pfTimer = setTimeout(preflight, 400); }
  function preflight() {
    var items = [], add = function (level, msg) { items.push({ level: level, msg: msg }); };
    var objs = canvas.getObjects().filter(function (o) { return o.visible !== false; });
    var safeR = { x: trim.x + safe * U, y: trim.y + safe * U, w: trim.w - 2 * safe * U, h: trim.h - 2 * safe * U };
    if (!objs.length) { add('warning', T('pf.empty')); }
    objs.forEach(function (o) {
      var r = bounds(o), name = label(o), eps = 0.5;
      if (o.type === 'image') {
        if (MM) {
          var d = effDpi(o);
          if (d < B.minDpi * 0.6) { add('error', T('pf.dpi_low', { name: name, dpi: Math.round(d), min: B.minDpi })); }
          else if (d < B.minDpi) { add('warning', T('pf.dpi_warn', { name: name, dpi: Math.round(d), min: B.minDpi })); }
          else { add('ok', T('pf.dpi_ok', { name: name, dpi: Math.round(d) })); }
        } else if (o.scaleX > 1.5) { add(o.scaleX > 2 ? 'error' : 'warning', T('pf.upscaled', { name: name, k: Math.round(o.scaleX * 100) })); }
      }
      if (o.type === 'textbox') {
        if (!(o.text || '').trim()) { add('warning', T('pf.empty_text')); }
        if (MM && safe > 0 && (r.left < safeR.x - eps || r.top < safeR.y - eps || r.left + r.width > safeR.x + safeR.w + eps || r.top + r.height > safeR.y + safeR.h + eps)) { add('warning', T('pf.text_safe', { name: name })); }
        if (document.fonts && !document.fonts.check((o.fontWeight || 'normal') + ' 16px "' + o.fontFamily + '"')) { add('warning', T('pf.font_missing', { font: o.fontFamily })); }
        if (MM && ptFromSize(o.fontSize) < 5) { add('warning', T('pf.font_small', { name: name })); }
      }
      if (r.left > docW || r.top > docH || r.left + r.width < 0 || r.top + r.height < 0) { add('warning', T('pf.outside', { name: name })); }
      else if (bleed > 0 && o.type !== 'textbox') {
        var crosses = r.left < trim.x - eps || r.top < trim.y - eps || r.left + r.width > trim.x + trim.w + eps || r.top + r.height > trim.y + trim.h + eps;
        var touchesTrimNoBleed = (Math.abs(r.left - trim.x) < U * 0.6 && r.left > eps) || (Math.abs(r.top - trim.y) < U * 0.6 && r.top > eps)
          || (Math.abs(r.left + r.width - trim.x - trim.w) < U * 0.6 && r.left + r.width < docW - eps) || (Math.abs(r.top + r.height - trim.y - trim.h) < U * 0.6 && r.top + r.height < docH - eps);
        if (touchesTrimNoBleed && !crosses) { add('warning', T('pf.no_bleed', { name: name })); }
      }
    });
    if (MM && P.color_mode === 'cmyk') { add('warning', T('pf.cmyk')); }
    var level = items.some(function (i) { return i.level === 'error'; }) ? 'error' : items.some(function (i) { return i.level === 'warning'; }) ? 'warning' : 'ready';
    var badge = $('#edPreflightBadge');
    badge.className = 'badge text-bg-' + { ready: 'success', warning: 'warning', error: 'danger' }[level];
    badge.textContent = T('level.' + level);
    $('#edPreflight').innerHTML = items.map(function (i) {
      return '<li class="mb-1 d-flex gap-1"><i class="bi ' + { ok: 'bi-check-circle text-success', warning: 'bi-exclamation-triangle text-warning', error: 'bi-x-octagon text-danger' }[i.level] + '"></i><span>' + esc(i.msg) + '</span></li>';
    }).join('');
    return level;
  }
  $('#edPreflightRun').addEventListener('click', preflight);

  /* ---------- Rendu raster d'une zone ---------- */
  function region(withBleed) { return withBleed || !MM ? { x: 0, y: 0, w: docW, h: docH } : { x: trim.x, y: trim.y, w: trim.w, h: trim.h }; }
  /** Canvas de la zone à « dpi » (documents mm) ou à la taille native (documents px). */
  function render(opts) {
    var r = region(opts.bleed), scale = MM ? opts.dpi / 25.4 / U : (opts.scale || 1);
    var W = Math.round(r.w * scale), H = Math.round(r.h * scale);
    if (W > 16000 || H > 16000 || W * H > 200e6) { throw new Error(T('ed.too_big', { w: W, h: H })); }
    var vpt = canvas.viewportTransform.slice(), bg = canvas.backgroundColor, active = canvas.getActiveObject(), hidden = [];
    exporting = true;
    canvas.discardActiveObject();
    if (opts.selection && active) {
      var keep = active.type === 'activeSelection' ? active.getObjects() : [active];
      canvas.getObjects().forEach(function (o) { if (keep.indexOf(o) < 0 && o.visible !== false) { o.visible = false; hidden.push(o); } });
    }
    if (opts.transparent || opts.selection) { canvas.backgroundColor = null; }
    try {
      canvas.viewportTransform = [1, 0, 0, 1, 0, 0];
      var el = canvas.toCanvasElement(scale, { left: r.x, top: r.y, width: r.w, height: r.h });
      if (el.width !== W || el.height !== H) {
        var fixed = document.createElement('canvas'); fixed.width = W; fixed.height = H;
        fixed.getContext('2d').drawImage(el, 0, 0, W, H); el = fixed;
      }
      return el;
    } finally {
      canvas.setViewportTransform(vpt); canvas.backgroundColor = bg;
      hidden.forEach(function (o) { o.visible = true; });
      if (active && !opts.keepDeselected) { canvas.setActiveObject(active); }
      exporting = false; canvas.requestRenderAll();
    }
  }
  function opaque(c) {
    var o = document.createElement('canvas'); o.width = c.width; o.height = c.height;
    var x = o.getContext('2d'); x.fillStyle = '#ffffff'; x.fillRect(0, 0, o.width, o.height); x.drawImage(c, 0, 0);
    return o;
  }

  /* ---------- Formats de fichier ---------- */
  var U8 = window.HocExport.util;
  async function pngDpi(blob, dpi) {
    var b = new Uint8Array(await blob.arrayBuffer()), ppm = Math.round(dpi / 0.0254);
    var data = new Uint8Array(9), dv = new DataView(data.buffer); dv.setUint32(0, ppm); dv.setUint32(4, ppm); data[8] = 1;
    var parts = U8.chunk('pHYs', data);
    var at = 8 + 25; // signature + IHDR
    return new Blob([b.slice(0, at)].concat(parts).concat([b.slice(at)]), { type: 'image/png' });
  }
  async function jpgDpi(blob, dpi) {
    var b = new Uint8Array(await blob.arrayBuffer());
    if (b[2] === 0xFF && b[3] === 0xE0 && b[6] === 0x4A && b[7] === 0x46) { b[13] = 1; b[14] = dpi >> 8; b[15] = dpi & 255; b[16] = dpi >> 8; b[17] = dpi & 255; }
    return new Blob([b], { type: 'image/jpeg' });
  }
  async function tiff(c, dpi) {
    var cm = function (px) { return px / dpi * 2.54; };
    var r = await window.HocExport.run('tiff', { width: cm(c.width), length: cm(c.height), bleed: 0, cuts: [], ops: [{ item: { id: 'page' }, img: c, x: 0, y: 0, r: 0, w: cm(c.width), h: cm(c.height), pad: 0 }] }, { dpi: dpi });
    return r.blob;
  }
  /** PDF à la taille réelle : image de page JPEG (DCT), MediaBox / BleedBox / TrimBox, traits de coupe optionnels. */
  async function pdf(c, opts) {
    var ptPerUnit = MM ? 72 / 25.4 / U : 0.75, r = region(opts.bleed);
    var markM = opts.marks && MM ? 12 * U : 0;                 // marge pour les traits de coupe (12 mm)
    var Wp = (r.w + 2 * markM) * ptPerUnit, Hp = (r.h + 2 * markM) * ptPerUnit;
    var jpeg = new Uint8Array(await (await A.toBlob(opaque(c), 'image/jpeg', 0.95)).arrayBuffer());
    var n = U8.num, ox = markM * ptPerUnit, oy = markM * ptPerUnit, iw = r.w * ptPerUnit, ih = r.h * ptPerUnit;
    // Boîtes (origine en bas à gauche)
    var bx = ox, by = oy, tb = [ox + (trim.x - r.x) * ptPerUnit, oy + (r.y + r.h - trim.y - trim.h) * ptPerUnit];
    var trimBox = [tb[0], tb[1], tb[0] + trim.w * ptPerUnit, tb[1] + trim.h * ptPerUnit];
    var content = 'q ' + n(iw) + ' 0 0 ' + n(ih) + ' ' + n(ox) + ' ' + n(oy) + ' cm /Im1 Do Q\n';
    if (markM) {
      var off = (bleed + 2) * U * ptPerUnit, len = 6 * U * ptPerUnit, L = trimBox[0], Bt = trimBox[1], R = trimBox[2], Tp = trimBox[3];
      content += '0.25 w 0 0 0 1 K\n';
      [[L, Bt, -1, -1], [R, Bt, 1, -1], [L, Tp, -1, 1], [R, Tp, 1, 1]].forEach(function (k) {
        var x = k[0], y = k[1], sx = k[2], sy = k[3];
        content += n(x + sx * off) + ' ' + n(y) + ' m ' + n(x + sx * (off + len)) + ' ' + n(y) + ' l S\n';
        content += n(x) + ' ' + n(y + sy * off) + ' m ' + n(x) + ' ' + n(y + sy * (off + len)) + ' l S\n';
      });
      var info = (P.number + ' - ' + P.title + ' - ' + P.width + ' x ' + P.height + ' mm - ' + new Date().toISOString().slice(0, 10))
        .normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^\x20-\x7e]/g, '?').replace(/[()\\]/g, ' ');
      content += 'BT /F1 6 Tf 0 0 0 1 k ' + n(L) + ' ' + n(Math.max(4, oy / 3)) + ' Td (' + info + ') Tj ET\n';
    }
    var contentBytes = U8.ascii(content);
    var objs = [
      '<< /Type /Catalog /Pages 2 0 R >>',
      '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
      '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + n(Wp) + ' ' + n(Hp) + '] /BleedBox [' + n(bx) + ' ' + n(by) + ' ' + n(bx + iw) + ' ' + n(by + ih) + '] /TrimBox [' + trimBox.map(n).join(' ') + ']'
        + ' /Resources << /XObject << /Im1 5 0 R >> /Font << /F1 6 0 R >> >> /Contents 4 0 R >>',
      null, null,
      '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
      '<< /Producer (HO CREATIVE) /Title (' + P.number + ') >>'
    ];
    var parts = [], offsets = [], pos = 0;
    function push(u8) { parts.push(u8); pos += u8.length; }
    push(U8.ascii('%PDF-1.4\n%\xE2\xE3\xCF\xD3\n'));
    for (var i = 0; i < objs.length; i++) {
      offsets.push(pos);
      push(U8.ascii((i + 1) + ' 0 obj\n'));
      if (i === 3) { push(U8.ascii('<< /Length ' + contentBytes.length + ' >>\nstream\n')); push(contentBytes); push(U8.ascii('\nendstream')); }
      else if (i === 4) { push(U8.ascii('<< /Type /XObject /Subtype /Image /Width ' + c.width + ' /Height ' + c.height + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + jpeg.length + ' >>\nstream\n')); push(jpeg); push(U8.ascii('\nendstream')); }
      else { push(U8.latin1(objs[i])); }
      push(U8.ascii('\nendobj\n'));
    }
    var xref = pos, x = 'xref\n0 ' + (objs.length + 1) + '\n0000000000 65535 f \n' + offsets.map(function (o) { return String(o).padStart(10, '0') + ' 00000 n \n'; }).join('');
    push(U8.ascii(x + 'trailer\n<< /Size ' + (objs.length + 1) + ' /Root 1 0 R /Info 7 0 R >>\nstartxref\n' + xref + '\n%%EOF\n'));
    return new Blob(parts, { type: 'application/pdf' });
  }
  /** SVG en millimètres : textes et formes vectoriels, images intégrées (data URL). */
  async function svg(opts) {
    var r = region(opts.bleed), vpt = canvas.viewportTransform.slice(), bg = canvas.backgroundColor;
    var map = {};
    for (var i = 0; i < canvas.getObjects().length; i++) {
      var o = canvas.getObjects()[i];
      if (o.type === 'image') {
        var src = o.getSrc();
        if (src.indexOf('data:') !== 0 && !map[src]) { map[src] = await U8.blobToDataUrl(await (await fetch(src, { credentials: 'same-origin' })).blob()); }
      }
    }
    exporting = true;
    if (opts.transparent) { canvas.backgroundColor = null; }
    try {
      canvas.viewportTransform = [1, 0, 0, 1, 0, 0];
      var s = canvas.toSVG({ width: MM ? toUser(r.w) + 'mm' : r.w, height: MM ? toUser(r.h) + 'mm' : r.h, viewBox: { x: r.x, y: r.y, width: r.w, height: r.h } });
    } finally { canvas.setViewportTransform(vpt); canvas.backgroundColor = bg; exporting = false; canvas.requestRenderAll(); }
    Object.keys(map).forEach(function (src) { s = s.split(fabric.util.string.escapeXml(src)).join(map[src]); s = s.split(src).join(map[src]); });
    var fams = Array.from(new Set(canvas.getObjects().filter(function (o) { return o.type === 'textbox'; }).map(function (o) { return o.fontFamily; })));
    if (fams.length) {
      s = s.replace('<defs>', '<defs><style>@import url("https://fonts.googleapis.com/css2?' + fams.map(function (f) { return 'family=' + encodeURIComponent(f).replace(/%20/g, '+'); }).join('&amp;') + '&amp;display=swap");</style>');
    }
    return new Blob([s], { type: 'image/svg+xml' });
  }

  async function exportFile(f, opts) {
    await document.fonts.ready;
    var name = (P.number + '-' + P.title).replace(/[^\w\-]+/g, '_').slice(0, 60);
    if (f === 'svg') { return { blob: await svg(opts), name: name + '.svg' }; }
    var c = render(opts), dpi = MM ? opts.dpi : 72;
    if (f === 'png') { return { blob: await pngDpi(await A.toBlob(opts.transparent || opts.selection ? c : opaque(c), 'image/png'), dpi), name: name + '.png', w: c.width, h: c.height }; }
    if (f === 'jpg') { return { blob: await jpgDpi(await A.toBlob(opaque(c), 'image/jpeg', 0.95), dpi), name: name + '.jpg', w: c.width, h: c.height }; }
    if (f === 'tiff') { return { blob: await tiff(opts.transparent || opts.selection ? c : opaque(c), dpi), name: name + '.tif', w: c.width, h: c.height }; }
    return { blob: await pdf(c, opts), name: name + '.pdf', w: c.width, h: c.height };
  }

  /* ---------- Fenêtre d'export ---------- */
  function exportOpts() {
    return { dpi: +$('#exDpi').value, bleed: $('#exBleed').checked, marks: $('#exMarks').checked, transparent: $('#exTransparent').checked, selection: $('#exSelection').checked };
  }
  function exportInfo() {
    var o = exportOpts(), r = region(o.bleed), f = $('#exFmt').value;
    $('#exDpi').disabled = !MM || f === 'svg';
    $('#exMarks').disabled = f !== 'pdf' || !MM;
    $('#exTransparent').disabled = f === 'pdf' || f === 'jpg';
    var px = MM ? [Math.round(r.w * o.dpi / 25.4 / U), Math.round(r.h * o.dpi / 25.4 / U)] : [r.w, r.h];
    $('#exInfo').textContent = T('ed.export_info', { w: fmt(toUser(r.w)), h: fmt(toUser(r.h)), u: unitLabel, pw: px[0], ph: px[1] });
  }
  ['#exFmt', '#exDpi', '#exBleed', '#exMarks', '#exTransparent', '#exSelection'].forEach(function (s) { $(s).addEventListener('change', exportInfo); });
  $('#edExportModal').addEventListener('show.bs.modal', function () { $('#exDpi').value = String([72, 150, 200, 300, 400, 600].indexOf(P.dpi) >= 0 ? P.dpi : 300); if (!MM) { $('#exBleed').checked = false; } exportInfo(); });
  $('#edExportForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    var btn = $('#exGo'), bar = $('#exProgress');
    btn.disabled = true; bar.classList.remove('d-none'); bar.firstElementChild.style.width = '40%';
    try {
      var out = await exportFile($('#exFmt').value, exportOpts());
      bar.firstElementChild.style.width = '100%';
      A.download(out.blob, out.name);
      window.HOCLastExport = { name: out.name, size: out.blob.size, w: out.w || null, h: out.h || null, blob: out.blob };
      A.toast(T('ed.exported', { name: out.name }));
    } catch (err) { A.toast(err.message, 'danger'); }
    finally { btn.disabled = false; setTimeout(function () { bar.classList.add('d-none'); bar.firstElementChild.style.width = '0'; }, 800); }
  });

  /* ---------- Versions (aperçu filigrané pour le client) ---------- */
  function previewCanvas(maxSide, watermark) {
    var r = region(false), k = maxSide / Math.max(r.w, r.h);
    var c = render({ bleed: false, dpi: MM ? k * 25.4 * U : 72, scale: k });
    if (!watermark) { return c; }
    var x = c.getContext('2d'), s = Math.min(c.width, c.height);
    x.save(); x.translate(c.width / 2, c.height / 2); x.rotate(-Math.PI / 6);
    x.font = '700 ' + Math.round(s * 0.06) + 'px Montserrat, Arial, sans-serif'; x.textAlign = 'center'; x.fillStyle = 'rgba(15,15,15,0.16)';
    for (var yy = -c.height; yy < c.height; yy += s * 0.22) { for (var xx = -c.width; xx < c.width; xx += s * 0.9) { x.fillText(B.watermark || 'APERÇU', xx, yy); } }
    x.restore();
    return c;
  }
  var vForm = $('#edVersionForm');
  if (vForm) {
    vForm.addEventListener('submit', async function (e) {
      e.preventDefault();
      var btn = vForm.querySelector('button.btn-dark'); btn.disabled = true;
      try {
        if (!(await save(false))) { throw new Error(T('ed.save_first')); }
        var level = preflight();
        if (level === 'error' && !confirm(T('ed.version_with_errors'))) { return; }
        var fd = new FormData();
        fd.append('preview', await A.toBlob(opaque(previewCanvas(1600, true)), 'image/png'), 'apercu.png');
        fd.append('note', $('#vNote').value);
        var d = await A.api(A.link('projects/' + P.id + '/versions'), { body: fd });
        bootstrap.Modal.getInstance($('#edVersionModal')).hide();
        A.toast(T('ed.version_created', { v: d.version.no }));
        setTimeout(function () { location.href = P.url + '#versions'; }, 900);
      } catch (err) { A.toast(err.message, 'danger'); } finally { btn.disabled = false; }
    });
  }

  /* ---------- Modèle ---------- */
  var tForm = $('#edTemplateForm');
  if (tForm) {
    tForm.addEventListener('submit', async function (e) {
      e.preventDefault();
      var btn = tForm.querySelector('button.btn-dark'); btn.disabled = true;
      try {
        if (!RO && !(await save(false))) { throw new Error(T('ed.save_first')); }
        var fd = new FormData(tForm);
        fd.append('thumb', await A.toBlob(opaque(previewCanvas(480, false)), 'image/png'), 'modele.png');
        var d = await A.api(A.link('projects/' + P.id + '/template'), { body: fd });
        bootstrap.Modal.getInstance($('#edTemplateModal')).hide();
        A.toast(d.message);
      } catch (err) { A.toast(err.message, 'danger'); } finally { btn.disabled = false; }
    });
  }

  /* ---------- Transfert en production (fichier PDF à la taille réelle, avec fond perdu) ---------- */
  var prodBtn = $('#edToProduction');
  if (prodBtn) {
    prodBtn.addEventListener('click', async function () {
      var override = false, reason = '';
      if (!P.locked) {
        if (!B.can.override) { A.toast(T('ed.not_approved'), 'warning'); return; }
        reason = prompt(T('ed.override_prompt')) || '';
        if (reason.trim().length < 5) { return; }
        override = true;
      } else if (!confirm(T('ed.production_confirm'))) { return; }
      try {
        status(T('ed.exporting'));
        var out = await exportFile('pdf', { dpi: MM ? P.dpi : 72, bleed: true, marks: false });
        var fd = new FormData(); fd.append('file', out.blob, out.name);
        if (override) { fd.append('override', '1'); fd.append('reason', reason); }
        var d = await A.api(A.link('projects/' + P.id + '/production'), { body: fd });
        A.toast(d.message);
      } catch (err) { A.toast(err.message, 'danger'); } finally { status(null); }
    });
  }
  function status(t) { saveState.textContent = t || ''; }

  /* ---------- Mise en page de départ (depuis les outils IA) ---------- */
  function hexA(hex, a) { var n = parseInt((hex || '#000000').slice(1), 16); return 'rgba(' + (n >> 16 & 255) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')'; }
  async function applyStarter(s) {
    var pal = s.palette && s.palette.length ? s.palette : ['#0b0b0c', '#d4a017', '#ffffff'], tx = s.texts || {}, b = base();
    var ar = A.hasArabic((tx.headline || '') + (tx.name || '') + (tx.body || ''));
    var f1 = (s.fonts && s.fonts[0]) || (ar ? 'Cairo' : 'Montserrat'), f2 = (s.fonts && s.fonts[1]) || f1;
    await Promise.all([f1, f2].map(function (f) { return document.fonts.load('700 20px "' + f + '"').catch(function () {}); }));
    var pad = trim.w * 0.07, inner = trim.w - pad * 2;
    function T2(text, o) { if (!text) { return null; } var t = textObj(text, Object.assign({ width: inner, fontFamily: f2 }, o)); canvas.add(t); return t; }
    if (s.background && s.background.assetId) { await addImage({ id: s.background.assetId }, { fit: s.background.fit || 'cover', back: true }); }
    var layout = s.layout || (s.texts ? 'flyer' : null);
    if (layout === 'social' || layout === 'flyer') {
      var grad = new fabric.Rect({ left: 0, top: docH * 0.35, width: docW, height: docH * 0.65, selectable: true, hocRole: 'overlay',
        fill: new fabric.Gradient({ type: 'linear', coords: { x1: 0, y1: 0, x2: 0, y2: docH * 0.65 }, colorStops: [{ offset: 0, color: hexA(pal[0], 0) }, { offset: 1, color: hexA(pal[0], 0.88) }] }) });
      if (s.background) { canvas.add(grad); } else { canvas.setBackgroundColor(pal[0]); }
      var y = trim.y + trim.h - pad, items = [];
      if (tx.contact) { var c = T2(tx.contact, { fontSize: b * 0.028, fill: pal[2], textAlign: ar ? 'right' : 'left' }); c.set({ left: trim.x + pad, top: y - c.height }); y -= c.height + b * 0.03; items.push(c); }
      if (tx.cta) {
        var ct = textObj(tx.cta, { fontSize: b * 0.036, fontWeight: 800, fontFamily: f1, fill: pal[0], textAlign: 'center', width: Math.min(inner, b * 0.5) });
        var pill = new fabric.Rect({ width: ct.width + b * 0.06, height: ct.height + b * 0.03, rx: (ct.height + b * 0.03) / 2, ry: (ct.height + b * 0.03) / 2, fill: pal[1] });
        var cx = ar ? trim.x + trim.w - pad - pill.width : trim.x + pad;
        pill.set({ left: cx, top: y - pill.height }); ct.set({ left: cx + b * 0.03, top: y - pill.height + b * 0.015 });
        canvas.add(pill); canvas.add(ct); y -= pill.height + b * 0.035;
      }
      if (tx.body) { var bd = T2(tx.body, { fontSize: b * 0.036, fill: pal[2] }); bd.set({ left: trim.x + pad, top: y - bd.height }); y -= bd.height + b * 0.02; }
      if (tx.headline) { var hd = T2(tx.headline, { fontSize: b * 0.07, fontWeight: 800, fontFamily: f1, fill: pal[2] }); hd.set({ left: trim.x + pad, top: y - hd.height }); }
      if (s.logo && s.logo.assetId) { var lg = await addImage({ id: s.logo.assetId }, { size: 0.18, role: 'logo' }); if (lg) { lg.set({ left: ar ? trim.x + pad : trim.x + trim.w - pad - lg.getScaledWidth(), top: trim.y + pad }); } }
    } else if (layout === 'business_card') {
      canvas.setBackgroundColor('#ffffff');
      canvas.add(new fabric.Rect({ left: 0, top: 0, width: trim.x + trim.w * 0.035, height: docH, fill: pal[1] || pal[0] }));
      if (s.logo && s.logo.assetId) { var l2 = await addImage({ id: s.logo.assetId }, { size: 0.42, role: 'logo' }); if (l2) { l2.set({ left: trim.x + trim.w * 0.09, top: trim.y + (trim.h - l2.getScaledHeight()) / 2 }); } }
      var col = trim.x + trim.w * 0.55, w2 = trim.w * 0.4;
      var nm = textObj(tx.name || 'HO CREATIVE', { left: col, top: trim.y + trim.h * 0.22, width: w2, fontSize: b * 0.12, fontWeight: 800, fontFamily: f1, fill: pal[0] }); canvas.add(nm);
      if (tx.tagline) { canvas.add(textObj(tx.tagline, { left: col, top: nm.top + nm.height + b * 0.03, width: w2, fontSize: b * 0.065, fontFamily: f2, fill: '#52525b' })); }
      if (tx.contact) { canvas.add(textObj(tx.contact.split('  ·  ').join('\n'), { left: col, top: trim.y + trim.h * 0.66, width: w2, fontSize: b * 0.06, fontFamily: f2, fill: pal[0] })); }
    } else if (layout === 'letterhead') {
      canvas.setBackgroundColor('#ffffff');
      var top = trim.y + safe * U + b * 0.02;
      if (s.logo && s.logo.assetId) { var l3 = await addImage({ id: s.logo.assetId }, { size: 0.22, role: 'logo' }); if (l3) { l3.set({ left: trim.x + pad, top: top }); top += l3.getScaledHeight(); } }
      if (tx.name) { canvas.add(textObj(tx.name, { left: trim.x + trim.w * 0.45, top: trim.y + safe * U + b * 0.03, width: trim.w * 0.48, fontSize: b * 0.045, fontWeight: 800, fontFamily: f1, fill: pal[0], textAlign: 'right' })); }
      canvas.add(new fabric.Rect({ left: trim.x + pad, top: top + b * 0.03, width: inner, height: MM ? 6 : 3, fill: pal[1] || pal[0] }));
      if (tx.contact) { canvas.add(textObj(tx.contact, { left: trim.x + pad, top: trim.y + trim.h - safe * U - b * 0.06, width: inner, fontSize: b * 0.022, fontFamily: f2, fill: '#52525b', textAlign: 'center' })); }
    } else if (s.logo && s.logo.assetId) { await addImage({ id: s.logo.assetId }, { size: 0.4, role: 'logo' }); }
    canvas.discardActiveObject();
    canvas.getObjects().forEach(function (o) { o.setCoords(); });
    canvas.requestRenderAll();
  }

  /* Polices : le canevas ne déclenche pas le téléchargement des polices web ; on les charge explicitement. */
  function fontsOf(objs) {
    var set = {};
    objs.forEach(function (o) { if (o.type === 'textbox' || o.type === 'i-text' || o.type === 'text') { set[(o.fontStyle === 'italic' ? 'italic ' : '') + (o.fontWeight || 'normal') + ' 32px "' + o.fontFamily + '"'] = 1; } });
    return Object.keys(set);
  }
  async function loadFonts(objs) {
    if (!document.fonts) { return; }
    await Promise.all(fontsOf(objs).map(function (f) { return document.fonts.load(f).catch(function () {}); }));
    objs.forEach(function (o) { if (o.initDimensions) { o.initDimensions(); o.setCoords(); } });
    canvas.requestRenderAll();
  }
  function ensureFonts(objs) { loadFonts(objs).then(function () { preflight(); }); }

  /* ---------- Chargement ---------- */
  async function load() {
    loading = true;
    var scene = null;
    try { scene = P.scene ? JSON.parse(P.scene) : null; } catch (e) { scene = null; }
    if (scene && scene.objects) {
      scene.objects.forEach(absSrc);
      var dx = scene.hoc && scene.hoc.U === U ? (bleed - (scene.hoc.bleed || 0)) * U : 0;
      await new Promise(function (res) { canvas.loadFromJSON(scene, res); });
      if (dx) { canvas.getObjects().forEach(function (o) { o.left += dx; o.top += dx; o.setCoords(); }); }
      await loadFonts(canvas.getObjects());
    }
    var key = 'aiStarter:' + P.id, starter = null;
    try { starter = JSON.parse(sessionStorage.getItem(key) || 'null'); sessionStorage.removeItem(key); } catch (e) { starter = null; }
    loading = false;
    if (starter && !RO) {
      loading = true;
      try { await applyStarter(starter); } catch (e) { A.toast(e.message, 'danger'); }
      loading = false;
    }
    applyLocks();
    undo = [JSON.stringify(serialize())]; updateHistoryButtons();
    fit(); renderAssets(); refreshPanels(); preflight();
    if (starter && !RO) { markDirty(); save(true); }
  }
  load();
  window.HocEditor = { canvas: canvas, exportFile: exportFile, preflight: preflight, save: save, add: add, addImage: addImage, render: render, doc: { docW: docW, docH: docH, trim: trim, U: U } };
})();
