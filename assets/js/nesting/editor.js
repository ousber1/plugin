/* =====================================================================
   HO CREATIVE — Espace de travail auto nesting (DTF / sticker)

   Canevas HTML5 : aperçu du rouleau à l'échelle, zoom, déplacement de la vue,
   sélection (clic, Maj, cadre), glisser-déposer sans chevauchement, rotation,
   duplication, suppression, annuler / rétablir, cotes en cm, zones non utilisées.
   Dépend de : engine.js (HocNesting), geometry.js (HocGeometry), export.js (HocExport),
   app.js (HOC.fetchJson, HOC.withId).
   ===================================================================== */
(function () {
  'use strict';
  var bootEl = document.getElementById('nestBoot');
  if (!bootEl) { return; }
  var B = JSON.parse(bootEl.textContent);
  var urls = B.urls, can = B.can, S = B.settings, isSticker = B.project.type === 'sticker';
  var $ = function (id) { return document.getElementById(id); };
  var NUM = ['roll_width_cm', 'margin_left_cm', 'margin_right_cm', 'margin_top_cm', 'margin_bottom_cm', 'spacing_cm', 'max_length_cm', 'bleed_cm',
    'cut_offset_cm', 'cost_per_m', 'ink_cost_per_m2', 'print_cost_per_m', 'extra_cost', 'sale_price_per_m', 'used_length_cm'];
  var P = B.project;
  NUM.forEach(function (k) { P[k] = Number(P[k]) || 0; });
  P.sale_price = P.sale_price === null || P.sale_price === '' ? null : Number(P.sale_price);
  P.allow_rotation = Number(P.allow_rotation) === 1;
  P.keep_order = Number(P.keep_order) === 1;
  var items = B.items.map(normItem);
  var version = Number(P.version);
  var dirty = false, saving = false;

  function normItem(it) {
    it.id = Number(it.id); it.width_cm = Number(it.width_cm); it.height_cm = Number(it.height_cm);
    it.quantity = Number(it.quantity); it.allow_rotation = Number(it.allow_rotation) === 1 || it.allow_rotation === true;
    it.px_width = Number(it.px_width); it.px_height = Number(it.px_height); it.sort_order = Number(it.sort_order);
    it.placements = (it.placements || []).map(function (p) { return { x: Number(p.x), y: Number(p.y), r: Number(p.r) === 90 ? 90 : 0 }; });
    return it;
  }

  /* ------------------------------------------------------------------
     Formats et calculs
     ------------------------------------------------------------------ */
  var nf = function (v, d) { return Number(v || 0).toLocaleString('fr-FR', { minimumFractionDigits: d, maximumFractionDigits: d }); };
  var money = function (v) { return nf(v, 2) + ' ' + S.currency; };
  var round3 = function (v) { return Math.round(v * 1000) / 1000; };
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };

  function pad() { return isSticker ? Math.max(P.bleed_cm, P.cut_mode !== 'none' ? P.cut_offset_cm : 0) : 0; }
  function fp(it) { var p = pad(); return { w: it.width_cm + 2 * p, h: it.height_cm + 2 * p }; }
  function rectOf(it, pl) { var f = fp(it); return pl.r === 90 ? { x: pl.x, y: pl.y, w: f.h, h: f.w } : { x: pl.x, y: pl.y, w: f.w, h: f.h }; }
  function zone() {
    return { x0: P.margin_left_cm, x1: P.roll_width_cm - P.margin_right_cm, y0: P.margin_top_cm, y1: P.max_length_cm > 0 ? P.margin_top_cm + P.max_length_cm : Infinity };
  }
  function copies() {
    var out = [];
    items.forEach(function (it) { it.placements.forEach(function (pl, i) { out.push({ it: it, pl: pl, i: i, key: it.id + ':' + i }); }); });
    return out;
  }
  function usedLength() {
    var b = 0, any = false;
    copies().forEach(function (c) { any = true; var r = rectOf(c.it, c.pl); b = Math.max(b, r.y + r.h); });
    return any ? round3(b + P.margin_bottom_cm) : 0;
  }
  function itemById(id) { for (var i = 0; i < items.length; i++) { if (items[i].id === id) { return items[i]; } } return null; }
  function canRotate(it) { return P.allow_rotation && it.allow_rotation; }

  /** Même calcul que NestingService::stats (le serveur fait autorité à l'enregistrement). */
  function stats() {
    var bleed = isSticker ? P.bleed_cm : 0, copiesN = 0, placed = 0, printed = 0;
    items.forEach(function (it) {
      copiesN += it.quantity; placed += it.placements.length;
      printed += it.placements.length * (it.width_cm + 2 * bleed) * (it.height_cm + 2 * bleed);
    });
    var L = usedLength(), m = L / 100, matArea = P.roll_width_cm * L / 10000, prArea = printed / 10000;
    var cost = placed ? m * P.cost_per_m + prArea * P.ink_cost_per_m2 + m * P.print_cost_per_m + P.extra_cost : 0;
    var price = P.sale_price !== null ? P.sale_price : m * P.sale_price_per_m;
    return { designs: items.length, copies: copiesN, placed: placed, remaining: Math.max(0, copiesN - placed), length: L, matArea: matArea, prArea: prArea,
      waste: Math.max(0, matArea - prArea), util: matArea > 0 ? Math.min(100, prArea / matArea * 100) : 0, cost: cost, perCopy: placed ? cost / placed : 0,
      price: price, margin: price - cost, marginRate: price > 0 ? (price - cost) / price * 100 : 0 };
  }

  function validation(extraSpacing) {
    var rects = copies().map(function (c) { var r = rectOf(c.it, c.pl); r.key = c.key; return r; });
    return HocNesting.validate(rects, zone(), extraSpacing === undefined ? P.spacing_cm : extraSpacing);
  }

  /* ------------------------------------------------------------------
     Images (aperçu réduit pour l'écran, image complète pour les exports)
     ------------------------------------------------------------------ */
  function fileUrl(it, kind) { return HOC.withId(urls.file, it.id) + (kind ? (urls.file.indexOf('?') >= 0 ? '&' : '?') + 'kind=' + kind : ''); }
  function loadImage(it) {
    if (!it.raster_path || it._loading) { return; }
    it._loading = true;
    var img = new Image();
    img.decoding = 'async';
    img.onload = function () {
      it._img = img;
      var max = 768, s = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
      var cv = document.createElement('canvas');
      cv.width = Math.max(1, Math.round(img.naturalWidth * s)); cv.height = Math.max(1, Math.round(img.naturalHeight * s));
      var cx = cv.getContext('2d'); cx.imageSmoothingQuality = 'high'; cx.drawImage(img, 0, 0, cv.width, cv.height);
      it._prev = cv;
      renderList(); request();
    };
    img.onerror = function () { it._broken = true; renderList(); request(); };
    img.src = fileUrl(it);
  }
  items.forEach(loadImage);

  /* ------------------------------------------------------------------
     Historique (annuler / rétablir)
     ------------------------------------------------------------------ */
  var undoStack = [], redoStack = [];
  function snapshot() {
    return JSON.stringify(items.map(function (it) {
      return { id: it.id, quantity: it.quantity, width_cm: it.width_cm, height_cm: it.height_cm, allow_rotation: it.allow_rotation, shape: it.shape, name: it.name, sort_order: it.sort_order, placements: it.placements };
    }));
  }
  function restore(json) {
    var data = JSON.parse(json), byId = {};
    data.forEach(function (d) { byId[d.id] = d; });
    items.forEach(function (it) { var d = byId[it.id]; if (d) { Object.assign(it, d); } });
    items.sort(function (a, b) { return a.sort_order - b.sort_order || a.id - b.id; });
    selection.clear();
    changed();
  }
  function pushUndo() { undoStack.push(snapshot()); if (undoStack.length > 120) { undoStack.shift(); } redoStack = []; updateButtons(); }
  function undo() { if (!undoStack.length) { return; } redoStack.push(snapshot()); restore(undoStack.pop()); updateButtons(); }
  function redo() { if (!redoStack.length) { return; } undoStack.push(snapshot()); restore(redoStack.pop()); updateButtons(); }

  /* ------------------------------------------------------------------
     Canevas : vue, rendu
     ------------------------------------------------------------------ */
  var stage = $('nestStage'), canvas = $('nestCanvas'), ctx = canvas.getContext('2d');
  var view = { z: 10, ox: 60, oy: 40 }, dpr = 1, frame = 0, selection = new Set(), activeItem = null;
  var drag = null, hoverKey = null, spaceDown = false, tool = 'select';
  var RULER = 24;

  function resize() {
    dpr = window.devicePixelRatio || 1;
    var r = stage.getBoundingClientRect();
    canvas.width = Math.max(1, Math.round(r.width * dpr)); canvas.height = Math.max(1, Math.round(r.height * dpr));
    canvas.style.width = r.width + 'px'; canvas.style.height = r.height + 'px';
    request();
  }
  function request() { if (!frame) { frame = requestAnimationFrame(draw); } }
  function fit(mode) {
    var r = stage.getBoundingClientRect(), L = Math.max(usedLength(), 30);
    var zw = (r.width - RULER - 60) / P.roll_width_cm, zh = (r.height - RULER - 50) / L;
    view.z = Math.max(0.5, Math.min(200, mode === 'all' ? Math.min(zw, zh) : zw));
    view.ox = RULER + Math.max(20, (r.width - RULER - P.roll_width_cm * view.z) / 2);
    view.oy = RULER + 20;
    updateZoomLabel(); request();
  }
  function zoomAt(f, sx, sy) {
    var wx = (sx - view.ox) / view.z, wy = (sy - view.oy) / view.z;
    view.z = Math.max(0.5, Math.min(400, view.z * f));
    view.ox = sx - wx * view.z; view.oy = sy - wy * view.z;
    updateZoomLabel(); request();
  }
  function toWorld(e) { var r = canvas.getBoundingClientRect(); return { sx: e.clientX - r.left, sy: e.clientY - r.top, x: (e.clientX - r.left - view.ox) / view.z, y: (e.clientY - r.top - view.oy) / view.z }; }
  function css(name, fallback) { var v = getComputedStyle(document.documentElement).getPropertyValue(name).trim(); return v || fallback; }
  function dark() { return document.documentElement.getAttribute('data-bs-theme') === 'dark'; }

  var checker = null, checkerDark = null;
  function checkerPattern() {
    var d = dark();
    if ((d ? checkerDark : checker)) { return d ? checkerDark : checker; }
    var c = document.createElement('canvas'); c.width = c.height = 16;
    var x = c.getContext('2d');
    x.fillStyle = d ? '#2b2b30' : '#ffffff'; x.fillRect(0, 0, 16, 16);
    x.fillStyle = d ? '#323238' : '#f1f1f3'; x.fillRect(0, 0, 8, 8); x.fillRect(8, 8, 8, 8);
    var pat = ctx.createPattern(c, 'repeat');
    if (d) { checkerDark = pat; } else { checker = pat; }
    return pat;
  }

  function draw() {
    frame = 0;
    var W = canvas.width / dpr, H = canvas.height / dpr, z = view.z, d = dark();
    var accent = css('--hoc-accent', '#ff3d00');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.fillStyle = d ? '#141416' : '#e7e7ea';
    ctx.fillRect(0, 0, W, H);
    var L = usedLength(), area = zone(), visBottom = (H - view.oy) / z;
    var rollEnd = Math.max(L + 15, visBottom + 5, (P.max_length_cm > 0 ? P.margin_top_cm + P.max_length_cm + P.margin_bottom_cm : 0));
    // Rouleau (motif damier = film transparent / fond)
    var rx = view.ox, ry = view.oy, rw = P.roll_width_cm * z, rh = rollEnd * z;
    ctx.fillStyle = checkerPattern();
    ctx.fillRect(rx, Math.max(ry, 0), rw, Math.min(rh, H));
    ctx.save();
    ctx.setTransform(dpr * z, 0, 0, dpr * z, dpr * view.ox, dpr * view.oy);
    // Marges (hachures)
    ctx.fillStyle = d ? 'rgba(255,255,255,.06)' : 'rgba(0,0,0,.06)';
    ctx.fillRect(0, 0, P.margin_left_cm, rollEnd);
    ctx.fillRect(P.roll_width_cm - P.margin_right_cm, 0, P.margin_right_cm, rollEnd);
    ctx.fillRect(P.margin_left_cm, 0, area.x1 - area.x0, P.margin_top_cm);
    // Zone utilisée non couverte (chutes)
    if (L > 0) {
      ctx.fillStyle = d ? 'rgba(255,61,0,.10)' : 'rgba(255,61,0,.07)';
      ctx.fillRect(area.x0, area.y0, area.x1 - area.x0, L - P.margin_bottom_cm - area.y0);
    }
    // Zone utile
    ctx.lineWidth = 1 / z; ctx.setLineDash([4 / z, 3 / z]);
    ctx.strokeStyle = d ? 'rgba(255,255,255,.35)' : 'rgba(0,0,0,.3)';
    ctx.strokeRect(area.x0, area.y0, area.x1 - area.x0, (isFinite(area.y1) ? area.y1 : rollEnd) - area.y0);
    ctx.setLineDash([]);
    // Visuels
    var cutMode = isSticker ? P.cut_mode : 'none', all = copies(), moving = drag && drag.mode === 'move' ? drag : null;
    all.forEach(function (c) {
      var pl = moving && moving.pos[c.key] ? moving.pos[c.key] : c.pl;
      drawCopy(c.it, pl, selection.has(c.key), c.key === hoverKey, moving && moving.pos[c.key] && moving.invalid, cutMode);
    });
    // Longueur maximale et longueur utilisée
    if (P.max_length_cm > 0) { line(area.y1 + P.margin_bottom_cm, '#dc3545', 'Longueur max'); }
    if (L > 0) { line(L, accent, 'Longueur utilisée ' + nf(L, 1) + ' cm'); }
    // Cadre de sélection
    if (drag && drag.mode === 'marquee') {
      ctx.fillStyle = 'rgba(13,110,253,.08)'; ctx.strokeStyle = '#0d6efd'; ctx.lineWidth = 1 / z;
      var mx = Math.min(drag.x0, drag.x1), my = Math.min(drag.y0, drag.y1);
      ctx.fillRect(mx, my, Math.abs(drag.x1 - drag.x0), Math.abs(drag.y1 - drag.y0));
      ctx.strokeRect(mx, my, Math.abs(drag.x1 - drag.x0), Math.abs(drag.y1 - drag.y0));
    }
    ctx.restore();
    drawRulers(W, H);
    // Cote de la sélection
    if (selection.size === 1) {
      var key = selection.values().next().value, c = all.filter(function (x) { return x.key === key; })[0];
      if (c) {
        var pl = moving && moving.pos[key] ? moving.pos[key] : c.pl, r = rectOf(c.it, pl), sw = pl.r === 90 ? c.it.height_cm : c.it.width_cm, sh = pl.r === 90 ? c.it.width_cm : c.it.height_cm;
        var label = nf(sw, 2) + ' × ' + nf(sh, 2) + ' cm  ·  x ' + nf(pl.x, 2) + '  y ' + nf(pl.y, 2) + (pl.r ? '  ·  90°' : '');
        var tx = view.ox + r.x * z, ty = view.oy + r.y * z - 8;
        ctx.font = '600 12px system-ui, sans-serif';
        var tw = ctx.measureText(label).width + 12;
        ctx.fillStyle = '#0d6efd'; ctx.fillRect(tx, ty - 16, tw, 18);
        ctx.fillStyle = '#fff'; ctx.fillText(label, tx + 6, ty - 3);
      }
    }
  }

  function line(y, color, label) {
    var z = view.z;
    ctx.strokeStyle = color; ctx.lineWidth = 2 / z; ctx.setLineDash([8 / z, 4 / z]);
    ctx.beginPath(); ctx.moveTo(-2, y); ctx.lineTo(P.roll_width_cm + 2, y); ctx.stroke(); ctx.setLineDash([]);
    ctx.save(); ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.font = '600 11px system-ui, sans-serif'; ctx.fillStyle = color;
    ctx.fillText(label, view.ox + (P.roll_width_cm + 1) * z + 4, view.oy + y * z + 4);
    ctx.restore();
  }

  function drawCopy(it, pl, selected, hover, invalid, cutMode) {
    var z = view.z, p = pad(), f = fp(it), r = rectOf(it, pl);
    var dx = pl.x + p, dy = pl.y + p, bw = pl.r === 90 ? it.height_cm : it.width_cm, bh = pl.r === 90 ? it.width_cm : it.height_cm;
    var src = it._img && it._prev && it.width_cm * z > it._prev.width * 0.9 ? it._img : (it._prev || null);
    if (src) {
      if (pl.r === 90) {
        ctx.save(); ctx.translate(dx + bw, dy); ctx.rotate(Math.PI / 2); ctx.drawImage(src, 0, 0, it.width_cm, it.height_cm); ctx.restore();
      } else {
        ctx.drawImage(src, dx, dy, bw, bh);
      }
    } else {
      ctx.fillStyle = it._broken ? 'rgba(220,53,69,.25)' : (dark() ? 'rgba(255,255,255,.12)' : 'rgba(0,0,0,.09)');
      ctx.fillRect(dx, dy, bw, bh);
      ctx.strokeStyle = dark() ? 'rgba(255,255,255,.35)' : 'rgba(0,0,0,.3)'; ctx.lineWidth = 1 / z;
      ctx.beginPath(); ctx.moveTo(dx, dy); ctx.lineTo(dx + bw, dy + bh); ctx.moveTo(dx + bw, dy); ctx.lineTo(dx, dy + bh); ctx.stroke();
      if (bw * z > 50) {
        ctx.save(); ctx.setTransform(dpr, 0, 0, dpr, 0, 0); ctx.font = '11px system-ui, sans-serif';
        ctx.fillStyle = dark() ? '#ddd' : '#333'; ctx.fillText(it.name.slice(0, Math.floor(bw * z / 7)), view.ox + dx * z + 4, view.oy + dy * z + 14); ctx.restore();
      }
    }
    // Encombrement (fond perdu / découpe)
    if (p > 0) {
      ctx.strokeStyle = 'rgba(128,128,128,.6)'; ctx.lineWidth = 0.6 / z; ctx.setLineDash([3 / z, 2 / z]);
      ctx.strokeRect(r.x, r.y, r.w, r.h); ctx.setLineDash([]);
    }
    // Traits de découpe
    if (cutMode !== 'none' && z > 1.5) {
      var polys = HocGeometry.cutPaths(it, it.width_cm * 10, it.height_cm * 10, P.cut_offset_cm * 10);
      ctx.strokeStyle = cutMode === 'die' ? '#00a0e9' : '#ff00ff'; ctx.lineWidth = 1 / z;
      polys.forEach(function (poly) {
        var pts = HocGeometry.toRoll(poly, pl, p, f.w, f.h);
        ctx.beginPath(); pts.forEach(function (q, i) { if (i) { ctx.lineTo(q[0], q[1]); } else { ctx.moveTo(q[0], q[1]); } }); ctx.closePath(); ctx.stroke();
      });
      if (cutMode === 'kiss_die') { ctx.strokeStyle = '#00a0e9'; ctx.strokeRect(r.x, r.y, r.w, r.h); }
    }
    if (selected || hover || invalid) {
      ctx.strokeStyle = invalid ? '#dc3545' : (selected ? '#0d6efd' : 'rgba(13,110,253,.55)');
      ctx.lineWidth = (selected || invalid ? 2 : 1) / z;
      ctx.strokeRect(r.x, r.y, r.w, r.h);
      if (invalid) { ctx.fillStyle = 'rgba(220,53,69,.18)'; ctx.fillRect(r.x, r.y, r.w, r.h); }
    }
  }

  function drawRulers(W, H) {
    var z = view.z, d = dark();
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.fillStyle = d ? '#1d1d21' : '#f7f7f8';
    ctx.fillRect(0, 0, W, RULER); ctx.fillRect(0, 0, RULER, H);
    ctx.strokeStyle = d ? '#3a3a40' : '#d4d4d8'; ctx.fillStyle = d ? '#a1a1aa' : '#52525b';
    ctx.font = '10px system-ui, sans-serif'; ctx.lineWidth = 1;
    var step = z >= 8 ? 1 : (z >= 3 ? 5 : (z >= 1 ? 10 : 50)), label = step === 1 ? 5 : step * 2;
    if (z >= 20) { label = 1; }
    ctx.beginPath();
    var x0 = Math.floor(-view.ox / z / step) * step, x1 = (W - view.ox) / z;
    for (var x = Math.max(x0, -1000); x <= x1; x += step) {
      var sx = Math.round(view.ox + x * z) + 0.5, big = Math.abs(x % label) < 1e-9;
      ctx.moveTo(sx, RULER); ctx.lineTo(sx, RULER - (big ? 10 : 5));
      if (big && x >= 0 && x <= P.roll_width_cm + 0.001) { ctx.fillText(String(x), sx + 2, 10); }
    }
    var y0 = Math.floor(-view.oy / z / step) * step, y1 = (H - view.oy) / z;
    for (var y = Math.max(y0, -1000); y <= y1; y += step) {
      var sy = Math.round(view.oy + y * z) + 0.5, bigy = Math.abs(y % label) < 1e-9;
      ctx.moveTo(RULER, sy); ctx.lineTo(RULER - (bigy ? 10 : 5), sy);
      if (bigy && y >= 0) { ctx.save(); ctx.translate(10, sy + 2); ctx.rotate(-Math.PI / 2); ctx.fillText(String(y), 0, 0); ctx.restore(); }
    }
    ctx.stroke();
    ctx.fillStyle = d ? '#1d1d21' : '#f7f7f8'; ctx.fillRect(0, 0, RULER, RULER);
    ctx.fillStyle = d ? '#a1a1aa' : '#52525b'; ctx.fillText('cm', 4, 15);
  }

  /* ------------------------------------------------------------------
     Interaction souris / tactile
     ------------------------------------------------------------------ */
  function hit(x, y) {
    var all = copies();
    for (var i = all.length - 1; i >= 0; i--) {
      var r = rectOf(all[i].it, all[i].pl);
      if (x >= r.x && x <= r.x + r.w && y >= r.y && y <= r.y + r.h) { return all[i]; }
    }
    return null;
  }

  canvas.addEventListener('pointerdown', function (e) {
    canvas.setPointerCapture(e.pointerId);
    var w = toWorld(e);
    if (e.button === 1 || e.button === 2 || tool === 'hand' || spaceDown) {
      drag = { mode: 'pan', sx: w.sx, sy: w.sy, ox: view.ox, oy: view.oy };
      canvas.classList.add('is-panning');
      return;
    }
    var c = hit(w.x, w.y);
    if (c) {
      if (e.shiftKey || e.ctrlKey || e.metaKey) {
        if (selection.has(c.key)) { selection.delete(c.key); } else { selection.add(c.key); }
      } else if (!selection.has(c.key)) {
        selection.clear(); selection.add(c.key);
      }
      activeItem = c.it;
      if (can.manage && selection.has(c.key)) {
        var start = {};
        copies().forEach(function (k) { if (selection.has(k.key)) { start[k.key] = { x: k.pl.x, y: k.pl.y, r: k.pl.r }; } });
        drag = { mode: 'move', x0: w.x, y0: w.y, start: start, pos: {}, moved: false, invalid: false };
      }
    } else {
      if (!(e.shiftKey || e.ctrlKey || e.metaKey)) { selection.clear(); }
      drag = { mode: 'marquee', x0: w.x, y0: w.y, x1: w.x, y1: w.y, add: e.shiftKey || e.ctrlKey || e.metaKey };
    }
    renderProps(); renderList(); request();
  });

  canvas.addEventListener('pointermove', function (e) {
    var w = toWorld(e);
    if (!drag) {
      var c = hit(w.x, w.y), k = c ? c.key : null;
      if (k !== hoverKey) { hoverKey = k; canvas.style.cursor = c ? (can.manage ? 'move' : 'pointer') : (tool === 'hand' ? 'grab' : 'default'); request(); }
      return;
    }
    if (drag.mode === 'pan') { view.ox = drag.ox + (w.sx - drag.sx); view.oy = drag.oy + (w.sy - drag.sy); request(); return; }
    if (drag.mode === 'marquee') { drag.x1 = w.x; drag.y1 = w.y; request(); return; }
    if (drag.mode === 'move') {
      var dx = round3(w.x - drag.x0), dy = round3(w.y - drag.y0);
      if (!drag.moved && Math.abs(dx) * view.z < 3 && Math.abs(dy) * view.z < 3) { return; }
      drag.moved = true;
      if (!e.altKey) { dx = Math.round(dx * 10) / 10; dy = Math.round(dy * 10) / 10; } // pas de 1 mm (Alt = libre)
      Object.keys(drag.start).forEach(function (k) { var s = drag.start[k]; drag.pos[k] = { x: round3(s.x + dx), y: round3(s.y + dy), r: s.r }; });
      drag.invalid = !placementOk(drag.pos);
      request();
    }
  });

  function endDrag(e) {
    if (!drag) { return; }
    var d = drag;
    drag = null;
    canvas.classList.remove('is-panning');
    if (d.mode === 'marquee') {
      var x0 = Math.min(d.x0, d.x1), x1 = Math.max(d.x0, d.x1), y0 = Math.min(d.y0, d.y1), y1 = Math.max(d.y0, d.y1);
      if (x1 - x0 > 0.05 || y1 - y0 > 0.05) {
        copies().forEach(function (c) {
          var r = rectOf(c.it, c.pl);
          if (r.x < x1 && r.x + r.w > x0 && r.y < y1 && r.y + r.h > y0) { selection.add(c.key); }
        });
      }
      renderProps(); renderList();
    } else if (d.mode === 'move' && d.moved) {
      if (d.invalid) {
        toast('Position refusée : chevauchement, espacement insuffisant ou sortie de la zone imprimable.', 'warning');
      } else {
        pushUndo();
        applyPositions(d.pos);
        changed();
      }
    }
    request();
  }
  canvas.addEventListener('pointerup', endDrag);
  canvas.addEventListener('pointercancel', endDrag);
  canvas.addEventListener('contextmenu', function (e) { e.preventDefault(); });
  canvas.addEventListener('wheel', function (e) {
    e.preventDefault();
    var w = toWorld(e);
    if (e.ctrlKey || e.metaKey) { zoomAt(Math.exp(-e.deltaY * 0.0015), w.sx, w.sy); return; }
    if (e.shiftKey) { view.ox -= e.deltaY; } else { view.ox -= e.deltaX; view.oy -= e.deltaY; }
    request();
  }, { passive: false });

  function applyPositions(pos) {
    copies().forEach(function (c) { if (pos[c.key]) { c.it.placements[c.i] = pos[c.key]; } });
  }

  /** Les exemplaires déplacés restent-ils dans la zone, sans chevauchement ni espace insuffisant ? */
  function placementOk(pos) {
    var area = zone(), sp = Math.max(0, P.spacing_cm - 0.001), moved = [], fixed = [];
    copies().forEach(function (c) {
      var pl = pos[c.key] || c.pl, r = rectOf(c.it, pl);
      (pos[c.key] ? moved : fixed).push(r);
    });
    for (var i = 0; i < moved.length; i++) {
      var a = moved[i];
      if (a.x < area.x0 - 0.001 || a.y < area.y0 - 0.001 || a.x + a.w > area.x1 + 0.001 || a.y + a.h > area.y1 + 0.001) { return false; }
      for (var j = 0; j < fixed.length; j++) {
        var b = fixed[j];
        if (a.x < b.x + b.w + sp && a.x + a.w + sp > b.x && a.y < b.y + b.h + sp && a.y + a.h + sp > b.y) { return false; }
      }
    }
    return true;
  }

  /* ------------------------------------------------------------------
     Actions
     ------------------------------------------------------------------ */
  function engineItems(list) {
    return list.map(function (it) { var f = fp(it); return { id: it.id, w: f.w, h: f.h, qty: it.quantity, rotate: canRotate(it) }; });
  }
  function engineOpts() {
    return { width: P.roll_width_cm - P.margin_left_cm - P.margin_right_cm, spacing: P.spacing_cm, maxLength: P.max_length_cm, marginLeft: P.margin_left_cm,
      marginTop: P.margin_top_cm, rotate: P.allow_rotation, strategy: P.strategy, keepOrder: P.keep_order, timeBudgetMs: S.timeBudget };
  }
  function packAsync(list, opts) {
    if (!window.Worker || !urls.worker) { return Promise.resolve(HocNesting.pack(list, opts)); }
    return new Promise(function (resolve) {
      var worker;
      try { worker = new Worker(urls.worker); } catch (x) { resolve(HocNesting.pack(list, opts)); return; }
      worker.onmessage = function (ev) { worker.terminate(); resolve(ev.data); };
      worker.onerror = function (ev) { if (ev && ev.preventDefault) { ev.preventDefault(); } worker.terminate(); resolve(HocNesting.pack(list, opts)); };
      worker.postMessage({ items: list, opts: opts });
    });
  }

  var nesting = false;
  function autoNest(silent) {
    if (!can.manage || nesting) { return Promise.resolve(); }
    var list = items.filter(function (it) { return it.quantity > 0; }).slice().sort(function (a, b) { return a.sort_order - b.sort_order || a.id - b.id; });
    if (!list.length) { if (!silent) { toast('Ajoutez des visuels avant de lancer l\'imbrication.', 'info'); } return Promise.resolve(); }
    nesting = true;
    busy(true, P.strategy === 'max' ? 'Optimisation maximale en cours…' : 'Imbrication en cours…');
    return packAsync(engineItems(list), engineOpts()).then(function (res) {
      pushUndo();
      items.forEach(function (it) { it.placements = []; });
      res.placements.forEach(function (p) { var it = itemById(p.id); if (it) { it.placements.push({ x: round3(p.x), y: round3(p.y), r: p.r }); } });
      selection.clear();
      changed();
      fit();
      var st = stats();
      toast('Imbrication : ' + st.placed + ' exemplaire(s) sur ' + nf(st.length / 100, 2) + ' m — utilisation ' + nf(st.util, 1) + ' %'
        + (res.unplaced.length ? ' — ' + res.unplaced.length + ' restant(s) (longueur max ou visuel plus large que le rouleau)' : '') + ' · ' + res.runs + ' essais en ' + res.ms + ' ms', res.unplaced.length ? 'warning' : 'success');
    }).finally(function () { nesting = false; busy(false); });
  }

  /** Place les exemplaires manquants d'un ou plusieurs visuels dans les vides. */
  function placeMissing(list, silent) {
    var need = [];
    list.forEach(function (it) { var n = it.quantity - it.placements.length; if (n > 0) { var e = engineItems([it])[0]; e.qty = n; need.push(e); } });
    if (!need.length) { return 0; }
    var existing = copies().map(function (c) { return rectOf(c.it, c.pl); });
    var res = HocNesting.insert(existing, need, engineOpts());
    res.placements.forEach(function (p) { var it = itemById(p.id); if (it) { it.placements.push({ x: round3(p.x), y: round3(p.y), r: p.r }); } });
    if (res.unplaced.length && !silent) { toast(res.unplaced.length + ' exemplaire(s) sans place : relancez l\'imbrication ou augmentez la longueur maximale.', 'warning'); }
    return res.placements.length;
  }

  /** Après un changement de taille / rotation d'un visuel : ses exemplaires sont replacés dans les vides. */
  function reflow(it) {
    it.placements = [];
    placeMissing([it], true);
  }

  function selectedCopies() { return copies().filter(function (c) { return selection.has(c.key); }); }

  function rotateSelected() {
    var list = selectedCopies();
    if (!list.length || !can.manage) { return; }
    var pos = {}, skipped = 0;
    list.forEach(function (c) { if (canRotate(c.it)) { pos[c.key] = { x: c.pl.x, y: c.pl.y, r: c.pl.r === 90 ? 0 : 90 }; } else { skipped++; } });
    if (!Object.keys(pos).length) { toast('Rotation non autorisée pour ce visuel.', 'warning'); return; }
    if (!placementOk(pos)) { toast('Rotation impossible à cet endroit (place insuffisante). Déplacez le visuel ou relancez l\'imbrication.', 'warning'); return; }
    pushUndo(); applyPositions(pos); changed();
    if (skipped) { toast(skipped + ' visuel(s) non tourné(s) : rotation désactivée.', 'info'); }
  }

  function deleteSelected() {
    var list = selectedCopies();
    if (!list.length || !can.manage) { return; }
    pushUndo();
    var byItem = {};
    list.forEach(function (c) { (byItem[c.it.id] = byItem[c.it.id] || []).push(c.i); });
    Object.keys(byItem).forEach(function (id) {
      var it = itemById(Number(id)), idx = byItem[id].sort(function (a, b) { return b - a; });
      idx.forEach(function (i) { it.placements.splice(i, 1); });
      it.quantity = Math.max(0, it.quantity - idx.length);
    });
    selection.clear(); changed();
  }

  function duplicateSelected() {
    var list = selectedCopies();
    if (!list.length || !can.manage) { return; }
    pushUndo();
    var counts = {};
    list.forEach(function (c) { counts[c.it.id] = (counts[c.it.id] || 0) + 1; });
    var before = {};
    Object.keys(counts).forEach(function (id) { var it = itemById(Number(id)); before[id] = it.placements.length; it.quantity += counts[id]; });
    placeMissing(Object.keys(counts).map(function (id) { return itemById(Number(id)); }));
    selection.clear();
    Object.keys(counts).forEach(function (id) { var it = itemById(Number(id)); for (var i = before[id]; i < it.placements.length; i++) { selection.add(it.id + ':' + i); } });
    changed();
  }

  function nudge(dx, dy) {
    var list = selectedCopies();
    if (!list.length || !can.manage) { return; }
    var pos = {};
    list.forEach(function (c) { pos[c.key] = { x: round3(c.pl.x + dx), y: round3(c.pl.y + dy), r: c.pl.r }; });
    if (!placementOk(pos)) { return; }
    pushUndo(); applyPositions(pos); changed();
  }

  function selectAll() { selection.clear(); copies().forEach(function (c) { selection.add(c.key); }); renderProps(); request(); }

  document.addEventListener('keydown', function (e) {
    var tag = (e.target.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable || document.querySelector('.modal.show')) { return; }
    var mod = e.ctrlKey || e.metaKey, k = e.key;
    if (k === ' ') { spaceDown = true; canvas.style.cursor = 'grab'; e.preventDefault(); return; }
    if (mod && k.toLowerCase() === 'z') { e.preventDefault(); if (e.shiftKey) { redo(); } else { undo(); } return; }
    if (mod && k.toLowerCase() === 'y') { e.preventDefault(); redo(); return; }
    if (mod && k.toLowerCase() === 's') { e.preventDefault(); save(); return; }
    if (mod && k.toLowerCase() === 'd') { e.preventDefault(); duplicateSelected(); return; }
    if (mod && k.toLowerCase() === 'a') { e.preventDefault(); selectAll(); return; }
    if (k === 'Delete' || k === 'Backspace') { e.preventDefault(); deleteSelected(); return; }
    if (k === 'r' || k === 'R') { rotateSelected(); return; }
    if (k === 'Escape') { selection.clear(); renderProps(); request(); return; }
    if (k === '+' || k === '=') { zoomAt(1.25, canvas.clientWidth / 2, canvas.clientHeight / 2); return; }
    if (k === '-') { zoomAt(0.8, canvas.clientWidth / 2, canvas.clientHeight / 2); return; }
    if (k === '0') { fit(); return; }
    var step = e.shiftKey ? 1 : 0.1;
    if (k === 'ArrowLeft') { e.preventDefault(); nudge(-step, 0); }
    if (k === 'ArrowRight') { e.preventDefault(); nudge(step, 0); }
    if (k === 'ArrowUp') { e.preventDefault(); nudge(0, -step); }
    if (k === 'ArrowDown') { e.preventDefault(); nudge(0, step); }
  });
  document.addEventListener('keyup', function (e) { if (e.key === ' ') { spaceDown = false; canvas.style.cursor = ''; } });

  /* ------------------------------------------------------------------
     Changements, statistiques, barre d'outils
     ------------------------------------------------------------------ */
  function changed(noDirty) {
    if (!noDirty) { setDirty(true); }
    renderStats(); renderList(); renderProps(); request(); updateButtons();
  }
  function setDirty(v) {
    dirty = v;
    var s = $('nestSaveState');
    if (s) { s.textContent = v ? 'Modifications non enregistrées' : 'Enregistré'; s.className = 'small ' + (v ? 'text-warning' : 'text-success'); }
  }
  function updateButtons() {
    $('nestUndo').disabled = !undoStack.length; $('nestRedo').disabled = !redoStack.length;
    var has = selection.size > 0;
    ['nestRotate', 'nestDuplicate', 'nestDelete'].forEach(function (id) { $(id).disabled = !has || !can.manage; });
  }
  function updateZoomLabel() { var z = $('nestZoom'); if (z) { z.textContent = Math.round(view.z / 10 * 100) + ' %'; } }

  function renderStats() {
    var s = stats(), v = validation();
    var set = function (id, txt) { var e = $(id); if (e) { e.textContent = txt; } };
    set('stDesigns', s.designs); set('stCopies', s.placed + ' / ' + s.copies); set('stRemaining', s.remaining);
    set('stWidth', nf(P.roll_width_cm, 1) + ' cm'); set('stUsable', 'utile ' + nf(P.roll_width_cm - P.margin_left_cm - P.margin_right_cm, 1) + ' cm');
    set('stLength', nf(s.length / 100, 2) + ' m'); set('stLengthCm', nf(s.length, 1) + ' cm');
    set('stArea', nf(s.matArea, 3) + ' m²'); set('stPrinted', 'imprimé ' + nf(s.prArea, 3) + ' m²');
    set('stWaste', nf(s.waste, 3) + ' m²'); set('stWasteRate', nf(100 - s.util, 1) + ' % de chute');
    set('stUtil', nf(s.util, 1) + ' %');
    set('stCost', money(s.cost)); set('stPerCopy', money(s.perCopy) + ' / ex.');
    set('stPrice', money(s.price)); set('stMargin', money(s.margin) + ' (' + nf(s.marginRate, 1) + ' %)');
    var bar = $('stUtilBar'); if (bar) { bar.style.width = Math.min(100, s.util) + '%'; bar.className = 'progress-bar ' + (s.util >= 75 ? 'bg-success' : (s.util >= 55 ? 'bg-warning' : 'bg-danger')); }
    var rem = $('stRemainingBox'); if (rem) { rem.classList.toggle('text-danger', s.remaining > 0); }
    var bad = v.overlaps.length + v.outside.length, warn = $('nestLayoutWarn');
    if (warn) {
      warn.classList.toggle('d-none', !bad && !v.tooClose.length);
      warn.innerHTML = bad ? '<i class="bi bi-exclamation-triangle"></i> Disposition invalide : ' + (v.overlaps.length ? v.overlaps.length + ' chevauchement(s) ' : '') + (v.outside.length ? v.outside.length + ' visuel(s) hors zone ' : '')
        + '<button type="button" class="btn btn-sm btn-light ms-2" data-act="autonest">Relancer l\'imbrication</button>'
        : '<i class="bi bi-info-circle"></i> ' + v.tooClose.length + ' visuel(s) plus proches que l\'espacement demandé.';
    }
    var mb = $('nestMissingBtn'); if (mb) { mb.classList.toggle('d-none', !(s.remaining > 0 && can.manage)); mb.textContent = 'Placer les ' + s.remaining + ' restant(s)'; }
  }

  /* ------------------------------------------------------------------
     Liste des visuels
     ------------------------------------------------------------------ */
  function dpi(it) { return it.px_width && it.width_cm ? it.px_width / (it.width_cm / 2.54) : 0; }
  function thumb(it) {
    if (it._prev) { try { return it._prev.toDataURL('image/png'); } catch (e) { return ''; } }
    return '';
  }
  var thumbs = {};
  function renderList() {
    var box = $('nestItems');
    if (!box) { return; }
    var sel = {};
    selectedCopies().forEach(function (c) { sel[c.it.id] = true; });
    if (!items.length) {
      box.innerHTML = '<div class="text-center text-body-secondary small py-4"><i class="bi bi-images fs-3 d-block mb-1"></i>Aucun visuel.<br>Glissez vos fichiers PNG, SVG ou PDF sur le rouleau.</div>';
      return;
    }
    box.innerHTML = items.map(function (it, idx) {
      if (it._prev && !thumbs[it.id + it.raster_path]) { thumbs[it.id + it.raster_path] = thumb(it); }
      var t = thumbs[it.id + it.raster_path], d = dpi(it), low = it.raster_path && d && d < S.minDpi, missing = it.quantity - it.placements.length;
      return '<div class="nest-item' + ((sel[it.id] || activeItem === it) ? ' is-active' : '') + '" data-item="' + it.id + '">'
        + '<div class="nest-thumb">' + (t ? '<img src="' + t + '" alt="">' : '<i class="bi ' + (it.raster_path ? 'bi-hourglass-split' : 'bi-bounding-box') + '"></i>') + '</div>'
        + '<div class="flex-grow-1 min-w-0"><div class="fw-semibold text-truncate small" title="' + esc(it.name) + '">' + esc(it.name) + '</div>'
        + '<div class="small text-body-secondary">' + nf(it.width_cm, 1) + ' × ' + nf(it.height_cm, 1) + ' cm · <span class="' + (missing > 0 ? 'text-danger fw-semibold' : '') + '">' + it.placements.length + '/' + it.quantity + '</span>'
        + (low ? ' · <span class="text-danger" title="Résolution effective">' + Math.round(d) + ' dpi</span>' : '') + (!it.raster_path ? ' · gabarit' : '') + '</div></div>'
        + (can.manage ? '<div class="btn-group-vertical btn-group-sm"><button type="button" class="btn btn-link p-0 lh-1" data-move="-1" title="Monter"' + (idx === 0 ? ' disabled' : '') + '><i class="bi bi-chevron-up"></i></button>'
          + '<button type="button" class="btn btn-link p-0 lh-1" data-move="1" title="Descendre"' + (idx === items.length - 1 ? ' disabled' : '') + '><i class="bi bi-chevron-down"></i></button></div>' : '')
        + '</div>';
    }).join('');
  }
  $('nestItems').addEventListener('click', function (e) {
    var row = e.target.closest('[data-item]');
    if (!row) { return; }
    var it = itemById(Number(row.dataset.item)), mv = e.target.closest('[data-move]');
    if (mv) {
      var i = items.indexOf(it), j = i + Number(mv.dataset.move);
      if (j < 0 || j >= items.length) { return; }
      pushUndo();
      items.splice(i, 1); items.splice(j, 0, it);
      items.forEach(function (x, k) { x.sort_order = k + 1; });
      changed();
      return;
    }
    activeItem = it;
    selection.clear();
    it.placements.forEach(function (p, i) { selection.add(it.id + ':' + i); });
    renderProps(); renderList(); request(); updateButtons();
  });

  /* ------------------------------------------------------------------
     Panneau de propriétés
     ------------------------------------------------------------------ */
  function renderProps() {
    var box = $('nestProps');
    if (!box) { return; }
    var sel = selectedCopies(), ids = {};
    sel.forEach(function (c) { ids[c.it.id] = c.it; });
    var only = Object.keys(ids).length === 1 ? ids[Object.keys(ids)[0]] : (sel.length ? null : activeItem);
    if (sel.length && Object.keys(ids).length > 1) {
      box.innerHTML = '<div class="small text-body-secondary mb-2">' + sel.length + ' exemplaires sélectionnés (' + Object.keys(ids).length + ' visuels)</div>'
        + actionsHtml();
      return;
    }
    if (!only) {
      box.innerHTML = '<div class="text-body-secondary small"><p class="fw-semibold text-body mb-2"><i class="bi bi-mouse"></i> Raccourcis</p><ul class="ps-3 mb-0 nest-keys">'
        + '<li>Clic / Maj + clic : sélectionner</li><li>Cadre sur le fond : sélection multiple</li><li>Glisser : déplacer (pas de 1 mm, Alt = libre)</li>'
        + '<li><kbd>R</kbd> rotation 90° · <kbd>Suppr</kbd> retirer</li><li><kbd>Ctrl</kbd>+<kbd>D</kbd> dupliquer · <kbd>Ctrl</kbd>+<kbd>Z</kbd>/<kbd>Y</kbd> annuler / rétablir</li>'
        + '<li>Flèches : décaler de 1 mm (Maj : 1 cm)</li><li>Molette : défiler · Ctrl + molette : zoom · Espace + glisser : déplacer la vue</li><li><kbd>Ctrl</kbd>+<kbd>S</kbd> enregistrer</li></ul></div>';
      return;
    }
    var it = only, d = dpi(it), low = it.raster_path && d && d < S.minDpi, single = sel.length === 1 ? sel[0] : null, dis = can.manage ? '' : ' disabled';
    var ratio = it.px_width && it.px_height ? it.px_width / it.px_height : it.width_cm / it.height_cm;
    box.innerHTML = '<div class="nest-preview mb-2">' + (it._prev ? '<img src="' + (thumbs[it.id + it.raster_path] || thumb(it)) + '" alt="">' : '<i class="bi bi-bounding-box fs-1 text-body-secondary"></i>') + '</div>'
      + '<label class="form-label small mb-1" for="pName">Nom</label><input class="form-control form-control-sm mb-2" id="pName" value="' + esc(it.name) + '"' + dis + '>'
      + '<div class="row g-2 mb-2"><div class="col-5"><label class="form-label small mb-1" for="pW">Largeur (cm)</label><input class="form-control form-control-sm" id="pW" type="number" step="0.01" min="0.1" value="' + it.width_cm + '"' + dis + '></div>'
      + '<div class="col-2 d-flex align-items-end"><button type="button" class="btn btn-sm btn-outline-secondary w-100' + (lockRatio ? ' active' : '') + '" id="pLock" title="Conserver les proportions"><i class="bi bi-link-45deg"></i></button></div>'
      + '<div class="col-5"><label class="form-label small mb-1" for="pH">Hauteur (cm)</label><input class="form-control form-control-sm" id="pH" type="number" step="0.01" min="0.1" value="' + it.height_cm + '"' + dis + '></div></div>'
      + '<div class="row g-2 mb-2"><div class="col-6"><label class="form-label small mb-1" for="pQ">Quantité</label><input class="form-control form-control-sm" id="pQ" type="number" step="1" min="0" max="5000" value="' + it.quantity + '"' + dis + '></div>'
      + '<div class="col-6"><label class="form-label small mb-1">Placés</label><div class="form-control form-control-sm bg-body-tertiary">' + it.placements.length + ' / ' + it.quantity + '</div></div></div>'
      + '<div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="pRot"' + (it.allow_rotation ? ' checked' : '') + dis + '><label class="form-check-label small" for="pRot">Rotation 90° autorisée</label></div>'
      + (isSticker ? '<label class="form-label small mb-1" for="pShape">Forme de découpe</label><select class="form-select form-select-sm mb-2" id="pShape"' + dis + '>'
        + [['contour', 'Contour du visuel'], ['rect', 'Rectangle'], ['rounded', 'Rectangle arrondi'], ['ellipse', 'Ellipse / rond']].map(function (o) { return '<option value="' + o[0] + '"' + (it.shape === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select>' : '')
      + (it.raster_path ? '<div class="small mb-2 ' + (low ? 'text-danger' : 'text-body-secondary') + '"><i class="bi bi-aspect-ratio"></i> ' + it.px_width + ' × ' + it.px_height + ' px · <strong>' + Math.round(d) + ' dpi</strong> à cette taille'
        + (low ? ' — résolution faible (minimum conseillé ' + S.minDpi + ' dpi)' : '') + '</div>'
        + '<div class="small mb-2 text-truncate text-body-secondary" title="' + esc(it.original_name || '') + '"><i class="bi bi-file-earmark"></i> ' + esc(it.original_name || '') + '</div>'
        + '<div class="d-flex gap-1 mb-3"><a class="btn btn-sm btn-outline-secondary" href="' + fileUrl(it, 'source') + '"><i class="bi bi-download"></i> Original</a><a class="btn btn-sm btn-outline-secondary" href="' + fileUrl(it) + (urls.file.indexOf('?') >= 0 ? '&' : '?') + 'download=1"><i class="bi bi-image"></i> PNG</a></div>'
        : '<div class="alert alert-light border small py-2">Gabarit sans fichier : sert au calcul. Ajoutez le fichier du client pour l\'impression.</div>')
      + (single ? '<div class="border-top pt-2 mb-2"><div class="small fw-semibold mb-1">Exemplaire sélectionné</div><div class="row g-2"><div class="col-4"><label class="form-label small mb-1" for="pX">X (cm)</label><input class="form-control form-control-sm" id="pX" type="number" step="0.1" value="' + single.pl.x + '"' + dis + '></div>'
        + '<div class="col-4"><label class="form-label small mb-1" for="pY">Y (cm)</label><input class="form-control form-control-sm" id="pY" type="number" step="0.1" value="' + single.pl.y + '"' + dis + '></div>'
        + '<div class="col-4"><label class="form-label small mb-1">Rotation</label><div class="form-control form-control-sm bg-body-tertiary">' + single.pl.r + '°</div></div></div></div>' : '')
      + (sel.length ? actionsHtml() : '')
      + (can.manage ? '<div class="d-flex flex-wrap gap-1 border-top pt-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-act="dup-design"><i class="bi bi-files"></i> Dupliquer le visuel</button>'
        + '<button type="button" class="btn btn-sm btn-outline-danger" data-act="del-design"><i class="bi bi-trash"></i> Supprimer le visuel</button></div>' : '');
    var bind = function (id, fn) { var e = $(id); if (e) { e.addEventListener('change', fn); } };
    bind('pName', function (e) { pushUndo(); it.name = e.target.value.trim() || it.name; changed(); });
    bind('pW', function (e) { setSize(it, Number(e.target.value), lockRatio ? Number(e.target.value) / ratio : it.height_cm); });
    bind('pH', function (e) { setSize(it, lockRatio ? Number(e.target.value) * ratio : it.width_cm, Number(e.target.value)); });
    bind('pQ', function (e) { setQty(it, Math.max(0, Math.min(5000, Math.floor(Number(e.target.value) || 0)))); });
    bind('pRot', function (e) {
      pushUndo(); it.allow_rotation = e.target.checked;
      if (!it.allow_rotation && it.placements.some(function (p) { return p.r === 90; })) { reflow(it); }
      changed();
    });
    bind('pShape', function (e) { pushUndo(); it.shape = e.target.value; changed(); });
    var setPos = function () {
      var pos = {}; pos[single.key] = { x: round3(Number($('pX').value)), y: round3(Number($('pY').value)), r: single.pl.r };
      if (!placementOk(pos)) { toast('Position refusée : chevauchement ou sortie de la zone imprimable.', 'warning'); renderProps(); return; }
      pushUndo(); applyPositions(pos); changed();
    };
    bind('pX', setPos); bind('pY', setPos);
    var lock = $('pLock'); if (lock) { lock.addEventListener('click', function () { lockRatio = !lockRatio; lock.classList.toggle('active', lockRatio); }); }
  }
  var lockRatio = true;

  function actionsHtml() {
    if (!can.manage) { return ''; }
    return '<div class="d-flex flex-wrap gap-1 mb-3"><button type="button" class="btn btn-sm btn-outline-dark" data-act="rotate"><i class="bi bi-arrow-clockwise"></i> Pivoter</button>'
      + '<button type="button" class="btn btn-sm btn-outline-dark" data-act="duplicate"><i class="bi bi-copy"></i> Dupliquer</button>'
      + '<button type="button" class="btn btn-sm btn-outline-danger" data-act="delete"><i class="bi bi-x-lg"></i> Retirer</button></div>';
  }

  function setSize(it, w, h) {
    w = Math.round(w * 100) / 100; h = Math.round(h * 100) / 100;
    if (!(w >= 0.1 && h >= 0.1 && w <= 500 && h <= 500)) { toast('Dimensions invalides (0,1 à 500 cm).', 'warning'); renderProps(); return; }
    pushUndo(); it.width_cm = w; it.height_cm = h;
    reflow(it);
    changed();
    if (it.placements.length < it.quantity) { toast('Nouvelle taille : ' + (it.quantity - it.placements.length) + ' exemplaire(s) sans place — relancez l\'imbrication.', 'warning'); }
  }
  function setQty(it, q) {
    pushUndo();
    it.quantity = q;
    if (it.placements.length > q) { it.placements = it.placements.slice(0, q); }
    else { placeMissing([it]); }
    selection.clear(); changed();
  }

  /* ------------------------------------------------------------------
     Paramètres du projet (panneau de gauche)
     ------------------------------------------------------------------ */
  function bindSettings() {
    document.querySelectorAll('[data-setting]').forEach(function (inp) {
      var k = inp.dataset.setting;
      if (inp.type === 'checkbox') { inp.checked = !!P[k]; } else { inp.value = P[k] === null ? '' : P[k]; }
      if (!can.manage) { inp.disabled = true; }
      inp.addEventListener('change', function () {
        var old = JSON.stringify(P), geometry = ['margin_left_cm', 'margin_right_cm', 'margin_top_cm', 'margin_bottom_cm', 'spacing_cm', 'max_length_cm', 'roll_width_cm', 'bleed_cm', 'cut_offset_cm', 'cut_mode', 'allow_rotation'].indexOf(k) >= 0;
        if (inp.type === 'checkbox') { P[k] = inp.checked; }
        else if (k === 'sale_price') { P[k] = inp.value === '' ? null : Math.max(0, Number(inp.value.replace(',', '.')) || 0); }
        else if (inp.tagName === 'SELECT' || inp.type === 'text') { P[k] = inp.value; }
        else { P[k] = Math.max(0, Number(String(inp.value).replace(',', '.')) || 0); }
        if (P.roll_width_cm - P.margin_left_cm - P.margin_right_cm < 1) { P = Object.assign(P, JSON.parse(old)); inp.value = P[k]; toast('Marges trop grandes pour la largeur du rouleau.', 'warning'); return; }
        if (k === 'cut_mode' || k === 'cut_offset_cm') { HocGeometry.clearCache(); }
        setDirty(true);
        if (geometry) {
          var v = validation(), rotBad = !P.allow_rotation && copies().some(function (c) { return c.pl.r === 90; });
          if (v.overlaps.length || v.outside.length || v.tooClose.length || rotBad) {
            autoNest(true).then(function () { toast('Paramètres modifiés : disposition recalculée.', 'info'); });
          }
        }
        changed();
        if (k === 'roll_width_cm') { fit(); }
      });
    });
    var mat = $('nestMaterial');
    if (mat) {
      mat.addEventListener('change', function () {
        var m = B.materials.filter(function (x) { return String(x.id) === mat.value; })[0];
        if (!m) { return; }
        P.nesting_material_id = Number(m.id);
        ['cost_per_m', 'ink_cost_per_m2', 'print_cost_per_m', 'sale_price_per_m'].forEach(function (k) { P[k] = Number(m[k]); var i = document.querySelector('[data-setting="' + k + '"]'); if (i) { i.value = P[k]; } });
        if (!isSticker || Number(m.roll_width_cm) !== P.roll_width_cm) {
          P.roll_width_cm = Number(m.roll_width_cm);
          var rw = document.querySelector('[data-setting="roll_width_cm"]'); if (rw) { rw.value = P.roll_width_cm; }
          var v = validation(); if (v.outside.length || v.overlaps.length) { autoNest(true); }
          fit();
        }
        setDirty(true); changed();
      });
    }
    var cbox = $('nestCustomerBox');
    if (cbox) {
      cbox.addEventListener('hoc:lookup', function (e) { P.customer_id = e.detail && e.detail.id ? Number(e.detail.id) : null; setDirty(true); });
      var clr = $('nestCustomerClear');
      if (clr) { clr.addEventListener('click', function () { P.customer_id = null; cbox.querySelector('[data-lookup-input]').value = ''; setDirty(true); }); }
    }
  }

  /* ------------------------------------------------------------------
     Enregistrement
     ------------------------------------------------------------------ */
  function payload() {
    var keys = ['name', 'customer_id', 'nesting_material_id', 'roll_width_cm', 'margin_left_cm', 'margin_right_cm', 'margin_top_cm', 'margin_bottom_cm', 'spacing_cm', 'max_length_cm',
      'allow_rotation', 'keep_order', 'strategy', 'cut_mode', 'bleed_cm', 'cut_offset_cm', 'cost_per_m', 'ink_cost_per_m2', 'print_cost_per_m', 'extra_cost', 'sale_price_per_m', 'sale_price', 'notes'];
    var project = {};
    keys.forEach(function (k) { project[k] = typeof P[k] === 'boolean' ? (P[k] ? 1 : 0) : P[k]; });
    return { version: version, project: project, items: items.map(function (it, i) {
      return { id: it.id, name: it.name, width_cm: it.width_cm, height_cm: it.height_cm, quantity: it.quantity, allow_rotation: it.allow_rotation ? 1 : 0, shape: it.shape, sort_order: it.sort_order || i + 1, placements: it.placements };
    }) };
  }
  function save(silent) {
    if (!can.manage || saving) { return Promise.resolve(false); }
    var v = validation();
    if (v.overlaps.length || v.outside.length) { if (!silent) { toast('Disposition invalide (chevauchement ou hors zone) : corrigez-la ou relancez l\'imbrication avant d\'enregistrer.', 'danger'); } return Promise.resolve(false); }
    saving = true;
    var btn = $('nestSave'); btn.disabled = true;
    return HOC.fetchJson(urls.save, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload()) }).then(function (r) {
      version = r.version; P.status = r.status; setDirty(false); updateStatus();
      if (!silent) { toast('Projet enregistré — ' + nf(r.stats.used_length_cm / 100, 2) + ' m, ' + r.stats.placed_copies + ' exemplaire(s).', 'success'); }
      return true;
    }).catch(function (err) { toast(err.message || 'Enregistrement impossible.', 'danger'); return false; })
      .finally(function () { saving = false; btn.disabled = false; });
  }
  setInterval(function () { if (dirty && !drag && !nesting && !busyOn) { save(true); } }, 60000);
  window.addEventListener('beforeunload', function (e) { if (dirty && can.manage) { e.preventDefault(); e.returnValue = ''; } });

  var STATUS = { draft: ['Brouillon', 'secondary'], ready: ['Prêt à imprimer', 'info'], produced: ['Produit', 'success'], archived: ['Archivé', 'dark'] };
  function updateStatus() { var b = $('nestStatus'); if (b && STATUS[P.status]) { b.textContent = STATUS[P.status][0]; b.className = 'badge text-bg-' + STATUS[P.status][1]; } }

  /* ------------------------------------------------------------------
     Envoi des visuels (PNG, SVG, PDF) — conversion d'impression dans le navigateur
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
  function imageFromBlob(blob) {
    return new Promise(function (res, rej) {
      var u = URL.createObjectURL(blob), img = new Image();
      img.onload = function () { res(img); };
      img.onerror = function () { URL.revokeObjectURL(u); rej(new Error('Image illisible.')); };
      img.src = u;
    });
  }
  function canvasBlob(cv) { return new Promise(function (res) { cv.toBlob(function (b) { res(b); }, 'image/png'); }); }
  function rasterSize(wCm, hCm, dpiWanted) {
    var d = dpiWanted, w, h;
    for (;;) {
      w = Math.max(1, Math.round(wCm / 2.54 * d)); h = Math.max(1, Math.round(hCm / 2.54 * d));
      if ((w <= 8000 && h <= 8000 && w * h <= 48e6) || d <= 72) { return { w: w, h: h, dpi: d }; }
      d = Math.floor(d * 0.85);
    }
  }
  function unitToCm(v) {
    var m = /^\s*([0-9.]+)\s*(mm|cm|in|pt|pc|px)?\s*$/i.exec(v || '');
    if (!m) { return 0; }
    var n = Number(m[1]), u = (m[2] || 'px').toLowerCase();
    return { mm: n / 10, cm: n, in: n * 2.54, pt: n / 72 * 2.54, pc: n / 6 * 2.54, px: n / 96 * 2.54 }[u];
  }

  var pdfjsReady = null;
  function pdfjs() {
    if (window.pdfjsLib) { return Promise.resolve(window.pdfjsLib); }
    if (!pdfjsReady) {
      pdfjsReady = new Promise(function (res, rej) {
        var s = document.createElement('script'); s.src = urls.pdfjs; s.async = true;
        s.onload = function () { window.pdfjsLib.GlobalWorkerOptions.workerSrc = urls.pdfjsWorker; res(window.pdfjsLib); };
        s.onerror = function () { pdfjsReady = null; rej(new Error('Lecteur PDF indisponible (connexion à cdn.jsdelivr.net requise).')); };
        document.head.appendChild(s);
      });
    }
    return pdfjsReady;
  }

  /** Prépare un fichier : {file, raster?, w, h} (cm). */
  function prepare(file) {
    return readHead(file, 65536).then(function (head) {
      var isPng = head[0] === 0x89 && head[1] === 0x50 && head[2] === 0x4E && head[3] === 0x47;
      var text = new TextDecoder('utf-8').decode(head.slice(0, 4096));
      if (isPng) {
        return imageFromBlob(file).then(function (img) {
          var d = pngDpi(head) || S.defaultDpi;
          return { file: file, w: img.naturalWidth / d * 2.54, h: img.naturalHeight / d * 2.54 };
        });
      }
      if (text.indexOf('%PDF') === 0) {
        return pdfjs().then(function (lib) { return file.arrayBuffer().then(function (buf) { return lib.getDocument({ data: buf }).promise; }); }).then(function (doc) {
          return doc.getPage(1).then(function (page) {
            var vp1 = page.getViewport({ scale: 1 }), wCm = vp1.width / 72 * 2.54, hCm = vp1.height / 72 * 2.54, rs = rasterSize(wCm, hCm, S.defaultDpi);
            var vp = page.getViewport({ scale: rs.w / vp1.width }), cv = document.createElement('canvas');
            cv.width = Math.round(vp.width); cv.height = Math.round(vp.height);
            return page.render({ canvasContext: cv.getContext('2d'), viewport: vp, background: 'rgba(0,0,0,0)' }).promise
              .then(function () { return canvasBlob(cv); }).then(function (blob) { return { file: file, raster: blob, w: wCm, h: hCm }; });
          });
        });
      }
      if (/<svg[\s>]/i.test(text) || /\.svg$/i.test(file.name)) {
        return file.text().then(function (src) {
          var doc = new DOMParser().parseFromString(src, 'image/svg+xml'), svg = doc.documentElement;
          if (!svg || svg.nodeName.toLowerCase() !== 'svg') { throw new Error('SVG illisible.'); }
          var vb = (svg.getAttribute('viewBox') || '').trim().split(/[\s,]+/).map(Number);
          var wCm = unitToCm(svg.getAttribute('width')), hCm = unitToCm(svg.getAttribute('height'));
          if ((!wCm || !hCm) && vb.length === 4 && vb[2] > 0 && vb[3] > 0) {
            if (wCm && !hCm) { hCm = wCm * vb[3] / vb[2]; } else if (hCm && !wCm) { wCm = hCm * vb[2] / vb[3]; } else { wCm = vb[2] / 96 * 2.54; hCm = vb[3] / 96 * 2.54; }
          }
          if (!wCm || !hCm) { wCm = 10; hCm = 10; }
          if (vb.length !== 4) { svg.setAttribute('viewBox', '0 0 ' + (wCm / 2.54 * 96) + ' ' + (hCm / 2.54 * 96)); }
          var rs = rasterSize(wCm, hCm, S.defaultDpi);
          svg.setAttribute('width', rs.w); svg.setAttribute('height', rs.h);
          svg.setAttribute('preserveAspectRatio', 'none');
          var blob = new Blob([new XMLSerializer().serializeToString(svg)], { type: 'image/svg+xml' });
          return imageFromBlob(blob).then(function (img) {
            var cv = document.createElement('canvas'); cv.width = rs.w; cv.height = rs.h;
            cv.getContext('2d').drawImage(img, 0, 0, rs.w, rs.h);
            return canvasBlob(cv);
          }).then(function (raster) { return { file: file, raster: raster, w: wCm, h: hCm }; });
        });
      }
      throw new Error('« ' + file.name + ' » : format non pris en charge (PNG, SVG ou PDF).');
    });
  }

  function upload(prep, name) {
    return new Promise(function (resolve, reject) {
      var fd = new FormData();
      fd.append('file', prep.file, prep.file.name);
      if (prep.raster) { fd.append('raster', prep.raster, 'impression.png'); }
      fd.append('width_cm', (Math.round(prep.w * 100) / 100).toFixed(2));
      fd.append('height_cm', (Math.round(prep.h * 100) / 100).toFixed(2));
      fd.append('quantity', '1');
      if (name) { fd.append('name', name); }
      var size = prep.file.size + (prep.raster ? prep.raster.size : 0);
      if (size > S.maxUpload) { reject(new Error('« ' + prep.file.name + ' » dépasse la taille d\'envoi autorisée (' + nf(S.maxUpload / 1048576, 0) + ' Mo).')); return; }
      var xhr = new XMLHttpRequest();
      xhr.open('POST', urls.upload);
      xhr.setRequestHeader('X-CSRF-Token', HOC.csrf());
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.upload.onprogress = function (e) { if (e.lengthComputable) { progress(e.loaded / e.total); } };
      xhr.onload = function () {
        var data = null;
        try { data = JSON.parse(xhr.responseText); } catch (x) { /* réponse non JSON */ }
        if (xhr.status >= 200 && xhr.status < 300 && data && data.success) { resolve(data); }
        else { reject(new Error((data && data.message) || (xhr.status === 413 ? 'Fichier trop volumineux pour le serveur.' : 'Envoi impossible (' + xhr.status + ').'))); }
      };
      xhr.onerror = function () { reject(new Error('Connexion interrompue pendant l\'envoi.')); };
      xhr.send(fd);
    });
  }

  function addFiles(files) {
    if (!can.manage) { return; }
    files = Array.prototype.slice.call(files);
    if (!files.length) { return; }
    var ok = 0, i = 0;
    var next = function () {
      if (i >= files.length) {
        busy(false);
        if (ok) { toast(ok + ' visuel(s) ajouté(s) et placé(s).', 'success'); }
        return;
      }
      var f = files[i++];
      busy(true, 'Préparation de « ' + f.name + ' » (' + i + '/' + files.length + ')…');
      prepare(f).then(function (prep) {
        busy(true, 'Envoi de « ' + f.name + ' » (' + i + '/' + files.length + ')…');
        return upload(prep);
      }).then(function (r) {
        var it = normItem(r.item);
        version = r.version;
        pushUndo();
        items.push(it);
        placeMissing([it], true);
        loadImage(it);
        activeItem = it;
        ok++;
        changed();
        if (items.length === 1) { fit(); }
      }).catch(function (err) { toast(err.message || String(err), 'danger'); }).then(next);
    };
    next();
  }

  var fileInput = $('nestFile');
  if (fileInput) { fileInput.addEventListener('change', function () { addFiles(fileInput.files); fileInput.value = ''; }); }
  ['dragenter', 'dragover'].forEach(function (t) {
    stage.addEventListener(t, function (e) { if (can.manage && e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0) { e.preventDefault(); stage.classList.add('is-drop'); } });
  });
  ['dragleave', 'drop'].forEach(function (t) { stage.addEventListener(t, function () { stage.classList.remove('is-drop'); }); });
  stage.addEventListener('drop', function (e) { if (!can.manage) { return; } e.preventDefault(); addFiles(e.dataTransfer.files); });

  /* Gabarit sans fichier */
  var phForm = $('nestPlaceholderForm');
  if (phForm) {
    phForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(phForm);
      HOC.fetchJson(urls.placeholder, { method: 'POST', body: fd }).then(function (r) {
        var it = normItem(r.item); version = r.version;
        pushUndo(); items.push(it); placeMissing([it]); activeItem = it; changed();
        phForm.reset();
        bootstrap.Modal.getOrCreateInstance($('nestPlaceholderModal')).hide();
      }).catch(function (err) { toast(err.message, 'danger'); });
    });
  }

  /* Fichiers de la commande */
  var srcModal = $('nestSourcesModal');
  if (srcModal) {
    srcModal.addEventListener('show.bs.modal', function () {
      var list = $('nestSourcesList');
      list.innerHTML = '<div class="text-center py-3"><span class="spinner-border spinner-border-sm"></span></div>';
      HOC.fetchJson(urls.sources).then(function (r) {
        if (!r.files.length) { list.innerHTML = '<div class="text-body-secondary small">Aucun fichier PNG, SVG ou PDF dans l\'ordre de production ni dans la fiche client.</div>'; return; }
        list.innerHTML = r.files.map(function (f, i) {
          return '<label class="list-group-item d-flex gap-2 align-items-center"><input class="form-check-input" type="checkbox" value="' + i + '" checked>'
            + '<span class="flex-grow-1 text-truncate">' + esc(f.name) + '<small class="d-block text-body-secondary">' + esc(f.label) + ' · ' + nf(f.size / 1024, 0) + ' Ko</small></span></label>';
        }).join('');
        list.dataset.files = JSON.stringify(r.files);
      }).catch(function (err) { list.innerHTML = '<div class="text-danger small">' + esc(err.message) + '</div>'; });
    });
    $('nestSourcesImport').addEventListener('click', function () {
      var list = $('nestSourcesList'), files = JSON.parse(list.dataset.files || '[]');
      var chosen = Array.prototype.map.call(list.querySelectorAll('input:checked'), function (c) { return files[Number(c.value)]; });
      bootstrap.Modal.getOrCreateInstance(srcModal).hide();
      busy(true, 'Récupération des fichiers de la commande…');
      Promise.all(chosen.map(function (f) {
        return fetch(f.url, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) { throw new Error('« ' + f.name + ' » introuvable.'); } return r.blob(); })
          .then(function (b) { return new File([b], f.name, { type: f.mime }); });
      })).then(addFiles).catch(function (err) { busy(false); toast(err.message, 'danger'); });
    });
  }

  /* Visuels : dupliquer / supprimer (serveur) */
  function designAction(act, it) {
    if (act === 'del-design') {
      if (!confirm('Supprimer le visuel « ' + it.name + ' » et ses ' + it.placements.length + ' exemplaire(s) ? Cette action est immédiate.')) { return; }
      HOC.fetchJson(HOC.withId(urls.item, it.id) + '/delete', { method: 'POST' }).then(function (r) {
        version = r.version;
        items.splice(items.indexOf(it), 1);
        undoStack = []; redoStack = [];
        activeItem = null; selection.clear(); changed();
      }).catch(function (err) { toast(err.message, 'danger'); });
    }
    if (act === 'dup-design') {
      HOC.fetchJson(HOC.withId(urls.item, it.id) + '/duplicate', { method: 'POST' }).then(function (r) {
        var n = normItem(r.item); version = r.version;
        n.width_cm = it.width_cm; n.height_cm = it.height_cm; n.quantity = it.quantity; n.allow_rotation = it.allow_rotation; n.shape = it.shape;
        pushUndo(); items.splice(items.indexOf(it) + 1, 0, n);
        items.forEach(function (x, k) { x.sort_order = k + 1; });
        placeMissing([n]); loadImage(n); activeItem = n; selection.clear(); changed();
      }).catch(function (err) { toast(err.message, 'danger'); });
    }
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b || !b.closest('.nest-app')) { return; }
    var act = b.dataset.act;
    if (act === 'autonest') { autoNest(); }
    else if (act === 'save') { save(); }
    else if (act === 'undo') { undo(); }
    else if (act === 'redo') { redo(); }
    else if (act === 'rotate') { rotateSelected(); }
    else if (act === 'duplicate') { duplicateSelected(); }
    else if (act === 'delete') { deleteSelected(); }
    else if (act === 'zoom-in') { zoomAt(1.25, canvas.clientWidth / 2, canvas.clientHeight / 2); }
    else if (act === 'zoom-out') { zoomAt(0.8, canvas.clientWidth / 2, canvas.clientHeight / 2); }
    else if (act === 'fit') { fit(); }
    else if (act === 'fit-all') { fit('all'); }
    else if (act === 'tool-select' || act === 'tool-hand') {
      tool = act === 'tool-hand' ? 'hand' : 'select';
      document.querySelectorAll('[data-act^="tool-"]').forEach(function (x) { x.classList.toggle('active', x.dataset.act === act); });
    }
    else if (act === 'missing') { pushUndo(); placeMissing(items); changed(); }
    else if (act === 'select-all') { selectAll(); }
    else if (act === 'dup-design' || act === 'del-design') {
      var it = activeItem || (selectedCopies()[0] || {}).it;
      if (it) { designAction(act, it); }
    }
    else if (act.indexOf('export-') === 0) { openExport(act.slice(7)); }
  });

  /* ------------------------------------------------------------------
     Exports
     ------------------------------------------------------------------ */
  var exportModal = $('nestExportModal');
  function openExport(format) {
    $('exFormat').value = format;
    $('exScope').value = selection.size ? 'selection' : 'all';
    $('exScope').querySelector('[value="selection"]').disabled = !selection.size;
    updateExportInfo();
    bootstrap.Modal.getOrCreateInstance(exportModal).show();
  }
  function buildJob(scope) {
    var list = copies().filter(function (c) { return scope !== 'selection' || selection.has(c.key); });
    if (!list.length) { throw new Error('Rien à exporter : aucun visuel placé' + (scope === 'selection' ? ' dans la sélection' : '') + '.'); }
    var region;
    if (scope === 'selection') {
      var x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
      list.forEach(function (c) { var r = rectOf(c.it, c.pl); x0 = Math.min(x0, r.x); y0 = Math.min(y0, r.y); x1 = Math.max(x1, r.x + r.w); y1 = Math.max(y1, r.y + r.h); });
      region = { x0: x0, y0: y0, w: round3(x1 - x0), h: round3(y1 - y0) };
    } else {
      region = { x0: 0, y0: 0, w: P.roll_width_cm, h: usedLength() };
    }
    var p = pad(), ops = list.map(function (c) {
      return { item: c.it, img: c.it._img || null, url: c.it.raster_path ? fileUrl(c.it) : null, x: c.pl.x - region.x0, y: c.pl.y - region.y0, r: c.pl.r, w: c.it.width_cm, h: c.it.height_cm, pad: p };
    });
    var cuts = [];
    if (isSticker && P.cut_mode !== 'none') {
      var kiss = [], die = [];
      list.forEach(function (c) {
        var f = fp(c.it), polys = HocGeometry.cutPaths(c.it, c.it.width_cm * 10, c.it.height_cm * 10, P.cut_offset_cm * 10).map(function (poly) {
          return HocGeometry.toRoll(poly, c.pl, p, f.w, f.h).map(function (q) { return [q[0] - region.x0, q[1] - region.y0]; });
        });
        if (P.cut_mode === 'die') { die = die.concat(polys); } else { kiss = kiss.concat(polys); }
        if (P.cut_mode === 'kiss_die') {
          var r = rectOf(c.it, c.pl), a = r.x - region.x0, b = r.y - region.y0;
          die.push([[a, b], [a + r.w, b], [a + r.w, b + r.h], [a, b + r.h]]);
        }
      });
      if (kiss.length) { cuts.push({ spot: S.spotKiss, polys: kiss }); }
      if (die.length) { cuts.push({ spot: S.spotDie, polys: die }); }
    }
    return { width: region.w, length: region.h, ops: ops, cuts: cuts, bleed: isSticker ? P.bleed_cm : 0, count: list.length };
  }
  function updateExportInfo() {
    var f = $('exFormat').value, raster = f === 'png' || f === 'tiff', d = Number($('exDpi').value) || 300;
    $('exDpiRow').classList.toggle('d-none', !raster);
    var info = $('exInfo');
    try {
      var job = buildJob($('exScope').value);
      var txt = 'Taille réelle : <strong>' + nf(job.width, 2) + ' × ' + nf(job.length, 2) + ' cm</strong> · ' + job.count + ' exemplaire(s)';
      if (raster) { txt += '<br>Image : <strong>' + Math.round(job.width / 2.54 * d).toLocaleString('fr-FR') + ' × ' + Math.round(job.length / 2.54 * d).toLocaleString('fr-FR') + ' px</strong> à ' + d + ' dpi'; }
      if (f === 'pdf' || f === 'pdf_cut') { txt += '<br>Page PDF : ' + nf(job.width * HocExport.CM_PT, 2) + ' × ' + nf(job.length * HocExport.CM_PT, 2) + ' pt' + (job.length > 508 ? ' (UserUnit : échelle réelle conservée)' : ''); }
      if ((f === 'pdf_cut' || f === 'svg_cut') && !job.cuts.length) { txt += '<br><span class="text-danger">Aucun trait de découpe : choisissez un mode de découpe (projet sticker).</span>'; }
      if (job.ops.some(function (o) { return o.url && !o.img; })) { txt += '<br><span class="text-warning">Images encore en chargement : patientez quelques secondes.</span>'; }
      info.innerHTML = txt;
    } catch (err) { info.innerHTML = '<span class="text-danger">' + esc(err.message) + '</span>'; }
  }
  if (exportModal) {
    ['exFormat', 'exScope', 'exDpi'].forEach(function (id) { $(id).addEventListener('change', updateExportInfo); });
    $('exDpi').value = S.defaultDpi;
    $('exGo').addEventListener('click', function () {
      var f = $('exFormat').value, scope = $('exScope').value, d = Math.max(36, Math.min(1200, Number($('exDpi').value) || 300)), job;
      try { job = buildJob(scope); } catch (err) { toast(err.message, 'warning'); return; }
      if (job.ops.some(function (o) { return o.url && !o.img; })) { toast('Images encore en chargement : réessayez dans un instant.', 'warning'); return; }
      bootstrap.Modal.getOrCreateInstance(exportModal).hide();
      busy(true, 'Export ' + f.toUpperCase().replace('_', ' ') + ' en cours…');
      var title = P.number + ' — ' + P.name;
      HocExport.run(f, job, { dpi: d, title: title, spotKiss: S.spotKiss, spotDie: S.spotDie, progress: progress }).then(function (r) {
        var ext = { png: 'png', tiff: 'tif', pdf: 'pdf', pdf_cut: 'pdf', svg: 'svg', svg_cut: 'svg' }[f];
        var name = P.number + '-' + (f.indexOf('_cut') > 0 ? 'decoupe-' : '') + nf(job.width, 1).replace(',', '.') + 'x' + nf(job.length, 1).replace(',', '.') + 'cm' + (f === 'png' || f === 'tiff' ? '-' + d + 'dpi' : '') + (scope === 'selection' ? '-selection' : '') + '.' + ext;
        var a = document.createElement('a'); a.href = URL.createObjectURL(r.blob); a.download = name;
        document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 4000);
        window.HOCLastExport = { name: name, size: r.blob.size, px_width: r.px_width || null, px_height: r.px_height || null, blob: r.blob };
        toast('Export prêt : ' + name + ' (' + nf(r.blob.size / 1048576, 2) + ' Mo)', 'success');
        if (can.manage) {
          HOC.fetchJson(urls.export, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ format: f, scope: scope, dpi: f === 'png' || f === 'tiff' ? d : null,
            width_cm: job.width, length_cm: job.length, px_width: r.px_width || null, px_height: r.px_height || null, copies: job.count, file_size: r.blob.size }) }).catch(function () {});
        }
      }).catch(function (err) { toast('Export impossible : ' + (err.message || err), 'danger'); }).finally(function () { busy(false); });
    });
  }

  /* ------------------------------------------------------------------
     Retours visuels
     ------------------------------------------------------------------ */
  var busyOn = false;
  function busy(on, text) {
    busyOn = on;
    var b = $('nestBusy');
    if (!b) { return; }
    b.classList.toggle('d-none', !on);
    if (text) { $('nestBusyText').textContent = text; }
    progress(on ? 0 : 1, !on);
  }
  function progress(f, hide) {
    var bar = $('nestBusyBar');
    if (bar) { bar.style.width = Math.round((f || 0) * 100) + '%'; bar.parentElement.classList.toggle('d-none', !!hide || !(f > 0)); }
  }
  function toast(msg, type) {
    var box = $('nestToasts');
    if (!box) { return; }
    var t = document.createElement('div');
    t.className = 'nest-toast alert alert-' + (type || 'info') + ' shadow-sm py-2 px-3 mb-2 small';
    t.setAttribute('role', 'status');
    t.textContent = msg;
    box.appendChild(t);
    setTimeout(function () { t.classList.add('is-out'); setTimeout(function () { t.remove(); }, 400); }, type === 'danger' ? 8000 : 5000);
  }
  window.HOCNesting = { autoNest: autoNest, save: save, stats: stats, items: items, project: P, copies: copies, validation: validation, select: function (keys) { selection.clear(); keys.forEach(function (k) { selection.add(k); }); request(); } };

  /* ------------------------------------------------------------------
     Démarrage
     ------------------------------------------------------------------ */
  bindSettings();
  window.addEventListener('resize', function () { resize(); });
  if (window.ResizeObserver) { new ResizeObserver(resize).observe(stage); }
  resize(); fit(); changed(true); updateStatus(); setDirty(false);
  new MutationObserver(function () { request(); }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
  if (/[?&]autonest=1/.test(location.search) && !copies().length && items.length) { setTimeout(function () { autoNest(); }, 300); }
})();
