/*
 * SMART STATIONERY — studio de conception.
 * Canevas SVG en millimètres (origine : coin haut-gauche du format fini ; fond perdu autour).
 * Glisser-déposer, poignées de redimensionnement et de rotation, magnétisme (grille, bords, centres, autres éléments),
 * sélection multiple, groupes, alignement / répartition, calques, verrouillage, annuler / rétablir, zoom, règles,
 * recto / verso, champs dynamiques {{…}}, champs personnalisés, enregistrement avec verrou optimiste.
 */
(function () {
  'use strict';
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const root = $('#stStudio');
  if (!root) return;
  const B = JSON.parse($('#stBoot').textContent);
  const T = JSON.parse($('#stText').textContent);
  const P = T.p;
  const NS = 'http://www.w3.org/2000/svg';
  const RO = !!B.readonly;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const clone = (o) => JSON.parse(JSON.stringify(o));
  const r2 = (v) => Math.round(v * 100) / 100;
  const uid = () => 'e' + Math.random().toString(36).slice(2, 10);
  const PT = 0.352778;

  let L = clone(B.layout);
  let side = 0;
  let sel = [];
  let zoom = 1;
  let version = B.version;
  let dirty = false;
  let busy = false;
  const hist = [];
  let fut = [];
  let clip = null;
  const canvas = $('#stCanvas');
  const stage = $('#stStage');
  const opt = { grid: true, snap: true, zones: true, values: true };

  const page = () => L.pages[side] || L.pages[0];
  const els = () => page().elements;
  const byId = (id) => els().find((e) => e.id === id);
  const selected = () => sel.map(byId).filter(Boolean);

  /* ====================================================================== historique */
  function snap() {
    hist.push(JSON.stringify(L));
    if (hist.length > 80) hist.shift();
    fut = [];
    setDirty(true);
  }
  function undo() {
    if (!hist.length) return;
    fut.push(JSON.stringify(L));
    L = JSON.parse(hist.pop());
    if (side >= L.pages.length) side = 0;
    sel = sel.filter((id) => byId(id));
    setDirty(true);
    renderAll();
  }
  function redo() {
    if (!fut.length) return;
    hist.push(JSON.stringify(L));
    L = JSON.parse(fut.pop());
    setDirty(true);
    renderAll();
  }
  function setDirty(v) {
    dirty = v;
    state(v ? T.unsaved : '');
  }
  function state(msg, cls) {
    const s = $('#stState');
    s.textContent = msg || '';
    s.className = 'st-state' + (cls ? ' text-' + cls : '');
  }

  /* ====================================================================== valeurs de champ */
  function colorOf(c) {
    if (!c) return 'none';
    if (c === 'brand') return B.company.brand || '#1f3a93';
    if (c === 'brand2') return B.company.brand2 || '#f39c12';
    return c;
  }
  function resolve(text) {
    if (!opt.values) return text;
    const vals = Object.assign({}, B.values, { page: String(side + 1), pages: String(L.pages.length) });
    Object.entries(L.fields || {}).forEach(([k, f]) => { vals[k] = f.default || ''; });
    return String(text).split(/\r?\n/).map((line) => {
      let empty = false;
      const r = line.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/g, (m, k) => {
        if (!(k in vals)) return m;
        const v = vals[k] == null ? '' : String(vals[k]);
        if (v.trim() === '') empty = true;
        return v;
      });
      return empty ? tidy(r) : r;
    }).join('\n');
  }
  // Même règle que StationeryLayout::tidy() côté PDF : supprime « IF : » ou « — » orphelins.
  function tidy(line) {
    const parts = line.split(/(\s+[·—|•]\s+|\s*[·—|•]\s*$|^\s*[·—|•]\s*)/u);
    let out = '', sep = '';
    for (let i = 0; i < parts.length; i += 2) {
      const seg = (parts[i] || '').trim();
      if (seg !== '' && !/^[^:]{1,24}:$/u.test(seg)) out += (out === '' ? '' : (sep || ' · ')) + seg;
      if (parts[i + 1] !== undefined && parts[i + 1].trim() !== '') sep = ' ' + parts[i + 1].trim() + ' ';
    }
    return out;
  }
  const isRtl = (s, dir) => dir === 'rtl' || (dir !== 'ltr' && /[\u0600-\u06FF]/.test(s) && !/^[\s\P{L}]*\p{Script=Latin}/u.test(s));

  /* ====================================================================== rendu */
  function svg(tag, attrs, parent) {
    const n = document.createElementNS(NS, tag);
    Object.entries(attrs || {}).forEach(([k, v]) => { if (v !== null && v !== undefined) n.setAttribute(k, v); });
    if (parent) parent.appendChild(n);
    return n;
  }
  const measure = (() => {
    const c = document.createElement('canvas').getContext('2d');
    return (txt, sizeMm, bold, fam) => { c.font = (bold ? 'bold ' : '') + '100px ' + fam; return c.measureText(txt).width / 100 * sizeMm; };
  })();
  const FAM = { sans: "'DejaVu Sans', 'Noto Sans Arabic', Arial, sans-serif", serif: "'DejaVu Serif', 'Noto Naskh Arabic', serif", mono: "'DejaVu Sans Mono', monospace" };
  function family(f) {
    if (FAM[f]) return FAM[f];
    return "'" + f + "', " + FAM.sans;
  }
  function wrap(text, maxW, size, bold, fam) {
    const out = [];
    String(text).split(/\r?\n/).forEach((para) => {
      let line = '';
      para.split(/\s+/).forEach((w) => {
        const t = line ? line + ' ' + w : w;
        if (line && measure(t, size, bold, fam) > maxW) { out.push(line); line = w; } else line = t;
      });
      out.push(line);
    });
    return out;
  }
  function drawText(g, e, txt, p) {
    if (p.upper) txt = txt.toUpperCase();
    const fam = family(p.font || 'sans');
    let size = p.size * PT;
    const pad = p.pad || 0;
    const rtl = isRtl(txt, p.dir);
    let lines = wrap(txt, e.w - 2 * pad, size, p.bold, fam);
    if (p.fit) {
      while (size > 1 && (lines.length * size * p.lh > e.h - 2 * pad || lines.some((l) => measure(l, size, p.bold, fam) > e.w - 2 * pad))) {
        size *= 0.93;
        lines = wrap(txt, e.w - 2 * pad, size, p.bold, fam);
      }
    }
    const lh = size * (p.lh || 1.2);
    const total = lines.length * lh;
    const y0 = p.valign === 'middle' ? e.y + (e.h - total) / 2 : p.valign === 'bottom' ? e.y + e.h - total - pad : e.y + pad;
    let align = p.align === 'start' ? (rtl ? 'right' : 'left') : p.align;
    let anchor = align === 'center' ? 'middle' : align === 'right' ? 'end' : 'start';
    const tx = align === 'center' ? e.x + e.w / 2 : align === 'right' ? e.x + e.w - pad : e.x + pad;
    if (rtl && anchor !== 'middle') anchor = anchor === 'start' ? 'end' : 'start';
    const t = svg('text', { 'font-family': fam, 'font-size': size, fill: colorOf(p.color), 'font-weight': p.bold ? 'bold' : null, 'font-style': p.italic ? 'italic' : null,
      'text-anchor': anchor, direction: rtl ? 'rtl' : null }, g);
    lines.forEach((l, i) => { const s = svg('tspan', { x: tx, y: y0 + i * lh + size * 0.8 }, t); s.textContent = l; });
    if (p.fit && t.getComputedTextLength) {
      // Mesure réelle après rendu : le canvas peut résoudre une autre police que le SVG.
      let real = 0;
      try { t.querySelectorAll('tspan').forEach((s) => { real = Math.max(real, s.getComputedTextLength()); }); } catch (err) { real = 0; }
      const max = e.w - 2 * pad;
      if (real > max && real > 0) {
        const k = max / real * 0.98, ns = size * k;
        t.setAttribute('font-size', ns);
        const nlh = ns * (p.lh || 1.2), ntot = lines.length * nlh;
        const ny0 = p.valign === 'middle' ? e.y + (e.h - ntot) / 2 : p.valign === 'bottom' ? e.y + e.h - ntot - pad : e.y + pad;
        t.querySelectorAll('tspan').forEach((s, i) => s.setAttribute('y', ny0 + i * nlh + ns * 0.8));
      }
    }
  }
  function drawEl(e) {
    const p = e.props;
    const g = svg('g', { class: 'el' + (e.locked ? ' locked' : ''), 'data-id': e.id });
    if (e.rot) g.setAttribute('transform', 'rotate(' + e.rot + ' ' + (e.x + e.w / 2) + ' ' + (e.y + e.h / 2) + ')');
    svg('rect', { x: e.x, y: e.y, width: e.w, height: e.h, fill: 'transparent' }, g); // zone de clic
    const dash = (d, w) => (d === 'dashed' ? Math.max(1, w * 6) + ' ' + Math.max(0.8, w * 4) : d === 'dotted' ? Math.max(0.2, w) + ' ' + Math.max(0.6, w * 2.5) : null);
    switch (e.type) {
      case 'rect':
        svg('rect', { x: e.x, y: e.y, width: e.w, height: e.h, rx: p.radius, fill: colorOf(p.fill), stroke: colorOf(p.stroke), 'stroke-width': p.stroke ? p.stroke_w : 0, 'stroke-dasharray': dash(p.dash, p.stroke_w) }, g);
        break;
      case 'ellipse':
        svg('ellipse', { cx: e.x + e.w / 2, cy: e.y + e.h / 2, rx: e.w / 2, ry: e.h / 2, fill: colorOf(p.fill), stroke: colorOf(p.stroke), 'stroke-width': p.stroke ? p.stroke_w : 0 }, g);
        break;
      case 'line':
        if (p.orient === 'v') svg('line', { x1: e.x + e.w / 2, y1: e.y, x2: e.x + e.w / 2, y2: e.y + e.h, stroke: colorOf(p.stroke), 'stroke-width': p.stroke_w, 'stroke-dasharray': dash(p.dash, p.stroke_w) }, g);
        else svg('line', { x1: e.x, y1: e.y + e.h / 2, x2: e.x + e.w, y2: e.y + e.h / 2, stroke: colorOf(p.stroke), 'stroke-width': p.stroke_w, 'stroke-dasharray': dash(p.dash, p.stroke_w) }, g);
        break;
      case 'text':
        if (p.bg || p.border) svg('rect', { x: e.x, y: e.y, width: e.w, height: e.h, rx: p.radius, fill: colorOf(p.bg), stroke: colorOf(p.border), 'stroke-width': p.border ? p.border_w : 0 }, g);
        drawText(g, e, resolve(p.text), p);
        break;
      case 'image': {
        let href = null;
        if (p.src === 'logo') href = B.logoUrl || null;
        else if (p.src && p.src.startsWith('asset:')) href = B.urls.assetShow + (B.urls.assetShow.includes('?') ? '&' : '?') + 'f=' + encodeURIComponent(p.src.slice(6));
        if (href) {
          const ax = { left: 'xMin', center: 'xMid', right: 'xMax' }[p.align] || 'xMid';
          svg('image', { x: e.x, y: e.y, width: e.w, height: e.h, href, preserveAspectRatio: p.fit === 'stretch' ? 'none' : ax + 'YMid ' + (p.fit === 'cover' ? 'slice' : 'meet') }, g);
        } else {
          svg('rect', { x: e.x, y: e.y, width: e.w, height: e.h, fill: '#f1f3f5', stroke: '#adb5bd', 'stroke-width': 0.2, 'stroke-dasharray': '1 1' }, g);
          drawText(g, e, p.src === 'logo' ? (B.company.name || 'LOGO') : 'IMAGE', { size: Math.max(5, Math.min(18, e.h / PT * 0.3)), bold: true, color: 'brand', align: 'center', valign: 'middle', lh: 1.1, font: 'sans', dir: 'auto', pad: 0 });
        }
        if (p.border) svg('rect', { x: e.x, y: e.y, width: e.w, height: e.h, rx: p.radius, fill: 'none', stroke: colorOf(p.border), 'stroke-width': p.border_w }, g);
        break;
      }
      case 'qrcode': {
        const s = Math.min(e.w, e.h), ox = e.x + (e.w - s) / 2, oy = e.y + (e.h - s) / 2, m = s / 21;
        const c = colorOf(p.color);
        [[0, 0], [14, 0], [0, 14]].forEach(([cx, cy]) => {
          svg('rect', { x: ox + cx * m, y: oy + cy * m, width: 7 * m, height: 7 * m, fill: c }, g);
          svg('rect', { x: ox + (cx + 1) * m, y: oy + (cy + 1) * m, width: 5 * m, height: 5 * m, fill: '#fff' }, g);
          svg('rect', { x: ox + (cx + 2) * m, y: oy + (cy + 2) * m, width: 3 * m, height: 3 * m, fill: c }, g);
        });
        let seed = 7;
        for (let i = 0; i < 21; i++) for (let j = 0; j < 21; j++) {
          if ((i < 8 && j < 8) || (i > 12 && j < 8) || (i < 8 && j > 12)) continue;
          seed = (seed * 9301 + 49297) % 233280;
          if (seed / 233280 > 0.55) svg('rect', { x: ox + i * m, y: oy + j * m, width: m, height: m, fill: c }, g);
        }
        break;
      }
      case 'barcode': {
        const th = p.text ? Math.min(3.6, e.h * 0.3) : 0;
        const c = colorOf(p.color);
        let x = e.x + e.w * 0.05, seed = 3;
        while (x < e.x + e.w * 0.95) {
          seed = (seed * 9301 + 49297) % 233280;
          const bw = (1 + (seed % 3)) * e.w / 160;
          svg('rect', { x, y: e.y, width: bw, height: e.h - th, fill: c }, g);
          x += bw * 2.2;
        }
        if (p.text) { const t = svg('text', { x: e.x + e.w / 2, y: e.y + e.h - th * 0.15, 'font-size': th * 0.8, 'text-anchor': 'middle', 'font-family': 'monospace' }, g); t.textContent = resolve(p.content); }
        break;
      }
      case 'table': {
        const sum = p.columns.reduce((a, c) => a + c.w, 0) || 1;
        const th = p.header_h, rh = p.row_h, H = th + p.rows * rh;
        if (p.header_bg) svg('rect', { x: e.x, y: e.y, width: e.w, height: th, fill: colorOf(p.header_bg) }, g);
        if (p.stripe) for (let r = 1; r < p.rows; r += 2) svg('rect', { x: e.x, y: e.y + th + r * rh, width: e.w, height: rh, fill: colorOf(p.stripe) }, g);
        let cx = e.x;
        p.columns.forEach((c, i) => {
          const cw = e.w * c.w / sum;
          drawText(g, { x: cx, y: e.y, w: cw, h: th }, c.label, { size: p.size, bold: true, color: p.header_color, align: 'center', valign: 'middle', lh: 1, font: p.font, dir: 'auto', pad: 0.5 });
          if (i) svg('line', { x1: cx, y1: e.y, x2: cx, y2: e.y + H, stroke: colorOf(p.border), 'stroke-width': p.border_w }, g);
          cx += cw;
        });
        for (let r = 0; r <= p.rows; r++) svg('line', { x1: e.x, y1: e.y + th + r * rh, x2: e.x + e.w, y2: e.y + th + r * rh, stroke: colorOf(p.border), 'stroke-width': p.border_w * 0.6, 'stroke-dasharray': p.row_lines === 'dotted' && r && r < p.rows ? '0.3 0.8' : null }, g);
        svg('rect', { x: e.x, y: e.y, width: e.w, height: H, fill: 'none', stroke: colorOf(p.border), 'stroke-width': p.border_w }, g);
        break;
      }
    }
    return g;
  }

  function render() {
    const pg = L.page, b = pg.bleed;
    canvas.innerHTML = '';
    canvas.setAttribute('viewBox', (-b) + ' ' + (-b) + ' ' + (pg.w + 2 * b) + ' ' + (pg.h + 2 * b));
    const pxPerMm = 3.7795 * zoom;
    canvas.setAttribute('width', (pg.w + 2 * b) * pxPerMm);
    canvas.setAttribute('height', (pg.h + 2 * b) * pxPerMm);
    svg('rect', { x: -b, y: -b, width: pg.w + 2 * b, height: pg.h + 2 * b, fill: page().bg ? colorOf(page().bg) : '#ffffff' }, canvas);
    if (opt.grid) {
      const g = svg('g', { class: 'grid' }, canvas);
      for (let x = 0; x <= pg.w; x += 5) svg('line', { x1: x, y1: 0, x2: x, y2: pg.h, 'stroke-width': x % 10 ? 0.08 : 0.15 }, g);
      for (let y = 0; y <= pg.h; y += 5) svg('line', { x1: 0, y1: y, x2: pg.w, y2: y, 'stroke-width': y % 10 ? 0.08 : 0.15 }, g);
    }
    els().forEach((e) => { if (!e.hidden) canvas.appendChild(drawEl(e)); });
    if (opt.zones) {
      svg('rect', { class: 'zone-bleed', x: 0, y: 0, width: pg.w, height: pg.h }, canvas);
      if (pg.safe > 0) svg('rect', { class: 'zone-safe', x: pg.safe, y: pg.safe, width: pg.w - 2 * pg.safe, height: pg.h - 2 * pg.safe }, canvas);
    }
    // Cartes NFC : zones antenne / puce (fabrication), non imprimées
    (B.nfcZones || []).filter((z) => z.side === side).forEach((z) => {
      const g = svg('g', { class: 'nfc-zone', 'pointer-events': 'none' }, canvas);
      const round = z.kind === 'antenna_zone' || z.kind === 'chip_zone';
      svg(round ? 'ellipse' : 'rect', round ? { cx: z.x + z.w / 2, cy: z.y + z.h / 2, rx: z.w / 2, ry: z.h / 2 } : { x: z.x, y: z.y, width: z.w, height: z.h },
        g).setAttribute('style', 'fill:rgba(255,106,0,.08);stroke:#ff6a00;stroke-width:.35;stroke-dasharray:1.2 .8');
      const t = svg('text', { x: z.x + z.w / 2, y: z.y + z.h / 2 + 1, 'text-anchor': 'middle' }, g);
      t.setAttribute('style', 'font-size:2.4px;fill:#c2410c;font-family:sans-serif');
      t.textContent = (B.nfcLabels && B.nfcLabels[z.kind]) || z.kind;
    });
    drawSelection();
    rulers();
  }

  function bbox(list) {
    const xs = [], ys = [];
    list.forEach((e) => {
      const a = (e.rot || 0) * Math.PI / 180, cx = e.x + e.w / 2, cy = e.y + e.h / 2;
      [[e.x, e.y], [e.x + e.w, e.y], [e.x, e.y + e.h], [e.x + e.w, e.y + e.h]].forEach(([x, y]) => {
        const dx = x - cx, dy = y - cy;
        xs.push(cx + dx * Math.cos(a) - dy * Math.sin(a));
        ys.push(cy + dx * Math.sin(a) + dy * Math.cos(a));
      });
    });
    const x = Math.min(...xs), y = Math.min(...ys);
    return { x, y, w: Math.max(...xs) - x, h: Math.max(...ys) - y };
  }

  function drawSelection() {
    const list = selected();
    if (!list.length) return;
    const hs = 1.6 / zoom;
    if (list.length === 1) {
      const e = list[0];
      const g = svg('g', e.rot ? { transform: 'rotate(' + e.rot + ' ' + (e.x + e.w / 2) + ' ' + (e.y + e.h / 2) + ')' } : {}, canvas);
      svg('rect', { class: 'sel-box', x: e.x, y: e.y, width: e.w, height: e.h, 'stroke-width': 0.35 / zoom }, g);
      if (!e.locked && !RO) {
        [['nw', e.x, e.y], ['ne', e.x + e.w, e.y], ['sw', e.x, e.y + e.h], ['se', e.x + e.w, e.y + e.h], ['e', e.x + e.w, e.y + e.h / 2], ['s', e.x + e.w / 2, e.y + e.h]].forEach(([k, x, y]) => {
          svg('rect', { class: 'handle', 'data-h': k, x: x - hs / 2, y: y - hs / 2, width: hs, height: hs, 'stroke-width': 0.25 / zoom }, g);
        });
        svg('line', { x1: e.x + e.w / 2, y1: e.y, x2: e.x + e.w / 2, y2: e.y - 5 / zoom, stroke: '#0d6efd', 'stroke-width': 0.25 / zoom }, g);
        svg('circle', { class: 'handle rot', 'data-h': 'rot', cx: e.x + e.w / 2, cy: e.y - 5 / zoom, r: hs * 0.6 }, g);
      }
    } else {
      const bb = bbox(list);
      list.forEach((e) => svg('rect', { class: 'sel-box', x: e.x, y: e.y, width: e.w, height: e.h, 'stroke-width': 0.2 / zoom, transform: e.rot ? 'rotate(' + e.rot + ' ' + (e.x + e.w / 2) + ' ' + (e.y + e.h / 2) + ')' : null }, canvas));
      svg('rect', { class: 'sel-box', x: bb.x, y: bb.y, width: bb.w, height: bb.h, 'stroke-width': 0.4 / zoom }, canvas);
    }
  }

  function rulers() {
    const pg = L.page, b = pg.bleed, k = 3.7795 * zoom;
    const step = zoom < 0.6 ? 20 : zoom < 1.5 ? 10 : 5;
    const h = $('#stRulerH'), v = $('#stRulerV');
    h.style.width = ((pg.w + 2 * b) * k) + 'px';
    v.style.height = ((pg.h + 2 * b) * k) + 'px';
    let hh = '', vv = '';
    for (let mm = 0; mm <= pg.w; mm += step) hh += '<b class="' + (mm % (step * 2) ? '' : 'lbl') + '" style="left:' + ((mm + b) * k) + 'px">' + (mm % (step * 2) ? '' : mm) + '</b>';
    for (let mm = 0; mm <= pg.h; mm += step) vv += '<b class="' + (mm % (step * 2) ? '' : 'lbl') + '" style="top:' + ((mm + b) * k) + 'px">' + (mm % (step * 2) ? '' : mm) + '</b>';
    h.innerHTML = hh;
    v.innerHTML = vv;
    $('#stZoomVal').textContent = Math.round(zoom * 100) + '%';
  }

  /* ====================================================================== panneaux */
  function pagesBar() {
    const bar = $('#stPages');
    bar.innerHTML = L.pages.map((p, i) => '<button class="btn ' + (i === side ? 'btn-primary' : 'btn-outline-secondary') + '" data-side="' + i + '">' + esc(i ? T.verso : T.recto) + '</button>').join('');
    $$('button', bar).forEach((b) => b.addEventListener('click', () => { side = +b.dataset.side; sel = []; renderAll(); }));
  }

  function fieldsPanel() {
    const box = $('#stFields');
    const keys = B.fields.concat(Object.keys(L.fields || {}));
    box.innerHTML = keys.map((k) => '<button type="button" data-field="' + esc(k) + '" title="{{' + esc(k) + '}}">' + esc((B.labels.fields || {})[k] || (L.fields[k] && L.fields[k].label) || k) + '</button>').join('');
    $$('button', box).forEach((b) => b.addEventListener('click', () => insertField(b.dataset.field)));
    const cf = $('#stCustomFields');
    cf.innerHTML = Object.entries(L.fields || {}).map(([k, f]) => '<div class="border rounded p-2 mb-1 small" data-cf="' + esc(k) + '"><div class="d-flex justify-content-between"><code>{{' + esc(k) + '}}</code>'
      + (RO ? '' : '<button class="btn btn-sm btn-link text-danger p-0" data-cf-del aria-label="' + esc(P.delete) + '"><i class="bi bi-x-lg"></i></button>') + '</div>'
      + '<input class="form-control form-control-sm mt-1" data-cf-k="label" placeholder="' + esc(P.label) + '" value="' + esc(f.label) + '"' + (RO ? ' readonly' : '') + '>'
      + '<input class="form-control form-control-sm mt-1" dir="rtl" data-cf-k="label_ar" placeholder="' + esc(P.label_ar) + '" value="' + esc(f.label_ar || '') + '"' + (RO ? ' readonly' : '') + '>'
      + '<input class="form-control form-control-sm mt-1" data-cf-k="default" placeholder="' + esc(P.default) + '" value="' + esc(f.default || '') + '"' + (RO ? ' readonly' : '') + '>'
      + '<label class="form-check mt-1"><input class="form-check-input" type="checkbox" data-cf-k="portal"' + (f.portal ? ' checked' : '') + (RO ? ' disabled' : '') + '> ' + esc(P.portal) + '</label></div>').join('');
    $$('[data-cf]', cf).forEach((row) => {
      const k = row.dataset.cf;
      $$('[data-cf-k]', row).forEach((inp) => inp.addEventListener('change', () => {
        snap();
        L.fields[k][inp.dataset.cfK] = inp.type === 'checkbox' ? inp.checked : inp.value;
        render();
        if (inp.dataset.cfK === 'label') fieldsPanel();
      }));
      const del = $('[data-cf-del]', row);
      if (del) del.addEventListener('click', () => { snap(); delete L.fields[k]; fieldsPanel(); render(); });
    });
  }

  function insertField(k) {
    if (RO) return;
    const tag = '{{' + k + '}}';
    const list = selected();
    if (list.length === 1 && list[0].type === 'text') {
      const ta = $('#stProps textarea[data-p="text"]');
      snap();
      if (ta) {
        const s = ta.selectionStart ?? ta.value.length;
        ta.value = ta.value.slice(0, s) + tag + ta.value.slice(ta.selectionEnd ?? s);
        list[0].props.text = ta.value;
      } else list[0].props.text += tag;
      render();
      return;
    }
    if (list.length === 1 && (list[0].type === 'qrcode' || list[0].type === 'barcode')) { snap(); list[0].props.content = tag; renderAll(); return; }
    add('text', { text: tag });
  }

  function layersPanel() {
    const ul = $('#stLayers');
    const list = els().slice().reverse();
    ul.innerHTML = list.map((e) => {
      const lbl = e.name || (e.type === 'text' ? String(e.props.text || '').slice(0, 28) : '') || T.types[e.type];
      return '<li data-id="' + esc(e.id) + '" class="' + (sel.includes(e.id) ? 'sel' : '') + '"><i class="bi ' + ({ text: 'bi-fonts', rect: 'bi-square', ellipse: 'bi-circle', line: 'bi-dash-lg', image: 'bi-image', qrcode: 'bi-qr-code', barcode: 'bi-upc', table: 'bi-table' }[e.type]) + '"></i>'
        + '<span>' + esc(lbl) + (e.group ? ' <small class="text-body-secondary">⛓</small>' : '') + '</span>'
        + '<button data-act="hide" title="' + esc(P.hidden) + '"><i class="bi ' + (e.hidden ? 'bi-eye-slash' : 'bi-eye') + '"></i></button>'
        + '<button data-act="lock" title="' + esc(P.locked) + '"><i class="bi ' + (e.locked ? 'bi-lock-fill' : 'bi-unlock') + '"></i></button></li>';
    }).join('');
    $$('li', ul).forEach((li) => {
      li.addEventListener('click', (ev) => {
        const act = ev.target.closest('button') && ev.target.closest('button').dataset.act;
        const e = byId(li.dataset.id);
        if (act && !RO) { snap(); if (act === 'hide') e.hidden = !e.hidden; else e.locked = !e.locked; renderAll(); return; }
        select(li.dataset.id, ev.shiftKey);
      });
    });
  }

  function field(label, html, col) {
    return '<div class="col-' + (col || 6) + ' mb-1"><label class="d-block">' + esc(label) + '</label>' + html + '</div>';
  }
  const inp = (k, v, type, extra) => '<input class="form-control" data-p="' + k + '" type="' + (type || 'number') + '" value="' + esc(v ?? '') + '"' + (type === 'number' || !type ? ' step="0.1"' : '') + (extra || '') + (RO ? ' readonly' : '') + '>';
  const chk = (k, v, label) => '<label class="form-check form-check-inline small"><input class="form-check-input" type="checkbox" data-p="' + k + '"' + (v ? ' checked' : '') + (RO ? ' disabled' : '') + '> ' + esc(label) + '</label>';
  const sel_ = (k, v, opts) => '<select class="form-select" data-p="' + k + '"' + (RO ? ' disabled' : '') + '>' + opts.map((o) => '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(v) ? ' selected' : '') + '>' + esc(o[1]) + '</option>').join('') + '</select>';
  function colorInput(k, v, allowNone) {
    const special = v === 'brand' || v === 'brand2' || !v;
    return '<div class="input-group input-group-sm"><input type="color" class="form-control form-control-color" data-pc="' + k + '" value="' + esc(special ? (colorOf(v) === 'none' ? '#ffffff' : colorOf(v)) : v) + '"' + (RO ? ' disabled' : '') + '>'
      + '<select class="form-select" data-pk="' + k + '"' + (RO ? ' disabled' : '') + '><option value="custom"' + (!special ? ' selected' : '') + '>' + esc(P.custom) + '</option><option value="brand"' + (v === 'brand' ? ' selected' : '') + '>' + esc(P.brand)
      + '</option><option value="brand2"' + (v === 'brand2' ? ' selected' : '') + '>' + esc(P.brand2) + '</option>' + (allowNone ? '<option value=""' + (!v ? ' selected' : '') + '>' + esc(P.none) + '</option>' : '') + '</select></div>';
  }
  const fonts = () => [['sans', P.sans], ['serif', P.serif], ['mono', P.mono]].concat((B.fonts || []).map((f) => [f.key, f.name]));

  function propsPanel() {
    const box = $('#stProps');
    const list = selected();
    let h = '';
    if (!list.length) {
      const pg = L.page;
      h += '<h4>' + esc(P.page) + '</h4><div class="row">'
        + field(P.format, sel_('page.format', pg.format, Object.keys(B.formats).map((f) => [f, f]).concat([['custom', P.custom]])), 12)
        + field(P.width + ' (mm)', inp('page.w', pg.w, 'number', pg.format !== 'custom' ? ' disabled' : ''))
        + field(P.height + ' (mm)', inp('page.h', pg.h, 'number', pg.format !== 'custom' ? ' disabled' : ''))
        + field(P.orientation, sel_('page.orientation', pg.orientation, [['portrait', P.portrait], ['landscape', P.landscape]]))
        + field(P.sides, sel_('page.sides', pg.sides, [[1, P.one_side], [2, P.two_sides]]))
        + field(P.bleed + ' (mm)', inp('page.bleed', pg.bleed)) + field(P.safe + ' (mm)', inp('page.safe', pg.safe))
        + field(P.page_bg, colorInput('page.bg', page().bg, true), 12)
        + '<div class="col-12">' + chk('page.page_numbers', pg.page_numbers, P.page_numbers) + chk('page.crop_marks', pg.crop_marks, P.crop_marks) + '</div></div>'
        + '<h4>' + esc(P.qr_content) + '</h4>' + '<input class="form-control" data-p="qr_content" value="' + esc(L.qr_content) + '"' + (RO ? ' readonly' : '') + '>'
        + '<h4>' + esc(P.barcode_content) + '</h4>' + '<input class="form-control" data-p="barcode_content" value="' + esc(L.barcode_content) + '"' + (RO ? ' readonly' : '') + '>';
      if (B.medical) h += '<div class="st-medical mt-3 small">' + esc(B.medicalText || '') + '</div>';
      box.innerHTML = h;
      bindProps(box, null);
      return;
    }
    if (list.length > 1) {
      h += '<h4>' + esc(P.multi) + ' (' + list.length + ')</h4>';
    } else {
      const e = list[0];
      h += '<h4>' + esc(T.types[e.type]) + '</h4><div class="row">'
        + field(P.name, inp('name', e.name, 'text', ' maxlength="60"'), 12)
        + field('X (mm)', inp('x', e.x)) + field('Y (mm)', inp('y', e.y)) + field(P.w + ' (mm)', inp('w', e.w)) + field(P.h + ' (mm)', inp('h', e.h))
        + field(P.rot + ' (°)', inp('rot', e.rot)) + '<div class="col-6 d-flex align-items-end">' + chk('locked', e.locked, P.locked) + '</div></div>';
      h += typeProps(e);
    }
    if (!RO) {
      h += '<h4>' + esc(P.align_title) + '</h4><div class="btn-group btn-group-sm flex-wrap mb-1">'
        + [['left', 'bi-align-start'], ['hcenter', 'bi-align-center'], ['right', 'bi-align-end'], ['top', 'bi-align-top'], ['vcenter', 'bi-align-middle'], ['bottom', 'bi-align-bottom']]
          .map(([k, i]) => '<button class="btn btn-outline-secondary" data-align="' + k + '" title="' + esc(P[k === 'hcenter' || k === 'vcenter' ? 'center' : k] || k) + '"><i class="bi ' + i + '"></i></button>').join('') + '</div>'
        + (list.length > 2 ? '<div class="btn-group btn-group-sm mb-1"><button class="btn btn-outline-secondary" data-dist="h" title="' + esc(P.distribute) + ' ↔"><i class="bi bi-distribute-horizontal"></i></button><button class="btn btn-outline-secondary" data-dist="v" title="' + esc(P.distribute) + ' ↕"><i class="bi bi-distribute-vertical"></i></button></div>' : '')
        + '<div class="d-flex flex-wrap gap-1 mt-2">'
        + '<button class="btn btn-sm btn-outline-secondary" data-cmd="front" title="' + esc(P.front) + '"><i class="bi bi-front"></i></button>'
        + '<button class="btn btn-sm btn-outline-secondary" data-cmd="forward" title="' + esc(P.forward) + '"><i class="bi bi-chevron-up"></i></button>'
        + '<button class="btn btn-sm btn-outline-secondary" data-cmd="backward" title="' + esc(P.backward) + '"><i class="bi bi-chevron-down"></i></button>'
        + '<button class="btn btn-sm btn-outline-secondary" data-cmd="back" title="' + esc(P.back) + '"><i class="bi bi-back"></i></button>'
        + (list.length > 1 ? '<button class="btn btn-sm btn-outline-secondary" data-cmd="group" title="' + esc(P.group) + ' (Ctrl+G)"><i class="bi bi-collection"></i></button>' : '')
        + (list.some((e) => e.group) ? '<button class="btn btn-sm btn-outline-secondary" data-cmd="ungroup" title="' + esc(P.ungroup) + '"><i class="bi bi-x-diamond"></i></button>' : '')
        + '<button class="btn btn-sm btn-outline-secondary" data-cmd="dup" title="' + esc(P.duplicate) + ' (Ctrl+D)"><i class="bi bi-copy"></i></button>'
        + '<button class="btn btn-sm btn-outline-danger" data-cmd="del" title="' + esc(P.delete) + '"><i class="bi bi-trash"></i></button></div>';
    }
    box.innerHTML = h;
    bindProps(box, list.length === 1 ? list[0] : null);
  }

  function typeProps(e) {
    const p = e.props;
    let h = '<h4>' + esc(P.element) + '</h4><div class="row">';
    const textCommon = () => field(P.font, sel_('props.font', p.font, fonts()), 12) + field(P.size + ' (pt)', inp('props.size', p.size)) + field(P.lh, inp('props.lh', p.lh))
      + field(P.color, colorInput('props.color', p.color, false), 12)
      + field(P.align, sel_('props.align', p.align, [['left', P.left], ['center', P.center], ['right', P.right], ['start', P.start]]))
      + field(P.valign, sel_('props.valign', p.valign, [['top', P.top], ['middle', P.middle], ['bottom', P.bottom]]))
      + field(P.dir, sel_('props.dir', p.dir, [['auto', P.auto], ['ltr', P.ltr], ['rtl', P.rtl]])) + field(P.pad + ' (mm)', inp('props.pad', p.pad))
      + '<div class="col-12">' + chk('props.bold', p.bold, P.bold) + chk('props.italic', p.italic, P.italic) + chk('props.upper', p.upper, P.upper) + chk('props.fit', p.fit, P.fit) + '</div>';
    switch (e.type) {
      case 'text':
        h += '<div class="col-12 mb-1"><label class="d-block">' + esc(P.text) + '</label><textarea class="form-control" data-p="props.text" dir="auto"' + (RO ? ' readonly' : '') + '>' + esc(p.text) + '</textarea>'
          + '<small class="text-body-secondary">' + esc(P.insert_field) + '</small></div>' + textCommon()
          + field(P.bg, colorInput('props.bg', p.bg, true), 12) + field(P.border, colorInput('props.border', p.border, true), 12)
          + field(P.border_w, inp('props.border_w', p.border_w)) + field(P.radius, inp('props.radius', p.radius));
        break;
      case 'rect':
        h += field(P.fill, colorInput('props.fill', p.fill, true), 12) + field(P.stroke, colorInput('props.stroke', p.stroke, true), 12) + field(P.stroke_w, inp('props.stroke_w', p.stroke_w))
          + field(P.radius, inp('props.radius', p.radius)) + field(P.dash, sel_('props.dash', p.dash, [['solid', P.solid], ['dashed', P.dashed], ['dotted', P.dotted]]), 12);
        break;
      case 'ellipse':
        h += field(P.fill, colorInput('props.fill', p.fill, true), 12) + field(P.stroke, colorInput('props.stroke', p.stroke, true), 12) + field(P.stroke_w, inp('props.stroke_w', p.stroke_w));
        break;
      case 'line':
        h += field(P.stroke, colorInput('props.stroke', p.stroke, false), 12) + field(P.stroke_w, inp('props.stroke_w', p.stroke_w))
          + field(P.orient, sel_('props.orient', p.orient, [['h', P.h_line], ['v', P.v_line]])) + field(P.dash, sel_('props.dash', p.dash, [['solid', P.solid], ['dashed', P.dashed], ['dotted', P.dotted]]), 12);
        break;
      case 'image':
        h += field(P.src, sel_('props.src', p.src, [['logo', 'Logo']].concat(p.src.startsWith('asset:') ? [[p.src, 'Image']] : [])), 12)
          + (RO ? '' : '<div class="col-12 mb-1"><button class="btn btn-sm btn-outline-secondary w-100" data-cmd="replace"><i class="bi bi-upload"></i> ' + esc(P.replace_image) + '</button></div>')
          + field(P.fit_img, sel_('props.fit', p.fit, [['contain', P.contain], ['cover', P.cover], ['stretch', P.stretch]])) + field(P.align, sel_('props.align', p.align, [['left', P.left], ['center', P.center], ['right', P.right]]))
          + field(P.border, colorInput('props.border', p.border, true), 12) + field(P.border_w, inp('props.border_w', p.border_w)) + field(P.radius, inp('props.radius', p.radius));
        break;
      case 'qrcode':
      case 'barcode':
        h += '<div class="col-12 mb-1"><label class="d-block">' + esc(P.content) + '</label><input class="form-control" data-p="props.content" value="' + esc(p.content) + '"' + (RO ? ' readonly' : '') + '></div>'
          + field(P.color, colorInput('props.color', p.color, false), 12) + (e.type === 'barcode' ? '<div class="col-12">' + chk('props.text', p.text, P.show_text) + '</div>' : '');
        break;
      case 'table':
        h += field(P.rows, inp('props.rows', p.rows, 'number', ' step="1" min="1" max="60"')) + field(P.row_h + ' (mm)', inp('props.row_h', p.row_h)) + field(P.header_h + ' (mm)', inp('props.header_h', p.header_h))
          + field(P.size + ' (pt)', inp('props.size', p.size)) + field(P.font, sel_('props.font', p.font, fonts()), 12)
          + field(P.header_bg, colorInput('props.header_bg', p.header_bg, true), 12) + field(P.header_color, colorInput('props.header_color', p.header_color, false), 12)
          + field(P.border, colorInput('props.border', p.border, false), 12) + field(P.stripe, colorInput('props.stripe', p.stripe, true), 12)
          + field(P.row_lines, sel_('props.row_lines', p.row_lines, [['solid', P.solid], ['dotted', P.dotted]]), 12)
          + '<div class="col-12"><label class="d-block">' + esc(P.columns) + '</label>' + p.columns.map((c, i) => '<div class="input-group input-group-sm mb-1"><input class="form-control" data-col="' + i + '" data-ck="label" value="' + esc(c.label) + '"' + (RO ? ' readonly' : '') + '>'
            + '<input class="form-control" style="max-width:60px" type="number" data-col="' + i + '" data-ck="w" value="' + c.w + '"' + (RO ? ' readonly' : '') + '>'
            + '<select class="form-select" style="max-width:70px" data-col="' + i + '" data-ck="align"' + (RO ? ' disabled' : '') + '>' + [['left', '⇤'], ['center', '↔'], ['right', '⇥']].map(([v, l]) => '<option value="' + v + '"' + (c.align === v ? ' selected' : '') + '>' + l + '</option>').join('') + '</select>'
            + (RO ? '' : '<button class="btn btn-outline-danger" data-coldel="' + i + '" aria-label="' + esc(P.remove_col) + '">×</button>') + '</div>').join('')
          + (RO ? '' : '<button class="btn btn-sm btn-outline-secondary" data-cmd="addcol"><i class="bi bi-plus"></i> ' + esc(P.add_col) + '</button>') + '</div>';
        break;
    }
    return h + '</div>';
  }

  function setPath(obj, path, val) {
    const ks = path.split('.');
    let o = obj;
    while (ks.length > 1) o = o[ks.shift()];
    o[ks[0]] = val;
  }
  function bindProps(box, e) {
    const apply = (path, val) => {
      snap();
      if (path.startsWith('page.')) {
        if (path === 'page.bg') { page().bg = val || null; } else {
          setPath(L, path, val);
          normPage();
        }
        renderAll();
        return;
      }
      if (path === 'qr_content' || path === 'barcode_content') { L[path] = val; render(); return; }
      const targets = e ? [e] : selected();
      targets.forEach((t) => {
        setPath(t, path, val);
        if (path === 'props.size' && t.type === 'text') t.props.size = Math.max(3, val);
      });
      render();
      layersPanel();
    };
    $$('[data-p]', box).forEach((el) => {
      const ev = el.tagName === 'TEXTAREA' || (el.type === 'text') ? 'input' : 'change';
      el.addEventListener(ev, () => {
        let v = el.type === 'checkbox' ? el.checked : el.value;
        if (el.type === 'number') v = parseFloat(v) || 0;
        if (el.dataset.p === 'page.sides') v = parseInt(v, 10);
        apply(el.dataset.p, v);
      });
    });
    $$('[data-pc]', box).forEach((el) => el.addEventListener('input', () => { const s = $('[data-pk="' + el.dataset.pc + '"]', box); s.value = 'custom'; apply(el.dataset.pc, el.value); }));
    $$('[data-pk]', box).forEach((el) => el.addEventListener('change', () => {
      const v = el.value === 'custom' ? $('[data-pc="' + el.dataset.pk + '"]', box).value : (el.value || null);
      apply(el.dataset.pk, v);
    }));
    $$('[data-col]', box).forEach((el) => el.addEventListener('change', () => {
      snap();
      e.props.columns[+el.dataset.col][el.dataset.ck] = el.dataset.ck === 'w' ? Math.max(1, parseFloat(el.value) || 1) : el.value;
      render();
    }));
    $$('[data-coldel]', box).forEach((b) => b.addEventListener('click', () => { if (e.props.columns.length < 2) return; snap(); e.props.columns.splice(+b.dataset.coldel, 1); renderAll(); }));
    $$('[data-align]', box).forEach((b) => b.addEventListener('click', () => align(b.dataset.align)));
    $$('[data-dist]', box).forEach((b) => b.addEventListener('click', () => distribute(b.dataset.dist)));
    $$('[data-cmd]', box).forEach((b) => b.addEventListener('click', () => command(b.dataset.cmd)));
  }

  function normPage() {
    const pg = L.page;
    if (pg.format !== 'custom' && B.formats[pg.format]) {
      let [w, h] = B.formats[pg.format];
      if (['DL', 'C5', 'C4'].includes(pg.format) && pg.orientation === 'portrait') { /* enveloppes : sens libre */ }
      if ((pg.orientation === 'landscape') !== (w > h)) [w, h] = [h, w];
      pg.w = w; pg.h = h;
    }
    pg.w = Math.max(20, Math.min(1200, +pg.w || 210));
    pg.h = Math.max(20, Math.min(1200, +pg.h || 297));
    pg.orientation = pg.w > pg.h ? 'landscape' : 'portrait';
    pg.bleed = Math.max(0, Math.min(10, +pg.bleed || 0));
    pg.safe = Math.max(0, Math.min(30, +pg.safe || 0));
    pg.sides = +pg.sides === 2 ? 2 : 1;
    while (L.pages.length < pg.sides) L.pages.push({ name: 'Verso', bg: null, elements: [] });
    if (L.pages.length > pg.sides) { L.pages = L.pages.slice(0, pg.sides); side = 0; }
  }

  function renderAll() {
    pagesBar();
    render();
    layersPanel();
    propsPanel();
    fieldsPanel();
  }

  /* ====================================================================== commandes */
  function select(id, add) {
    const e = byId(id);
    let ids = [id];
    if (e && e.group) ids = els().filter((x) => x.group === e.group).map((x) => x.id);
    if (add) {
      if (sel.includes(id)) sel = sel.filter((x) => !ids.includes(x));
      else sel = sel.concat(ids.filter((x) => !sel.includes(x)));
    } else sel = ids;
    render();
    layersPanel();
    propsPanel();
  }

  function defaults(kind) {
    const pg = L.page;
    const cx = pg.w / 2, cy = pg.h / 2;
    const text = (t, size, bold) => ({ type: 'text', w: Math.min(80, pg.w - 20), h: size * PT * 2, props: { text: t, size, bold, italic: false, upper: false, font: 'sans', color: '#222222', align: 'left', valign: 'top', dir: 'auto', lh: 1.2, pad: 0, fit: false, bg: null, border: null, border_w: 0.3, radius: 0 } });
    const m = {
      heading: () => text(T.heading, 18, true), text: () => text(T.new_text, 10, false), number: () => Object.assign(text('N° {{document_number}}', 12, true), {}),
      rect: () => ({ type: 'rect', w: 40, h: 25, props: { fill: '#e9eefb', stroke: 'brand', stroke_w: 0.3, radius: 1.5, dash: 'solid' } }),
      ellipse: () => ({ type: 'ellipse', w: 25, h: 25, props: { fill: null, stroke: 'brand', stroke_w: 0.4 } }),
      hline: () => ({ type: 'line', w: pg.w - 2 * (pg.safe || 10), h: 2, props: { stroke: 'brand', stroke_w: 0.5, orient: 'h', dash: 'solid' } }),
      vline: () => ({ type: 'line', w: 2, h: 40, props: { stroke: '#888888', stroke_w: 0.3, orient: 'v', dash: 'solid' } }),
      logo: () => ({ type: 'image', w: 35, h: 20, props: { src: 'logo', fit: 'contain', align: 'center', border: null, border_w: 0.3, radius: 0 } }),
      qrcode: () => ({ type: 'qrcode', w: 20, h: 20, props: { content: '{{qr_code}}', color: '#000000' } }),
      barcode: () => ({ type: 'barcode', w: 50, h: 14, props: { content: '{{barcode}}', color: '#000000', text: true } }),
      table: () => ({ type: 'table', w: pg.w - 2 * (pg.safe || 10), h: 7 + 8 * 7, props: { columns: [{ label: 'Désignation', w: 60, align: 'left', key: 'custom' }, { label: 'Qté', w: 15, align: 'center', key: 'custom' }, { label: 'P.U.', w: 20, align: 'right', key: 'custom' }, { label: 'Montant', w: 25, align: 'right', key: 'custom' }], rows: 8, row_h: 7, header_h: 7, size: 8, font: 'sans', border: '#8a9099', border_w: 0.25, header_bg: 'brand', header_color: '#ffffff', stripe: null, row_lines: 'solid', auto_calc: false } }),
    };
    const e = m[kind]();
    e.x = r2(cx - e.w / 2);
    e.y = r2(cy - e.h / 2);
    return e;
  }

  function add(kind, props) {
    if (RO) return;
    if (kind === 'image') { $('#stImageFile').dataset.mode = 'add'; $('#stImageFile').click(); return; }
    snap();
    const e = Object.assign({ id: uid(), name: '', rot: 0, locked: false, hidden: false, group: null }, defaults(kind));
    if (props) Object.assign(e.props, props);
    els().push(e);
    sel = [e.id];
    renderAll();
  }

  async function upload(file, mode) {
    const fd = new FormData();
    fd.append('file', file);
    fd.append('_csrf', $('#stCsrf').value);
    state(T.saving);
    const r = await fetch(B.urls.asset, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    const j = await r.json().catch(() => ({ success: false, message: 'HTTP ' + r.status }));
    if (!j.success) { state(j.message, 'danger'); return; }
    state('');
    snap();
    if (mode === 'replace' && selected()[0] && selected()[0].type === 'image') {
      selected()[0].props.src = j.src;
    } else {
      const [pw, ph] = j.px || [400, 300];
      const w = Math.min(60, L.page.w - 20), h = r2(w * (ph / Math.max(1, pw)));
      const e = { id: uid(), type: 'image', name: '', x: r2((L.page.w - w) / 2), y: r2((L.page.h - h) / 2), w, h, rot: 0, locked: false, hidden: false, group: null,
        props: { src: j.src, fit: 'contain', align: 'center', border: null, border_w: 0.3, radius: 0 } };
      els().push(e);
      sel = [e.id];
    }
    renderAll();
  }

  function command(cmd) {
    if (RO) return;
    const list = selected();
    if (!list.length && !['paste'].includes(cmd)) return;
    const arr = els();
    switch (cmd) {
      case 'del':
        snap();
        page().elements = arr.filter((e) => !sel.includes(e.id) || e.locked);
        sel = [];
        break;
      case 'dup': {
        snap();
        const map = {};
        const copies = list.map((e) => { const c = clone(e); c.id = uid(); c.x = r2(c.x + 3); c.y = r2(c.y + 3); c.locked = false; if (c.group) { map[c.group] = map[c.group] || uid(); c.group = map[c.group]; } return c; });
        arr.push(...copies);
        sel = copies.map((c) => c.id);
        break;
      }
      case 'front': case 'back': {
        snap();
        const rest = arr.filter((e) => !sel.includes(e.id));
        page().elements = cmd === 'front' ? rest.concat(list) : list.concat(rest);
        break;
      }
      case 'forward': case 'backward': {
        snap();
        const a = arr.slice();
        const idxs = sel.map((id) => a.findIndex((e) => e.id === id)).sort((x, y) => (cmd === 'forward' ? y - x : x - y));
        idxs.forEach((i) => {
          const j = cmd === 'forward' ? i + 1 : i - 1;
          if (j >= 0 && j < a.length && !sel.includes(a[j].id)) [a[i], a[j]] = [a[j], a[i]];
        });
        page().elements = a;
        break;
      }
      case 'group': { snap(); const g = uid(); list.forEach((e) => { e.group = g; }); break; }
      case 'ungroup': snap(); list.forEach((e) => { e.group = null; }); break;
      case 'replace': $('#stImageFile').dataset.mode = 'replace'; $('#stImageFile').click(); return;
      case 'addcol': snap(); list[0].props.columns.push({ label: '…', w: 15, align: 'left', key: 'custom' }); break;
    }
    renderAll();
  }

  function align(how) {
    const list = selected().filter((e) => !e.locked);
    if (!list.length) return;
    snap();
    const ref = list.length === 1 ? { x: 0, y: 0, w: L.page.w, h: L.page.h } : bbox(list);
    list.forEach((e) => {
      const b = bbox([e]), dx = e.x - b.x, dy = e.y - b.y;
      if (how === 'left') e.x = r2(ref.x + dx);
      if (how === 'right') e.x = r2(ref.x + ref.w - b.w + dx);
      if (how === 'hcenter') e.x = r2(ref.x + (ref.w - b.w) / 2 + dx);
      if (how === 'top') e.y = r2(ref.y + dy);
      if (how === 'bottom') e.y = r2(ref.y + ref.h - b.h + dy);
      if (how === 'vcenter') e.y = r2(ref.y + (ref.h - b.h) / 2 + dy);
    });
    renderAll();
  }
  function distribute(dir) {
    const list = selected().filter((e) => !e.locked);
    if (list.length < 3) return;
    snap();
    const k = dir === 'h' ? 'x' : 'y', s = dir === 'h' ? 'w' : 'h';
    list.sort((a, b) => a[k] - b[k]);
    const first = list[0], last = list[list.length - 1];
    const total = list.reduce((a, e) => a + e[s], 0);
    const gap = (last[k] + last[s] - first[k] - total) / (list.length - 1);
    let pos = first[k];
    list.forEach((e) => { e[k] = r2(pos); pos += e[s] + gap; });
    renderAll();
  }

  /* ====================================================================== souris : déplacer, redimensionner, tourner */
  function toMm(ev) {
    const pt = canvas.createSVGPoint();
    pt.x = ev.clientX; pt.y = ev.clientY;
    const p = pt.matrixTransform(canvas.getScreenCTM().inverse());
    return { x: p.x, y: p.y };
  }
  function snapTargets(exclude) {
    const xs = [0, L.page.w / 2, L.page.w, L.page.safe, L.page.w - L.page.safe], ys = [0, L.page.h / 2, L.page.h, L.page.safe, L.page.h - L.page.safe];
    els().forEach((e) => {
      if (exclude.includes(e.id) || e.hidden) return;
      xs.push(e.x, e.x + e.w / 2, e.x + e.w);
      ys.push(e.y, e.y + e.h / 2, e.y + e.h);
    });
    return { xs, ys };
  }
  function guides(gx, gy) {
    $$('.guide', canvas).forEach((n) => n.remove());
    if (gx !== null) svg('line', { class: 'guide', x1: gx, y1: -L.page.bleed, x2: gx, y2: L.page.h + L.page.bleed, 'stroke-width': 0.25 / zoom }, canvas);
    if (gy !== null) svg('line', { class: 'guide', x1: -L.page.bleed, y1: gy, x2: L.page.w + L.page.bleed, y2: gy, 'stroke-width': 0.25 / zoom }, canvas);
  }

  let drag = null;
  canvas.addEventListener('pointerdown', (ev) => {
    if (ev.button !== 0) return;
    const h = ev.target.closest('.handle');
    const g = ev.target.closest('.el');
    const m = toMm(ev);
    if (h && !RO) {
      const e = selected()[0];
      drag = { mode: h.dataset.h === 'rot' ? 'rot' : 'resize', h: h.dataset.h, e, start: m, orig: clone(e), moved: false };
    } else if (g) {
      const id = g.dataset.id;
      if (!sel.includes(id) || ev.shiftKey) select(id, ev.shiftKey);
      const list = selected().filter((e) => !e.locked);
      drag = RO || !list.length ? null : { mode: 'move', start: m, orig: list.map((e) => ({ e, x: e.x, y: e.y })), moved: false };
    } else {
      sel = [];
      render(); layersPanel(); propsPanel();
      drag = null;
    }
    if (drag) canvas.setPointerCapture(ev.pointerId);
  });
  canvas.addEventListener('pointermove', (ev) => {
    if (!drag) return;
    const m = toMm(ev);
    let dx = m.x - drag.start.x, dy = m.y - drag.start.y;
    if (!drag.moved && Math.abs(dx) + Math.abs(dy) < 0.3) return;
    if (!drag.moved) { snap(); drag.moved = true; }
    const thr = 1.2 / zoom;
    if (drag.mode === 'move') {
      const ids = drag.orig.map((o) => o.e.id);
      const bb0 = bbox(drag.orig.map((o) => Object.assign({}, o.e, { x: o.x, y: o.y })));
      let nx = bb0.x + dx, ny = bb0.y + dy, gx = null, gy = null;
      if (opt.snap && !ev.altKey) {
        const t = snapTargets(ids);
        const cand = (pos, size, arr) => {
          let best = null;
          [pos, pos + size / 2, pos + size].forEach((p, i) => arr.forEach((a) => { const d = Math.abs(p - a); if (d < thr && (!best || d < best.d)) best = { d, v: a - [0, size / 2, size][i], g: a }; }));
          return best;
        };
        const bx = cand(nx, bb0.w, t.xs), by = cand(ny, bb0.h, t.ys);
        if (bx) { nx = bx.v; gx = bx.g; } else if (opt.grid) nx = Math.round(nx * 2) / 2;
        if (by) { ny = by.v; gy = by.g; } else if (opt.grid) ny = Math.round(ny * 2) / 2;
      }
      dx = nx - bb0.x; dy = ny - bb0.y;
      drag.orig.forEach((o) => { o.e.x = r2(o.x + dx); o.e.y = r2(o.y + dy); });
      render();
      guides(gx, gy);
    } else if (drag.mode === 'resize') {
      const e = drag.e, o = drag.orig;
      const a = -(o.rot || 0) * Math.PI / 180;
      const ldx = dx * Math.cos(a) - dy * Math.sin(a), ldy = dx * Math.sin(a) + dy * Math.cos(a);
      let x = o.x, y = o.y, w = o.w, h = o.h;
      if (drag.h.includes('e')) w = o.w + ldx;
      if (drag.h.includes('s')) h = o.h + ldy;
      if (drag.h === 'nw' || drag.h === 'sw') { w = o.w - ldx; x = o.x + ldx; }
      if (drag.h === 'nw' || drag.h === 'ne') { h = o.h - ldy; y = o.y + ldy; }
      if (ev.shiftKey && drag.h.length === 2) { const r = o.w / o.h; if (w / h > r) w = h * r; else h = w / r; }
      if (opt.snap && opt.grid && !ev.altKey) { w = Math.round(w * 2) / 2; h = Math.round(h * 2) / 2; }
      e.w = r2(Math.max(0.5, w)); e.h = r2(Math.max(0.5, h)); e.x = r2(x); e.y = r2(y);
      render();
    } else if (drag.mode === 'rot') {
      const e = drag.e, cx = e.x + e.w / 2, cy = e.y + e.h / 2;
      let ang = Math.atan2(m.y - cy, m.x - cx) * 180 / Math.PI + 90;
      if (ev.shiftKey || opt.snap) ang = Math.round(ang / (ev.shiftKey ? 15 : 1)) * (ev.shiftKey ? 15 : 1);
      if (ang > 180) ang -= 360;
      e.rot = r2(ang);
      render();
    }
  });
  const endDrag = () => {
    if (drag && drag.moved) { guides(null, null); propsPanel(); }
    drag = null;
  };
  canvas.addEventListener('pointerup', endDrag);
  canvas.addEventListener('pointercancel', endDrag);
  canvas.addEventListener('dblclick', (ev) => {
    const ta = $('#stProps textarea[data-p="props.text"]');
    if (ta && ev.target.closest('.el')) { ta.focus(); ta.select(); }
  });

  /* ====================================================================== clavier */
  document.addEventListener('keydown', (ev) => {
    const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName);
    const k = ev.key.toLowerCase();
    if ((ev.ctrlKey || ev.metaKey) && k === 's') { ev.preventDefault(); save(); return; }
    if (typing) return;
    if ((ev.ctrlKey || ev.metaKey) && k === 'z') { ev.preventDefault(); ev.shiftKey ? redo() : undo(); return; }
    if ((ev.ctrlKey || ev.metaKey) && k === 'y') { ev.preventDefault(); redo(); return; }
    if (RO) return;
    if ((ev.ctrlKey || ev.metaKey) && k === 'd') { ev.preventDefault(); command('dup'); return; }
    if ((ev.ctrlKey || ev.metaKey) && k === 'g') { ev.preventDefault(); command(ev.shiftKey ? 'ungroup' : 'group'); return; }
    if ((ev.ctrlKey || ev.metaKey) && k === 'c') { clip = clone(selected()); return; }
    if ((ev.ctrlKey || ev.metaKey) && k === 'v' && clip && clip.length) {
      snap();
      const copies = clip.map((e) => Object.assign(clone(e), { id: uid(), x: r2(e.x + 4), y: r2(e.y + 4), locked: false }));
      els().push(...copies); sel = copies.map((c) => c.id); renderAll(); return;
    }
    if ((ev.ctrlKey || ev.metaKey) && k === 'a') { ev.preventDefault(); sel = els().map((e) => e.id); renderAll(); return; }
    if (k === 'delete' || k === 'backspace') { if (sel.length) { ev.preventDefault(); command('del'); } return; }
    if (k === 'escape') { sel = []; renderAll(); return; }
    const arrows = { arrowleft: [-1, 0], arrowright: [1, 0], arrowup: [0, -1], arrowdown: [0, 1] };
    if (arrows[k] && sel.length) {
      ev.preventDefault();
      snap();
      const st = ev.shiftKey ? 5 : 0.5;
      selected().filter((e) => !e.locked).forEach((e) => { e.x = r2(e.x + arrows[k][0] * st); e.y = r2(e.y + arrows[k][1] * st); });
      render(); propsPanel();
    }
  });

  /* ====================================================================== serveur */
  function payload() {
    const fd = new FormData();
    fd.append('_csrf', $('#stCsrf').value);
    fd.append('layout', JSON.stringify(L));
    return fd;
  }
  async function save() {
    if (RO || busy) return;
    busy = true;
    state(T.saving);
    const fd = payload();
    fd.append('version', version);
    fd.append('name', $('#stName').value);
    try {
      const r = await fetch(B.urls.save, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      const j = await r.json().catch(() => ({ success: false, message: T.error }));
      if (j.success) { version = j.version; $('#stVer').textContent = version; setDirty(false); state(T.saved, 'success'); } else state(j.message || T.error, 'danger');
    } catch (e) { state(T.error, 'danger'); }
    busy = false;
  }
  async function blobPost(url) {
    const r = await fetch(url, { method: 'POST', body: payload(), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!r.ok || !/pdf|svg/.test(r.headers.get('content-type') || '')) {
      const j = await r.json().catch(() => ({ message: 'HTTP ' + r.status }));
      throw new Error(j.message || T.error);
    }
    return r.blob();
  }
  async function previewPdf() {
    const w = window.open('', '_blank');
    try {
      const b = await blobPost(B.urls.preview);
      const u = URL.createObjectURL(b);
      if (w) w.location = u; else location.href = u;
    } catch (e) { if (w) w.close(); state(e.message, 'danger'); }
  }
  async function check() {
    const r = await fetch(B.urls.check, { method: 'POST', body: payload(), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    const j = await r.json().catch(() => ({ success: false, message: T.error }));
    const box = $('#stIssuesBody');
    $('#stIssues').hidden = false;
    if (!j.success) { box.innerHTML = '<div class="text-danger">' + esc(j.message) + '</div>'; return; }
    box.innerHTML = '<div class="mb-2"><b>' + j.score + '/100</b></div>' + (j.issues.length ? j.issues.map((i) => '<div class="st-issue"><i class="bi ' + (i.level === 'error' ? 'bi-x-octagon-fill error' : i.level === 'warning' ? 'bi-exclamation-triangle-fill warning' : 'bi-info-circle-fill info')
      + '"></i><span>' + esc(i.message) + '</span></div>').join('') : '<div class="text-success">' + esc(T.no_issue) + '</div>');
  }
  async function exportAs(kind) {
    try {
      const url = B.urls.svg + (B.urls.svg.includes('?') ? '&' : '?') + 'side=' + side;
      const blob = await blobPost(url);
      const name = ($('#stName').value || 'document').replace(/[^\w\-]+/g, '-') + '-' + (side ? 'verso' : 'recto');
      const dl = (b, ext) => { const a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = name + '.' + ext; document.body.appendChild(a); a.click(); a.remove(); };
      if (kind === 'svg') { dl(blob, 'svg'); return; }
      const img = new Image();
      const u = URL.createObjectURL(blob);
      await new Promise((ok, ko) => { img.onload = ok; img.onerror = ko; img.src = u; });
      const pg = L.page, px = (mm) => Math.round(mm / 25.4 * 300);
      const c = document.createElement('canvas');
      c.width = px(pg.w + 2 * pg.bleed); c.height = px(pg.h + 2 * pg.bleed);
      const ctx = c.getContext('2d');
      ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
      ctx.drawImage(img, 0, 0, c.width, c.height);
      c.toBlob((b) => dl(b, kind === 'png' ? 'png' : 'jpg'), kind === 'png' ? 'image/png' : 'image/jpeg', 0.95);
    } catch (e) { state(e.message || T.error, 'danger'); }
  }
  async function asTemplate() {
    const name = prompt(T.template_name, $('#stName').value);
    if (!name) return;
    if (dirty) await save();
    const fd = new FormData();
    fd.append('_csrf', $('#stCsrf').value);
    fd.append('name', name);
    const r = await fetch(B.urls.template, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    const j = await r.json().catch(() => ({ success: false, message: T.error }));
    state(j.message, j.success ? 'success' : 'danger');
  }

  function fit() {
    const pg = L.page;
    const W = stage.clientWidth - 80, H = stage.clientHeight - 80;
    zoom = Math.max(0.2, Math.min(4, Math.min(W / ((pg.w + 2 * pg.bleed) * 3.7795), H / ((pg.h + 2 * pg.bleed) * 3.7795))));
    render();
  }

  /* ====================================================================== démarrage */
  $('#stName').value = B.name || '';
  $('#stVer').textContent = version;
  if (!RO) {
    $('#stSave').addEventListener('click', save);
    $('#stUndo').addEventListener('click', undo);
    $('#stRedo').addEventListener('click', redo);
    $('#stName').addEventListener('input', () => setDirty(true));
    const af = $('#stAddField');
    if (af) af.addEventListener('click', () => {
      L.fields = L.fields || {};
      let n = 1;
      while (L.fields['custom_field_' + n] && n < 10) n++;
      if (L.fields['custom_field_' + n]) return;
      snap();
      L.fields['custom_field_' + n] = { label: T.custom_field + ' ' + n, label_ar: '', default: '', portal: true };
      fieldsPanel();
    });
  }
  $$('[data-add]').forEach((b) => b.addEventListener('click', () => add(b.dataset.add)));
  $('#stImageFile').addEventListener('change', (ev) => { const f = ev.target.files[0]; if (f) upload(f, ev.target.dataset.mode); ev.target.value = ''; });
  $('#stZoomIn').addEventListener('click', () => { zoom = Math.min(6, zoom * 1.2); render(); });
  $('#stZoomOut').addEventListener('click', () => { zoom = Math.max(0.15, zoom / 1.2); render(); });
  $('#stZoomFit').addEventListener('click', fit);
  stage.addEventListener('wheel', (ev) => { if (!ev.ctrlKey) return; ev.preventDefault(); zoom = Math.max(0.15, Math.min(6, zoom * (ev.deltaY < 0 ? 1.1 : 1 / 1.1))); render(); }, { passive: false });
  [['stGrid', 'grid'], ['stSnap', 'snap'], ['stZones', 'zones'], ['stValues', 'values']].forEach(([id, k]) => $('#' + id).addEventListener('change', (ev) => { opt[k] = ev.target.checked; render(); }));
  $('#stPreview').addEventListener('click', previewPdf);
  if ($('#stCheck')) $('#stCheck').addEventListener('click', check);
  $('#stIssuesClose').addEventListener('click', () => { $('#stIssues').hidden = true; });
  $$('[data-export]').forEach((b) => b.addEventListener('click', () => exportAs(b.dataset.export)));
  if ($('#stAsTemplate')) $('#stAsTemplate').addEventListener('click', asTemplate);
  window.addEventListener('beforeunload', (ev) => { if (dirty && !RO) { ev.preventDefault(); ev.returnValue = T.leave; } });
  if (!RO) setInterval(() => { if (dirty && !busy && !drag) save(); }, 90000);
  renderAll();
  requestAnimationFrame(fit);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => render());
  window.StStudio = { get layout() { return L; }, save, select, add, command, align };
})();
