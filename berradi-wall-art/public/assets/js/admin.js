/* BERRADI WALL ART — admin behaviours (no inline scripts: CSP-safe). */
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        const tabsApi = window.bootstrap && window.bootstrap.Tab;

        // ---------------------------------------------------------- tabs synced with the URL hash
        document.querySelectorAll('[data-hash-tabs]').forEach(function (nav) {
            const buttons = Array.from(nav.querySelectorAll('[data-bs-toggle="tab"]'));
            const current = document.querySelector('[data-current-tab]');
            const show = function (btn) { if (btn && tabsApi) tabsApi.getOrCreateInstance(btn).show(); };
            const fromHash = function () {
                const hash = window.location.hash;
                if (!hash || hash.length < 2) return;
                let target = null;
                try { target = document.querySelector(hash); } catch (e) { return; }
                if (!target) return;
                const pane = target.classList.contains('tab-pane') ? target : target.closest('.tab-pane');
                if (pane) show(buttons.find(b => b.getAttribute('data-bs-target') === '#' + pane.id));
                if (target.tagName === 'DETAILS') { target.open = true; setTimeout(() => target.scrollIntoView({ block: 'center' }), 150); }
            };
            buttons.forEach(function (btn) {
                btn.addEventListener('shown.bs.tab', function () {
                    const id = btn.getAttribute('data-bs-target').slice(1);
                    if (current) current.value = id;
                    // the main "save" button belongs to the product form, not to the image/variant sub-forms
                    document.querySelectorAll('.admin-sticky-save[data-hide-on]').forEach(function (bar) {
                        bar.classList.toggle('d-none', bar.getAttribute('data-hide-on').split(' ').indexOf(id) !== -1);
                    });
                    history.replaceState(null, '', '#' + id);
                });
            });
            fromHash();
            window.addEventListener('hashchange', fromHash);
        });

        // ---------------------------------------------------------- invalid field inside a hidden tab: reveal it
        const firstInvalid = document.querySelector('.tab-pane .is-invalid');
        if (firstInvalid && tabsApi) {
            const pane = firstInvalid.closest('.tab-pane');
            const btn = pane && document.querySelector('[data-bs-target="#' + pane.id + '"]');
            if (btn && !pane.classList.contains('active')) tabsApi.getOrCreateInstance(btn).show();
        }

        // ---------------------------------------------------------- bulk selection
        document.querySelectorAll('[data-bulk-form]').forEach(function (form) {
            const bar = form.querySelector('[data-bulk-bar]');
            const count = form.querySelector('[data-bulk-count]');
            const all = form.querySelector('[data-check-all]');
            const items = Array.from(form.querySelectorAll('[data-bulk-item]'));
            const refresh = function () {
                const n = items.filter(i => i.checked).length;
                if (count) count.textContent = String(n);
                if (bar) bar.classList.toggle('show', n > 0);
                if (all) { all.checked = n > 0 && n === items.length; all.indeterminate = n > 0 && n < items.length; }
            };
            items.forEach(i => i.addEventListener('change', refresh));
            if (all) all.addEventListener('change', function () { items.forEach(i => { i.checked = all.checked; }); refresh(); });
            form.addEventListener('submit', function (e) {
                const action = form.querySelector('[name="bulk_action"]');
                if (action && action.value === 'delete' && !window.confirm(form.getAttribute('data-delete-confirm') || 'OK ?')) e.preventDefault();
            });
            refresh();
        });

        // ---------------------------------------------------------- bulk "category" needs the category select
        document.querySelectorAll('[name="bulk_action"]').forEach(function (sel) {
            const cat = sel.form && sel.form.querySelector('[name="bulk_category"]');
            if (!cat) return;
            const sync = function () {
                cat.classList.toggle('d-none', sel.value !== 'category');
                sel.form.querySelectorAll('[data-bulk-for]').forEach(function (el) { el.classList.toggle('d-none', el.getAttribute('data-bulk-for').split(' ').indexOf(sel.value) === -1); });
            };
            sel.addEventListener('change', sync);
            sync();
        });

        // ---------------------------------------------------------- repeatable rows (order / purchase lines)
        document.querySelectorAll('[data-repeat-add]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const box = document.querySelector(btn.getAttribute('data-repeat-add'));
                const rows = box ? box.querySelectorAll('[data-repeat-row]') : [];
                if (!rows.length) return;
                const clone = rows[rows.length - 1].cloneNode(true);
                const index = rows.length;
                clone.querySelectorAll('[data-name]').forEach(function (el) {
                    el.name = el.getAttribute('data-name').replace('__i__', String(index));
                    if (el.tagName === 'SELECT') { el.selectedIndex = 0; }
                    else if (el.name.endsWith('[quantity]') && el.type === 'number') { el.value = '1'; }
                    else if (!el.name.endsWith('[tax_rate]')) { el.value = ''; }
                });
                box.appendChild(clone);
                const first = clone.querySelector('select, input');
                if (first) first.focus();
            });
        });

        // ---------------------------------------------------------- confirmation on a single button
        document.querySelectorAll('[data-confirm-click]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                if (!window.confirm(btn.getAttribute('data-confirm-click'))) e.preventDefault();
            });
        });

        // ---------------------------------------------------------- order status: confirm cancellation / return
        document.querySelectorAll('[data-status-form]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                const v = form.querySelector('[name="status"]').value;
                if ((v === 'cancelled' || v === 'returned') && !window.confirm(form.getAttribute('data-cancel-confirm'))) e.preventDefault();
            });
        });

        // ---------------------------------------------------------- one-time links: select on focus
        document.querySelectorAll('[data-select-on-focus]').forEach(function (el) {
            el.addEventListener('focus', function () { el.select(); });
        });

        // ---------------------------------------------------------- live totals of HT document lines (display only; the server recomputes)
        document.querySelectorAll('[data-doc-lines]').forEach(function (box) {
            const num = (v) => { const n = parseFloat(String(v || '').replace(/\s/g, '').replace(',', '.')); return isFinite(n) ? n : 0; };
            const cents = (v) => Math.round(v * 100);
            const fmt = (c) => (c / 100).toLocaleString(document.documentElement.lang === 'ar' ? 'ar-MA' : 'fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' DH';
            const update = function () {
                let ht = 0, tax = 0;
                box.querySelectorAll('[data-doc-line]').forEach(function (row) {
                    const get = (f) => num((row.querySelector('[data-f="' + f + '"]') || {}).value);
                    const price = (row.querySelector('[data-f="price"]') || {}).value;
                    const out = row.querySelector('[data-line-total]');
                    if (!price) { if (out) out.textContent = ''; return; }
                    const lineHt = cents(get('qty') * get('price')) - cents(get('discount'));
                    const lineTax = Math.round(lineHt * get('rate') / 100);
                    ht += lineHt; tax += lineTax;
                    if (out) out.textContent = fmt(lineHt) + ' HT';
                });
                const t = box.querySelector('[data-doc-totals]');
                if (!t) return;
                t.querySelector('[data-t="ht"]').textContent = fmt(ht);
                t.querySelector('[data-t="tax"]').textContent = fmt(tax);
                t.querySelector('[data-t="ttc"]').textContent = fmt(ht + tax);
            };
            box.addEventListener('input', update);
            new MutationObserver(update).observe(box, { childList: true });
            update();
        });

        // ---------------------------------------------------------- customer picker fills the customer block
        document.querySelectorAll('[data-customer-picker]').forEach(function (sel) {
            sel.addEventListener('change', function () {
                const o = sel.options[sel.selectedIndex];
                if (!o || !o.dataset.name) return;
                const set = (n, v) => { const el = sel.form.querySelector('[name="' + n + '"]'); if (el && v !== undefined) el.value = v; };
                set('customer_name', o.dataset.name); set('customer_company', o.dataset.company || ''); set('customer_ice', o.dataset.ice || '');
                set('customer_email', o.dataset.email || ''); set('customer_phone', o.dataset.phone || '');
            });
        });

        // ---------------------------------------------------------- credit note: amount field only for a partial credit
        document.querySelectorAll('[data-credit-mode]').forEach(function (form) {
            const amount = form.querySelector('[data-credit-amount]');
            const sync = function () { const v = form.querySelector('[name="mode"]:checked'); if (amount) amount.classList.toggle('d-none', !v || v.value !== 'partial'); };
            form.addEventListener('change', sync);
            sync();
        });

        // ---------------------------------------------------------- drag & drop ordering (hidden order[] inputs follow DOM order)
        document.querySelectorAll('[data-sortable]').forEach(function (list) {
            let dragged = null;
            const form = list.closest('form');
            const save = form && form.querySelector('[data-sortable-save]');
            list.querySelectorAll('.sortable-row').forEach(function (row) {
                row.addEventListener('dragstart', function (e) { dragged = row; row.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; });
                row.addEventListener('dragend', function () { row.classList.remove('dragging'); dragged = null; });
                row.addEventListener('dragover', function (e) {
                    e.preventDefault();
                    if (!dragged || dragged === row) return;
                    const r = row.getBoundingClientRect();
                    list.insertBefore(dragged, (e.clientY - r.top) > r.height / 2 ? row.nextSibling : row);
                    if (save) save.classList.replace('btn-outline-bwa', 'btn-bwa');
                });
            });
        });

        // ------------------------------------------------ SEO: live Google preview + length counters
        document.querySelectorAll('[data-serp-form]').forEach(function (box) {
            const title = box.querySelector('[data-serp-title]');
            const desc = box.querySelector('[data-serp-desc]');
            const counters = box.querySelectorAll('.serp-count');
            const outT = box.querySelector('[data-serp-title-out]');
            const outD = box.querySelector('[data-serp-desc-out]');
            const count = function (el, counter, min) {
                if (!el || !counter) return;
                const n = el.value.trim().length;
                const max = parseInt(counter.getAttribute('data-max') || '60', 10);
                counter.textContent = n ? n + ' / ' + max : '';
                counter.classList.toggle('is-over', n > max);
                counter.classList.toggle('is-ok', n >= min && n <= max);
            };
            const update = function () {
                count(title, counters[0], 30);
                count(desc, counters[1], 70);
                if (outT && title) outT.textContent = title.value.trim() || title.getAttribute('placeholder') || '';
                if (outD && desc) outD.textContent = desc.value.trim() || desc.getAttribute('placeholder') || '';
            };
            [title, desc].forEach(function (el) { if (el) el.addEventListener('input', update); });
            update();
        });
    });
})();

