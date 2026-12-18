/*
 * HO CREATIVE — SERIAL DESIGNER PRO : éditeur d'imposition.
 * Le calcul (grille, rotation, mixte, positions manuelles vérifiées) est fait par le serveur (SheetLayout) ;
 * ici : aperçu SVG à l'échelle réelle (mm), glisser-déposer des emplacements en mode manuel, ordre des numéros, épreuve PDF.
 */
(() => {
  'use strict';
  const NS = 'http://www.w3.org/2000/svg';
  const svgEl = (tag, attrs = {}) => { const n = document.createElementNS(NS, tag); for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, v); return n; };
  const r2 = (v) => Math.round(v * 100) / 100;

  window.SrImpose = function (opt) {
    const form = opt.form, host = opt.host, info = opt.info;
    const L = (k) => (opt.i18n || {})['sr.js.' + k] ?? k;
    const csrf = form.querySelector('[name=_csrf]')?.value || document.querySelector('meta[name=csrf-token]')?.content || '';
    let last = null, manual = null, timer = null, busy = false;

    const fd = (extra = {}) => {
      const d = new FormData(form);
      ['marks', 'reg', 'slug', 'perforation', 'cutlines'].forEach((k) => { const c = form.querySelector(`[name=${k}][type=checkbox]`); if (c && !c.checked) d.set(k, '0'); });
      if (manual) d.set('manual_slots', JSON.stringify(manual)); else d.delete('manual_slots');
      for (const [k, v] of Object.entries(extra)) d.set(k, v);
      return d;
    };
    async function post(url, data) { return fetch(url, { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf } }); }

    async function compute() {
      if (busy) { schedule(); return; }
      busy = true;
      try {
        const res = await post(opt.urls.compute, fd());
        const d = await res.json();
        if (!d.success) { showError(d.message); if (manual) { manual = null; } return; }
        last = d; draw(d); stats(d);
        opt.onLayout?.(d);
      } catch { showError(L('network')); } finally { busy = false; }
    }
    function schedule() { clearTimeout(timer); timer = setTimeout(compute, 300); }
    function showError(msg) { info.replaceChildren(Object.assign(document.createElement('div'), { className: 'alert alert-danger py-2 small mb-0', textContent: msg })); }

    function draw(d) {
      const l = d.layout, b = +d.card.bleed;
      const s = svgEl('svg', { viewBox: `0 0 ${l.sheet_w} ${l.sheet_h}`, class: 'sr-sheet', role: 'img', 'aria-label': `${l.sheet_w} × ${l.sheet_h} mm` });
      s.style.width = Math.min(560, l.sheet_w * 1.4) + 'px';
      // zone imprimable (marges)
      const a = l.area;
      s.append(svgEl('rect', { x: a.x, y: a.y, width: Math.max(0, a.w), height: Math.max(0, a.h), fill: 'none', stroke: '#9aa0a6', 'stroke-width': 0.4, 'stroke-dasharray': '2 2' }));
      l.slots.forEach((sl, j) => {
        const g = svgEl('g', { class: 'slot', 'data-j': j });
        g.append(svgEl('rect', { x: sl.x - b, y: sl.y - b, width: sl.w + 2 * b, height: sl.h + 2 * b, fill: 'rgba(220,53,69,.10)', stroke: 'none' }));
        const rad = Math.min(+d.card.radius || 0, sl.w / 2, sl.h / 2);
        g.append(svgEl('rect', { class: 'trim', x: sl.x, y: sl.y, width: sl.w, height: sl.h, rx: rad, fill: sl.rot ? '#e9f0ff' : '#eef7ee', stroke: '#1f3b73', 'stroke-width': 0.35 }));
        // souche (perforation)
        const st = d.card.stub;
        if (st && st.enabled) {
          const vertical = st.side === 'left' || st.side === 'right';
          let x1, y1, x2, y2;
          const cw = +d.card.w, ch = +d.card.h, size = +st.size;
          // coordonnées dans la carte (avant rotation)
          if (vertical) { const x = st.side === 'left' ? size : cw - size; [x1, y1, x2, y2] = [x, 0, x, ch]; } else { const y = st.side === 'top' ? size : ch - size; [x1, y1, x2, y2] = [0, y, cw, y]; }
          const map = (x, y) => (sl.rot ? [sl.x + sl.w - y, sl.y + x] : [sl.x + x, sl.y + y]);
          const [a, c] = map(x1, y1), [e, f] = map(x2, y2);
          g.append(svgEl('line', { x1: a, y1: c, x2: e, y2: f, stroke: '#0d6efd', 'stroke-width': 0.4, 'stroke-dasharray': '1.5 1' }));
        }
        const no = d.order?.[j];
        const tx = svgEl('text', { x: sl.x + sl.w / 2, y: sl.y + sl.h / 2, 'text-anchor': 'middle', 'dominant-baseline': 'middle', 'font-size': Math.min(sl.w, sl.h) / 4, fill: '#1f3b73', 'font-family': 'monospace', 'font-weight': 700 });
        tx.textContent = no > 0 ? '#' + no : (no === 0 ? '—' : String(j + 1));
        g.append(tx);
        if (sl.rot) { const r = svgEl('text', { x: sl.x + 2, y: sl.y + 5, 'font-size': 4, fill: '#6c757d' }); r.textContent = '↻90°'; g.append(r); }
        s.append(g);
      });
      if (opt.editable) enableDrag(s, d);
      host.replaceChildren(s);
    }

    function enableDrag(s, d) {
      let drag = null;
      const pt = (ev) => { const p = s.createSVGPoint(); p.x = ev.clientX; p.y = ev.clientY; return p.matrixTransform(s.getScreenCTM().inverse()); };
      s.addEventListener('pointerdown', (ev) => {
        const g = ev.target.closest('.slot'); if (!g) return;
        ev.preventDefault(); s.setPointerCapture(ev.pointerId);
        const j = +g.dataset.j, p = pt(ev);
        drag = { j, g, p0: p, s0: { ...d.layout.slots[j] }, moved: false }; g.classList.add('drag');
      });
      s.addEventListener('pointermove', (ev) => {
        if (!drag) return;
        const p = pt(ev), dx = p.x - drag.p0.x, dy = p.y - drag.p0.y;
        if (!drag.moved && Math.abs(dx) + Math.abs(dy) < 0.8) return;
        drag.moved = true;
        const snap = ev.altKey ? 0.1 : 0.5;
        const x = Math.round((drag.s0.x + dx) / snap) * snap, y = Math.round((drag.s0.y + dy) / snap) * snap;
        d.layout.slots[drag.j].x = r2(x); d.layout.slots[drag.j].y = r2(y);
        drag.g.setAttribute('transform', `translate(${r2(x - drag.s0.x)} ${r2(y - drag.s0.y)})`);
      });
      const end = () => {
        if (!drag) return; drag.g.classList.remove('drag');
        if (drag.moved) { manual = d.layout.slots.map((sl) => ({ x: sl.x, y: sl.y, rot: sl.rot })); setManualUi(true); compute(); }
        drag = null;
      };
      s.addEventListener('pointerup', end); s.addEventListener('pointercancel', end);
      s.addEventListener('dblclick', (ev) => {
        const g = ev.target.closest('.slot'); if (!g) return;
        const sl = d.layout.slots[+g.dataset.j];
        manual = d.layout.slots.map((x) => ({ x: x.x, y: x.y, rot: x.rot })); manual[+g.dataset.j].rot = sl.rot ? 0 : 90; setManualUi(true); compute();
      });
    }

    function setManualUi(on) { opt.manualBadge && (opt.manualBadge.hidden = !on); }

    function stats(d) {
      const l = d.layout;
      const k = [[L('per_sheet'), l.per_sheet], [L('utilization'), l.utilization + ' %'], [L('waste'), l.waste + ' %'], [L('rotated'), l.rotated]];
      if (d.quantity) k.push([L('sheets'), d.sheets], [L('pages'), d.pages]);
      const box = document.createElement('div'); box.className = 'sr-kpi';
      k.forEach(([a, b]) => { const x = document.createElement('div'); x.innerHTML = '<b></b><span></span>'; x.firstChild.textContent = String(b); x.lastChild.textContent = a; box.append(x); });
      const meta = document.createElement('div'); meta.className = 'small text-body-secondary mt-2';
      meta.textContent = `${d.paper.name} · ${l.sheet_w} × ${l.sheet_h} mm · ${L('method_' + l.method)}` + (d.manual ? ' · ' + L('manual') : '');
      info.replaceChildren(box, meta);
    }

    form.addEventListener('input', (e) => { if (e.target.name === 'manual_slots') return; if (['paper_id', 'paper_w', 'paper_h', 'paper_kind', 'rotation', 'rows', 'cols', 'gutter_x', 'gutter_y', 'template_id', 'margin_top', 'margin_right', 'margin_bottom', 'margin_left'].includes(e.target.name)) { manual = null; setManualUi(false); } schedule(); });
    form.addEventListener('change', schedule);
    opt.resetBtn?.addEventListener('click', () => { manual = null; setManualUi(false); compute(); });
    opt.proofBtn?.addEventListener('click', async () => {
      const res = await post(opt.urls.proof, fd());
      if (!res.ok) { const d = await res.json().catch(() => ({})); showError(d.message || L('error')); return; }
      const url = URL.createObjectURL(await res.blob());
      window.open(url, '_blank', 'noopener');
    });
    compute();
    return { compute, manualSlots: () => manual, last: () => last, setManual: (m) => { manual = m; } };
  };
})();
