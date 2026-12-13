/* =====================================================================
   HO CREATIVE — Assistant de design IA : outils communs du navigateur
   - appels JSON (jeton CSRF), tâches d'IA asynchrones (création → exécution
     détachée → suivi), envoi de fichiers, cartes d'images, traductions ;
   - actions de la fiche projet (envoi, favori, fichier principal, suppression,
     transfert en production).
   Aucune clé d'API n'est jamais présente côté navigateur : tout passe par le serveur.
   ===================================================================== */
(function (root) {
  'use strict';

  var bootEl = document.getElementById('aiBoot');
  var B = bootEl ? JSON.parse(bootEl.textContent) : {};
  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  var CSRF = (B.urls && B.urls.csrf) || (csrfMeta ? csrfMeta.content : '');

  function T(key, vars) {
    var s = (B.i18n && B.i18n['ai.' + key]) || key;
    if (vars) { Object.keys(vars).forEach(function (k) { s = s.split('{' + k + '}').join(String(vars[k])); }); }
    return s;
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  /** Appel au serveur. body : objet (JSON) ou FormData. Renvoie le JSON ; lève une Error avec le message serveur. */
  async function api(url, opts) {
    opts = opts || {};
    var headers = { 'X-CSRF-Token': CSRF, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
    var body = opts.body;
    if (body && !(body instanceof FormData)) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
    var res;
    try {
      res = await fetch(url, { method: opts.method || (body ? 'POST' : 'GET'), headers: headers, body: body, credentials: 'same-origin' });
    } catch (e) {
      throw new Error(T('err.network'));
    }
    var data = null;
    try { data = await res.json(); } catch (e) { /* réponse non JSON */ }
    if (!res.ok || !data || data.success === false) {
      var err = new Error((data && data.message) || T('err.server', { code: res.status }));
      err.status = res.status; err.code = data && data.code;
      throw err;
    }
    return data;
  }

  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  /**
   * Tâche d'IA : création (budget et limites contrôlés par le serveur), lancement détaché, suivi.
   * payload : {operation, prompt, project_id, model_id, params, input_asset_ids, schema, kind, label, asset_kind…} ou FormData.
   * onStatus(texte) : retour visuel. Renvoie la vue de la tâche terminée (assets, text, data).
   */
  async function runJob(payload, onStatus) {
    onStatus = onStatus || function () {};
    onStatus(T('job.queued'));
    var d = await api(B.urls.jobs, { body: payload });
    if (d.project && (!B.project || B.project.id !== d.project.id)) {
      B.project = d.project;
      document.dispatchEvent(new CustomEvent('ai:project', { detail: d.project }));
    }
    var result = null, failed = null;
    onStatus(T('job.running'));
    api(d.run, { method: 'POST' }).then(function (r) { if (r.job && r.job.status !== 'running' && r.job.status !== 'queued') { result = r.job; } })
      .catch(function (e) { if (e.status && e.status !== 504 && e.status !== 502) { failed = e; } });
    var started = Date.now(), wait = 1500;
    while (!result && !failed) {
      await sleep(wait);
      wait = Math.min(4000, wait + 500);
      try {
        var p = await api(d.poll);
        if (p.job.status === 'succeeded' || p.job.status === 'failed' || p.job.status === 'cancelled') { result = p.job; break; }
      } catch (e) { /* nouvel essai */ }
      var s = Math.round((Date.now() - started) / 1000);
      onStatus(T('job.running_s', { s: s }));
      if (Date.now() - started > 10 * 60 * 1000) { throw new Error(T('job.timeout')); }
    }
    if (failed) { throw failed; }
    if (result.status !== 'succeeded') { throw new Error(result.error || T('job.failed')); }
    return result;
  }

  /** Projet courant ; créé à la première action si besoin (kind = type d'outil). */
  async function ensureProject(extra) {
    if (B.project) { return B.project; }
    var d = await api(B.urls.projects, { body: Object.assign({ kind: B.kind || 'design' }, extra || {}) });
    B.project = d.project;
    document.dispatchEvent(new CustomEvent('ai:project', { detail: d.project }));
    return B.project;
  }

  /** Envoi d'un fichier (Blob/File) dans le projet : jamais d'écrasement, un nouveau fichier est créé. */
  async function upload(projectId, blob, meta) {
    meta = meta || {};
    var fd = new FormData();
    fd.append('file', blob, meta.filename || ((meta.label || 'image').replace(/[^\w-]+/g, '_') + (blob.type === 'image/jpeg' ? '.jpg' : blob.type === 'image/svg+xml' ? '.svg' : '.png')));
    ['kind', 'label', 'parent_id', 'operation'].forEach(function (k) { if (meta[k] != null) { fd.append(k, meta[k]); } });
    return api(link('projects/' + projectId + '/upload'), { body: fd });
  }

  function loadImage(src) {
    return new Promise(function (res, rej) {
      var img = new Image();
      img.decoding = 'async';
      img.onload = function () { res(img); };
      img.onerror = function () { rej(new Error(T('err.image'))); };
      img.src = src;
    });
  }
  function toBlob(canvas, type, q) {
    return new Promise(function (res, rej) { canvas.toBlob(function (b) { b ? res(b) : rej(new Error(T('err.export'))); }, type || 'image/png', q); });
  }
  function download(blob, name) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = name;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
  }

  function toast(msg, type) {
    var box = document.getElementById('aiToasts');
    if (!box) { box = document.createElement('div'); box.id = 'aiToasts'; box.className = 'ai-toasts'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
    var el = document.createElement('div');
    el.className = 'alert alert-' + (type || 'success') + ' shadow-sm py-2 px-3 mb-2';
    el.textContent = msg;
    box.appendChild(el);
    setTimeout(function () { el.remove(); }, type === 'danger' ? 9000 : 4500);
  }

  /** Taille OpenAI la plus proche d'un rapport largeur / hauteur. */
  function sizeFor(ratio) { return ratio > 1.2 ? '1536x1024' : (ratio < 0.83 ? '1024x1536' : '1024x1024'); }

  function hasArabic(s) { return /[؀-ۿݐ-ݿﭐ-﷿ﹰ-﻿]/.test(s || ''); }

  /** Lien interne sous « ai/ » (fonctionne avec ou sans réécriture d'URL). */
  function link(path, params) {
    var u = B.urls.base + (path ? '/' + path : '');
    var q = params ? Object.keys(params).filter(function (k) { return params[k] != null && params[k] !== ''; })
      .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&') : '';
    return q ? u + (u.indexOf('?') < 0 ? '?' : '&') + q : u;
  }
  function withQuery(url, params) { var q = Object.keys(params).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&'); return url + (url.indexOf('?') < 0 ? '?' : '&') + q; }
  function assetUrl(id) { return link('assets/' + id + '/file'); }

  root.HocAI = { B: B, T: T, esc: esc, api: api, runJob: runJob, ensureProject: ensureProject, upload: upload, loadImage: loadImage,
    toBlob: toBlob, download: download, toast: toast, sizeFor: sizeFor, sleep: sleep, hasArabic: hasArabic, assetUrl: assetUrl, link: link, withQuery: withQuery };

  /* ---------- Fiche projet : actions sans rechargement complet ---------- */
  function bindProjectPage() {
    document.querySelectorAll('form[data-ai-upload]').forEach(function (f) {
      f.addEventListener('submit', async function (e) {
        e.preventDefault();
        var btn = f.querySelector('button'); btn.disabled = true;
        try { await api(f.dataset.aiUpload, { body: new FormData(f) }); location.reload(); }
        catch (err) { toast(err.message, 'danger'); btn.disabled = false; }
      });
    });
    document.querySelectorAll('[data-ai-fav]').forEach(function (b) {
      b.addEventListener('click', async function () {
        try { var d = await api(b.dataset.aiFav, { method: 'POST' }); b.querySelector('i').className = 'bi ' + (d.favorite ? 'bi-star-fill text-warning' : 'bi-star'); }
        catch (err) { toast(err.message, 'danger'); }
      });
    });
    document.querySelectorAll('[data-ai-main]').forEach(function (b) {
      b.addEventListener('click', async function () {
        if (!confirm(T('confirm_main'))) { return; }
        var fd = new FormData(); fd.append('asset_id', b.dataset.aiMain);
        try { await api(b.dataset.url, { body: fd }); location.reload(); } catch (err) { toast(err.message, 'danger'); }
      });
    });
    document.querySelectorAll('[data-ai-del]').forEach(function (b) {
      b.addEventListener('click', async function () {
        if (!confirm(T('confirm_delete_file'))) { return; }
        try { await api(b.dataset.aiDel, { method: 'POST' }); b.closest('.ai-card').remove(); } catch (err) { toast(err.message, 'danger'); }
      });
    });
    document.querySelectorAll('form[data-ai-production]').forEach(function (f) {
      f.addEventListener('submit', async function (e) {
        e.preventDefault();
        var btn = f.querySelector('button'); btn.disabled = true;
        try { var d = await api(f.dataset.aiProduction, { body: new FormData(f) }); toast(d.message); setTimeout(function () { location.reload(); }, 900); }
        catch (err) { toast(err.message, 'danger'); btn.disabled = false; }
      });
    });
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', bindProjectPage); } else { bindProjectPage(); }
})(window);
