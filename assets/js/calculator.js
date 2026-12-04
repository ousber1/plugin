/* =====================================================================
   HO CREATIVE — Calculateurs de coûts
   Le calcul est fait par le serveur (App\Services\CostCalculator) : le
   navigateur envoie la saisie et affiche le détail renvoyé.
   ===================================================================== */
(function () {
  'use strict';
  var form = document.getElementById('calcForm');
  if (!form) { return; }
  var $ = function (id) { return document.getElementById(id); };
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
  var fmt = function (n) { var s = (Math.round((+n + Number.EPSILON) * 100) / 100).toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + s[1] + ' DH'; };
  var GROUPS = { material: 'Matières', ink: 'Encre / toner', machine: 'Machine', finishing: 'Finitions', labor: "Main d'œuvre", design: 'Design', installation: 'Installation', transport: 'Transport', extra: 'Divers' };
  var timer = null, seq = 0, last = null;

  function data() {
    var d = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name) { return; }
      if (el.type === 'checkbox') { d[el.name] = el.checked ? 1 : 0; } else { d[el.name] = el.value.trim(); }
    });
    return d;
  }

  function compute() {
    var my = ++seq;
    HOC.fetchJson(form.dataset.compute, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data()) })
      .then(function (d) { if (my !== seq) { return; } if (!d.success) { throw new Error(d.message); } render(d.result); })
      .catch(function (e) {
        if (my !== seq) { return; }
        last = null; $('calcError').textContent = e.message; $('calcError').classList.remove('d-none');
        ['tCost', 'tUnit', 'tProfit', 'tPrice', 'tUnitPrice', 'tTtc'].forEach(function (id) { $(id).textContent = '—'; });
        $('calcLines').innerHTML = ''; $('calcWarnings').innerHTML = ''; $('calcSummary').textContent = '';
      });
  }

  function render(r) {
    last = r;
    $('calcError').classList.add('d-none');
    var groups = {};
    r.lines.forEach(function (l) { (groups[l.group] = groups[l.group] || []).push(l); });
    var html = '';
    Object.keys(groups).forEach(function (g) {
      var sub = groups[g].reduce(function (t, l) { return t + l.amount; }, 0);
      html += '<div class="hoc-calc-group"><div class="hoc-calc-gh"><span>' + esc(GROUPS[g] || g) + '</span><span>' + fmt(sub) + '</span></div>';
      groups[g].forEach(function (l) {
        html += '<div class="hoc-calc-line"><div>' + esc(l.label) + (l.detail ? '<small>' + esc(l.detail) + '</small>' : '') + '</div><span>' + fmt(l.amount) + '</span></div>';
      });
      html += '</div>';
    });
    $('calcLines').innerHTML = html || '<div class="text-body-secondary small">Aucun coût calculé : complétez la saisie ou les paramètres.</div>';
    $('tCost').textContent = fmt(r.total_cost);
    $('tUnit').textContent = fmt(r.unit_cost) + ' × ' + String(r.quantity).replace('.', ',');
    $('tProfit').textContent = fmt(r.profit) + ' (' + String(r.margin_percent).replace('.', ',') + ' %)';
    $('tPrice').textContent = fmt(r.price_ht);
    $('tUnitPrice').textContent = fmt(r.unit_price_ht);
    $('tTtc').textContent = fmt(r.price_ttc) + ' (TVA ' + String(r.tax_rate).replace('.', ',') + ' %)';
    var h = Math.floor(r.minutes / 60), m = r.minutes % 60;
    $('calcTime').innerHTML = '<i class="bi bi-stopwatch"></i> Temps estimé : <strong>' + (r.minutes ? (h ? h + ' h ' : '') + m + ' min' : '—') + '</strong>';
    $('calcSummary').textContent = r.summary && r.summary.text ? r.summary.text : '';
    $('calcWarnings').innerHTML = r.warnings.length ? '<div class="alert alert-warning small mb-0"><i class="bi bi-exclamation-triangle"></i> ' + r.warnings.map(esc).join('<br>') + '</div>' : '';
  }

  function schedule() { clearTimeout(timer); timer = setTimeout(compute, 300); }
  form.addEventListener('input', function (e) { if (e.target.name !== 'title' && !e.target.closest('.hoc-lookup')) { schedule(); } });
  form.addEventListener('change', function (e) { if (e.target.name !== 'title') { schedule(); } });
  form.addEventListener('submit', function (e) { e.preventDefault(); });

  function save(makeQuote) {
    var d = data(); d.make_quote = makeQuote ? 1 : 0;
    var out = $('calcSaved');
    if (!d.title) { out.innerHTML = '<span class="text-danger">Donnez un titre à l\'estimation.</span>'; $('f_title').focus(); return; }
    if (makeQuote && !d.customer_id) { out.innerHTML = '<span class="text-danger">Choisissez le client pour créer le devis.</span>'; return; }
    out.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Enregistrement…';
    HOC.fetchJson(form.dataset.save, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) })
      .then(function (r) {
        if (r.quote_url) { window.location.href = r.quote_url; return; }
        out.innerHTML = '<span class="text-success"><i class="bi bi-check2-circle"></i> Estimation enregistrée.</span> <a href="' + esc(r.url) + '">Voir</a>'
          + (r.quote_error ? '<div class="text-danger">' + esc(r.quote_error) + '</div>' : '');
      })
      .catch(function (e) { out.innerHTML = '<span class="text-danger">' + esc(e.message) + '</span>'; });
  }
  $('calcSave').addEventListener('click', function () { save(false); });
  if ($('calcQuote')) { $('calcQuote').addEventListener('click', function () { save(true); }); }

  compute();
})();
