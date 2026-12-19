/*
 * SMART ORDER PORTAL PRO — interactions côté client :
 * estimation en direct, quantités, galerie, favoris, zones de dépôt de fichiers (contrôles,
 * aperçus), envoi de la commande avec barre de progression, onglets, mode de livraison.
 * Aucune dépendance ; tout fonctionne aussi sans JavaScript (formulaires classiques).
 */
(function () {
  'use strict';
  var I18N = window.OP_I18N || {};
  var EXT = ['pdf', 'ai', 'eps', 'svg', 'psd', 'tif', 'tiff', 'png', 'jpg', 'jpeg', 'zip'];

  function csrf(form) {
    var i = form && form.querySelector('input[name="_csrf"], input[name="csrf_token"], input[name="_token"]');
    if (i) return i.value;
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.content : '';
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function debounce(fn, ms) { var t; return function () { clearTimeout(t); t = setTimeout(fn, ms); }; }
  function sizeMb(b) { return (b / 1048576).toFixed(1).replace('.', ',') + ' Mo'; }

  // ---------------------------------------------------------------- estimation en direct
  var cfg = document.getElementById('op-config');
  if (cfg && cfg.dataset.estimate) {
    var ttc = document.getElementById('op-ttc'), unit = document.getElementById('op-unit'),
      lines = document.getElementById('op-lines'), errs = document.getElementById('op-errors'), seq = 0;
    var run = function () {
      var my = ++seq, fd = new FormData(cfg);
      fetch(cfg.dataset.estimate, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf(cfg) } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (my !== seq) return;
          if (!d.success) { errs.textContent = d.message || I18N.error || ''; return; }
          errs.innerHTML = (d.errors || []).map(function (e) { return '<div><i class="bi bi-exclamation-circle"></i> ' + esc(e) + '</div>'; }).join('');
          if (d.quote_only) { ttc.textContent = I18N.quote || '—'; unit.textContent = ''; }
          else { ttc.textContent = d.ttc; unit.textContent = d.unit ? d.unit + ' ' + (I18N.unit || '') : ''; }
          var h = '';
          if (!d.quote_only) {
            h += '<dt>' + esc(I18N.base) + (d.area ? ' · ' + esc(d.area) : '') + '</dt><dd>' + esc(d.base) + '</dd>';
            (d.options || []).forEach(function (o) { h += '<dt>' + esc(o.label) + ' : ' + esc(o.value) + '</dt><dd>' + (o.effect ? esc(o.effect) : '—') + '</dd>'; });
            h += '<dt>' + esc(I18N.ht) + '</dt><dd>' + esc(d.ht) + '</dd><dt>' + esc(I18N.tax) + '</dt><dd>' + esc(d.tax) + '</dd>';
          } else {
            (d.options || []).forEach(function (o) { h += '<dt>' + esc(o.label) + '</dt><dd>' + esc(o.value) + '</dd>'; });
          }
          if (d.days) h += '<dt><i class="bi bi-clock"></i></dt><dd>' + esc(d.days) + ' ' + esc(I18N.days) + '</dd>';
          lines.innerHTML = h;
        })
        .catch(function () { if (my === seq) errs.textContent = I18N.error || ''; });
    };
    var later = debounce(run, 250);
    cfg.addEventListener('input', later);
    cfg.addEventListener('change', later);
    run();
  }

  // ---------------------------------------------------------------- quantités
  document.querySelectorAll('[data-step]').forEach(function (b) {
    b.addEventListener('click', function () {
      var input = b.parentElement.querySelector('input');
      var step = parseInt(b.dataset.step, 10) || 1, min = parseInt(input.min, 10) || 1;
      input.value = Math.max(min, (parseInt(input.value, 10) || min) + step);
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
  });

  // ---------------------------------------------------------------- galerie
  var main = document.querySelector('#op-main-img img');
  document.querySelectorAll('.op-thumbs img').forEach(function (img) {
    img.addEventListener('click', function () {
      if (main) main.src = img.dataset.full;
      document.querySelectorAll('.op-thumbs img').forEach(function (x) { x.classList.toggle('on', x === img); });
    });
  });

  // ---------------------------------------------------------------- favoris (AJAX)
  var fav = document.getElementById('op-fav');
  if (fav) {
    fav.addEventListener('submit', function (ev) {
      ev.preventDefault();
      fetch(fav.action, { method: 'POST', body: new FormData(fav), credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          var btn = document.querySelector('button[form="op-fav"]');
          if (!btn || !d.success) return;
          btn.setAttribute('aria-pressed', d.on ? 'true' : 'false');
          btn.querySelector('i').className = 'bi ' + (d.on ? 'bi-heart-fill' : 'bi-heart');
        });
    });
  }

  // ---------------------------------------------------------------- zones de dépôt
  function checkFile(f, maxMb) {
    var ext = (f.name.split('.').pop() || '').toLowerCase();
    if (EXT.indexOf(ext) < 0) return I18N.bad_type || 'Type';
    if (maxMb && f.size > maxMb * 1048576) return I18N.too_big || 'Size';
    return '';
  }
  function initDrop(zone, maxMb) {
    var input = zone.querySelector('input[type=file]'), list = zone.querySelector('.op-flist');
    if (!input) return;
    var dt = typeof DataTransfer === 'function' ? new DataTransfer() : null;
    var render = function () {
      if (!list) return;
      list.innerHTML = '';
      Array.prototype.forEach.call(input.files, function (f, i) {
        var err = checkFile(f, maxMb), li = document.createElement('li');
        li.className = err ? 'text-danger' : '';
        var thumb = /^image\/(png|jpeg)$/.test(f.type) && f.size < 15 * 1048576 ? '<img alt="" src="' + URL.createObjectURL(f) + '">' : '<i class="bi bi-file-earmark"></i>';
        li.innerHTML = thumb + '<span class="text-truncate">' + esc(f.name) + '</span><small>' + sizeMb(f.size) + (err ? ' · ' + esc(err) : '') + '</small>'
          + (dt ? '<button type="button" class="btn btn-sm btn-link p-0" aria-label="' + esc(I18N.remove) + '"><i class="bi bi-x-lg"></i></button>' : '');
        var rm = li.querySelector('button');
        if (rm) rm.addEventListener('click', function (e) {
          e.stopPropagation();
          var n = new DataTransfer();
          Array.prototype.forEach.call(input.files, function (x, j) { if (j !== i) n.items.add(x); });
          dt = n; input.files = n.files; render();
        });
        list.appendChild(li);
      });
      zone.classList.toggle('has-files', input.files.length > 0);
    };
    var add = function (files) {
      if (!dt) { input.files = files; render(); return; }
      Array.prototype.forEach.call(input.files, function (x) { if (!Array.prototype.some.call(dt.files, function (y) { return y === x; })) dt.items.add(x); });
      Array.prototype.forEach.call(files, function (f) { dt.items.add(f); });
      input.files = dt.files; render();
    };
    zone.addEventListener('click', function (e) { if (e.target === zone || e.target.closest('i.bi-cloud-arrow-up, .fw-semibold, .op-muted')) input.click(); });
    input.addEventListener('click', function (e) { e.stopPropagation(); });
    input.addEventListener('change', function () {
      if (dt) { var fresh = Array.prototype.slice.call(input.files); dt = new DataTransfer(); fresh.forEach(function (f) { dt.items.add(f); }); input.files = dt.files; }
      render();
    });
    ['dragenter', 'dragover'].forEach(function (t) { zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (t) { zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.remove('over'); }); });
    zone.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files.length) add(e.dataTransfer.files); });
  }

  // ---------------------------------------------------------------- envoi avec progression
  function ajaxForm(form, opts) {
    var maxMb = parseInt(form.dataset.max, 10) || 0;
    form.querySelectorAll('[data-drop]').forEach(function (z) { initDrop(z, maxMb); });
    var bar = opts.bar || form.querySelector('.op-progress'), err = opts.error || form.querySelector('[data-error]'), btn = opts.button || form.querySelector('button:not([type=button])');
    form.addEventListener('submit', function (ev) {
      if (!window.FormData || !window.XMLHttpRequest) return;
      var bad = '';
      form.querySelectorAll('input[type=file]').forEach(function (i) { Array.prototype.forEach.call(i.files, function (f) { bad = bad || (checkFile(f, maxMb) ? f.name + ' : ' + checkFile(f, maxMb) : ''); }); });
      if (bad) { ev.preventDefault(); if (err) err.textContent = bad; return; }
      if (opts.validate && !opts.validate()) { ev.preventDefault(); return; }
      ev.preventDefault();
      if (err) err.textContent = '';
      if (btn) { btn.disabled = true; btn.dataset.label = btn.dataset.label || btn.innerHTML; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + esc(I18N.sending || '…'); }
      if (bar) { bar.hidden = false; bar.firstElementChild.style.width = '0%'; }
      var xhr = new XMLHttpRequest();
      xhr.open('POST', form.action);
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.upload.onprogress = function (e) { if (bar && e.lengthComputable) bar.firstElementChild.style.width = Math.round(e.loaded / e.total * 100) + '%'; };
      var fail = function (msg) {
        if (err) err.textContent = msg || I18N.error || '';
        if (btn) { btn.disabled = false; btn.innerHTML = btn.dataset.label; }
        if (bar) bar.hidden = true;
      };
      xhr.onload = function () {
        var d = null;
        try { d = JSON.parse(xhr.responseText); } catch (e) { /* réponse HTML : redirection classique */ }
        if (d && d.success && d.redirect) { window.location.href = d.redirect; return; }
        if (d && !d.success) { fail(d.message); return; }
        if (xhr.status >= 200 && xhr.status < 400) { window.location.href = xhr.responseURL || window.location.href; return; }
        fail();
      };
      xhr.onerror = function () { fail(); };
      xhr.send(new FormData(form));
    });
  }

  var checkout = document.getElementById('op-checkout');
  if (checkout) {
    ajaxForm(checkout, { bar: document.getElementById('op-progress'), error: document.getElementById('op-submit-error'), button: document.getElementById('op-submit') });
    // Mode de livraison → bloc adresse
    var addr = document.getElementById('op-address'), sel = document.getElementById('op-addr-select'), fresh = document.getElementById('op-addr-new');
    var sync = function () {
      var m = checkout.querySelector('input[name="delivery_mode"]:checked');
      var on = m && m.value !== 'pickup';
      if (addr) addr.hidden = !on;
      if (fresh) {
        var showNew = on && (!sel || sel.value === '');
        fresh.hidden = !showNew;
        fresh.querySelectorAll('input').forEach(function (i) { if (i.name !== 'delivery_instructions') i.required = showNew; });
      }
    };
    checkout.querySelectorAll('input[name="delivery_mode"]').forEach(function (r) { r.addEventListener('change', sync); });
    if (sel) sel.addEventListener('change', sync);
    sync();
  }
  var upload = document.getElementById('op-upload');
  if (upload) ajaxForm(upload, {});

  // ---------------------------------------------------------------- onglets (?tab=)
  var tabs = document.querySelectorAll('.op-tabs [data-tab]');
  function show(name, push) {
    var found = false;
    document.querySelectorAll('.op-pane').forEach(function (p) { var on = p.dataset.pane === name; p.classList.toggle('active', on); found = found || on; });
    if (!found) return;
    tabs.forEach(function (t) { var on = t.dataset.tab === name; t.classList.toggle('active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
    if (push && window.history && history.replaceState) {
      var u = new URL(window.location.href); u.searchParams.set('tab', name); history.replaceState(null, '', u);
    }
  }
  document.querySelectorAll('[data-tab]').forEach(function (b) {
    b.addEventListener('click', function () {
      show(b.dataset.tab, true);
      if (!b.closest('.op-tabs')) { var bar = document.querySelector('.op-tabs'); if (bar) bar.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    });
  });
  // Messages : afficher le dernier
  document.querySelectorAll('.op-msgs').forEach(function (m) { m.scrollTop = m.scrollHeight; });

  // ---------------------------------------------------------------- anti double-clic
  document.querySelectorAll('[data-once]').forEach(function (b) {
    var f = b.form;
    if (f) f.addEventListener('submit', function () { setTimeout(function () { b.disabled = true; }, 0); });
  });
})();