/* Page builder settings form: "one product" target with product search. */
(function () {
    'use strict';
    var select = document.querySelector('[data-target-select]');
    var box = document.querySelector('[data-target-product]');
    if (!select || !box) return;
    select.addEventListener('change', function () { box.classList.toggle('d-none', select.value !== 'product'); });
    var input = box.querySelector('[data-product-lookup]');
    var hidden = box.querySelector('[data-product-id]');
    var results = box.querySelector('[data-product-results]');
    var timer = null;
    input.addEventListener('input', function () {
        clearTimeout(timer);
        hidden.value = '';
        timer = setTimeout(function () {
            if (input.value.trim().length < 2) { results.innerHTML = ''; return; }
            fetch(input.getAttribute('data-product-lookup') + '?q=' + encodeURIComponent(input.value.trim()), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    results.innerHTML = '';
                    (data.items || []).forEach(function (it) {
                        var b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'list-group-item list-group-item-action';
                        b.textContent = it.title;
                        b.addEventListener('click', function () { hidden.value = it.id; input.value = it.title; results.innerHTML = ''; });
                        results.appendChild(b);
                    });
                });
        }, 250);
    });
})();

/* Theme page: colour pickers mirrored into the hex fields. */
(function () {
    'use strict';
    document.querySelectorAll('[data-color-for]').forEach(function (picker) {
        var field = document.getElementById(picker.getAttribute('data-color-for'));
        if (!field) return;
        picker.addEventListener('input', function () { field.value = picker.value; });
        field.addEventListener('input', function () { if (/^#[0-9a-f]{6}$/i.test(field.value)) picker.value = field.value; });
    });
})();

/* Product form: customer photo / text switches (options shown when on; wall art vs gift wording follows the product type). */
(function () {
    'use strict';
    var card = document.querySelector('.client-inputs');
    if (!card) return;
    var wallTypes = (card.getAttribute('data-wall-types') || '').split(',');
    var typeSelect = document.querySelector('select[name="product_type"]');
    var refresh = function () {
        var wall = typeSelect ? wallTypes.indexOf(typeSelect.value) >= 0 : false;
        card.querySelectorAll('[data-family-note]').forEach(function (n) { n.hidden = n.getAttribute('data-family-note') !== (wall ? 'wall' : 'other'); });
        card.querySelectorAll('[data-reveal]').forEach(function (sw) {
            var box = card.querySelector(sw.getAttribute('data-reveal'));
            if (!box) return;
            var mode = card.querySelector('[data-photo-mode]');
            // wall art in "photo builder" mode: the upload settings do not apply
            box.hidden = !sw.checked || (box.id === 'cp-opts' && wall && mode && mode.value === 'builder');
        });
    };
    card.addEventListener('change', refresh);
    if (typeSelect) typeSelect.addEventListener('change', refresh);
    refresh();
    document.querySelectorAll('[data-open-tab]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            var btn = document.querySelector('[data-bs-target="' + a.getAttribute('data-open-tab') + '"]');
            if (btn && window.bootstrap) { e.preventDefault(); bootstrap.Tab.getOrCreateInstance(btn).show(); window.scrollTo({ top: 0, behavior: 'smooth' }); }
        });
    });
})();

