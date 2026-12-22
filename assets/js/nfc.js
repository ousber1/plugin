/* SMART NFC BUSINESS CARD STUDIO — chiffrage en direct, lignes répétables, station (sondage). */
(function () {
  'use strict';
  const csrf = () => (document.querySelector('input[name="_csrf"]') || {}).value || '';
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // Lignes répétables : <div data-rows="contacts"> + <template data-row-tpl="contacts"> (__i__ remplacé)
  document.querySelectorAll('[data-add-row]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const key = btn.dataset.addRow;
      const box = document.querySelector('[data-rows="' + key + '"]');
      const tpl = document.querySelector('[data-row-tpl="' + key + '"]');
      if (!box || !tpl) return;
      const i = Date.now() % 1e8;
      box.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, String(i)));
    });
  });
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-del-row]');
    if (b) b.closest('.row-item')?.remove();
  });
  // Réseau social déduit de l'URL saisie (instagram.com → Instagram…)
  const NETS = { 'facebook.com': 'facebook', 'fb.com': 'facebook', 'instagram.com': 'instagram', 'linkedin.com': 'linkedin', 'tiktok.com': 'tiktok', 'x.com': 'x', 'twitter.com': 'x',
    'youtube.com': 'youtube', 'youtu.be': 'youtube', 'snapchat.com': 'snapchat', 'behance.net': 'behance', 'wa.me': 'whatsapp', 'pinterest.com': 'pinterest', 'github.com': 'github' };
  document.addEventListener('change', (e) => {
    const inp = e.target.closest('[data-rows="socials"] input[name$="[url]"]');
    if (!inp) return;
    let host = '';
    try { host = new URL(/^https?:\/\//i.test(inp.value) ? inp.value : 'https://' + inp.value).hostname.replace(/^(www|m)\./, ''); } catch (err) { return; }
    const net = NETS[host];
    const sel = inp.closest('.row-item')?.querySelector('select');
    if (net && sel) sel.value = net;
  });

  // Chiffrage en direct (nouvelle commande)
  const qf = document.querySelector('[data-nfc-quote]');
  if (qf) {
    const out = document.getElementById('nfc-quote-out');
    let timer = null;
    const run = () => {
      const fd = new FormData();
      fd.append('card_product_id', qf.querySelector('[name="card_product_id"]').value);
      fd.append('quantity', qf.querySelector('[name="quantity"]').value);
      qf.querySelectorAll('[name="finishings[]"]:checked').forEach((c) => fd.append('finishings[]', c.value));
      fetch(qf.dataset.nfcQuote, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then((r) => r.json()).then((d) => {
          if (!d.success) { out.innerHTML = '<div class="text-danger small">' + esc(d.message) + '</div>'; return; }
          const c = d.cost; const L = out.dataset;
          const money = (v) => Number(v).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' DH';
          let rows = c.lines.map((l) => '<tr><td>' + esc(L['l' + l.key.replace(/_(\w)/g, (m, x) => x.toUpperCase()).replace(/^\w/, (x) => x.toUpperCase())] || l.key) + '<br><small class="text-secondary">' + esc(l.detail) + '</small></td><td>' + money(l.amount) + '</td></tr>').join('');
          out.innerHTML = '<div class="big">' + money(c.total_price) + '</div><div class="small text-secondary mb-2">' + esc(L.unit) + ' : ' + money(c.unit_price)
            + (c.discount_percent > 0 ? ' · ' + esc(L.discount) + ' ' + c.discount_percent + ' %' : '') + '</div>'
            + '<table class="table table-sm nfc-cost mb-1"><tbody>' + rows + '<tr class="fw-semibold"><td>' + esc(L.cost) + ' (' + c.made + ' ' + esc(L.made) + ')</td><td>' + money(c.total_cost) + '</td></tr>'
            + '<tr class="text-success fw-semibold"><td>' + esc(L.profit) + ' (' + c.gross_margin + ' %)</td><td>' + money(c.gross_profit) + '</td></tr></tbody></table>';
        }).catch(() => { out.innerHTML = '<div class="text-danger small">' + esc(out.dataset.error) + '</div>'; });
    };
    qf.addEventListener('input', (e) => { if (e.target.closest('[data-quote-field]')) { clearTimeout(timer); timer = setTimeout(run, 250); } });
    qf.addEventListener('change', (e) => { if (e.target.closest('[data-quote-field]')) run(); });
    const ex = qf.querySelector('[name="profile_id"]');
    const toggle = () => { const box = document.getElementById('nfc-new-profile'); if (box && ex) box.hidden = ex.value !== ''; };
    if (ex) { ex.addEventListener('change', toggle); toggle(); }
    run();
  }

  // Station de programmation : état en direct
  const st = document.querySelector('[data-nfc-station]');
  if (st) {
    const L = st.dataset;
    const draw = (d) => {
      const r = document.getElementById('nfc-live-readers');
      r.innerHTML = d.readers.filter((x) => x.status !== 'disabled').map((x) => '<div class="nfc-reader"><span class="nfc-dot' + (x.online ? ' on' : '') + '"></span><div class="flex-grow-1"><b>' + esc(x.name) + '</b>'
        + (x.demo ? ' <span class="badge text-bg-danger">DEMO</span>' : '') + '<br><small class="text-secondary">' + esc(x.device || L.never) + '</small></div><small>' + esc(x.online ? L.online : L.offline) + '</small></div>').join('') || '<p class="text-secondary small">' + esc(L.noReaders) + '</p>';
      const t = document.getElementById('nfc-live-tasks');
      t.innerHTML = d.tasks.map((x) => { const pct = x.total ? Math.round(x.done / x.total * 100) : 0;
        return '<div class="nfc-reader"><div class="flex-grow-1"><b>' + esc(x.job || x.batch || '—') + '</b> · ' + esc(L['m_' + x.mode] || x.mode) + (x.demo ? ' <span class="badge text-bg-danger">DEMO</span>' : '')
          + '<br><small class="text-secondary">' + esc(x.reader) + '</small><div class="nfc-progress mt-1"><div style="width:' + pct + '%"></div></div><small>' + x.done + '/' + (x.total || '∞') + (x.failed ? ' · <span class="text-danger">' + x.failed + ' ' + esc(L.failed) + '</span>' : '') + '</small></div>'
          + '<form method="post" action="' + esc(L.cancelUrl.replace('/0/', '/' + x.id + '/')) + '"><input type="hidden" name="_csrf" value="' + esc(csrf()) + '"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg"></i></button></form></div>'; }).join('')
        || '<p class="text-secondary small mb-0">' + esc(L.noTasks) + '</p>';
      const g = document.getElementById('nfc-live-log');
      g.innerHTML = d.logs.map((x) => '<tr class="' + (x.ok ? '' : 'bad') + '"><td>' + esc(x.at) + '</td><td>' + esc(x.job || '') + (x.unit ? ' #' + x.unit : '') + '</td><td>' + esc(L['s_' + x.step] || x.step) + '</td><td>'
        + (x.ok ? '<i class="bi bi-check-circle text-success"></i>' : '<i class="bi bi-x-circle text-danger"></i> ' + esc(x.code || '')) + (x.demo ? ' <span class="badge text-bg-danger">DEMO</span>' : '') + '</td><td class="qr-mono">' + esc(x.uid || '') + '</td><td class="small">' + esc(x.msg || '') + '</td></tr>').join('');
      document.getElementById('nfc-live-at').textContent = d.at;
    };
    const poll = () => fetch(L.nfcStation, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).then((d) => { if (d.success) draw(d); }).catch(() => {});
    poll();
    setInterval(() => { if (!document.hidden) poll(); }, 2500);
  }
})();
