/* Customer portal: greeting, notice, theme, sidebar, QR, small helpers. Works without it too. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var store = {
    get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  };

  // Greeting in the visitor's local time
  var g = $('[data-greet]');
  if (g) {
    var h = new Date().getHours();
    g.textContent = (h < 5 ? 'Good evening' : h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening') + ', ' + g.getAttribute('data-greet') + '!';
  }

  // Dismissible notice (remembered per notice text)
  var n = $('[data-notice]');
  if (n) {
    var key = 'portal_notice_' + n.getAttribute('data-notice');
    if (store.get(key) === '1') n.hidden = true;
    var x = $('[data-notice-close]', n);
    if (x) x.addEventListener('click', function () { n.hidden = true; store.set(key, '1'); });
  }

  // Light / dark theme
  var root = document.documentElement;
  $$('[data-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var cur = root.getAttribute('data-theme') || 'dark';
      var next = cur === 'light' ? 'dark' : 'light';
      root.setAttribute('data-theme', next);
      store.set('portal_theme', next);
    });
  });

  // Sidebar: mini mode on desktop, drawer on phones
  var mq = window.matchMedia('(max-width: 900px)');
  if (store.get('portal_side') === 'mini' && !mq.matches) document.body.classList.add('side-mini');
  var scrim = $('[data-sidebar-close]');
  $$('[data-side-collapse]').forEach(function (b) {
    b.setAttribute('aria-controls', 'portal-sidebar');
    b.addEventListener('click', function () {
      if (mq.matches) {
        var open = !document.body.classList.contains('side-open');
        document.body.classList.toggle('side-open', open);
        if (scrim) scrim.hidden = !open;
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
      } else {
        var mini = document.body.classList.toggle('side-mini');
        store.set('portal_side', mini ? 'mini' : 'full');
        b.setAttribute('aria-expanded', mini ? 'false' : 'true');
      }
    });
  });

  // QR codes from admin-approved public links
  if (typeof window.qrcode === 'function') {
    $$('[data-qr]').forEach(function (el) {
      try { var q = window.qrcode(0, 'M'); q.addData(el.getAttribute('data-qr')); q.make(); el.innerHTML = q.createSvgTag({ cellSize: 4, margin: 0, scalable: true }); } catch (e) { el.hidden = true; }
    });
  }

  // Chat hint bubble
  var hint = $('[data-chat-hint]');
  if (hint && store.get('portal_chat_hint') !== '0') {
    hint.hidden = false;
    var hb = $('[data-chat-hide]', hint);
    if (hb) hb.addEventListener('click', function () { hint.hidden = true; store.set('portal_chat_hint', '0'); });
  }

  // Promo code: send to the chosen plan's checkout
  var pf = $('[data-promo-form]');
  if (pf) {
    var sel = $('[data-promo-plan]', pf);
    var sync = function () { pf.action = sel.value; };
    sel.addEventListener('change', sync); sync();
    sel.removeAttribute('name');
  }

  // Support: show the new-ticket form
  $$('[data-open-ticket]').forEach(function (b) {
    b.addEventListener('click', function () { var f = $('#new-ticket'); if (f) { f.hidden = false; var i = $('input[name="subject"]', f); if (i) i.focus(); f.scrollIntoView({ behavior: 'smooth', block: 'start' }); } });
  });
})();