// v2.0 promotions form: show only the fields of the chosen type / scope
(function () {
    'use strict';
    document.querySelectorAll('.promo-form').forEach(function (form) {
        const type = form.querySelector('[data-promo-type]');
        const scope = form.querySelector('[data-promo-scope]');
        const sync = function () {
            form.querySelectorAll('[data-show-for]').forEach(function (el) { el.hidden = el.getAttribute('data-show-for').split(' ').indexOf(type.value) === -1; });
            form.querySelectorAll('[data-scope-for]').forEach(function (el) { el.hidden = el.getAttribute('data-scope-for') !== scope.value; });
        };
        type.addEventListener('change', sync);
        scope.addEventListener('change', sync);
        sync();
    });
})();
document.addEventListener('click', function (e) {
    if (e.target.closest('.gift-card-visual ~ div [data-print], [data-print-card]')) { e.preventDefault(); window.print(); }
});
// v2.5 product videos: show the file or link fields of the chosen source
document.querySelectorAll('[data-video-form]').forEach(function (form) {
    const sync = function () {
        const picked = form.querySelector('[data-video-kind]:checked');
        form.querySelectorAll('[data-video-for]').forEach(function (el) { el.hidden = !picked || el.getAttribute('data-video-for') !== picked.value; });
    };
    form.querySelectorAll('[data-video-kind]').forEach(function (r) { r.addEventListener('change', sync); });
    sync();
});

