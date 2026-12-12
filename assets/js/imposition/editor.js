/* =====================================================================
   HO CREATIVE — Smart imposition : espace de travail
   Feuille à l'échelle (mm), imposition automatique (HocImpose), édition manuelle
   (déplacer, pivoter, verrouiller, dupliquer, retirer), recto / verso, repères,
   coûts, enregistrement contrôlé par le serveur, exports à taille réelle.
   ===================================================================== */
(function () {
  'use strict';
  var bootEl = document.getElementById('impBoot');
  if (!bootEl) { return; }
  var $ = function (id) { return document.getElementById(id); };
  var B = JSON.parse(bootEl.textContent), P = B.project, S = B.settings, can = B.can, urls = B.urls, I18N = B.i18n || {};
  var editable = can.manage && !S.locked;
  var I = window.HocImpose, X = window.HocImposeExport;
  // Messages du moteur dans la langue de l'utilisateur
  var ENGINE_MSG = {};
  Object.keys(I18N).forEach(function (k) { if (k.indexOf('imp.eng.') === 0) { ENGINE_MSG[k.slice(8)] = I18N[k]; } });
  I.setMessages(ENGINE_MSG);

  function T(k, r) {
    var s = I18N[k] || k;
    if (r) { Object.keys(r).forEach(function (x) { s = s.split('{' + x + '}').join(r[x]); }); }
    return s;
  }
  var NUMS = ['sheet_w_mm', 'sheet_h_mm', 'margin_top_mm', 'margin_bottom_mm', 'margin_left_mm', 'margin_right_mm', 'gutter_mm', 'bleed_mm', 'crop_offset_mm', 'crop_length_mm',
    'back_offset_x_mm', 'back_offset_y_mm', 'cut_offset_mm', 'paper_cost_per_sheet', 'print_cost_per_side', 'ink_cost_per_side', 'setup_cost', 'labor_cost',
    'finishing_cost_per_item', 'waste_percent', 'margin_percent'];
  var FLAGS = ['mark_crop', 'mark_bleed', 'mark_registration', 'mark_colorbar', 'mark_slug', 'mark_cut_guides', 'allow_rotation', 'exact_quantities', 'duplex'];
  NUMS.forEach(function (k) { P[k] = Number(P[k]) || 0; });
  FLAGS.forEach(function (k) { P[k] = Number(P[k]) ? 1 : 0; });
  P.sale_price = P.sale_price === null || P.sale_price === '' ? null : Number(P.sale_price);
  P.paper_id = P.paper_id ? Number(P.paper_id) : null;
  P.customer_id = P.customer_id ? Number(P.customer_id) : null;

  function normItem(it) {
    ['width_mm', 'height_mm', 'bleed_mm'].forEach(function (k) { it[k] = Number(it[k]) || 0; });
    ['id', 'quantity', 'allow_rotation', 'per_sheet_max', 'px_width', 'px_height', 'back_px_width', 'back_px_height', 'has_alpha', 'file_size', 'back_file_size', 'sort_order'].forEach(function (k) { it[k] = Number(it[k]) || 0; });
    it.spacing_mm = it.spacing_mm === null || it.spacing_mm === '' || it.spacing_mm === undefined ? null : Number(it.spacing_mm);
    it.bleed_mode = it.bleed_mode || 'file';
    it.shape = it.shape || 'rect';
    return it;
  }
  var items = B.items.map(normItem);
  var sheets = (B.sheets || []).map(normSheet);
  function normSheet(s) { return { runs: Math.max(1, Number(s.runs) || 1), positions: s.positions.map(function (p) { return { item_id: Number(p.item_id), x: Number(p.x), y: Number(p.y), r: Number(p.r) || 0, locked: !!p.locked }; }) }; }

  var nf = function (v, d) { return Number(v || 0).toLocaleString('fr-FR', { minimumFractionDigits: d, maximumFractionDigits: d }); };
  var nfa = function (v) { return Number(v || 0).toLocaleString('fr-FR', { maximumFractionDigits: 2 }); };
  var money = function (v) { return nf(v, 2) + ' ' + S.currency; };
  var r3 = function (v) { return Math.round(v * 1000) / 1000; };
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
  function itemById(id) { for (var i = 0; i < items.length; i++) { if (items[i].id === id) { return items[i]; } } return null; }
  function engineP() { return Object.assign({}, P, { timeBudgetMs: P.strategy === 'max' ? Math.max(300, S.timeBudget / 3) : 800 }); }

  /* ------------------------------------------------------------------
     État de l'éditeur
     ------------------------------------------------------------------ */
  var cur = 0, face = 'front', selection = new Set(), manual = false, dirty = false, saving = false, version = Number(P.version), activeItem = null;
  var viewOpts = { marks: true, bleed: true, cut: true, empty: true, images: true, guides: true };
  var undoStack = [], redoStack = [], rev = 0, marksCache = {}, lastValidation = null;
  var canvas = $('impCanvas'), stage = $('impStage'), ctx = canvas.getContext('2d');
  var view = { z: 1, ox: 0, oy: 0 }, frame = 0, drag = null, spaceDown = false, hover = -1;

  function snapshot() { return JSON.stringify({ items: items.map(function (it) { return { id: it.id, name: it.name, width_mm: it.width_mm, height_mm: it.height_mm, bleed_mm: it.bleed_mm, bleed_mode: it.bleed_mode, quantity: it.quantity, allow_rotation: it.allow_rotation, per_sheet_max: it.per_sheet_max, spacing_mm: it.spacing_mm, shape: it.shape, sort_order: it.sort_order }; }), sheets: sheets, cur: cur }); }
  function restore(json) {
    var d = JSON.parse(json), by = {};
    d.items.forEach(function (x) { by[x.id] = x; });
    items.forEach(function (it) { if (by[it.id]) { Object.assign(it, by[it.id]); } });
    sheets = d.sheets.map(normSheet).filter(function (s) { return s.positions.every(function (p) { return itemById(p.item_id); }); });
    cur = Math.min(d.cur, Math.max(0, sheets.length - 1));
    selection.clear(); changed();
  }
  function pushUndo() { undoStack.push(snapshot()); if (undoStack.length > 100) { undoStack.shift(); } redoStack = []; updateButtons(); }
  function undo() { if (!undoStack.length) { return; } redoStack.push(snapshot()); restore(undoStack.pop()); }
  function redo() { if (!redoStack.length) { return; } undoStack.push(snapshot()); restore(redoStack.pop()); }

  function sheet() { return sheets[cur] || null; }
  function geomOf(p) { return I.geom(itemById(p.item_id), P); }
  /** Pose affichée sur la face courante (verso = miroir selon le retournement). */
  function shown(p) { return face === 'back' ? Object.assign(I.backPos(p, geomOf(p), P), { locked: p.locked }) : p; }

  /* ------------------------------------------------------------------
     Images
     ------------------------------------------------------------------ */
  function fileUrl(it, opts) {
    var q = [];
    if (opts && opts.side === 'back') { q.push('side=back'); }
    if (opts && opts.kind) { q.push('kind=' + opts.kind); }
    if (opts && opts.download) { q.push('download=1'); }
    if (opts && opts.v) { q.push('v=' + encodeURIComponent(opts.v)); }
    var u = HOC.withId(urls.file, it.id);
    return q.length ? u + (u.indexOf('?') >= 0 ? '&' : '?') + q.join('&') : u;
  }
  function loadImages(it) {
    if (it.raster_path && !it._img && !it._loading) {
      it._loading = true;
      var img = new Image();
      img.onload = function () { it._img = img; it._loading = false; request(); };
      img.onerror = function () { it._broken = true; it._loading = false; renderList(); };
      img.src = fileUrl(it);
    }
    if (it.back_raster_path && (!it._bimg || it._bimgPath !== it.back_raster_path)) {
      var b = new Image(), path = it.back_raster_path;
      b.onload = function () { it._bimg = b; it._bimgPath = path; request(); };
      b.src = fileUrl(it, { side: 'back', v: path.slice(-12) });
    }
  }

  /** Cadres d'image d'une pose (repère feuille, mm) et rectangle de découpe de l'image. */
  function artOf(p, it, g, back) {
    var img = back ? it._bimg : it._img, mode = g.bleed > 0 ? it.bleed_mode : 'none', frames;
    if (mode === 'file') { frames = [I.imageFrame(p, g, 'bleed')]; }
    else if (mode === 'extend') { frames = [I.imageFrame(p, g, 'bleed'), I.imageFrame(p, g, 'trim')]; }
    else { frames = [I.imageFrame(p, g, 'trim')]; }
    var path = back ? it.back_raster_path : it.raster_path;
    return { key: path || ('it' + it.id + (back ? 'b' : '')), img: img || null, url: path ? fileUrl(it, back ? { side: 'back', v: path.slice(-12) } : null) : null,
      mime: path && /\.jpg$/.test(path) ? 'image/jpeg' : 'image/png', frames: frames, clip: mode === 'none' ? I.trimRect(p, g) : I.bleedRect(p, g) };
  }

  /** Traits de découpe d'une pose (polygones en mm sur la feuille). */
  function cutPolys(p) {
    var it = itemById(p.item_id), g = I.geom(it, P), off = P.cut_offset_mm, out = { kiss: [], die: [] };
    if (P.cut_mode === 'none') { return out; }
    var polys, fileBleed = it.shape === 'contour' && it.bleed_mode === 'file' && g.bleed > 0;
    if (fileBleed) {
      polys = HocGeometry.cutPaths(it, g.w + 2 * g.bleed, g.h + 2 * g.bleed, off).map(function (poly) { return poly.map(function (q) { return [q[0] - g.bleed, q[1] - g.bleed]; }); });
    } else {
      polys = HocGeometry.cutPaths(it, g.w, g.h, off);
    }
    polys = polys.map(function (poly) { return poly.map(function (q) { return I.toSheet(p, g, g.off + q[0], g.off + q[1]); }); });
    if (P.cut_mode === 'die') { out.die = polys; } else { out.kiss = polys; }
    if (P.cut_mode === 'kiss_die') {
      var e = g.pad, r = I.rectToSheet(p, g, g.off - e, g.off - e, g.w + 2 * e, g.h + 2 * e);
      out.die = [[[r.x, r.y], [r.x + r.w, r.y], [r.x + r.w, r.y + r.h], [r.x, r.y + r.h]]];
    }
    return out;
  }

  /* ------------------------------------------------------------------
     Canevas : vue, dessin
     ------------------------------------------------------------------ */
  function resize() {
    var r = stage.getBoundingClientRect(), dpr = window.devicePixelRatio || 1, bar = stage.querySelector('.imp-stagebar');
    var top = bar ? bar.offsetHeight : 0;
    canvas.style.top = top + 'px';
    canvas.style.height = Math.max(100, r.height - top) + 'px';
    canvas.width = Math.round(r.width * dpr); canvas.height = Math.round(Math.max(100, r.height - top) * dpr);
    request();
  }
  function request() { if (!frame) { frame = requestAnimationFrame(draw); } }
  function fit() {
    var w = canvas.clientWidth, h = canvas.clientHeight, pad = 36;
    view.z = Math.max(0.05, Math.min((w - 2 * pad) / P.sheet_w_mm, (h - 2 * pad) / P.sheet_h_mm));
    view.ox = (w - P.sheet_w_mm * view.z) / 2; view.oy = (h - P.sheet_h_mm * view.z) / 2;
    updateZoom(); request();
  }
  function zoomAt(f, sx, sy) {
    var z = Math.max(0.05, Math.min(80, view.z * f));
    view.ox = sx - (sx - view.ox) * z / view.z; view.oy = sy - (sy - view.oy) * z / view.z; view.z = z;
    updateZoom(); request();
  }
  function updateZoom() {
    var base = Math.min((canvas.clientWidth - 72) / P.sheet_w_mm, (canvas.clientHeight - 72) / P.sheet_h_mm);
    var z = $('impZoom'); if (z) { z.textContent = Math.round(view.z / base * 100) + ' %'; }
  }
  function toWorld(e) { var r = canvas.getBoundingClientRect(); var sx = e.clientX - r.left, sy = e.clientY - r.top; return { sx: sx, sy: sy, x: (sx - view.ox) / view.z, y: (sy - view.oy) / view.z }; }
  function dark() { return document.documentElement.getAttribute('data-bs-theme') === 'dark'; }
  var hatch = null;
  function hatchPattern() {
    if (hatch) { return hatch; }
    var c = document.createElement('canvas'); c.width = c.height = 8;
    var x = c.getContext('2d'); x.strokeStyle = 'rgba(239,68,68,.28)'; x.lineWidth = 1;
    x.beginPath(); x.moveTo(0, 8); x.lineTo(8, 0); x.stroke();
    hatch = ctx.createPattern(c, 'repeat'); return hatch;
  }

  function marksFor(si, f) {
    var key = si + f + rev;
    if (marksCache.key === key) { return marksCache.m; }
    var s = sheets[si], ps = s ? (f === 'back' ? s.positions.map(function (p) { return I.backPos(p, geomOf(p), P); }) : s.positions) : [];
    var m = I.marks(P, items, ps, { text: slugText(si, f) });
    marksCache = { key: key, m: m };
    return m;
  }
  function slugText(si, f) {
    var s = sheets[si];
    return P.number + ' · ' + P.name + ' · ' + T('imp.sheet_n', { n: si + 1, total: sheets.length }) + (Number(P.duplex) ? ' · ' + T(f === 'back' ? 'imp.back' : 'imp.front') : '')
      + ' · ×' + (s ? s.runs : 0) + ' · ' + nfa(P.sheet_w_mm) + '×' + nfa(P.sheet_h_mm) + ' mm · ' + new Date().toLocaleDateString('fr-FR');
  }

  function draw() {
    frame = 0;
    var dpr = window.devicePixelRatio || 1, W = canvas.width / dpr, H = canvas.height / dpr, z = view.z;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, W, H);
    var sw = P.sheet_w_mm, sh = P.sheet_h_mm, A = I.area(P), s = sheet(), back = face === 'back';
    ctx.setTransform(dpr * z, 0, 0, dpr * z, dpr * view.ox, dpr * view.oy);
    // Feuille
    ctx.save(); ctx.shadowColor = 'rgba(0,0,0,.25)'; ctx.shadowBlur = 14 / z * 1; ctx.shadowOffsetY = 2 / z;
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, sw, sh); ctx.restore();
    if (viewOpts.empty) { ctx.fillStyle = hatchPattern(); ctx.save(); ctx.scale(1 / z, 1 / z); ctx.fillRect(A.x0 * z, A.y0 * z, (A.x1 - A.x0) * z, (A.y1 - A.y0) * z); ctx.restore(); }
    ctx.strokeStyle = 'rgba(59,130,246,.7)'; ctx.lineWidth = 1 / z; ctx.setLineDash([4 / z, 3 / z]);
    ctx.strokeRect(A.x0, A.y0, A.x1 - A.x0, A.y1 - A.y0); ctx.setLineDash([]);
    if (!s) { drawEmpty(); return; }
    var invalid = lastValidation ? lastValidation.bad : {};
    s.positions.forEach(function (p0, idx) {
      var it = itemById(p0.item_id); if (!it) { return; }
      var g = I.geom(it, P), p = shown(p0), fr = I.footRect(p, g), t = I.trimRect(p, g), bl = I.bleedRect(p, g);
      // Masque l'arrière-plan hachuré sous l'encombrement
      ctx.fillStyle = '#fff'; ctx.fillRect(fr.x, fr.y, fr.w, fr.h);
      if (viewOpts.bleed && g.bleed > 0) { ctx.fillStyle = 'rgba(236,72,153,.16)'; ctx.fillRect(bl.x, bl.y, bl.w, bl.h); }
      var img = back ? it._bimg : it._img;
      if (viewOpts.images && img) {
        var a = artOf(p, it, g, back);
        ctx.save(); ctx.beginPath(); ctx.rect(a.clip.x, a.clip.y, a.clip.w, a.clip.h); ctx.clip();
        a.frames.forEach(function (f) { ctx.save(); ctx.transform(f.p1[0] - f.p0[0], f.p1[1] - f.p0[1], f.p3[0] - f.p0[0], f.p3[1] - f.p0[1], f.p0[0], f.p0[1]); ctx.drawImage(img, 0, 0, 1, 1); ctx.restore(); });
        ctx.restore();
      } else {
        ctx.fillStyle = back ? 'rgba(148,163,184,.25)' : 'rgba(148,163,184,.35)'; ctx.fillRect(t.x, t.y, t.w, t.h);
        if (z * Math.min(t.w, t.h) > 26) {
          ctx.save(); ctx.fillStyle = '#475569'; ctx.font = '600 ' + (11 / z) + 'px system-ui, sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
          ctx.fillText(back && it.raster_path && !it.back_raster_path ? T('imp.no_back') : it.name, t.x + t.w / 2, t.y + t.h / 2, t.w - 4 / z);
          ctx.restore();
        }
      }
      // Format fini / découpe
      if (viewOpts.cut) {
        ctx.lineWidth = 1 / z;
        if (P.cut_mode !== 'none' && !back) {
          var cp = cutPolys(p0);
          [['kiss', '#d946ef'], ['die', '#0ea5e9']].forEach(function (kd) {
            ctx.strokeStyle = kd[1];
            cp[kd[0]].forEach(function (poly) { ctx.beginPath(); poly.forEach(function (q, i) { if (i) { ctx.lineTo(q[0], q[1]); } else { ctx.moveTo(q[0], q[1]); } }); ctx.closePath(); ctx.stroke(); });
          });
        } else {
          ctx.strokeStyle = 'rgba(15,23,42,.55)'; ctx.setLineDash([3 / z, 2 / z]); ctx.strokeRect(t.x, t.y, t.w, t.h); ctx.setLineDash([]);
        }
      }
      // Indicateur d'orientation : petit triangle sur le haut du visuel
      var tip = I.toSheet(p, g, g.off + g.w / 2, g.off + Math.min(g.h * 0.06, 4)), l1 = I.toSheet(p, g, g.off + g.w / 2 - Math.min(g.w * 0.05, 3), g.off + Math.min(g.h * 0.06, 4) + Math.min(g.h * 0.07, 3.5)),
        l2 = I.toSheet(p, g, g.off + g.w / 2 + Math.min(g.w * 0.05, 3), g.off + Math.min(g.h * 0.06, 4) + Math.min(g.h * 0.07, 3.5));
      if (z * Math.min(g.w, g.h) > 30) {
        ctx.fillStyle = p.r ? 'rgba(234,88,12,.85)' : 'rgba(15,23,42,.45)';
        ctx.beginPath(); ctx.moveTo(tip[0], tip[1]); ctx.lineTo(l1[0], l1[1]); ctx.lineTo(l2[0], l2[1]); ctx.closePath(); ctx.fill();
      }
      if (p0.locked && z * Math.min(fr.w, fr.h) > 18) {
        ctx.save(); ctx.font = (12 / z) + 'px system-ui, sans-serif'; ctx.textBaseline = 'top'; ctx.fillText('🔒', fr.x + 1.5 / z, fr.y + 1.5 / z); ctx.restore();
      }
      var sel = selection.has(idx);
      if (sel || hover === idx || invalid[idx]) {
        ctx.lineWidth = (sel ? 2.2 : 1.4) / z;
        ctx.strokeStyle = invalid[idx] ? '#ef4444' : (sel ? '#ff6a00' : 'rgba(255,106,0,.6)');
        ctx.strokeRect(fr.x, fr.y, fr.w, fr.h);
      }
    });
    // Guides d'alignement verso : formats finis du recto vus au travers
    if (back && viewOpts.guides) {
      ctx.strokeStyle = 'rgba(6,182,212,.9)'; ctx.lineWidth = 1 / z; ctx.setLineDash([2 / z, 2 / z]);
      s.positions.forEach(function (p0) {
        var g = geomOf(p0), t = I.trimRect(p0, g), c1 = I.backToFront(t.x, t.y, P), c2 = I.backToFront(t.x + t.w, t.y + t.h, P);
        ctx.strokeRect(Math.min(c1[0], c2[0]), Math.min(c1[1], c2[1]), Math.abs(c2[0] - c1[0]), Math.abs(c2[1] - c1[1]));
      });
      ctx.setLineDash([]);
    }
    if (viewOpts.marks) { X.drawMarks(ctx, marksFor(cur, face), dark() ? '#111' : '#111'); }
    // Cadre de sélection
    if (drag && drag.box) {
      var b = drag.box; ctx.fillStyle = 'rgba(255,106,0,.08)'; ctx.strokeStyle = '#ff6a00'; ctx.lineWidth = 1 / z;
      ctx.fillRect(b.x, b.y, b.w, b.h); ctx.strokeRect(b.x, b.y, b.w, b.h);
    }
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    // Dimensions de la feuille
    ctx.fillStyle = dark() ? '#a1a1aa' : '#52525b'; ctx.font = '11px system-ui, sans-serif'; ctx.textAlign = 'center';
    ctx.fillText(nfa(sw) + ' mm', view.ox + sw * z / 2, view.oy - 8);
    ctx.save(); ctx.translate(view.ox - 10, view.oy + sh * z / 2); ctx.rotate(-Math.PI / 2); ctx.fillText(nfa(sh) + ' mm', 0, 0); ctx.restore();
    ctx.textAlign = 'start';
  }
  function drawEmpty() {
    var dpr = window.devicePixelRatio || 1;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.fillStyle = '#71717a'; ctx.font = '600 14px system-ui, sans-serif'; ctx.textAlign = 'center';
    ctx.fillText(items.length ? T('imp.empty_auto') : T('imp.empty_upload'), view.ox + P.sheet_w_mm * view.z / 2, view.oy + P.sheet_h_mm * view.z / 2);
    ctx.textAlign = 'start';
  }

  /* ------------------------------------------------------------------
     Interaction (sélection, déplacement manuel, vue)
     ------------------------------------------------------------------ */
  function hit(x, y) {
    var s = sheet(); if (!s) { return -1; }
    for (var i = s.positions.length - 1; i >= 0; i--) {
      var p = shown(s.positions[i]), r = I.footRect(p, geomOf(s.positions[i]));
      if (x >= r.x && x <= r.x + r.w && y >= r.y && y <= r.y + r.h) { return i; }
    }
    return -1;
  }
  canvas.addEventListener('pointerdown', function (e) {
    canvas.focus();
    var w = toWorld(e), idx = hit(w.x, w.y);
    canvas.setPointerCapture(e.pointerId);
    if (e.button === 1 || e.button === 2 || spaceDown || (idx < 0 && !manual)) { drag = { pan: true, sx: w.sx, sy: w.sy, ox: view.ox, oy: view.oy }; stage.classList.add('is-panning'); return; }
    if (idx >= 0) {
      if (e.shiftKey || e.ctrlKey || e.metaKey) { if (selection.has(idx)) { selection.delete(idx); } else { selection.add(idx); } }
      else if (!selection.has(idx)) { selection.clear(); selection.add(idx); }
      activeItem = itemById(sheet().positions[idx].item_id);
      renderList(); renderItemProps(); renderSel(); updateButtons(); request();
      if (manual && face === 'front' && editable) {
        var start = {};
        selection.forEach(function (i) { var p = sheet().positions[i]; if (!p.locked) { start[i] = { x: p.x, y: p.y }; } });
        if (Object.keys(start).length) { drag = { move: true, x: w.x, y: w.y, start: start, moved: false, undo: snapshot() }; }
        else { toast(T('imp.locked_pos'), 'info'); }
      }
      return;
    }
    if (!(e.shiftKey || e.ctrlKey)) { selection.clear(); }
    drag = { box: { x: w.x, y: w.y, w: 0, h: 0 }, x0: w.x, y0: w.y };
    renderSel(); updateButtons(); request();
  });
  canvas.addEventListener('pointermove', function (e) {
    var w = toWorld(e);
    if (!drag) {
      var h = hit(w.x, w.y);
      if (h !== hover) { hover = h; request(); renderSel(); }
      canvas.style.cursor = h >= 0 ? (manual && face === 'front' && editable ? 'move' : 'pointer') : (manual ? 'crosshair' : 'grab');
      return;
    }
    if (drag.pan) { view.ox = drag.ox + w.sx - drag.sx; view.oy = drag.oy + w.sy - drag.sy; request(); return; }
    if (drag.box) {
      drag.box = { x: Math.min(drag.x0, w.x), y: Math.min(drag.y0, w.y), w: Math.abs(w.x - drag.x0), h: Math.abs(w.y - drag.y0) };
      request(); return;
    }
    if (drag.move) {
      var step = e.altKey ? 0.01 : 0.5, dx = Math.round((w.x - drag.x) / step) * step, dy = Math.round((w.y - drag.y) / step) * step;
      Object.keys(drag.start).forEach(function (i) { var p = sheet().positions[i]; p.x = r3(drag.start[i].x + dx); p.y = r3(drag.start[i].y + dy); });
      drag.moved = dx !== 0 || dy !== 0;
      rev++; renderSel(); request();
    }
  });
  function endDrag() {
    if (!drag) { return; }
    var d = drag; drag = null; stage.classList.remove('is-panning');
    if (d.box) {
      var b = d.box, s = sheet();
      if (s && b.w > 0.5 && b.h > 0.5) {
        s.positions.forEach(function (p0, i) {
          var r = I.footRect(shown(p0), geomOf(p0));
          if (r.x < b.x + b.w && r.x + r.w > b.x && r.y < b.y + b.h && r.y + r.h > b.y) { selection.add(i); }
        });
      }
      renderSel(); updateButtons(); request(); return;
    }
    if (d.move && d.moved) {
      var bad = moveProblem(Object.keys(d.start).map(Number));
      if (bad) {
        Object.keys(d.start).forEach(function (i) { var p = sheet().positions[i]; p.x = d.start[i].x; p.y = d.start[i].y; });
        toast(bad, 'warning'); rev++; request(); renderSel();
      } else {
        undoStack.push(d.undo); redoStack = []; changed();
      }
    }
  }
  canvas.addEventListener('pointerup', endDrag);
  canvas.addEventListener('pointercancel', endDrag);
  canvas.addEventListener('pointerleave', function () { if (!drag && hover !== -1) { hover = -1; request(); renderSel(); } });
  canvas.addEventListener('contextmenu', function (e) { e.preventDefault(); });
  canvas.addEventListener('wheel', function (e) {
    e.preventDefault();
    var w = toWorld(e);
    if (e.ctrlKey || e.metaKey || !e.shiftKey) { zoomAt(Math.exp(-e.deltaY * 0.0015), w.sx, w.sy); }
    else { view.ox -= e.deltaY; request(); }
  }, { passive: false });

  /** Contrôle d'un déplacement : zone imprimable, chevauchement (gouttière : simple alerte). */
  function moveProblem(idxs) {
    var s = sheet(), A = I.area(P), set = {};
    idxs.forEach(function (i) { set[i] = 1; });
    for (var k = 0; k < idxs.length; k++) {
      var p = s.positions[idxs[k]], r = I.footRect(p, geomOf(p));
      if (r.x < A.x0 - 0.01 || r.y < A.y0 - 0.01 || r.x + r.w > A.x1 + 0.01 || r.y + r.h > A.y1 + 0.01) { return T('imp.err.move_outside'); }
      for (var j = 0; j < s.positions.length; j++) {
        if (j === idxs[k] || (set[j] && j < idxs[k])) { continue; }
        var q = s.positions[j], o = I.footRect(q, geomOf(q));
        if (r.x < o.x + o.w - 0.01 && r.x + r.w > o.x + 0.01 && r.y < o.y + o.h - 0.01 && r.y + r.h > o.y + 0.01) { return T('imp.err.move_overlap'); }
      }
    }
    return null;
  }

  /* ------------------------------------------------------------------
     Actions de pose
     ------------------------------------------------------------------ */
  function selected() { var s = sheet(); return s ? Array.from(selection).filter(function (i) { return s.positions[i]; }) : []; }
  function requireFront() { if (face !== 'front') { toast(T('imp.edit_front'), 'info'); return false; } return editable; }

  function rotateSelected(deg) {
    if (!requireFront()) { return; }
    var list = selected(); if (!list.length) { return; }
    var before = snapshot(), s = sheet(), old = {}, skipped = 0;
    list.forEach(function (i) {
      var p = s.positions[i], it = itemById(p.item_id), g = I.geom(it, P);
      if (p.locked) { skipped++; return; }
      if (deg % 180 && !I.rotAllowed(it, P)) { skipped++; return; }
      old[i] = { x: p.x, y: p.y, r: p.r };
      var r0 = I.footRect(p, g), cx = r0.x + r0.w / 2, cy = r0.y + r0.h / 2;
      p.r = (p.r + deg) % 360;
      var r1 = I.footRect(p, g), A = I.area(P);
      // Pivot autour du centre, ramené dans la zone imprimable si besoin
      p.x = r3(Math.min(Math.max(cx - r1.w / 2, A.x0), A.x1 - r1.w));
      p.y = r3(Math.min(Math.max(cy - r1.h / 2, A.y0), A.y1 - r1.h));
    });
    var moved = Object.keys(old).map(Number);
    var bad = moved.length ? moveProblem(moved) : null;
    if (bad) { moved.forEach(function (i) { Object.assign(s.positions[i], old[i]); }); toast(bad, 'warning'); request(); return; }
    if (skipped) { toast(T('imp.rotate_skipped', { n: skipped }), 'info'); }
    if (moved.length) { undoStack.push(before); redoStack = []; changed(); }
  }
  function lockSelected() {
    if (!requireFront()) { return; }
    var list = selected(); if (!list.length) { return; }
    pushUndo();
    var s = sheet(), allLocked = list.every(function (i) { return s.positions[i].locked; });
    list.forEach(function (i) { s.positions[i].locked = !allLocked; });
    changed();
    toast(T(allLocked ? 'imp.unlocked' : 'imp.locked', { n: list.length }), 'info');
  }
  function deleteSelected() {
    if (!requireFront()) { return; }
    var s = sheet(), all = selected(), list = all.filter(function (i) { return !s.positions[i].locked; });
    if (all.length > list.length) { toast(T('imp.locked_pos'), 'info'); }
    if (!list.length) { return; }
    pushUndo();
    s.positions = s.positions.filter(function (p, i) { return list.indexOf(i) < 0; });
    selection.clear();
    if (!s.positions.length) { sheets.splice(cur, 1); cur = Math.max(0, cur - 1); }
    changed();
  }
  /** Ajoute n poses d'un visuel dans les vides de la feuille courante. */
  function insertOn(it, n, select) {
    var s = sheet();
    if (!s) { sheets.push({ runs: 1, positions: [] }); cur = sheets.length - 1; s = sheet(); }
    var A = I.area(P), g = I.geom(it, P), fixed = s.positions.map(function (p) { return I.footRect(p, geomOf(p)); });
    if (it.per_sheet_max > 0) { n = Math.min(n, it.per_sheet_max - s.positions.filter(function (p) { return p.item_id === it.id; }).length); }
    if (n <= 0) { return 0; }
    var res = HocNesting.insert(fixed, [{ id: it.id, w: g.fw, h: g.fh, qty: n, rotate: I.rotAllowed(it, P) }],
      { width: A.x1 - A.x0, spacing: P.gutter_mm, maxLength: A.y1 - A.y0, marginLeft: A.x0, marginTop: A.y0, rotate: I.rotAllowed(it, P), strategy: 'balanced' });
    var start = s.positions.length;
    res.placements.forEach(function (p) { s.positions.push({ item_id: it.id, x: r3(p.x), y: r3(p.y), r: p.r, locked: false }); });
    if (select) { selection.clear(); for (var i = start; i < s.positions.length; i++) { selection.add(i); } }
    return res.placements.length;
  }
  function duplicateSelected() {
    if (!requireFront()) { return; }
    var list = selected(); if (!list.length) { return; }
    var before = snapshot(), s = sheet(), added = 0, newSel = [];
    list.map(function (i) { return s.positions[i].item_id; }).forEach(function (id) {
      var start = s.positions.length, n = insertOn(itemById(id), 1, false);
      added += n; for (var k = start; k < s.positions.length; k++) { newSel.push(k); }
    });
    if (!added) { toast(T('imp.no_room'), 'warning'); return; }
    undoStack.push(before); redoStack = [];
    selection = new Set(newSel); changed();
  }
  function nudge(dx, dy) {
    if (!requireFront()) { return; }
    var s = sheet(), list = selected().filter(function (i) { return !s.positions[i].locked; });
    if (!list.length) { return; }
    var before = snapshot();
    list.forEach(function (i) { s.positions[i].x = r3(s.positions[i].x + dx); s.positions[i].y = r3(s.positions[i].y + dy); });
    var bad = moveProblem(list);
    if (bad) { restore(before); toast(bad, 'warning'); return; }
    undoStack.push(before); redoStack = []; changed();
  }

  document.addEventListener('keydown', function (e) {
    if (e.target.closest('input, select, textarea, [contenteditable]') || !document.querySelector('.imp-app')) { return; }
    if (document.querySelector('.modal.show')) { return; }
    var k = e.key, mod = e.ctrlKey || e.metaKey;
    if (k === ' ') { spaceDown = true; canvas.style.cursor = 'grab'; e.preventDefault(); return; }
    if (mod && k.toLowerCase() === 's') { e.preventDefault(); save(); return; }
    if (mod && k.toLowerCase() === 'z') { e.preventDefault(); if (e.shiftKey) { redo(); } else { undo(); } return; }
    if (mod && k.toLowerCase() === 'y') { e.preventDefault(); redo(); return; }
    if (mod && k.toLowerCase() === 'a') { e.preventDefault(); var s = sheet(); selection.clear(); if (s) { s.positions.forEach(function (p, i) { selection.add(i); }); } renderSel(); updateButtons(); request(); return; }
    if (mod && k.toLowerCase() === 'd') { e.preventDefault(); duplicateSelected(); return; }
    if (k === 'Delete' || k === 'Backspace') { e.preventDefault(); deleteSelected(); return; }
    if (k === 'r' || k === 'R') { rotateSelected(e.shiftKey ? 180 : 90); return; }
    if (k === 'l' || k === 'L') { lockSelected(); return; }
    if (k === 'm' || k === 'M') { toggleManual(); return; }
    if (k === '+' || k === '=') { zoomAt(1.25, canvas.clientWidth / 2, canvas.clientHeight / 2); return; }
    if (k === '-') { zoomAt(0.8, canvas.clientWidth / 2, canvas.clientHeight / 2); return; }
    if (k === '0') { fit(); return; }
    if (k === 'Escape') { selection.clear(); renderSel(); updateButtons(); request(); return; }
    var st = e.shiftKey ? 5 : 0.5;
    if (k === 'ArrowLeft') { e.preventDefault(); nudge(-st, 0); } else if (k === 'ArrowRight') { e.preventDefault(); nudge(st, 0); }
    else if (k === 'ArrowUp') { e.preventDefault(); nudge(0, -st); } else if (k === 'ArrowDown') { e.preventDefault(); nudge(0, st); }
  });
  document.addEventListener('keyup', function (e) { if (e.key === ' ') { spaceDown = false; canvas.style.cursor = ''; } });

  function toggleManual() {
    if (!editable) { return; }
    manual = !manual;
    var b = $('impManual'); if (b) { b.classList.toggle('active', manual); b.setAttribute('aria-pressed', manual ? 'true' : 'false'); }
    stage.classList.toggle('is-manual', manual);
    toast(T(manual ? 'imp.manual_on' : 'imp.manual_off'), 'info');
  }

  /* ------------------------------------------------------------------
     Imposition automatique (worker si possible)
     ------------------------------------------------------------------ */
  var planning = false;
  function engineItems() {
    return items.map(function (it) {
      return { id: it.id, name: it.name, width_mm: it.width_mm, height_mm: it.height_mm, bleed_mm: it.bleed_mm, quantity: it.quantity, allow_rotation: it.allow_rotation, per_sheet_max: it.per_sheet_max, spacing_mm: it.spacing_mm };
    });
  }
  function planAsync(fixed) {
    var payload = { P: engineP(), items: engineItems(), fixed: fixed || [], msg: ENGINE_MSG };
    return new Promise(function (resolve) {
      var w;
      try { w = new Worker(urls.worker); } catch (e) { w = null; }
      if (!w) { setTimeout(function () { resolve(I.plan(payload.P, payload.items, payload.fixed)); }, 20); return; }
      var done = false;
      w.onmessage = function (ev) { done = true; w.terminate(); resolve(ev.data.ok ? ev.data.result : I.plan(payload.P, payload.items, payload.fixed)); };
      w.onerror = function (ev) { if (ev && ev.preventDefault) { ev.preventDefault(); } if (!done) { w.terminate(); resolve(I.plan(payload.P, payload.items, payload.fixed)); } };
      w.postMessage(JSON.parse(JSON.stringify(payload)));
    });
  }
  /**
   * mode 'auto' : nouvelle imposition, poses verrouillées conservées ;
   * 'recalc' : montages actuels conservés, quantités manquantes ajoutées ;
   * 'reset' : tout est recalculé (verrous ignorés).
   */
  function impose(mode, silent) {
    if (!editable || planning) { return Promise.resolve(); }
    if (!items.some(function (it) { return it.quantity > 0; })) { if (!silent) { toast(T('imp.nothing'), 'warning'); } return Promise.resolve(); }
    var fixed = [];
    if (mode === 'recalc') { fixed = sheets.map(function (s) { return { runs: s.runs, positions: s.positions.slice() }; }); }
    else if (mode === 'auto') {
      fixed = sheets.map(function (s) { return { runs: s.runs, positions: s.positions.filter(function (p) { return p.locked; }) }; }).filter(function (s) { return s.positions.length; });
    }
    planning = true; busy(true, T('imp.busy_plan'));
    var t0 = Date.now(), before = snapshot();
    return planAsync(fixed).then(function (res) {
      undoStack.push(before); redoStack = [];
      sheets = res.sheets.map(normSheet);
      cur = Math.min(cur, Math.max(0, sheets.length - 1)); selection.clear();
      changed();
      var st = I.stats(P, items, sheets);
      if (res.errors && res.errors.length) { toast(res.errors.join(' '), 'danger'); }
      if (!silent) { toast(T('imp.planned', { sheets: st.sheets_net, layouts: st.layouts, util: nf(st.utilization, 1), method: res.method || '—', s: nf((Date.now() - t0) / 1000, 1) }), 'success'); }
    }).catch(function (err) { toast(err.message || String(err), 'danger'); }).finally(function () { planning = false; busy(false); });
  }

  /* ------------------------------------------------------------------
     Rendu des panneaux
     ------------------------------------------------------------------ */
  function changed(noDirty) {
    rev++;
    if (!noDirty) { setDirty(true); }
    lastValidation = computeValidation();
    renderTabs(); renderList(); renderItemProps(); renderStats(); renderSel(); renderWarnings(); renderDuplex(); updateButtons(); request();
  }
  function setDirty(v) {
    dirty = v;
    var s = $('impSaveState');
    if (s) { s.innerHTML = v ? '<span class="text-warning-emphasis"><i class="bi bi-circle-fill" style="font-size:.5rem"></i> ' + esc(T('imp.unsaved')) + '</span>' : '<span class="text-success"><i class="bi bi-check2"></i> ' + esc(T('imp.saved')) + '</span>'; }
  }
  function computeValidation() {
    var v = I.validate(P, engineItems(), sheets), bad = {}, s = sheet();
    if (s) {
      var A = I.area(P);
      s.positions.forEach(function (p, i) {
        var r = I.footRect(p, geomOf(p));
        if (r.x < A.x0 - 0.01 || r.y < A.y0 - 0.01 || r.x + r.w > A.x1 + 0.01 || r.y + r.h > A.y1 + 0.01) { bad[i] = 1; }
        for (var j = i + 1; j < s.positions.length; j++) {
          var o = I.footRect(s.positions[j], geomOf(s.positions[j]));
          if (r.x < o.x + o.w - 0.01 && r.x + r.w > o.x + 0.01 && r.y < o.y + o.h - 0.01 && r.y + r.h > o.y + 0.01) { bad[i] = bad[j] = 1; }
        }
      });
    }
    v.bad = bad;
    return v;
  }
  function renderTabs() {
    var box = $('impTabs'); if (!box) { return; }
    var st = I.stats(P, items, sheets);
    box.innerHTML = sheets.map(function (s, i) {
      return '<button type="button" role="tab" class="imp-tab' + (i === cur ? ' is-active' : '') + '" data-sheet="' + i + '" aria-selected="' + (i === cur) + '">'
        + '<strong>' + (i + 1) + '</strong> <span>×' + s.runs + '</span><small>' + s.positions.length + ' · ' + nf(st.per_sheet[i] ? st.per_sheet[i].utilization : 0, 0) + ' %</small></button>';
    }).join('') + (editable ? '<button type="button" class="imp-tab imp-tab-add" data-act="add-sheet" title="' + esc(T('imp.add_sheet')) + '"><i class="bi bi-plus-lg"></i></button>' : '')
      + (sheet() ? '<span class="imp-runs"><label for="impRuns">' + esc(T('imp.runs')) + '</label><input type="number" id="impRuns" min="1" max="1000000" step="1" value="' + sheet().runs + '"' + (editable ? '' : ' disabled') + '>'
        + (editable ? '<button type="button" class="btn btn-sm btn-link text-danger p-0" data-act="del-sheet" title="' + esc(T('imp.del_sheet')) + '"><i class="bi bi-trash"></i></button>' : '') + '</span>' : '');
    var faces = $('impFaces'); if (faces) { faces.classList.toggle('d-none', !Number(P.duplex)); }
    if (!Number(P.duplex) && face === 'back') { setFace('front'); }
  }
  function setFace(f) {
    face = f;
    document.querySelectorAll('#impFaces [data-face]').forEach(function (b) { b.classList.toggle('active', b.dataset.face === f); });
    request(); renderSel();
  }
  function dpiOf(it, back) {
    var px = back ? it.back_px_width : it.px_width, w = it.bleed_mode === 'file' && it.bleed_mm > 0 ? it.width_mm + 2 * it.bleed_mm : it.width_mm;
    return px && w ? px / (w / 25.4) : 0;
  }
  function placedCount() {
    var c = {};
    sheets.forEach(function (s) { s.positions.forEach(function (p) { c[p.item_id] = (c[p.item_id] || 0) + s.runs; }); });
    return c;
  }
  function renderList() {
    var box = $('impItems'); if (!box) { return; }
    $('impItemCount').textContent = items.length;
    if (!items.length) {
      box.innerHTML = '<div class="text-center text-body-secondary small py-4"><i class="bi bi-images fs-3 d-block mb-1"></i>' + esc(T('imp.no_designs')) + '</div>';
      return;
    }
    var c = placedCount(), sel = {}, s = sheet();
    if (s) { selection.forEach(function (i) { if (s.positions[i]) { sel[s.positions[i].item_id] = 1; } }); }
    box.innerHTML = items.map(function (it, idx) {
      var placed = c[it.id] || 0, miss = it.quantity - placed, d = dpiOf(it), low = it.raster_path && d && d < S.minDpi;
      return '<div class="nest-item' + (sel[it.id] || activeItem === it ? ' is-active' : '') + '" data-item="' + it.id + '">'
        + '<div class="nest-thumb">' + (it.raster_path ? '<img src="' + esc(fileUrl(it)) + '" alt="" loading="lazy">' : '<i class="bi bi-bounding-box"></i>') + '</div>'
        + '<div class="flex-grow-1 min-w-0"><div class="fw-semibold text-truncate small" title="' + esc(it.name) + '">' + esc(it.name)
        + (it.back_raster_path ? ' <span class="badge text-bg-info">' + esc(T('imp.rv')) + '</span>' : '') + '</div>'
        + '<div class="small text-body-secondary">' + nfa(it.width_mm) + ' × ' + nfa(it.height_mm) + ' mm' + (it.bleed_mm ? ' +' + nfa(it.bleed_mm) : '') + ' · <span class="' + (miss > 0 ? 'text-danger fw-semibold' : '') + '">' + nfa(placed) + '/' + nfa(it.quantity) + '</span>'
        + (low ? ' · <span class="text-danger">' + Math.round(d) + ' dpi</span>' : '') + (!it.raster_path ? ' · ' + esc(T('imp.template')) : '') + '</div></div>'
        + (editable ? '<div class="btn-group-vertical btn-group-sm"><button type="button" class="btn btn-link p-0 lh-1" data-move="-1" title="' + esc(T('imp.up')) + '"' + (idx === 0 ? ' disabled' : '') + '><i class="bi bi-chevron-up"></i></button>'
          + '<button type="button" class="btn btn-link p-0 lh-1" data-move="1" title="' + esc(T('imp.down')) + '"' + (idx === items.length - 1 ? ' disabled' : '') + '><i class="bi bi-chevron-down"></i></button></div>' : '')
        + '</div>';
    }).join('');
  }
  $('impItems').addEventListener('click', function (e) {
    var row = e.target.closest('[data-item]'); if (!row) { return; }
    var it = itemById(Number(row.dataset.item)), mv = e.target.closest('[data-move]');
    if (mv) {
      var i = items.indexOf(it), j = i + Number(mv.dataset.move);
      if (j < 0 || j >= items.length) { return; }
      pushUndo(); items.splice(i, 1); items.splice(j, 0, it);
      items.forEach(function (x, k) { x.sort_order = k + 1; }); changed(); return;
    }
    activeItem = it; selection.clear();
    var s = sheet(); if (s) { s.positions.forEach(function (p, k) { if (p.item_id === it.id) { selection.add(k); } }); }
    renderList(); renderItemProps(); renderSel(); updateButtons(); request();
  });

  var lockRatio = true;
  function renderItemProps() {
    var box = $('impItemProps'); if (!box) { return; }
    var it = activeItem && items.indexOf(activeItem) >= 0 ? activeItem : null;
    if (!it) { box.innerHTML = '<div class="small text-body-secondary border-top pt-2">' + T('imp.keys') + '</div>'; return; }
    var dis = editable ? '' : ' disabled', d = dpiOf(it), low = it.raster_path && d && d < S.minDpi, c = placedCount()[it.id] || 0;
    var opt = function (v, label, curv) { return '<option value="' + v + '"' + (curv === v ? ' selected' : '') + '>' + esc(label) + '</option>'; };
    var field = function (id, label, val, attrs, col) { return '<div class="' + (col || 'col-6') + '"><label class="form-label small mb-1" for="' + id + '">' + esc(label) + '</label><input class="form-control form-control-sm" id="' + id + '" value="' + (val === null ? '' : val) + '" ' + attrs + dis + '></div>'; };
    box.innerHTML = '<div class="border-top pt-2"><div class="d-flex align-items-center gap-2 mb-2"><div class="fw-semibold small flex-grow-1 text-truncate">' + esc(T('imp.design_props')) + '</div>'
      + (editable ? '<button type="button" class="btn btn-sm btn-outline-secondary py-0" data-act="dup-design" title="' + esc(T('imp.dup_design')) + '"><i class="bi bi-files"></i></button>'
        + '<button type="button" class="btn btn-sm btn-outline-danger py-0" data-act="del-design" title="' + esc(T('imp.del_design')) + '"><i class="bi bi-trash"></i></button>' : '') + '</div>'
      + '<div class="row g-2">'
      + field('ipName', T('imp.name'), esc(it.name), 'maxlength="190"', 'col-12')
      + '<div class="col-5"><label class="form-label small mb-1" for="ipW">' + esc(T('imp.width')) + ' (mm)</label><input class="form-control form-control-sm" id="ipW" type="number" step="0.5" min="1" max="3200" value="' + it.width_mm + '"' + dis + '></div>'
      + '<div class="col-2 d-flex align-items-end"><button type="button" class="btn btn-sm btn-outline-secondary w-100' + (lockRatio ? ' active' : '') + '" id="ipLock" title="' + esc(T('imp.ratio')) + '"><i class="bi bi-link-45deg"></i></button></div>'
      + '<div class="col-5"><label class="form-label small mb-1" for="ipH">' + esc(T('imp.height')) + ' (mm)</label><input class="form-control form-control-sm" id="ipH" type="number" step="0.5" min="1" max="3200" value="' + it.height_mm + '"' + dis + '></div>'
      + field('ipQ', T('imp.quantity'), it.quantity, 'type="number" min="0" max="1000000" step="1"')
      + '<div class="col-6"><label class="form-label small mb-1">' + esc(T('imp.placed')) + '</label><div class="form-control form-control-sm bg-body-tertiary">' + nfa(c) + ' / ' + nfa(it.quantity) + '</div></div>'
      + field('ipB', T('imp.bleed') + ' (mm)', it.bleed_mm, 'type="number" min="0" max="20" step="0.5"')
      + '<div class="col-6"><label class="form-label small mb-1" for="ipBM">' + esc(T('imp.bleed_mode')) + '</label><select class="form-select form-select-sm" id="ipBM"' + dis + '>'
        + opt('file', T('imp.bleed_mode.file'), it.bleed_mode) + opt('extend', T('imp.bleed_mode.extend'), it.bleed_mode) + opt('none', T('imp.bleed_mode.none'), it.bleed_mode) + '</select></div>'
      + field('ipMax', T('imp.per_sheet'), it.per_sheet_max || '', 'type="number" min="0" max="5000" step="1" placeholder="' + esc(T('imp.auto_short')) + '"')
      + field('ipSp', T('imp.spacing') + ' (mm)', it.spacing_mm === null ? '' : it.spacing_mm, 'type="number" min="0" max="100" step="0.5" placeholder="' + nfa(P.gutter_mm) + '"')
      + '<div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="ipRot"' + (it.allow_rotation ? ' checked' : '') + dis + '><label class="form-check-label small" for="ipRot">' + esc(T('imp.rotation_item')) + '</label></div></div>'
      + (P.cut_mode !== 'none' ? '<div class="col-12"><label class="form-label small mb-1" for="ipShape">' + esc(T('imp.shape')) + '</label><select class="form-select form-select-sm" id="ipShape"' + dis + '>'
        + (it.has_alpha ? opt('contour', T('imp.shape.contour'), it.shape) : '') + opt('rect', T('imp.shape.rect'), it.shape) + opt('rounded', T('imp.shape.rounded'), it.shape) + opt('ellipse', T('imp.shape.ellipse'), it.shape) + '</select></div>' : '')
      + '</div>'
      + (it.raster_path ? '<div class="small mt-2 ' + (low ? 'text-danger' : 'text-body-secondary') + '"><i class="bi bi-aspect-ratio"></i> ' + it.px_width + ' × ' + it.px_height + ' px · <strong>' + Math.round(d) + ' dpi</strong>'
          + (low ? ' — ' + esc(T('imp.low_dpi', { min: S.minDpi })) : '') + '</div>'
        + '<div class="small text-body-secondary text-truncate" title="' + esc(it.original_name || '') + '"><i class="bi bi-file-earmark"></i> ' + esc(it.original_name || '') + ' · ' + esc((it.source_mime || '').replace('image/', '').replace('application/', '').toUpperCase())
          + ' · ' + nf((it.file_size || 0) / 1048576, 2) + ' Mo' + (it.has_alpha ? ' · ' + esc(T('imp.alpha')) : '') + '</div>'
        + '<div class="d-flex flex-wrap gap-1 mt-1"><a class="btn btn-sm btn-outline-secondary py-0" href="' + esc(fileUrl(it, { kind: 'source' })) + '"><i class="bi bi-download"></i> ' + esc(T('imp.original')) + '</a></div>'
        : '<div class="alert alert-light border small py-2 mt-2 mb-0">' + esc(T('imp.template_help')) + '</div>')
      + (Number(P.duplex) ? '<div class="border-top mt-2 pt-2"><div class="small fw-semibold mb-1">' + esc(T('imp.back_file')) + '</div>'
        + (it.back_raster_path ? '<div class="d-flex gap-2 align-items-center"><div class="nest-thumb"><img src="' + esc(fileUrl(it, { side: 'back', v: it.back_raster_path.slice(-12) })) + '" alt=""></div><div class="small flex-grow-1 min-w-0 text-truncate">' + esc(it.back_original_name || '')
            + '<div class="text-body-secondary">' + it.back_px_width + ' × ' + it.back_px_height + ' px · ' + Math.round(dpiOf(it, true)) + ' dpi</div></div>'
            + (editable ? '<button type="button" class="btn btn-sm btn-outline-danger py-0" data-act="del-back" title="' + esc(T('imp.remove')) + '"><i class="bi bi-x-lg"></i></button>' : '') + '</div>'
          : '<div class="small text-body-secondary mb-1">' + esc(T('imp.no_back_help')) + '</div>')
        + (editable ? '<label class="btn btn-sm btn-outline-dark mt-1 mb-0"><i class="bi bi-upload"></i> ' + esc(T(it.back_raster_path ? 'imp.replace_back' : 'imp.add_back'))
          + '<input type="file" id="ipBackFile" class="d-none" accept=".pdf,.png,.jpg,.jpeg,.tif,.tiff,.svg"></label>' : '') + '</div>' : '')
      + (editable ? '<div class="d-flex flex-wrap gap-1 border-top mt-2 pt-2"><button type="button" class="btn btn-sm btn-outline-dark" data-act="place-one"><i class="bi bi-plus-square"></i> ' + esc(T('imp.place_one')) + '</button>'
        + '<button type="button" class="btn btn-sm btn-outline-dark" data-act="fill-sheet"><i class="bi bi-grid-fill"></i> ' + esc(T('imp.fill_sheet')) + '</button></div>' : '')
      + '</div>';
    var bind = function (id, fn) { var el = $(id); if (el) { el.addEventListener('change', fn); } };
    var ratio = it.width_mm / it.height_mm;
    bind('ipName', function (e) { pushUndo(); it.name = e.target.value.trim() || it.name; changed(); });
    bind('ipW', function (e) { var w = Number(e.target.value); setItemGeom(it, { width_mm: w, height_mm: lockRatio ? r3(w / ratio) : it.height_mm }); });
    bind('ipH', function (e) { var h = Number(e.target.value); setItemGeom(it, { height_mm: h, width_mm: lockRatio ? r3(h * ratio) : it.width_mm }); });
    bind('ipQ', function (e) { var q = Math.max(0, Math.min(1000000, Math.floor(Number(e.target.value) || 0))); pushUndo(); it.quantity = q; changed(); });
    bind('ipB', function (e) { setItemGeom(it, { bleed_mm: Math.max(0, Math.min(20, Number(e.target.value) || 0)) }); });
    bind('ipBM', function (e) { pushUndo(); it.bleed_mode = e.target.value; changed(); });
    bind('ipMax', function (e) { setItemGeom(it, { per_sheet_max: Math.max(0, Math.floor(Number(e.target.value) || 0)) }); });
    bind('ipSp', function (e) { setItemGeom(it, { spacing_mm: e.target.value === '' ? null : Math.max(0, Number(e.target.value) || 0) }); });
    bind('ipRot', function (e) { setItemGeom(it, { allow_rotation: e.target.checked ? 1 : 0 }); });
    bind('ipShape', function (e) { pushUndo(); it.shape = e.target.value; HocGeometry.clearCache && HocGeometry.clearCache(); changed(); });
    bind('ipBackFile', function (e) { if (e.target.files[0]) { uploadBack(it, e.target.files[0]); } });
    var lk = $('ipLock'); if (lk) { lk.addEventListener('click', function () { lockRatio = !lockRatio; lk.classList.toggle('active', lockRatio); }); }
  }
  /** Changement de format / règles d'un visuel : la disposition est recalculée si elle devient invalide. */
  function setItemGeom(it, patch) {
    if ((patch.width_mm !== undefined && !(patch.width_mm >= 1 && patch.width_mm <= 3200)) || (patch.height_mm !== undefined && !(patch.height_mm >= 1 && patch.height_mm <= 3200))) {
      toast(T('imp.err.size'), 'warning'); renderItemProps(); return;
    }
    pushUndo();
    Object.assign(it, patch);
    var v = computeValidation();
    if (v.errors.length) { impose('auto', true).then(function () { toast(T('imp.relaid'), 'info'); }); }
    changed();
  }

  function renderSel() {
    var box = $('impSelInfo'); if (!box) { return; }
    var s = sheet(), list = selected(), idx = list.length === 1 ? list[0] : (hover >= 0 ? hover : -1);
    if (!s || idx < 0 || !s.positions[idx]) { box.innerHTML = list.length > 1 ? esc(T('imp.sel_n', { n: list.length })) : ''; box.classList.toggle('d-none', list.length <= 1); return; }
    var p0 = s.positions[idx], it = itemById(p0.item_id), g = I.geom(it, P), p = shown(p0), t = I.trimRect(p, g);
    box.classList.remove('d-none');
    box.innerHTML = '<strong>' + esc(it.name) + '</strong> · ' + nfa(it.width_mm) + ' × ' + nfa(it.height_mm) + ' mm · X ' + nfa(t.x) + ' · Y ' + nfa(t.y) + ' · ' + p.r + '°' + (p0.locked ? ' · 🔒' : '')
      + (list.length > 1 ? ' · ' + esc(T('imp.sel_n', { n: list.length })) : '');
  }
  function renderWarnings() {
    var v = lastValidation, w = $('impWarn'), miss = $('impMissingBtn');
    var errs = v.errors.slice(0, 3);
    w.classList.toggle('d-none', !errs.length);
    w.textContent = errs.join(' ');
    var n = v.missing.reduce(function (a, m) { return a + m.missing; }, 0);
    if (miss) { miss.classList.toggle('d-none', !n || !editable); miss.innerHTML = '<i class="bi bi-exclamation-triangle"></i> ' + esc(T('imp.missing_btn', { n: nfa(n) })); }
    var mw = $('impMarkWarn');
    if (mw) { var m = sheet() ? marksFor(cur, 'front') : { warnings: [] }; mw.textContent = m.warnings.join(' '); }
    var pr = $('impPrintable'), A = I.area(P);
    if (pr) { pr.textContent = T('imp.printable', { w: nfa(A.x1 - A.x0), h: nfa(A.y1 - A.y0) }); }
  }
  function renderDuplex() {
    var box = $('impDuplexCheck'); if (!box) { return; }
    if (!Number(P.duplex)) { box.innerHTML = ''; return; }
    var worst = 0; sheets.forEach(function (s) { worst = Math.max(worst, I.duplexCheck(P, items, s)); });
    var noBack = items.filter(function (it) { return it.raster_path && !it.back_raster_path; }).length;
    box.innerHTML = '<div class="' + (worst <= 0.1 ? 'text-success' : 'text-warning-emphasis') + '"><i class="bi ' + (worst <= 0.1 ? 'bi-check2-circle' : 'bi-exclamation-triangle') + '"></i> '
      + esc(T('imp.duplex_gap', { mm: nf(worst, 2) })) + '</div>' + (noBack ? '<div class="text-warning-emphasis">' + esc(T('imp.duplex_noback', { n: noBack })) + '</div>' : '')
      + '<div class="text-body-secondary">' + esc(T('imp.duplex_help')) + '</div>';
  }
  function renderStats() {
    var st = I.stats(P, items, sheets), c = I.costs(P, st), set = function (id, txt) { var e = $(id); if (e) { e.textContent = txt; } };
    set('stSheets', nfa(st.sheets_total)); set('stSheetsSub', T('imp.st.sheets_sub', { net: nfa(st.sheets_net), waste: nfa(st.sheets_waste) }));
    set('stLayouts', nfa(st.layouts)); set('stPerSheet', st.layouts ? T('imp.st.per_sheet', { n: st.per_sheet.map(function (x) { return x.copies; }).join(' / ') }) : '');
    set('stCopies', nfa(st.placed_copies) + ' / ' + nfa(st.total_copies));
    var miss = lastValidation.missing.reduce(function (a, m) { return a + m.missing; }, 0);
    set('stCopiesSub', miss ? T('imp.st.missing', { n: nfa(miss) }) : (st.overs ? T('imp.st.overs', { n: nfa(st.overs) }) : T('imp.st.complete')));
    $('stCopiesBox').classList.toggle('is-alert', miss > 0);
    set('stUtil', nf(st.utilization, 1) + ' %'); var bar = $('stUtilBar'); if (bar) { bar.style.width = Math.min(100, st.utilization) + '%'; }
    set('stWaste', nf(st.waste_rate, 1) + ' %'); set('stUnused', nf(st.unused_area_m2, 2) + ' m² ' + T('imp.st.unused'));
    set('stUsed', nf(st.used_area_m2, 2) + ' m²'); set('stPaper', T('imp.st.paper', { m2: nf(st.paper_area_m2, 2) }));
    set('stCost', money(c.total)); set('stPerItem', T('imp.st.per_item', { v: money(c.per_item) }));
    set('stPrice', money(c.price)); set('stMargin', T('imp.st.margin', { m: nf(c.margin, 1) }));
    set('stProfit', money(c.profit)); set('stSides', T(c.sides === 2 ? 'imp.st.duplex' : 'imp.st.simplex'));
    var tb = $('impCostTable');
    if (tb) {
      var row = function (l, v, b) { return '<tr' + (b ? ' class="fw-semibold"' : '') + '><td>' + esc(l) + '</td><td class="text-end text-nowrap">' + v + '</td></tr>'; };
      tb.innerHTML = '<tbody>' + row(T('imp.c.sheets'), nfa(st.sheets_total) + ' × ' + c.sides + ' ' + esc(T('imp.c.sides')))
        + row(T('imp.c.paper'), money(c.paper)) + row(T('imp.c.printing'), money(c.printing)) + row(T('imp.c.finishing'), money(c.finishing))
        + row(T('imp.c.fixed'), money(c.setup + c.labor)) + row(T('imp.c.total'), money(c.total), true) + row(T('imp.c.per_item'), money(c.per_item))
        + row(T('imp.c.suggested'), money(c.suggested)) + row(T('imp.c.price'), money(c.price), true) + row(T('imp.c.profit'), money(c.profit) + ' (' + nf(c.margin, 1) + ' %)', true) + '</tbody>';
    }
    var cw = $('impCostWarn'); if (cw) { cw.classList.toggle('d-none', !!(P.paper_cost_per_sheet || P.print_cost_per_side || P.ink_cost_per_side)); }
  }
  function updateButtons() {
    var has = selected().length > 0;
    var u = $('impUndo'), r = $('impRedo');
    if (u) { u.disabled = !undoStack.length || !editable; } if (r) { r.disabled = !redoStack.length || !editable; }
    var t = document.title.replace(/^• /, ''); document.title = (dirty ? '• ' : '') + t;
    stage.classList.toggle('has-sel', has);
  }

  /* ------------------------------------------------------------------
     Paramètres du projet
     ------------------------------------------------------------------ */
  var GEOMETRY = ['sheet_w_mm', 'sheet_h_mm', 'margin_top_mm', 'margin_bottom_mm', 'margin_left_mm', 'margin_right_mm', 'gutter_mm', 'allow_rotation', 'cut_mode', 'cut_offset_mm'];
  function bindSettings() {
    document.querySelectorAll('.imp-app [data-setting]').forEach(function (inp) {
      var k = inp.dataset.setting;
      if (inp.type === 'checkbox') { inp.checked = !!Number(P[k]); } else { inp.value = P[k] === null || P[k] === undefined ? '' : P[k]; }
      if (!editable) { inp.disabled = true; }
      inp.addEventListener('change', function () {
        var old = Object.assign({}, P);
        if (inp.type === 'checkbox') { P[k] = inp.checked ? 1 : 0; }
        else if (k === 'sale_price') { P[k] = inp.value.trim() === '' ? null : Math.max(0, Number(inp.value.replace(',', '.')) || 0); }
        else if (inp.tagName === 'SELECT' || inp.type === 'text') { P[k] = inp.value; }
        else {
          var v = Number(String(inp.value).replace(',', '.'));
          if (!isFinite(v)) { inp.value = P[k]; return; }
          P[k] = k.indexOf('back_offset') === 0 ? v : Math.max(0, v);
        }
        if (P.margin_left_mm + P.margin_right_mm >= P.sheet_w_mm - 1 || P.margin_top_mm + P.margin_bottom_mm >= P.sheet_h_mm - 1 || P.sheet_w_mm < 20 || P.sheet_h_mm < 20) {
          Object.assign(P, old); inp.value = P[k]; toast(T('imp.err.margins'), 'warning'); return;
        }
        if (k === 'name') { $('impTitle').textContent = P.name; }
        if (k === 'sheet_w_mm' || k === 'sheet_h_mm') { syncPaper(); }
        if (k === 'cut_mode' || k === 'cut_offset_mm') { if (HocGeometry.clearCache) { HocGeometry.clearCache(); } }
        setDirty(true);
        if (GEOMETRY.indexOf(k) >= 0 && sheets.length && computeValidation().errors.length) {
          impose('auto', true).then(function () { toast(T('imp.relaid'), 'info'); });
        }
        changed();
        if (k === 'sheet_w_mm' || k === 'sheet_h_mm') { fit(); }
      });
    });
    var paper = $('impPaper');
    if (paper) {
      paper.addEventListener('change', function () {
        var pa = B.papers.filter(function (x) { return String(x.id) === paper.value; })[0];
        P.paper_id = pa ? Number(pa.id) : null;
        if (pa) {
          setSheet(Number(pa.sheet_w_mm), Number(pa.sheet_h_mm), true);
          P.paper_cost_per_sheet = Number(pa.cost_per_sheet) || 0; P.print_cost_per_side = Number(pa.print_cost_per_side) || 0; P.ink_cost_per_side = Number(pa.ink_cost_per_side) || 0;
          ['paper_cost_per_sheet', 'print_cost_per_side', 'ink_cost_per_side'].forEach(function (kk) { var i = document.querySelector('[data-setting="' + kk + '"]'); if (i) { i.value = P[kk]; } });
        }
        setDirty(true); changed();
      });
    }
    document.querySelectorAll('#impPresets [data-preset]').forEach(function (b) {
      b.addEventListener('click', function () {
        var wh = b.dataset.preset.split('x').map(Number), land = P.sheet_w_mm > P.sheet_h_mm;
        setSheet(land ? wh[1] : wh[0], land ? wh[0] : wh[1]);
      });
    });
    var cbox = $('impCustomerBox');
    if (cbox) {
      cbox.addEventListener('hoc:lookup', function (e) { P.customer_id = e.detail && e.detail.id ? Number(e.detail.id) : null; setDirty(true); });
      var clr = $('impCustomerClear');
      if (clr) { clr.addEventListener('click', function () { P.customer_id = null; cbox.querySelector('[data-lookup-input]').value = ''; setDirty(true); }); }
    }
  }
  function setSheet(w, h, fromPaper) {
    if (P.margin_left_mm + P.margin_right_mm >= w - 1 || P.margin_top_mm + P.margin_bottom_mm >= h - 1) { toast(T('imp.err.margins'), 'warning'); return; }
    pushUndo();
    P.sheet_w_mm = w; P.sheet_h_mm = h;
    ['sheet_w_mm', 'sheet_h_mm'].forEach(function (kk) { var i = document.querySelector('[data-setting="' + kk + '"]'); if (i) { i.value = P[kk]; } });
    if (!fromPaper) { syncPaper(); }
    setDirty(true);
    if (sheets.length && computeValidation().errors.length) { impose('auto', true).then(function () { toast(T('imp.relaid'), 'info'); }); }
    changed(); fit();
  }
  /** Le papier choisi ne correspond plus au format saisi : il est retiré (les coûts restent modifiables). */
  function syncPaper() {
    var pa = B.papers.filter(function (x) { return Number(x.id) === P.paper_id; })[0];
    if (pa && !((Number(pa.sheet_w_mm) === P.sheet_w_mm && Number(pa.sheet_h_mm) === P.sheet_h_mm) || (Number(pa.sheet_w_mm) === P.sheet_h_mm && Number(pa.sheet_h_mm) === P.sheet_w_mm))) {
      P.paper_id = null; var sel = $('impPaper'); if (sel) { sel.value = ''; }
    }
  }

  /* ------------------------------------------------------------------
     Enregistrement
     ------------------------------------------------------------------ */
  var PROJECT_KEYS = ['name', 'mode', 'customer_id', 'paper_id', 'notes', 'strategy', 'flip', 'cut_mode', 'registration_position', 'sale_price'].concat(NUMS, FLAGS);
  function payload() {
    var project = {};
    PROJECT_KEYS.forEach(function (k) { if (P[k] !== undefined) { project[k] = P[k]; } });
    return { version: version, project: project,
      items: items.map(function (it, i) { return { id: it.id, name: it.name, width_mm: it.width_mm, height_mm: it.height_mm, bleed_mm: it.bleed_mm, bleed_mode: it.bleed_mode, quantity: it.quantity,
        allow_rotation: it.allow_rotation, per_sheet_max: it.per_sheet_max, spacing_mm: it.spacing_mm, shape: it.shape, sort_order: it.sort_order || i + 1 }; }),
      sheets: sheets };
  }
  function save(silent) {
    if (!editable || saving) { return Promise.resolve(!dirty); }
    var v = computeValidation();
    if (v.errors.length) { if (!silent) { toast(T('imp.err.save_invalid') + ' ' + v.errors.slice(0, 2).join(' '), 'danger'); } return Promise.resolve(false); }
    saving = true;
    var btn = $('impSave'); btn.disabled = true;
    return HOC.fetchJson(urls.save, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload()) }).then(function (r) {
      version = r.version; P.status = r.status; setDirty(false); updateStatus(r.actions);
      if (!silent) { toast(T('imp.saved_msg', { sheets: nfa(r.stats.sheets_total), cost: money(r.costs.total) }), 'success'); }
      if (r.warnings && r.warnings.length && !silent) { toast(r.warnings.join(' '), 'warning'); }
      return true;
    }).catch(function (err) { toast(err.message || T('imp.err.save'), 'danger'); return false; })
      .finally(function () { saving = false; btn.disabled = false; updateButtons(); });
  }
  setInterval(function () { if (dirty && !drag && !planning && !busyOn) { save(true); } }, 60000);
  window.addEventListener('beforeunload', function (e) { if (dirty && editable) { e.preventDefault(); e.returnValue = ''; } });

  var STATUS_CLASS = { draft: 'secondary', processing: 'info', ready_approval: 'warning', approved: 'primary', exported: 'primary', in_production: 'dark', completed: 'success', cancelled: 'danger' };
  var ACT_STYLE = { submit: 'btn-warning', approve: 'btn-success', reject: 'btn-outline-danger', produce: 'btn-dark', complete: 'btn-success', cancel: 'btn-outline-danger', reopen: 'btn-outline-secondary' };
  function updateStatus(actions) {
    var b = $('impStatus');
    if (b) { b.textContent = T('imp.status.' + P.status); b.className = 'badge text-bg-' + (STATUS_CLASS[P.status] || 'secondary'); }
    if (actions) { B.actions = actions; }
    var box = $('impFlowButtons');
    if (box) {
      box.innerHTML = (B.actions || []).map(function (a) {
        return '<button type="button" class="btn btn-sm ' + (ACT_STYLE[a.action] || 'btn-outline-secondary') + '" data-flow="' + a.action + '">' + esc(T('imp.act.' + a.action)) + '</button>';
      }).join('') || '<span class="small text-body-secondary">' + esc(T('imp.no_action')) + '</span>';
    }
  }
  $('impFlowButtons') && $('impFlowButtons').addEventListener('click', function (e) {
    var b = e.target.closest('[data-flow]'); if (!b) { return; }
    var act = b.dataset.flow, note = $('impFlowNote');
    if ((act === 'cancel' || act === 'reject') && note.value.trim().length < 3) { toast(T('imp.err.reason'), 'warning'); note.focus(); return; }
    if (act === 'produce' && !confirm(T('imp.confirm_produce'))) { return; }
    if (act === 'cancel' && !confirm(T('imp.confirm_cancel'))) { return; }
    $('impFlowAction').value = act;
    var go = function () { dirty = false; $('impFlowForm').submit(); };
    if (dirty && editable) { save(true).then(function (ok) { if (ok) { go(); } else { toast(T('imp.err.save_first'), 'danger'); } }); } else { go(); }
  });
  // Formulaires de la page (langue, duplication, suppression) : enregistrement préalable
  document.querySelectorAll('.imp-app [data-guard]').forEach(function (b) {
    b.addEventListener('click', function (e) {
      if (!dirty || !editable) { dirty = false; return; }
      e.preventDefault();
      var f = b.closest('form');
      save(true).then(function (ok) { if (ok || confirm(T('imp.leave_unsaved'))) { dirty = false; if (!f.dataset.confirm || confirm(f.dataset.confirm)) { f.submit(); } } });
    });
  });

  /* ------------------------------------------------------------------
     Envoi des visuels : PDF, PNG, JPG, TIFF, SVG (conversion d'impression dans le navigateur)
     ------------------------------------------------------------------ */
  function readHead(file, n) { return file.slice(0, n).arrayBuffer().then(function (b) { return new Uint8Array(b); }); }
  function pngDpi(bytes) {
    var dv = new DataView(bytes.buffer), p = 8;
    while (p + 8 <= bytes.length) {
      var len = dv.getUint32(p), type = String.fromCharCode(bytes[p + 4], bytes[p + 5], bytes[p + 6], bytes[p + 7]);
      if (type === 'pHYs' && p + 17 <= bytes.length) { var ppu = dv.getUint32(p + 8); return bytes[p + 16] === 1 && ppu > 0 ? ppu * 0.0254 : 0; }
      if (type === 'IDAT') { break; }
      p += 12 + len;
    }
    return 0;
  }
  function jpegDpi(b) {
    // JFIF APP0 : unités 1 = dpi, 2 = dpcm
    if (b[2] === 0xFF && b[3] === 0xE0 && b[6] === 0x4A && b[7] === 0x46 && b[8] === 0x49 && b[9] === 0x46) {
      var u = b[13], x = (b[14] << 8) | b[15];
      if (u === 1 && x > 1) { return x; } if (u === 2 && x > 1) { return x * 2.54; }
    }
    return 0;
  }
  function imageFromBlob(blob) {
    return new Promise(function (res, rej) {
      var u = URL.createObjectURL(blob), img = new Image();
      img.onload = function () { res(img); };
      img.onerror = function () { URL.revokeObjectURL(u); rej(new Error(T('imp.err.read_image'))); };
      img.src = u;
    });
  }
  function canvasBlob(cv) { return new Promise(function (res) { cv.toBlob(function (b) { res(b); }, 'image/png'); }); }
  function rasterSize(wMm, hMm, dpi) {
    var d = dpi, w, h;
    for (;;) {
      w = Math.max(1, Math.round(wMm / 25.4 * d)); h = Math.max(1, Math.round(hMm / 25.4 * d));
      if ((w <= 10000 && h <= 10000 && w * h <= 60e6) || d <= 72) { return { w: w, h: h, dpi: d }; }
      d = Math.floor(d * 0.85);
    }
  }
  function unitToMm(v) {
    var m = /^\s*([0-9.]+)\s*(mm|cm|in|pt|pc|px)?\s*$/i.exec(v || '');
    if (!m) { return 0; }
    var n = Number(m[1]), u = (m[2] || 'px').toLowerCase();
    return { mm: n, cm: n * 10, in: n * 25.4, pt: n / 72 * 25.4, pc: n / 6 * 25.4, px: n / 96 * 25.4 }[u];
  }
  var scripts = {};
  function loadScript(src, test) {
    if (test()) { return Promise.resolve(); }
    if (!scripts[src]) {
      scripts[src] = new Promise(function (res, rej) {
        var s = document.createElement('script'); s.src = src; s.async = true;
        s.onload = function () { res(); };
        s.onerror = function () { scripts[src] = null; rej(new Error(T('imp.err.cdn'))); };
        document.head.appendChild(s);
      });
    }
    return scripts[src];
  }
  function pdfjs() {
    return loadScript(urls.pdfjs, function () { return !!window.pdfjsLib; }).then(function () { window.pdfjsLib.GlobalWorkerOptions.workerSrc = urls.pdfjsWorker; return window.pdfjsLib; });
  }
  function renderPdfPage(doc, n) {
    return doc.getPage(n).then(function (page) {
      var vp1 = page.getViewport({ scale: 1 }), wMm = vp1.width / 72 * 25.4, hMm = vp1.height / 72 * 25.4, rs = rasterSize(wMm, hMm, S.defaultDpi);
      var vp = page.getViewport({ scale: rs.w / vp1.width }), cv = document.createElement('canvas');
      cv.width = Math.round(vp.width); cv.height = Math.round(vp.height);
      return page.render({ canvasContext: cv.getContext('2d'), viewport: vp, background: 'rgba(0,0,0,0)' }).promise
        .then(function () { return canvasBlob(cv); }).then(function (blob) { return { raster: blob, w: wMm, h: hMm }; });
    });
  }

  /** Prépare un fichier : {file, raster?, w, h (mm), back?: {raster} pour un PDF à 2 pages}. */
  function prepare(file, wantBack) {
    return readHead(file, 65536).then(function (head) {
      var text = new TextDecoder('utf-8').decode(head.slice(0, 4096));
      var isPng = head[0] === 0x89 && head[1] === 0x50 && head[2] === 0x4E && head[3] === 0x47;
      var isJpg = head[0] === 0xFF && head[1] === 0xD8;
      var isTif = (head[0] === 0x49 && head[1] === 0x49 && head[2] === 42 && head[3] === 0) || (head[0] === 0x4D && head[1] === 0x4D && head[2] === 0 && head[3] === 42);
      if (isPng || isJpg) {
        return imageFromBlob(file).then(function (img) {
          var d = (isPng ? pngDpi(head) : jpegDpi(head)) || S.defaultDpi;
          return { file: file, w: img.naturalWidth / d * 25.4, h: img.naturalHeight / d * 25.4 };
        });
      }
      if (text.indexOf('%PDF') === 0) {
        return pdfjs().then(function (lib) { return file.arrayBuffer().then(function (buf) { return lib.getDocument({ data: buf }).promise; }); }).then(function (doc) {
          return renderPdfPage(doc, 1).then(function (front) {
            var out = { file: file, raster: front.raster, w: front.w, h: front.h, pages: doc.numPages };
            if (wantBack && doc.numPages >= 2) { return renderPdfPage(doc, 2).then(function (b) { out.back = b; return out; }); }
            return out;
          });
        });
      }
      if (isTif) {
        return loadScript(urls.pako, function () { return !!window.pako; }).then(function () { return loadScript(urls.utif, function () { return !!window.UTIF; }); }).then(function () {
          return file.arrayBuffer();
        }).then(function (buf) {
          var ifds = window.UTIF.decode(buf);
          if (!ifds.length) { throw new Error(T('imp.err.tiff_read')); }
          var ifd = ifds[0];
          window.UTIF.decodeImage(buf, ifd);
          var rgba = window.UTIF.toRGBA8(ifd), w = ifd.width, h = ifd.height;
          var res = ifd.t282 ? Number(ifd.t282[0]) : 0, unit = ifd.t296 ? Number(ifd.t296[0]) : 2, d = res > 1 ? (unit === 3 ? res * 2.54 : res) : S.defaultDpi;
          var cv = document.createElement('canvas'); cv.width = w; cv.height = h;
          cv.getContext('2d').putImageData(new ImageData(new Uint8ClampedArray(rgba.buffer, rgba.byteOffset, w * h * 4), w, h), 0, 0);
          return canvasBlob(cv).then(function (blob) { return { file: file, raster: blob, w: w / d * 25.4, h: h / d * 25.4 }; });
        });
      }
      if (/<svg[\s>]/i.test(text) || /\.svg$/i.test(file.name)) {
        return file.text().then(function (src) {
          var doc = new DOMParser().parseFromString(src, 'image/svg+xml'), svg = doc.documentElement;
          if (!svg || svg.nodeName.toLowerCase() !== 'svg') { throw new Error(T('imp.err.svg_read')); }
          var vb = (svg.getAttribute('viewBox') || '').trim().split(/[\s,]+/).map(Number);
          var wMm = unitToMm(svg.getAttribute('width')), hMm = unitToMm(svg.getAttribute('height'));
          if ((!wMm || !hMm) && vb.length === 4 && vb[2] > 0 && vb[3] > 0) {
            if (wMm && !hMm) { hMm = wMm * vb[3] / vb[2]; } else if (hMm && !wMm) { wMm = hMm * vb[2] / vb[3]; } else { wMm = vb[2] / 96 * 25.4; hMm = vb[3] / 96 * 25.4; }
          }
          if (!wMm || !hMm) { wMm = 100; hMm = 100; }
          if (vb.length !== 4) { svg.setAttribute('viewBox', '0 0 ' + (wMm / 25.4 * 96) + ' ' + (hMm / 25.4 * 96)); }
          var rs = rasterSize(wMm, hMm, S.defaultDpi);
          svg.setAttribute('width', rs.w); svg.setAttribute('height', rs.h); svg.setAttribute('preserveAspectRatio', 'none');
          var blob = new Blob([new XMLSerializer().serializeToString(svg)], { type: 'image/svg+xml' });
          return imageFromBlob(blob).then(function (img) {
            var cv = document.createElement('canvas'); cv.width = rs.w; cv.height = rs.h;
            cv.getContext('2d').drawImage(img, 0, 0, rs.w, rs.h);
            return canvasBlob(cv);
          }).then(function (raster) { return { file: file, raster: raster, w: wMm, h: hMm }; });
        });
      }
      throw new Error(T('imp.err.format_file', { name: file.name }));
    });
  }

  function send(url, fields, files) {
    return new Promise(function (resolve, reject) {
      var fd = new FormData(), size = 0;
      Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
      Object.keys(files).forEach(function (k) { if (files[k]) { fd.append(k, files[k][0], files[k][1]); size += files[k][0].size; } });
      if (size > S.maxUpload) { reject(new Error(T('imp.err.upload_size', { mb: nf(S.maxUpload / 1048576, 0) }))); return; }
      var xhr = new XMLHttpRequest();
      xhr.open('POST', url);
      xhr.setRequestHeader('X-CSRF-Token', HOC.csrf());
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.upload.onprogress = function (e) { if (e.lengthComputable) { progress(e.loaded / e.total); } };
      xhr.onload = function () {
        var data = null;
        try { data = JSON.parse(xhr.responseText); } catch (x) { data = null; }
        if (xhr.status >= 200 && xhr.status < 300 && data && data.success) { resolve(data); }
        else { reject(new Error((data && data.message) || (xhr.status === 413 ? T('imp.err.too_large') : T('imp.err.upload', { code: xhr.status })))); }
      };
      xhr.onerror = function () { reject(new Error(T('imp.err.network'))); };
      xhr.send(fd);
    });
  }
  var mm2 = function (v) { return (Math.round(v * 100) / 100).toFixed(2); };

  function addFiles(files) {
    if (!editable) { return; }
    files = Array.prototype.slice.call(files);
    if (!files.length) { return; }
    var ok = 0, i = 0, added = [];
    var next = function () {
      if (i >= files.length) {
        busy(false);
        if (ok) {
          toast(T('imp.uploaded', { n: ok }), 'success');
          if (!sheets.length || added.length) { impose(sheets.length ? 'recalc' : 'auto', true); }
        }
        return;
      }
      var f = files[i++];
      busy(true, T('imp.busy_prepare', { name: f.name, i: i, n: files.length }));
      prepare(f, !!Number(P.duplex)).then(function (prep) {
        busy(true, T('imp.busy_upload', { name: f.name, i: i, n: files.length }));
        var def = defaultQty(), fmt = trimFormat(prep.w, prep.h);
        return send(urls.upload, { width_mm: mm2(fmt.w), height_mm: mm2(fmt.h), quantity: def, bleed_mode: fmt.mode, bleed_mm: P.bleed_mm },
          { file: [prep.file, prep.file.name], raster: prep.raster ? [prep.raster, 'impression.png'] : null }).then(function (r) {
          var it = normItem(r.item); version = r.version;
          pushUndo(); items.push(it); loadImages(it); activeItem = it; added.push(it); ok++;
          if (prep.back) {
            return send(HOC.withId(urls.item, it.id) + '/back', {}, { file: [prep.file, prep.file.name], raster: [prep.back.raster, 'verso.png'] }).then(function (rb) {
              Object.assign(it, normItem(rb.item)); version = rb.version; loadImages(it); toast(T('imp.back_from_pdf', { name: it.name }), 'info');
            });
          }
        });
      }).then(function () { changed(); }).catch(function (err) { toast(err.message || String(err), 'danger'); }).then(next);
    };
    next();
  }
  /**
   * Format fini d'un fichier : s'il mesure le format du type d'imposition (ou celui de la ligne
   * de commande) plus le fond perdu, le fond perdu est déjà dans le fichier.
   */
  function trimFormat(w, h) {
    var b = P.bleed_mm, cands = [];
    if (B.line && Number(B.line.width_mm) > 0 && Number(B.line.height_mm) > 0) { cands.push([Number(B.line.width_mm), Number(B.line.height_mm)]); }
    if (S.itemSize) { cands.push([Number(S.itemSize[0]), Number(S.itemSize[1])]); }
    items.forEach(function (it) { if (it.bleed_mode === 'file') { cands.push([it.width_mm, it.height_mm]); } });
    if (b > 0) {
      for (var i = 0; i < cands.length; i++) {
        var c = cands[i];
        if (Math.abs(w - c[0] - 2 * b) <= 0.6 && Math.abs(h - c[1] - 2 * b) <= 0.6) { return { w: c[0], h: c[1], mode: 'file' }; }
        if (Math.abs(w - c[1] - 2 * b) <= 0.6 && Math.abs(h - c[0] - 2 * b) <= 0.6) { return { w: c[1], h: c[0], mode: 'file' }; }
      }
    }
    // Arrondi des cotes issues des pixels (591 px à 300 dpi = 50,04 mm → 50 mm)
    var snap = function (v) { var r = Math.round(v * 2) / 2; return Math.abs(v - r) <= 0.15 ? r : Math.round(v * 100) / 100; };
    return { w: snap(w), h: snap(h), mode: b > 0 ? 'extend' : 'none' };
  }
  /** Quantité proposée : celle de la ligne de commande liée s'il n'y a qu'un visuel, sinon 100. */
  function defaultQty() {
    if (B.line && !items.length) { return Math.max(1, Math.ceil(Number(B.line.quantity) || 1)); }
    return 100;
  }
  function uploadBack(it, file) {
    busy(true, T('imp.busy_prepare', { name: file.name, i: 1, n: 1 }));
    prepare(file, false).then(function (prep) {
      busy(true, T('imp.busy_upload', { name: file.name, i: 1, n: 1 }));
      return send(HOC.withId(urls.item, it.id) + '/back', {}, { file: [prep.file, prep.file.name], raster: prep.raster ? [prep.raster, 'verso.png'] : null });
    }).then(function (r) {
      Object.assign(it, normItem(r.item)); version = r.version; it._bimg = null; loadImages(it);
      if (Math.abs(r.item.back_px_width / r.item.back_px_height - (it.px_width / it.px_height || 1)) > 0.02 && it.px_width) { toast(T('imp.back_ratio'), 'warning'); }
      changed(true); toast(T('imp.back_added'), 'success');
    }).catch(function (err) { toast(err.message || String(err), 'danger'); }).finally(function () { busy(false); });
  }

  ['impFile', 'impFile2'].forEach(function (id) {
    var inp = $(id);
    if (inp) { inp.addEventListener('change', function () { addFiles(inp.files); inp.value = ''; }); }
  });
  ['dragenter', 'dragover'].forEach(function (t) {
    stage.addEventListener(t, function (e) { if (editable && e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0) { e.preventDefault(); stage.classList.add('is-drop'); } });
  });
  ['dragleave', 'drop'].forEach(function (t) { stage.addEventListener(t, function () { stage.classList.remove('is-drop'); }); });
  stage.addEventListener('drop', function (e) { if (!editable) { return; } e.preventDefault(); addFiles(e.dataTransfer.files); });

  var phForm = $('impPlaceholderForm');
  if (phForm) {
    phForm.addEventListener('submit', function (e) {
      e.preventDefault();
      HOC.fetchJson(urls.placeholder, { method: 'POST', body: new FormData(phForm) }).then(function (r) {
        var it = normItem(r.item); version = r.version;
        pushUndo(); items.push(it); activeItem = it;
        bootstrap.Modal.getOrCreateInstance($('impPlaceholderModal')).hide();
        changed();
        impose(sheets.length ? 'recalc' : 'auto', true);
      }).catch(function (err) { toast(err.message, 'danger'); });
    });
  }
  var srcModal = $('impSourcesModal');
  if (srcModal) {
    srcModal.addEventListener('show.bs.modal', function () {
      var list = $('impSourcesList');
      list.innerHTML = '<div class="text-center py-3"><span class="spinner-border spinner-border-sm"></span></div>';
      HOC.fetchJson(urls.sources).then(function (r) {
        if (!r.files.length) { list.innerHTML = '<div class="text-body-secondary small">' + esc(T('imp.no_order_files')) + '</div>'; return; }
        list.innerHTML = r.files.map(function (f, i) {
          return '<label class="list-group-item d-flex gap-2 align-items-center"><input class="form-check-input" type="checkbox" value="' + i + '" checked>'
            + '<span class="flex-grow-1 text-truncate">' + esc(f.name) + '<small class="d-block text-body-secondary">' + esc(T(f.kind === 'production' ? 'imp.src.production' : 'imp.src.customer')) + ' · ' + nf(f.size / 1024, 0) + ' Ko</small></span></label>';
        }).join('');
        list.dataset.files = JSON.stringify(r.files);
      }).catch(function (err) { list.innerHTML = '<div class="text-danger small">' + esc(err.message) + '</div>'; });
    });
    $('impSourcesImport').addEventListener('click', function () {
      var list = $('impSourcesList'), files = JSON.parse(list.dataset.files || '[]');
      var chosen = Array.prototype.map.call(list.querySelectorAll('input:checked'), function (c) { return files[Number(c.value)]; });
      bootstrap.Modal.getOrCreateInstance(srcModal).hide();
      if (!chosen.length) { return; }
      busy(true, T('imp.busy_fetch'));
      Promise.all(chosen.map(function (f) {
        return fetch(f.url, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) { throw new Error(T('imp.err.file_missing', { name: f.name })); } return r.blob(); })
          .then(function (b) { return new File([b], f.name, { type: f.mime }); });
      })).then(addFiles).catch(function (err) { busy(false); toast(err.message, 'danger'); });
    });
  }

  function designAction(act, it) {
    if (act === 'del-design') {
      if (!confirm(T('imp.confirm_del_design', { name: it.name }))) { return; }
      var go = function () {
        HOC.fetchJson(HOC.withId(urls.item, it.id) + '/delete', { method: 'POST' }).then(function (r) {
          version = r.version;
          items.splice(items.indexOf(it), 1);
          sheets.forEach(function (s) { s.positions = s.positions.filter(function (p) { return p.item_id !== it.id; }); });
          sheets = sheets.filter(function (s) { return s.positions.length; });
          cur = Math.min(cur, Math.max(0, sheets.length - 1));
          undoStack = []; redoStack = []; activeItem = null; selection.clear(); changed();
          if (P.status !== r.status) { P.status = r.status; updateStatus(r.actions); }
        }).catch(function (err) { toast(err.message, 'danger'); });
      };
      if (dirty) { save(true).then(go); } else { go(); }
    } else if (act === 'dup-design') {
      HOC.fetchJson(HOC.withId(urls.item, it.id) + '/duplicate', { method: 'POST' }).then(function (r) {
        var n = normItem(r.item); version = r.version;
        ['width_mm', 'height_mm', 'bleed_mm', 'bleed_mode', 'quantity', 'allow_rotation', 'per_sheet_max', 'spacing_mm', 'shape'].forEach(function (k) { n[k] = it[k]; });
        pushUndo(); items.splice(items.indexOf(it) + 1, 0, n);
        items.forEach(function (x, k) { x.sort_order = k + 1; });
        loadImages(n); activeItem = n; changed();
        impose('recalc', true);
      }).catch(function (err) { toast(err.message, 'danger'); });
    } else if (act === 'del-back') {
      HOC.fetchJson(HOC.withId(urls.item, it.id) + '/back-delete', { method: 'POST' }).then(function (r) {
        Object.assign(it, normItem(r.item)); it._bimg = null; version = r.version; changed(true);
      }).catch(function (err) { toast(err.message, 'danger'); });
    }
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b || !b.closest('.imp-app')) { return; }
    var act = b.dataset.act;
    if (act === 'auto') { impose('auto'); }
    else if (act === 'recalc') { impose('recalc'); }
    else if (act === 'reset') { if (confirm(T('imp.confirm_reset'))) { impose('reset'); } }
    else if (act === 'save') { save(); }
    else if (act === 'undo') { undo(); }
    else if (act === 'redo') { redo(); }
    else if (act === 'manual') { toggleManual(); }
    else if (act === 'zoom-in') { zoomAt(1.25, canvas.clientWidth / 2, canvas.clientHeight / 2); }
    else if (act === 'zoom-out') { zoomAt(0.8, canvas.clientWidth / 2, canvas.clientHeight / 2); }
    else if (act === 'fit') { fit(); }
    else if (act === 'swap-sheet') { setSheet(P.sheet_h_mm, P.sheet_w_mm); }
    else if (act === 'add-sheet') { pushUndo(); sheets.push({ runs: 1, positions: [] }); cur = sheets.length - 1; selection.clear(); if (!manual) { toggleManual(); } changed(); }
    else if (act === 'del-sheet') { if (sheet() && confirm(T('imp.confirm_del_sheet', { n: cur + 1 }))) { pushUndo(); sheets.splice(cur, 1); cur = Math.max(0, cur - 1); selection.clear(); changed(); } }
    else if (act === 'place-one' || act === 'fill-sheet') {
      var it = activeItem; if (!it || !requireFront()) { return; }
      var before = snapshot(), n = insertOn(it, act === 'fill-sheet' ? 5000 : 1, true);
      if (!n) { toast(T('imp.no_room'), 'warning'); return; }
      undoStack.push(before); redoStack = []; changed();
      toast(T('imp.placed_n', { n: n }), 'success');
    }
    else if (act === 'dup-design' || act === 'del-design' || act === 'del-back') { if (activeItem) { designAction(act, activeItem); } }
    else if (act.indexOf('export-') === 0) { openExport(act.slice(7)); }
  });
  $('impTabs').addEventListener('click', function (e) {
    var t = e.target.closest('[data-sheet]'); if (!t) { return; }
    cur = Number(t.dataset.sheet); selection.clear(); renderTabs(); renderSel(); renderWarnings(); updateButtons(); request();
  });
  $('impTabs').addEventListener('change', function (e) {
    if (e.target.id !== 'impRuns' || !sheet()) { return; }
    var v = Math.max(1, Math.min(1000000, Math.floor(Number(e.target.value) || 1)));
    pushUndo(); sheet().runs = v; changed();
  });
  document.querySelectorAll('#impFaces [data-face]').forEach(function (b) { b.addEventListener('click', function () { setFace(b.dataset.face); }); });
  document.querySelectorAll('[data-view]').forEach(function (c) { c.addEventListener('change', function () { viewOpts[c.dataset.view] = c.checked; request(); }); });

  /* ------------------------------------------------------------------
     Exports
     ------------------------------------------------------------------ */
  var exportModal = $('impExportModal');
  function openExport(format) {
    if (!sheets.length) { toast(T('imp.err.nothing_export'), 'warning'); return; }
    $('exFormat').value = format;
    $('exSide').closest('div').classList.toggle('d-none', !Number(P.duplex));
    $('exSelection').disabled = !selected().length; $('exSelection').checked = false;
    updateExportInfo();
    bootstrap.Modal.getOrCreateInstance(exportModal).show();
  }
  function buildJob(o) {
    var list = o.sheets === 'current' || o.selection ? [cur] : sheets.map(function (s, i) { return i; });
    var faces = Number(P.duplex) ? (o.side === 'both' ? ['front', 'back'] : [o.side]) : ['front'], pages = [], cutFormat = o.format.indexOf('_cut') > 0, missingImg = 0;
    list.forEach(function (si) {
      var s = sheets[si], idxs = s.positions.map(function (p, i) { return i; });
      if (o.selection) { idxs = selected(); }
      faces.forEach(function (f) {
        if (cutFormat && f === 'back') { return; }
        var back = f === 'back', ps = idxs.map(function (i) { return s.positions[i]; });
        var shownPs = ps.map(function (p) { return back ? I.backPos(p, geomOf(p), P) : p; });
        var art = [];
        shownPs.forEach(function (p) {
          var it = itemById(p.item_id), path = back ? it.back_raster_path : it.raster_path;
          if (!path) { if (!back || it.raster_path) { missingImg++; } return; }
          art.push(artOf(p, it, I.geom(it, P), back));
        });
        var cuts = [];
        if (!back && P.cut_mode !== 'none') {
          var kiss = [], die = [];
          ps.forEach(function (p) { var c = cutPolys(p); kiss = kiss.concat(c.kiss); die = die.concat(c.die); });
          if (kiss.length) { cuts.push({ spot: S.spotKiss, polys: kiss }); }
          if (die.length) { cuts.push({ spot: S.spotDie, polys: die }); }
        }
        pages.push({ w: P.sheet_w_mm, h: P.sheet_h_mm, sheet: si + 1, face: f, name: T('imp.sheet_n', { n: si + 1, total: sheets.length }) + (Number(P.duplex) ? ' ' + T(back ? 'imp.back' : 'imp.front') : ''),
          art: art, cuts: cuts, marks: o.marks ? I.marks(P, items, shownPs, { text: slugText(si, f) }) : null });
      });
    });
    return { title: P.number + ' — ' + P.name, pages: pages, missingImg: missingImg };
  }
  function exportOpts() {
    return { format: $('exFormat').value, sheets: $('exSheets').value, side: Number(P.duplex) ? $('exSide').value : 'front', marks: $('exMarks').checked,
      selection: $('exSelection').checked, dpi: Math.max(72, Math.min(1200, Number($('exDpi').value) || S.defaultDpi)), attach: !!($('exAttach') && $('exAttach').checked) };
  }
  function updateExportInfo() {
    var o = exportOpts(), raster = o.format === 'png' || o.format === 'tiff', job = buildJob(o), info = $('exInfo');
    $('exDpiRow').classList.toggle('d-none', !raster);
    var k = o.dpi / 25.4, txt = T('imp.ex.size', { w: nfa(P.sheet_w_mm), h: nfa(P.sheet_h_mm), pt: nf(P.sheet_w_mm * X.MM_PT, 2) + ' × ' + nf(P.sheet_h_mm * X.MM_PT, 2) });
    txt += '<br>' + T('imp.ex.pages', { n: job.pages.length, files: o.format.indexOf('pdf') === 0 ? 1 : job.pages.length });
    if (raster) { txt += '<br>' + T('imp.ex.px', { w: Math.round(P.sheet_w_mm * k).toLocaleString('fr-FR'), h: Math.round(P.sheet_h_mm * k).toLocaleString('fr-FR'), dpi: o.dpi }); }
    if (o.format.indexOf('_cut') > 0 && P.cut_mode === 'none') { txt += '<br><span class="text-danger">' + esc(T('imp.ex.no_cut')) + '</span>'; }
    if (job.missingImg) { txt += '<br><span class="text-warning-emphasis">' + esc(T('imp.ex.missing_img', { n: job.missingImg })) + '</span>'; }
    if (lastValidation.missing.length) { txt += '<br><span class="text-warning-emphasis">' + esc(T('imp.ex.incomplete')) + '</span>'; }
    info.innerHTML = txt;
  }
  if (exportModal) {
    ['exFormat', 'exSheets', 'exSide', 'exDpi', 'exMarks', 'exSelection'].forEach(function (id) { $(id).addEventListener('change', updateExportInfo); });
    $('exDpi').value = S.defaultDpi;
    $('exGo').addEventListener('click', function () {
      var o = exportOpts(), job = buildJob(o);
      if (!job.pages.length) { toast(T('imp.err.nothing_export'), 'warning'); return; }
      if (o.format.indexOf('_cut') > 0 && P.cut_mode === 'none') { toast(T('imp.ex.no_cut'), 'warning'); return; }
      var waiting = job.pages.some(function (pg) { return pg.art.some(function (a) { return !a.img; }); });
      if (waiting) { items.forEach(loadImages); toast(T('imp.ex.loading'), 'warning'); return; }
      bootstrap.Modal.getOrCreateInstance(exportModal).hide();
      busy(true, T('imp.busy_export', { format: o.format.toUpperCase().replace('_', ' ') }));
      X.run(o.format, job, { dpi: o.dpi, spotDie: S.spotDie, progress: progress }).then(function (files) {
        var ext = { png: 'png', tiff: 'tif', pdf: 'pdf', pdf_cut: 'pdf', svg: 'svg', svg_cut: 'svg' }[o.format], total = 0;
        var outs = files.map(function (f) {
          var name = P.number + (o.format.indexOf('_cut') > 0 ? '-decoupe' : '') + (f.page ? '-f' + f.page.sheet + (Number(P.duplex) ? (f.page.face === 'back' ? '-verso' : '-recto') : '') : '')
            + '-' + nfa(P.sheet_w_mm).replace(',', '.') + 'x' + nfa(P.sheet_h_mm).replace(',', '.') + 'mm' + (o.format === 'png' || o.format === 'tiff' ? '-' + o.dpi + 'dpi' : '') + '.' + ext;
          total += f.blob.size;
          return { name: name, blob: f.blob, px_width: f.px_width, px_height: f.px_height };
        });
        outs.forEach(function (f, i) {
          setTimeout(function () {
            var a = document.createElement('a'); a.href = URL.createObjectURL(f.blob); a.download = f.name;
            document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 4000);
          }, i * 350);
        });
        window.HOCLastExport = outs;
        toast(T('imp.export_ready', { n: outs.length, mb: nf(total / 1048576, 2) }), 'success');
        return logExport(o, job, outs);
      }).catch(function (err) { toast(T('imp.err.export') + ' ' + (err.message || err), 'danger'); }).finally(function () { busy(false); });
    });
  }
  function logExport(o, job, outs) {
    if (!can.manage) { return Promise.resolve(); }
    var meta = { format: o.format, side: Number(P.duplex) ? o.side : 'front', sheet_index: o.sheets === 'current' || o.selection ? cur + 1 : '', dpi: o.format === 'png' || o.format === 'tiff' ? o.dpi : '',
      width_mm: P.sheet_w_mm, height_mm: P.sheet_h_mm, pages: job.pages.length };
    var done = function (r) { if (r && r.status && r.status !== P.status) { P.status = r.status; version = r.version; updateStatus(r.actions); } };
    if (!o.attach) {
      return HOC.fetchJson(urls.export, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.assign({}, meta, { file_size: outs.reduce(function (a, f) { return a + f.blob.size; }, 0) })) })
        .then(done).catch(function () {});
    }
    var chain = Promise.resolve();
    outs.forEach(function (f) {
      chain = chain.then(function () {
        return send(urls.export, Object.assign({}, meta, { attach: 1, file_size: f.blob.size, pages: outs.length > 1 ? 1 : job.pages.length }), { file: [f.blob, f.name] }).then(done);
      });
    });
    return chain.then(function () { toast(T('imp.attached_ok', { n: outs.length }), 'success'); }).catch(function (err) { toast(err.message, 'danger'); });
  }

  /* ------------------------------------------------------------------
     Retours visuels
     ------------------------------------------------------------------ */
  var busyOn = false;
  function busy(on, text) {
    busyOn = on;
    var b = $('impBusy'); if (!b) { return; }
    b.classList.toggle('d-none', !on);
    if (text) { $('impBusyText').textContent = text; }
    progress(on ? 0 : 1, !on);
  }
  function progress(f, hide) {
    var bar = $('impBusyBar');
    if (bar) { bar.style.width = Math.round((f || 0) * 100) + '%'; bar.parentElement.classList.toggle('d-none', !!hide || !(f > 0)); }
  }
  function toast(msg, type) {
    var box = $('impToasts'); if (!box) { return; }
    var t = document.createElement('div');
    t.className = 'nest-toast alert alert-' + (type || 'info') + ' shadow-sm py-2 px-3 mb-2 small';
    t.setAttribute('role', 'status'); t.textContent = msg;
    box.appendChild(t);
    while (box.children.length > 4) { box.firstChild.remove(); }
    setTimeout(function () { t.classList.add('is-out'); setTimeout(function () { t.remove(); }, 400); }, type === 'danger' ? 9000 : 5000);
  }
  window.HOCImposition = { impose: impose, save: save, project: P, items: items, sheets: function () { return sheets; }, setSheets: function (s) { sheets = s.map(normSheet); changed(); },
    stats: function () { return I.stats(P, items, sheets); }, costs: function () { return I.costs(P, I.stats(P, items, sheets)); }, validation: function () { return computeValidation(); },
    buildJob: buildJob, select: function (idx) { selection = new Set(idx); request(); renderSel(); }, setFace: setFace, setSheet: function (i) { cur = i; changed(true); }, toggleManual: toggleManual,
    isDirty: function () { return dirty; } };

  /* ------------------------------------------------------------------
     Démarrage
     ------------------------------------------------------------------ */
  bindSettings();
  items.forEach(loadImages);
  if (!editable) { var mb = $('impManual'); if (mb) { mb.disabled = true; } }
  window.addEventListener('resize', resize);
  if (window.ResizeObserver) { new ResizeObserver(resize).observe(stage); }
  resize(); fit(); changed(true); updateStatus(); setDirty(false);
  new MutationObserver(request).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
  if (editable && !sheets.length && items.some(function (it) { return it.quantity > 0; })) { setTimeout(function () { impose('auto', true); }, 250); }
})();
