/**
 * HO CREATIVE — Concepteur de cartes et billets numérotés (Smart Numbering & Serial Designer Pro).
 * Canevas en millimètres, recto / verso, sélection multiple, groupes, annuler / rétablir, champs dynamiques,
 * QR / codes-barres, talon, perforation, pli. Le rendu final (PDF) est fait côté serveur : ce canevas en est l'aperçu fidèle en positions et dimensions.
 */
(() => {
  'use strict';
  const B = window.SD_BOOT, CSRF = window.SD_CSRF;
  const L = (k, ...a) => { let s = B.i18n['sr.js.' + k] ?? k; a.forEach((v, i) => { s = s.replace('{' + i + '}', v); }); return s; };
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const h = (tag, attrs = {}, ...kids) => {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') n.className = v; else if (k === 'style') n.style.cssText = v; else if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else if (k === 'text') n.textContent = v; else n.setAttribute(k, v === true ? '' : v);
    }
    kids.flat().forEach((c) => c !== null && c !== undefined && n.append(c instanceof Node ? c : document.createTextNode(String(c))));
    return n;
  };
  const clone = (o) => JSON.parse(JSON.stringify(o));
  const r1 = (v) => Math.round(v * 10) / 10;
  const uid = () => 'e' + Math.random().toString(36).slice(2, 10);
  const PT = 0.352778; // 1 pt en mm

  let tpl = clone(B.template);
  tpl.fields = tpl.fields && !Array.isArray(tpl.fields) ? tpl.fields : {};
  tpl.settings.stub = tpl.settings.stub || { enabled: false, side: 'right', size: 40, perforation: true };
  let version = tpl.version || 0;
  let side = 0, sel = new Set(), zoom = 1, scale = 4, dirty = false, issues = B.issues || [];
  let undo = [], redo = [];
  const stage = $('#sdStage'), props = $('#sdProps');

  // ------------------------------------------------------------------ Historique
  const snapshot = () => JSON.stringify(tpl);
  function commit() { undo.push(lastState); if (undo.length > 80) undo.shift(); redo = []; lastState = snapshot(); setDirty(true); }
  let lastState = snapshot();
  function restore(s) { tpl = JSON.parse(s); lastState = s; sel = new Set([...sel].filter((id) => els().some((e) => e.id === id))); setDirty(true); renderAll(); }
  function doUndo() { if (!undo.length) return; redo.push(snapshot()); restore(undo.pop()); }
  function doRedo() { if (!redo.length) return; undo.push(snapshot()); restore(redo.pop()); }
  function setDirty(d) { dirty = d; $('#sdState').textContent = d ? L('unsaved') : L('saved'); }

  // ------------------------------------------------------------------ Accès
  const els = () => tpl.sides[side].elements;
  const byId = (id) => els().find((e) => e.id === id);
  const selected = () => els().filter((e) => sel.has(e.id));
  const bleed = () => +tpl.settings.bleed || 0;
  const color = (c) => (c === 'brand' ? B.company.brand : c === 'brand2' ? B.company.brand2 : c || 'transparent');
  const assetUrl = (src) => (src === 'logo' ? B.logo : B.urls.assetShow + (B.urls.assetShow.includes('?') ? '&' : '?') + 'f=' + encodeURIComponent(src.slice(6)));

  const sample = () => {
    const d = {}; Object.values(tpl.fields).forEach((f) => { d[f.key] = f.sample || f.default || f.label; });
    return { serial: 'HC-000128', seq: 128, number: 128, token: 'Ab3dE5fG7hJ9kL1mN2pQ4rS6', verify_url: location.origin + '/v/Ab3dE5fG7hJ9kL1mN2pQ4rS6', data: d };
  };
  function resolve(text) {
    if (!$('#sdSample').checked || !text.includes('{')) return text;
    const s = sample();
    return text.replace(/\{([a-z0-9_.]+)\}/gi, (m, k) => {
      k = k.toLowerCase();
      if (k.startsWith('company.')) return B.company[k.slice(8)] ?? '';
      if (k.startsWith('field.')) { const f = tpl.fields[k.slice(6)]; let v = s.data[k.slice(6)] ?? ''; if (f?.type === 'date' && /^\d{4}-\d{2}-\d{2}/.test(v)) v = v.slice(8, 10) + '/' + v.slice(5, 7) + '/' + v.slice(0, 4); return v; }
      return { serial: s.serial, seq: s.seq, number: s.number, token: s.token, code: s.token, verify_url: s.verify_url, batch: 'SER-2026-0001', batch_name: tpl.name, date: new Date().toLocaleDateString('fr-FR'), total: '1000', product: '' }[k] ?? m;
    });
  }

  // ------------------------------------------------------------------ Rendu du canevas
  function fitScale() {
    const W = tpl.w + 2 * bleed(), H = tpl.h + 2 * bleed();
    const box = stage.getBoundingClientRect();
    const base = Math.max(1.5, Math.min((box.width - 60) / W, (box.height - 60) / H, 9));
    scale = base * zoom;
    $('#sdZoom').textContent = Math.round(zoom * 100) + ' %';
  }
  const px = (mm) => mm * scale;

  function renderCanvas() {
    fitScale();
    const b = bleed(), st = tpl.settings, sd = tpl.sides[side];
    const page = h('div', { class: 'bd-page sr-card', style: `width:${px(tpl.w + 2 * b)}px;height:${px(tpl.h + 2 * b)}px;border-top:0` });
    page.append(h('div', { class: 'sr-bleed', style: `inset:0;clip-path:polygon(0 0,100% 0,100% 100%,0 100%,0 0,${px(b)}px ${px(b)}px,${px(b)}px ${px(b + tpl.h)}px,${px(b + tpl.w)}px ${px(b + tpl.h)}px,${px(b + tpl.w)}px ${px(b)}px,${px(b)}px ${px(b)}px)` }));
    const card = h('div', { class: 'sr-trim', style: `position:absolute;left:${px(b)}px;top:${px(b)}px;width:${px(tpl.w)}px;height:${px(tpl.h)}px;outline:1px solid rgba(0,0,0,.35);border-radius:${px(st.radius || 0)}px;background:${sd.bg || '#fff'}` });
    page.append(card);
    // Fond (couleur ou image) déborde sur le fond perdu
    if (sd.bg) page.style.background = sd.bg;
    if (sd.bg_image) page.prepend(h('img', { src: assetUrl(sd.bg_image), alt: '', style: 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;pointer-events:none' }));
    const s = st.safe || 0;
    page.append(h('div', { class: 'bd-safe', style: `left:${px(b + s)}px;top:${px(b + s)}px;width:${px(tpl.w - 2 * s)}px;height:${px(tpl.h - 2 * s)}px` }));
    if (st.stub?.enabled) {
      const z = st.stub.size, sdn = st.stub.side;
      const r = { left: [0, 0, z, tpl.h], right: [tpl.w - z, 0, z, tpl.h], top: [0, 0, tpl.w, z], bottom: [0, tpl.h - z, tpl.w, z] }[sdn];
      page.append(h('div', { class: 'sr-stub', style: `left:${px(b + r[0])}px;top:${px(b + r[1])}px;width:${px(r[2])}px;height:${px(r[3])}px` }));
      if (st.stub.perforation) {
        const v = sdn === 'left' || sdn === 'right', at = sdn === 'left' ? z : sdn === 'right' ? tpl.w - z : sdn === 'top' ? z : tpl.h - z;
        page.append(h('div', { class: 'sr-perf', style: v ? `left:${px(b + at)}px;top:0;bottom:0;border-left-width:2px` : `top:${px(b + at)}px;left:0;right:0;border-top-width:2px` }));
      }
    }
    if (st.fold && st.fold !== 'none') page.append(h('div', { class: 'sr-fold', style: st.fold === 'v' ? `left:${px(b + tpl.w / 2)}px;top:0;bottom:0;border-left-width:2px` : `top:${px(b + tpl.h / 2)}px;left:0;right:0;border-top-width:2px` }));
    els().forEach((e, i) => page.append(renderEl(e, i)));
    // Cadre de sélection
    const ss = selected();
    if (ss.length === 1) page.append(selBox(ss[0]));
    else if (ss.length > 1) {
      const x0 = Math.min(...ss.map((e) => e.x)), y0 = Math.min(...ss.map((e) => e.y)), x1 = Math.max(...ss.map((e) => e.x + e.w)), y1 = Math.max(...ss.map((e) => e.y + e.h));
      page.append(h('div', { class: 'sr-multi', style: `left:${px(b + x0)}px;top:${px(b + y0)}px;width:${px(x1 - x0)}px;height:${px(y1 - y0)}px` }));
    }
    page.addEventListener('pointerdown', (ev) => { if (ev.target === page || ev.target.classList.contains('sr-trim') || ev.target.classList.contains('bd-safe')) { if (sel.size) { sel.clear(); renderAll(); } } });
    stage.replaceChildren(page);
    $('#sdDims').textContent = `${r1(tpl.w)} × ${r1(tpl.h)} mm · ${L('bleed')} ${b} mm · ${side ? L('back') : L('front')}`;
  }

  function txtStyle(p) {
    const fam = { sans: 'BonSans, sans-serif', serif: 'BonSerif, serif', mono: 'BonMono, monospace' }[p.font] || 'BonSans, sans-serif';
    const jc = { top: 'flex-start', middle: 'center', bottom: 'flex-end' }[p.valign] || 'flex-start';
    return `font-family:${fam};font-size:${px(p.size * PT)}px;font-weight:${p.bold ? 700 : 400};font-style:${p.italic ? 'italic' : 'normal'};color:${color(p.color)};text-align:${p.align === 'start' ? 'start' : p.align};`
      + `justify-content:${jc};line-height:${p.lh};text-transform:${p.upper ? 'uppercase' : 'none'};padding:${px(p.pad || 0)}px;background:${p.bg ? color(p.bg) : 'transparent'};`
      + (p.border ? `border:${Math.max(1, px(p.border_w))}px solid ${color(p.border)};` : '') + `border-radius:${px(p.radius || 0)}px;direction:${p.dir === 'auto' ? 'inherit' : p.dir};`;
  }

  function qrSvg(seed) {
    // Motif indicatif (le vrai QR est calculé au rendu PDF) : trois repères + modules pseudo-aléatoires stables
    const n = 25; let s = 0; for (const c of seed) s = (s * 31 + c.charCodeAt(0)) >>> 0;
    const rnd = () => { s ^= s << 13; s >>>= 0; s ^= s >> 17; s ^= s << 5; s >>>= 0; return s / 4294967296; };
    let d = '';
    const finder = (x, y) => `M${x} ${y}h7v7h-7zM${x + 1} ${y + 1}v5h5v-5zM${x + 2} ${y + 2}h3v3h-3z`;
    for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) {
      const inF = (x < 8 && y < 8) || (x > n - 9 && y < 8) || (x < 8 && y > n - 9);
      if (!inF && rnd() > 0.52) d += `M${x} ${y}h1v1h-1z`;
    }
    return `<svg viewBox="-1 -1 ${n + 2} ${n + 2}" preserveAspectRatio="xMidYMid meet" shape-rendering="crispEdges"><path fill-rule="evenodd" d="${finder(0, 0)}${finder(n - 7, 0)}${finder(0, n - 7)}${d}"/></svg>`;
  }
  function barSvg(text) {
    let s = 7; let d = '', x = 0;
    for (const c of (text || '0').repeat(2)) { s = (s * 17 + c.charCodeAt(0)) % 97; const w = 1 + (s % 3); d += `M${x} 0h${w}v40h-${w}z`; x += w + 1 + ((s >> 2) % 2); }
    return `<svg viewBox="0 0 ${x} 40" preserveAspectRatio="none"><path d="${d}"/></svg>`;
  }

  function renderEl(e, i) {
    const b = bleed(), p = e.props;
    const n = h('div', { class: `bd-el bd-t-${e.type}${e.locked ? ' is-locked' : ''}${e.hidden ? ' is-off' : ''}`, 'data-id': e.id,
      style: `left:${px(b + e.x)}px;top:${px(b + e.y)}px;width:${px(e.w)}px;height:${px(e.h)}px;z-index:${i + 1}` });
    if (['text', 'serial', 'field'].includes(e.type)) {
      const t = h('div', { class: 'bd-txt', style: txtStyle(p), text: resolve(p.text || '') });
      if (p.rot) t.style.transform = `rotate(${p.rot}deg)`;
      if (p.rot === 90 || p.rot === 270) { t.style.width = px(e.h) + 'px'; t.style.height = px(e.w) + 'px'; t.style.position = 'absolute'; t.style.left = px((e.w - e.h) / 2) + 'px'; t.style.top = px((e.h - e.w) / 2) + 'px'; }
      if (p.fit) t.style.whiteSpace = 'nowrap';
      n.append(t);
    } else if (e.type === 'image') {
      const url = assetUrl(p.src);
      n.append(url ? h('img', { src: url, alt: '', style: `object-fit:${p.fit === 'stretch' ? 'fill' : p.fit};object-position:${p.align};border-radius:${px(p.radius || 0)}px;${p.border ? `border:${Math.max(1, px(p.border_w))}px solid ${color(p.border)}` : ''}` }) : h('div', { class: 'bd-ph', text: L('no_logo') }));
    } else if (e.type === 'rect') {
      n.append(h('div', { class: 'bd-shape', style: `background:${color(p.fill)};border:${p.stroke ? Math.max(1, px(p.stroke_w)) + 'px ' + p.dash + ' ' + color(p.stroke) : '0'};border-radius:${px(p.radius)}px` }));
    } else if (e.type === 'ellipse') {
      n.append(h('div', { class: 'bd-shape', style: `background:${color(p.fill)};border:${p.stroke ? Math.max(1, px(p.stroke_w)) + 'px solid ' + color(p.stroke) : '0'};border-radius:50%` }));
    } else if (e.type === 'line') {
      const w = Math.max(1, px(p.stroke_w));
      n.append(h('div', { style: p.orient === 'v' ? `position:absolute;left:calc(50% - ${w / 2}px);top:0;bottom:0;border-left:${w}px ${p.dash} ${color(p.stroke)}` : `position:absolute;top:calc(50% - ${w / 2}px);left:0;right:0;border-top:${w}px ${p.dash} ${color(p.stroke)}` }));
    } else if (e.type === 'icon') {
      n.append(h('div', { class: 'bd-icon', style: `color:${color(p.color)};font-size:${px(Math.min(e.w, e.h) * 0.9)}px`, text: p.glyph }));
    } else if (e.type === 'qrcode') {
      const c = h('div', { class: 'bd-code', style: `color:${color(p.color)};background:${p.bg ? color(p.bg) : 'transparent'}` }); c.innerHTML = qrSvg(resolve(p.content)); n.append(c);
    } else if (e.type === 'barcode') {
      const c = h('div', { class: 'bd-code', style: `color:${color(p.color)};background:${p.bg ? color(p.bg) : 'transparent'}` }); c.innerHTML = barSvg(resolve(p.content));
      if (p.text) c.append(h('div', { class: 'bd-code-cap', style: `font-size:${Math.max(7, px(e.h * 0.16))}px`, text: resolve(p.content) }));
      n.append(c);
    }
    n.addEventListener('pointerdown', (ev) => startDrag(ev, e));
    n.addEventListener('dblclick', () => { if (['text', 'serial', 'field'].includes(e.type)) { const inp = $('[data-k="props.text"]', props); inp?.focus(); inp?.select(); } });
    return n;
  }

  function selBox(e) {
    const b = bleed();
    const box = h('div', { class: 'bd-selbox' + (e.locked ? ' locked' : ''), style: `left:${px(b + e.x)}px;top:${px(b + e.y)}px;width:${px(e.w)}px;height:${px(e.h)}px` });
    if (!e.locked) ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'].forEach((d) => { const k = h('div', { class: 'bd-h bd-h-' + d }); k.addEventListener('pointerdown', (ev) => startResize(ev, e, d)); box.append(k); });
    box.append(h('div', { class: 'bd-dim', text: `${r1(e.x)}, ${r1(e.y)} · ${r1(e.w)} × ${r1(e.h)} mm` }));
    return box;
  }

  // ------------------------------------------------------------------ Souris : déplacer / redimensionner
  const snap = (v, alt) => { const g = alt ? 0.1 : (+tpl.settings.grid || 1); return Math.round(v / g) * g; };
  function groupMembers(e) { return e.group ? els().filter((x) => x.group === e.group) : [e]; }
  function startDrag(ev, e) {
    ev.stopPropagation(); ev.preventDefault();
    const members = groupMembers(e).map((x) => x.id);
    if (ev.shiftKey || ev.ctrlKey || ev.metaKey) { members.forEach((id) => (sel.has(id) ? sel.delete(id) : sel.add(id))); renderAll(); return; }
    if (!sel.has(e.id)) { sel = new Set(members); renderAll(); }
    const moving = selected().filter((x) => !x.locked);
    if (!moving.length) return;
    const start = moving.map((x) => [x, x.x, x.y]), sx = ev.clientX, sy = ev.clientY;
    let moved = false;
    const mv = (m) => {
      const dx = (m.clientX - sx) / scale, dy = (m.clientY - sy) / scale;
      if (!moved && Math.hypot(dx, dy) * scale < 3) return;
      moved = true;
      const ref = start[0]; const nx = snap(ref[1] + dx, m.altKey), ny = snap(ref[2] + dy, m.altKey);
      start.forEach(([x, ox, oy]) => { x.x = r1(ox + nx - ref[1]); x.y = r1(oy + ny - ref[2]); });
      renderCanvas();
    };
    const up = () => { window.removeEventListener('pointermove', mv); window.removeEventListener('pointerup', up); if (moved) { commit(); renderAll(); } };
    window.addEventListener('pointermove', mv); window.addEventListener('pointerup', up);
  }
  function startResize(ev, e, d) {
    ev.stopPropagation(); ev.preventDefault();
    const o = { x: e.x, y: e.y, w: e.w, h: e.h }, sx = ev.clientX, sy = ev.clientY;
    const keep = e.type === 'qrcode' || e.type === 'icon';
    const mv = (m) => {
      const dx = (m.clientX - sx) / scale, dy = (m.clientY - sy) / scale;
      let { x, y, w, h: hh } = o;
      if (d.includes('e')) w = snap(o.w + dx, m.altKey);
      if (d.includes('s')) hh = snap(o.h + dy, m.altKey);
      if (d.includes('w')) { w = snap(o.w - dx, m.altKey); x = o.x + o.w - w; }
      if (d.includes('n')) { hh = snap(o.h - dy, m.altKey); y = o.y + o.h - hh; }
      if (keep || m.shiftKey) { const s = Math.max(w / o.w, hh / o.h); w = o.w * s; hh = o.h * s; if (d.includes('w')) x = o.x + o.w - w; if (d.includes('n')) y = o.y + o.h - hh; }
      e.x = r1(x); e.y = r1(y); e.w = r1(Math.max(0.5, w)); e.h = r1(Math.max(0.5, hh));
      renderCanvas();
    };
    const up = () => { window.removeEventListener('pointermove', mv); window.removeEventListener('pointerup', up); commit(); renderAll(); };
    window.addEventListener('pointermove', mv); window.addEventListener('pointerup', up);
  }

  // ------------------------------------------------------------------ Ajout d'éléments
  const TEXT = (over = {}) => ({ font: 'sans', size: 9, bold: false, italic: false, color: '#1a1a1a', align: 'left', valign: 'top', lh: 1.2, upper: false, fit: false, dir: 'auto', pad: 0, rot: 0, bg: null, border: null, border_w: 0.3, radius: 0, ...over });
  function add(kind) {
    const s = tpl.settings.safe || 3, W = tpl.w, H = tpl.h;
    const base = { id: uid(), name: '', x: s, y: s, locked: false, hidden: false, group: null };
    const make = {
      text: () => ({ type: 'text', w: Math.min(50, W - 2 * s), h: 8, props: TEXT({ text: L('new_text') }) }),
      serial: () => ({ type: 'serial', w: Math.min(40, W - 2 * s), h: 7, props: TEXT({ text: 'N° {serial}', font: 'mono', bold: true, size: 12, fit: true }) }),
      stubserial: () => { const st = tpl.settings.stub; const z = st?.enabled ? st.size : 20; const v = !st || st.side === 'left' || st.side === 'right';
        return { type: 'serial', x: st?.enabled && st.side === 'right' ? W - z + 2 : 2, y: st?.enabled && st.side === 'bottom' ? H - z + 2 : 2, w: v ? Math.max(5, z - 4) : 30, h: v ? Math.max(8, H - 4) : Math.max(5, z - 4),
          props: TEXT({ text: '{serial}', font: 'mono', bold: true, size: 10, fit: true, align: 'center', valign: 'middle', rot: v ? 90 : 0 }) }; },
      field: () => { const f = Object.values(tpl.fields)[0]; return { type: 'field', w: Math.min(45, W - 2 * s), h: 7, props: TEXT({ text: f ? '{field.' + f.key + '}' : '{field.nom}', fit: true }) }; },
      company: () => ({ type: 'text', w: Math.min(55, W - 2 * s), h: 7, props: TEXT({ text: '{company.name} · {company.phone}', size: 7, color: '#555555' }) }),
      image: () => { pickImage((src) => { addEl({ ...base, type: 'image', w: 20, h: 20, props: { src, fit: 'contain', align: 'center', border: null, border_w: 0.3, radius: 0 } }); }); return null; },
      logo: () => ({ type: 'image', w: 22, h: 12, props: { src: 'logo', fit: 'contain', align: 'left', border: null, border_w: 0.3, radius: 0 } }),
      rect: () => ({ type: 'rect', w: 30, h: 15, props: { fill: '#eef2f8', stroke: null, stroke_w: 0.3, radius: 1, dash: 'solid' } }),
      ellipse: () => ({ type: 'ellipse', w: 15, h: 15, props: { fill: '#eef2f8', stroke: null, stroke_w: 0.3 } }),
      line: () => ({ type: 'line', w: 30, h: 2, props: { stroke: '#333333', stroke_w: 0.3, orient: 'h', dash: 'solid' } }),
      icon: () => ({ type: 'icon', w: 8, h: 8, props: { glyph: '★', color: 'brand' } }),
      qrcode: () => ({ type: 'qrcode', x: W - s - 18, y: H - s - 18, w: 18, h: 18, props: { content: tpl.settings.verify ? '{verify_url}' : '{serial}', ecc: 'M', color: '#000000', bg: '#ffffff', quiet: 2, k_black: true } }),
      barcode: () => ({ type: 'barcode', w: Math.min(40, W - 2 * s), h: 12, props: { symbology: 'code128', content: '{serial}', text: true, quiet: true, color: '#000000', bg: '#ffffff', k_black: true } }),
    }[kind];
    const el = make?.();
    if (el) addEl({ ...base, ...el });
  }
  function addEl(el) { els().push(el); sel = new Set([el.id]); commit(); renderAll(); }
  function pickImage(cb) {
    const f = $('#sdFile');
    f.onchange = async () => {
      if (!f.files[0]) return;
      const fd = new FormData(); fd.append('file', f.files[0]);
      try { const d = await post(B.urls.asset, fd); cb(d.src); } catch (err) { toast(err.message, 'danger'); }
      f.value = '';
    };
    f.click();
  }

  // ------------------------------------------------------------------ Actions
  function del() { const ids = new Set(selected().filter((e) => !e.locked).map((e) => e.id)); if (!ids.size) return; tpl.sides[side].elements = els().filter((e) => !ids.has(e.id)); sel.clear(); commit(); renderAll(); }
  function dup() {
    const ss = selected(); if (!ss.length) return;
    const gmap = {}; const copies = ss.map((e) => { const c = clone(e); c.id = uid(); c.x = r1(c.x + 2); c.y = r1(c.y + 2); c.locked = false; if (c.group) c.group = gmap[c.group] ??= uid(); return c; });
    els().push(...copies); sel = new Set(copies.map((c) => c.id)); commit(); renderAll();
  }
  function group() { const ss = selected(); if (ss.length < 2) return toast(L('select_two'), 'warning'); const g = uid(); ss.forEach((e) => { e.group = g; }); commit(); renderAll(); }
  function ungroup() { const ss = selected(); if (!ss.some((e) => e.group)) return; ss.forEach((e) => { e.group = null; }); commit(); renderAll(); }
  function zorder(dir) {
    const list = els(); const ids = new Set(sel);
    if (dir === 'front' || dir === 'back') { const a = list.filter((e) => ids.has(e.id)), r = list.filter((e) => !ids.has(e.id)); tpl.sides[side].elements = dir === 'front' ? [...r, ...a] : [...a, ...r]; }
    else { const step = dir === 'up' ? 1 : -1; const idx = list.map((e, i) => (ids.has(e.id) ? i : -1)).filter((i) => i >= 0); if (step > 0) idx.reverse();
      idx.forEach((i) => { const j = i + step; if (j < 0 || j >= list.length || ids.has(list[j].id)) return; [list[i], list[j]] = [list[j], list[i]]; }); }
    commit(); renderAll();
  }
  function align(how) {
    const ss = selected().filter((e) => !e.locked); if (!ss.length) return;
    const multi = ss.length > 1;
    const x0 = multi ? Math.min(...ss.map((e) => e.x)) : 0, y0 = multi ? Math.min(...ss.map((e) => e.y)) : 0;
    const x1 = multi ? Math.max(...ss.map((e) => e.x + e.w)) : tpl.w, y1 = multi ? Math.max(...ss.map((e) => e.y + e.h)) : tpl.h;
    ss.forEach((e) => {
      if (how === 'left') e.x = x0; if (how === 'right') e.x = r1(x1 - e.w); if (how === 'hcenter') e.x = r1((x0 + x1 - e.w) / 2);
      if (how === 'top') e.y = y0; if (how === 'bottom') e.y = r1(y1 - e.h); if (how === 'vcenter') e.y = r1((y0 + y1 - e.h) / 2);
    });
    commit(); renderAll();
  }
  function nudge(dx, dy) { const ss = selected().filter((e) => !e.locked); if (!ss.length) return; ss.forEach((e) => { e.x = r1(e.x + dx); e.y = r1(e.y + dy); }); commit(); renderAll(); }

  // ------------------------------------------------------------------ Panneau de propriétés
  const getK = (o, k) => k.split('.').reduce((a, p) => a?.[p], o);
  const setK = (o, k, v) => { const ps = k.split('.'); const last = ps.pop(); ps.reduce((a, p) => (a[p] ??= {}), o)[last] = v; };
  function input(obj, k, label, type = 'number', opts = {}) {
    const v = getK(obj, k);
    let ctl;
    if (type === 'select') {
      ctl = h('select', { class: 'form-select form-select-sm', 'data-k': k }, ...opts.options.map(([val, lab]) => h('option', { value: val, selected: String(v) === String(val) }, lab)));
    } else if (type === 'check') {
      const id = 'p_' + k.replace(/\W/g, '_');
      const c = h('input', { class: 'form-check-input', type: 'checkbox', id, 'data-k': k, checked: !!v });
      c.addEventListener('change', () => { setK(obj, k, c.checked); opts.after?.(); commit(); renderAll(); });
      return h('div', { class: 'form-check' }, c, h('label', { class: 'form-check-label', for: id }, label));
    } else if (type === 'color') {
      const nullable = opts.nullable !== false;
      const sw = h('input', { type: 'color', class: 'form-control form-control-color', value: /^#[0-9a-f]{6}$/i.test(v || '') ? v : '#000000', 'aria-label': label });
      const s = h('select', { class: 'form-select form-select-sm' },
        nullable ? h('option', { value: '', selected: !v }, L('none')) : null,
        h('option', { value: 'brand', selected: v === 'brand' }, L('brand')), h('option', { value: 'brand2', selected: v === 'brand2' }, L('brand2')),
        h('option', { value: 'custom', selected: v && v !== 'brand' && v !== 'brand2' }, L('custom')));
      const apply = (val) => { setK(obj, k, val); opts.after?.(); commit(); renderAll(); };
      s.addEventListener('change', () => apply(s.value === 'custom' ? sw.value : s.value || null));
      sw.addEventListener('change', () => apply(sw.value));
      return h('label', { class: 'bd-prow' }, h('span', {}, label), h('div', { class: 'bd-color' }, s, sw));
    } else if (type === 'textarea') {
      ctl = h('textarea', { class: 'form-control form-control-sm', rows: opts.rows || 2, 'data-k': k, dir: 'auto' }); ctl.value = v ?? '';
    } else {
      ctl = h('input', { class: 'form-control form-control-sm', type, 'data-k': k, step: opts.step ?? 0.1, min: opts.min, max: opts.max, value: v ?? '' });
    }
    const ev = type === 'select' ? 'change' : 'change';
    ctl.addEventListener(ev, () => {
      let val = ctl.value;
      if (type === 'number') { val = parseFloat(val); if (!Number.isFinite(val)) return; if (opts.min !== undefined) val = Math.max(opts.min, val); if (opts.max !== undefined) val = Math.min(opts.max, val); }
      if (opts.int) val = parseInt(val, 10);
      setK(obj, k, val); opts.after?.(); commit(); renderAll();
    });
    if (type === 'textarea' || type === 'text') ctl.addEventListener('input', () => { setK(obj, k, ctl.value); renderCanvas(); });
    return h('label', { class: 'bd-prow' }, h('span', {}, label), ctl);
  }
  const grp = (title, ...kids) => h('div', { class: 'bd-pgroup' }, title ? h('div', { class: 'bd-pgroup-t' }, title) : null, ...kids);
  const btn = (icon, title, fn, cls = 'btn-outline-secondary') => h('button', { type: 'button', class: 'btn btn-sm ' + cls, title, 'aria-label': title, onclick: fn }, h('i', { class: 'bi ' + icon }));

  function tokenSelect(target) {
    const opts = [['', L('insert_token')], ['{serial}', L('tok_serial')], ['{seq}', L('tok_seq')], ['{verify_url}', L('tok_verify')], ['{token}', L('tok_token')],
      ['{date}', L('tok_date')], ['{batch}', L('tok_batch')], ['{total}', L('tok_total')], ['{company.name}', L('tok_company')], ['{company.phone}', L('tok_phone')],
      ...Object.values(tpl.fields).map((f) => ['{field.' + f.key + '}', '⟨' + f.label + '⟩'])];
    const s = h('select', { class: 'form-select form-select-sm' }, ...opts.map(([v, l]) => h('option', { value: v }, l)));
    s.addEventListener('change', () => { if (!s.value) return; setK(target.obj, target.k, (getK(target.obj, target.k) || '') + s.value); s.value = ''; commit(); renderAll(); });
    return s;
  }

  function renderProps() {
    const ss = selected();
    if (!ss.length) return renderSettings();
    if (ss.length > 1) {
      props.replaceChildren(h('div', { class: 'bd-props-head' }, h('b', {}, L('n_selected', ss.length))),
        grp(L('align'), alignBtns()), grp(L('arrange'), h('div', { class: 'd-flex gap-1 flex-wrap' }, btn('bi-collection', L('group'), group), btn('bi-grid-1x2', L('ungroup'), ungroup), btn('bi-copy', L('duplicate'), dup), btn('bi-trash', L('delete'), del, 'btn-outline-danger'))));
      return;
    }
    const e = ss[0], p = e.props;
    const out = [h('div', { class: 'bd-props-head' }, h('b', {}, L('el_' + e.type)), h('div', { class: 'd-flex gap-1' }, btn(e.locked ? 'bi-lock-fill' : 'bi-unlock', L('lock'), () => { e.locked = !e.locked; commit(); renderAll(); }),
      btn(e.hidden ? 'bi-eye-slash' : 'bi-eye', L('hide'), () => { e.hidden = !e.hidden; commit(); renderAll(); }), btn('bi-trash', L('delete'), del, 'btn-outline-danger')))];
    out.push(grp(L('position'), h('div', { class: 'bd-grid4' }, input(e, 'x', 'X'), input(e, 'y', 'Y'), input(e, 'w', L('w'), 'number', { min: 0.3 }), input(e, 'h', L('h'), 'number', { min: 0.3 })), input(e, 'name', L('name'), 'text'), alignBtns(),
      h('div', { class: 'd-flex gap-1' }, btn('bi-chevron-double-up', L('to_front'), () => zorder('front')), btn('bi-chevron-up', L('forward'), () => zorder('up')), btn('bi-chevron-down', L('backward'), () => zorder('down')), btn('bi-chevron-double-down', L('to_back'), () => zorder('back')))));
    if (['text', 'serial', 'field'].includes(e.type)) {
      out.push(grp(L('content'), input(e, 'props.text', L('text'), 'textarea', { rows: e.type === 'text' ? 3 : 1 }), tokenSelect({ obj: e, k: 'props.text' })));
      out.push(grp(L('typography'), h('div', { class: 'bd-grid2' }, input(e, 'props.font', L('font'), 'select', { options: [['sans', 'Sans'], ['serif', 'Serif'], ['mono', 'Mono']] }), input(e, 'props.size', L('size_pt'), 'number', { min: 3, max: 200, step: 0.5 })),
        h('div', { class: 'bd-grid2' }, input(e, 'props.align', L('halign'), 'select', { options: [['left', L('left')], ['center', L('center')], ['right', L('right')], ['start', L('start')]] }), input(e, 'props.valign', L('valign'), 'select', { options: [['top', L('top')], ['middle', L('middle')], ['bottom', L('bottom')]] })),
        h('div', { class: 'bd-grid3' }, input(e, 'props.lh', L('lh'), 'number', { min: 0.8, max: 3, step: 0.05 }), input(e, 'props.rot', L('rotation'), 'select', { options: [['0', '0°'], ['90', '90°'], ['180', '180°'], ['270', '270°']], int: true }), input(e, 'props.dir', L('dir'), 'select', { options: [['auto', 'Auto'], ['ltr', 'LTR'], ['rtl', 'RTL']] })),
        h('div', { class: 'bd-checks' }, input(e, 'props.bold', L('bold'), 'check'), input(e, 'props.italic', L('italic'), 'check'), input(e, 'props.upper', L('upper'), 'check'), input(e, 'props.fit', L('fit'), 'check')),
        input(e, 'props.color', L('color'), 'color', { nullable: false })));
      out.push(grp(L('box'), input(e, 'props.bg', L('background'), 'color'), input(e, 'props.border', L('border'), 'color'), h('div', { class: 'bd-grid3' }, input(e, 'props.border_w', L('border_w'), 'number', { min: 0, max: 5 }), input(e, 'props.radius', L('radius'), 'number', { min: 0, max: 50 }), input(e, 'props.pad', L('padding'), 'number', { min: 0, max: 20 }))));
    } else if (e.type === 'image') {
      out.push(grp(L('image'), h('div', { class: 'd-flex gap-1' }, h('button', { class: 'btn btn-sm btn-outline-primary flex-fill', onclick: () => pickImage((src) => { p.src = src; commit(); renderAll(); }) }, h('i', { class: 'bi bi-upload' }), ' ', L('replace')),
        h('button', { class: 'btn btn-sm btn-outline-secondary', onclick: () => { p.src = 'logo'; commit(); renderAll(); } }, L('use_logo'))),
        h('div', { class: 'bd-grid2' }, input(e, 'props.fit', L('fit_mode'), 'select', { options: [['contain', L('contain')], ['cover', L('cover')], ['stretch', L('stretch')]] }), input(e, 'props.align', L('halign'), 'select', { options: [['left', L('left')], ['center', L('center')], ['right', L('right')]] })),
        input(e, 'props.border', L('border'), 'color'), h('div', { class: 'bd-grid2' }, input(e, 'props.border_w', L('border_w'), 'number', { min: 0, max: 5 }), input(e, 'props.radius', L('radius'), 'number', { min: 0, max: 50 }))));
    } else if (e.type === 'rect' || e.type === 'ellipse') {
      out.push(grp(L('shape'), input(e, 'props.fill', L('fill'), 'color'), input(e, 'props.stroke', L('stroke'), 'color'), h('div', { class: 'bd-grid2' }, input(e, 'props.stroke_w', L('stroke_w'), 'number', { min: 0, max: 10 }),
        e.type === 'rect' ? input(e, 'props.radius', L('radius'), 'number', { min: 0, max: 100 }) : null), e.type === 'rect' ? input(e, 'props.dash', L('dash'), 'select', { options: [['solid', L('solid')], ['dashed', L('dashed')], ['dotted', L('dotted')]] }) : null));
    } else if (e.type === 'line') {
      out.push(grp(L('line'), input(e, 'props.stroke', L('stroke'), 'color', { nullable: false }), h('div', { class: 'bd-grid3' }, input(e, 'props.stroke_w', L('stroke_w'), 'number', { min: 0.05, max: 10, step: 0.05 }),
        input(e, 'props.orient', L('orient'), 'select', { options: [['h', L('horizontal')], ['v', L('vertical')]] }), input(e, 'props.dash', L('dash'), 'select', { options: [['solid', L('solid')], ['dashed', L('dashed')], ['dotted', L('dotted')]] }))));
    } else if (e.type === 'icon') {
      const glyphs = '★☆✓✔✗✘●○■□▲►◆♥☎✉⌂☺✂✈⚑♪☀☂❄⚡✿❖➤'.split('');
      out.push(grp(L('icon'), h('div', { class: 'bd-glyphs' }, ...glyphs.map((g) => h('button', { class: 'btn btn-sm btn-outline-secondary' + (p.glyph === g ? ' active' : ''), onclick: () => { p.glyph = g; commit(); renderAll(); } }, g))),
        input(e, 'props.glyph', L('glyph'), 'text'), input(e, 'props.color', L('color'), 'color', { nullable: false })));
    } else if (e.type === 'qrcode') {
      out.push(grp(L('qr'), input(e, 'props.content', L('qr_content'), 'textarea'), tokenSelect({ obj: e, k: 'props.content' }),
        h('div', { class: 'bd-grid2' }, input(e, 'props.ecc', L('ecc'), 'select', { options: [['L', 'L · 7 %'], ['M', 'M · 15 %'], ['Q', 'Q · 25 %'], ['H', 'H · 30 %']] }), input(e, 'props.quiet', L('quiet'), 'number', { min: 0, max: 4, step: 1, int: true })),
        input(e, 'props.color', L('color'), 'color', { nullable: false }), input(e, 'props.bg', L('background'), 'color'), input(e, 'props.k_black', L('k_black'), 'check'),
        h('div', { class: 'small text-body-secondary' }, L('qr_privacy'))));
    } else if (e.type === 'barcode') {
      out.push(grp(L('barcode'), input(e, 'props.symbology', L('symbology'), 'select', { options: Object.entries(B.symbologies) }), input(e, 'props.content', L('content'), 'text'), tokenSelect({ obj: e, k: 'props.content' }),
        h('div', { class: 'bd-checks' }, input(e, 'props.text', L('human_text'), 'check'), input(e, 'props.quiet', L('quiet_zone'), 'check'), input(e, 'props.k_black', L('k_black'), 'check')),
        input(e, 'props.color', L('color'), 'color', { nullable: false }), input(e, 'props.bg', L('background'), 'color')));
    }
    props.replaceChildren(...out);
  }
  function alignBtns() {
    const a = (icon, how, t) => btn(icon, t, () => align(how));
    return h('div', { class: 'bd-align-btns' }, a('bi-align-start', 'left', L('al_left')), a('bi-align-center', 'hcenter', L('al_hcenter')), a('bi-align-end', 'right', L('al_right')),
      a('bi-align-top', 'top', L('al_top')), a('bi-align-middle', 'vcenter', L('al_vcenter')), a('bi-align-bottom', 'bottom', L('al_bottom')));
  }

  function renderSettings() {
    const st = tpl.settings, sd = tpl.sides[side];
    const sizeSel = h('select', { class: 'form-select form-select-sm' }, h('option', { value: '' }, L('size_preset')),
      ...Object.entries(B.sizes).map(([k, [n, w, hh]]) => h('option', { value: k }, `${n} — ${w} × ${hh}`)));
    sizeSel.addEventListener('change', () => { const z = B.sizes[sizeSel.value]; if (!z) return; tpl.w = z[1]; tpl.h = z[2]; commit(); renderAll(); });
    const rotate = btn('bi-arrow-left-right', L('swap_orientation'), () => { [tpl.w, tpl.h] = [tpl.h, tpl.w]; commit(); renderAll(); });
    const dateFields = Object.values(tpl.fields).filter((f) => f.type === 'date');
    props.replaceChildren(
      h('div', { class: 'bd-props-head' }, h('b', {}, L('template_settings'))),
      grp(L('general'), input(tpl, 'product_id', L('product_type'), 'select', { options: [['', '—'], ...B.products.map((p) => [p.id, p.name])], int: true })),
      grp(L('format'), sizeSel, h('div', { class: 'd-flex gap-1 align-items-end' }, h('div', { class: 'bd-grid2 flex-fill' }, input(tpl, 'w', L('w') + ' (mm)', 'number', { min: 10, max: 450 }), input(tpl, 'h', L('h') + ' (mm)', 'number', { min: 10, max: 450 })), rotate),
        h('div', { class: 'bd-grid4' }, input(st, 'bleed', L('bleed'), 'number', { min: 0, max: 10, step: 0.5 }), input(st, 'safe', L('safe'), 'number', { min: 0, max: 20, step: 0.5 }), input(st, 'radius', L('corner'), 'number', { min: 0, max: 30, step: 0.5 }), input(st, 'grid', L('grid'), 'number', { min: 0.5, max: 20, step: 0.5 })),
        input(st, 'double', L('double_sided'), 'check', { after: () => { if (!st.double && side) side = 0; } }), input(st, 'fold', L('fold'), 'select', { options: [['none', L('fold_none')], ['h', L('fold_h')], ['v', L('fold_v')]] })),
      grp(L('stub'), input(st, 'stub.enabled', L('stub_enable'), 'check'), st.stub.enabled ? h('div', { class: 'bd-grid2' }, input(st, 'stub.side', L('stub_side'), 'select', { options: [['right', L('right')], ['left', L('left')], ['top', L('top')], ['bottom', L('bottom')]] }), input(st, 'stub.size', L('stub_size'), 'number', { min: 5, max: 300, step: 0.5 })) : null,
        st.stub.enabled ? input(st, 'stub.perforation', L('perforation'), 'check') : null),
      grp(L('verification'), input(st, 'verify', L('verify_enable'), 'check'), input(st, 'policy', L('policy'), 'select', { options: B.policies.map((p) => [p, L('pol_' + p)]) }),
        input(st, 'expiry_field', L('expiry_field'), 'select', { options: [['', '—'], ...dateFields.map((f) => [f.key, f.label])] })),
      grp(L('side_bg', side ? L('back') : L('front')), input(sd, 'bg', L('background'), 'color'),
        h('div', { class: 'd-flex gap-1' }, h('button', { class: 'btn btn-sm btn-outline-secondary flex-fill', onclick: () => pickImage((src) => { sd.bg_image = src; commit(); renderAll(); }) }, h('i', { class: 'bi bi-image' }), ' ', L('bg_image')),
          sd.bg_image ? btn('bi-x-lg', L('remove'), () => { sd.bg_image = null; commit(); renderAll(); }, 'btn-outline-danger') : null),
        side ? h('button', { class: 'btn btn-sm btn-outline-secondary', onclick: copyFront }, h('i', { class: 'bi bi-files' }), ' ', L('copy_front')) : null),
    );
  }
  function copyFront() { if (els().length && !confirm(L('copy_front_confirm'))) return; tpl.sides[1].elements = clone(tpl.sides[0].elements).map((e) => ({ ...e, id: uid() })); tpl.sides[1].bg = tpl.sides[0].bg; tpl.sides[1].bg_image = tpl.sides[0].bg_image; commit(); renderAll(); }

  // ------------------------------------------------------------------ Champs dynamiques
  let editField = null;
  function renderFields() {
    const list = $('#sdFields');
    const items = Object.values(tpl.fields).map((f) => {
      const row = h('div', { class: 'bd-field' + (editField === f.key ? ' active' : '') },
        h('div', { class: 'bd-field-main', onclick: () => { editField = editField === f.key ? null : f.key; renderFields(); } }, h('b', {}, f.label + (f.required ? ' *' : '')), h('small', { class: 'text-body-secondary' }, '{field.' + f.key + '} · ' + L('ft_' + f.type))),
        btn('bi-plus-square', L('place_field'), () => addEl({ id: uid(), name: f.label, type: 'field', x: tpl.settings.safe || 3, y: tpl.settings.safe || 3, w: Math.min(45, tpl.w - 6), h: 7, locked: false, hidden: false, group: null, props: TEXT({ text: '{field.' + f.key + '}', fit: true }) })),
        btn('bi-trash', L('delete'), () => { if (!confirm(L('delete_field_confirm', f.label))) return; delete tpl.fields[f.key]; commit(); renderAll(); }, 'btn-outline-danger'));
      if (editField !== f.key) return row;
      const ed = h('div', { class: 'bd-fe' }, input(f, 'label', L('label'), 'text'), input(f, 'label_ar', L('label_ar'), 'text'),
        h('div', { class: 'bd-grid2' }, input(f, 'type', L('type'), 'select', { options: B.fieldTypes.map((t) => [t, L('ft_' + t)]) }), input(f, 'required', L('required'), 'check')),
        input(f, 'default', L('default'), 'text'), input(f, 'sample', L('sample'), 'text'));
      return h('div', {}, row, ed);
    });
    list.replaceChildren(...(items.length ? items : [h('div', { class: 'small text-body-secondary' }, L('no_fields'))]));
  }
  $('#sdAddField').addEventListener('click', () => {
    const label = prompt(L('field_label_prompt')); if (!label) return;
    let key = label.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 40) || 'champ';
    let k = key, i = 2; while (tpl.fields[k]) k = key + '_' + i++;
    tpl.fields[k] = { key: k, label, label_ar: '', type: /date/i.test(label) ? 'date' : 'text', default: '', sample: '', required: false };
    editField = k; commit(); renderAll();
  });

  // ------------------------------------------------------------------ Calques
  function renderLayers() {
    const list = [...els()].reverse().map((e) => h('div', { class: 'bd-layer' + (sel.has(e.id) ? ' active' : '') + (e.hidden ? ' off' : ''), onclick: (ev) => { if (ev.shiftKey) { sel.has(e.id) ? sel.delete(e.id) : sel.add(e.id); } else sel = new Set([e.id]); renderAll(); } },
      h('i', { class: 'bi ' + ({ text: 'bi-fonts', serial: 'bi-123', field: 'bi-input-cursor-text', image: 'bi-image', rect: 'bi-square', ellipse: 'bi-circle', line: 'bi-dash-lg', icon: 'bi-star', qrcode: 'bi-qr-code', barcode: 'bi-upc' }[e.type]) }),
      h('span', { class: 'bd-layer-n' }, e.name || (['text', 'serial', 'field'].includes(e.type) ? e.props.text : L('el_' + e.type))),
      e.group ? h('i', { class: 'bi bi-collection text-primary', title: L('grouped') }) : null,
      btn(e.hidden ? 'bi-eye-slash' : 'bi-eye', L('hide'), (ev) => { ev.stopPropagation(); e.hidden = !e.hidden; commit(); renderAll(); }, 'btn-link p-0'),
      btn(e.locked ? 'bi-lock-fill' : 'bi-unlock', L('lock'), (ev) => { ev.stopPropagation(); e.locked = !e.locked; commit(); renderAll(); }, 'btn-link p-0')));
    $('#sdLayers').replaceChildren(...(list.length ? list : [h('div', { class: 'small text-body-secondary' }, L('empty_side'))]));
  }

  // ------------------------------------------------------------------ Contrôles
  function renderIssues() {
    const box = $('#sdIssues');
    if (!issues.length) { box.replaceChildren(h('span', { class: 'bd-issue ok' }, h('i', { class: 'bi bi-check-circle' }), ' ', L('no_issue'))); return; }
    box.replaceChildren(...issues.map((i) => h('button', { type: 'button', class: 'bd-issue ' + i.level, onclick: () => { if (i.side) side = i.side - 1; if (i.id) sel = new Set([i.id]); renderAll(); } },
      h('i', { class: 'bi ' + (i.level === 'error' ? 'bi-x-octagon' : 'bi-exclamation-triangle') }), ' ', i.message)));
  }
  let checkTimer;
  function scheduleCheck() { clearTimeout(checkTimer); checkTimer = setTimeout(check, 900); }
  async function check(manual) {
    try { const fd = new FormData(); fd.append('template', JSON.stringify(payload())); const d = await post(B.urls.check, fd); issues = d.issues; renderIssues(); if (manual) toast(issues.length ? L('n_issues', issues.length) : L('no_issue'), issues.some((i) => i.level === 'error') ? 'danger' : 'success'); } catch (err) { if (manual) toast(err.message, 'danger'); }
  }

  // ------------------------------------------------------------------ Réseau
  async function post(url, fd, raw) {
    const res = await fetch(url, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': CSRF, 'X-Requested-With': 'XMLHttpRequest' } });
    if (raw) { if (!res.ok) { const d = await res.json().catch(() => ({})); throw new Error(d.message || L('error')); } return res; }
    const d = await res.json().catch(() => ({ success: false, message: L('error') }));
    if (!res.ok || d.success === false) { const e = new Error(d.message || L('error')); e.status = res.status; throw e; }
    return d;
  }
  const payload = () => ({ ...tpl, name: $('#sdName').value.trim() || tpl.name });
  async function save() {
    const fd = new FormData(); fd.append('template', JSON.stringify(payload())); fd.append('version', version);
    $('#sdState').textContent = L('saving');
    try { const d = await post(B.urls.save, fd); version = d.version; issues = d.issues; setDirty(false); renderIssues(); toast(L('saved_v', version), 'success'); return true; }
    catch (err) { toast(err.status === 409 && /version|modifi/i.test(err.message) ? L('conflict_reload') : err.message, 'danger'); setDirty(true); return false; }
  }
  async function preview(download) {
    const fd = new FormData(); fd.append('template', JSON.stringify(payload())); fd.append('copies', tpl.settings.double ? 1 : 3);
    try {
      const res = await post(B.urls.preview, fd, true); const url = URL.createObjectURL(await res.blob());
      if (download) { const a = h('a', { href: url, download: (tpl.name || 'apercu') + '.pdf' }); document.body.append(a); a.click(); a.remove(); return; }
      $('#sdFrame').src = url + '#view=Fit'; bootstrap.Modal.getOrCreateInstance($('#sdPreviewModal')).show();
    } catch (err) { toast(err.message, 'danger'); }
  }

  let toastEl;
  function toast(msg, tone = 'secondary') {
    toastEl?.remove();
    toastEl = h('div', { class: `bd-toast text-bg-${tone}`, role: 'status', text: msg }); document.body.append(toastEl);
    requestAnimationFrame(() => toastEl.classList.add('show')); const t = toastEl; setTimeout(() => { t.classList.remove('show'); setTimeout(() => t.remove(), 300); }, 3200);
  }

  // ------------------------------------------------------------------ Assemblage
  function renderAll() {
    $$('#sdSides [data-side]').forEach((b) => { b.classList.toggle('active', +b.dataset.side === side); });
    $('#sdSides [data-side="1"]').disabled = !tpl.settings.double;
    if (!tpl.settings.double && side) side = 0;
    renderCanvas(); renderProps(); renderFields(); renderLayers(); renderIssues(); renderTokens(); scheduleCheck();
  }

  // Jetons cliquables (ajoutés au texte sélectionné, sinon nouveau texte)
  function renderTokens() {
    const toks = ['{serial}', '{seq}', '{date}', '{batch}', '{company.name}', '{company.phone}', ...Object.keys(tpl.fields).map((k) => '{field.' + k + '}')];
    $('#sdTokens').replaceChildren(...toks.map((t) => h('button', { type: 'button', onclick: () => {
      const e = selected()[0];
      if (e && ['text', 'serial', 'field'].includes(e.type)) { e.props.text = (e.props.text || '') + t; commit(); renderAll(); }
      else addEl({ id: uid(), name: '', type: t.startsWith('{field') ? 'field' : t === '{serial}' ? 'serial' : 'text', x: 3, y: 3, w: 40, h: 7, locked: false, hidden: false, group: null, props: TEXT({ text: t, fit: true, font: t === '{serial}' ? 'mono' : 'sans', bold: t === '{serial}' }) });
    } }, t)));
  }

  $('#sdName').value = tpl.name;
  $('#sdName').addEventListener('change', () => { tpl.name = $('#sdName').value.trim() || tpl.name; commit(); });
  $$('[data-add]').forEach((b) => b.addEventListener('click', () => add(b.dataset.add)));
  $$('[data-tab]').forEach((b) => b.addEventListener('click', () => { $$('[data-tab]').forEach((x) => x.classList.toggle('active', x === b)); $$('[data-pane]').forEach((p) => { p.hidden = p.dataset.pane !== b.dataset.tab; }); if (b.dataset.tab === 'add') renderTokens(); }));
  $$('#sdSides [data-side]').forEach((b) => b.addEventListener('click', () => { side = +b.dataset.side; sel.clear(); renderAll(); }));
  $('#sdSample').addEventListener('change', renderCanvas);
  const acts = {
    save, undo: doUndo, redo: doRedo, dup, del, group, ungroup, check: () => check(true), preview: () => preview(false), pdf: () => preview(true),
    zoomin: () => { zoom = Math.min(4, zoom * 1.25); renderCanvas(); }, zoomout: () => { zoom = Math.max(0.3, zoom / 1.25); renderCanvas(); },
    generate: async () => { if (dirty && !(await save())) return; if (issues.some((i) => i.level === 'error')) { toast(L('fix_errors'), 'danger'); return; } location.href = B.urls.batch; },
  };
  $$('[data-act]').forEach((b) => b.addEventListener('click', () => acts[b.dataset.act]?.()));
  document.addEventListener('keydown', (ev) => {
    const typing = /INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName || '');
    const mod = ev.ctrlKey || ev.metaKey;
    if (mod && ev.key.toLowerCase() === 's') { ev.preventDefault(); save(); return; }
    if (typing) return;
    if (mod && ev.key.toLowerCase() === 'z') { ev.preventDefault(); ev.shiftKey ? doRedo() : doUndo(); }
    else if (mod && ev.key.toLowerCase() === 'y') { ev.preventDefault(); doRedo(); }
    else if (mod && ev.key.toLowerCase() === 'd') { ev.preventDefault(); dup(); }
    else if (mod && ev.key.toLowerCase() === 'g') { ev.preventDefault(); ev.shiftKey ? ungroup() : group(); }
    else if (mod && ev.key.toLowerCase() === 'a') { ev.preventDefault(); sel = new Set(els().map((e) => e.id)); renderAll(); }
    else if (ev.key === 'Delete' || ev.key === 'Backspace') { ev.preventDefault(); del(); }
    else if (ev.key === 'Escape') { sel.clear(); renderAll(); }
    else if (ev.key.startsWith('Arrow') && sel.size) { ev.preventDefault(); const s = ev.shiftKey ? 1 : 0.1; nudge(ev.key === 'ArrowLeft' ? -s : ev.key === 'ArrowRight' ? s : 0, ev.key === 'ArrowUp' ? -s : ev.key === 'ArrowDown' ? s : 0); }
  });
  window.addEventListener('beforeunload', (ev) => { if (dirty) { ev.preventDefault(); ev.returnValue = ''; } });
  window.addEventListener('resize', () => renderCanvas());
  setDirty(false); renderTokens(); renderAll();
})();
