/* HO CREATIVE — Messagerie WhatsApp unifiée (boîte de réception 3 colonnes, AJAX + interrogation périodique). */
(function () {
  'use strict';

  function boot() {
    var bootEl = document.getElementById('waBoot');
    if (!bootEl) { return; }
    var B = JSON.parse(bootEl.textContent);
    var T = function (k, rep) {
      var s = B.T['wa.' + k] || k;
      if (rep) { Object.keys(rep).forEach(function (r) { s = s.split('{' + r + '}').join(rep[r]); }); }
      return s;
    };
    var $ = function (id) { return document.getElementById(id); };
    var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
    var withId = function (url, id) { return window.HOC.withId(url, id); };
    var convUrl = function (id, action) { return withId(B.urls.conv, id) + (action ? '/' + action : ''); };
    var api = function (url, data, isGet) {
      if (isGet) { return window.HOC.fetchJson(url); }
      var body = data instanceof FormData ? data : new FormData();
      if (!(data instanceof FormData) && data) {
        Object.keys(data).forEach(function (k) {
          var v = data[k];
          if (Array.isArray(v)) {
            v.forEach(function (x, i) {
              if (x !== null && typeof x === 'object') { Object.keys(x).forEach(function (kk) { body.append(k + '[' + i + '][' + kk + ']', x[kk] == null ? '' : x[kk]); }); }
              else { body.append(k + '[]', x); }
            });
          } else if (v !== undefined && v !== null) { body.append(k, v); }
        });
      }
      body.append('_csrf', window.HOC.csrf());
      return window.HOC.fetchJson(url, { method: 'POST', body: body });
    };
    var qs = function (o) { return Object.keys(o).filter(function (k) { return o[k] !== '' && o[k] != null; }).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(o[k]); }).join('&'); };
    var join = function (url, query) { return url + (url.indexOf('?') >= 0 ? '&' : '?') + query; };
    var toastEl = $('waToast');
    var toast = function (msg, kind) {
      $('waToastBody').textContent = msg;
      toastEl.className = 'toast align-items-center border-0 text-bg-' + (kind || 'dark');
      bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 4000 }).show();
    };
    var fail = function (e) { toast(e && e.message ? e.message : T('error'), 'danger'); };
    var modal = function (id) { return bootstrap.Modal.getOrCreateInstance($(id)); };
    var locale = B.locale === 'ar' ? 'ar-MA' : 'fr-FR';
    var money = function (v) { return Number(v || 0).toLocaleString(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + B.currency; };
    var parseDate = function (s) { return s ? new Date(String(s).replace(' ', 'T')) : null; };
    var timeLabel = function (s) {
      var d = parseDate(s); if (!d) { return ''; }
      var now = new Date();
      if (d.toDateString() === now.toDateString()) { return d.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' }); }
      var y = new Date(now); y.setDate(now.getDate() - 1);
      if (d.toDateString() === y.toDateString()) { return T('yesterday'); }
      if (now - d < 6 * 86400000) { return d.toLocaleDateString(locale, { weekday: 'short' }); }
      return d.toLocaleDateString(locale, { day: '2-digit', month: '2-digit', year: '2-digit' });
    };
    var dayLabel = function (s) {
      var d = parseDate(s); var now = new Date();
      if (d.toDateString() === now.toDateString()) { return T('today'); }
      var y = new Date(now); y.setDate(now.getDate() - 1);
      if (d.toDateString() === y.toDateString()) { return T('yesterday'); }
      return d.toLocaleDateString(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    };
    var hue = function (s) { var h = 0; for (var i = 0; i < s.length; i++) { h = (h * 31 + s.charCodeAt(i)) % 360; } return h; };
    var avatar = function (name) {
      var init = String(name || '?').replace(/[^\p{L}\p{N} ]/gu, '').trim().split(/\s+/).slice(0, 2).map(function (p) { return p.charAt(0); }).join('').toUpperCase() || '#';
      return '<span class="wa-avatar" style="--h:' + hue(String(name)) + '">' + esc(init) + '</span>';
    };
    var linkify = function (html) {
      return html.replace(/(https?:\/\/[^\s<]+)/g, function (u) { return '<a href="' + u + '" target="_blank" rel="noopener noreferrer nofollow">' + u + '</a>'; })
        .replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>').replace(/_([^_\n]+)_/g, '<em>$1</em>').replace(/~([^~\n]+)~/g, '<del>$1</del>');
    };

    /* ------------------------------------------------------------------ État */
    var S = { list: [], filter: { box: '', status: 'active', priority: '', tag: '', agent: '', q: '' }, conv: null, panel: null, lastMsgId: 0, firstMsgId: 0,
      msgs: {}, replyTo: null, stamp: '', polling: false, file: null, analysis: null, fwdMsg: null };
    var shell = $('waShell');
    var setView = function (v) { shell.setAttribute('data-view', v); };

    /* ------------------------------------------------------------------ Liste des conversations */
    var renderList = function () {
      var el = $('waConvList');
      if (!S.list.length) {
        el.innerHTML = '<div class="wa-list-empty"><i class="bi bi-inbox"></i><div>' + esc(T('no_conversations')) + '</div></div>';
        return;
      }
      el.innerHTML = S.list.map(function (c) {
        var active = S.conv && S.conv.id === c.id;
        var tags = c.tags.slice(0, 3).map(function (t) { return '<span class="wa-tag" style="--c:' + esc(t.color) + '">' + esc(t.name) + '</span>'; }).join('');
        var flag = c.priority === 'urgent' || c.priority === 'high' ? '<i class="bi bi-flag-fill wa-flag-' + c.priority + '" title="' + esc(T('pr_' + c.priority)) + '"></i>' : '';
        var status = c.status === 'closed' ? '<i class="bi bi-check2-circle text-body-secondary" title="' + esc(T('st_closed')) + '"></i>' : (c.status === 'pending' ? '<i class="bi bi-hourglass-split text-warning" title="' + esc(T('st_pending')) + '"></i>' : '');
        return '<div class="wa-conv' + (active ? ' active' : '') + (c.unread ? ' unread' : '') + '" role="option" tabindex="-1" aria-selected="' + active + '" data-id="' + c.id + '">'
          + avatar(c.name)
          + '<div class="wa-conv-main">'
          + '<div class="wa-conv-top"><span class="wa-conv-name">' + esc(c.name) + '</span>' + flag + status + '<span class="wa-conv-time">' + esc(timeLabel(c.last_at)) + '</span></div>'
          + '<div class="wa-conv-bottom"><span class="wa-conv-preview">' + (c.last_dir === 'out' ? '<i class="bi bi-reply-fill wa-flip-h opacity-50"></i> ' : '') + esc(c.preview || '') + '</span>'
          + (c.unread ? '<span class="wa-unread">' + (c.unread > 99 ? '99+' : c.unread) + '</span>' : '') + '</div>'
          + '<div class="wa-conv-meta">' + (c.agent ? '<span class="wa-agent"><i class="bi bi-person"></i> ' + esc(c.agent) + '</span>' : '<span class="wa-agent wa-free">' + esc(T('unassigned')) + '</span>')
          + (c.customer_id ? '<span class="wa-known" title="' + esc(T('pos_customer')) + '"><i class="bi bi-person-check-fill"></i></span>' : '')
          + (!c.in_window ? '<span class="wa-closed-win" title="' + esc(T('window_closed_short')) + '"><i class="bi bi-lock"></i></span>' : '') + tags + '</div>'
          + '</div></div>';
      }).join('');
    };
    var loadList = function () {
      var f = S.filter;
      return api(join(B.urls.conversations, qs({ box: f.box, status: f.status, priority: f.priority, tag: f.tag, agent: f.agent, q: f.q })), null, true).then(function (r) {
        S.list = r.items; setUnread(r.unread_total); renderList();
      }).catch(fail);
    };
    var setUnread = function (n) {
      $('waUnreadTotal').textContent = n > 99 ? '99+' : n;
      $('waUnreadTotal').classList.toggle('text-bg-success', n > 0);
      $('waUnreadTotal').classList.toggle('text-bg-secondary', !n);
      document.title = (n ? '(' + n + ') ' : '') + document.title.replace(/^\(\d+\+?\)\s/, '');
      var sb = document.getElementById('hocWaCount');
      if (sb) { sb.textContent = n > 99 ? '99+' : n; sb.classList.toggle('d-none', !n); }
    };
    $('waConvList').addEventListener('click', function (e) {
      var row = e.target.closest('.wa-conv'); if (row) { openConv(+row.dataset.id); }
    });
    var searchTimer;
    $('waSearch').addEventListener('input', function () {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(function () { S.filter.q = $('waSearch').value.trim(); loadList(); }, 300);
    });
    $('waBoxes').addEventListener('click', function (e) {
      var b = e.target.closest('[data-box]'); if (!b) { return; }
      [].forEach.call($('waBoxes').children, function (x) { x.classList.toggle('active', x === b); });
      S.filter.box = b.dataset.box; loadList();
    });
    [['waFStatus', 'status'], ['waFPriority', 'priority'], ['waFTag', 'tag'], ['waFAgent', 'agent']].forEach(function (p) {
      var el = $(p[0]); if (el) { el.addEventListener('change', function () { S.filter[p[1]] = el.value; loadList(); }); }
    });

    /* ------------------------------------------------------------------ Conversation ouverte */
    var openConv = function (id) {
      if (!id) { return; }
      S.conv = { id: id }; S.msgs = {}; S.lastMsgId = 0; S.firstMsgId = 0; S.replyTo = null; S.analysis = null;
      $('waReplyBar').classList.add('d-none'); $('waAiBar').classList.add('d-none');
      $('waEmpty').classList.add('d-none'); $('waChat').classList.remove('d-none');
      $('waMsgList').innerHTML = '<div class="text-center p-4"><span class="spinner-border spinner-border-sm"></span></div>';
      setView('chat');
      var row = S.list.find(function (c) { return c.id === id; });
      if (row) { row.unread = 0; fillHeader(row); }
      renderList();
      history.replaceState(null, '', join(B.urls.base, 'c=' + id));
      api(withId(B.urls.conv, id) + '/messages', null, true).then(function (r) {
        if (!S.conv || S.conv.id !== id) { return; }
        $('waMsgList').innerHTML = '';
        appendMessages(r.items, false);
        $('waOlder').classList.toggle('d-none', !r.has_more);
        scrollBottom(true);
      }).catch(fail);
      loadPanel();
      var t = $('waText'); if (t && window.matchMedia('(min-width: 992px)').matches) { t.focus(); }
    };
    var fillHeader = function (c) {
      $('waChatAvatar').outerHTML = avatar(c.name).replace('class="wa-avatar"', 'class="wa-avatar" id="waChatAvatar"');
      $('waChatName').textContent = c.name;
      $('waChatPhone').textContent = c.phone;
    };
    var loadPanel = function () {
      if (!S.conv) { return Promise.resolve(); }
      var id = S.conv.id;
      return api(convUrl(id, 'panel'), null, true).then(function (p) {
        if (!S.conv || S.conv.id !== id) { return; }
        S.panel = p; S.conv = Object.assign(S.conv, p.conversation);
        fillHeader(p.conversation);
        renderWindow(); renderAssign(); renderStatusButtons(); renderPanel();
      }).catch(function (e) { if (e.data && e.data.message) { toast(e.data.message, 'warning'); } closeConv(); });
    };
    var closeConv = function () {
      S.conv = null; $('waChat').classList.add('d-none'); $('waEmpty').classList.remove('d-none'); setView('list');
      $('waInfoBody').innerHTML = '<div class="text-center text-body-secondary small p-4">' + esc(T('select_conversation')) + '</div>';
      history.replaceState(null, '', B.urls.base); renderList();
    };
    var windowTimer;
    var renderWindow = function () {
      clearInterval(windowTimer);
      var c = S.conv, w = $('waWindow'), bar = $('waWindowBar'), comp = $('waComposer');
      var update = function () {
        var open = c.in_window && c.window_ends && parseDate(c.window_ends) > new Date();
        if (open) {
          var left = Math.max(0, parseDate(c.window_ends) - new Date()), h = Math.floor(left / 3600000), m = Math.floor(left % 3600000 / 60000);
          w.className = 'wa-window ' + (h < 2 ? 'warn' : 'ok'); w.innerHTML = '<i class="bi bi-clock"></i> ' + esc(T('window_left', { t: h + ' h ' + String(m).padStart(2, '0') }));
        } else {
          w.className = 'wa-window closed'; w.innerHTML = '<i class="bi bi-lock"></i> ' + esc(T('window_closed_short'));
        }
        bar.classList.toggle('d-none', !!open);
        if (comp) { comp.classList.toggle('d-none', !open); }
        if (!open) { $('waFilePreview') && $('waFilePreview').classList.add('d-none'); }
      };
      update(); windowTimer = setInterval(update, 30000);
    };
    var renderAssign = function () {
      var c = S.conv, menu = $('waAssignMenu');
      var agent = B.agents.find(function (a) { return a.id === c.assigned_to; });
      $('waAssignName').textContent = agent ? agent.name : T('unassigned');
      var html = '';
      if (!c.assigned_to && B.can.reply) { html += '<li><button class="dropdown-item fw-semibold" data-assign="' + B.me + '"><i class="bi bi-hand-index me-2"></i>' + esc(T('take')) + '</button></li>'; }
      if (B.can.assign) {
        html += '<li><h6 class="dropdown-header">' + esc(c.assigned_to ? T('transfer_to') : T('assign_to')) + '</h6></li>';
        B.agents.forEach(function (a) { html += '<li><button class="dropdown-item' + (a.id === c.assigned_to ? ' active' : '') + '" data-assign="' + a.id + '">' + esc(a.name) + '</button></li>'; });
        if (c.assigned_to) { html += '<li><hr class="dropdown-divider"></li><li><button class="dropdown-item text-danger" data-assign="0">' + esc(T('unassign')) + '</button></li>'; }
      }
      menu.innerHTML = html || '<li><span class="dropdown-item-text small text-body-secondary">' + esc(T('assign_forbidden')) + '</span></li>';
    };
    $('waAssignMenu').addEventListener('click', function (e) {
      var b = e.target.closest('[data-assign]'); if (!b || !S.conv) { return; }
      var to = +b.dataset.assign;
      api(convUrl(S.conv.id, 'assign'), { user_id: to || '', transfer: S.conv.assigned_to && to ? 1 : 0 }).then(function () {
        toast(to ? T('assigned') : T('unassigned'), 'success'); loadPanel(); loadList();
      }).catch(fail);
    });
    var renderStatusButtons = function () {
      document.querySelectorAll('[data-status]').forEach(function (b) { b.classList.toggle('active', b.dataset.status === S.conv.status); });
    };
    document.querySelectorAll('[data-status]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (!S.conv) { return; }
        api(convUrl(S.conv.id, 'status'), { status: b.dataset.status }).then(function () {
          toast(T('status_saved'), 'success'); loadPanel(); loadList();
        }).catch(fail);
      });
    });
    document.querySelectorAll('[data-priority]').forEach(function (b) {
      b.addEventListener('click', function () {
        api(convUrl(S.conv.id, 'priority'), { priority: b.dataset.priority }).then(function () { toast(T('priority_saved'), 'success'); loadList(); }).catch(fail);
      });
    });
    $('waMarkUnread').addEventListener('click', function () {
      api(convUrl(S.conv.id, 'unread')).then(function () { closeConv(); loadList(); }).catch(fail);
    });
    $('waBack').addEventListener('click', function () { setView('list'); });
    $('waInfoToggle').addEventListener('click', function () { shell.classList.toggle('wa-info-open'); shell.classList.toggle('wa-info-hidden'); });
    $('waChatTitleBtn').addEventListener('click', function () { shell.classList.add('wa-info-open'); shell.classList.remove('wa-info-hidden'); });
    $('waInfoClose').addEventListener('click', function () { shell.classList.remove('wa-info-open'); });

    /* ------------------------------------------------------------------ Messages */
    var ticks = function (m) {
      if (m.dir !== 'out') { return ''; }
      var map = { queued: '<i class="bi bi-clock" title="' + esc(T('m_queued')) + '"></i>', sent: '<i class="bi bi-check2" title="' + esc(T('m_sent')) + '"></i>',
        delivered: '<i class="bi bi-check2-all" title="' + esc(T('m_delivered')) + '"></i>', read: '<i class="bi bi-check2-all wa-read" title="' + esc(T('m_read')) + '"></i>',
        failed: '<i class="bi bi-exclamation-circle-fill text-danger" title="' + esc(m.error || T('m_failed')) + '"></i>' };
      return '<span class="wa-ticks">' + (map[m.status] || '') + '</span>';
    };
    var mediaHtml = function (m) {
      var md = m.media; if (!md) { return ''; }
      if (!md.ready) {
        return '<div class="wa-media-wait">' + (md.failed ? '<i class="bi bi-exclamation-triangle"></i> ' + esc(T('media_failed')) : '<span class="spinner-border spinner-border-sm"></span> ' + esc(T('media_loading'))) + '</div>';
      }
      var mime = md.mime || '';
      if (/^image\//.test(mime)) { return '<a href="' + esc(md.url) + '" target="_blank" rel="noopener" class="wa-img"><img src="' + esc(md.url) + '" alt="" loading="lazy"></a>'; }
      if (/^video\//.test(mime)) { return '<video class="wa-video" controls preload="metadata" src="' + esc(md.url) + '"></video>'; }
      if (/^audio\//.test(mime)) { return '<audio class="wa-audio" controls preload="none" src="' + esc(md.url) + '"></audio>'; }
      var size = md.size ? (md.size > 1048576 ? (md.size / 1048576).toFixed(1) + ' Mo' : Math.ceil(md.size / 1024) + ' Ko') : '';
      return '<a class="wa-doc" href="' + esc(md.url) + '" target="_blank" rel="noopener"><i class="bi bi-file-earmark-' + (mime === 'application/pdf' ? 'pdf text-danger' : 'text') + '"></i>'
        + '<span class="min-w-0"><span class="d-block text-truncate fw-semibold">' + esc(md.name || T('document')) + '</span><span class="small opacity-75">' + esc(size) + '</span></span>'
        + '<i class="bi bi-download ms-auto"></i></a>';
    };
    var msgHtml = function (m) {
      if (m.type === 'reaction') {
        return '<div class="wa-reaction-line" data-mid="' + m.id + '"><span>' + esc(m.body || '') + '</span> ' + esc(T('reacted')) + (m.reply ? ' « ' + esc((m.reply.body || '').slice(0, 60)) + ' »' : '') + '</div>';
      }
      var body = m.body ? linkify(esc(m.body)).replace(/\n/g, '<br>') : '';
      var showBody = body && !(m.media && m.type === 'document' && m.media.name === m.body);
      var reply = m.reply ? '<div class="wa-quote"><div class="small fw-semibold">' + esc(m.reply.dir === 'in' ? T('customer') : T('you')) + '</div><div class="small text-truncate">' + esc(m.reply.body || T('type_' + m.reply.type)) + '</div></div>' : '';
      var meta = [];
      if (m.dir === 'out' && m.auto) { meta.push('<span class="wa-badge-auto"><i class="bi bi-robot"></i> ' + esc(T('automatic')) + '</span>'); }
      if (m.dir === 'out' && m.sender) { meta.push('<span class="wa-sender">' + esc(m.sender) + '</span>'); }
      if (m.template) { meta.push('<span class="wa-badge-auto"><i class="bi bi-card-text"></i> ' + esc(m.template) + '</span>'); }
      var failed = m.status === 'failed' ? '<div class="wa-failed"><i class="bi bi-exclamation-octagon"></i> ' + esc(m.error || T('m_failed')) + (B.can.reply ? ' <button class="btn btn-link btn-sm p-0 align-baseline" data-retry="' + m.id + '">' + esc(T('retry')) + '</button>' : '') + '</div>'
        : (m.queued_retry ? '<div class="wa-failed text-warning-emphasis"><i class="bi bi-arrow-repeat"></i> ' + esc(T('auto_retry')) + '</div>' : '');
      var unsupported = !m.media && !body && m.type !== 'text' ? '<em class="opacity-75">' + esc(T('type_' + m.type)) + '</em>' : '';
      return '<div class="wa-msg ' + m.dir + (m.media && /^image|^video/.test(m.media.mime || '') ? ' has-media' : '') + '" data-mid="' + m.id + '">'
        + '<div class="wa-bubble">'
        + (m.forwarded ? '<div class="wa-fwd"><i class="bi bi-forward"></i> ' + esc(T('forwarded')) + '</div>' : '')
        + reply + mediaHtml(m) + (showBody ? '<div class="wa-text">' + body + '</div>' : unsupported)
        + '<div class="wa-meta">' + meta.join(' ') + '<span class="wa-time">' + esc(parseDate(m.at).toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' })) + '</span>' + ticks(m) + '</div>'
        + failed + '</div>'
        + '<div class="wa-msg-actions">'
        + (B.can.reply ? '<button class="btn btn-sm" data-reply="' + m.id + '" title="' + esc(T('reply')) + '" aria-label="' + esc(T('reply')) + '"><i class="bi bi-reply"></i></button>'
          + '<button class="btn btn-sm" data-forward="' + m.id + '" title="' + esc(T('forward')) + '" aria-label="' + esc(T('forward')) + '"><i class="bi bi-forward"></i></button>' : '')
        + (m.body ? '<button class="btn btn-sm" data-copy="' + m.id + '" title="' + esc(T('copy')) + '" aria-label="' + esc(T('copy')) + '"><i class="bi bi-clipboard"></i></button>' : '')
        + '</div></div>';
    };
    var lastDay = null;
    var appendMessages = function (items, prepend) {
      var list = $('waMsgList');
      if (prepend) {
        var oldH = $('waMessages').scrollHeight, html = '', day = null;
        items.forEach(function (m) {
          S.msgs[m.id] = m;
          var d = parseDate(m.at).toDateString();
          if (d !== day) { html += '<div class="wa-day"><span>' + esc(dayLabel(m.at)) + '</span></div>'; day = d; }
          html += msgHtml(m);
        });
        list.insertAdjacentHTML('afterbegin', html);
        if (items.length) { S.firstMsgId = items[0].id; }
        $('waMessages').scrollTop = $('waMessages').scrollHeight - oldH;
        return;
      }
      if (!list.children.length) { lastDay = null; }
      items.forEach(function (m) {
        if (S.msgs[m.id] && list.querySelector('[data-mid="' + m.id + '"]')) { updateMsg(m); return; }
        S.msgs[m.id] = m;
        var d = parseDate(m.at).toDateString();
        if (d !== lastDay) { list.insertAdjacentHTML('beforeend', '<div class="wa-day"><span>' + esc(dayLabel(m.at)) + '</span></div>'); lastDay = d; }
        list.insertAdjacentHTML('beforeend', msgHtml(m));
        if (!S.firstMsgId || m.id < S.firstMsgId) { S.firstMsgId = m.id; }
        if (m.id > S.lastMsgId) { S.lastMsgId = m.id; }
      });
    };
    var updateMsg = function (m) {
      var el = $('waMsgList').querySelector('[data-mid="' + m.id + '"]');
      S.msgs[m.id] = Object.assign(S.msgs[m.id] || {}, m);
      if (el) { el.outerHTML = msgHtml(S.msgs[m.id]); }
    };
    var scrollBottom = function (force) {
      var box = $('waMessages');
      if (force || box.scrollHeight - box.scrollTop - box.clientHeight < 160) { box.scrollTop = box.scrollHeight; }
    };
    $('waOlder').addEventListener('click', function () {
      if (!S.conv) { return; }
      api(join(convUrl(S.conv.id, 'messages'), 'before=' + S.firstMsgId), null, true).then(function (r) {
        appendMessages(r.items, true); $('waOlder').classList.toggle('d-none', !r.has_more);
      }).catch(fail);
    });
    $('waMsgList').addEventListener('click', function (e) {
      var b;
      if ((b = e.target.closest('[data-reply]'))) {
        var m = S.msgs[+b.dataset.reply]; S.replyTo = m.id;
        $('waReplyText').textContent = m.body || T('type_' + m.type);
        $('waReplyBar').classList.remove('d-none'); $('waText') && $('waText').focus();
      } else if ((b = e.target.closest('[data-forward]'))) {
        S.fwdMsg = +b.dataset.forward; $('waFwdQ').value = ''; renderFwd(); modal('waFwdModal').show();
      } else if ((b = e.target.closest('[data-copy]'))) {
        navigator.clipboard && navigator.clipboard.writeText(S.msgs[+b.dataset.copy].body || '').then(function () { toast(T('copied'), 'success'); });
      } else if ((b = e.target.closest('[data-retry]'))) {
        api(withId(B.urls.message, +b.dataset.retry) + '/retry').then(function () { poll(true); }).catch(function (er) { fail(er); poll(true); });
      }
    });
    $('waReplyCancel').addEventListener('click', function () { S.replyTo = null; $('waReplyBar').classList.add('d-none'); });

    /* ------------------------------------------------------------------ Envoi */
    var text = $('waText');
    var sending = false;
    var sendText = function () {
      if (!S.conv || sending) { return; }
      var v = text.value.trim(); if (!v) { return; }
      sending = true; $('waSend').disabled = true;
      api(convUrl(S.conv.id, 'send'), { text: v, reply_to: S.replyTo || '' }).then(function (r) {
        text.value = ''; autosize(); S.replyTo = null; $('waReplyBar').classList.add('d-none');
        if (r.message) { toast(r.message, 'warning'); }
        return poll(true);
      }).catch(function (e) { fail(e); poll(true); }).finally(function () { sending = false; $('waSend').disabled = false; text.focus(); });
    };
    var autosize = function () { if (!text) { return; } text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight, 160) + 'px'; };
    if (text) {
      $('waComposer').addEventListener('submit', function (e) { e.preventDefault(); sendText(); });
      text.addEventListener('input', function () { autosize(); quickReplies(); });
      text.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); sendText(); }
      });
      // Pièce jointe
      $('waFile').addEventListener('change', function () {
        var f = this.files[0]; if (!f) { return; }
        S.file = f; $('waFileName').textContent = f.name + ' — ' + (f.size > 1048576 ? (f.size / 1048576).toFixed(1) + ' Mo' : Math.ceil(f.size / 1024) + ' Ko');
        $('waCaption').value = text.value.trim(); $('waFilePreview').classList.remove('d-none'); $('waCaption').focus();
      });
      $('waFileCancel').addEventListener('click', function () { S.file = null; $('waFile').value = ''; $('waFilePreview').classList.add('d-none'); });
      $('waFileSend').addEventListener('click', function () {
        if (!S.file || !S.conv) { return; }
        var fd = new FormData(); fd.append('file', S.file); fd.append('caption', $('waCaption').value); if (S.replyTo) { fd.append('reply_to', S.replyTo); }
        var btn = this; btn.disabled = true;
        api(convUrl(S.conv.id, 'send-file'), fd).then(function () {
          S.file = null; $('waFile').value = ''; $('waFilePreview').classList.add('d-none'); if ($('waCaption').value === text.value.trim()) { text.value = ''; }
          return poll(true);
        }).catch(function (e) { fail(e); poll(true); }).finally(function () { btn.disabled = false; });
      });
      // Emoji
      var EMOJI = '😀 😁 😂 🤣 😊 😍 😘 😉 😎 🤩 🙂 🤗 🤔 😅 😇 🙏 👍 👌 👏 🙌 💪 🤝 ✌️ 👋 ❤️ 🧡 💛 💚 💙 💜 🔥 ✨ 🎉 🎁 ✅ ☑️ ❌ ⚠️ ⏰ 📞 📍 📦 🚚 🖨️ 🎨 🖼️ 📄 📎 💳 💰 🧾 📅 🕐 ⭐ 🌟 💯 🇲🇦 🌙 ☀️ 😢 😮 😡'.split(' ');
      $('waEmojiPop').innerHTML = EMOJI.map(function (x) { return '<button type="button" class="wa-emo">' + x + '</button>'; }).join('');
      $('waEmojiBtn').addEventListener('click', function () { $('waEmojiPop').classList.toggle('d-none'); });
      $('waEmojiPop').addEventListener('click', function (e) {
        var b = e.target.closest('.wa-emo'); if (!b) { return; }
        var s = text.selectionStart || text.value.length;
        text.value = text.value.slice(0, s) + b.textContent + text.value.slice(text.selectionEnd || s);
        text.focus(); text.selectionStart = text.selectionEnd = s + b.textContent.length;
      });
      document.addEventListener('click', function (e) {
        if (!e.target.closest('#waEmojiPop') && !e.target.closest('#waEmojiBtn')) { $('waEmojiPop').classList.add('d-none'); }
      });
    }
    // Réponses rapides : « / » en début de saisie
    var QUICK = function () {
      var name = S.panel && S.panel.customer ? S.panel.customer.display : (S.conv && S.conv.name) || '';
      return [
        T('q_hello', { name: name }), T('q_thanks'), T('q_quote'), T('q_files'), T('q_ready'), T('q_address'), T('q_hours'),
      ];
    };
    var quickReplies = function () {
      var pop = $('waQuickPop');
      if (!text.value.startsWith('/')) { pop.classList.add('d-none'); return; }
      var q = text.value.slice(1).toLowerCase();
      var items = QUICK().filter(function (x) { return x.toLowerCase().indexOf(q) >= 0; });
      pop.innerHTML = items.map(function (x) { return '<button type="button" class="wa-quick">' + esc(x) + '</button>'; }).join('') || '<div class="small p-2 text-body-secondary">—</div>';
      pop.classList.remove('d-none');
    };
    $('waQuickPop') && $('waQuickPop').addEventListener('click', function (e) {
      var b = e.target.closest('.wa-quick'); if (!b) { return; }
      text.value = b.textContent; this.classList.add('d-none'); autosize(); text.focus();
    });

    /* ------------------------------------------------------------------ Modèles */
    var tplSelect = $('waTplSelect');
    var renderTplParams = function () {
      var t = B.templates.find(function (x) { return String(x.id) === tplSelect.value; });
      if (!t) { $('waTplPreview').textContent = ''; $('waTplParams').innerHTML = ''; return; }
      var name = S.panel && S.panel.customer ? S.panel.customer.display : (S.conv && S.conv.name) || '';
      $('waTplParams').innerHTML = Array.from({ length: t.params }, function (_, i) {
        return '<div class="input-group input-group-sm mb-1"><span class="input-group-text">{{' + (i + 1) + '}}</span><input class="form-control" data-tp="' + i + '" maxlength="1000" value="' + (i === 0 ? esc(name) : '') + '"></div>';
      }).join('');
      var upd = function () {
        var b = t.body || t.name;
        $('waTplParams').querySelectorAll('[data-tp]').forEach(function (inp) { b = b.split('{{' + (+inp.dataset.tp + 1) + '}}').join(inp.value || '{{' + (+inp.dataset.tp + 1) + '}}'); });
        $('waTplPreview').textContent = b;
      };
      $('waTplParams').oninput = upd; upd();
    };
    tplSelect.addEventListener('change', renderTplParams);
    document.addEventListener('click', function (e) {
      if (!e.target.closest('[data-open-template]') || !S.conv) { return; }
      if (!B.templates.length) { toast(T('no_templates'), 'warning'); return; }
      tplSelect.innerHTML = B.templates.map(function (t) { return '<option value="' + t.id + '">' + esc(t.name + ' (' + t.language + ') · ' + (t.category || '')) + '</option>'; }).join('');
      renderTplParams(); modal('waTplModal').show();
    });
    $('waTplSend').addEventListener('click', function () {
      var params = [].map.call($('waTplParams').querySelectorAll('[data-tp]'), function (i) { return i.value; });
      var btn = this; btn.disabled = true;
      api(convUrl(S.conv.id, 'send-template'), { template_id: tplSelect.value, params: params }).then(function () {
        modal('waTplModal').hide(); toast(T('template_sent'), 'success'); return poll(true);
      }).catch(fail).finally(function () { btn.disabled = false; });
    });

    /* ------------------------------------------------------------------ Transfert */
    var renderFwd = function () {
      var q = $('waFwdQ').value.toLowerCase();
      $('waFwdList').innerHTML = S.list.filter(function (c) { return (!S.conv || c.id !== S.conv.id) && (c.name + ' ' + c.phone).toLowerCase().indexOf(q) >= 0; }).slice(0, 30).map(function (c) {
        return '<button class="list-group-item list-group-item-action d-flex align-items-center gap-2" data-fwd-to="' + c.id + '"' + (c.in_window ? '' : ' disabled') + '>' + avatar(c.name)
          + '<span class="min-w-0"><span class="d-block text-truncate">' + esc(c.name) + '</span><span class="small text-body-secondary">' + esc(c.in_window ? c.phone : T('window_closed_short')) + '</span></span></button>';
      }).join('') || '<div class="text-body-secondary small p-2">—</div>';
    };
    $('waFwdQ').addEventListener('input', renderFwd);
    $('waFwdList').addEventListener('click', function (e) {
      var b = e.target.closest('[data-fwd-to]'); if (!b) { return; }
      api(withId(B.urls.message, S.fwdMsg) + '/forward', { to: b.dataset.fwdTo }).then(function () {
        modal('waFwdModal').hide(); toast(T('forwarded_ok'), 'success'); loadList();
      }).catch(fail);
    });

    /* ------------------------------------------------------------------ Panneau client & POS */
    var tab = 'customer';
    document.querySelectorAll('.wa-tabs [data-tab]').forEach(function (b) {
      b.addEventListener('click', function () {
        tab = b.dataset.tab;
        document.querySelectorAll('.wa-tabs .nav-link').forEach(function (x) { x.classList.toggle('active', x === b); });
        renderPanel();
      });
    });
    var badge = function (domain, st) { return '<span class="badge rounded-pill wa-st wa-st-' + esc(st) + '">' + esc((B.statuses[domain] || {})[st] || st) + '</span>'; };
    var docRow = function (kind, d, actions) {
      var url = withId(B.urls[kind], d.id);
      return '<div class="wa-doc-row"><a href="' + esc(url) + '" target="_blank" class="fw-semibold">' + esc(d.number || ('#' + d.id)) + '</a> ' + actions.badge
        + '<span class="ms-auto small fw-semibold">' + (d.total != null ? esc(money(d.total)) : '') + '</span>'
        + (actions.extra ? '<div class="wa-doc-actions">' + actions.extra + '</div>' : '') + '</div>';
    };
    var renderPanel = function () {
      var p = S.panel; if (!p) { return; }
      var c = p.conversation, cu = p.customer, h = '';
      $('waNotesCount').textContent = p.notes.length; $('waNotesCount').classList.toggle('d-none', !p.notes.length);
      if (tab === 'notes') {
        h += '<div class="wa-card"><form id="waNoteForm"><textarea class="form-control form-control-sm" name="body" rows="2" maxlength="3000" required placeholder="' + esc(T('note_placeholder')) + '"></textarea>'
          + '<button class="btn btn-sm btn-warning mt-1 w-100"><i class="bi bi-sticky"></i> ' + esc(T('add_note')) + '</button></form></div>';
        h += p.notes.map(function (n) {
          return '<div class="wa-note"><div class="small">' + esc(n.body).replace(/\n/g, '<br>') + '</div><div class="d-flex small text-body-secondary mt-1"><span>' + esc(n.full_name || '') + ' · ' + esc(timeLabel(n.created_at)) + '</span>'
            + (n.user_id === B.me || B.can.manage ? '<button class="btn btn-link btn-sm p-0 ms-auto text-danger" data-del-note="' + n.id + '">' + esc(T('delete')) + '</button>' : '') + '</div></div>';
        }).join('') || '<div class="small text-body-secondary text-center p-3">' + esc(T('no_notes')) + '</div>';
        h += '<div class="wa-section-title mt-3"><i class="bi bi-alarm"></i> ' + esc(T('followups')) + '<button class="btn btn-sm btn-link ms-auto p-0" id="waFollowBtn2">' + esc(T('add')) + '</button></div>';
        h += p.followups.map(function (f) {
          var late = parseDate(f.due_at) < new Date();
          return '<div class="wa-fu' + (late ? ' late' : '') + '"><div class="small fw-semibold"><i class="bi bi-calendar-event"></i> ' + esc(parseDate(f.due_at).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' })) + '</div>'
            + (f.note ? '<div class="small">' + esc(f.note) + '</div>' : '') + '<div class="d-flex gap-2 mt-1"><button class="btn btn-sm btn-success py-0" data-fu-done="' + f.id + '">' + esc(T('done')) + '</button>'
            + '<button class="btn btn-sm btn-light py-0" data-fu-cancel="' + f.id + '">' + esc(T('cancel')) + '</button></div></div>';
        }).join('') || '<div class="small text-body-secondary">' + esc(T('no_followups')) + '</div>';
        $('waInfoBody').innerHTML = h;
        return;
      }
      // Identité
      h += '<div class="wa-card wa-id-card text-center">' + avatar(cu ? cu.display : c.name).replace('wa-avatar', 'wa-avatar wa-avatar-lg') + '<div class="fw-bold mt-2">' + esc(cu ? cu.display : c.name) + '</div>'
        + '<div class="small text-body-secondary" dir="ltr">' + esc(c.phone) + '</div>' + (c.profile_name && cu ? '<div class="small text-body-secondary">WhatsApp : ' + esc(c.profile_name) + '</div>' : '');
      if (cu) {
        h += '<div class="small mt-1"><a href="' + esc(withId(B.urls.customer, cu.id)) + '" target="_blank"><i class="bi bi-box-arrow-up-right"></i> ' + esc(T('open_profile')) + ' ' + esc(cu.code) + '</a>'
          + (cu.email ? '<div class="text-truncate">' + esc(cu.email) + '</div>' : '') + (cu.city ? '<div>' + esc(cu.city) + '</div>' : '') + '</div>';
      } else {
        h += '<div class="alert alert-info small py-2 mt-2 mb-0 text-start">' + esc(T('unknown_contact')) + '</div>'
          + '<button class="btn btn-sm btn-primary mt-2 w-100" id="waLinkBtn"><i class="bi bi-person-plus"></i> ' + esc(T('customer_link')) + '</button>';
      }
      h += '</div>';
      // Tags
      h += '<div class="wa-card"><div class="wa-section-title"><i class="bi bi-tags"></i> ' + esc(T('tags')) + '</div><div class="d-flex flex-wrap gap-1">'
        + B.tags.map(function (t) {
          var on = p.tags.some(function (x) { return x.id === t.id; });
          return '<button class="wa-tag wa-tag-btn' + (on ? ' on' : '') + '" style="--c:' + esc(t.color) + '" data-tag="' + t.id + '"' + (B.can.reply ? '' : ' disabled') + '>' + (on ? '<i class="bi bi-check"></i> ' : '') + esc(t.name) + '</button>';
        }).join('') + '</div></div>';
      // Consentement
      var consentLbl = { unknown: T('consent_unknown'), opted_in: T('consent_in'), opted_out: T('consent_out') }[c.consent];
      h += '<div class="wa-card"><div class="wa-section-title"><i class="bi bi-shield-check"></i> ' + esc(T('consent')) + '</div>'
        + '<select class="form-select form-select-sm" id="waConsent"' + (B.can.reply ? '' : ' disabled') + '>'
        + ['unknown', 'opted_in', 'opted_out'].map(function (k) { return '<option value="' + k + '"' + (c.consent === k ? ' selected' : '') + '>' + esc({ unknown: T('consent_unknown'), opted_in: T('consent_in'), opted_out: T('consent_out') }[k]) + '</option>'; }).join('')
        + '</select><div class="form-text">' + esc(T('consent_help')) + '</div></div>';
      void consentLbl;
      if (cu) {
        var st = cu.stats;
        if (st) {
          h += '<div class="wa-kpis"><div><span>' + esc(T('balance')) + '</span><strong class="' + (st.balance > 0 ? 'text-danger' : 'text-success') + '">' + esc(money(st.balance)) + '</strong></div>'
            + '<div><span>' + esc(T('purchases')) + '</span><strong>' + esc(money(st.purchases)) + '</strong></div>'
            + '<div><span>' + esc(T('outstanding')) + '</span><strong>' + esc(money(st.outstanding)) + '</strong></div>'
            + '<div><span>' + esc(T('overdue')) + '</span><strong class="' + (st.overdue ? 'text-danger' : '') + '">' + st.overdue + '</strong></div></div>';
        }
        // Actions rapides
        h += '<div class="wa-card"><div class="wa-section-title"><i class="bi bi-lightning-charge"></i> ' + esc(T('quick_actions')) + '</div><div class="wa-actions-grid">'
          + (B.can.quotationsCreate ? '<a class="btn btn-sm btn-light" target="_blank" href="' + esc(join(B.urls.newQuotation, 'customer=' + cu.id + '&wa=' + c.id)) + '"><i class="bi bi-file-earmark-plus"></i> ' + esc(T('new_quotation')) + '</a>' : '')
          + (B.ai && B.can.quotationsCreate ? '<button class="btn btn-sm btn-light" data-ai-open><i class="bi bi-stars text-warning"></i> ' + esc(T('ai_quote')) + '</button>' : '')
          + '<a class="btn btn-sm btn-light" target="_blank" href="' + esc(withId(B.urls.customer, cu.id)) + '"><i class="bi bi-clock-history"></i> ' + esc(T('purchase_history')) + '</a>'
          + '</div></div>';
        if (p.quotations) {
          h += '<div class="wa-card"><div class="wa-section-title"><i class="bi bi-file-earmark-text"></i> ' + esc(T('quotations')) + '</div>' + (p.quotations.map(function (q) {
            var ex = (B.can.reply ? '<button class="btn btn-sm btn-success py-0" data-send-doc="quotation" data-doc="' + q.id + '"><i class="bi bi-whatsapp"></i> PDF</button>' : '')
              + (B.can.convert && ['draft', 'sent', 'pending', 'accepted'].indexOf(q.status) >= 0 ? '<button class="btn btn-sm btn-outline-primary py-0" data-convert="' + q.id + '"><i class="bi bi-arrow-right-circle"></i> ' + esc(T('to_order')) + '</button>' : '');
            return docRow('quotation', q, { badge: badge('quotation', q.status), extra: ex });
          }).join('') || '<div class="small text-body-secondary">—</div>') + '</div>';
          h += '<div class="wa-card"><div class="wa-section-title"><i class="bi bi-clipboard2-check"></i> ' + esc(T('active_orders')) + '</div>' + (p.orders.map(function (o) {
            var ex = B.can.reply ? '<button class="btn btn-sm btn-light py-0" data-draft="order" data-doc="' + o.id + '"><i class="bi bi-chat-text"></i> ' + esc(T('status_msg')) + '</button>'
              + '<button class="btn btn-sm btn-success py-0" data-send-doc="sales_order" data-doc="' + o.id + '"><i class="bi bi-whatsapp"></i> PDF</button>' : '';
            return docRow('order', o, { badge: badge('sales_order', o.status), extra: ex });
          }).join('') || '<div class="small text-body-secondary">—</div>') + '</div>';
        }
        if (p.production) {
          h += '<div class="wa-card"><div class="wa-section-title"><i class="bi bi-gear-wide-connected"></i> ' + esc(T('production')) + '</div>' + (p.production.map(function (o) {
            var ex = B.can.reply ? '<button class="btn btn-sm btn-light py-0" data-draft="production" data-doc="' + o.id + '"><i class="bi bi-chat-text"></i> ' + esc(T('status_msg')) + '</button>' : '';
            return docRow('production', { id: o.id, number: o.number, total: null }, { badge: badge('production', o.status), extra: '<div class="small text-truncate w-100">' + esc(o.title) + '</div>' + ex });
          }).join('') || '<div class="small text-body-secondary">—</div>') + '</div>';
        }
        if (p.invoices) {
          h += '<div class="wa-card"><div class="wa-section-title"><i class="bi bi-file-earmark-ruled"></i> ' + esc(T('invoices_payments')) + '</div>' + (p.invoices.map(function (i) {
            var ex = '<span class="small ' + (+i.balance_due > 0 ? 'text-danger fw-semibold' : 'text-success') + '">' + esc(+i.balance_due > 0 ? T('due') + ' ' + money(i.balance_due) : T('paid')) + '</span>'
              + (B.can.reply ? '<button class="btn btn-sm btn-light py-0" data-draft="payment" data-doc="' + i.id + '"><i class="bi bi-chat-text"></i> ' + esc(T('payment_msg')) + '</button>'
                + '<button class="btn btn-sm btn-success py-0" data-send-doc="invoice" data-doc="' + i.id + '"><i class="bi bi-whatsapp"></i> PDF</button>' : '');
            return docRow('invoice', i, { badge: badge('invoice', i.status), extra: ex });
          }).join('') || '<div class="small text-body-secondary">—</div>') + '</div>';
        }
        if (p.sales && p.sales.length) {
          h += '<div class="wa-card"><div class="wa-section-title"><i class="bi bi-receipt"></i> ' + esc(T('recent_sales')) + '</div>' + p.sales.map(function (s) {
            return '<div class="wa-doc-row"><a href="' + esc(withId(B.urls.sale, s.id)) + '" target="_blank">' + esc(s.number || '#' + s.id) + '</a><span class="small text-body-secondary ms-2">' + esc(timeLabel(s.sale_date)) + '</span><span class="ms-auto small fw-semibold">' + esc(money(s.total)) + '</span></div>';
          }).join('') + '</div>';
        }
        if (B.can.reply) { h += '<button class="btn btn-sm btn-link text-body-secondary w-100" id="waUnlinkBtn">' + esc(T('unlink')) + '</button>'; }
      }
      $('waInfoBody').innerHTML = h;
    };
    $('waInfoBody').addEventListener('click', function (e) {
      var b, id = S.conv && S.conv.id; if (!id) { return; }
      if ((b = e.target.closest('[data-tag]'))) {
        var cur = S.panel.tags.map(function (t) { return t.id; }), t = +b.dataset.tag;
        var next = cur.indexOf(t) >= 0 ? cur.filter(function (x) { return x !== t; }) : cur.concat([t]);
        api(convUrl(id, 'tags'), { tags: next.length ? next : [''] }).then(function () { loadPanel(); loadList(); }).catch(fail);
      } else if ((b = e.target.closest('[data-send-doc]'))) {
        b.disabled = true;
        api(convUrl(id, 'send-document'), { type: b.dataset.sendDoc, doc_id: b.dataset.doc }).then(function (r) {
          toast(r.message || T('doc_sent'), r.message ? 'warning' : 'success'); poll(true); loadPanel();
        }).catch(function (er) { fail(er); poll(true); }).finally(function () { b.disabled = false; });
      } else if ((b = e.target.closest('[data-convert]'))) {
        if (!confirm(T('confirm_convert'))) { return; }
        api(convUrl(id, 'convert-quotation'), { quotation_id: b.dataset.convert }).then(function (r) {
          toast(T('converted'), 'success'); loadPanel(); window.open(r.url, '_blank');
        }).catch(fail);
      } else if ((b = e.target.closest('[data-draft]'))) {
        api(join(convUrl(id, 'draft-text'), qs({ kind: b.dataset.draft, doc_id: b.dataset.doc })), null, true).then(function (r) {
          if (text) { text.value = r.text; autosize(); text.focus(); }
          toast(T('draft_ready'), 'info');
        }).catch(fail);
      } else if ((b = e.target.closest('[data-del-note]'))) {
        if (!confirm(T('confirm_delete'))) { return; }
        api(convUrl(id, 'notes/' + b.dataset.delNote + '/delete')).then(loadPanel).catch(fail);
      } else if ((b = e.target.closest('[data-fu-done]')) || (b = e.target.closest('[data-fu-cancel]'))) {
        var fid = b.dataset.fuDone || b.dataset.fuCancel;
        api(convUrl(id, 'followups/' + fid + '/done'), { status: b.dataset.fuDone ? 'done' : 'cancelled' }).then(function () { loadPanel(); loadList(); }).catch(fail);
      } else if (e.target.closest('#waFollowBtn2')) {
        openFollow();
      } else if (e.target.closest('#waLinkBtn')) {
        $('waLinkQ') && ($('waLinkQ').value = ''); $('waLinkRes') && ($('waLinkRes').innerHTML = '');
        var f = $('waCreateCust'); if (f) { f.reset(); f.full_name.value = S.conv.profile_name || ''; }
        modal('waCustModal').show();
      } else if (e.target.closest('#waUnlinkBtn')) {
        if (!confirm(T('confirm_unlink'))) { return; }
        api(convUrl(id, 'customer'), { customer_id: '' }).then(function () { loadPanel(); loadList(); }).catch(fail);
      } else if (e.target.closest('[data-ai-open]')) {
        runAi();
      }
    });
    $('waInfoBody').addEventListener('submit', function (e) {
      if (e.target.id !== 'waNoteForm') { return; }
      e.preventDefault();
      api(convUrl(S.conv.id, 'notes'), { body: e.target.body.value }).then(function () { toast(T('note_saved'), 'success'); loadPanel(); }).catch(fail);
    });
    $('waInfoBody').addEventListener('change', function (e) {
      if (e.target.id !== 'waConsent') { return; }
      api(convUrl(S.conv.id, 'consent'), { consent: e.target.value }).then(function () { toast(T('consent_saved'), 'success'); loadPanel(); }).catch(fail);
    });

    /* ------------------------------------------------------------------ Recherche de clients (lier / nouvelle conversation) */
    var lookup = function (input, out, onPick) {
      if (!input) { return; }
      var timer;
      input.addEventListener('input', function () {
        clearTimeout(timer);
        var q = input.value.trim(); if (q.length < 2) { out.innerHTML = ''; return; }
        timer = setTimeout(function () {
          api(join(B.urls.customers, 'q=' + encodeURIComponent(q)), null, true).then(function (r) {
            out.innerHTML = r.items.filter(function (c) { return c.code; }).map(function (c) {
              return '<button type="button" class="list-group-item list-group-item-action" data-cid="' + c.id + '"><span class="fw-semibold">' + esc(c.name) + '</span> <span class="small text-body-secondary">' + esc(c.code) + ' · ' + esc(c.detail) + '</span></button>';
            }).join('') || '<div class="small text-body-secondary p-2">—</div>';
          }).catch(fail);
        }, 250);
      });
      out.addEventListener('click', function (e) { var b = e.target.closest('[data-cid]'); if (b) { onPick(+b.dataset.cid); } });
    };
    lookup($('waLinkQ'), $('waLinkRes'), function (cid) {
      api(convUrl(S.conv.id, 'customer'), { customer_id: cid }).then(function () { modal('waCustModal').hide(); toast(T('linked'), 'success'); loadPanel(); loadList(); }).catch(fail);
    });
    $('waCreateCust') && $('waCreateCust').addEventListener('submit', function (e) {
      e.preventDefault();
      api(convUrl(S.conv.id, 'customer/create'), new FormData(this)).then(function () { modal('waCustModal').hide(); toast(T('customer_created'), 'success'); loadPanel(); loadList(); }).catch(fail);
    });
    var startConv = function (data) {
      return api(B.urls.start, data).then(function (r) { modal('waNewModal').hide(); return loadList().then(function () { openConv(r.id); }); }).catch(fail);
    };
    lookup($('waNewCustomerQ'), $('waNewCustomerRes'), function (cid) { startConv({ customer_id: cid }); });
    $('waNewBtn') && $('waNewBtn').addEventListener('click', function () { $('waNewPhone').value = ''; modal('waNewModal').show(); });
    $('waNewGo').addEventListener('click', function () { startConv({ phone: $('waNewPhone').value }); });

    /* ------------------------------------------------------------------ Relances et historique */
    var openFollow = function () {
      var d = new Date(Date.now() + 86400000); d.setHours(10, 0, 0, 0);
      $('waFuDate').value = new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); $('waFuNote').value = '';
      modal('waFollowModal').show();
    };
    $('waFollowBtn').addEventListener('click', openFollow);
    document.querySelectorAll('[data-fu]').forEach(function (b) {
      b.addEventListener('click', function () {
        var v = b.dataset.fu, d = new Date();
        if (v === '2h') { d = new Date(Date.now() + 7200000); } else { d.setDate(d.getDate() + parseInt(v, 10)); d.setHours(10, 0, 0, 0); }
        $('waFuDate').value = new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
      });
    });
    $('waFuSave').addEventListener('click', function () {
      api(convUrl(S.conv.id, 'followups'), { due_at: $('waFuDate').value.replace('T', ' '), note: $('waFuNote').value }).then(function () {
        modal('waFollowModal').hide(); toast(T('followup_saved'), 'success'); loadPanel();
      }).catch(fail);
    });
    $('waHistoryBtn').addEventListener('click', function () {
      api(convUrl(S.conv.id, 'history'), null, true).then(function (r) {
        $('waHistList').innerHTML = r.items.map(function (e) {
          return '<li class="list-group-item"><div class="d-flex"><span class="fw-semibold">' + esc(e.details || e.action) + '</span><span class="ms-auto text-body-secondary">' + esc(parseDate(e.at).toLocaleString(locale, { dateStyle: 'short', timeStyle: 'short' })) + '</span></div><div class="text-body-secondary">' + esc(e.user) + '</div></li>';
        }).join('') || '<li class="list-group-item text-body-secondary">—</li>';
        modal('waHistModal').show();
      }).catch(fail);
    });

    /* ------------------------------------------------------------------ Assistant IA (propositions uniquement) */
    var runAi = function () {
      if (!S.conv) { return; }
      var btn = $('waAiBtn'); if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }
      api(convUrl(S.conv.id, 'ai/analyze')).then(function (r) {
        S.analysis = r.analysis; renderAi(); modal('waAiModal').show();
      }).catch(fail).finally(function () { if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-stars"></i>'; } });
    };
    $('waAiBtn') && $('waAiBtn').addEventListener('click', runAi);
    var renderAi = function () {
      var a = S.analysis, h = '';
      h += '<div class="d-flex flex-wrap gap-2 mb-2"><span class="badge text-bg-primary fs-6">' + esc(a.intent_label) + '</span><span class="badge text-bg-light border">' + esc(T('lang_' + a.language)) + '</span>'
        + '<span class="badge ' + (a.urgency === 'high' ? 'text-bg-danger' : 'text-bg-light border') + '">' + esc(T('urgency_' + a.urgency)) + '</span>'
        + (a.deadline ? '<span class="badge text-bg-light border"><i class="bi bi-calendar"></i> ' + esc(a.deadline) + '</span>' : '') + '</div>';
      h += '<p class="mb-3">' + esc(a.summary) + '</p>';
      if (a.missing_info && a.missing_info.length) { h += '<div class="alert alert-warning small py-2"><strong>' + esc(T('ai_missing')) + '</strong> ' + a.missing_info.map(esc).join(' · ') + '</div>'; }
      h += '<h6 class="fw-bold">' + esc(T('ai_items')) + '</h6>';
      h += (a.suggestions || []).map(function (s, i) {
        var r = s.request;
        var spec = [r.product, r.quantity ? r.quantity + ' ex.' : '', r.width_cm && r.height_cm ? r.width_cm + ' × ' + r.height_cm + ' cm' : '', r.material, r.finishing].filter(Boolean).join(' · ');
        var opts = s.products.map(function (p, j) {
          return '<label class="wa-ai-prod"><input type="radio" class="form-check-input" name="aip' + i + '" value="' + p.id + '"' + (j === 0 ? ' checked' : '') + '> <span class="fw-semibold">' + esc(p.name) + '</span> <span class="small text-body-secondary">' + esc(p.code) + '</span>'
            + '<span class="ms-auto small">' + (p.price != null ? esc(money(p.price)) + ' HT / ' + esc(p.unit || 'u') : '') + '</span></label>';
        }).join('');
        return '<div class="wa-card mb-2" data-ai-line="' + i + '"><div class="small fw-semibold mb-1"><i class="bi bi-box"></i> ' + esc(spec || T('ai_unspecified')) + '</div>'
          + (opts ? opts + '<label class="wa-ai-prod"><input type="radio" class="form-check-input" name="aip' + i + '" value=""> <span class="text-body-secondary">' + esc(T('ai_skip')) + '</span></label>' : '<div class="small text-body-secondary">' + esc(T('ai_no_product')) + '</div>')
          + '<div class="row g-1 mt-1"><div class="col"><input class="form-control form-control-sm" data-f="quantity" type="number" min="0" step="any" value="' + (r.quantity || 1) + '" title="' + esc(T('qty')) + '"></div>'
          + '<div class="col"><input class="form-control form-control-sm" data-f="width" type="number" min="0" step="any" value="' + (r.width_cm || '') + '" placeholder="L cm"></div>'
          + '<div class="col"><input class="form-control form-control-sm" data-f="height" type="number" min="0" step="any" value="' + (r.height_cm || '') + '" placeholder="H cm"></div></div></div>';
      }).join('') || '<div class="small text-body-secondary">—</div>';
      h += '<h6 class="fw-bold mt-3">' + esc(T('ai_reply')) + '</h6><textarea class="form-control" id="waAiReply" rows="3">' + esc(a.suggested_reply) + '</textarea>';
      $('waAiBody').innerHTML = h;
      $('waAiQuote').classList.toggle('d-none', !B.can.quotationsCreate || !(a.suggestions || []).some(function (s) { return s.products.length; }));
    };
    $('waAiUseReply').addEventListener('click', function () {
      if (text) { text.value = $('waAiReply').value; autosize(); }
      modal('waAiModal').hide(); text && text.focus();
      toast(T('ai_review'), 'info');
    });
    $('waAiQuote').addEventListener('click', function () {
      if (!S.panel || !S.panel.customer) { toast(T('ai_need_customer'), 'warning'); return; }
      var lines = [];
      document.querySelectorAll('[data-ai-line]').forEach(function (card) {
        var sel = card.querySelector('input[type=radio]:checked'); if (!sel || !sel.value) { return; }
        var g = function (f) { var x = card.querySelector('[data-f="' + f + '"]'); return x ? x.value : ''; };
        lines.push({ product_id: sel.value, quantity: g('quantity'), width: g('width'), height: g('height') });
      });
      if (!lines.length) { toast(T('ai_pick'), 'warning'); return; }
      var btn = this; btn.disabled = true;
      api(convUrl(S.conv.id, 'ai/quotation'), { lines: lines }).then(function (r) {
        modal('waAiModal').hide(); toast(T('ai_quote_created'), 'success'); loadPanel(); window.open(r.url, '_blank');
      }).catch(fail).finally(function () { btn.disabled = false; });
    });

    /* ------------------------------------------------------------------ Disponibilité de l'agent */
    var saveMe = function () { api(B.urls.me, { is_available: $('waAvailable').checked ? 1 : 0, signature: $('waSignature').value }).then(function () { toast(T('saved'), 'success'); }).catch(fail); };
    $('waAvailable').addEventListener('change', saveMe);
    $('waSignature').addEventListener('change', saveMe);

    /* ------------------------------------------------------------------ Interrogation périodique */
    var poll = function (force) {
      if (S.polling && !force) { return Promise.resolve(); }
      S.polling = true;
      var q = { conv: S.conv ? S.conv.id : '', after: S.lastMsgId || 0 };
      return api(join(B.urls.poll, qs(q)), null, true).then(function (r) {
        setUnread(r.unread_total);
        if (r.stamp !== S.stamp) { S.stamp = r.stamp; loadList(); }
        if (r.conv_gone && S.conv) { toast(T('conv_gone'), 'warning'); closeConv(); return; }
        if (S.conv && r.messages && r.messages.length) {
          var hadIn = r.messages.some(function (m) { return m.dir === 'in'; });
          appendMessages(r.messages, false); scrollBottom(!hadIn);
          if (hadIn) { loadPanel(); if (document.hidden) { beep(); } }
        }
        (r.statuses || []).forEach(function (s) {
          var m = S.msgs[s.id];
          if (m && (m.status !== s.status || (m.media && s.media_ready && !m.media.ready))) {
            if (m.media && s.media_ready) { m.media.ready = true; }
            m.error = s.error; m.status = s.status; m.queued_retry = s.status === 'queued' && m.queued_retry; updateMsg(m);
          }
        });
      }).catch(function () { /* réseau : nouvel essai au prochain cycle */ }).finally(function () { S.polling = false; });
    };
    var beep = function () {
      try {
        var ctx = new (window.AudioContext || window.webkitAudioContext)(), o = ctx.createOscillator(), g = ctx.createGain();
        o.frequency.value = 880; g.gain.value = 0.05; o.connect(g); g.connect(ctx.destination); o.start(); o.stop(ctx.currentTime + 0.12);
      } catch (e) { /* pas de son */ }
    };
    setInterval(function () { if (!document.hidden || Math.random() < 0.34) { poll(); } }, B.poll * 1000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(true); } });

    /* ------------------------------------------------------------------ Clavier */
    document.addEventListener('keydown', function (e) {
      var tag = (e.target.tagName || '').toLowerCase(), typing = tag === 'input' || tag === 'textarea' || tag === 'select';
      if (e.key === '/' && !typing) { e.preventDefault(); $('waSearch').focus(); return; }
      if (e.key === 'Escape') {
        if (S.replyTo) { $('waReplyCancel').click(); return; }
        if (!document.querySelector('.modal.show')) { if (shell.classList.contains('wa-info-open')) { shell.classList.remove('wa-info-open'); } else if (S.conv) { closeConv(); } }
        return;
      }
      if (e.altKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
        e.preventDefault();
        var i = S.conv ? S.list.findIndex(function (c) { return c.id === S.conv.id; }) : -1;
        var n = S.list[e.key === 'ArrowDown' ? Math.min(S.list.length - 1, i + 1) : Math.max(0, i - 1)];
        if (n) { openConv(n.id); var el = $('waConvList').querySelector('[data-id="' + n.id + '"]'); el && el.scrollIntoView({ block: 'nearest' }); }
      }
    });
    $('waConvList').addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { var f = document.activeElement.closest('.wa-conv'); if (f) { openConv(+f.dataset.id); } }
    });

    /* ------------------------------------------------------------------ Démarrage */
    loadList().then(function () {
      if (B.openId) { openConv(B.openId); }
      else if (B.start.phone || B.start.customer) { startConv({ phone: B.start.phone || '', customer_id: B.start.customer || '' }); }
      if (window.matchMedia('(max-width: 1279.98px)').matches) { shell.classList.add('wa-info-hidden'); }
    });
    poll(true);
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
