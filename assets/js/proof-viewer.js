/**
 * HO CREATIVE — CLIENT PROOF APPROVAL PRO : visionneuse d'épreuves (équipe et portail client).
 *  - Aperçu fidèle : pdf.js (PDF, toutes les pages), UTIF (TIFF), image (PNG / JPG / SVG affiché comme image, sans script).
 *  - Zoom, ajustement, déplacement, pages, plein écran, onglets de fichiers.
 *  - Annotations : épingle, rectangle, surlignage, flèche ; coordonnées normalisées (0–1) par page et par version.
 *  - Comparaison de deux versions : côte à côte ou rideau (curseur).
 * Configuration : JSON dans data-config (versions, fichiers, annotations, URL de commentaire, CDN, libellés).
 */
(function () {
  'use strict';

  var loaded = {};
  function loadScript(src) {
    if (!loaded[src]) {
      loaded[src] = new Promise(function (ok, ko) {
        var s = document.createElement('script');
        s.src = src; s.async = true; s.onload = ok; s.onerror = function () { ko(new Error('script ' + src)); };
        document.head.appendChild(s);
      });
    }
    return loaded[src];
  }

  function el(tag, cls, html) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (html !== undefined) { e.innerHTML = html; }
    return e;
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  var SVGNS = 'http://www.w3.org/2000/svg';
  function svg(tag, attrs) {
    var e = document.createElementNS(SVGNS, tag);
    Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
    return e;
  }

  function Viewer(root) {
    var cfg = JSON.parse(root.getAttribute('data-config') || '{}');
    var L = function (k) { return (cfg.i18n && cfg.i18n['cp.js.' + k]) || k; };
    var self = this;
    var state = {
      version: cfg.version || (cfg.versions.length ? cfg.versions[cfg.versions.length - 1].id : 0),
      fileIdx: 0, page: 1, zoom: 1, tool: 'select', color: '#e11d48',
      compare: null, compareMode: 'side', slider: 50, showResolved: true, draft: null
    };
    var docs = {}; // cache des documents (pdf.js / images / TIFF) par URL
    var stage = root.querySelector('[data-pv-stage]');
    var bar = root.querySelector('[data-pv-bar]');
    var status = root.querySelector('[data-pv-status]');
    var pop = null;

    function version(id) { for (var i = 0; i < cfg.versions.length; i++) { if (cfg.versions[i].id === id) { return cfg.versions[i]; } } return null; }
    function curVersion() { return version(state.version) || cfg.versions[cfg.versions.length - 1]; }
    function curFile() { var v = curVersion(); return v && v.files[state.fileIdx] ? v.files[state.fileIdx] : (v && v.files[0]) || null; }
    function editable() { return cfg.canAnnotate && !state.compare && curVersion() && curVersion().id === cfg.version && cfg.version > 0; }

    /* ------------------------------------------------------------------ Chargement des fichiers */

    function load(file) {
      if (docs[file.url]) { return docs[file.url]; }
      var p;
      if (file.type === 'pdf') {
        p = loadScript(cfg.pdfjs).then(function () {
          var lib = window.pdfjsLib;
          lib.GlobalWorkerOptions.workerSrc = cfg.pdfjsWorker;
          return lib.getDocument({ url: file.url, withCredentials: true, isEvalSupported: false }).promise;
        }).then(function (pdf) { return { kind: 'pdf', pdf: pdf, pages: pdf.numPages }; });
      } else if (file.type === 'tiff') {
        p = Promise.all([loadScript(cfg.pako), loadScript(cfg.utif)]).then(function () {
          return fetch(file.url, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.arrayBuffer(); });
        }).then(function (buf) {
          var ifds = window.UTIF.decode(buf);
          window.UTIF.decodeImage(buf, ifds[0]);
          var rgba = window.UTIF.toRGBA8(ifds[0]);
          var c = document.createElement('canvas');
          c.width = ifds[0].width; c.height = ifds[0].height;
          c.getContext('2d').putImageData(new ImageData(new Uint8ClampedArray(rgba.buffer), c.width, c.height), 0, 0);
          return { kind: 'img', img: c, w: c.width, h: c.height, pages: 1 };
        });
      } else {
        p = new Promise(function (ok, ko) {
          var im = new Image();
          im.onload = function () {
            var w = im.naturalWidth || file.w || 1000, h = im.naturalHeight || file.h || 1000;
            ok({ kind: 'img', img: im, w: w, h: h, pages: 1 });
          };
          im.onerror = function () { ko(new Error('image')); };
          im.src = file.url;
        });
      }
      docs[file.url] = p;
      return p;
    }

    /** Dessine une page dans un canevas ; retourne {w, h} (taille CSS). */
    function draw(file, page, canvas, maxW) {
      return load(file).then(function (d) {
        var dpr = Math.min(3, window.devicePixelRatio || 1);
        var ctx = canvas.getContext('2d');
        if (d.kind === 'pdf') {
          var n = Math.max(1, Math.min(d.pages, page));
          return d.pdf.getPage(n).then(function (pg) {
            var vp1 = pg.getViewport({ scale: 1 });
            var scale = (maxW / vp1.width) * state.zoom;
            var vp = pg.getViewport({ scale: scale * dpr });
            canvas.width = Math.round(vp.width); canvas.height = Math.round(vp.height);
            canvas.style.width = Math.round(vp.width / dpr) + 'px'; canvas.style.height = Math.round(vp.height / dpr) + 'px';
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
            return pg.render({ canvasContext: ctx, viewport: vp }).promise.then(function () { return { w: vp.width / dpr, h: vp.height / dpr, pages: d.pages }; });
          });
        }
        var k = (maxW / d.w) * state.zoom;
        var w = d.w * k, h = d.h * k;
        canvas.width = Math.max(1, Math.round(w * dpr)); canvas.height = Math.max(1, Math.round(h * dpr));
        canvas.style.width = Math.round(w) + 'px'; canvas.style.height = Math.round(h) + 'px';
        // Damier : la transparence des PNG reste visible
        var t = 10 * dpr;
        for (var y = 0; y < canvas.height; y += t) {
          for (var x = 0; x < canvas.width; x += t) {
            ctx.fillStyle = ((x / t + y / t) % 2) ? '#eceef1' : '#ffffff';
            ctx.fillRect(x, y, t, t);
          }
        }
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(d.img, 0, 0, canvas.width, canvas.height);
        return { w: w, h: h, pages: 1 };
      });
    }

    /* ------------------------------------------------------------------ Rendu */

    function pageBox(file, page, opts) {
      var box = el('div', 'pv-page');
      var cv = el('canvas', 'pv-canvas');
      box.appendChild(cv);
      var layer = el('div', 'pv-layer');
      box.appendChild(layer);
      if (opts && opts.label) {
        box.appendChild(el('div', 'pv-tag', esc(opts.label)));
      }
      return { box: box, canvas: cv, layer: layer };
    }

    function availableWidth(cols) {
      var w = stage.clientWidth - 32;
      return Math.max(160, (cols > 1 ? (w - 16) / cols : w));
    }

    var renderSeq = 0;
    function render() {
      var seq = ++renderSeq;
      closePop();
      var v = curVersion();
      var f = curFile();
      stage.innerHTML = '';
      if (!v || !f) {
        stage.appendChild(el('div', 'pv-empty', '<i class="bi bi-image"></i><div>' + esc(L('no_files')) + '</div>'));
        updateBar(1);
        return;
      }
      var inner = el('div', 'pv-inner' + (state.compare ? ' pv-compare pv-compare-' + state.compareMode : ''));
      stage.appendChild(inner);
      setStatus(L('loading'));
      var cv = version(state.compare);
      var cf = cv ? (cv.files[state.fileIdx] || cv.files[0]) : null;
      var cols = state.compare && state.compareMode === 'side' ? 2 : 1;
      var maxW = availableWidth(cols);
      var main = pageBox(f, state.page, state.compare ? { label: 'V' + v.no } : null);
      var jobs = [];
      if (state.compare && cf) {
        var other = pageBox(cf, state.page, { label: 'V' + cv.no });
        if (state.compareMode === 'side') {
          inner.appendChild(other.box);
          inner.appendChild(main.box);
          jobs.push(draw(cf, state.page, other.canvas, maxW));
          jobs.push(draw(f, state.page, main.canvas, maxW));
        } else {
          // Rideau : la version comparée est dessinée sous la version courante, découpée par le curseur
          var wrap = el('div', 'pv-curtain');
          wrap.appendChild(other.box);
          main.box.classList.add('pv-top');
          wrap.appendChild(main.box);
          var handle = el('input', 'pv-slider');
          handle.type = 'range'; handle.min = 0; handle.max = 100; handle.value = state.slider;
          handle.setAttribute('aria-label', L('curtain'));
          handle.addEventListener('input', function () { state.slider = +handle.value; clip(); });
          wrap.appendChild(handle);
          inner.appendChild(wrap);
          var clip = function () {
            main.box.style.clipPath = 'inset(0 0 0 ' + state.slider + '%)';
            if (cfg.dir === 'rtl') { main.box.style.clipPath = 'inset(0 ' + state.slider + '% 0 0)'; }
          };
          clip();
          jobs.push(draw(cf, state.page, other.canvas, maxW));
          jobs.push(draw(f, state.page, main.canvas, maxW));
        }
      } else {
        inner.appendChild(main.box);
        jobs.push(draw(f, state.page, main.canvas, maxW));
      }
      Promise.all(jobs).then(function (res) {
        if (seq !== renderSeq) { return; }
        var r = res[res.length - 1];
        if (state.page > r.pages) { state.page = r.pages; }
        state.pages = r.pages;
        updateBar(r.pages);
        drawAnnotations(main.layer, v.id, f.id, state.page);
        if (!state.compare) { bindDrawing(main.layer, f); }
        setStatus('');
        maybeThumb(f, main.canvas);
        if (pendingFocus) { var a = pendingFocus; pendingFocus = null; flash(a); }
      }).catch(function (e) {
        if (seq !== renderSeq) { return; }
        stage.innerHTML = '';
        stage.appendChild(el('div', 'pv-empty text-danger', '<i class="bi bi-exclamation-triangle"></i><div>' + esc(L('load_error')) + '</div><small>' + esc(e && e.message || '') + '</small>'));
        setStatus('');
      });
    }

    function setStatus(s) { if (status) { status.textContent = s; status.hidden = !s; } }

    function updateBar(pages) {
      var lab = root.querySelector('[data-pv-pagelabel]');
      if (lab) { lab.textContent = state.page + ' / ' + pages; }
      root.querySelectorAll('[data-pv-page]').forEach(function (b) {
        var d = +b.getAttribute('data-pv-page');
        b.disabled = (d < 0 && state.page <= 1) || (d > 0 && state.page >= pages);
      });
      var z = root.querySelector('[data-pv-zoomlabel]');
      if (z) { z.textContent = Math.round(state.zoom * 100) + ' %'; }
      root.querySelectorAll('[data-pv-tool]').forEach(function (b) {
        b.classList.toggle('active', b.getAttribute('data-pv-tool') === state.tool);
        b.disabled = b.getAttribute('data-pv-tool') !== 'select' && !editable();
      });
      root.querySelectorAll('[data-pv-file]').forEach(function (b) {
        b.classList.toggle('active', +b.getAttribute('data-pv-file') === state.fileIdx);
      });
      stage.classList.toggle('pv-drawing', state.tool !== 'select' && editable());
    }

    function fileTabs() {
      var box = root.querySelector('[data-pv-files]');
      if (!box) { return; }
      var v = curVersion();
      box.innerHTML = '';
      (v ? v.files : []).forEach(function (f, i) {
        var b = el('button', 'btn btn-sm btn-outline-secondary pv-filetab', '<i class="bi ' + (f.type === 'pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image') + '"></i> <span>' + esc(f.name) + '</span>');
        b.type = 'button';
        b.setAttribute('data-pv-file', i);
        b.title = f.name;
        b.addEventListener('click', function () { state.fileIdx = i; state.page = 1; render(); });
        box.appendChild(b);
      });
      box.hidden = !v || v.files.length < 2;
      var dl = root.querySelector('[data-pv-download]');
      if (dl) {
        var f = curFile();
        dl.hidden = !(cfg.download && f);
        if (f) { dl.href = f.url + (f.url.indexOf('?') >= 0 ? '&' : '?') + 'dl=1'; }
      }
    }

    /* ------------------------------------------------------------------ Annotations */

    function visibleAnns(versionId, fileId, page) {
      return (cfg.annotations || []).filter(function (a) {
        return a.version === versionId && a.file === fileId && a.page === page && (state.showResolved || a.status !== 'resolved');
      });
    }

    function drawAnnotations(layer, versionId, fileId, page) {
      layer.innerHTML = '';
      var s = svg('svg', { class: 'pv-svg', viewBox: '0 0 1000 1000', preserveAspectRatio: 'none' });
      var defs = svg('defs');
      layer.appendChild(s);
      s.appendChild(defs);
      var list = visibleAnns(versionId, fileId, page);
      var n = 0;
      list.forEach(function (a) {
        n++;
        var num = annNumber(a);
        var resolved = a.status === 'resolved';
        if (a.kind === 'rect' || a.kind === 'highlight') {
          var x = Math.min(a.x, a.x + (a.w || 0)), y = Math.min(a.y, a.y + (a.h || 0));
          var r = svg('rect', { x: x * 1000, y: y * 1000, width: Math.abs(a.w || 0) * 1000, height: Math.abs(a.h || 0) * 1000, 'vector-effect': 'non-scaling-stroke',
            class: 'pv-shape pv-' + a.kind + (resolved ? ' pv-resolved' : ''), stroke: a.color, fill: a.kind === 'highlight' ? a.color : 'transparent', 'data-ann': a.id });
          s.appendChild(r);
        } else if (a.kind === 'arrow') {
          var id = 'pvh' + a.id;
          var m = svg('marker', { id: id, viewBox: '0 0 10 10', refX: 9, refY: 5, markerWidth: 7, markerHeight: 7, orient: 'auto-start-reverse' });
          m.appendChild(svg('path', { d: 'M0,0 L10,5 L0,10 z', fill: a.color }));
          defs.appendChild(m);
          s.appendChild(svg('line', { x1: a.x * 1000, y1: a.y * 1000, x2: (a.x + (a.w || 0)) * 1000, y2: (a.y + (a.h || 0)) * 1000, stroke: a.color, 'stroke-width': 3,
            'vector-effect': 'non-scaling-stroke', 'marker-end': 'url(#' + id + ')', class: 'pv-shape pv-arrow' + (resolved ? ' pv-resolved' : ''), 'data-ann': a.id }));
        }
        // Repère numéroté (toutes les formes) : clic → commentaire
        var pin = el('button', 'pv-pin' + (resolved ? ' pv-resolved' : ''), String(num));
        pin.type = 'button';
        pin.style.left = (a.x * 100) + '%';
        pin.style.top = (a.y * 100) + '%';
        pin.style.setProperty('--pv-c', a.color);
        pin.setAttribute('data-ann', a.id);
        pin.title = (a.author ? a.author + ' — ' : '') + a.body;
        pin.addEventListener('click', function (ev) { ev.stopPropagation(); select(a); });
        layer.appendChild(pin);
      });
      s.querySelectorAll('[data-ann]').forEach(function (shape) {
        shape.addEventListener('click', function (ev) {
          ev.stopPropagation();
          var a = findAnn(+shape.getAttribute('data-ann'));
          if (a) { select(a); }
        });
      });
      var cnt = root.querySelector('[data-pv-anncount]');
      if (cnt) { cnt.textContent = String(n); }
    }

    function annNumber(a) {
      var list = (cfg.annotations || []).filter(function (x) { return x.version === a.version; });
      for (var i = 0; i < list.length; i++) { if (list[i].id === a.id) { return i + 1; } }
      return '•';
    }
    function findAnn(id) { for (var i = 0; i < (cfg.annotations || []).length; i++) { if (cfg.annotations[i].id === id) { return cfg.annotations[i]; } } return null; }

    function select(a) {
      root.querySelectorAll('.pv-pin.is-active,.pv-shape.is-active').forEach(function (e) { e.classList.remove('is-active'); });
      root.querySelectorAll('[data-ann="' + a.id + '"]').forEach(function (e) { e.classList.add('is-active'); });
      var c = document.getElementById('cpc-' + a.comment);
      if (c) {
        document.querySelectorAll('.cp-comment.is-focus').forEach(function (x) { x.classList.remove('is-focus'); });
        c.classList.add('is-focus');
        c.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    }

    var pendingFocus = null;
    /** Affiche une annotation (clic dans la liste des commentaires). */
    function focus(annId) {
      var a = findAnn(annId);
      if (!a) { return; }
      var v = version(a.version);
      if (!v) { return; }
      var idx = 0;
      v.files.forEach(function (f, i) { if (f.id === a.file) { idx = i; } });
      state.compare = null;
      syncCompareUi();
      if (state.version !== a.version || state.fileIdx !== idx || state.page !== a.page) {
        state.version = a.version; state.fileIdx = idx; state.page = a.page;
        pendingFocus = a;
        syncVersionUi();
        fileTabs();
        render();
      } else {
        flash(a);
      }
      root.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    function flash(a) {
      select(a);
      var pin = stage.querySelector('.pv-pin[data-ann="' + a.id + '"]');
      if (pin) {
        pin.classList.remove('pv-blink'); void pin.offsetWidth; pin.classList.add('pv-blink');
        pin.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
      }
    }

    /** Dessin d'une nouvelle annotation (outil actif). */
    function bindDrawing(layer, file) {
      if (!editable()) { return; }
      var start = null, ghost = null, gsvg = null;
      function pos(ev) {
        var r = layer.getBoundingClientRect();
        return { x: Math.max(0, Math.min(1, (ev.clientX - r.left) / r.width)), y: Math.max(0, Math.min(1, (ev.clientY - r.top) / r.height)) };
      }
      layer.addEventListener('pointerdown', function (ev) {
        if (state.tool === 'select' || ev.button > 0) { return; }
        ev.preventDefault();
        closePop();
        start = pos(ev);
        if (state.tool === 'pin') {
          openPop(layer, file, { kind: 'pin', x: start.x, y: start.y });
          start = null;
          return;
        }
        layer.setPointerCapture(ev.pointerId);
        gsvg = layer.querySelector('svg.pv-svg');
        ghost = state.tool === 'arrow'
          ? svg('line', { x1: start.x * 1000, y1: start.y * 1000, x2: start.x * 1000, y2: start.y * 1000, stroke: state.color, 'stroke-width': 3, 'vector-effect': 'non-scaling-stroke', class: 'pv-ghost' })
          : svg('rect', { x: start.x * 1000, y: start.y * 1000, width: 0, height: 0, stroke: state.color, fill: state.tool === 'highlight' ? state.color : 'transparent', 'vector-effect': 'non-scaling-stroke',
            class: 'pv-ghost pv-' + state.tool });
        gsvg.appendChild(ghost);
      });
      layer.addEventListener('pointermove', function (ev) {
        if (!start || !ghost) { return; }
        var p = pos(ev);
        if (state.tool === 'arrow') {
          ghost.setAttribute('x2', p.x * 1000); ghost.setAttribute('y2', p.y * 1000);
        } else {
          ghost.setAttribute('x', Math.min(start.x, p.x) * 1000); ghost.setAttribute('y', Math.min(start.y, p.y) * 1000);
          ghost.setAttribute('width', Math.abs(p.x - start.x) * 1000); ghost.setAttribute('height', Math.abs(p.y - start.y) * 1000);
        }
      });
      layer.addEventListener('pointerup', function (ev) {
        if (!start) { return; }
        var p = pos(ev);
        var dx = p.x - start.x, dy = p.y - start.y;
        if (Math.abs(dx) < 0.01 && Math.abs(dy) < 0.01) {
          if (ghost) { ghost.remove(); }
          start = null; ghost = null;
          return;
        }
        var shape = state.tool === 'arrow'
          ? { kind: 'arrow', x: start.x, y: start.y, w: dx, h: dy }
          : { kind: state.tool, x: Math.min(start.x, p.x), y: Math.min(start.y, p.y), w: Math.abs(dx), h: Math.abs(dy) };
        start = null;
        openPop(layer, file, shape, ghost);
        ghost = null;
      });
    }

    function closePop() {
      if (pop) {
        if (pop._ghost) { pop._ghost.remove(); }
        pop.remove(); pop = null;
      }
    }

    function openPop(layer, file, shape, ghost) {
      closePop();
      pop = el('form', 'pv-pop shadow');
      pop._ghost = ghost || null;
      var needName = cfg.mode === 'customer';
      var nameInput = document.querySelector('[data-cp-name]');
      pop.innerHTML = '<div class="small fw-semibold mb-1"><i class="bi bi-chat-square-text"></i> ' + esc(L('new_note')) + '</div>'
        + (needName && !(nameInput && nameInput.value.trim()) ? '<input class="form-control form-control-sm mb-1" name="name" maxlength="120" required placeholder="' + esc(L('your_name')) + '">' : '')
        + '<textarea class="form-control form-control-sm" name="body" rows="3" maxlength="3000" required placeholder="' + esc(L('note_placeholder')) + '"></textarea>'
        + (cfg.mode === 'staff' ? '<label class="form-check small mt-1"><input class="form-check-input" type="checkbox" name="internal" value="1"> ' + esc(L('internal_note')) + '</label>' : '')
        + '<div class="d-flex justify-content-end gap-1 mt-2"><button type="button" class="btn btn-sm btn-light" data-x>' + esc(L('cancel')) + '</button>'
        + '<button class="btn btn-sm btn-primary">' + esc(L('save')) + '</button></div><div class="small text-danger mt-1" data-err hidden></div>';
      pop.style.left = Math.min(shape.x * 100, 70) + '%';
      pop.style.top = Math.min((shape.y + (shape.kind === 'pin' || shape.kind === 'arrow' ? 0 : shape.h)) * 100, 85) + '%';
      layer.parentNode.appendChild(pop);
      if (shape.kind === 'pin') {
        var mark = el('span', 'pv-pin pv-ghostpin', '+');
        mark.style.left = (shape.x * 100) + '%'; mark.style.top = (shape.y * 100) + '%';
        mark.style.setProperty('--pv-c', state.color);
        layer.appendChild(mark);
        pop._ghost = mark;
      }
      pop.querySelector('textarea').focus();
      pop.querySelector('[data-x]').addEventListener('click', closePop);
      pop.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var fd = new FormData(pop);
        if (needName && !fd.get('name') && nameInput) { fd.set('name', nameInput.value.trim()); }
        fd.append('_csrf', cfg.csrf);
        fd.append('version_id', String(curVersion().id));
        fd.append('file_id', String(file.id));
        fd.append('page', String(state.page));
        fd.append('kind', shape.kind);
        ['x', 'y', 'w', 'h'].forEach(function (k) { if (shape[k] !== undefined) { fd.append(k, String(Math.round(shape[k] * 100000) / 100000)); } });
        fd.append('color', shape.kind === 'highlight' ? '#facc15' : state.color);
        var btn = pop.querySelector('button.btn-primary');
        btn.disabled = true;
        fetch(cfg.commentUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })
          .then(function (r) { return r.json().catch(function () { return { success: false, message: 'HTTP ' + r.status }; }); })
          .then(function (j) {
            if (!j.success) { throw new Error(j.message || L('save_error')); }
            if (fd.get('name')) { try { sessionStorage.setItem('cp-name', String(fd.get('name'))); } catch (x) { /* privé */ } }
            location.hash = 'cpc-' + j.id;
            location.reload();
          })
          .catch(function (e) {
            btn.disabled = false;
            var er = pop.querySelector('[data-err]');
            er.textContent = e.message; er.hidden = false;
          });
      });
    }

    /* ------------------------------------------------------------------ Vignette (équipe) */

    var thumbsSent = {};
    function maybeThumb(f, canvas) {
      if (cfg.mode !== 'staff' || !f.thumb || !f.thumbUrl || state.page !== 1 || thumbsSent[f.id] || state.compare) { return; }
      thumbsSent[f.id] = true;
      try {
        var max = 1200, k = Math.min(1, max / Math.max(canvas.width, canvas.height));
        var c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(canvas.width * k)); c.height = Math.max(1, Math.round(canvas.height * k));
        var cx = c.getContext('2d');
        cx.fillStyle = '#fff'; cx.fillRect(0, 0, c.width, c.height);
        cx.drawImage(canvas, 0, 0, c.width, c.height);
        var fd = new FormData();
        fd.append('_csrf', cfg.csrf);
        fd.append('image', c.toDataURL('image/png'));
        fetch(f.thumbUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).catch(function () {});
      } catch (x) { /* canevas non exportable */ }
    }

    /* ------------------------------------------------------------------ Barre d'outils */

    function syncVersionUi() {
      var sel = root.querySelector('[data-pv-version]');
      if (sel) { sel.value = String(state.version); }
      var note = root.querySelector('[data-pv-old]');
      if (note) { note.hidden = state.version === cfg.version || !cfg.version; }
    }
    function syncCompareUi() {
      var t = root.querySelector('[data-pv-compare]');
      if (t) { t.classList.toggle('active', !!state.compare); }
      var box = root.querySelector('[data-pv-compare-box]');
      if (box) { box.hidden = !state.compare; }
      var cs = root.querySelector('[data-pv-compare-version]');
      if (cs && state.compare) { cs.value = String(state.compare); }
    }

    function buildBar() {
      // Sélecteur de version
      var vs = root.querySelector('[data-pv-version]');
      if (vs) {
        vs.innerHTML = '';
        cfg.versions.slice().reverse().forEach(function (v) {
          var o = el('option', '', esc('V' + v.no + ' — ' + v.label + (v.id === cfg.version ? ' ★' : '')));
          o.value = String(v.id);
          vs.appendChild(o);
        });
        vs.value = String(state.version);
        vs.addEventListener('change', function () { state.version = +vs.value; state.fileIdx = 0; state.page = 1; syncVersionUi(); fileTabs(); render(); });
        vs.closest('[data-pv-version-wrap]') && (vs.closest('[data-pv-version-wrap]').hidden = cfg.versions.length < 2);
      }
      var cs = root.querySelector('[data-pv-compare-version]');
      if (cs) {
        cs.innerHTML = '';
        cfg.versions.slice().reverse().forEach(function (v) {
          var o = el('option', '', esc('V' + v.no + ' — ' + v.label));
          o.value = String(v.id);
          cs.appendChild(o);
        });
        cs.addEventListener('change', function () { state.compare = +cs.value; render(); });
      }
      var ct = root.querySelector('[data-pv-compare]');
      if (ct) {
        ct.hidden = cfg.versions.length < 2;
        ct.addEventListener('click', function () {
          if (state.compare) { state.compare = null; } else {
            var others = cfg.versions.filter(function (v) { return v.id !== state.version; });
            // Par défaut : la version précédente
            var prev = others.filter(function (v) { return v.no < (curVersion() || { no: 0 }).no; });
            state.compare = (prev.length ? prev[prev.length - 1] : others[others.length - 1] || {}).id || null;
            state.tool = 'select';
          }
          syncCompareUi();
          render();
        });
      }
      root.querySelectorAll('[data-pv-mode]').forEach(function (b) {
        b.addEventListener('click', function () {
          state.compareMode = b.getAttribute('data-pv-mode');
          root.querySelectorAll('[data-pv-mode]').forEach(function (x) { x.classList.toggle('active', x === b); });
          render();
        });
      });
      root.querySelectorAll('[data-pv-page]').forEach(function (b) {
        b.addEventListener('click', function () { state.page = Math.max(1, Math.min(state.pages || 1, state.page + (+b.getAttribute('data-pv-page')))); render(); });
      });
      root.querySelectorAll('[data-pv-zoom]').forEach(function (b) {
        b.addEventListener('click', function () {
          var d = +b.getAttribute('data-pv-zoom');
          state.zoom = d === 0 ? 1 : Math.max(0.25, Math.min(8, state.zoom * (d > 0 ? 1.3 : 1 / 1.3)));
          render();
        });
      });
      root.querySelectorAll('[data-pv-tool]').forEach(function (b) {
        b.addEventListener('click', function () { state.tool = b.getAttribute('data-pv-tool'); updateBar(state.pages || 1); closePop(); });
      });
      root.querySelectorAll('[data-pv-color]').forEach(function (b) {
        b.addEventListener('click', function () {
          state.color = b.getAttribute('data-pv-color');
          root.querySelectorAll('[data-pv-color]').forEach(function (x) { x.classList.toggle('active', x === b); });
        });
      });
      var rs = root.querySelector('[data-pv-resolved]');
      if (rs) { rs.addEventListener('change', function () { state.showResolved = rs.checked; render(); }); }
      var fs = root.querySelector('[data-pv-fullscreen]');
      if (fs) {
        fs.addEventListener('click', function () {
          if (document.fullscreenElement) { document.exitFullscreen(); } else if (root.requestFullscreen) { root.requestFullscreen().catch(function () { root.classList.toggle('pv-max'); render(); }); } else { root.classList.toggle('pv-max'); render(); }
        });
        document.addEventListener('fullscreenchange', function () { setTimeout(render, 60); });
      }
      // Glisser pour déplacer (outil Sélection)
      var drag = null;
      stage.addEventListener('pointerdown', function (ev) {
        if (state.tool !== 'select' || ev.target.closest('.pv-pin,.pv-pop,.pv-slider,button,textarea,input')) { return; }
        drag = { x: ev.clientX, y: ev.clientY, l: stage.scrollLeft, t: stage.scrollTop };
        stage.classList.add('pv-dragging');
      });
      window.addEventListener('pointermove', function (ev) {
        if (!drag) { return; }
        stage.scrollLeft = drag.l - (ev.clientX - drag.x);
        stage.scrollTop = drag.t - (ev.clientY - drag.y);
      });
      window.addEventListener('pointerup', function () { drag = null; stage.classList.remove('pv-dragging'); });
      // Ctrl + molette : zoom
      stage.addEventListener('wheel', function (ev) {
        if (!ev.ctrlKey) { return; }
        ev.preventDefault();
        state.zoom = Math.max(0.25, Math.min(8, state.zoom * (ev.deltaY < 0 ? 1.15 : 1 / 1.15)));
        render();
      }, { passive: false });
      root.addEventListener('keydown', function (ev) {
        if (ev.target.closest('textarea,input,select')) { return; }
        if (ev.key === '+' || ev.key === '=') { state.zoom = Math.min(8, state.zoom * 1.3); render(); }
        else if (ev.key === '-') { state.zoom = Math.max(0.25, state.zoom / 1.3); render(); }
        else if (ev.key === 'Escape') { closePop(); state.tool = 'select'; updateBar(state.pages || 1); }
        else if (ev.key === 'PageDown') { state.page = Math.min(state.pages || 1, state.page + 1); render(); }
        else if (ev.key === 'PageUp') { state.page = Math.max(1, state.page - 1); render(); }
      });
      var t = null;
      window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(render, 150); });
    }

    // Liens « voir sur l'œuvre » dans la liste des commentaires
    document.querySelectorAll('[data-cp-focus]').forEach(function (a) {
      a.addEventListener('click', function (ev) { ev.preventDefault(); focus(+a.getAttribute('data-cp-focus')); });
    });

    buildBar();
    syncVersionUi();
    fileTabs();
    render();
    self.focus = focus;
    // Retour après enregistrement : commentaire mis en évidence
    var m = /^#cpc-(\d+)$/.exec(location.hash);
    if (m) {
      var c = document.getElementById('cpc-' + m[1]);
      if (c) { c.classList.add('is-focus'); setTimeout(function () { c.scrollIntoView({ block: 'center' }); }, 300); }
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-proof-viewer]').forEach(function (r) { r._viewer = new Viewer(r); });
    // Nom du relecteur mémorisé (portail)
    var n = document.querySelector('[data-cp-name]');
    if (n && !n.value) { try { n.value = sessionStorage.getItem('cp-name') || ''; } catch (x) { /* privé */ } }
    document.querySelectorAll('[data-cp-name-sync]').forEach(function (inp) {
      if (!inp.value && n) { inp.value = n.value; }
    });
    // Copie du lien
    document.querySelectorAll('[data-cp-copy]').forEach(function (b) {
      b.addEventListener('click', function () {
        var v = b.getAttribute('data-cp-copy');
        (navigator.clipboard ? navigator.clipboard.writeText(v) : Promise.reject()).then(function () {
          var o = b.innerHTML; b.innerHTML = '<i class="bi bi-check2"></i>'; setTimeout(function () { b.innerHTML = o; }, 1500);
        }).catch(function () { window.prompt('', v); });
      });
    });
  });
})();
