/* HO CREATIVE — éditeur de lignes d'achat (commandes, factures, retours fournisseurs). */
(function () {
  'use strict';
  var box = document.querySelector('[data-purchase-lines]');
  if (!box) { return; }
  var body = box.querySelector('[data-lines-body]');
  var tpl = document.querySelector('[data-line-template]');
  var typeSel = box.querySelector('[data-add-type]');
  var lookup = box.querySelector('[data-add-lookup]');
  var form = box.closest('form');
  var supplierSel = form ? form.querySelector('[name="supplier_id"]') : null;
  var num = function (v) { var n = parseFloat(String(v || '').replace(/[\s  ]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; };
  var fmt = function (n, d) { return new Intl.NumberFormat('fr-FR', { minimumFractionDigits: d === undefined ? 2 : d, maximumFractionDigits: d === undefined ? 2 : d }).format(n).replace(/ /g, ' '); };

  function recalc() {
    var ht = 0, tax = 0, rows = body.querySelectorAll('[data-line]');
    rows.forEach(function (tr) {
      var line = Math.round(num(tr.querySelector('[data-qty]').value) * num(tr.querySelector('[data-cost]').value) * 100) / 100;
      var rate = tr.querySelector('[data-tax]') ? num(tr.querySelector('[data-tax]').value) : 0;
      tr.querySelector('[data-line-total]').textContent = fmt(line);
      ht += line; tax += line * rate / 100;
    });
    tax = Math.round(tax * 100) / 100;
    box.querySelector('[data-sum-ht]').textContent = fmt(ht);
    box.querySelector('[data-sum-tax]').textContent = fmt(tax);
    box.querySelector('[data-sum-ttc]').textContent = fmt(ht + tax) + ' DH';
    box.querySelector('[data-empty-row]').classList.toggle('d-none', rows.length > 0);
  }

  function addLine(type, item) {
    var tr = tpl.content.firstElementChild.cloneNode(true);
    tr.querySelector('[name="item_type[]"]').value = type;
    tr.querySelector('[name="item_id[]"]').value = item ? item.id : 0;
    tr.querySelector('.input-group-text .bi').classList.add(type === 'material' ? 'bi-layers' : (type === 'product' ? 'bi-box' : 'bi-pencil'));
    var desc = tr.querySelector('[name="description[]"]');
    if (item) {
      desc.value = item.name;
      if (item.unit) { var u = tr.querySelector('[data-unit]'); u.textContent = item.unit; u.classList.remove('d-none'); }
      if (type === 'product' && item.tax_rate !== undefined) { tr.querySelector('[data-tax]').value = String(Math.round(item.tax_rate)); }
      var url = box.dataset.priceUrl + (box.dataset.priceUrl.indexOf('?') >= 0 ? '&' : '?') + 'type=' + type + '&id=' + item.id + '&supplier=' + (supplierSel ? supplierSel.value : '');
      window.HOC.fetchJson(url).then(function (d) {
        if (d.price !== null) {
          tr.querySelector('[data-cost]').value = fmt(d.price, d.price % 1 ? 4 : 2);
          var h = tr.querySelector('[data-price-hint]'); h.textContent = d.source; h.classList.remove('d-none');
          recalc();
        }
      }).catch(function () {});
    }
    body.appendChild(tr);
    recalc();
    (item ? tr.querySelector('[data-qty]') : desc).focus();
    if (item) { tr.querySelector('[data-qty]').select(); }
  }

  typeSel.addEventListener('change', function () { lookup.dataset.lookup = typeSel.selectedOptions[0].dataset.url; });
  lookup.addEventListener('hoc:lookup', function (e) {
    addLine(typeSel.value, e.detail);
    lookup.querySelector('[data-lookup-input]').value = '';
    lookup.querySelector('[data-lookup-value]').value = '';
  });
  var free = box.querySelector('[data-add-free]');
  if (free) { free.addEventListener('click', function () { addLine('free', null); }); }
  body.addEventListener('click', function (e) {
    var b = e.target.closest('[data-remove]');
    if (b) { b.closest('[data-line]').remove(); recalc(); }
  });
  body.addEventListener('input', recalc);
  body.addEventListener('change', recalc);
  // Une ligne doit exister à l'envoi
  if (form) {
    form.addEventListener('submit', function (e) {
      if (!body.querySelector('[data-line]')) { e.preventDefault(); alert('Ajoutez au moins une ligne.'); }
    });
  }
  recalc();
})();
