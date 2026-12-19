/* Visitor experience tools. Config comes from #ux-config (Admin → User experience). No dependencies. */
(function () {
  'use strict';
  var el = document.getElementById('ux-config');
  if (!el) return;
  var C; try { C = JSON.parse(el.textContent || '{}'); } catch (e) { return; }
  var ls = { get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} } };
  var ss = { get: function (k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} } };
  function h(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; }
  function track(t, id) { if (window.__track) window.__track(t, id); }
  function mobile() { return innerWidth < 768; }
  function cookie(name) { var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)')); return m ? decodeURIComponent(m[1]) : ''; }

  // ---------- Cookie consent
  function runConsentScripts() {
    document.querySelectorAll('template[data-consent]').forEach(function (t) {
      Array.prototype.forEach.call(t.content.childNodes, function (n) {
        if (n.nodeName === 'SCRIPT') {
          var s = document.createElement('script');
          Array.prototype.forEach.call(n.attributes, function (a) { s.setAttribute(a.name, a.value); });
          s.text = n.textContent; document.head.appendChild(s);
        } else { document.body.appendChild(n.cloneNode(true)); }
      });
      t.remove();
    });
  }
  if (C.cookie) {
    var cv = cookie('cc'), ver = C.cookie.v;
    if (cv === 'a' + ver) runConsentScripts();
    else if (cv !== 'n' + ver) {
      var bar = h('div', 'ux-cookie ux-cookie-' + C.cookie.pos); bar.setAttribute('role', 'dialog'); bar.setAttribute('aria-label', 'Cookie consent');
      var p = h('p', '', C.cookie.text + ' ');
      if (C.cookie.link) { var a = h('a', '', C.cookie.linkText); a.href = C.cookie.link; p.appendChild(a); }
      var row = h('div', 'ux-cookie-btns'), rej = h('button', 'ux-btn ux-btn-ghost', C.cookie.reject), acc = h('button', 'ux-btn', C.cookie.accept);
      rej.type = acc.type = 'button';
      function choose(v) { document.cookie = 'cc=' + v + ver + ';path=' + (C.base || '') + '/;max-age=' + 180 * 86400 + ';SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : ''); bar.remove(); if (v === 'a') runConsentScripts(); }
      rej.onclick = function () { choose('n'); }; acc.onclick = function () { choose('a'); };
      row.appendChild(rej); row.appendChild(acc); bar.appendChild(p); bar.appendChild(row); document.body.appendChild(bar);
    }
  }

  // ---------- Popups (one per page view)
  if (C.popups && C.popups.length) {
    var shown = false;
    C.popups.forEach(function (pp) {
      if (pp.device === 'mobile' && !mobile()) return;
      if (pp.device === 'desktop' && mobile()) return;
      var key = 'pop_' + pp.id, last = pp.days > 0 ? +(ls.get(key) || 0) : (ss.get(key) ? Date.now() : 0);
      if (last && (pp.days <= 0 || Date.now() - last < pp.days * 86400000)) return;
      function open() {
        if (shown || document.querySelector('.ux-pop')) return; shown = true;
        if (pp.days > 0) ls.set(key, String(Date.now())); else ss.set(key, '1');
        var wrap = h('div', 'ux-pop ux-pop-' + pp.style), box = h('div', 'ux-pop-box'), x = h('button', 'ux-pop-x', '×');
        wrap.setAttribute('role', 'dialog'); wrap.setAttribute('aria-modal', 'true'); wrap.setAttribute('aria-label', pp.title || 'Offer');
        x.type = 'button'; x.setAttribute('aria-label', 'Close');
        if (pp.image) { var img = h('img', 'ux-pop-img'); img.src = pp.image; img.alt = ''; box.appendChild(img); }
        if (pp.title) box.appendChild(h('h2', '', pp.title));
        if (pp.text) box.appendChild(h('p', '', pp.text));
        if (pp.code) {
          var cr = h('div', 'ux-code'), cs = h('code', '', pp.code), cb = h('button', 'ux-btn ux-btn-ghost', 'Copy');
          cb.type = 'button'; cb.onclick = function () { (navigator.clipboard ? navigator.clipboard.writeText(pp.code) : Promise.reject()).then(function () { cb.textContent = 'Copied'; }, function () {}); };
          cr.appendChild(cs); cr.appendChild(cb); box.appendChild(cr);
        }
        if (pp.btn && pp.url) { var b = h('a', 'ux-btn ux-btn-wide', pp.btn); b.href = pp.url; b.onclick = function () { track('pc_pop', pp.id); }; box.appendChild(b); }
        function close() { track('px_pop', pp.id); wrap.remove(); document.removeEventListener('keydown', esc); }
        function esc(e) { if (e.key === 'Escape') close(); }
        x.onclick = close; wrap.addEventListener('click', function (e) { if (e.target === wrap) close(); });
        document.addEventListener('keydown', esc);
        box.insertBefore(x, box.firstChild); wrap.appendChild(box); document.body.appendChild(wrap);
        x.focus(); track('pv_pop', pp.id);
      }
      if (pp.trigger === 'scroll') {
        addEventListener('scroll', function f() { var d = document.documentElement; if (scrollY / Math.max(1, d.scrollHeight - innerHeight) * 100 >= pp.value) { removeEventListener('scroll', f); open(); } }, { passive: true });
      } else if (pp.trigger === 'exit') {
        if (mobile()) setTimeout(open, Math.max(15, pp.value) * 1000);
        else document.addEventListener('mouseout', function f(e) { if (!e.relatedTarget && e.clientY < 10) { document.removeEventListener('mouseout', f); open(); } });
      } else {
        setTimeout(open, Math.max(0, pp.value) * 1000);
      }
    });
  }

  // ---------- Sticky call-to-action bar
  if (C.sticky && !ss.get('ux_sticky_x') && (!C.sticky.mobileOnly || mobile())) {
    var sb = h('div', 'ux-sticky'), st = h('span', '', C.sticky.text), sa = h('a', 'ux-btn', C.sticky.btn), sx = h('button', 'ux-sticky-x', '×');
    sa.href = C.sticky.url; sx.type = 'button'; sx.setAttribute('aria-label', 'Close');
    sx.onclick = function () { ss.set('ux_sticky_x', '1'); sb.remove(); document.body.classList.remove('ux-has-sticky'); };
    sb.appendChild(st); sb.appendChild(sa); sb.appendChild(sx); document.body.appendChild(sb);
    addEventListener('scroll', function () { var on = scrollY > 300; sb.classList.toggle('on', on); document.body.classList.toggle('ux-has-sticky', on); }, { passive: true });
  }

  // ---------- Back to top
  if (C.backtop) {
    var bt = h('button', 'ux-top', '↑'); bt.type = 'button'; bt.setAttribute('aria-label', 'Back to top');
    bt.onclick = function () { scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); };
    document.body.appendChild(bt);
    addEventListener('scroll', function () { bt.classList.toggle('on', scrollY > 700); }, { passive: true });
  }

  // ---------- Reading progress (blog posts)
  if (C.progress) {
    var pb = h('div', 'ux-progress'); pb.setAttribute('aria-hidden', 'true'); document.body.appendChild(pb);
    addEventListener('scroll', function () { var d = document.documentElement; pb.style.transform = 'scaleX(' + Math.min(1, scrollY / Math.max(1, d.scrollHeight - innerHeight)) + ')'; }, { passive: true });
  }

  // ---------- Contact buttons
  if (C.contact) {
    var cw = h('div', 'ux-contact' + (document.querySelector('.chat-fab') ? ' with-chat' : '')), tg = h('button', 'ux-contact-btn', C.contact.label), list = h('div', 'ux-contact-list');
    tg.type = 'button'; tg.setAttribute('aria-expanded', 'false');
    tg.onclick = function () { var o = cw.classList.toggle('open'); tg.setAttribute('aria-expanded', o ? 'true' : 'false'); };
    C.contact.buttons.forEach(function (b) { var a = h('a', 'ux-c-' + b.k, b.label); a.href = b.url; a.rel = 'noopener'; if (/^https?:/.test(b.url)) a.target = '_blank'; a.onclick = function () { track('out', b.url); }; list.appendChild(a); });
    cw.appendChild(list); cw.appendChild(tg); document.body.appendChild(cw);
  }

  // ---------- Recent purchases (real paid orders only, no names)
  if (C.sales && !ss.get('ux_sales_n')) {
    fetch(C.sales.url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (rows) {
      if (!rows || !rows.length) return;
      var i = 0;
      function ago(s) { return s < 3600 ? Math.round(s / 60) + ' min ago' : (s < 86400 ? Math.round(s / 3600) + ' h ago' : Math.round(s / 86400) + ' d ago'); }
      function next() {
        if (i >= Math.min(rows.length, 4) || document.querySelector('.ux-pop')) return;
        var r = rows[i++], t = h('div', 'ux-sale'); t.setAttribute('role', 'status');
        t.appendChild(h('strong', '', C.sales.text.replace('{plan}', r.plan))); t.appendChild(h('small', '', ago(r.ago)));
        document.body.appendChild(t); setTimeout(function () { t.classList.add('on'); }, 30);
        setTimeout(function () { t.classList.remove('on'); setTimeout(function () { t.remove(); }, 400); }, 6000);
        setTimeout(next, C.sales.every * 1000);
      }
      setTimeout(next, 8000); ss.set('ux_sales_n', '1');
    }).catch(function () {});
  }

  // ---------- Installable app (PWA)
  if ('serviceWorker' in navigator) {
    if (C.sw) navigator.serviceWorker.register(C.sw, { scope: (C.base || '') + '/' }).catch(function () {});
    else if (C.swOff) navigator.serviceWorker.getRegistrations().then(function (rs) { rs.forEach(function (r) { r.unregister(); }); });
  }
})();
