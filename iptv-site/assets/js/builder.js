/* Visual page builder: section list, field editor, live preview, undo/redo, media picker, revisions. */
(function () {
  'use strict';
  var B = JSON.parse(document.getElementById('boot').textContent);
  var ICONS = window.BD_ICONS || {};
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var clone = function (o) { return JSON.parse(JSON.stringify(o)); };
  var uid = function () { return Math.random().toString(36).slice(2, 12).replace(/[^a-z0-9]/g, 'a').padEnd(8, 'x'); };

  var S = { sections: B.sections || [], page: B.page, sel: null, view: 'list', tab: 'content', dirty: false, media: B.media || [], revs: B.revisions || [] };
  var undo = [], redo = [], lastSnap = JSON.stringify(S.sections), snapTimer = null, pvTimer = null, pvScroll = 0;
  var panel = $('#panel'), frame = $('#pv'), form = $('#pvForm');
  form.action = B.urls.preview; form.elements._csrf.value = B.csrf;

  // ------------------------------------------------------------ helpers
  function typeOf(s) { return B.types[s.type] || { label: s.type, fields: [], icon: 'box' }; }
  function sumOf(s) { var d = s.data || {}; return d.title || d.label || (d.items && d.items[0] && (d.items[0].label || d.items[0].name || d.items[0].title)) || ''; }
  function getPath(obj, path) { return path.split('.').reduce(function (o, k) { return o == null ? undefined : o[k]; }, obj); }
  function setPath(obj, path, v) { var ks = path.split('.'), o = obj; for (var i = 0; i < ks.length - 1; i++) { if (o[ks[i]] == null) o[ks[i]] = /^\d+$/.test(ks[i + 1]) ? [] : {}; o = o[ks[i]]; } o[ks[ks.length - 1]] = v; }
  function toast(msg, bad) { var t = $('#toast'); t.textContent = msg; t.className = 'bd-toast' + (bad ? ' bad' : ''); t.hidden = false; clearTimeout(t._t); t._t = setTimeout(function () { t.hidden = true; }, 3200); }
  function setDirty(v) { S.dirty = v; status(); }
  function status() {
    var p = $('#pStatus');
    p.textContent = S.dirty ? 'Unsaved changes' : (B.hasDraft ? 'Draft saved' : (S.page.status === 'published' ? 'Published' : 'Draft'));
    p.className = 'bd-pill ' + (S.dirty ? 'warn' : (S.page.status === 'published' && !B.hasDraft ? 'ok' : ''));
    $('#undo').disabled = !undo.length; $('#redo').disabled = !redo.length;
  }

  // ------------------------------------------------------------ history
  function snapshot() {
    var now = JSON.stringify(S.sections);
    if (now === lastSnap) return;
    undo.push(lastSnap); if (undo.length > 80) undo.shift();
    redo = []; lastSnap = now; status();
  }
  function changed(immediate) {
    setDirty(true);
    clearTimeout(snapTimer); if (immediate) snapshot(); else snapTimer = setTimeout(snapshot, 700);
    schedulePreview(immediate ? 50 : 450);
  }
  function restoreSnap(json) { S.sections = JSON.parse(json); lastSnap = json; if (S.sel != null && S.sel >= S.sections.length) S.sel = null; if (S.sel == null && S.view === 'edit') S.view = 'list'; setDirty(true); renderPanel(); schedulePreview(30); }
  $('#undo').onclick = function () { clearTimeout(snapTimer); snapshot(); if (!undo.length) return; redo.push(lastSnap); restoreSnap(undo.pop()); };
  $('#redo').onclick = function () { if (!redo.length) return; undo.push(lastSnap); restoreSnap(redo.pop()); };

  // ------------------------------------------------------------ preview
  function schedulePreview(ms) { clearTimeout(pvTimer); pvTimer = setTimeout(preview, ms); }
  function preview() {
    try { pvScroll = frame.contentWindow ? frame.contentWindow.scrollY : 0; } catch (e) { pvScroll = 0; }
    form.elements.sections.value = JSON.stringify(S.sections);
    $('#loading').classList.add('on');
    form.submit();
  }
  frame.addEventListener('load', function () {
    $('#loading').classList.remove('on');
    var doc; try { doc = frame.contentDocument; } catch (e) { return; }
    if (!doc || !doc.body) return;
    try { frame.contentWindow.scrollTo(0, pvScroll); } catch (e) {}
    doc.addEventListener('click', function (e) {
      var a = e.target.closest('a,button,summary'); if (a && a.tagName !== 'SUMMARY') e.preventDefault();
      var sec = e.target.closest('[data-sb-index]');
      if (sec) { e.preventDefault(); select(+sec.getAttribute('data-sb-index'), false); }
    }, true);
    doc.addEventListener('submit', function (e) { e.preventDefault(); }, true);
    markSelected(false);
  });
  function markSelected(scroll) {
    var doc; try { doc = frame.contentDocument; } catch (e) { return; }
    if (!doc) return;
    $$('.sb-selected', doc).forEach(function (el) { el.classList.remove('sb-selected'); });
    if (S.sel == null) return;
    var el = doc.querySelector('[data-sb-index="' + S.sel + '"]');
    if (el) { el.classList.add('sb-selected'); if (scroll) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
  }
  $$('[data-dev]').forEach(function (b) {
    b.onclick = function () { $$('[data-dev]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); $('#frameWrap').className = 'bd-frame dev-' + b.getAttribute('data-dev'); };
  });

  // ------------------------------------------------------------ panel views
  function select(i, scroll) { if (i !== S.sel) S.tab = 'content'; S.sel = i; S.view = 'edit'; renderPanel(); markSelected(scroll !== false); document.body.classList.remove('m-preview'); }
  function renderPanel() {
    if (S.view === 'edit' && S.sections[S.sel]) return renderEdit();
    if (S.view === 'add') return renderAdd();
    if (S.view === 'settings') return renderSettings();
    if (S.view === 'history') return renderHistory();
    S.view = 'list'; renderList();
  }
  function head(title, back) {
    return '<div class="pn-head">' + (back ? '<button type="button" class="ib" data-back aria-label="Back">←</button>' : '') + '<h2>' + esc(title) + '</h2></div>';
  }
  function bindBack() { var b = $('[data-back]', panel); if (b) b.onclick = function () { S.view = 'list'; S.sel = null; renderPanel(); markSelected(false); }; }

  function renderList() {
    var h = head('Sections', false) + '<p class="pn-hint">Click a section to edit it, drag to reorder, or click it in the preview.</p><ol class="sl" id="sl">';
    S.sections.forEach(function (s, i) {
      var t = typeOf(s);
      h += '<li class="sl-item' + (s.hidden ? ' is-hidden' : '') + '" draggable="true" data-i="' + i + '">' +
        '<span class="sl-drag" title="Drag to move" aria-hidden="true">⋮⋮</span><span class="sl-ic">' + (ICONS[t.icon] || '') + '</span>' +
        '<button type="button" class="sl-main" data-edit="' + i + '"><strong>' + esc(t.label) + '</strong><small>' + esc(sumOf(s)) + '</small></button>' +
        '<span class="sl-tools">' +
        '<button type="button" class="ib" data-up="' + i + '" title="Move up" aria-label="Move up"' + (i ? '' : ' disabled') + '>↑</button>' +
        '<button type="button" class="ib" data-down="' + i + '" title="Move down" aria-label="Move down"' + (i < S.sections.length - 1 ? '' : ' disabled') + '>↓</button>' +
        '<button type="button" class="ib" data-hide="' + i + '" title="' + (s.hidden ? 'Show' : 'Hide') + '" aria-label="' + (s.hidden ? 'Show section' : 'Hide section') + '">' + (s.hidden ? '◌' : '◉') + '</button>' +
        '<button type="button" class="ib" data-dup="' + i + '" title="Duplicate" aria-label="Duplicate">⧉</button>' +
        '<button type="button" class="ib danger" data-del="' + i + '" title="Delete" aria-label="Delete">×</button></span></li>';
    });
    h += '</ol><button type="button" class="bb primary block" id="addBtn">+ Add section</button>';
    panel.innerHTML = h;
    $('#addBtn').onclick = function () { S.view = 'add'; renderPanel(); };
    $$('[data-edit]', panel).forEach(function (b) { b.onclick = function () { select(+b.getAttribute('data-edit')); }; });
    $$('[data-up]', panel).forEach(function (b) { b.onclick = function () { move(+b.getAttribute('data-up'), -1); }; });
    $$('[data-down]', panel).forEach(function (b) { b.onclick = function () { move(+b.getAttribute('data-down'), 1); }; });
    $$('[data-hide]', panel).forEach(function (b) { b.onclick = function () { var s = S.sections[+b.getAttribute('data-hide')]; s.hidden = !s.hidden; changed(true); renderPanel(); }; });
    $$('[data-dup]', panel).forEach(function (b) { b.onclick = function () { var i = +b.getAttribute('data-dup'), c = clone(S.sections[i]); c.id = uid(); if (c.data && c.data.anchor) c.data.anchor = ''; S.sections.splice(i + 1, 0, c); changed(true); renderPanel(); }; });
    $$('[data-del]', panel).forEach(function (b) { b.onclick = function () { var i = +b.getAttribute('data-del'); if (!confirm('Delete the "' + typeOf(S.sections[i]).label + '" section? You can undo this.')) return; S.sections.splice(i, 1); changed(true); renderPanel(); }; });
    // Drag & drop
    var dragI = null;
    $$('.sl-item', panel).forEach(function (li) {
      li.addEventListener('dragstart', function (e) { dragI = +li.getAttribute('data-i'); li.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', String(dragI)); } catch (x) {} });
      li.addEventListener('dragend', function () { li.classList.remove('dragging'); $$('.drop-before,.drop-after', panel).forEach(function (x) { x.classList.remove('drop-before', 'drop-after'); }); });
      li.addEventListener('dragover', function (e) { e.preventDefault(); var r = li.getBoundingClientRect(), after = e.clientY > r.top + r.height / 2; li.classList.toggle('drop-after', after); li.classList.toggle('drop-before', !after); });
      li.addEventListener('dragleave', function () { li.classList.remove('drop-before', 'drop-after'); });
      li.addEventListener('drop', function (e) {
        e.preventDefault(); if (dragI == null) return;
        var to = +li.getAttribute('data-i'); if (li.classList.contains('drop-after')) to++;
        var item = S.sections.splice(dragI, 1)[0]; if (dragI < to) to--; S.sections.splice(to, 0, item); dragI = null; changed(true); renderPanel();
      });
    });
  }
  function move(i, d) { var j = i + d; if (j < 0 || j >= S.sections.length) return; var t = S.sections[i]; S.sections[i] = S.sections[j]; S.sections[j] = t; changed(true); renderPanel(); }

  function renderAdd() {
    var h = head('Add a section', true) + '<div class="tl">';
    Object.keys(B.types).forEach(function (k) { var t = B.types[k]; h += '<button type="button" class="tl-item" data-type="' + esc(k) + '"><span class="sl-ic">' + (ICONS[t.icon] || '') + '</span><strong>' + esc(t.label) + '</strong><small>' + esc(t.desc) + '</small></button>'; });
    panel.innerHTML = h + '</div>'; bindBack();
    $$('[data-type]', panel).forEach(function (b) {
      b.onclick = function () {
        var k = b.getAttribute('data-type'), s = { id: uid(), type: k, hidden: false, data: clone(B.types[k].defaults) };
        var at = S.sel != null ? S.sel + 1 : S.sections.length;
        S.sections.splice(at, 0, s); changed(true); select(at, true);
      };
    });
  }

  // ------------------------------------------------------------ field editor
  function control(f, path, val) {
    var id = 'f_' + path.replace(/\./g, '_'), lab = '<label for="' + id + '">' + esc(f.l) + '</label>';
    var v = val == null ? '' : val;
    switch (f.t) {
      case 'text': return '<div class="fd">' + lab + '<input id="' + id + '" data-path="' + path + '" value="' + esc(v) + '"></div>';
      case 'url': return '<div class="fd">' + lab + '<input id="' + id + '" data-path="' + path + '" value="' + esc(v) + '" list="bdLinks" placeholder="/pricing, #plans or https://…"></div>';
      case 'textarea': case 'list': return '<div class="fd">' + lab + '<textarea id="' + id + '" rows="3" data-path="' + path + '">' + esc(v) + '</textarea></div>';
      case 'md': return '<div class="fd">' + lab + '<textarea id="' + id + '" rows="7" data-path="' + path + '">' + esc(v) + '</textarea><small>## Heading · - list · **bold** · [text](https://…)</small></div>';
      case 'code': return '<div class="fd">' + lab + '<textarea id="' + id + '" rows="10" class="mono" spellcheck="false" data-path="' + path + '">' + esc(v) + '</textarea></div>';
      case 'number': return '<div class="fd">' + lab + '<input id="' + id + '" type="number" data-num data-path="' + path + '" value="' + esc(v) + '"' + (f.min != null ? ' min="' + f.min + '"' : '') + (f.max != null ? ' max="' + f.max + '"' : '') + '></div>';
      case 'toggle': return '<div class="fd fd-tg"><label class="tg"><input type="checkbox" data-bool data-path="' + path + '"' + (v ? ' checked' : '') + '><span></span>' + esc(f.l) + '</label></div>';
      case 'color': return '<div class="fd">' + lab + '<div class="clr"><input type="color" data-path="' + path + '" value="' + esc(v || '#000000') + '"' + (v ? '' : ' data-empty') + '><input id="' + id + '" data-path="' + path + '" value="' + esc(v) + '" placeholder="Default" maxlength="7"><button type="button" class="ib" data-clear="' + path + '" aria-label="Clear color">×</button></div></div>';
      case 'select': var o = ''; Object.keys(f.o).forEach(function (k) { o += '<option value="' + esc(k) + '"' + (String(v) === k ? ' selected' : '') + '>' + esc(f.o[k]) + '</option>'; }); return '<div class="fd">' + lab + '<select id="' + id + '" data-path="' + path + '">' + o + '</select></div>';
      case 'icon': var io = ''; B.icons.forEach(function (k) { io += '<option value="' + k + '"' + (v === k ? ' selected' : '') + '>' + k + '</option>'; }); return '<div class="fd">' + lab + '<div class="icn"><span class="icn-pv">' + (ICONS[v] || '') + '</span><select id="' + id + '" data-path="' + path + '" data-icon>' + io + '</select></div></div>';
      case 'image': return '<div class="fd">' + lab + '<div class="img-f">' + (v ? '<img src="' + esc(/^https?:/.test(v) ? v : B.urls.base + v) + '" alt="">' : '<span class="img-empty">No image</span>') + '<div><button type="button" class="bb" data-pick="' + path + '">' + (v ? 'Change' : 'Choose image') + '</button>' + (v ? ' <button type="button" class="bb" data-clear="' + path + '">Remove</button>' : '') + '</div></div><input id="' + id + '" data-path="' + path + '" value="' + esc(v) + '" placeholder="uploads/… or https://…" class="small"></div>';
      case 'repeater':
        var items = Array.isArray(v) ? v : [], h = '<div class="fd rep"><div class="rep-head"><span>' + esc(f.l) + ' <small>(' + items.length + ')</small></span><button type="button" class="bb" data-add="' + path + '">+ Add</button></div>';
        items.forEach(function (it, i) {
          var first = f.f[0], title = (it && (it[first.k] || it.title || it.label || it.name || it.q)) || ('Item ' + (i + 1));
          h += '<details class="rep-item"' + (items.length <= 2 ? ' open' : '') + '><summary><span>' + esc(title) + '</span><span class="rep-tools">' +
            '<button type="button" class="ib" data-rup="' + path + '|' + i + '" aria-label="Move up"' + (i ? '' : ' disabled') + '>↑</button>' +
            '<button type="button" class="ib" data-rdown="' + path + '|' + i + '" aria-label="Move down"' + (i < items.length - 1 ? '' : ' disabled') + '>↓</button>' +
            '<button type="button" class="ib" data-rdup="' + path + '|' + i + '" aria-label="Duplicate">⧉</button>' +
            '<button type="button" class="ib danger" data-rdel="' + path + '|' + i + '" aria-label="Delete">×</button></span></summary><div class="rep-body">';
          f.f.forEach(function (sf) { h += control(sf, path + '.' + i + '.' + sf.k, it ? it[sf.k] : ''); });
          h += '</div></details>';
        });
        return h + '</div>';
    }
    return '';
  }

  function renderEdit() {
    var s = S.sections[S.sel], t = typeOf(s), fields = S.tab === 'style' ? B.style : t.fields, h = head(t.label, true);
    h += '<div class="pn-tabs" role="tablist"><button type="button" role="tab" data-tab="content" aria-selected="' + (S.tab === 'content') + '">Content</button><button type="button" role="tab" data-tab="style" aria-selected="' + (S.tab === 'style') + '">Style & layout</button></div>';
    if (s.hidden) h += '<p class="pn-hint warn">This section is hidden on the live site. <button type="button" class="linkbtn" id="unhide">Show it</button></p>';
    if (t.desc) h += '<p class="pn-hint">' + esc(t.desc) + (s.type === 'plans' ? ' Edit prices in Admin → Plans & Prices.' : '') + '</p>';
    h += '<div class="fields">';
    fields.forEach(function (f) { h += control(f, f.k, s.data[f.k]); });
    h += '</div><p class="pn-hint">Text can use {site}, {min_price}, {year}, {stat_channels} and {stat_vod}.</p>';
    panel.innerHTML = h; bindBack(); bindFields(s);
    $$('[data-tab]', panel).forEach(function (b) { b.onclick = function () { S.tab = b.getAttribute('data-tab'); renderPanel(); }; });
    var un = $('#unhide'); if (un) un.onclick = function () { s.hidden = false; changed(true); renderPanel(); };
  }
  function bindFields(s) {
    $$('[data-path]', panel).forEach(function (el) {
      var ev = (el.tagName === 'SELECT' || el.type === 'checkbox' || el.type === 'color') ? 'change' : 'input';
      el.addEventListener(ev, function () {
        var path = el.getAttribute('data-path'), v = el.hasAttribute('data-bool') ? el.checked : el.hasAttribute('data-num') ? (el.value === '' ? 0 : +el.value) : el.value;
        setPath(s.data, path, v);
        if (el.type === 'color') { var tx = el.parentNode.querySelector('input:not([type=color])'); if (tx) tx.value = v; }
        if (el.hasAttribute('data-icon')) el.parentNode.querySelector('.icn-pv').innerHTML = ICONS[v] || '';
        changed(false);
        if (el.closest('.rep-item') && el === el.closest('.rep-body').querySelector('[data-path]')) el.closest('.rep-item').querySelector('summary span').textContent = v || 'Item';
      });
    });
    $$('[data-clear]', panel).forEach(function (b) { b.onclick = function () { setPath(s.data, b.getAttribute('data-clear'), ''); changed(true); renderPanel(); }; });
    $$('[data-pick]', panel).forEach(function (b) { b.onclick = function () { pickMedia(function (p) { setPath(s.data, b.getAttribute('data-pick'), p); changed(true); renderPanel(); }); }; });
    $$('[data-add]', panel).forEach(function (b) {
      b.onclick = function () {
        var path = b.getAttribute('data-add'), f = fieldAt(s, path), arr = getPath(s.data, path) || [], it = {};
        f.f.forEach(function (sf) { it[sf.k] = sf.t === 'toggle' ? false : sf.t === 'number' ? (sf.max === 5 ? 5 : (sf.min || 0)) : sf.t === 'icon' ? 'star' : ''; });
        arr.push(it); setPath(s.data, path, arr); changed(true); renderPanel();
        var last = $$('.rep-item', panel).pop(); if (last) { last.open = true; last.scrollIntoView({ block: 'nearest' }); }
      };
    });
    var rep = function (attr, fn) { $$('[' + attr + ']', panel).forEach(function (b) { b.onclick = function (e) { e.preventDefault(); var p = b.getAttribute(attr).split('|'), arr = getPath(s.data, p[0]) || [], i = +p[1]; fn(arr, i); setPath(s.data, p[0], arr); changed(true); renderPanel(); }; }); };
    rep('data-rup', function (a, i) { if (i > 0) { var t = a[i]; a[i] = a[i - 1]; a[i - 1] = t; } });
    rep('data-rdown', function (a, i) { if (i < a.length - 1) { var t = a[i]; a[i] = a[i + 1]; a[i + 1] = t; } });
    rep('data-rdup', function (a, i) { a.splice(i + 1, 0, clone(a[i])); });
    rep('data-rdel', function (a, i) { a.splice(i, 1); });
  }
  function fieldAt(s, path) { var all = typeOf(s).fields.concat(B.style), k = path.split('.')[0]; for (var i = 0; i < all.length; i++) if (all[i].k === k) return all[i]; return null; }

  // ------------------------------------------------------------ page settings & history
  function renderSettings() {
    var p = S.page, h = head('Page settings', true) + '<div class="fields">';
    h += '<div class="fd"><label for="ps_title">Page name</label><input id="ps_title" data-p="title" value="' + esc(p.title) + '"></div>';
    if (!p.is_home) h += '<div class="fd"><label for="ps_slug">Web address</label><div class="slug"><span>' + esc(B.urls.base) + '</span><input id="ps_slug" data-p="slug" value="' + esc(p.slug) + '"></div></div>';
    else h += '<p class="pn-hint">This is your home page. Its Google title and description are in Settings → SEO, and are used when the fields below are empty.</p>';
    h += '<div class="fd"><label for="ps_st">Google title <small data-cnt="ps_st" data-max="60"></small></label><input id="ps_st" data-p="seo_title" value="' + esc(p.seo_title) + '" placeholder="' + esc(p.title) + '"></div>';
    h += '<div class="fd"><label for="ps_sd">Google description <small data-cnt="ps_sd" data-max="160"></small></label><textarea id="ps_sd" rows="3" data-p="seo_description">' + esc(p.seo_description) + '</textarea></div>';
    h += '<div class="serp"><span class="serp-u">' + esc(B.urls.base + (p.is_home ? '' : p.slug)) + '</span><strong>' + esc(p.seo_title || p.title) + '</strong><p>' + esc(p.seo_description || 'Add a description to control how this page looks on Google.') + '</p></div>';
    h += '<div class="fd"><label>Social share image</label><div class="img-f">' + (p.og_image ? '<img src="' + esc(/^https?:/.test(p.og_image) ? p.og_image : B.urls.base + p.og_image) + '" alt="">' : '<span class="img-empty">Default</span>') + '<div><button type="button" class="bb" id="ogPick">Choose</button>' + (p.og_image ? ' <button type="button" class="bb" id="ogClear">Remove</button>' : '') + '</div></div></div>';
    if (!p.is_home) h += '<div class="fd fd-tg"><label class="tg"><input type="checkbox" data-p="noindex"' + (p.noindex ? ' checked' : '') + '><span></span>Hide this page from Google (noindex)</label></div>';
    panel.innerHTML = h + '</div>'; bindBack();
    $$('[data-p]', panel).forEach(function (el) {
      el.addEventListener(el.type === 'checkbox' ? 'change' : 'input', function () { S.page[el.getAttribute('data-p')] = el.type === 'checkbox' ? el.checked : el.value; if (el.getAttribute('data-p') === 'title') $('#pTitle').value = el.value; setDirty(true); counters(); var sp = $('.serp', panel); if (sp) { sp.querySelector('strong').textContent = S.page.seo_title || S.page.title; sp.querySelector('p').textContent = S.page.seo_description || ''; } });
    });
    $('#ogPick').onclick = function () { pickMedia(function (x) { S.page.og_image = x; setDirty(true); renderPanel(); }); };
    var oc = $('#ogClear'); if (oc) oc.onclick = function () { S.page.og_image = ''; setDirty(true); renderPanel(); };
    counters();
  }
  function counters() { $$('[data-cnt]', panel).forEach(function (c) { var el = document.getElementById(c.getAttribute('data-cnt')), m = +c.getAttribute('data-max'); c.textContent = el.value.length + ' / ' + m; c.style.color = el.value.length > m ? '#dc2626' : ''; }); }

  function renderHistory() {
    var h = head('History', true) + '<p class="pn-hint">A copy is kept every time you publish (last 30). Restoring loads it into the editor; publish to make it live.</p><ul class="hist">';
    if (!S.revs.length) h += '<li class="pn-hint">No earlier versions yet.</li>';
    S.revs.forEach(function (r) { h += '<li><span><strong>' + esc(r.created_at) + ' UTC</strong><small>' + esc(r.note) + '</small></span><button type="button" class="bb" data-rev="' + r.id + '">Restore</button></li>'; });
    panel.innerHTML = h + '</ul>'; bindBack();
    $$('[data-rev]', panel).forEach(function (b) {
      b.onclick = function () {
        var fd = new FormData(); fd.append('rev', b.getAttribute('data-rev')); fd.append('_csrf', B.csrf);
        fetch(B.urls.restore, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
          if (j.error) return toast(j.error, true);
          clearTimeout(snapTimer); snapshot(); S.sections = j.sections; changed(true); S.view = 'list'; renderPanel(); toast('Version restored. Publish to make it live.');
        }).catch(function () { toast('Could not restore. Check your connection.', true); });
      };
    });
  }
  $('#btnSettings').onclick = function () { S.view = 'settings'; S.sel = null; renderPanel(); markSelected(false); };
  $('#btnHistory').onclick = function () { S.view = 'history'; S.sel = null; renderPanel(); markSelected(false); };
  $('#pTitle').value = S.page.title;
  $('#pTitle').addEventListener('input', function () { S.page.title = this.value; setDirty(true); });
  $('#btnView').href = B.urls.view;

  // ------------------------------------------------------------ save
  function save(publish) {
    clearTimeout(snapTimer); snapshot();
    var btn = publish ? $('#publish') : $('#saveDraft'); btn.disabled = true;
    fetch(B.urls.save, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': B.csrf, Accept: 'application/json' }, body: JSON.stringify({ sections: S.sections, page: S.page, publish: !!publish }) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        btn.disabled = false;
        if (!res.ok || res.j.error) return toast(res.j.error || 'Could not save.', true);
        S.page.status = res.j.status; S.page.slug = res.j.slug; B.hasDraft = !res.j.published; S.revs = res.j.revisions || S.revs; B.urls.view = res.j.view; $('#btnView').href = res.j.view;
        setDirty(false); toast(publish ? 'Published! Your changes are live.' : 'Draft saved. Visitors still see the published version.');
      })
      .catch(function () { btn.disabled = false; toast('Could not save. Check your connection and try again.', true); });
  }
  $('#saveDraft').onclick = function () { save(false); };
  $('#publish').onclick = function () { save(true); };
  document.addEventListener('keydown', function (e) {
    var mod = e.ctrlKey || e.metaKey; if (!mod) return;
    var k = e.key.toLowerCase();
    if (k === 's') { e.preventDefault(); save(false); }
    else if (k === 'z' && !/^(INPUT|TEXTAREA)$/.test(document.activeElement.tagName)) { e.preventDefault(); (e.shiftKey ? $('#redo') : $('#undo')).click(); }
    else if (k === 'y' && !/^(INPUT|TEXTAREA)$/.test(document.activeElement.tagName)) { e.preventDefault(); $('#redo').click(); }
  });
  window.addEventListener('beforeunload', function (e) { if (S.dirty) { e.preventDefault(); e.returnValue = ''; } });
  $('#mSwitch').onclick = function () { var on = document.body.classList.toggle('m-preview'); this.textContent = on ? 'Back to editor' : 'Show preview'; };

  // ------------------------------------------------------------ media picker
  var mm = $('#mediaModal'), mmCb = null;
  function mmRender() {
    var g = $('#mmGrid');
    g.innerHTML = S.media.length ? S.media.map(function (m) { return '<button type="button" class="mm-item" data-path="' + esc(m.path) + '"><img src="' + esc(m.url) + '" alt="" loading="lazy"><span>' + esc(m.name) + '</span></button>'; }).join('') : '<p class="pn-hint">No images yet. Upload one above.</p>';
    $$('.mm-item', g).forEach(function (b) { b.onclick = function () { var p = b.getAttribute('data-path'); closeMedia(); if (mmCb) mmCb(p); }; });
  }
  function pickMedia(cb) { mmCb = cb; mmRender(); $('#mmMsg').hidden = true; mm.hidden = false; setTimeout(function () { $('#mmUrl').focus(); }, 30); }
  function closeMedia() { mm.hidden = true; }
  $('[data-close]', mm).onclick = closeMedia;
  mm.addEventListener('click', function (e) { if (e.target === mm) closeMedia(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !mm.hidden) closeMedia(); });
  $('#mmUrlForm').onsubmit = function (e) {
    e.preventDefault(); var v = $('#mmUrl').value.trim();
    if (!/^(https:\/\/\S+|(assets|uploads)\/[\w\-\/.]+\.(jpe?g|png|webp|gif|svg))$/i.test(v)) { var m = $('#mmMsg'); m.textContent = 'Use an https:// image address or a path like uploads/2026/01/photo.jpg'; m.hidden = false; return; }
    closeMedia(); if (mmCb) mmCb(v);
  };
  $('#mmFile').onchange = function () {
    var files = this.files; if (!files.length) return;
    var fd = new FormData(); for (var i = 0; i < files.length; i++) fd.append('file[]', files[i]);
    var msg = $('#mmMsg'); msg.textContent = 'Uploading…'; msg.hidden = false;
    fetch(B.urls.upload, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': B.csrf, Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j.items) { S.media = j.items.concat(S.media); mmRender(); } msg.textContent = j.error ? j.error : 'Uploaded. Click an image to use it.'; })
      .catch(function () { msg.textContent = 'Upload failed. Check the file and try again.'; });
    this.value = '';
  };

  // ------------------------------------------------------------ boot
  var dl = document.createElement('datalist'); dl.id = 'bdLinks';
  ['/', '/pricing', '/register', '/login', '/devices', '/features', '/faq', '/blog', '/contact', '/about', '#plans', '#faq'].forEach(function (u) { var o = document.createElement('option'); o.value = u; dl.appendChild(o); });
  document.body.appendChild(dl);
  status(); renderPanel(); preview();
})();
