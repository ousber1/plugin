/* Shared front-end behaviour: nav, sidebar, popovers, copy, credential reveal, tabs, order polling. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var csrf = function () { var i = $('input[name="_csrf"]'); return i ? i.value : ''; };

  // Public mobile nav
  var nt = $('[data-nav-toggle]'), nav = $('[data-nav]');
  if (nt && nav) nt.addEventListener('click', function () { var o = nav.classList.toggle('open'); nt.setAttribute('aria-expanded', o ? 'true' : 'false'); });

  // Panel sidebar (customer + admin)
  var scrim = $('[data-sidebar-close]');
  function side(open) { document.body.classList.toggle('side-open', open); if (scrim) scrim.hidden = !open; }
  $$('[data-sidebar-toggle]').forEach(function (b) { b.addEventListener('click', function () { side(!document.body.classList.contains('side-open')); }); });
  if (scrim) scrim.addEventListener('click', function () { side(false); });

  // Popovers
  $$('[data-pop]').forEach(function (b) {
    var panel = b.parentNode.querySelector('.pop-panel');
    b.setAttribute('aria-expanded', 'false');
    b.addEventListener('click', function (e) {
      e.stopPropagation();
      $$('.pop-panel').forEach(function (p) { if (p !== panel) p.hidden = true; });
      panel.hidden = !panel.hidden; b.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
    });
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('.pop-panel')) $$('.pop-panel').forEach(function (p) { p.hidden = true; }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { $$('.pop-panel').forEach(function (p) { p.hidden = true; }); side(false); } });

  // Copy
  function copy(text, btn) {
    var done = function () { var t = btn.innerHTML; btn.textContent = 'Copied'; setTimeout(function () { btn.innerHTML = t; }, 1400); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, function () {}); return; }
    var ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0'; document.body.appendChild(ta); ta.select();
    try { document.execCommand('copy'); done(); } catch (e) {} document.body.removeChild(ta);
  }
  $$('[data-copy]').forEach(function (b) { b.addEventListener('click', function () { var i = b.parentNode.querySelector('input'); if (i) copy(i.value, b); }); });

  // Credential reveal (owner-only endpoint, no-store)
  $$('[data-creds]').forEach(function (box) {
    var btn = $('[data-reveal]', box), shown = false, data = null;
    btn.addEventListener('click', function () {
      if (shown) { $$('code[data-field]', box).forEach(function (c) { c.textContent = '••••••••••'; }); $$('[data-copy-field]', box).forEach(function (b) { b.disabled = true; }); btn.lastChild.textContent = ' Show login details'; shown = false; return; }
      btn.disabled = true;
      fetch(box.getAttribute('data-creds'), { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          btn.disabled = false;
          if (j.error) { alert(j.error); return; }
          data = j; shown = true;
          $$('code[data-field]', box).forEach(function (c) { var v = j[c.getAttribute('data-field')] || '—'; c.textContent = v; c.title = v; });
          $$('[data-copy-field]', box).forEach(function (b) { b.disabled = !j[b.getAttribute('data-copy-field')]; });
          btn.lastChild.textContent = ' Hide login details';
        })
        .catch(function () { btn.disabled = false; alert('Could not load the details. Please refresh and try again.'); });
    });
    $$('[data-copy-field]', box).forEach(function (b) { b.addEventListener('click', function () { if (data) copy(data[b.getAttribute('data-copy-field')] || '', b); }); });
  });

  // Tabs
  $$('[data-tabs]').forEach(function (t) {
    $$('[data-tab]', t).forEach(function (b) {
      b.addEventListener('click', function () {
        $$('[data-tab]', t).forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
        $$('[data-panel]', t).forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== b.getAttribute('data-tab'); });
      });
    });
  });

  // Checkout: hide the account-name field when renewing
  var co = $('[data-checkout]');
  if (co) {
    var sync = function () { var r = $('input[name="target"]:checked', co); var f = $('[data-new-only]', co); if (f) f.hidden = r && r.value !== 'new'; var g = $('[data-gift-only]', co); if (g) g.hidden = !(r && r.value === 'gift'); };
    $$('input[name="target"]', co).forEach(function (r) { r.addEventListener('change', sync); }); sync();
  }

  // Order page: poll status and reload when it changes
  var os = $('[data-order-status]');
  if (os) {
    var state = os.getAttribute('data-state'), n = 0;
    var final = /^(paid\|succeeded|expired|cancelled|refunded)/.test(state);
    if (!final) {
      var tick = function () {
        if (++n > 120) return;
        fetch(os.getAttribute('data-order-status'), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) { if ((j.status + '|' + (j.job || '')) !== state) location.reload(); else setTimeout(tick, n < 20 ? 5000 : 15000); })
          .catch(function () { setTimeout(tick, 15000); });
      };
      setTimeout(tick, 5000);
    }
  }

  // Confirm buttons + character counters
  $$('form[data-busy]').forEach(function (f) { f.addEventListener('submit', function () { var b = f.querySelector('button:not([type=button])'); if (b) { b.disabled = true; b.dataset.label = b.textContent; b.textContent = f.getAttribute('data-busy'); } }); });
  $$('[data-copy-text]').forEach(function (b) { b.addEventListener('click', function () { if (navigator.clipboard) navigator.clipboard.writeText(b.getAttribute('data-copy-text')).then(function () { var t = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = t; }, 1500); }); }); });
  $$('[data-confirm]').forEach(function (b) { b.addEventListener('click', function (e) { if (!confirm(b.getAttribute('data-confirm'))) e.preventDefault(); }); });
  $$('[data-count]').forEach(function (i) {
    var max = +i.getAttribute('data-count'), s = document.createElement('small'); s.className = 'muted'; i.insertAdjacentElement('afterend', s);
    var u = function () { s.textContent = i.value.length + ' / ' + max; s.style.color = i.value.length > max ? '#e0457b' : ''; }; i.addEventListener('input', u); u();
  });

  // Builder sections: fade in on scroll
  var rv = $$('.reveal');
  if (rv.length) {
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (es) { es.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } }); }, { rootMargin: '0px 0px -8% 0px' });
      rv.forEach(function (el) { io.observe(el); });
    } else rv.forEach(function (el) { el.classList.add('in'); });
  }
  // Header: denser background after scrolling
  var hdr = $('[data-header]');
  if (hdr) { var onS = function () { hdr.classList.toggle('scrolled', window.scrollY > 30); }; window.addEventListener('scroll', onS, { passive: true }); onS(); }
  // Chat bubble close (remembered for this browser)
  var cb = $('[data-chat-bubble]');
  if (cb) {
    try { if (localStorage.getItem('chatBubbleClosed') === '1') cb.hidden = true; } catch (e) {}
    var cx = $('[data-chat-close]', cb);
    if (cx) cx.addEventListener('click', function () { cb.hidden = true; try { localStorage.setItem('chatBubbleClosed', '1'); } catch (e) {} });
  }

  // Admin analytics: live visitors (polls every 15 s while the tab is visible)
  var lv = $('[data-live]');
  if (lv) {
    var lc = $('[data-live-count]', lv), ll = $('[data-live-list]', lv);
    var escH = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
    var poll = function () {
      if (document.visibilityState !== 'visible') return;
      fetch(lv.getAttribute('data-live'), { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
        lc.textContent = j.count;
        var h = ''; Object.keys(j.pages || {}).forEach(function (p) { h += '<li><span class="dot-s ok"></span><span><strong>' + escH(p) + '</strong><small class="muted">' + j.pages[p] + ' visitor(s)</small></span></li>'; });
        ll.innerHTML = h || '<li class="muted">Nobody on the site right now.</li>';
      }).catch(function () {});
    };
    setInterval(poll, 15000);
  }
})();
