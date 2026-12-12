/* BERRADI — gallery wall composer: choose a layout, an artwork per spot, add everything to the cart. */
(function () {
    'use strict';
    const root = document.querySelector('[data-gallery-wall]');
    if (!root) return;
    let data;
    try { data = JSON.parse(root.querySelector('[data-gallery-data]').textContent); } catch (e) { return; }
    const stage = root.querySelector('[data-stage]');
    if (!stage) return;
    const byId = {};
    data.artworks.forEach(a => { byId[a.id] = a; });
    const state = { layout: Object.keys(data.layouts)[0], slots: [], active: 0 };
    const money = v => (Math.round(v * 100) / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' DH';

    const best = (a, w, h) => {
        let b = null, score = Infinity;
        const o = Math.sign(w - h);
        a.variants.forEach(v => {
            const s = Math.abs(v.w * v.h - w * h) + (Math.sign(v.w - v.h) === o ? 0 : 1e6);
            if (s < score) { score = s; b = v; }
        });
        return b;
    };

    function setLayout(key) {
        const old = state.slots;
        state.layout = key;
        state.slots = data.layouts[key].map((s, i) => ({ spot: s, art: old[i] ? old[i].art : null }));
        state.active = 0;
        render();
    }

    function render() {
        const [W, H] = data.wall;
        stage.innerHTML = '';
        state.slots.forEach((sl, i) => {
            const [x, y, w, h] = sl.spot;
            const a = sl.art ? byId[sl.art] : null;
            const v = a ? best(a, w, h) : null;
            sl.variant = v;
            const el = document.createElement('button');
            el.type = 'button';
            el.className = 'gw-frame' + (i === state.active ? ' is-active' : '') + (a ? ' is-filled' : '');
            el.style.left = (x / W * 100) + '%';
            el.style.top = (y / H * 100) + '%';
            el.style.width = (w / W * 100) + '%';
            el.style.height = (h / H * 100) + '%';
            el.setAttribute('aria-label', (data.i18n.pick || '').replace(':n', i + 1));
            if (a && a.image) {
                const img = document.createElement('img');
                img.src = a.image; img.alt = a.title;
                el.appendChild(img);
            } else {
                el.innerHTML = '<span>' + (i + 1) + '</span><small>' + (v ? '' : (w + ' × ' + h + ' cm')) + '</small>';
            }
            el.addEventListener('click', () => { state.active = i; render(); });
            stage.appendChild(el);
        });
        root.querySelectorAll('[data-art]').forEach(b => {
            const cur = state.slots[state.active];
            b.classList.toggle('active', !!cur && String(cur.art) === b.getAttribute('data-art'));
        });
        const t = root.querySelector('[data-pick-title]');
        if (t) t.textContent = (data.i18n.pick || '').replace(':n', state.active + 1);
        // list, total, hidden inputs
        const list = root.querySelector('[data-list]');
        const inputs = root.querySelector('[data-gw-inputs]');
        list.innerHTML = '';
        inputs.innerHTML = '';
        let total = 0, n = 0;
        state.slots.forEach((sl, i) => {
            const li = document.createElement('li');
            if (sl.art && sl.variant) {
                const a = byId[sl.art];
                total += parseFloat(sl.variant.price);
                li.innerHTML = '<span></span><strong></strong>';
                li.querySelector('span').textContent = (i + 1) + '. ' + a.title + ' — ' + sl.variant.name;
                li.querySelector('strong').textContent = money(parseFloat(sl.variant.price));
                ['product_id', 'variant_id'].forEach((k, j) => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden';
                    inp.name = 'items[' + n + '][' + k + ']';
                    inp.value = j === 0 ? a.id : sl.variant.id;
                    inputs.appendChild(inp);
                });
                n++;
            } else {
                li.className = 'text-muted-bwa';
                li.textContent = (i + 1) + '. ' + data.i18n.empty;
            }
            list.appendChild(li);
        });
        root.querySelector('[data-total]').textContent = n ? money(total) : '—';
        root.querySelector('[data-gw-submit]').disabled = n === 0;
    }

    root.querySelectorAll('[data-layout]').forEach(b => b.addEventListener('click', () => {
        root.querySelectorAll('[data-layout]').forEach(x => { x.classList.toggle('active', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        setLayout(b.getAttribute('data-layout'));
    }));
    root.querySelectorAll('[data-art]').forEach(b => b.addEventListener('click', () => {
        const sl = state.slots[state.active];
        if (!sl) return;
        sl.art = parseInt(b.getAttribute('data-art'), 10);
        // next empty spot becomes active
        const next = state.slots.findIndex((x, i) => i > state.active && !x.art);
        if (next !== -1) state.active = next;
        render();
    }));
    const auto = root.querySelector('[data-autofill]');
    if (auto) auto.addEventListener('click', () => {
        const ids = data.artworks.map(a => a.id);
        state.slots.forEach((sl, i) => { if (!sl.art) sl.art = ids[i % ids.length]; });
        render();
    });
    setLayout(state.layout);
})();
