/* BERRADI WALL ART — page builder (Apparence → Éditeur de pages).
 * Left panel: add blocks, page structure (drag & drop), settings of the selected block (Content / Style / Advanced).
 * Right: live preview of the draft (desktop / tablet / mobile, French / Arabic). Changes are saved as a draft
 * automatically; "Publier" puts them online and keeps a revision. Undo / redo, copy / paste between pages.
 * The server re-checks everything (Layout::sanitize): this script only edits the JSON layout.
 */
(function () {
    'use strict';

    var cfg = JSON.parse(document.getElementById('pb-config').textContent);
    var DEFS = cfg.blocks.types;
    var I18N = cfg.i18n || {};
    var CLIP_KEY = 'bwa-pb-clipboard';

    var state = {
        sections: (cfg.layout && cfg.layout.sections) || [],
        selected: null,
        stab: 'content',
        lang: 'fr',
        undo: [],
        redo: [],
        savedJson: null,
        saving: false,
        pending: false,
        timer: null,
        products: {}
    };
    (cfg.pickedProducts || []).forEach(function (p) { state.products[p.id] = p; });
    state.savedJson = JSON.stringify(state.sections);

    // ------------------------------------------------------------------ helpers
    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
    var t = function (key, repl) {
        var s = I18N[key] !== undefined ? I18N[key] : key;
        Object.keys(repl || {}).forEach(function (k) { s = s.split(':' + k).join(repl[k]); });
        return s;
    };
    var el = function (tag, attrs, children) {
        var n = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            var v = attrs[k];
            if (v === null || v === undefined || v === false) return;
            if (k === 'class') n.className = v;
            else if (k === 'text') n.textContent = v;
            else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), v);
            else n.setAttribute(k, v === true ? '' : v);
        });
        (children || []).forEach(function (c) { if (c) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
        return n;
    };
    var icon = function (name) { return el('i', { class: 'bi ' + name }); };
    var clone = function (v) { return JSON.parse(JSON.stringify(v)); };
    var uid = function () {
        var a = new Uint8Array(5);
        (window.crypto || window.msCrypto).getRandomValues(a);
        return 'b' + Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    };
    var find = function (id) { for (var i = 0; i < state.sections.length; i++) { if (state.sections[i].id === id) return i; } return -1; };
    var current = function () { var i = find(state.selected); return i < 0 ? null : state.sections[i]; };
    var toast = function (msg, kind) {
        var box = $('[data-toast]');
        box.textContent = msg;
        box.className = 'pbe-toast show ' + (kind || '');
        clearTimeout(box._t);
        box._t = setTimeout(function () { box.className = 'pbe-toast'; }, 3200);
    };

    function fieldDefault(f) {
        if (f.default !== undefined) return clone(f.default);
        switch (f.type) {
            case 'toggle': return false;
            case 'range': return f.min || 0;
            case 'products': case 'items': return [];
            case 'category': return 0;
            case 'select': return f.options[0];
            default: return f.t ? { fr: '', ar: '' } : '';
        }
    }

    function newSection(type) {
        var def = DEFS[type];
        var s = { id: uid(), type: type, hidden: false, data: {}, style: {} };
        def.fields.forEach(function (f) { s.data[f.key] = fieldDefault(f); });
        def.style.forEach(function (f) { s.style[f.key] = def.styleDefaults[f.key] !== undefined ? def.styleDefaults[f.key] : fieldDefault(f); });
        return s;
    }

    function summary(s) {
        var d = s.data || {};
        var pick = function (v) { return v && typeof v === 'object' ? (v[state.lang] || v.fr || '') : (typeof v === 'string' ? v : ''); };
        var txt = pick(d.title) || pick(d.label) || pick(d.eyebrow) || pick(d.body) || '';
        return String(txt).replace(/\s+/g, ' ').slice(0, 60);
    }

    // ------------------------------------------------------------------ history & saving
    function snapshot() {
        state.undo.push(JSON.stringify(state.sections));
        if (state.undo.length > 80) state.undo.shift();
        state.redo = [];
        updateHistoryButtons();
    }
    function updateHistoryButtons() {
        $('[data-action="undo"]').disabled = state.undo.length === 0;
        $('[data-action="redo"]').disabled = state.redo.length === 0;
    }
    function restoreFrom(stackFrom, stackTo) {
        if (!stackFrom.length) return;
        stackTo.push(JSON.stringify(state.sections));
        state.sections = JSON.parse(stackFrom.pop());
        typingKey = null;
        if (find(state.selected) < 0) state.selected = null;
        updateHistoryButtons();
        renderAll();
        scheduleSave(150);
    }

    /** Structural change (add, move, delete…): history + full re-render + save. */
    function change(mutator) {
        snapshot();
        mutator();
        renderAll();
        scheduleSave(250);
    }

    /** Value typed in the settings form: history is grouped (one entry per field focus), no form re-render. */
    var typingKey = null;
    function edit(key, apply) {
        if (typingKey !== key) { snapshot(); typingKey = key; }
        apply();
        renderStructure();
        scheduleSave(700);
    }

    function setSaveState(text, kind) {
        var s = $('[data-save-state]');
        s.textContent = text;
        s.className = 'pbe-save-state ' + (kind || '');
    }
    function isDirty() { return JSON.stringify(state.sections) !== state.savedJson; }

    function scheduleSave(delay) {
        clearTimeout(state.timer);
        if (isDirty()) setSaveState(t('unsaved'), 'is-dirty');
        state.timer = setTimeout(save, delay);
    }

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': cfg.csrf },
            body: JSON.stringify(body || {})
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, message: t('err_network') }; }).then(function (data) {
                if (!r.ok || !data.ok) throw new Error(data.message || t('err_network'));
                return data;
            });
        });
    }

    function save() {
        if (!isDirty()) { reloadPreview(); return Promise.resolve(); }
        if (state.saving) { state.pending = true; return Promise.resolve(); }
        state.saving = true;
        var json = JSON.stringify(state.sections);
        setSaveState(t('saving'), 'is-saving');
        return post(cfg.urls.draft, { layout: { v: 1, sections: state.sections } }).then(function (data) {
            state.savedJson = json;
            setSaveState(t('saved_at', { time: data.savedAt }), 'is-saved');
            reloadPreview();
        }).catch(function (e) {
            setSaveState(t('save_failed'), 'is-error');
            toast(e.message, 'is-error');
        }).then(function () {
            state.saving = false;
            if (state.pending) { state.pending = false; scheduleSave(50); }
        });
    }

    // ------------------------------------------------------------------ preview
    var frame = $('[data-frame]');
    var frameScroll = 0;
    function previewUrl() {
        return cfg.urls.preview + (cfg.urls.preview.indexOf('?') < 0 ? '?' : '&') + 'pl=' + state.lang + '&_=' + Date.now();
    }
    function reloadPreview() {
        try { frameScroll = frame.contentWindow.scrollY || 0; } catch (e) { frameScroll = 0; }
        $('[data-loading]').hidden = false;
        frame.src = previewUrl();
        $('[data-preview-tab]').href = cfg.urls.preview + '?pl=' + state.lang;
    }
    frame.addEventListener('load', function () {
        $('[data-loading]').hidden = true;
        try { frame.contentWindow.scrollTo(0, frameScroll); } catch (e) { /* cross-origin: ignore */ }
        highlight(false);
    });
    function highlight(scroll) {
        try { frame.contentWindow.postMessage({ pb: 'highlight', id: state.selected, scroll: !!scroll }, window.location.origin); } catch (e) { /* ignore */ }
    }
    window.addEventListener('message', function (ev) {
        if (ev.origin !== window.location.origin || !ev.data || ev.data.pb !== 'select') return;
        if (find(ev.data.id) >= 0) select(ev.data.id, false);
    });

    // ------------------------------------------------------------------ library
    function renderLibrary() {
        var box = $('[data-library]');
        var q = ($('[data-block-search]').value || '').toLowerCase().trim();
        box.innerHTML = '';
        cfg.blocks.groups.forEach(function (g) {
            var types = Object.keys(DEFS).filter(function (k) { return DEFS[k].group === g && !DEFS[k].locked && (!q || DEFS[k].label.toLowerCase().indexOf(q) >= 0); });
            if (!types.length) return;
            var grid = el('div', { class: 'pbe-lib-grid' });
            types.forEach(function (type) {
                var def = DEFS[type];
                var used = def.native && state.sections.some(function (s) { return s.type === type; });
                var tile = el('button', {
                    type: 'button', class: 'pbe-lib-item' + (used ? ' is-used' : ''), draggable: used ? null : 'true', disabled: used,
                    title: used ? t('already_on_page') : def.label,
                    onclick: function () { addBlock(type); },
                    ondragstart: function (e) { e.dataTransfer.setData('text/x-pb-new', type); e.dataTransfer.effectAllowed = 'copy'; switchTab('structure'); }
                }, [icon(def.icon), el('span', { text: def.label })]);
                grid.appendChild(tile);
            });
            box.appendChild(el('div', { class: 'pbe-lib-group', text: cfg.blocks.groupLabels[g] || g }));
            box.appendChild(grid);
        });
    }
    $('[data-block-search]').addEventListener('input', renderLibrary);

    function addBlock(type, at) {
        var s = newSection(type);
        change(function () {
            var idx = at !== undefined ? at : (state.selected ? find(state.selected) + 1 : state.sections.length);
            state.sections.splice(idx, 0, s);
            state.selected = s.id;
            state.stab = 'content';
        });
        switchTab('settings');
        toast(t('block_added', { block: DEFS[type].label }));
        setTimeout(function () { highlight(true); }, 900);
    }

    // ------------------------------------------------------------------ structure (drag & drop)
    var dragId = null;
    function renderStructure() {
        var list = $('[data-structure]');
        list.innerHTML = '';
        $('[data-count]').textContent = state.sections.length;
        state.sections.forEach(function (s, i) {
            var def = DEFS[s.type];
            if (!def) return;
            var sum = summary(s);
            var item = el('li', {
                class: 'pbe-node' + (s.id === state.selected ? ' is-selected' : '') + (s.hidden ? ' is-hidden' : '') + (def.native ? ' is-native' : ''),
                draggable: 'true', 'data-id': s.id,
                ondragstart: function (e) { dragId = s.id; e.dataTransfer.setData('text/x-pb-move', s.id); e.dataTransfer.effectAllowed = 'move'; item.classList.add('is-dragging'); },
                ondragend: function () { dragId = null; item.classList.remove('is-dragging'); clearDrop(); }
            }, [
                el('span', { class: 'pbe-grip', 'aria-hidden': 'true' }, [icon('bi-grip-vertical')]),
                el('button', { type: 'button', class: 'pbe-node-main', onclick: function () { select(s.id, true); } }, [
                    icon(def.icon),
                    el('span', { class: 'pbe-node-text' }, [
                        el('strong', { text: def.label }),
                        sum ? el('small', { text: sum }) : (def.native ? el('small', { text: t('site_section') }) : null)
                    ])
                ]),
                el('span', { class: 'pbe-node-tools' }, [
                    el('button', { type: 'button', title: t('move_up'), disabled: i === 0, onclick: function () { move(s.id, -1); } }, [icon('bi-chevron-up')]),
                    el('button', { type: 'button', title: t('move_down'), disabled: i === state.sections.length - 1, onclick: function () { move(s.id, 1); } }, [icon('bi-chevron-down')]),
                    def.locked ? null : el('button', { type: 'button', title: t('hide_show'), onclick: function () { toggleHidden(s.id); } }, [icon(s.hidden ? 'bi-eye-slash' : 'bi-eye')])
                ])
            ]);
            list.appendChild(item);
        });
        if (!state.sections.length) list.appendChild(el('li', { class: 'pbe-empty-tree', text: t('empty_page') }));
    }

    var structure = $('[data-structure]');
    function clearDrop() { $$('.drop-before, .drop-after', structure).forEach(function (n) { n.classList.remove('drop-before', 'drop-after'); }); }
    function dropIndex(e) {
        var nodes = $$('.pbe-node', structure);
        for (var i = 0; i < nodes.length; i++) {
            var r = nodes[i].getBoundingClientRect();
            if (e.clientY < r.top + r.height / 2) return { index: i, node: nodes[i], before: true };
        }
        return { index: nodes.length, node: nodes[nodes.length - 1], before: false };
    }
    structure.addEventListener('dragover', function (e) {
        var types = Array.prototype.slice.call(e.dataTransfer.types || []);
        if (types.indexOf('text/x-pb-new') < 0 && types.indexOf('text/x-pb-move') < 0) return;
        e.preventDefault();
        clearDrop();
        var d = dropIndex(e);
        if (d.node) d.node.classList.add(d.before ? 'drop-before' : 'drop-after');
    });
    structure.addEventListener('dragleave', function (e) { if (!structure.contains(e.relatedTarget)) clearDrop(); });
    structure.addEventListener('drop', function (e) {
        e.preventDefault();
        var d = dropIndex(e);
        clearDrop();
        var newType = e.dataTransfer.getData('text/x-pb-new');
        if (newType && DEFS[newType]) { addBlock(newType, d.index); return; }
        var id = e.dataTransfer.getData('text/x-pb-move') || dragId;
        var from = find(id);
        if (from < 0) return;
        var to = d.index > from ? d.index - 1 : d.index;
        if (to === from) return;
        change(function () { var s = state.sections.splice(from, 1)[0]; state.sections.splice(to, 0, s); });
    });

    function move(id, dir) {
        var i = find(id), j = i + dir;
        if (i < 0 || j < 0 || j >= state.sections.length) return;
        change(function () { var s = state.sections[i]; state.sections[i] = state.sections[j]; state.sections[j] = s; });
        setTimeout(function () { highlight(true); }, 900);
    }
    function toggleHidden(id) {
        var i = find(id);
        if (i < 0 || DEFS[state.sections[i].type].locked) return;
        change(function () { state.sections[i].hidden = !state.sections[i].hidden; });
    }
    function removeBlock(id) {
        var i = find(id);
        if (i < 0) return;
        if (DEFS[state.sections[i].type].locked) { toast(t('locked_block'), 'is-error'); return; }
        if (!window.confirm(t('confirm_delete_block'))) return;
        change(function () { state.sections.splice(i, 1); state.selected = null; });
    }
    function duplicateBlock(id) {
        var i = find(id);
        if (i < 0) return;
        var src = state.sections[i];
        if (DEFS[src.type].native) { toast(t('native_once'), 'is-error'); return; }
        var copy = clone(src);
        copy.id = uid();
        change(function () { state.sections.splice(i + 1, 0, copy); state.selected = copy.id; });
    }
    function copyBlock(id) {
        var s = state.sections[find(id)];
        if (!s) return;
        try { window.localStorage.setItem(CLIP_KEY, JSON.stringify(s)); toast(t('copied')); } catch (e) { toast(t('err_clipboard'), 'is-error'); }
    }
    function pasteBlock() {
        var s = null;
        try { s = JSON.parse(window.localStorage.getItem(CLIP_KEY) || 'null'); } catch (e) { s = null; }
        if (!s || !DEFS[s.type]) { toast(t('nothing_to_paste'), 'is-error'); return; }
        if (DEFS[s.type].native && state.sections.some(function (x) { return x.type === s.type; })) { toast(t('native_once'), 'is-error'); return; }
        s.id = uid();
        change(function () {
            var idx = state.selected ? find(state.selected) + 1 : state.sections.length;
            state.sections.splice(idx, 0, s);
            state.selected = s.id;
        });
        toast(t('pasted'));
    }

    // ------------------------------------------------------------------ selection & tabs
    function switchTab(name) {
        $$('[data-main-tabs] button').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-tab') === name); });
        $$('.pbe-pane').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== name; });
    }
    $$('[data-main-tabs] button').forEach(function (b) {
        b.addEventListener('click', function () { state.selected = null; renderStructure(); switchTab(b.getAttribute('data-tab')); highlight(false); });
    });
    function select(id, scrollPreview) {
        state.selected = id;
        typingKey = null;
        renderStructure();
        renderSettings();
        switchTab('settings');
        highlight(scrollPreview);
    }
    $$('[data-settings-tabs] button').forEach(function (b) {
        b.addEventListener('click', function () { state.stab = b.getAttribute('data-stab'); renderSettings(); });
    });

    // ------------------------------------------------------------------ settings form
    var SHOW_IF = {
        products: {
            category_id: function (d) { return d.source === 'category'; },
            family: function (d) { return d.source === 'family'; },
            tag_slug: function (d) { return d.source === 'recipient' || d.source === 'occasion'; },
            product_ids: function (d) { return d.source === 'manual'; }
        },
        accordion: {
            items: function (d) { return d.source === 'custom'; },
            count: function (d) { return d.source === 'site_faq'; }
        },
        hero: {
            mobile_image: function (d) { return d.layout === 'background'; },
            overlay: function (d) { return d.layout === 'background'; }
        }
    };
    var STYLE_IF = {
        bg_color: function (st) { return st.bg === 'custom'; },
        overlay: function (st) { return !!st.bg_image; }
    };
    var LINKS = ['/', '/shop', '/wall-art', '/personalized-gifts', '/laser-engraving', '/custom-wall-art', '/collections', '/best-sellers', '/new-arrivals', '/offers', '/about', '/contact', '/faq', '/track'];

    function renderSettings() {
        var s = current();
        var form = $('[data-settings-form]');
        form.innerHTML = '';
        if (!s) { switchTab('structure'); return; }
        var def = DEFS[s.type];
        $('[data-settings-title]').textContent = def.label;
        $('[data-action="toggle"]').innerHTML = '';
        $('[data-action="toggle"]').appendChild(icon(s.hidden ? 'bi-eye-slash' : 'bi-eye'));
        $('[data-action="toggle"]').disabled = !!def.locked;
        $('[data-action="delete"]').disabled = !!def.locked;
        $('[data-action="duplicate"]').disabled = !!def.native;
        var hasContent = def.fields.length > 0;
        var hasStyle = def.style.some(function (f) { return f.tab === 'style'; });
        if (state.stab === 'content' && !hasContent) state.stab = hasStyle ? 'style' : 'advanced';
        if (state.stab === 'style' && !hasStyle) state.stab = 'advanced';
        $$('[data-settings-tabs] button').forEach(function (b) {
            var k = b.getAttribute('data-stab');
            b.hidden = (k === 'content' && !hasContent) || (k === 'style' && !hasStyle);
            b.classList.toggle('active', k === state.stab);
        });
        var translatable = def.fields.some(function (f) { return f.t || (f.fields || []).some(function (x) { return x.t; }); });
        $('[data-lang-note]').innerHTML = '';
        if (state.stab === 'content' && translatable) {
            $('[data-lang-note]').appendChild(el('span', {}, [icon('bi-translate'), ' ', t(state.lang === 'ar' ? 'editing_ar' : 'editing_fr')]));
        }
        if (def.native) {
            form.appendChild(el('div', { class: 'pbe-native-note' }, [icon('bi-info-circle'), ' ', t('native_help')]));
        }
        if (state.stab === 'content') {
            def.fields.forEach(function (f) {
                var cond = (SHOW_IF[s.type] || {})[f.key];
                if (cond && !cond(s.data)) return;
                form.appendChild(fieldControl(f, s.data, f.key, s, 'data'));
            });
            if (cfg.context === 'product' && !def.native) form.appendChild(el('p', { class: 'pbe-help', text: t('help_product_placeholder') }));
        } else {
            def.style.filter(function (f) { return f.tab === state.stab; }).forEach(function (f) {
                var cond = STYLE_IF[f.key];
                if (cond && !cond(s.style)) return;
                form.appendChild(fieldControl(f, s.style, f.key, s, 'style'));
            });
        }
    }

    /** Builds one control. obj[key] is read and written directly; "rerender" when a change affects other fields. */
    function fieldControl(f, obj, key, section, scope, isSub) {
        var id = 'f-' + section.id + '-' + scope + '-' + key + '-' + Math.random().toString(36).slice(2, 6);
        var wrap = el('div', { class: 'pbe-field pbe-f-' + f.type });
        var label = el('label', { for: id, class: 'pbe-label' }, [f.label || key]);
        if (f.t) label.appendChild(el('span', { class: 'pbe-lang-badge', text: state.lang.toUpperCase() }));
        var rerender = (scope === 'data' && ['source', 'layout'].indexOf(key) >= 0) || (scope === 'style' && ['bg', 'bg_image'].indexOf(key) >= 0);
        var editKey = section.id + scope + key + (isSub || '');
        var set = function (v, structural) {
            if (structural) {
                change(function () { obj[key] = v; });
                renderSettings();
            } else {
                edit(editKey, function () { obj[key] = v; });
            }
        };
        var get = function () { return obj[key]; };
        var trGet = function () { var v = get(); return v && typeof v === 'object' ? (v[state.lang] || '') : (v || ''); };
        var trSet = function (val) {
            var v = get();
            if (!v || typeof v !== 'object') v = { fr: '', ar: '' };
            v = clone(v);
            v[state.lang] = val;
            set(v);
        };
        var input;
        switch (f.type) {
            case 'text':
            case 'textarea':
            case 'rich':
                input = f.type === 'text' ? el('input', { id: id, type: 'text', class: 'form-control form-control-sm', maxlength: f.max || null }) : el('textarea', { id: id, class: 'form-control form-control-sm', rows: f.type === 'rich' ? 6 : 3, maxlength: f.max || null });
                input.value = f.t ? trGet() : (get() || '');
                if (f.t) {
                    input.dir = state.lang === 'ar' ? 'rtl' : 'auto';
                    var fr = get() && typeof get() === 'object' ? get().fr : '';
                    if (state.lang === 'ar' && fr) input.placeholder = fr;
                }
                input.addEventListener('input', function () { if (f.t) trSet(input.value); else set(input.value); });
                input.addEventListener('blur', function () { typingKey = null; });
                wrap.appendChild(label);
                if (f.type === 'rich') wrap.appendChild(richToolbar(input));
                wrap.appendChild(input);
                if (f.t && state.lang === 'ar') {
                    wrap.appendChild(el('button', { type: 'button', class: 'pbe-link-btn', onclick: function () {
                        var v = clone(get() || { fr: '', ar: '' }); v.ar = v.fr || ''; set(v, true);
                    } }, [icon('bi-files'), ' ', t('copy_from_fr')]));
                }
                break;
            case 'url':
                var listId = id + '-list';
                input = el('input', { id: id, type: 'text', class: 'form-control form-control-sm', dir: 'ltr', placeholder: '/shop · https://… · #ancre', list: listId });
                input.value = get() || '';
                var dl = el('datalist', { id: listId });
                LINKS.forEach(function (l) { dl.appendChild(el('option', { value: l })); });
                input.addEventListener('input', function () { set(input.value.trim()); });
                wrap.appendChild(label);
                wrap.appendChild(input);
                wrap.appendChild(dl);
                break;
            case 'image':
                wrap.appendChild(label);
                wrap.appendChild(imageControl(get(), function (path) { set(path, true); }));
                break;
            case 'select':
                wrap.appendChild(label);
                if (f.options.length <= 4 && f.labels.every(function (l) { return String(l).length <= 12; })) {
                    var seg = el('div', { class: 'pbe-seg-field', role: 'group', 'aria-label': f.label });
                    f.options.forEach(function (o, i) {
                        seg.appendChild(el('button', { type: 'button', class: String(get()) === String(o) ? 'active' : '', text: f.labels[i], onclick: function () { set(String(o), true); } }));
                    });
                    wrap.appendChild(seg);
                } else {
                    input = el('select', { id: id, class: 'form-select form-select-sm' });
                    f.options.forEach(function (o, i) { var op = el('option', { value: o, text: f.labels[i] }); if (String(get()) === String(o)) op.selected = true; input.appendChild(op); });
                    input.addEventListener('change', function () { set(input.value, true); });
                    wrap.appendChild(input);
                }
                break;
            case 'range':
                var out = el('output', { class: 'pbe-range-out', text: String(get()) });
                input = el('input', { id: id, type: 'range', class: 'form-range', min: f.min, max: f.max, step: f.step || 1 });
                input.value = get();
                input.addEventListener('input', function () { out.textContent = input.value; set(parseInt(input.value, 10)); });
                label.appendChild(out);
                wrap.appendChild(label);
                wrap.appendChild(input);
                break;
            case 'color':
                input = el('input', { id: id, type: 'color', class: 'form-control form-control-color' });
                input.value = get() || '#c6a66b';
                input.addEventListener('input', function () { set(input.value); });
                wrap.appendChild(label);
                wrap.appendChild(el('div', { class: 'd-flex gap-2 align-items-center' }, [input,
                    el('button', { type: 'button', class: 'pbe-link-btn', onclick: function () { set('', true); } }, [t('reset')]),
                    el('span', { class: 'pbe-swatches' }, ['#171717', '#c6a66b', '#f8f7f4', '#ffffff', '#292929', '#f4eee2'].map(function (c) {
                        return el('button', { type: 'button', class: 'pbe-swatch', style: 'background:' + c, title: c, onclick: function () { set(c, true); } });
                    }))
                ]));
                break;
            case 'toggle':
                input = el('input', { id: id, type: 'checkbox', class: 'form-check-input', role: 'switch' });
                input.checked = !!get();
                input.addEventListener('change', function () { set(input.checked, true); });
                wrap.className += ' form-check form-switch';
                wrap.appendChild(input);
                label.className = 'form-check-label';
                wrap.appendChild(label);
                break;
            case 'datetime':
                input = el('input', { id: id, type: 'datetime-local', class: 'form-control form-control-sm' });
                input.value = get() || '';
                input.addEventListener('change', function () { set(input.value, true); });
                wrap.appendChild(label);
                wrap.appendChild(el('div', { class: 'd-flex gap-2' }, [input, el('button', { type: 'button', class: 'pbe-link-btn', onclick: function () { set('', true); } }, [icon('bi-x-lg')])]));
                break;
            case 'icon':
                wrap.appendChild(label);
                var grid = el('div', { class: 'pbe-icon-grid' });
                f.options.forEach(function (ic) {
                    grid.appendChild(el('button', { type: 'button', class: get() === ic ? 'active' : '', title: ic, onclick: function () { set(ic, true); } }, [icon('bi-' + ic)]));
                });
                wrap.appendChild(grid);
                break;
            case 'category':
                input = el('select', { id: id, class: 'form-select form-select-sm' }, [el('option', { value: '0', text: t('choose') })]);
                cfg.categories.forEach(function (c) { var op = el('option', { value: c.id, text: (c.child ? '— ' : '') + c.name }); if (Number(get()) === c.id) op.selected = true; input.appendChild(op); });
                input.addEventListener('change', function () { set(parseInt(input.value, 10) || 0, true); });
                wrap.appendChild(label);
                wrap.appendChild(input);
                break;
            case 'products':
                wrap.appendChild(label);
                wrap.appendChild(productsControl(get() || [], function (ids) { set(ids, true); }));
                break;
            case 'items':
                wrap.appendChild(label);
                wrap.appendChild(itemsControl(f, get() || [], section, key));
                break;
        }
        if (f.helpText) wrap.appendChild(el('div', { class: 'pbe-help', text: f.helpText }));
        if (rerender && input) input.addEventListener('change', function () { renderSettings(); });
        return wrap;
    }

    function richToolbar(area) {
        var wrapSel = function (before, after, placeholder) {
            var s = area.selectionStart, e = area.selectionEnd, v = area.value;
            var sel = v.slice(s, e) || placeholder;
            area.value = v.slice(0, s) + before + sel + after + v.slice(e);
            area.focus();
            area.setSelectionRange(s + before.length, s + before.length + sel.length);
            area.dispatchEvent(new Event('input'));
        };
        var linePrefix = function (prefix) {
            var s = area.selectionStart, v = area.value;
            var start = v.lastIndexOf('\n', s - 1) + 1;
            area.value = v.slice(0, start) + prefix + v.slice(start);
            area.focus();
            area.dispatchEvent(new Event('input'));
        };
        return el('div', { class: 'pbe-rich-bar' }, [
            el('button', { type: 'button', title: t('bold'), onclick: function () { wrapSel('**', '**', t('text')); } }, [icon('bi-type-bold')]),
            el('button', { type: 'button', title: t('italic'), onclick: function () { wrapSel('*', '*', t('text')); } }, [icon('bi-type-italic')]),
            el('button', { type: 'button', title: t('link'), onclick: function () {
                var url = window.prompt(t('link_prompt'), '/shop');
                if (url) wrapSel('[', '](' + url.trim() + ')', t('link_text'));
            } }, [icon('bi-link-45deg')]),
            el('button', { type: 'button', title: t('list'), onclick: function () { linePrefix('- '); } }, [icon('bi-list-ul')]),
            el('button', { type: 'button', title: t('subheading'), onclick: function () { linePrefix('## '); } }, [icon('bi-type-h3')])
        ]);
    }

    function imageControl(path, onSet) {
        var box = el('div', { class: 'pbe-image' });
        var preview = el('div', { class: 'pbe-image-preview' });
        if (path) preview.appendChild(el('img', { src: cfg.urls.uploads + path, alt: '' }));
        else preview.appendChild(el('span', {}, [icon('bi-image'), ' ', t('no_image')]));
        var choose = el('button', { type: 'button', class: 'btn btn-sm btn-outline-bwa', onclick: function () {
            var input = $('[data-upload-input]');
            input.value = '';
            input.onchange = function () {
                if (!input.files.length) return;
                var fd = new FormData();
                fd.append('image', input.files[0]);
                choose.disabled = true;
                choose.textContent = t('uploading');
                fetch(cfg.urls.upload, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': cfg.csrf }, body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (data) { if (!data.ok) throw new Error(data.message || t('err_network')); onSet(data.path); })
                    .catch(function (e) { toast(e.message, 'is-error'); renderSettings(); });
            };
            input.click();
        } }, [icon('bi-upload'), ' ', path ? t('replace_image') : t('choose_image')]);
        box.appendChild(preview);
        box.appendChild(el('div', { class: 'd-flex gap-2 mt-2' }, [choose, path ? el('button', { type: 'button', class: 'btn btn-sm btn-link text-danger', onclick: function () { onSet(''); } }, [t('remove')]) : null]));
        return box;
    }

    function productsControl(ids, onSet) {
        var box = el('div', { class: 'pbe-products' });
        var list = el('ol', { class: 'pbe-chips' });
        ids.forEach(function (pid, i) {
            var p = state.products[pid] || { id: pid, title: '#' + pid, image: '' };
            list.appendChild(el('li', {}, [
                p.image ? el('img', { src: p.image, alt: '' }) : icon('bi-bag'),
                el('span', { text: p.title + (p.active === false ? ' (' + t('inactive') + ')' : '') }),
                el('button', { type: 'button', title: t('move_up'), disabled: i === 0, onclick: function () { var a = ids.slice(); a.splice(i - 1, 0, a.splice(i, 1)[0]); onSet(a); } }, [icon('bi-chevron-up')]),
                el('button', { type: 'button', title: t('remove'), onclick: function () { onSet(ids.filter(function (x) { return x !== pid; })); } }, [icon('bi-x-lg')])
            ]));
        });
        var search = el('input', { type: 'search', class: 'form-control form-control-sm', placeholder: t('search_product') });
        var results = el('div', { class: 'list-group list-group-flush pbe-results' });
        var timer;
        search.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                var q = search.value.trim();
                results.innerHTML = '';
                if (q.length < 2) return;
                fetch(cfg.urls.lookup + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        (data.items || []).forEach(function (p) {
                            state.products[p.id] = p;
                            results.appendChild(el('button', { type: 'button', class: 'list-group-item list-group-item-action', disabled: ids.indexOf(p.id) >= 0, onclick: function () { onSet(ids.concat([p.id])); } }, [
                                p.image ? el('img', { src: p.image, alt: '' }) : icon('bi-bag'), ' ', p.title
                            ]));
                        });
                        if (!(data.items || []).length) results.appendChild(el('div', { class: 'small text-muted p-2', text: t('no_result') }));
                    });
            }, 250);
        });
        box.appendChild(list);
        box.appendChild(search);
        box.appendChild(results);
        return box;
    }

    function itemsControl(f, items, section, key) {
        var box = el('div', { class: 'pbe-items' });
        items.forEach(function (item, i) {
            var title = '';
            f.fields.forEach(function (sf) { if (!title && (sf.type === 'text') && item[sf.key]) { var v = item[sf.key]; title = typeof v === 'object' ? (v[state.lang] || v.fr || '') : v; } });
            var card = el('details', { class: 'pbe-item', open: items.length <= 2 ? true : null });
            card.appendChild(el('summary', {}, [
                el('span', { class: 'pbe-item-title', text: (i + 1) + '. ' + (title || t('item')) }),
                el('span', { class: 'pbe-item-tools' }, [
                    el('button', { type: 'button', title: t('move_up'), disabled: i === 0, onclick: function (e) { e.preventDefault(); change(function () { items.splice(i - 1, 0, items.splice(i, 1)[0]); }); renderSettings(); } }, [icon('bi-chevron-up')]),
                    el('button', { type: 'button', title: t('duplicate'), disabled: items.length >= (f.max || 12), onclick: function (e) { e.preventDefault(); change(function () { items.splice(i + 1, 0, clone(item)); }); renderSettings(); } }, [icon('bi-copy')]),
                    el('button', { type: 'button', title: t('remove'), onclick: function (e) { e.preventDefault(); change(function () { items.splice(i, 1); }); renderSettings(); } }, [icon('bi-trash')])
                ])
            ]));
            var body = el('div', { class: 'pbe-item-body' });
            f.fields.forEach(function (sf) { body.appendChild(fieldControl(sf, item, sf.key, section, 'item' + i, key + i)); });
            card.appendChild(body);
            box.appendChild(card);
        });
        box.appendChild(el('button', { type: 'button', class: 'btn btn-sm btn-outline-bwa w-100', disabled: items.length >= (f.max || 12), onclick: function () {
            var it = {};
            f.fields.forEach(function (sf) { it[sf.key] = fieldDefault(sf); });
            change(function () { items.push(it); });
            renderSettings();
        } }, [icon('bi-plus-lg'), ' ', t('add_item')]));
        return box;
    }

    // ------------------------------------------------------------------ top bar
    $$('[data-device]').forEach(function (b) {
        if (!b.closest('.pbe-seg')) return;
        b.addEventListener('click', function () {
            $$('.pbe-seg [data-device]').forEach(function (x) { x.classList.toggle('active', x === b); });
            $('[data-frame-wrap]').setAttribute('data-device', b.getAttribute('data-device'));
        });
    });
    $$('[data-lang]').forEach(function (b) {
        b.addEventListener('click', function () {
            state.lang = b.getAttribute('data-lang');
            $$('[data-lang]').forEach(function (x) { x.classList.toggle('active', x === b); });
            renderStructure();
            if (current()) renderSettings();
            reloadPreview();
        });
    });

    var actions = {
        undo: function () { restoreFrom(state.undo, state.redo); },
        redo: function () { restoreFrom(state.redo, state.undo); },
        save: function () { clearTimeout(state.timer); save().then(function () { if (!isDirty()) toast(t('draft_saved')); }); },
        publish: function () { bootstrap.Modal.getOrCreateInstance($('#pbePublish')).show(); },
        'publish-confirm': function () {
            var btn = $('[data-action="publish-confirm"]');
            btn.disabled = true;
            clearTimeout(state.timer);
            post(cfg.urls.publish, { layout: { v: 1, sections: state.sections }, label: $('[data-publish-label]').value }).then(function (data) {
                state.savedJson = JSON.stringify(state.sections);
                cfg.page.published = true;
                cfg.page.publishedAt = data.publishedAt;
                renderStatus();
                setSaveState(t('published_short'), 'is-saved');
                $('[data-publish-label]').value = '';
                bootstrap.Modal.getOrCreateInstance($('#pbePublish')).hide();
                toast(data.message, 'is-success');
                reloadPreview();
            }).catch(function (e) { toast(e.message, 'is-error'); }).then(function () { btn.disabled = false; });
        },
        revisions: function () {
            var list = $('[data-revisions]');
            list.innerHTML = '';
            list.appendChild(el('div', { class: 'p-3 text-center' }, [el('span', { class: 'spinner-border spinner-border-sm' })]));
            bootstrap.Modal.getOrCreateInstance($('#pbeRevisions')).show();
            fetch(cfg.urls.revisions, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (data) {
                list.innerHTML = '';
                if (!(data.revisions || []).length) { list.appendChild(el('p', { class: 'small text-muted mb-0', text: t('no_revisions') })); return; }
                data.revisions.forEach(function (r, i) {
                    list.appendChild(el('div', { class: 'list-group-item d-flex align-items-center gap-2' }, [
                        el('div', { class: 'flex-grow-1' }, [
                            el('strong', { class: 'd-block small', text: r.label || (i === 0 ? t('current_live') : t('version_n', { n: data.revisions.length - i })) }),
                            el('span', { class: 'small text-muted', text: r.date + (r.user ? ' · ' + r.user : '') })
                        ]),
                        el('button', { type: 'button', class: 'btn btn-sm btn-outline-bwa', onclick: function () {
                            if (!window.confirm(t('confirm_restore'))) return;
                            post(cfg.urls.restore.replace(/\/0$/, '/' + r.id), {}).then(function (res) {
                                snapshot();
                                state.sections = res.layout.sections;
                                state.savedJson = JSON.stringify(state.sections);
                                state.selected = null;
                                renderAll();
                                switchTab('structure');
                                reloadPreview();
                                bootstrap.Modal.getOrCreateInstance($('#pbeRevisions')).hide();
                                toast(res.message, 'is-success');
                            }).catch(function (e) { toast(e.message, 'is-error'); });
                        } }, [icon('bi-arrow-counterclockwise'), ' ', t('restore')])
                    ]));
                });
            });
        },
        deselect: function () { state.selected = null; renderStructure(); switchTab('structure'); highlight(false); },
        duplicate: function () { if (state.selected) duplicateBlock(state.selected); },
        delete: function () { if (state.selected) removeBlock(state.selected); },
        toggle: function () { if (state.selected) { toggleHidden(state.selected); renderSettings(); } },
        copy: function () { if (state.selected) copyBlock(state.selected); },
        paste: pasteBlock
    };
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-action]');
        if (b && actions[b.getAttribute('data-action')] && !b.disabled) { e.preventDefault(); actions[b.getAttribute('data-action')](); }
    });
    $('[data-settings-form]').addEventListener('submit', function (e) { e.preventDefault(); });

    document.addEventListener('keydown', function (e) {
        var inField = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target || {}).tagName || '');
        var mod = e.ctrlKey || e.metaKey;
        if (mod && e.key.toLowerCase() === 's') { e.preventDefault(); actions.save(); return; }
        if (inField) return;
        if (mod && e.key.toLowerCase() === 'z' && !e.shiftKey) { e.preventDefault(); actions.undo(); }
        else if (mod && (e.key.toLowerCase() === 'y' || (e.key.toLowerCase() === 'z' && e.shiftKey))) { e.preventDefault(); actions.redo(); }
        else if (mod && e.key.toLowerCase() === 'c' && state.selected) { actions.copy(); }
        else if (mod && e.key.toLowerCase() === 'v') { e.preventDefault(); actions.paste(); }
        else if (e.key === 'Escape' && state.selected) { actions.deselect(); }
    });

    window.addEventListener('beforeunload', function (e) {
        if (isDirty()) { e.preventDefault(); e.returnValue = ''; }
    });

    function renderStatus() {
        var s = $('[data-pbe-status]');
        s.textContent = cfg.page.published ? t('status_live') + (cfg.page.publishedAt ? ' · ' + cfg.page.publishedAt : '') : t('status_draft');
        s.className = 'pbe-status ' + (cfg.page.published ? 'is-live' : 'is-draft');
    }

    function renderAll() {
        renderLibrary();
        renderStructure();
        if (current()) renderSettings();
        else if (!$('[data-pane="settings"]').hidden) switchTab('structure');
    }

    // paste button in the structure pane
    $('[data-pane="structure"]').insertBefore(el('button', { type: 'button', class: 'btn btn-sm btn-outline-bwa w-100 mb-2', 'data-action': 'paste' }, [icon('bi-clipboard-plus'), ' ', t('paste_block')]), $('[data-structure]'));

    renderStatus();
    renderAll();
    setSaveState(t('all_saved'), 'is-saved');
    updateHistoryButtons();
})();
