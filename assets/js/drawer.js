/**
 * Tiroir-caisse (HO CREATIVE) — ouverture depuis le navigateur.
 *
 * Le tiroir est branché sur la prise RJ11 « DK » de l'imprimante ticket ; on lui envoie
 * la commande ESC/POS standard « ESC p m t1 t2 » (impulsion d'ouverture).
 *  - serial : Web Serial (Chrome / Edge) — imprimantes USB exposant un port COM virtuel ou série ;
 *  - usb    : WebUSB — imprimantes USB non réclamées par un pilote système (Linux, Android, ChromeOS…) ;
 *  - print  : impression d'un ticket vide, le pilote de l'imprimante étant réglé sur « ouvrir le tiroir ».
 * Le premier appel (sur clic) demande à choisir l'imprimante ; le navigateur s'en souvient ensuite.
 *
 * Usage : HOC.drawer.open({ reason: 'Monnaie', log: true }) → Promise<boolean>
 * Configuration : <script type="application/json" id="drawerConfig">{mode, pin, baud, logUrl, csrf}</script>
 */
(function () {
  'use strict';
  window.HOC = window.HOC || {};

  function cfg() {
    var el = document.getElementById('drawerConfig');
    try { return el ? JSON.parse(el.textContent) : {}; } catch (e) { return {}; }
  }

  function kick(pin) {
    // ESC p m t1 t2 : m = broche (0 → broche 2, 1 → broche 5), t1/t2 = durée de l'impulsion (×2 ms)
    return new Uint8Array([0x1B, 0x70, pin ? 1 : 0, 0x19, 0xFA]);
  }

  function notify(msg, type) {
    var colors = { success: '#198754', danger: '#dc3545', warning: '#b58105', info: '#1f2937' };
    var t = document.createElement('div');
    t.setAttribute('role', type === 'danger' ? 'alert' : 'status');
    t.textContent = msg;
    t.style.cssText = 'position:fixed;left:50%;bottom:1.5rem;transform:translateX(-50%);max-width:min(92vw,520px);z-index:3000;'
      + 'background:' + (colors[type] || colors.info) + ';color:#fff;padding:.65rem 1.1rem;border-radius:10px;box-shadow:0 6px 24px rgba(0,0,0,.25);'
      + 'font-size:.95rem;transition:opacity .3s;text-align:center';
    document.body.appendChild(t);
    setTimeout(function () { t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 350); }, type === 'danger' ? 6000 : 2500);
  }

  // ---- Web Serial -----------------------------------------------------------
  async function serialPort(interactive) {
    if (!('serial' in navigator)) { throw new Error('Ce navigateur ne gère pas les imprimantes USB/série. Utilisez Google Chrome ou Microsoft Edge (ordinateur), ou choisissez le mode « pilote d\'impression » dans Paramètres › Point de vente.'); }
    var ports = await navigator.serial.getPorts();
    if (ports.length) { return ports[0]; }
    if (!interactive) { throw new Error('Imprimante non associée : cliquez une première fois sur « Ouvrir le tiroir » pour la choisir.'); }
    return navigator.serial.requestPort();
  }

  async function openSerial(c, interactive) {
    var port = await serialPort(interactive);
    var opened = false;
    try {
      if (!port.writable) { await port.open({ baudRate: +c.baud || 9600 }); opened = true; }
      var writer = port.writable.getWriter();
      try { await writer.write(kick(+c.pin)); } finally { writer.releaseLock(); }
    } finally {
      if (opened) { try { await port.close(); } catch (e) { /* port déjà libéré */ } }
    }
  }

  // ---- WebUSB ---------------------------------------------------------------
  async function openUsb(c, interactive) {
    if (!('usb' in navigator)) { throw new Error('WebUSB n\'est pas disponible dans ce navigateur. Utilisez Chrome / Edge ou le mode « USB / série ».'); }
    var devices = await navigator.usb.getDevices();
    var dev = devices[0];
    if (!dev) {
      if (!interactive) { throw new Error('Imprimante non associée : cliquez une première fois sur « Ouvrir le tiroir » pour la choisir.'); }
      dev = await navigator.usb.requestDevice({ filters: [{ classCode: 7 }, { classCode: 255 }] });
    }
    await dev.open();
    try {
      if (dev.configuration === null) { await dev.selectConfiguration(1); }
      var target = null;
      dev.configuration.interfaces.some(function (itf) {
        return itf.alternates.some(function (alt) {
          var ep = alt.endpoints.find(function (e) { return e.direction === 'out' && e.type === 'bulk'; });
          if (ep) { target = { itf: itf.interfaceNumber, ep: ep.endpointNumber }; }
          return !!ep;
        });
      });
      if (!target) { throw new Error('Aucune sortie d\'impression trouvée sur ce périphérique USB.'); }
      await dev.claimInterface(target.itf);
      try { await dev.transferOut(target.ep, kick(+c.pin)); } finally { try { await dev.releaseInterface(target.itf); } catch (e) { /* ignoré */ } }
    } catch (e) {
      if (e && e.name === 'SecurityError' || /claim|Access denied/i.test(String(e && e.message))) {
        throw new Error('L\'imprimante est utilisée par le pilote Windows : utilisez le mode « USB / série » (port COM virtuel) ou « pilote d\'impression ».');
      }
      throw e;
    } finally {
      try { await dev.close(); } catch (e) { /* ignoré */ }
    }
  }

  // ---- Pilote d'impression --------------------------------------------------
  function openPrint() {
    return new Promise(function (resolve) {
      var f = document.createElement('iframe');
      f.setAttribute('aria-hidden', 'true');
      f.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0';
      f.srcdoc = '<!doctype html><html><head><style>@page{size:80mm 10mm;margin:0}body{margin:0;font-size:2px}</style></head><body>&nbsp;</body></html>';
      f.onload = function () {
        try { f.contentWindow.focus(); f.contentWindow.print(); } catch (e) { /* ignoré */ }
        setTimeout(function () { f.remove(); resolve(); }, 1500);
      };
      document.body.appendChild(f);
    });
  }

  function log(c, reason, auto) {
    if (!c.logUrl) { return; }
    var body = new URLSearchParams({ _csrf: c.csrf || '', reason: reason || '', auto: auto ? '1' : '0' });
    fetch(c.logUrl, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).catch(function () {});
  }

  var busy = false;

  /**
   * @param {{reason?: string, auto?: boolean, log?: boolean, silent?: boolean}} opts
   *  auto : ouverture automatique (fin de vente) — n'affiche pas le sélecteur de périphérique.
   */
  async function open(opts) {
    opts = opts || {};
    var c = cfg();
    if (busy) { return false; }
    if (c.mode === 'none' || !c.mode) {
      if (!opts.auto) { notify('L\'ouverture du tiroir est désactivée (Paramètres › Point de vente).', 'warning'); }
      return false;
    }
    busy = true;
    try {
      if (c.mode === 'serial') { await openSerial(c, !opts.auto); }
      else if (c.mode === 'usb') { await openUsb(c, !opts.auto); }
      else { await openPrint(); }
      if (opts.log !== false) { log(c, opts.reason, opts.auto); }
      if (!opts.silent) { notify('Tiroir-caisse ouvert.', 'success'); }
      return true;
    } catch (e) {
      if (opts.auto) { if (window.console) { console.warn('Tiroir-caisse :', e && e.message); } return false; } // pas d'alerte après chaque vente
      if (e && e.name === 'NotFoundError') { notify('Aucune imprimante sélectionnée.', 'warning'); }
      else { notify((e && e.message) || 'Impossible d\'ouvrir le tiroir-caisse.', 'danger'); }
      return false;
    } finally {
      busy = false;
    }
  }

  /** Oublie l'imprimante associée (pour en choisir une autre). */
  async function forget() {
    var c = cfg(), n = 0;
    try {
      if (c.mode === 'serial' && 'serial' in navigator) {
        var ports = await navigator.serial.getPorts();
        for (var i = 0; i < ports.length; i++) { if (ports[i].forget) { await ports[i].forget(); n++; } }
      } else if (c.mode === 'usb' && 'usb' in navigator) {
        var devs = await navigator.usb.getDevices();
        for (var j = 0; j < devs.length; j++) { if (devs[j].forget) { await devs[j].forget(); n++; } }
      }
    } catch (e) { /* ignoré */ }
    notify(n ? 'Imprimante dissociée : elle sera redemandée au prochain clic.' : 'Aucune imprimante associée.', 'info');
  }

  window.HOC.drawer = { open: open, forget: forget };

  // Boutons déclaratifs : <button data-drawer-open [data-drawer-reason="…"]>
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-drawer-open]');
    if (b) { e.preventDefault(); open({ reason: b.dataset.drawerReason || '' }); return; }
    var f = e.target.closest('[data-drawer-forget]');
    if (f) { e.preventDefault(); forget(); }
  });
})();