/* v2.7 live chat inbox: new messages and conversation list every few seconds, answers without reloading */
(function () {
    'use strict';
    var box = document.querySelector('[data-chat-inbox]');
    if (!box) return;
    var csrf = box.getAttribute('data-csrf');
    var id = parseInt(box.getAttribute('data-id'), 10) || 0;
    var after = parseInt(box.getAttribute('data-after'), 10) || 0;
    var msgs = box.querySelector('[data-chat-messages]');
    var list = box.querySelector('[data-chat-list]');
    var form = box.querySelector('[data-chat-reply]');
    var errEl = box.querySelector('[data-chat-reply-error]');
    var base = box.getAttribute('data-base');
    var filter = box.getAttribute('data-filter');
    var title = document.title;
    if (msgs) msgs.scrollTop = msgs.scrollHeight;

    var add = function (m) {
        if (!msgs || m.id <= after) return;
        after = m.id;
        var row = document.createElement('div');
        row.className = 'chat-msg ' + m.from;
        var t = document.createElement('span'); t.className = 'chat-text'; t.textContent = m.text;
        var time = document.createElement('time'); time.textContent = m.time + (m.author ? ' · ' + m.author : '');
        row.appendChild(t); row.appendChild(time);
        msgs.appendChild(row);
        msgs.scrollTop = msgs.scrollHeight;
    };
    var renderList = function (items) {
        if (!list) return;
        list.textContent = '';
        items.forEach(function (c) {
            var a = document.createElement('a');
            a.className = 'chat-item' + (c.id === id ? ' active' : '') + (c.unread > 0 ? ' unread' : '');
            a.href = base + '?filter=' + encodeURIComponent(filter) + '&id=' + c.id;
            var top = document.createElement('span'); top.className = 'ci-top';
            var n = document.createElement('strong'); n.textContent = c.name;
            var tm = document.createElement('small'); tm.textContent = c.time;
            top.appendChild(n); top.appendChild(tm);
            var last = document.createElement('span'); last.className = 'ci-last'; last.textContent = c.last;
            a.appendChild(top); a.appendChild(last);
            if (c.unread > 0) { var b = document.createElement('span'); b.className = 'ci-badge'; b.textContent = String(c.unread); a.appendChild(b); }
            list.appendChild(a);
        });
    };
    var post = function (url, fd) {
        fd.append('_token', csrf);
        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, data: j }; }); });
    };
    var poll = function () {
        var fd = new FormData();
        fd.append('id', String(id)); fd.append('after', String(after)); fd.append('filter', filter);
        post(box.getAttribute('data-poll-url'), fd).then(function (r) {
            if (!r.data || !r.data.ok) return;
            (r.data.messages || []).forEach(add);
            renderList(r.data.list || []);
            document.title = r.data.unread > 0 ? '(' + r.data.unread + ') ' + title : title;
            var nb = document.querySelector('[data-chat-nav-badge]');
            if (nb) { nb.textContent = String(r.data.unread); nb.hidden = !(r.data.unread > 0); }
        }).catch(function () { /* retry next time */ }).then(function () { setTimeout(poll, document.hidden ? 15000 : 4000); });
    };
    setTimeout(poll, 4000);

    if (form) {
        var ta = form.querySelector('textarea');
        form.querySelectorAll('[data-quick]').forEach(function (b) {
            b.addEventListener('click', function () { ta.value = b.getAttribute('data-quick'); ta.focus(); });
        });
        ta.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.submit(); }
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (ta.value.trim() === '') return;
            errEl.hidden = true;
            var fd = new FormData();
            fd.append('message', ta.value); fd.append('after', String(after));
            var btn = form.querySelector('button[type=submit]'); btn.disabled = true;
            post(form.action, fd).then(function (r) {
                if (r.status >= 400 || !r.data.ok) { errEl.textContent = (r.data && r.data.error) || box.getAttribute('data-t-error'); errEl.hidden = false; return; }
                ta.value = '';
                (r.data.messages || []).forEach(add);
            }).catch(function () { errEl.textContent = box.getAttribute('data-t-error'); errEl.hidden = false; })
              .then(function () { btn.disabled = false; ta.focus(); });
        });
    }
})();

