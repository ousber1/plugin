/**
 * HO CREATIVE — Smart File Preflight (interface).
 *  - Dépôt par glisser-déposer avec barre de progression (XHR) puis étape « inspection » ;
 *  - Aperçu fidèle du fichier (pdf.js pour les PDF, UTIF pour les TIFF, image pour PNG / JPG / SVG)
 *    avec les repères : format fini, fond perdu requis, zone de sécurité ;
 *  - Vignette envoyée au serveur pour le rapport PDF ; navigation entre pages ; zoom ;
 *  - Confirmation des actions (motif obligatoire, correction en cours).
 */
(function () {
  'use strict';

  var MM = 72 / 25.4;
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || (document.querySelector('input[name="_csrf"]') || {}).value || '';

  function tr(dict, key, rep) {
    var s = (dict && dict['pf.' + key]) || key;
    Object.keys(rep || {}).forEach(function (k) { s = s.split('{' + k + '}').join(rep[k]); });
    return s;
  }

  function loadScript(src) {
    return new Promise(function (ok, ko) {
      if (document.querySelector('script[data-src="' + src + '"]')) { ok(); return; }
      var s = document.createElement('script');
      s.src = src; s.async = true; s.dataset.src = src; s.crossOrigin = 'anonymous';
      s.onload = function () { ok(); };
      s.onerror = function () { ko(new Error('script')); };
      document.head.appendChild(s);
    });
  }

  /* ================================================================== Dépôt */

  function initUpload(form) {
    var i18n = JSON.parse(form.dataset.i18n || '{}');
    var drop = form.querySelector('#pfDrop');
    var input = form.querySelector('#pfFile');
    var nameEl = form.querySelector('#pfFileName');
    var prog = form.querySelector('#pfProgress');
    var bar = form.querySelector('#pfBar');
    var stage = form.querySelector('#pfStage');
    var submit = form.querySelector('#pfSubmit');
    var maxMb = parseInt(form.dataset.max || '100', 10);
    var profiles = JSON.parse(form.dataset.profiles || '[]');
    var profileSel = form.querySelector('#pfProfile');
    var help = form.querySelector('#pfProfileHelp');
    var exts = { pdf: 'pdf', png: 'png', jpg: 'jpg', jpeg: 'jpg', tif: 'tiff', tiff: 'tiff', svg: 'svg' };

    function profile() {
      var id = profileSel ? parseInt(profileSel.value, 10) : 0;
      return profiles.filter(function (p) { return p.id === id; })[0] || null;
    }
    function showHelp() {
      var p = profile();
      if (help && p) { help.textContent = (p.desc ? p.desc + ' — ' : '') + p.types.toUpperCase().split(',').join(', '); }
    }
    if (profileSel) { profileSel.addEventListener('change', showHelp); showHelp(); }

    form.querySelectorAll('[data-preset]').forEach(function (b) {
      b.addEventListener('click', function () {
        var d = b.dataset.preset.split('x');
        form.querySelector('#pfW').value = d[0];
        form.querySelector('#pfH').value = d[1];
      });
    });

    function validate(file) {
      if (!file) { return tr(i18n, 'choose_file'); }
      var ext = (file.name.split('.').pop() || '').toLowerCase();
      if (!exts[ext]) { return tr(i18n, 'drop_or'); }
      var p = profile();
      var lim = Math.min(maxMb, p ? p.max : maxMb);
      if (file.size > lim * 1048576) { return tr(i18n, 'max_size', { mb: lim }); }
      if (p && p.types.split(',').indexOf(exts[ext]) < 0) { return tr(i18n, 'issue.type_not_allowed', { type: exts[ext].toUpperCase(), allowed: p.types.toUpperCase() }); }
      return '';
    }
    function pick(file) {
      if (!file) { return; }
      var err = validate(file);
      nameEl.hidden = false;
      nameEl.textContent = file.name + ' · ' + (file.size >= 1048576 ? (file.size / 1048576).toFixed(1) + ' Mo' : Math.max(1, Math.round(file.size / 1024)) + ' Ko');
      nameEl.classList.toggle('text-danger', !!err);
      if (err) { nameEl.textContent += ' — ' + err; }
      drop.classList.toggle('has-file', !err);
      var title = form.querySelector('#pfTitle');
      if (title && !title.value) { title.value = file.name.replace(/\.[a-z0-9]+$/i, '').replace(/[_-]+/g, ' '); }
    }
    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); });
    });
    drop.addEventListener('drop', function (e) {
      var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (f) {
        var dt = new DataTransfer();
        dt.items.add(f);
        input.files = dt.files;
        pick(f);
      }
    });
    drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
    input.addEventListener('change', function () { pick(input.files[0]); });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var file = input.files[0];
      var err = validate(file);
      if (err) { nameEl.hidden = false; nameEl.textContent = err; nameEl.classList.add('text-danger'); drop.focus(); return; }
      var fd = new FormData(form);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', form.action);
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.setRequestHeader('Accept', 'application/json');
      prog.hidden = false;
      submit.disabled = true;
      bar.classList.remove('bg-danger');
      xhr.upload.onprogress = function (ev) {
        if (!ev.lengthComputable) { return; }
        var pct = Math.round(ev.loaded / ev.total * 100);
        bar.style.width = pct + '%';
        stage.textContent = tr(i18n, 'uploading', { pct: pct });
      };
      xhr.upload.onload = function () {
        bar.style.width = '100%';
        bar.classList.add('bg-success');
        stage.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + tr(i18n, 'inspecting');
      };
      xhr.onload = function () {
        var res = {};
        try { res = JSON.parse(xhr.responseText); } catch (x) { res = {}; }
        if (xhr.status === 200 && res.success) {
          stage.textContent = tr(i18n, 'done');
          window.location.href = res.redirect;
          return;
        }
        fail(res.message || (tr(i18n, 'failed_upload') + ' (' + xhr.status + ')'));
      };
      xhr.onerror = function () { fail(tr(i18n, 'failed_upload')); };
      function fail(msg) {
        submit.disabled = false;
        bar.classList.remove('bg-success');
        bar.classList.add('bg-danger');
        stage.textContent = msg;
        stage.classList.add('text-danger');
      }
      xhr.send(fd);
    });
  }

  /* ================================================================== Aperçu */

  function initPreview(root) {
    var cfg = JSON.parse(root.dataset.config);
    var i18n = cfg.i18n || {};
    var wrap = root.querySelector('#pfCanvasWrap');
    var canvas = root.querySelector('#pfCanvas');
    var svg = root.querySelector('#pfOverlay');
    var msg = root.querySelector('#pfStageMsg');
    var stageView = root.querySelector('#pfStageView');
    var pageLbl = root.querySelector('#pfPageLbl');
    var state = { page: 1, zoom: 1, pdf: null, img: null, show: { trim: true, bleed: true, safe: true }, thumbSent: !cfg.needThumb };

    function fail() {
      msg.innerHTML = '<i class="bi bi-eye-slash"></i> ' + tr(i18n, 'preview_unavailable');
      wrap.hidden = true;
    }
    function baseWidth() { return Math.max(240, stageView.clientWidth - 32); }

    /** Repères en millimètres → rectangles en pixels écran. toPx(x0,y0,x1,y1 en points PDF) */
    function drawOverlay(w, h, rects) {
      svg.setAttribute('width', w);
      svg.setAttribute('height', h);
      svg.setAttribute('viewBox', '0 0 ' + w + ' ' + h);
      var out = '';
      rects.forEach(function (r) {
        if (!r || !state.show[r.kind]) { return; }
        out += '<rect class="pf-ov pf-ov-' + r.kind + '" x="' + r.x.toFixed(1) + '" y="' + r.y.toFixed(1) + '" width="' + Math.max(0, r.w).toFixed(1) + '" height="' + Math.max(0, r.h).toFixed(1) + '"/>';
      });
      svg.innerHTML = out;
    }

    /** Boîtes d'une page PDF (points) : format fini, fond perdu requis, zone de sécurité. */
    function pdfBoxes(p) {
      var crop = p.crop || p.media;
      var trim = p.trim;
      var b = cfg.bleed * MM;
      if (!trim && cfg.expected) {
        var mw = (crop[2] - crop[0]) / MM, mh = (crop[3] - crop[1]) / MM;
        [[cfg.expected[0], cfg.expected[1]], [cfg.expected[1], cfg.expected[0]]].forEach(function (d) {
          if (!trim && Math.abs(mw - d[0] - 2 * cfg.bleed) < 1.5 && Math.abs(mh - d[1] - 2 * cfg.bleed) < 1.5) {
            var cx = (crop[0] + crop[2]) / 2, cy = (crop[1] + crop[3]) / 2;
            trim = [cx - d[0] * MM / 2, cy - d[1] * MM / 2, cx + d[0] * MM / 2, cy + d[1] * MM / 2];
          }
        });
      }
      trim = trim || crop;
      var s = cfg.safe * MM;
      return {
        trim: trim,
        bleed: b > 0 ? [trim[0] - b, trim[1] - b, trim[2] + b, trim[3] + b] : null,
        safe: s > 0 ? [trim[0] + s, trim[1] + s, trim[2] - s, trim[3] - s] : null,
        view: b > 0 ? [Math.min(crop[0], trim[0] - b), Math.min(crop[1], trim[1] - b), Math.max(crop[2], trim[2] + b), Math.max(crop[3], trim[3] + b)] : crop
      };
    }

    function renderPdf() {
      var meta = cfg.pages[state.page - 1] || {};
      state.pdf.getPage(state.page).then(function (page) {
        var boxes = meta.crop ? pdfBoxes(meta) : null;
        var view = boxes ? boxes.view : page.view;
        var unit = page.getViewport({ scale: 1, rotation: page.rotate });
        var vw = Math.abs(view[2] - view[0]), vh = Math.abs(view[3] - view[1]);
        var rot = ((page.rotate % 360) + 360) % 360;
        var landscapeRot = rot === 90 || rot === 270;
        var fit = baseWidth() / (landscapeRot ? vh : vw);
        var scale = Math.min(fit * state.zoom, 8);
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        // Vue élargie à la zone de fond perdu requise (pour voir ce qui manque)
        var vp = page.getViewport({ scale: scale, rotation: page.rotate, offsetX: 0, offsetY: 0, dontFlip: false });
        var pad = boxes ? vp.convertToViewportRectangle(view) : [0, 0, vp.width, vp.height];
        var minX = Math.min(pad[0], pad[2]), minY = Math.min(pad[1], pad[3]);
        var W = Math.ceil(Math.abs(pad[2] - pad[0])), H = Math.ceil(Math.abs(pad[3] - pad[1]));
        vp = page.getViewport({ scale: scale, rotation: page.rotate, offsetX: -minX, offsetY: -minY });
        canvas.width = Math.round(W * dpr);
        canvas.height = Math.round(H * dpr);
        canvas.style.width = W + 'px';
        canvas.style.height = H + 'px';
        var ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, W, H);
        var task = page.render({ canvasContext: ctx, viewport: vp, background: 'rgba(0,0,0,0)' });
        return task.promise.then(function () {
          msg.hidden = true;
          wrap.hidden = false;
          if (pageLbl) { pageLbl.textContent = state.page + ' / ' + state.pdf.numPages; }
          var rect = function (kind, b) {
            if (!b) { return null; }
            var r = vp.convertToViewportRectangle(b);
            return { kind: kind, x: Math.min(r[0], r[2]), y: Math.min(r[1], r[3]), w: Math.abs(r[2] - r[0]), h: Math.abs(r[3] - r[1]) };
          };
          drawOverlay(W, H, boxes ? [rect('bleed', boxes.bleed), rect('trim', boxes.trim), rect('safe', boxes.safe)] : []);
          sendThumb();
          void unit;
        });
      }).catch(fail);
    }

    /** Image (PNG / JPG / SVG / TIFF décodé) : le fichier = format fini, ou format + fond perdu s'il le contient. */
    function renderImage() {
      var src = state.img;
      var iw = src.naturalWidth || src.width, ih = src.naturalHeight || src.height;
      var r = cfg.raster || {};
      var wmm = r.w_mm ? parseFloat(r.w_mm) : null, hmm = r.h_mm ? parseFloat(r.h_mm) : null;
      if (cfg.expected) {
        // Le fichier inclut-il le fond perdu ? (proportions = format + 2 × fond perdu)
        var ew = cfg.expected[0], eh = cfg.expected[1];
        if ((iw > ih) !== (ew > eh) && ew !== eh) { var t = ew; ew = eh; eh = t; }
        var withB = Math.abs(iw / ih - (ew + 2 * cfg.bleed) / (eh + 2 * cfg.bleed)) < 0.01 && cfg.bleed > 0;
        wmm = withB ? ew + 2 * cfg.bleed : ew;
        hmm = withB ? eh + 2 * cfg.bleed : eh;
        state.includesBleed = withB;
      }
      if (!wmm) { wmm = iw / 300 * 25.4; hmm = ih / 300 * 25.4; }
      var inc = !!state.includesBleed;
      var marg = inc ? 0 : cfg.bleed;
      var totalW = wmm + 2 * marg, totalH = hmm + 2 * marg;
      var fit = baseWidth() / totalW;
      var k = Math.min(fit * state.zoom, 40);
      var W = Math.round(totalW * k), H = Math.round(totalH * k);
      var dpr = Math.min(window.devicePixelRatio || 1, 2);
      canvas.width = Math.round(W * dpr);
      canvas.height = Math.round(H * dpr);
      canvas.style.width = W + 'px';
      canvas.style.height = H + 'px';
      var ctx = canvas.getContext('2d');
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      ctx.clearRect(0, 0, W, H);
      ctx.drawImage(src, marg * k, marg * k, wmm * k, hmm * k);
      msg.hidden = true;
      wrap.hidden = false;
      var b = cfg.bleed, s = cfg.safe;
      var tx = inc ? b : marg, ty = tx;
      var tw = inc ? wmm - 2 * b : wmm, th = inc ? hmm - 2 * b : hmm;
      drawOverlay(W, H, [
        b > 0 ? { kind: 'bleed', x: (tx - b) * k, y: (ty - b) * k, w: (tw + 2 * b) * k, h: (th + 2 * b) * k } : null,
        { kind: 'trim', x: tx * k, y: ty * k, w: tw * k, h: th * k },
        s > 0 ? { kind: 'safe', x: (tx + s) * k, y: (ty + s) * k, w: (tw - 2 * s) * k, h: (th - 2 * s) * k } : null
      ]);
      sendThumb();
    }

    function render() { return state.pdf ? renderPdf() : (state.img ? renderImage() : null); }

    /** Vignette (max 900 px) pour le rapport PDF, envoyée une seule fois. */
    function sendThumb() {
      if (state.thumbSent) { return; }
      state.thumbSent = true;
      try {
        var max = 900, w = canvas.width, h = canvas.height, k = Math.min(1, max / Math.max(w, h));
        var c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k));
        var cx = c.getContext('2d');
        cx.fillStyle = '#fff'; cx.fillRect(0, 0, c.width, c.height);
        cx.drawImage(canvas, 0, 0, c.width, c.height);
        var fd = new FormData();
        fd.append('_csrf', csrf);
        fd.append('image', c.toDataURL('image/png'));
        fetch(cfg.thumbUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' }).catch(function () {});
      } catch (x) { /* aperçu non exportable : rapport sans vignette */ }
    }

    // Chargement selon le type
    if (cfg.type === 'pdf') {
      loadScript(cfg.pdfjs).then(function () {
        var lib = window.pdfjsLib;
        lib.GlobalWorkerOptions.workerSrc = cfg.pdfjsWorker;
        return lib.getDocument({ url: cfg.fileUrl, withCredentials: true, isEvalSupported: false }).promise;
      }).then(function (pdf) { state.pdf = pdf; render(); }).catch(fail);
    } else if (cfg.type === 'tiff') {
      Promise.all([loadScript(cfg.pako), loadScript(cfg.utif)]).then(function () {
        return fetch(cfg.fileUrl, { credentials: 'same-origin' }).then(function (r) { return r.arrayBuffer(); });
      }).then(function (buf) {
        var ifds = window.UTIF.decode(buf);
        window.UTIF.decodeImage(buf, ifds[0]);
        var rgba = window.UTIF.toRGBA8(ifds[0]);
        var c = document.createElement('canvas');
        c.width = ifds[0].width; c.height = ifds[0].height;
        c.getContext('2d').putImageData(new ImageData(new Uint8ClampedArray(rgba.buffer), c.width, c.height), 0, 0);
        state.img = c;
        render();
      }).catch(fail);
    } else {
      var im = new Image();
      im.onload = function () { state.img = im; render(); };
      im.onerror = fail;
      im.src = cfg.fileUrl;
    }

    root.querySelectorAll('[data-pf-zoom]').forEach(function (b) {
      b.addEventListener('click', function () {
        var d = parseInt(b.dataset.pfZoom, 10);
        state.zoom = d === 0 ? 1 : Math.max(0.25, Math.min(6, state.zoom * (d > 0 ? 1.35 : 1 / 1.35)));
        render();
      });
    });
    root.querySelectorAll('[data-pf-page]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (!state.pdf) { return; }
        state.page = Math.max(1, Math.min(state.pdf.numPages, state.page + parseInt(b.dataset.pfPage, 10)));
        render();
      });
    });
    root.querySelectorAll('[data-pf-overlay]').forEach(function (c) {
      c.addEventListener('change', function () { state.show[c.dataset.pfOverlay] = c.checked; render(); });
    });
    root.querySelectorAll('.pf-issue[data-page]').forEach(function (li) {
      li.classList.add('is-link');
      li.setAttribute('tabindex', '0');
      li.setAttribute('title', tr(i18n, 'go_page'));
      var go = function () {
        if (!state.pdf) { return; }
        state.page = parseInt(li.dataset.page, 10);
        render();
        stageView.scrollIntoView({ behavior: 'smooth', block: 'start' });
      };
      li.addEventListener('click', go);
      li.addEventListener('keydown', function (e) { if (e.key === 'Enter') { go(); } });
    });
    var t;
    window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(render, 200); });

    // Corrections : bouton occupé pendant le traitement serveur
    root.querySelectorAll('[data-pf-fix]').forEach(function (f) {
      f.addEventListener('submit', function () {
        var b = f.querySelector('button');
        b.disabled = true;
        b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + tr(i18n, 'fix.processing');
      });
    });
    // Refus / demande de correction : commentaire obligatoire
    root.querySelectorAll('[data-pf-needs-note]').forEach(function (b) {
      b.addEventListener('click', function (e) {
        var note = root.querySelector('#pfNote');
        if (note && note.value.trim().length < 3) {
          e.preventDefault();
          note.placeholder = b.dataset.pfNeedsNote;
          note.setCustomValidity(b.dataset.pfNeedsNote);
          note.reportValidity();
          note.focus();
          note.addEventListener('input', function () { note.setCustomValidity(''); }, { once: true });
        }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('pfUpload');
    if (form) { initUpload(form); }
    var show = document.getElementById('pfShow');
    if (show) { initPreview(show); }
  });
})();
