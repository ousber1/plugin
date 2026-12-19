/* Titles & meta editor: live Google/social preview, length meters and live SEO analysis. */
(function () {
  'use strict';
  var f = document.querySelector('[data-seo-editor]');
  if (!f) return;
  var $ = function (s) { return f.querySelector(s); };
  var title = f.elements.title, desc = f.elements.description, kw = f.elements.focus_kw;
  var site = f.dataset.site, tpl = f.dataset.tpl, sep = f.dataset.sep, home = f.dataset.home === '1';
  function fullTitle() {
    var t = title.value.trim();
    if (!t) return f.dataset.defaultTitle;
    return home ? t : tpl.replace('%title%', t).replace('%sep%', sep).replace('%site%', site).replace(/\s+/g, ' ').trim();
  }
  function meter(name, len, lo, hi, max) {
    var m = f.querySelector('[data-meter="' + name + '"] i'), c = f.querySelector('[data-len="' + name + '"]');
    if (m) { m.style.width = Math.min(100, len / max * 100) + '%'; m.style.background = len >= lo && len <= hi ? '#16a34a' : (len > hi ? '#dc2626' : '#f59e0b'); }
    if (c) c.textContent = len + ' / ' + hi + ' characters';
  }
  function hl(text) {
    var span = document.createDocumentFragment(), k = kw.value.trim().toLowerCase();
    if (!k) { span.appendChild(document.createTextNode(text)); return span; }
    var lower = text.toLowerCase(), i = 0, j;
    while ((j = lower.indexOf(k, i)) !== -1) { span.appendChild(document.createTextNode(text.slice(i, j))); var b = document.createElement('b'); b.textContent = text.slice(j, j + k.length); span.appendChild(b); i = j + k.length; }
    span.appendChild(document.createTextNode(text.slice(i)));
    return span;
  }
  function preview() {
    var t = fullTitle(), d = desc.value.trim() || f.dataset.defaultDesc;
    var st = $('[data-serp-title]'), sd = $('[data-serp-desc]');
    st.textContent = ''; st.appendChild(hl(t.length > 60 ? t.slice(0, 58) + '…' : t));
    sd.textContent = ''; sd.appendChild(hl(d.length > 160 ? d.slice(0, 157) + '…' : d));
    var so = $('[data-social-title]'), sdd = $('[data-social-desc]');
    if (so) so.textContent = t; if (sdd) sdd.textContent = d.length > 110 ? d.slice(0, 108) + '…' : d;
    meter('title', t.length, 30, 60, 75); meter('desc', d.length, 120, 160, 200);
  }
  f.querySelectorAll('[data-serp-mode]').forEach(function (b) {
    b.addEventListener('click', function () { f.querySelectorAll('[data-serp-mode]').forEach(function (x) { x.classList.toggle('on', x === b); }); $('[data-serp]').classList.toggle('mobile', b.dataset.serpMode === 'mobile'); });
  });
  var timer, seq = 0;
  function icon(st) { var s = document.createElement('span'); s.className = 'chk-i chk-' + st; s.textContent = { ok: '✓', warn: '!', bad: '✕', info: 'i' }[st] || '•'; return s; }
  function render(r) {
    var ringWrap = $('[data-score-ring]'), s = r.score, c = s >= 80 ? '#16a34a' : (s >= 50 ? '#f59e0b' : '#dc2626');
    var val = ringWrap.querySelector('.val'), num = ringWrap.querySelector('strong'), len = 2 * Math.PI * 42;
    if (val) { val.setAttribute('stroke', c); val.setAttribute('stroke-dasharray', (len * s / 100).toFixed(1) + ' ' + len.toFixed(1)); }
    if (num) { num.textContent = s; num.style.color = c; }
    ['words', 'kw_count', 'density'].forEach(function (k) { var e = $('[data-stat="' + k + '"]'); if (e) e.textContent = r.stats[k]; });
    var box = $('[data-groups]'); box.textContent = '';
    Object.keys(r.groups).forEach(function (g) {
      var checks = r.groups[g]; if (!checks.length) return;
      var bad = checks.filter(function (x) { return x[0] !== 'ok'; }).length;
      var d = document.createElement('details'); d.className = 'chk-group'; if (bad) d.open = true;
      var sm = document.createElement('summary'); sm.textContent = g + ' ';
      var p = document.createElement('span'); p.className = 'pill ' + (bad ? 'pill-warn' : 'pill-ok'); p.textContent = bad ? bad + ' to fix' : 'All good'; sm.appendChild(p); d.appendChild(sm);
      var ul = document.createElement('ul'); ul.className = 'chk-list';
      checks.forEach(function (x) { var li = document.createElement('li'); li.appendChild(icon(x[0])); var sp = document.createElement('span'); sp.textContent = x[1]; if (x[2]) { var sm2 = document.createElement('small'); sm2.className = 'muted d-block'; sm2.textContent = x[2]; sp.appendChild(sm2); } li.appendChild(sp); ul.appendChild(li); });
      d.appendChild(ul); box.appendChild(d);
    });
  }
  function analyze() {
    var my = ++seq, state = $('[data-analysis-state]');
    state.textContent = 'Checking…';
    var body = new FormData(); ['type', 'ref', 'title', 'description', 'focus_kw'].forEach(function (k) { body.append(k, f.elements[k].value); });
    fetch(f.dataset.analyze, { method: 'POST', body: body, headers: { 'X-CSRF-Token': f.elements._csrf.value, 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); }).then(function (r) { if (my !== seq) return; if (r.error) { state.textContent = r.error; return; } render(r); state.textContent = 'Live'; })
      .catch(function () { state.textContent = 'Could not check'; });
  }
  f.querySelectorAll('[data-seo-field]').forEach(function (el) { el.addEventListener('input', function () { preview(); clearTimeout(timer); timer = setTimeout(analyze, 700); }); });
  preview();
})();