/* v3.2 copy buttons (campaign link builder) */
(function () {
    'use strict';
    document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var el = document.querySelector(btn.getAttribute('data-copy-target'));
            if (!el) return;
            var label = btn.innerHTML;
            var done = function () { btn.textContent = btn.getAttribute('data-copied') || 'OK'; setTimeout(function () { btn.innerHTML = label; }, 1600); };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(el.value).then(done, function () { el.select(); document.execCommand('copy'); done(); }); }
            else { el.select(); document.execCommand('copy'); done(); }
        });
    });
})();

/* v3.2 command palette: Ctrl+K / ⌘K or "/" — jump to a page, an order, a product or a customer */
(function () {
    'use strict';
    var root = document.querySelector('[data-palette]');
    if (!root) return;
    var input = root.querySelector('[data-palette-input]');
    var list = root.querySelector('[data-palette-list]');
    var pages = [];
    document.querySelectorAll('.admin-sidebar .sidebar-scroll a.nav-link').forEach(function (a) {
        var s = a.querySelector('span'); var i = a.querySelector('i');
        if (s) pages.push({ label: s.textContent.trim(), url: a.getAttribute('href'), icon: i ? i.className : 'bi bi-dot' });
    });
    var items = [], active = 0, timer = null, ctrl = null, lastFocus = null, seq = 0;

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function fold(s) { return String(s).toLowerCase().normalize ? String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '') : String(s).toLowerCase(); }
    function open() {
        lastFocus = document.activeElement;
        root.hidden = false; document.body.classList.add('palette-open');
        input.value = ''; draw('', null); input.focus();
    }
    function close() {
        root.hidden = true; document.body.classList.remove('palette-open');
        if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    function draw(q, remote) {
        var f = fold(q.trim());
        var pg = pages.filter(function (p) { return f === '' || fold(p.label).indexOf(f) !== -1; }).slice(0, f === '' ? 12 : 6);
        var groups = [[root.getAttribute('data-l-pages'), pg.map(function (p) { return { label: p.label, url: p.url, icon: p.icon }; })]];
        if (remote) {
            groups.push([root.getAttribute('data-l-orders'), (remote.orders || []).map(function (o) { o.icon = 'bi bi-receipt'; return o; })]);
            groups.push([root.getAttribute('data-l-products'), (remote.products || []).map(function (o) { o.icon = 'bi bi-image'; return o; })]);
            groups.push([root.getAttribute('data-l-customers'), (remote.customers || []).map(function (o) { o.icon = 'bi bi-person'; return o; })]);
        }
        items = []; var h = '';
        groups.forEach(function (g) {
            if (!g[1].length) return;
            h += '<div class="palette-group">' + esc(g[0]) + '</div>';
            g[1].forEach(function (it) {
                h += '<a class="palette-item" role="option" id="pl-' + items.length + '" href="' + esc(it.url) + '"><i class="' + esc(it.icon) + '"></i><span>' + esc(it.label) + '</span>' + (it.meta ? '<small>' + esc(it.meta) + '</small>' : '') + '</a>';
                items.push(it);
            });
        });
        list.innerHTML = h || '<div class="palette-empty">' + esc(root.getAttribute('data-l-empty')) + '</div>';
        active = 0; mark();
    }
    function mark() {
        var els = list.querySelectorAll('.palette-item');
        els.forEach(function (el, k) { el.classList.toggle('is-active', k === active); el.setAttribute('aria-selected', k === active ? 'true' : 'false'); });
        if (els[active]) { input.setAttribute('aria-activedescendant', els[active].id); els[active].scrollIntoView({ block: 'nearest' }); }
        else input.removeAttribute('aria-activedescendant');
    }
    input.addEventListener('input', function () {
        var q = input.value.trim();
        draw(q, null);
        clearTimeout(timer);
        if (q.length < 2 || !window.fetch) return;
        var my = ++seq;
        timer = setTimeout(function () {
            if (ctrl && ctrl.abort) ctrl.abort();
            ctrl = window.AbortController ? new AbortController() : null;
            fetch(root.getAttribute('data-url') + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) { if (d && my === seq) draw(input.value, d); })
                .catch(function () {});
        }, 200);
    });
    input.addEventListener('keydown', function (e) {
        var n = list.querySelectorAll('.palette-item').length;
        if (e.key === 'ArrowDown') { if (n) { active = (active + 1) % n; mark(); } e.preventDefault(); }
        else if (e.key === 'ArrowUp') { if (n) { active = (active - 1 + n) % n; mark(); } e.preventDefault(); }
        else if (e.key === 'Enter') { var el = list.querySelectorAll('.palette-item')[active]; if (el) { e.preventDefault(); window.location.href = el.getAttribute('href'); } }
        else if (e.key === 'Escape') { e.preventDefault(); close(); }
        else if (e.key === 'Tab') { e.preventDefault(); }
    });
    root.querySelectorAll('[data-palette-close]').forEach(function (b) { b.addEventListener('click', close); });
    document.querySelectorAll('[data-palette-open]').forEach(function (b) { b.addEventListener('click', open); });
    document.addEventListener('keydown', function (e) {
        var k = (e.key || '').toLowerCase();
        var typing = /^(input|textarea|select)$/i.test((e.target && e.target.tagName) || '') || (e.target && e.target.isContentEditable);
        if ((k === 'k' && (e.ctrlKey || e.metaKey)) || (k === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey)) {
            e.preventDefault();
            if (root.hidden) open(); else close();
        } else if (k === 'escape' && !root.hidden) { close(); }
    });
})();
