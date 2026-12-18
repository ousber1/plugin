/*
 * HO CREATIVE — BON DESIGNER PRO : concepteur visuel de bons A5 en deux pages.
 * Canevas exact en millimètres (148 × 210), glisser-déposer, 8 poignées, magnétisme, annuler / rétablir,
 * gestion des champs, calques, propriétés, synchronisation page 1 → page 2, aperçu PDF réel (rendu serveur).
 */
(() => {
  'use strict';
  const bootEl = document.getElementById('bdBoot');
  if (!bootEl) return;
  const boot = JSON.parse(bootEl.textContent);
  const W = 148, H = 210, PT = 25.4 / 72;
  const csrf = document.getElementById('bdCsrf').value;
  const I18N = boot.i18n || {};
  const L = (k, r = {}) => { let s = I18N['bd.js.' + k] ?? k; for (const [a, b] of Object.entries(r)) s = s.split('{' + a + '}').join(b); return s; };
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];
  const h = (tag, attrs = {}, ...kids) => {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') n.className = v; else if (k === 'text') n.textContent = v; else if (k === 'style') Object.assign(n.style, v);
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else n.setAttribute(k, v === true ? '' : v);
    }
    for (const k of kids.flat()) if (k !== null && k !== undefined && k !== false) n.append(k instanceof Node ? k : document.createTextNode(String(k)));
    return n;
  };
  const clone = (o) => JSON.parse(JSON.stringify(o));
  const uid = () => 'e' + Math.random().toString(36).slice(2, 10);
  const round = (v, d = 2) => Math.round(v * 10 ** d) / 10 ** d;

  // ------------------------------------------------------------------ État
  let tpl = clone(boot.template);
  let version = tpl.version || 1;
  delete tpl._cache; delete tpl.id; delete tpl.version; delete tpl.is_archived; delete tpl.updated_at;
  let pi = 0;            // page affichée (0 = original, 1 = duplicata)
  let selId = null;      // élément sélectionné
  let S = 3;             // pixels par mm
  let fitS = 3;
  let dirty = false;
  let editingField = null;
  const undoStack = [], redoStack = [];
  let typing = false;

  const page = () => tpl.pages[pi];
  const els = () => page().elements;
  const sel = () => els().find((e) => e.id === selId) || null;
  const grid = () => Math.max(0.5, +tpl.settings.grid || 1);

  function commit() {
    undoStack.push(JSON.stringify(tpl));
    if (undoStack.length > 150) undoStack.shift();
    redoStack.length = 0;
    setDirty(true);
  }
  function setDirty(v) { dirty = v; $('#saveState').textContent = v ? L('unsaved') : ''; $('#saveState').className = 'bd-status small ' + (v ? 'text-warning-emphasis' : 'text-success'); updButtons(); }
  function undo() { if (!undoStack.length) return; redoStack.push(JSON.stringify(tpl)); tpl = JSON.parse(undoStack.pop()); afterHistory(); }
  function redo() { if (!redoStack.length) return; undoStack.push(JSON.stringify(tpl)); tpl = JSON.parse(redoStack.pop()); afterHistory(); }
  function afterHistory() { if (!sel()) selId = null; setDirty(true); renderAll(); }
  function updButtons() { $('#btnUndo').disabled = !undoStack.length; $('#btnRedo').disabled = !redoStack.length; $('#btnDupEl').disabled = !selId; }

  // ------------------------------------------------------------------ Couleurs & textes
  const company = boot.company || {};
  function color(c, pg = page()) {
    if (!c) return null;
    if (c === 'accent') c = pg.accent || 'brand';
    if (c === 'brand') return company.brand || '#1f3a93';
    if (c === 'brand2') return company.brand2 || '#f39c12';
    return c;
  }
  const sampleOn = () => $('#optSample').checked;
  const sample = {
    customer: { name: 'Société Atlas Média', company: 'Atlas Média SARL', phone: '0661 23 45 67', address: '45 bd Zerktouni', city: 'Casablanca', ice: '001525874000045', email: 'contact@atlas.ma' },
    items: [['CV-350', 'Cartes de visite 350 g', 500, 0.8], ['FLY-A5', 'Flyers A5 recto-verso', 1000, 0.45], ['BCH-3M', 'Bâche 3 × 1 m', 2, 240]],
  };
  const today = new Date().toLocaleDateString('fr-FR');
  function resolve(text, pg = page(), pIdx = pi) {
    return String(text ?? '').replace(/\{([a-z_]+(?:\.[a-z0-9_]+)?)\}/g, (m, k) => {
      if (k === 'number') return boot.sampleNumber || 'BC-0001';
      if (k === 'copy_label') return pg.label || '';
      if (k === 'copy_label_ar') return pg.label_ar || '';
      if (k === 'footer') return pg.footer || '';
      if (k === 'page') return String(pIdx + 1);
      if (k === 'pages') return '2';
      if (k === 'sheet') return String(pIdx + 1);
      if (k === 'sheets') return '2';
      if (k === 'date') return today;
      if (k === 'series') return '';
      if (k === 'doc_title') return tpl.name;
      if (['total', 'subtotal'].includes(k)) return sampleOn() ? '1 418,40' : '';
      if (k === 'total_words') return sampleOn() ? 'Mille quatre cent dix-huit dirhams et quarante centimes' : '';
      if (k.startsWith('company.')) return company[k.slice(8)] ?? '';
      if (k.startsWith('field.')) { const f = tpl.fields[k.slice(6)]; return f ? (f.default || '') : ''; }
      return m;
    });
  }
  const isRtl = (s) => /[\u0590-\u08FF\uFB1D-\uFEFC]/.test(s) && (s.match(/[\u0590-\u08FF\uFB1D-\uFEFC]/) || { index: 0 }).index <= (s.search(/[A-Za-z0-9]/) === -1 ? Infinity : s.search(/[A-Za-z0-9]/));
  const fontFam = (f) => ({ serif: 'BonSerif, serif', mono: 'BonMono, monospace' }[f] || 'BonSans, sans-serif');
  const px = (mm) => mm * S + 'px';
  const fpx = (pt) => pt * PT * S + 'px';

  // ------------------------------------------------------------------ Rendu du canevas
  const pageEl = $('#page');
  const stage = $('#stage');

  function visibility(e, pIdx = pi) {
    const copy = pIdx === 0 ? 'original' : 'duplicate';
    if (e.hidden) return false;
    if (e.show_on && e.show_on !== 'both' && e.show_on !== copy) return false;
    if (e.type === 'field') {
      const f = tpl.fields[e.props.key];
      if (!f || f.visible === false) return false;
      if (f.show_on && f.show_on !== 'both' && f.show_on !== copy) return false;
    }
    return true;
  }

  function renderPage() {
    const pg = page();
    pageEl.innerHTML = '';
    pageEl.style.width = px(W);
    pageEl.style.height = px(H);
    pageEl.style.background = color(pg.settings?.bg) || '#ffffff';
    pageEl.classList.toggle('dup', pi === 1);
    if (pg.settings?.watermark && pg.settings.watermark_text) {
      pageEl.append(h('div', { class: 'bd-wm', text: pg.settings.watermark_text, style: { color: color(pg.settings.watermark_color) || '#d9dde3', fontSize: px(22) } }));
    }
    if ($('#optGuides').checked) {
      const m = +tpl.settings.safe_margin || 0;
      if (m > 0) pageEl.append(h('div', { class: 'bd-safe', style: { left: px(m), top: px(m), width: px(W - 2 * m), height: px(H - 2 * m) } }));
      pageEl.append(h('div', { class: 'bd-center-v', style: { left: px(W / 2) } }));
    }
    pg.elements.forEach((e, i) => pageEl.append(renderEl(e, i)));
    renderSelection();
  }

  function box(e) { return { left: px(e.x), top: px(e.y), width: px(e.w), height: px(e.h) }; }

  function textCss(p) {
    return {
      fontFamily: fontFam(p.font), fontSize: fpx(+p.size || 9), fontWeight: p.bold ? '700' : '400', fontStyle: p.italic ? 'italic' : 'normal',
      color: color(p.color) || '#222', lineHeight: String(+p.lh || 1.2), textTransform: p.upper ? 'uppercase' : 'none',
    };
  }

  function renderEl(e, i) {
    const p = e.props || {};
    const d = h('div', { class: 'bd-el bd-t-' + e.type + (e.id === selId ? ' is-sel' : '') + (visibility(e) ? '' : ' is-off') + (e.locked ? ' is-locked' : ''), 'data-id': e.id, style: { ...box(e), zIndex: i + 1 } });
    const borderCss = (b, w, r) => ({ border: b && color(b) ? `${Math.max(1, (+w || 0.3) * S)}px solid ${color(b)}` : 'none', borderRadius: px(+r || 0) });
    switch (e.type) {
      case 'text': {
        const txt = resolve(p.text);
        const rtl = p.dir === 'rtl' || (p.dir !== 'ltr' && isRtl(txt));
        let align = p.align || 'left';
        if (align === 'start') align = rtl ? 'right' : 'left';
        const inner = h('div', { class: 'bd-txt', dir: rtl ? 'rtl' : 'ltr', text: txt, style: { ...textCss(p), textAlign: align, padding: px(+p.pad || 0), background: color(p.bg) || 'transparent',
          ...borderCss(p.border, p.border_w, p.radius), justifyContent: { top: 'flex-start', middle: 'center', bottom: 'flex-end' }[p.valign || 'top'] } });
        if (p.rot) { inner.style.transform = `rotate(${-p.rot}deg)`; if (p.rot % 180) { inner.style.width = px(e.h); inner.style.height = px(e.w); inner.style.left = px((e.w - e.h) / 2); inner.style.top = px((e.h - e.w) / 2); inner.style.position = 'absolute'; } }
        d.append(inner);
        break;
      }
      case 'image': {
        const src = p.src === 'logo' ? boot.logo : (p.src || '').startsWith('asset:') ? assetUrl(p.src.slice(6)) : '';
        const st = { objectFit: p.fit === 'cover' ? 'cover' : p.fit === 'stretch' ? 'fill' : 'contain', objectPosition: (p.align || 'center') + ' center', ...borderCss(p.border, p.border_w, p.radius) };
        d.append(src ? h('img', { src, alt: '', draggable: 'false', style: st }) : h('div', { class: 'bd-ph', text: p.src === 'logo' ? L('no_logo') : L('no_image') }));
        break;
      }
      case 'rect': d.append(h('div', { class: 'bd-shape', style: { background: color(p.fill) || 'transparent', border: p.stroke && color(p.stroke) ? `${Math.max(1, (+p.stroke_w || 0.3) * S)}px ${p.dash || 'solid'} ${color(p.stroke)}` : 'none', borderRadius: px(+p.radius || 0) } })); break;
      case 'ellipse': d.append(h('div', { class: 'bd-shape', style: { background: color(p.fill) || 'transparent', border: p.stroke && color(p.stroke) ? `${Math.max(1, (+p.stroke_w || 0.3) * S)}px solid ${color(p.stroke)}` : 'none', borderRadius: '50%' } })); break;
      case 'line': {
        const bw = Math.max(1, (+p.stroke_w || 0.3) * S) + 'px ' + (p.dash || 'solid') + ' ' + (color(p.stroke) || '#333');
        d.append(h('div', { class: 'bd-line', style: p.orient === 'v' ? { borderLeft: bw, height: '100%', width: 0, margin: '0 auto' } : { borderTop: bw, width: '100%', height: 0, marginTop: px(e.h / 2) } }));
        break;
      }
      case 'icon': d.append(h('div', { class: 'bd-icon', text: p.glyph || '★', style: { color: color(p.color) || '#333', fontSize: px(Math.min(e.w, e.h) * 0.85) } })); break;
      case 'qrcode': d.append(qrSvg(), h('div', { class: 'bd-code-cap', text: resolve(p.content) })); break;
      case 'barcode': d.append(barSvg(e, p), p.text !== false ? h('div', { class: 'bd-code-cap', text: resolve(p.content), style: { fontSize: px(Math.min(3, e.h * 0.2)) } }) : null); break;
      case 'field': d.append(renderField(e, p)); break;
      case 'table': d.append(renderTable(e, p)); break;
    }
    return d;
  }

  function qrSvg() {
    // Motif indicatif (le vrai code QR est calculé dans le PDF)
    const n = 21; let r = '';
    for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) {
      const finder = (x < 7 && y < 7) || (x > 13 && y < 7) || (x < 7 && y > 13);
      const on = finder ? ((x % 14 === 0 || x % 14 === 6 || y % 14 === 0 || y % 14 === 6) || (x % 14 >= 2 && x % 14 <= 4 && y % 14 >= 2 && y % 14 <= 4)) : ((x * 7 + y * 13 + x * y) % 5 < 2);
      if (on) r += `<rect x="${x}" y="${y}" width="1" height="1"/>`;
    }
    const s = h('div', { class: 'bd-code' }); s.innerHTML = `<svg viewBox="-1 -1 23 23" preserveAspectRatio="xMidYMid meet"><g fill="currentColor">${r}</g></svg>`; return s;
  }
  function barSvg(e, p) {
    let x = 0, r = ''; const txt = resolve(p.content);
    for (let i = 0; i < 40 + txt.length * 4; i++) { const w = 1 + ((i * 7 + txt.charCodeAt(i % Math.max(1, txt.length)) || 0) % 3); if (i % 2 === 0) r += `<rect x="${x}" y="0" width="${w}" height="10"/>`; x += w; }
    const s = h('div', { class: 'bd-code bar', style: { color: color(p.color) || '#000', height: p.text !== false ? '78%' : '100%' } });
    s.innerHTML = `<svg viewBox="0 0 ${x} 10" preserveAspectRatio="none"><g fill="currentColor">${r}</g></svg>`; return s;
  }

  function renderField(e, p) {
    const f = tpl.fields[p.key];
    if (!f) return h('div', { class: 'bd-ph', text: L('missing_field') });
    const label = (f.label || '');
    const rtl = isRtl(label);
    const lab = (txt, extra = {}) => h('span', { class: 'bd-f-label', dir: 'auto', text: txt, style: { fontSize: fpx(+p.label_size || 7.5), fontWeight: p.label_bold === false ? 400 : 700, color: color(p.label_color) || '#333', fontFamily: fontFam(p.font), ...extra } });
    const valStyle = { fontSize: fpx(+p.value_size || 9), color: color(p.color) || '#000', fontFamily: fontFam(p.font) };
    const lineC = color(p.line_color) || '#9aa0a6';
    const wrap = h('div', { class: 'bd-f bd-f-' + f.type + (rtl ? ' rtl' : ''), dir: rtl ? 'rtl' : 'ltr' });
    if (['customer', 'shipping', 'payment'].includes(f.type)) {
      wrap.classList.add('bd-f-block');
      Object.assign(wrap.style, { border: p.border && color(p.border) ? `1px solid ${color(p.border)}` : 'none', borderRadius: px(+p.radius || 0), background: color(p.bg) || 'transparent' });
      wrap.append(h('div', { class: 'bd-f-title', dir: 'auto', text: label, style: { background: color(p.title_bg) || 'transparent', color: color(p.title_color) || '#fff', fontSize: fpx(+p.label_size || 7.5), fontFamily: fontFam(p.font) } }));
      const body = h('div', { class: 'bd-f-lines' });
      (f.lines || []).forEach((l) => body.append(h('div', { class: 'bd-f-row', style: { borderBottom: `1px ${p.style === 'dotted' ? 'dotted' : 'solid'} ${lineC}` } },
        lab(l.label, { fontWeight: 400 }), h('span', { class: 'bd-f-val', dir: 'auto', text: sampleOn() ? (sample.customer[l.key] || '') : '', style: valStyle }))));
      wrap.append(body);
      return wrap;
    }
    if (f.type === 'qrcode') { const q = qrSvg(); q.style.color = color(p.color) || '#000'; return q; }
    if (f.type === 'barcode') return barSvg(e, { content: f.content || '{number}', color: p.color, text: true });
    if (f.type === 'signature' || f.type === 'image') {
      Object.assign(wrap.style, { border: `1px ${f.type === 'image' ? 'dashed' : (p.dash || 'solid')} ${lineC}`, borderRadius: px(+p.radius || 0), background: color(p.bg) || 'transparent', padding: px(0.8) });
      wrap.append(lab(label)); return wrap;
    }
    if (f.type === 'checkbox') {
      wrap.classList.add('bd-f-check');
      wrap.append(h('span', { class: 'bd-f-box', style: { width: px(3.6), height: px(3.6), borderColor: color(p.color) || '#333' } }), lab(label, { fontWeight: 400, fontSize: fpx(+p.value_size || 9) }));
      return wrap;
    }
    if (f.type === 'free_text') {
      if (p.style === 'box') Object.assign(wrap.style, { border: `1px solid ${lineC}`, borderRadius: px(1), padding: px(1.5) });
      if (p.label_pos !== 'none' && label) wrap.append(lab(label));
      wrap.append(h('div', { class: 'bd-f-val', dir: 'auto', text: f.default || '', style: { ...valStyle, fontSize: fpx(+p.value_size || 7.5) } }));
      return wrap;
    }
    // champs à ligne(s)
    wrap.classList.add('bd-f-line', 'lp-' + (p.label_pos || 'left'));
    if (label && p.label_pos !== 'none') wrap.append(lab(label));
    const vals = h('div', { class: 'bd-f-vals' });
    const n = Math.max(1, +p.lines || 1);
    let shown = f.default || '';
    if (f.type === 'date' && !shown) shown = sampleOn() ? today : '';
    if (f.type === 'dropdown' && p.show_options) shown = (f.options || []).map((o) => '☐ ' + o).join('   ');
    for (let i = 0; i < n; i++) {
      const st = p.style === 'box' ? { border: `1px solid ${lineC}`, borderRadius: px(+p.radius || 0) } : p.style === 'none' ? {} : { borderBottom: `1px ${p.style === 'dotted' ? 'dotted' : 'solid'} ${lineC}` };
      vals.append(h('div', { class: 'bd-f-slot', dir: 'auto', text: i === 0 ? (f.type === 'date' && !shown ? '      /      /' : shown) : '', style: { ...st, ...valStyle } }));
    }
    wrap.append(vals);
    return wrap;
  }

  function tableHeight(p) {
    const rows = Math.max(1, +p.rows || 10), rowH = Math.max(3, +p.row_h || 6), head = Math.max(3, +p.header_h || 7);
    const tot = ['subtotal', 'discount', 'tax', 'total', 'deposit', 'balance'].filter((k) => p.totals?.[k]).length;
    return round(head + rows * rowH + (tot ? 1.2 + tot * Math.max(4.5, rowH * 0.85) : 0));
  }

  function renderTable(e, p) {
    const cols = p.columns || [];
    const sum = cols.reduce((a, c) => a + Math.max(1, +c.w || 10), 0) || 1;
    const rows = Math.max(1, +p.rows || 10), rowH = Math.max(3, +p.row_h || 6), headH = Math.max(3, +p.header_h || 7);
    const border = color(p.border) || '#8a9099';
    const bw = Math.max(1, (+p.border_w || 0.25) * S) + 'px';
    const wrap = h('div', { class: 'bd-tbl', style: { fontFamily: fontFam(p.font) } });
    const t = h('table', { style: { width: '100%', height: px(headH + rows * rowH), border: `${bw} solid ${border}` } });
    const hr = h('tr', { style: { height: px(headH), background: color(p.header_bg) || 'transparent', color: color(p.header_color) || '#fff' } });
    cols.forEach((c) => hr.append(h('th', { text: c.label, dir: 'auto', style: { width: (Math.max(1, +c.w || 10) / sum * 100) + '%', fontSize: fpx(+p.header_size || 7), borderLeft: `1px solid ${border}` } })));
    t.append(hr);
    const items = sampleOn() ? sample.items : [];
    for (let r = 0; r < rows; r++) {
      const it = items[r];
      const tr = h('tr', { style: { height: px(rowH), background: r % 2 && color(p.stripe) ? color(p.stripe) : 'transparent', borderTop: `1px ${p.row_lines === 'dotted' ? 'dotted' : 'solid'} ${border}` } });
      cols.forEach((c) => {
        let v = '';
        if (it) v = { code: it[0], designation: it[1], qty: it[2], price: it[3].toFixed(2).replace('.', ','), total: (it[2] * it[3]).toFixed(2).replace('.', ','), index: r + 1 }[c.type] ?? '';
        else if (c.type === 'index' && sampleOn()) v = '';
        tr.append(h('td', { text: v, style: { fontSize: fpx(+p.size || 8), textAlign: c.align || (['qty', 'price', 'total'].includes(c.type) ? 'right' : c.type === 'index' ? 'center' : 'left'), borderLeft: `1px solid ${border}` } }));
      });
      t.append(tr);
    }
    wrap.append(t);
    const keys = ['subtotal', 'discount', 'tax', 'total', 'deposit', 'balance'].filter((k) => p.totals?.[k]);
    if (keys.length) {
      const defs = { subtotal: 'Total HT', discount: 'Remise', tax: 'TVA', total: 'Total TTC', deposit: 'Acompte', balance: 'Reste à payer' };
      const tw = Math.min(e.w, Math.max(30, +p.totals_w || 52));
      const th = Math.max(4.5, rowH * 0.85);
      const tb = h('div', { class: 'bd-totals', style: { width: px(tw), marginTop: px(1.2), marginInlineStart: 'auto' } });
      const sub = 1418.4 / 1.2;
      const vals = { subtotal: sub, discount: 0, tax: sub * 0.2, total: 1418.4, deposit: 500, balance: 918.4 };
      keys.forEach((k) => {
        const big = k === 'total' || k === 'balance';
        const bg = big ? color(p.total_bg) : null;
        tb.append(h('div', { class: 'bd-tot-row', style: { height: px(th), border: `${bw} solid ${border}`, borderTop: 'none', background: bg || 'transparent', color: bg ? '#fff' : '#111', fontSize: fpx(+p.size || 8) } },
          h('span', { text: (p.labels?.[k] || defs[k]) + (k === 'tax' && p.totals.tax_rate ? ' ' + p.totals.tax_rate + ' %' : '') }),
          h('span', { text: sampleOn() ? vals[k].toFixed(2).replace('.', ',') + ' ' + (p.currency || 'DH') : '' })));
      });
      tb.firstChild && (tb.firstChild.style.borderTop = `${bw} solid ${border}`);
      wrap.append(tb);
    }
    return wrap;
  }

  // ------------------------------------------------------------------ Sélection, glisser, redimensionner
  let selBox = null;
  function renderSelection() {
    $$('.bd-el.is-sel', pageEl).forEach((n) => n.classList.remove('is-sel'));
    selBox?.remove(); selBox = null;
    const e = sel();
    if (!e) return;
    $(`.bd-el[data-id="${CSS.escape(e.id)}"]`, pageEl)?.classList.add('is-sel');
    selBox = h('div', { class: 'bd-selbox' + (e.locked ? ' locked' : ''), style: box(e) });
    if (!e.locked) ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'].forEach((d) => selBox.append(h('span', { class: 'bd-h bd-h-' + d, 'data-h': d })));
    selBox.append(h('span', { class: 'bd-dim', text: `${round(e.w, 1)} × ${round(e.h, 1)} mm` }));
    pageEl.append(selBox);
  }

  function select(id) { selId = id; editingField = null; renderSelection(); renderProps(); renderLayers(); updButtons(); }

  const snap = (v) => round(Math.round(v / grid()) * grid());
  let drag = null;
  pageEl.addEventListener('pointerdown', (ev) => {
    const handle = ev.target.closest('.bd-h');
    const elNode = ev.target.closest('.bd-el');
    const e = handle ? sel() : elNode ? els().find((x) => x.id === elNode.dataset.id) : null;
    if (!e) { if (ev.target === pageEl || ev.target.closest('.bd-safe,.bd-wm,.bd-center-v')) select(null); return; }
    if (!handle && e.id !== selId) select(e.id);
    if (e.locked) return;
    ev.preventDefault();
    pageEl.setPointerCapture(ev.pointerId);
    drag = { mode: handle ? handle.dataset.h : 'move', sx: ev.clientX, sy: ev.clientY, o: { x: e.x, y: e.y, w: e.w, h: e.h }, moved: false, e };
  });
  pageEl.addEventListener('pointermove', (ev) => {
    const r = pageEl.getBoundingClientRect();
    $('#cursorPos').textContent = `x ${round((ev.clientX - r.left) / S, 1)} · y ${round((ev.clientY - r.top) / S, 1)} mm`;
    if (!drag) return;
    const dx = (ev.clientX - drag.sx) / S, dy = (ev.clientY - drag.sy) / S;
    if (!drag.moved && Math.abs(dx) + Math.abs(dy) < 0.4) return;
    if (!drag.moved) { commit(); drag.moved = true; }
    const { o, e } = drag;
    const free = ev.altKey;
    const sn = (v) => (free ? round(v) : snap(v));
    if (drag.mode === 'move') {
      let nx = sn(o.x + dx), ny = sn(o.y + dy);
      // magnétisme : centre de page
      if (!free && Math.abs(nx + e.w / 2 - W / 2) < 1.2) nx = round(W / 2 - e.w / 2);
      e.x = nx; e.y = ny;
    } else {
      const m = drag.mode; let { x, y, w, h: hh } = o;
      if (m.includes('e')) w = Math.max(1, sn(o.x + o.w + dx) - o.x);
      if (m.includes('s')) hh = Math.max(1, sn(o.y + o.h + dy) - o.y);
      if (m.includes('w')) { const nx = Math.min(sn(o.x + dx), o.x + o.w - 1); w = o.x + o.w - nx; x = nx; }
      if (m.includes('n')) { const ny = Math.min(sn(o.y + dy), o.y + o.h - 1); hh = o.y + o.h - ny; y = ny; }
      e.x = round(x); e.y = round(y); e.w = round(w); e.h = e.type === 'table' ? e.h : round(hh);
    }
    const n = $(`.bd-el[data-id="${CSS.escape(e.id)}"]`, pageEl);
    if (drag.mode !== 'move' || e.type === 'table' || e.type === 'field' || e.type === 'text') n.replaceWith(renderEl(e, els().indexOf(e))); else Object.assign(n.style, box(e));
    renderSelection();
    syncGeomInputs();
  });
  const endDrag = () => { if (drag?.moved) { renderProps(); } drag = null; };
  pageEl.addEventListener('pointerup', endDrag);
  pageEl.addEventListener('pointercancel', endDrag);
  pageEl.addEventListener('dblclick', (ev) => { const n = ev.target.closest('.bd-el'); if (!n) return; const t = $('#props textarea[data-k="text"]'); if (t) { t.focus(); t.select(); } });

  // ------------------------------------------------------------------ Ajout d'éléments
  function addEl(type, props, geom = {}, extra = {}) {
    commit();
    const e = { id: uid(), type, name: '', x: 20, y: 30, w: 50, h: 8, show_on: 'both', copy_specific: false, locked: false, hidden: false, props, ...geom, ...extra };
    if (type === 'table') e.h = tableHeight(props);
    els().push(e);
    select(e.id);
    renderPage();
    return e;
  }
  const T = (text, o = {}) => ({ text, font: 'sans', size: 9, bold: false, italic: false, color: '#222222', align: 'left', valign: 'top', lh: 1.2, upper: false, dir: 'auto', bg: null, border: null, border_w: 0.3, radius: 0, pad: 0, rot: 0, ...o });
  const adders = {
    heading: () => addEl('text', T(L('new_heading'), { size: 16, bold: true, color: 'brand' }), { w: 80, h: 9, x: 34 }),
    text: () => addEl('text', T(L('new_text')), { w: 60, h: 10 }),
    number: () => addEl('text', T('N° {number}', { size: 14, bold: true, color: '#c0392b', align: 'right' }), { x: 88, y: 12, w: 52, h: 8 }),
    copy: () => addEl('text', T('{copy_label}', { size: 8, bold: true, color: '#ffffff', bg: 'accent', align: 'center', valign: 'middle', radius: 1, upper: true }), { x: 44, y: 40, w: 60, h: 6 }, { copy_specific: true }),
    company: () => addEl('text', T('{company.name}\n{company.activity}\n{company.address} {company.city}\nTél. {company.phone} · {company.email}', { size: 7.5 }), { x: 8, y: 8, w: 70, h: 18 }),
    legal: () => addEl('text', T('ICE {company.ice} · IF {company.if} · RC {company.rc} · Patente {company.patente}', { size: 6, color: '#555555', align: 'center', valign: 'middle' }), { x: 8, y: 198, w: 132, h: 5 }),
    logo: () => addEl('image', { src: 'logo', fit: 'contain', align: 'left', border: null, border_w: 0.3, radius: 0 }, { x: 8, y: 8, w: 30, h: 16 }),
    image: () => $('#imgInput').click(),
    icon: () => addEl('icon', { glyph: '★', color: 'accent' }, { w: 6, h: 6 }),
    rect: () => addEl('rect', { fill: null, stroke: '#333333', stroke_w: 0.3, radius: 1.5, dash: 'solid' }, { w: 40, h: 20 }),
    band: () => addEl('rect', { fill: 'brand', stroke: null, stroke_w: 0.3, radius: 0, dash: 'solid' }, { x: 0, y: 0, w: W, h: 4 }),
    ellipse: () => addEl('ellipse', { fill: null, stroke: '#333333', stroke_w: 0.3 }, { w: 20, h: 20 }),
    hline: () => addEl('line', { stroke: '#333333', stroke_w: 0.3, dash: 'solid', orient: 'h' }, { x: 8, w: 132, h: 1 }),
    vline: () => addEl('line', { stroke: '#333333', stroke_w: 0.3, dash: 'solid', orient: 'v' }, { w: 1, h: 30 }),
    table: () => {
      if (els().some((e) => e.type === 'table')) { toast(L('one_table')); return; }
      addEl('table', { columns: [{ key: 'code', label: 'Code', type: 'code', w: 14, align: '' }, { key: 'qty', label: 'Qté', type: 'qty', w: 10, align: '' }, { key: 'designation', label: 'Désignation', type: 'designation', w: 44, align: '' },
        { key: 'price', label: 'P.U.', type: 'price', w: 15, align: '' }, { key: 'total', label: 'Total', type: 'total', w: 17, align: '' }], rows: 10, row_h: 6, header_h: 7, header_bg: 'accent', header_color: '#ffffff', header_size: 7, size: 8,
        border: '#8a9099', border_w: 0.25, stripe: null, auto_calc: true, totals: { subtotal: true, discount: false, tax: true, tax_rate: 20, total: true, deposit: false, balance: false }, totals_w: 52, currency: 'DH', labels: {}, font: 'sans', total_bg: 'accent', row_lines: 'solid' },
      { x: 8, y: 80, w: 132 });
    },
    qrcode: () => addEl('qrcode', { content: '{number}', color: '#000000', text: true }, { w: 18, h: 18 }),
    barcode: () => addEl('barcode', { content: '{number}', color: '#000000', text: true }, { w: 45, h: 12 }),
  };
  $$('[data-add]').forEach((b) => b.addEventListener('click', () => adders[b.dataset.add]?.()));
  $('#imgInput').addEventListener('change', async (ev) => {
    const f = ev.target.files[0]; ev.target.value = '';
    if (!f) return;
    const r = await upload(f);
    if (!r) return;
    const ratio = r.px[1] && r.px[0] ? r.px[1] / r.px[0] : 1;
    const target = sel();
    if (target && target.type === 'image' && ev.target.dataset.replace === '1') { commit(); target.props.src = r.src; renderAll(); }
    else addEl('image', { src: r.src, fit: 'contain', align: 'center', border: null, border_w: 0.3, radius: 0 }, { w: 40, h: round(Math.min(120, 40 * ratio)) });
    ev.target.dataset.replace = '';
  });
  const assetUrl = (name) => boot.urls.assetShow + (boot.urls.assetShow.includes('?') ? '&' : '?') + 'f=' + encodeURIComponent(name);
  async function upload(file) {
    const fd = new FormData(); fd.append('file', file); fd.append('_csrf', csrf);
    try {
      const res = await fetch(boot.urls.asset, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf } });
      const d = await res.json();
      if (!d.success) { toast(d.message, 'danger'); return null; }
      return d;
    } catch { toast(L('network'), 'danger'); return null; }
  }

  // ------------------------------------------------------------------ Panneau des propriétés
  const props = $('#props');
  const PLACEHOLDERS = ['{number}', '{copy_label}', '{copy_label_ar}', '{footer}', '{date}', '{page}', '{pages}', '{doc_title}', '{total}', '{total_words}',
    '{company.name}', '{company.name_ar}', '{company.activity}', '{company.address}', '{company.city}', '{company.phone}', '{company.phone2}', '{company.whatsapp}', '{company.email}', '{company.website}',
    '{company.ice}', '{company.if}', '{company.rc}', '{company.patente}', '{company.slogan}'];

  function group(title, ...rows) { return h('div', { class: 'bd-pgroup' }, h('div', { class: 'bd-pgroup-t', text: title }), ...rows); }
  function row(label, control, wide = false) { return h('label', { class: 'bd-prow' + (wide ? ' wide' : '') }, h('span', { text: label }), control); }
  // Contrôle générique lié à obj[k]
  function ctl(obj, k, type, opts = {}) {
    const after = opts.after || (() => renderPage());
    const set = (v) => { if (!typing) { commit(); typing = true; } obj[k] = v; after(); };
    let n;
    if (type === 'select') {
      n = h('select', { class: 'form-select form-select-sm', 'data-k': k }, ...opts.options.map(([v, t]) => h('option', { value: v, text: t, selected: String(obj[k] ?? '') === String(v) })));
      n.addEventListener('change', () => { typing = false; set(opts.num ? +n.value : n.value); typing = false; opts.rerender && renderProps(); });
    } else if (type === 'check') {
      n = h('input', { type: 'checkbox', class: 'form-check-input', 'data-k': k, checked: opts.invert ? !obj[k] : !!obj[k] });
      n.addEventListener('change', () => { typing = false; set(opts.invert ? !n.checked : n.checked); typing = false; opts.rerender && renderProps(); });
    } else if (type === 'textarea') {
      n = h('textarea', { class: 'form-control form-control-sm', rows: opts.rows || 3, dir: 'auto', 'data-k': k }); n.value = obj[k] ?? '';
      n.addEventListener('input', () => set(n.value));
    } else if (type === 'color') {
      return colorCtl(obj, k, opts);
    } else {
      n = h('input', { type: type === 'num' ? 'number' : 'text', class: 'form-control form-control-sm', 'data-k': k, step: opts.step ?? (type === 'num' ? 0.1 : null), min: opts.min ?? null, max: opts.max ?? null, maxlength: opts.maxlength ?? null, dir: type === 'num' ? null : 'auto' });
      n.value = obj[k] ?? '';
      n.addEventListener('input', () => { if (type === 'num' && n.value === '') return; set(type === 'num' ? +n.value : n.value); });
    }
    n.addEventListener('blur', () => { typing = false; });
    return n;
  }
  function colorCtl(obj, k, opts = {}) {
    const v = obj[k] ?? null;
    const isTok = ['brand', 'brand2', 'accent'].includes(v);
    const s = h('select', { class: 'form-select form-select-sm' },
      opts.noNone ? null : h('option', { value: '', text: L('none'), selected: !v }),
      h('option', { value: 'brand', text: L('brand'), selected: v === 'brand' }), h('option', { value: 'brand2', text: L('brand2'), selected: v === 'brand2' }),
      opts.noAccent ? null : h('option', { value: 'accent', text: L('accent'), selected: v === 'accent' }),
      h('option', { value: 'custom', text: L('custom'), selected: !!v && !isTok }));
    const c = h('input', { type: 'color', class: 'form-control form-control-color form-control-sm', value: v && !isTok ? v : '#333333', hidden: !v || isTok });
    const sw = h('span', { class: 'bd-sw', style: { background: color(v) || 'transparent' } });
    const apply = (nv) => { commit(); obj[k] = nv; sw.style.background = color(nv) || 'transparent'; (opts.after || renderPage)(); };
    s.addEventListener('change', () => { c.hidden = s.value !== 'custom'; apply(s.value === 'custom' ? c.value : (s.value || null)); });
    c.addEventListener('input', () => { if (!typing) { commit(); typing = true; } obj[k] = c.value; sw.style.background = c.value; (opts.after || renderPage)(); });
    c.addEventListener('change', () => { typing = false; });
    return h('div', { class: 'bd-color' }, sw, s, c);
  }
  const fontOpts = [['sans', 'Sans (DejaVu)'], ['serif', 'Serif'], ['mono', 'Mono']];
  const alignOpts = () => [['left', L('left')], ['center', L('center')], ['right', L('right')], ['start', L('start')]];
  const dashOpts = () => [['solid', L('solid')], ['dashed', L('dashed')], ['dotted', L('dotted')]];

  function syncGeomInputs() {
    const e = sel(); if (!e) return;
    ['x', 'y', 'w', 'h'].forEach((k) => { const n = $(`#props input[data-k="${k}"]`); if (n && document.activeElement !== n) n.value = e[k]; });
  }

  function renderProps() {
    props.innerHTML = '';
    const e = sel();
    if (!e) return renderPageProps();
    const p = e.props;
    const head = h('div', { class: 'bd-props-head' }, h('b', { text: L('type_' + e.type) }),
      h('div', { class: 'btn-group btn-group-sm' },
        h('button', { class: 'btn btn-outline-secondary', title: L('front'), onclick: () => zMove(1) }, h('i', { class: 'bi bi-front' })),
        h('button', { class: 'btn btn-outline-secondary', title: L('back'), onclick: () => zMove(-1) }, h('i', { class: 'bi bi-back' })),
        h('button', { class: 'btn btn-outline-secondary', title: L('to_other_page'), onclick: copyToOther }, h('i', { class: 'bi bi-box-arrow-right' })),
        h('button', { class: 'btn btn-outline-danger', title: L('delete'), onclick: delSel }, h('i', { class: 'bi bi-trash' }))));
    props.append(head);
    const geo = (k) => ctl(e, k, 'num', { step: 0.5, after: () => { if (e.type === 'table') e.h = tableHeight(p); renderPage(); } });
    props.append(group(L('position'),
      row(L('name'), ctl(e, 'name', 'text', { maxlength: 80, after: renderLayers }), true),
      h('div', { class: 'bd-grid4' }, row('X', geo('x')), row('Y', geo('y')), row(L('w'), geo('w')), e.type === 'table' ? row(L('h'), h('input', { class: 'form-control form-control-sm', value: e.h, disabled: true })) : row(L('h'), geo('h'))),
      h('div', { class: 'bd-align-btns' }, ...[['al', 'bi-align-start'], ['ac', 'bi-align-center'], ['ar', 'bi-align-end'], ['at', 'bi-align-top'], ['am', 'bi-align-middle'], ['ab', 'bi-align-bottom']]
        .map(([a, ic]) => h('button', { class: 'btn btn-sm btn-outline-secondary', title: L('align_' + a), onclick: () => alignPage(a) }, h('i', { class: 'bi ' + ic })))),
      row(L('show_on'), ctl(e, 'show_on', 'select', { options: [['both', L('both_pages')], ['original', L('page1_only')], ['duplicate', L('page2_only')]] }), true),
      h('div', { class: 'bd-checks' },
        h('label', { class: 'form-check' }, ctl(e, 'copy_specific', 'check', { after: renderLayers }), h('span', { class: 'form-check-label', text: L('copy_specific') })),
        h('label', { class: 'form-check' }, ctl(e, 'locked', 'check', { after: () => { renderPage(); renderLayers(); } }), h('span', { class: 'form-check-label', text: L('locked') })),
        h('label', { class: 'form-check' }, ctl(e, 'hidden', 'check', { after: () => { renderPage(); renderLayers(); } }), h('span', { class: 'form-check-label', text: L('hidden') })))));

    const textGroup = (o) => group(L('typography'),
      h('div', { class: 'bd-grid2' }, row(L('font'), ctl(o, 'font', 'select', { options: fontOpts })), row(L('size') + ' (pt)', ctl(o, 'size', 'num', { step: 0.5, min: 3, max: 72 }))),
      h('div', { class: 'bd-checks' }, ...['bold', 'italic', 'upper'].map((k) => h('label', { class: 'form-check' }, ctl(o, k, 'check'), h('span', { class: 'form-check-label', text: L(k) })))),
      h('div', { class: 'bd-grid2' }, row(L('align'), ctl(o, 'align', 'select', { options: alignOpts() })), row(L('valign'), ctl(o, 'valign', 'select', { options: [['top', L('top')], ['middle', L('middle')], ['bottom', L('bottom')]] }))),
      h('div', { class: 'bd-grid2' }, row(L('line_height'), ctl(o, 'lh', 'num', { step: 0.05, min: 0.8, max: 3 })), row(L('direction'), ctl(o, 'dir', 'select', { options: [['auto', 'Auto'], ['ltr', 'LTR'], ['rtl', 'RTL']] }))),
      row(L('color'), ctl(o, 'color', 'color', { noNone: true }), true));
    const boxGroup = (o, withBg = true) => group(L('box'),
      withBg ? row(L('background'), ctl(o, 'bg', 'color'), true) : null,
      row(L('border'), ctl(o, 'border', 'color'), true),
      h('div', { class: 'bd-grid2' }, row(L('border_w'), ctl(o, 'border_w', 'num', { step: 0.05, min: 0, max: 5 })), row(L('radius'), ctl(o, 'radius', 'num', { step: 0.5, min: 0, max: 50 }))));

    switch (e.type) {
      case 'text': {
        const ta = ctl(p, 'text', 'textarea', { rows: 4 });
        const ins = h('select', { class: 'form-select form-select-sm', 'aria-label': L('insert') }, h('option', { value: '', text: '+ ' + L('insert') }), ...PLACEHOLDERS.map((x) => h('option', { value: x, text: x })),
          ...Object.keys(tpl.fields).map((k) => h('option', { value: '{field.' + k + '}', text: '{field.' + k + '}' })));
        ins.addEventListener('change', () => { if (!ins.value) return; commit(); const s = ta.selectionStart ?? ta.value.length; p.text = ta.value.slice(0, s) + ins.value + ta.value.slice(ta.selectionEnd ?? s); ta.value = p.text; ins.value = ''; renderPage(); });
        props.append(group(L('content'), ta, ins, h('div', { class: 'small text-body-secondary', text: L('placeholder_help') })), textGroup(p), boxGroup(p),
          group(L('layout'), h('div', { class: 'bd-grid2' }, row(L('padding'), ctl(p, 'pad', 'num', { step: 0.5, min: 0, max: 20 })), row(L('rotation'), ctl(p, 'rot', 'select', { num: true, options: [[0, '0°'], [90, '90°'], [180, '180°'], [270, '270°']] })))));
        break;
      }
      case 'image': {
        const srcSel = h('select', { class: 'form-select form-select-sm' }, h('option', { value: 'logo', text: L('company_logo'), selected: p.src === 'logo' }), p.src !== 'logo' ? h('option', { value: p.src, text: L('uploaded_image'), selected: true }) : null);
        srcSel.addEventListener('change', () => { commit(); p.src = srcSel.value; renderPage(); });
        props.append(group(L('image'), row(L('source'), srcSel, true),
          h('button', { class: 'btn btn-sm btn-outline-secondary w-100', onclick: () => { $('#imgInput').dataset.replace = '1'; $('#imgInput').click(); } }, h('i', { class: 'bi bi-upload' }), ' ' + L('replace_image')),
          h('div', { class: 'bd-grid2' }, row(L('fit'), ctl(p, 'fit', 'select', { options: [['contain', L('contain')], ['cover', L('cover')], ['stretch', L('stretch')]] })), row(L('align'), ctl(p, 'align', 'select', { options: [['left', L('left')], ['center', L('center')], ['right', L('right')]] })))),
        boxGroup(p, false));
        break;
      }
      case 'rect':
        props.append(group(L('shape'), row(L('fill'), ctl(p, 'fill', 'color'), true), row(L('stroke'), ctl(p, 'stroke', 'color'), true),
          h('div', { class: 'bd-grid3' }, row(L('border_w'), ctl(p, 'stroke_w', 'num', { step: 0.05, min: 0, max: 5 })), row(L('radius'), ctl(p, 'radius', 'num', { step: 0.5, min: 0 })), row(L('dash'), ctl(p, 'dash', 'select', { options: dashOpts() })))));
        break;
      case 'ellipse':
        props.append(group(L('shape'), row(L('fill'), ctl(p, 'fill', 'color'), true), row(L('stroke'), ctl(p, 'stroke', 'color'), true), row(L('border_w'), ctl(p, 'stroke_w', 'num', { step: 0.05, min: 0, max: 5 }))));
        break;
      case 'line':
        props.append(group(L('line'), row(L('stroke'), ctl(p, 'stroke', 'color', { noNone: true }), true),
          h('div', { class: 'bd-grid3' }, row(L('border_w'), ctl(p, 'stroke_w', 'num', { step: 0.05, min: 0.05, max: 5 })), row(L('dash'), ctl(p, 'dash', 'select', { options: dashOpts() })),
            row(L('orient'), ctl(p, 'orient', 'select', { options: [['h', L('horizontal')], ['v', L('vertical')]] })))));
        break;
      case 'icon': {
        const picks = h('div', { class: 'bd-glyphs' }, ...['★', '☎', '✆', '✉', '⌂', '✓', '✔', '✗', '●', '■', '◆', '▶', '♦', '☐', '☑', '✂', '✈', '⚑', '☀', '♥'].map((g) =>
          h('button', { class: 'btn btn-sm btn-outline-secondary', text: g, onclick: () => { commit(); p.glyph = g; renderPage(); renderProps(); } })));
        props.append(group(L('icon'), row(L('glyph'), ctl(p, 'glyph', 'text', { maxlength: 4 })), picks, row(L('color'), ctl(p, 'color', 'color', { noNone: true }), true)));
        break;
      }
      case 'qrcode':
      case 'barcode':
        props.append(group(L('type_' + e.type), row(L('content'), ctl(p, 'content', 'text', { maxlength: 200 }), true), h('div', { class: 'small text-body-secondary', text: L('code_help') }),
          row(L('color'), ctl(p, 'color', 'color', { noNone: true }), true),
          e.type === 'barcode' ? h('label', { class: 'form-check' }, ctl(p, 'text', 'check'), h('span', { class: 'form-check-label', text: L('human_text') })) : null));
        break;
      case 'field': renderFieldProps(e, p); break;
      case 'table': renderTableProps(e, p); break;
    }
  }

  function renderFieldProps(e, p) {
    const f = tpl.fields[p.key];
    const keySel = h('select', { class: 'form-select form-select-sm' }, ...Object.values(tpl.fields).map((x) => h('option', { value: x.key, text: x.label + ' (' + L('ft_' + x.type) + ')', selected: x.key === p.key })));
    keySel.addEventListener('change', () => { commit(); p.key = keySel.value; renderPage(); renderProps(); });
    props.append(group(L('field'), row(L('linked_field'), keySel, true),
      h('button', { class: 'btn btn-sm btn-outline-primary w-100', onclick: () => { showTab('fields'); openField(p.key); } }, h('i', { class: 'bi bi-pencil' }), ' ' + L('edit_field_def'))));
    if (!f) return;
    const blocks = ['customer', 'shipping', 'payment'].includes(f.type);
    const lineTypes = ['text', 'number', 'date', 'dropdown'].includes(f.type);
    props.append(group(L('appearance'),
      lineTypes || f.type === 'free_text' ? h('div', { class: 'bd-grid2' }, row(L('label_pos'), ctl(p, 'label_pos', 'select', { options: [['left', L('left')], ['top', L('top')], ['none', L('none')]] })),
        row(L('style'), ctl(p, 'style', 'select', { options: [['line', L('st_line')], ['dotted', L('st_dotted')], ['box', L('st_box')], ['none', L('none')]] }))) : null,
      blocks ? row(L('style'), ctl(p, 'style', 'select', { options: [['line', L('st_line')], ['dotted', L('st_dotted')], ['none', L('none')]] }), true) : null,
      h('div', { class: 'bd-grid3' }, row(L('label_size'), ctl(p, 'label_size', 'num', { step: 0.5, min: 3 })), row(L('value_size'), ctl(p, 'value_size', 'num', { step: 0.5, min: 3 })),
        lineTypes ? row(L('lines'), ctl(p, 'lines', 'num', { step: 1, min: 1, max: 12 })) : null),
      h('div', { class: 'bd-grid2' }, row(L('font'), ctl(p, 'font', 'select', { options: fontOpts })), h('label', { class: 'form-check mt-4' }, ctl(p, 'label_bold', 'check'), h('span', { class: 'form-check-label', text: L('bold_label') }))),
      f.type === 'dropdown' ? h('label', { class: 'form-check' }, ctl(p, 'show_options', 'check'), h('span', { class: 'form-check-label', text: L('show_options') })) : null,
      row(L('label_color'), ctl(p, 'label_color', 'color', { noNone: true }), true),
      row(L('color'), ctl(p, 'color', 'color', { noNone: true }), true),
      row(L('line_color'), ctl(p, 'line_color', 'color', { noNone: true }), true),
      blocks ? row(L('title_bg'), ctl(p, 'title_bg', 'color'), true) : null,
      blocks ? row(L('title_color'), ctl(p, 'title_color', 'color', { noNone: true }), true) : null,
      blocks || ['signature', 'image'].includes(f.type) ? row(L('background'), ctl(p, 'bg', 'color'), true) : null,
      blocks ? row(L('border'), ctl(p, 'border', 'color'), true) : null,
      blocks || ['signature', 'image'].includes(f.type) || p.style === 'box' ? row(L('radius'), ctl(p, 'radius', 'num', { step: 0.5, min: 0 })) : null));
  }

  function renderTableProps(e, p) {
    const after = () => { e.h = tableHeight(p); renderPage(); syncGeomInputs(); };
    const colsBox = h('div', { class: 'bd-cols' });
    const drawCols = () => {
      colsBox.innerHTML = '';
      p.columns.forEach((c, i) => {
        const lbl = h('input', { class: 'form-control form-control-sm', value: c.label, maxlength: 60, dir: 'auto', 'aria-label': L('col_label') });
        lbl.addEventListener('input', () => { if (!typing) { commit(); typing = true; } c.label = lbl.value; renderPage(); });
        lbl.addEventListener('blur', () => { typing = false; });
        const ty = h('select', { class: 'form-select form-select-sm', 'aria-label': L('col_type') }, ...boot.types.column.map((t) => h('option', { value: t, text: L('col_' + t), selected: c.type === t })));
        ty.addEventListener('change', () => { commit(); c.type = ty.value; if (c.type !== 'text' && !p.columns.some((x, j) => j !== i && x.key === c.type)) c.key = c.type; renderPage(); });
        const w = h('input', { class: 'form-control form-control-sm', type: 'number', min: 1, max: 100, value: c.w, 'aria-label': L('col_width') });
        w.addEventListener('input', () => { if (!w.value) return; if (!typing) { commit(); typing = true; } c.w = +w.value; renderPage(); });
        w.addEventListener('blur', () => { typing = false; });
        const al = h('select', { class: 'form-select form-select-sm', 'aria-label': L('align') }, ...[['', 'Auto'], ['left', '⇤'], ['center', '↔'], ['right', '⇥']].map(([v, t]) => h('option', { value: v, text: t, selected: (c.align || '') === v })));
        al.addEventListener('change', () => { commit(); c.align = al.value; renderPage(); });
        const mv = (d) => { const j = i + d; if (j < 0 || j >= p.columns.length) return; commit(); [p.columns[i], p.columns[j]] = [p.columns[j], p.columns[i]]; drawCols(); renderPage(); };
        colsBox.append(h('div', { class: 'bd-col' }, lbl, ty, w, al,
          h('div', { class: 'btn-group btn-group-sm' }, h('button', { class: 'btn btn-outline-secondary', title: '↑', onclick: () => mv(-1) }, h('i', { class: 'bi bi-arrow-up' })),
            h('button', { class: 'btn btn-outline-secondary', title: '↓', onclick: () => mv(1) }, h('i', { class: 'bi bi-arrow-down' })),
            h('button', { class: 'btn btn-outline-danger', title: L('delete'), disabled: p.columns.length < 2, onclick: () => { commit(); p.columns.splice(i, 1); drawCols(); renderPage(); } }, h('i', { class: 'bi bi-x' })))));
      });
      colsBox.append(h('button', { class: 'btn btn-sm btn-outline-primary w-100', disabled: p.columns.length >= 10, onclick: () => {
        commit(); let k = 'col' + (p.columns.length + 1); while (p.columns.some((c) => c.key === k)) k += '_';
        p.columns.push({ key: k, label: L('new_column'), type: 'text', w: 12, align: '' }); drawCols(); renderPage();
      } }, h('i', { class: 'bi bi-plus-lg' }), ' ' + L('add_column')));
    };
    drawCols();
    const t = p.totals;
    props.append(group(L('columns'), colsBox),
      group(L('rows'), h('div', { class: 'bd-grid3' }, row(L('row_count'), ctl(p, 'rows', 'num', { step: 1, min: 1, max: 40, after })), row(L('row_h'), ctl(p, 'row_h', 'num', { step: 0.5, min: 3, max: 30, after })),
        row(L('header_h'), ctl(p, 'header_h', 'num', { step: 0.5, min: 3, max: 30, after }))),
        row(L('row_lines'), ctl(p, 'row_lines', 'select', { options: [['solid', L('solid')], ['dotted', L('dotted')]] }), true),
        row(L('stripe'), ctl(p, 'stripe', 'color'), true)),
      group(L('typography'), h('div', { class: 'bd-grid3' }, row(L('font'), ctl(p, 'font', 'select', { options: fontOpts })), row(L('size'), ctl(p, 'size', 'num', { step: 0.5, min: 3, max: 20 })), row(L('header_size'), ctl(p, 'header_size', 'num', { step: 0.5, min: 3, max: 20 }))),
        row(L('header_bg'), ctl(p, 'header_bg', 'color'), true), row(L('header_color'), ctl(p, 'header_color', 'color', { noNone: true }), true),
        row(L('border'), ctl(p, 'border', 'color', { noNone: true }), true), row(L('border_w'), ctl(p, 'border_w', 'num', { step: 0.05, min: 0.05, max: 3 }))),
      group(L('totals'),
        h('label', { class: 'form-check' }, ctl(p, 'auto_calc', 'check'), h('span', { class: 'form-check-label', text: L('auto_calc') })),
        h('div', { class: 'bd-checks' }, ...['subtotal', 'discount', 'tax', 'total', 'deposit', 'balance'].map((k) => h('label', { class: 'form-check' }, ctl(t, k, 'check', { after }), h('span', { class: 'form-check-label', text: L('tot_' + k) })))),
        h('div', { class: 'bd-grid3' }, row(L('tax_rate'), ctl(t, 'tax_rate', 'num', { step: 1, min: 0, max: 100 })), row(L('totals_w'), ctl(p, 'totals_w', 'num', { step: 1, min: 25, max: 140 })), row(L('currency'), ctl(p, 'currency', 'text', { maxlength: 8 }))),
        row(L('total_bg'), ctl(p, 'total_bg', 'color'), true),
        ...['subtotal', 'discount', 'tax', 'total', 'deposit', 'balance'].filter((k) => t[k]).map((k) => { p.labels = p.labels || {}; return row(L('label_of', { name: L('tot_' + k) }), ctl(p.labels, k, 'text', { maxlength: 40 }), true); }),
        h('div', { class: 'small text-body-secondary', text: L('formula') })));
  }

  function renderPageProps() {
    const pg = page();
    pg.settings = pg.settings || {};
    props.append(h('div', { class: 'bd-props-head' }, h('b', { text: L('page_settings', { n: pi + 1 }) })));
    props.append(group(L('copy'),
      row(L('copy_label'), ctl(pg, 'label', 'text', { maxlength: 120 }), true),
      row(L('copy_label_ar'), ctl(pg, 'label_ar', 'text', { maxlength: 120 }), true),
      row(L('accent'), ctl(pg, 'accent', 'color', { noNone: true, noAccent: true }), true),
      row(L('footer'), ctl(pg, 'footer', 'textarea', { rows: 2 }), true),
      h('div', { class: 'small text-body-secondary', text: L('copy_help') })),
    group(L('watermark'),
      h('label', { class: 'form-check' }, ctl(pg.settings, 'watermark', 'check'), h('span', { class: 'form-check-label', text: L('watermark_on') })),
      row(L('watermark_text'), ctl(pg.settings, 'watermark_text', 'text', { maxlength: 30 }), true),
      row(L('watermark_color'), ctl(pg.settings, 'watermark_color', 'color'), true),
      row(L('page_bg'), ctl(pg.settings, 'bg', 'color'), true)),
    group(L('template'),
      row(L('description'), ctl(tpl, 'description', 'textarea', { rows: 2, after: () => {} }), true),
      row(L('doc_type'), ctl(tpl, 'doc_type', 'select', { after: () => {}, options: Object.values(boot.presets || {}).map((x) => [x.code, x.name]) }), true),
      h('div', { class: 'bd-grid3' }, row(L('safe_margin'), ctl(tpl.settings, 'safe_margin', 'num', { step: 0.5, min: 0, max: 20 })), row(L('grid'), ctl(tpl.settings, 'grid', 'num', { step: 0.5, min: 0.5, max: 10, after: () => {} })),
        row(L('font'), ctl(tpl.settings, 'font', 'select', { options: fontOpts }))),
      h('div', { class: 'small text-body-secondary', text: L('a5_info') })));
  }

  // ------------------------------------------------------------------ Actions sur l'élément
  function delSel() { const e = sel(); if (!e) return; commit(); page().elements = els().filter((x) => x !== e); select(null); renderPage(); }
  function dupSel() {
    const e = sel(); if (!e) return;
    if (e.type === 'table') { toast(L('one_table')); return; }
    commit(); const c = clone(e); c.id = uid(); c.x = round(Math.min(W - c.w, c.x + 3)); c.y = round(Math.min(H - c.h, c.y + 3)); c.locked = false;
    els().splice(els().indexOf(e) + 1, 0, c); selId = c.id; renderAll();
  }
  function zMove(d) {
    const e = sel(); if (!e) return; const a = els(); const i = a.indexOf(e); const j = i + d; if (j < 0 || j >= a.length) return;
    commit(); [a[i], a[j]] = [a[j], a[i]]; renderPage(); renderLayers();
  }
  function copyToOther() {
    const e = sel(); if (!e) return; const other = tpl.pages[1 - pi].elements;
    if (e.type === 'table' && other.some((x) => x.type === 'table')) { toast(L('one_table')); return; }
    commit(); const c = clone(e); if (other.some((x) => x.id === c.id)) c.id = uid(); other.push(c); toast(L('copied_to', { n: 2 - pi }), 'success');
  }
  function alignPage(a) {
    const e = sel(); if (!e || e.locked) return; commit(); const m = +tpl.settings.safe_margin || 0;
    if (a === 'al') e.x = m; if (a === 'ac') e.x = round((W - e.w) / 2); if (a === 'ar') e.x = round(W - m - e.w);
    if (a === 'at') e.y = m; if (a === 'am') e.y = round((H - e.h) / 2); if (a === 'ab') e.y = round(H - m - e.h);
    renderPage(); syncGeomInputs();
  }
  function nudge(dx, dy) { const e = sel(); if (!e || e.locked) return; if (!typing) commit(); e.x = round(e.x + dx); e.y = round(e.y + dy); renderPage(); syncGeomInputs(); }

  // ------------------------------------------------------------------ Calques
  function renderLayers() {
    const box = $('#layerList'); box.innerHTML = '';
    const list = [...els()].reverse();
    list.forEach((e) => {
      const label = e.name || (e.type === 'text' ? resolve(e.props.text).slice(0, 28) : e.type === 'field' ? (tpl.fields[e.props.key]?.label || e.props.key) : L('type_' + e.type));
      box.append(h('div', { class: 'bd-layer' + (e.id === selId ? ' active' : '') + (visibility(e) ? '' : ' off'), onclick: () => select(e.id) },
        h('i', { class: 'bi ' + ({ text: 'bi-fonts', image: 'bi-image', rect: 'bi-square', ellipse: 'bi-circle', line: 'bi-dash-lg', icon: 'bi-star', field: 'bi-input-cursor-text', table: 'bi-table', qrcode: 'bi-qr-code', barcode: 'bi-upc' }[e.type]) }),
        h('span', { class: 'bd-layer-n', text: label || '—' }),
        e.copy_specific ? h('span', { class: 'badge text-bg-warning', title: L('copy_specific'), text: 'C' }) : null,
        h('button', { class: 'btn btn-sm btn-link p-0', title: L('hidden'), onclick: (ev) => { ev.stopPropagation(); commit(); e.hidden = !e.hidden; renderPage(); renderLayers(); renderProps(); } }, h('i', { class: 'bi ' + (e.hidden ? 'bi-eye-slash' : 'bi-eye') })),
        h('button', { class: 'btn btn-sm btn-link p-0', title: L('locked'), onclick: (ev) => { ev.stopPropagation(); commit(); e.locked = !e.locked; renderPage(); renderLayers(); renderProps(); } }, h('i', { class: 'bi ' + (e.locked ? 'bi-lock-fill' : 'bi-unlock') }))));
    });
    if (!list.length) box.append(h('div', { class: 'text-body-secondary small p-2', text: L('empty_page') }));
  }

  // ------------------------------------------------------------------ Champs personnalisés
  const FIELD_SIZE = { text: [60, 7], number: [40, 7], date: [40, 7], checkbox: [40, 5], dropdown: [60, 7], signature: [60, 22], image: [40, 30], qrcode: [18, 18], barcode: [45, 12], free_text: [132, 18], customer: [66, 30], shipping: [66, 30], payment: [66, 24] };
  const blockLines = { customer: ['name', 'phone', 'address', 'ice'], shipping: ['address', 'city', 'date', 'carrier'], payment: ['mode', 'deposit', 'due_date'] };
  function lineLabel(type, k) { return boot.lineCatalog?.[type]?.[k] || k; }
  function fieldSelectOptions() { $('#newFieldType').replaceChildren(...boot.types.field.map((t) => h('option', { value: t, text: L('ft_' + t) }))); }
  function renderFields() {
    const box = $('#fieldList'); box.innerHTML = '';
    Object.values(tpl.fields).forEach((f) => {
      const used = [0, 1].map((i) => tpl.pages[i].elements.filter((e) => e.type === 'field' && e.props.key === f.key).length);
      box.append(h('div', { class: 'bd-field' + (editingField === f.key ? ' active' : '') },
        h('div', { class: 'bd-field-main', onclick: () => openField(f.key) }, h('b', { dir: 'auto', text: f.label }), h('small', { text: `${L('ft_' + f.type)} · ${f.key}${f.required ? ' · ' + L('required') : ''}${f.visible === false ? ' · ' + L('hidden') : ''}` }),
          h('small', { class: 'text-body-secondary', text: L('placed', { a: used[0], b: used[1] }) })),
        h('button', { class: 'btn btn-sm btn-outline-primary', title: L('place'), onclick: () => placeField(f.key) }, h('i', { class: 'bi bi-box-arrow-in-down-right' }))));
    });
    if (!Object.keys(tpl.fields).length) box.append(h('div', { class: 'small text-body-secondary', text: L('no_fields') }));
  }
  function placeField(key) {
    const f = tpl.fields[key];
    const [w, hh] = FIELD_SIZE[f.type] || [60, 7];
    addEl('field', { key, label_pos: f.type === 'free_text' ? 'top' : 'left', label_size: 7.5, value_size: 9, label_bold: true, style: 'line', lines: 1, font: 'sans', color: '#000000', label_color: '#333333',
      line_color: '#9aa0a6', bg: null, title_bg: 'accent', title_color: '#ffffff', radius: 1.2, dash: 'solid', border: '#c5cad3', show_options: false }, { w, h: hh, x: 8, y: 60 });
    renderFields();
  }
  function openField(key) {
    editingField = key;
    renderFields();
    const f = tpl.fields[key];
    const ed = $('#fieldEditor'); ed.innerHTML = '';
    if (!f) return;
    const after = () => { renderPage(); renderFields(); };
    const blocks = ['customer', 'shipping', 'payment'].includes(f.type);
    const content = h('div', { class: 'bd-fe' },
      h('div', { class: 'd-flex justify-content-between align-items-center mb-2' }, h('b', { text: L('field_def') }), h('button', { class: 'btn-close btn-sm', onclick: () => { editingField = null; ed.innerHTML = ''; renderFields(); } })),
      row(L('field_label'), ctl(f, 'label', 'text', { maxlength: 150, after }), true),
      row(L('field_key'), h('input', { class: 'form-control form-control-sm', value: f.key, disabled: true }), true),
      row(L('field_type'), h('input', { class: 'form-control form-control-sm', value: L('ft_' + f.type), disabled: true }), true),
      !blocks && !['signature', 'image', 'qrcode', 'barcode', 'checkbox'].includes(f.type) ? row(L('default'), ctl(f, 'default', f.type === 'free_text' ? 'textarea' : 'text', { after, maxlength: 1000 }), true) : null,
      f.type === 'date' ? h('div', { class: 'small text-body-secondary', text: L('date_default_help') }) : null,
      f.type === 'number' ? h('label', { class: 'form-check' }, ctl(f, 'decimals', 'check', { after }), h('span', { class: 'form-check-label', text: L('decimals') })) : null,
      ['qrcode', 'barcode'].includes(f.type) ? row(L('content'), ctl(f, 'content', 'text', { after, maxlength: 200 }), true) : null,
      f.type === 'dropdown' ? optionsEditor(f, after) : null,
      blocks ? linesEditor(f, after) : null,
      row(L('show_on'), ctl(f, 'show_on', 'select', { after, options: [['both', L('both_pages')], ['original', L('page1_only')], ['duplicate', L('page2_only')]] }), true),
      h('div', { class: 'bd-checks' },
        h('label', { class: 'form-check' }, ctl(f, 'required', 'check', { after }), h('span', { class: 'form-check-label', text: L('required') })),
        h('label', { class: 'form-check' }, ctl(f, 'visible', 'check', { after }), h('span', { class: 'form-check-label', text: L('visible') }))),
      h('div', { class: 'd-flex gap-2 mt-2' },
        h('button', { class: 'btn btn-sm btn-primary', onclick: () => placeField(f.key) }, h('i', { class: 'bi bi-box-arrow-in-down-right' }), ' ' + L('place')),
        h('button', { class: 'btn btn-sm btn-outline-danger ms-auto', onclick: () => {
          if (!confirm(L('confirm_del_field'))) return;
          commit(); delete tpl.fields[f.key]; tpl.pages.forEach((pg) => { pg.elements = pg.elements.filter((e) => !(e.type === 'field' && e.props.key === f.key)); });
          editingField = null; ed.innerHTML = ''; if (!sel()) selId = null; renderAll();
        } }, h('i', { class: 'bi bi-trash' }), ' ' + L('delete'))));
    ed.append(content);
  }
  function optionsEditor(f, after) {
    const ta = h('textarea', { class: 'form-control form-control-sm', rows: 4, dir: 'auto' }); ta.value = (f.options || []).join('\n');
    ta.addEventListener('input', () => { if (!typing) { commit(); typing = true; } f.options = ta.value.split('\n').map((s) => s.trim()).filter(Boolean).slice(0, 30); after(); });
    ta.addEventListener('blur', () => { typing = false; });
    return row(L('options') + ' (' + L('one_per_line') + ')', ta, true);
  }
  function linesEditor(f, after) {
    const box = h('div', { class: 'bd-lines' });
    const draw = () => {
      box.innerHTML = '';
      (f.lines || []).forEach((l, i) => {
        const inp = h('input', { class: 'form-control form-control-sm', value: l.label, maxlength: 60, dir: 'auto' });
        inp.addEventListener('input', () => { if (!typing) { commit(); typing = true; } l.label = inp.value; after(); });
        inp.addEventListener('blur', () => { typing = false; });
        box.append(h('div', { class: 'd-flex gap-1 mb-1' }, h('code', { class: 'small', text: l.key }), inp,
          h('button', { class: 'btn btn-sm btn-outline-danger', disabled: f.lines.length < 2, onclick: () => { commit(); f.lines.splice(i, 1); draw(); after(); } }, h('i', { class: 'bi bi-x' }))));
      });
      const avail = Object.keys(boot.lineCatalog?.[f.type] || {}).filter((k) => !(f.lines || []).some((l) => l.key === k));
      if ((f.lines || []).length < 8) {
        const s = h('select', { class: 'form-select form-select-sm' }, h('option', { value: '', text: '+ ' + L('add_line') }), ...avail.map((k) => h('option', { value: k, text: lineLabel(f.type, k) })));
        s.addEventListener('change', () => { if (!s.value) return; commit(); f.lines.push({ key: s.value, label: lineLabel(f.type, s.value) + ' :' }); draw(); after(); });
        box.append(s);
      }
    };
    draw();
    return row(L('block_lines'), box, true);
  }
  $('#btnAddField').addEventListener('click', () => {
    const type = $('#newFieldType').value;
    let base = type.replace(/[^a-z]/g, '') || 'champ'; let k = base, i = 2;
    while (tpl.fields[k]) k = base + '_' + i++;
    commit();
    const f = { key: k, type, label: L('ft_' + type) + ' :', required: false, visible: true, default: '', options: [], show_on: 'both' };
    if (type === 'dropdown') f.options = [L('option') + ' 1', L('option') + ' 2'];
    if (['customer', 'shipping', 'payment'].includes(type)) f.lines = blockLines[type].map((x) => ({ key: x, label: lineLabel(type, x) + ' :' }));
    if (['qrcode', 'barcode'].includes(type)) f.content = '{number}';
    if (type === 'date') f.default = 'today';
    tpl.fields[k] = f;
    renderFields(); openField(k); placeField(k);
  });

  // ------------------------------------------------------------------ Onglets, pages, zoom
  function showTab(t) { $$('.bd-tabs [data-tab]').forEach((b) => b.classList.toggle('active', b.dataset.tab === t)); $$('.bd-tab').forEach((p) => { p.hidden = p.dataset.pane !== t; }); }
  $$('.bd-tabs [data-tab]').forEach((b) => b.addEventListener('click', () => showTab(b.dataset.tab)));
  $$('[data-page]').forEach((b) => b.addEventListener('click', () => switchPage(+b.dataset.page)));
  function switchPage(i) { pi = i; selId = null; $$('[data-page]').forEach((b) => b.classList.toggle('active', +b.dataset.page === i)); renderAll(); }
  function fit() {
    const r = stage.getBoundingClientRect();
    fitS = Math.max(1.2, Math.min((r.width - 48) / W, (r.height - 48) / H));
    return fitS;
  }
  function setZoom(s) { S = Math.max(1, Math.min(12, s)); $('#zoomVal').textContent = Math.round(S / fitS * 100) + '%'; renderPage(); }
  $('#zoomIn').addEventListener('click', () => setZoom(S * 1.2));
  $('#zoomOut').addEventListener('click', () => setZoom(S / 1.2));
  $('#zoomFit').addEventListener('click', () => setZoom(fit()));
  stage.addEventListener('wheel', (ev) => { if (!ev.ctrlKey) return; ev.preventDefault(); setZoom(S * (ev.deltaY < 0 ? 1.1 : 1 / 1.1)); }, { passive: false });
  $('#optSample').addEventListener('change', renderPage);
  $('#optGuides').addEventListener('change', renderPage);
  window.addEventListener('resize', () => { const was = S / fitS; fit(); setZoom(fitS * was); });

  // ------------------------------------------------------------------ Synchronisation, aperçu, enregistrement
  function syncLayout() {
    if (!confirm(L('confirm_sync'))) return;
    commit();
    const p1 = tpl.pages[0].elements, p2 = tpl.pages[1].elements;
    const hidden2 = Object.fromEntries(p2.map((e) => [e.id, !!e.hidden]));
    const out = p1.filter((e) => !e.copy_specific).map((e) => { const c = clone(e); if (c.id in hidden2) c.hidden = hidden2[c.id]; return c; });
    p2.filter((e) => e.copy_specific).forEach((e) => out.push(e));
    tpl.pages[1].elements = out;
    switchPage(1);
    toast(L('synced'), 'success');
  }
  $('#btnSync').addEventListener('click', syncLayout);

  function payload(extra = {}) {
    const fd = new FormData();
    tpl.name = $('#tplName').value.trim() || tpl.name;
    fd.append('template', JSON.stringify(tpl)); fd.append('_csrf', csrf);
    for (const [k, v] of Object.entries(extra)) fd.append(k, v);
    return fd;
  }
  async function post(url, fd) {
    const res = await fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf } });
    return res;
  }
  async function save() {
    const b = $('#btnSave'); b.disabled = true; $('#saveState').textContent = L('saving');
    try {
      const res = await post(boot.urls.save, payload({ version }));
      const d = await res.json();
      if (!d.success) { toast(d.message || L('error'), 'danger'); $('#saveState').textContent = L('unsaved'); return; }
      version = d.version; $('#tplVer').textContent = 'v' + version;
      setDirty(false); $('#saveState').textContent = L('saved_at', { t: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) });
      showIssues(d.issues || []);
    } catch { toast(L('network'), 'danger'); } finally { b.disabled = false; }
  }
  $('#btnSave').addEventListener('click', save);

  let pvUrl = null;
  async function preview(dl = false) {
    const fd = payload({ sample: (dl ? sampleOn() : $('#pvSample').checked) ? '1' : '0', dl: dl ? '1' : '0' });
    try {
      const res = await post(boot.urls.preview, fd);
      if (!res.ok) { const d = await res.json().catch(() => ({})); toast(d.message || L('error'), 'danger'); return; }
      const blob = await res.blob();
      if (pvUrl) URL.revokeObjectURL(pvUrl);
      pvUrl = URL.createObjectURL(blob);
      if (dl) { const a = h('a', { href: pvUrl, download: (tpl.name || 'bon').replace(/[^\w-]+/g, '_') + '.pdf' }); document.body.append(a); a.click(); a.remove(); return; }
      $('#previewFrame').src = pvUrl + '#view=Fit';
    } catch { toast(L('network'), 'danger'); }
  }
  const pvModal = () => bootstrap.Modal.getOrCreateInstance($('#previewModal'));
  $('#btnPreview').addEventListener('click', () => { $('#pvSample').checked = sampleOn(); $('#previewFrame').removeAttribute('src'); pvModal().show(); preview(); });
  $('#pvSample').addEventListener('change', () => preview());
  $('#btnPdf').addEventListener('click', () => preview(true));

  let checkTimer = null;
  function scheduleCheck() {
    clearTimeout(checkTimer);
    checkTimer = setTimeout(async () => {
      try { const res = await post(boot.urls.check, payload()); const d = await res.json(); if (d.success) showIssues(d.issues); else showIssues([{ level: 'error', page: 0, message: d.message }]); } catch { /* hors ligne */ }
    }, 900);
  }
  function showIssues(list) {
    const box = $('#issues'); box.innerHTML = '';
    if (!list.length) { box.append(h('div', { class: 'bd-issue ok' }, h('i', { class: 'bi bi-check-circle' }), ' ' + L('no_issue'))); return; }
    list.slice(0, 12).forEach((i) => box.append(h('button', { class: 'bd-issue ' + i.level, onclick: () => { if (i.page) switchPage(i.page - 1); if (i.id && els().some((e) => e.id === i.id)) select(i.id); } },
      h('i', { class: 'bi ' + (i.level === 'error' ? 'bi-x-octagon' : 'bi-exclamation-triangle') }), ' ', i.page ? h('b', { text: 'P' + i.page + ' ' }) : null, i.message)));
    if (list.length > 12) box.append(h('div', { class: 'small text-body-secondary', text: '+' + (list.length - 12) }));
  }

  function toast(msg, tone = 'secondary') {
    const t = h('div', { class: 'bd-toast text-bg-' + tone, role: 'alert', text: msg });
    document.body.append(t); setTimeout(() => t.classList.add('show'), 10); setTimeout(() => { t.classList.remove('show'); setTimeout(() => t.remove(), 300); }, 3500);
  }

  // ------------------------------------------------------------------ Clavier
  document.addEventListener('keydown', (ev) => {
    const inField = ev.target.closest('input, textarea, select, [contenteditable]');
    const mod = ev.ctrlKey || ev.metaKey;
    if (mod && ev.key.toLowerCase() === 's') { ev.preventDefault(); save(); return; }
    if (inField) return;
    if (mod && ev.key.toLowerCase() === 'z' && !ev.shiftKey) { ev.preventDefault(); undo(); return; }
    if (mod && (ev.key.toLowerCase() === 'y' || (ev.key.toLowerCase() === 'z' && ev.shiftKey))) { ev.preventDefault(); redo(); return; }
    if (mod && ev.key.toLowerCase() === 'd') { ev.preventDefault(); dupSel(); return; }
    if (!selId) return;
    const step = ev.shiftKey ? 5 : grid();
    const k = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[ev.key];
    if (k) { ev.preventDefault(); nudge(...k); return; }
    if (ev.key === 'Delete' || ev.key === 'Backspace') { ev.preventDefault(); delSel(); }
    if (ev.key === 'Escape') select(null);
  });
  document.addEventListener('keyup', (ev) => { if (ev.key.startsWith('Arrow')) typing = false; });
  $('#btnUndo').addEventListener('click', undo);
  $('#btnRedo').addEventListener('click', redo);
  $('#btnDupEl').addEventListener('click', dupSel);
  window.addEventListener('beforeunload', (ev) => { if (dirty) { ev.preventDefault(); ev.returnValue = ''; } });
  $('#tplName').addEventListener('input', () => { if (!typing) { commit(); typing = true; } tpl.name = $('#tplName').value; });
  $('#tplName').addEventListener('blur', () => { typing = false; });

  // ------------------------------------------------------------------ Démarrage
  function renderAll() { renderPage(); renderProps(); renderLayers(); renderFields(); updButtons(); scheduleCheck(); }
  const origCommit = commit;
  // Toute modification relance la vérification serveur (débordements, marges, numéro)
  // eslint-disable-next-line no-func-assign
  commit = function () { origCommit(); scheduleCheck(); };

  $('#tplName').value = tpl.name; $('#tplVer').textContent = 'v' + version;
  fieldSelectOptions();
  document.fonts?.load('10px BonSans').finally(() => renderPage());
  requestAnimationFrame(() => { S = fit(); setZoom(S); renderAll(); showIssues(boot.issues || []); });
})();
