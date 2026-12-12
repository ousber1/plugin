/* =====================================================================
   HO CREATIVE — Point de vente (application cliente)
   Le navigateur calcule les totaux pour l'affichage avec le même
   algorithme que App\Services\SaleCalculator ; le serveur recalcule et
   contrôle tout à l'encaissement (prix, remises, permissions, crédit).
   ===================================================================== */
(function () {
  'use strict';
  var cfgEl = document.getElementById('posConfig');
  if (!cfgEl) { return; }
  var CFG = JSON.parse(cfgEl.textContent);
  var HOC = window.HOC;
  var $ = function (id) { return document.getElementById(id); };
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
  var num = function (v) { var n = parseFloat(String(v == null ? '' : v).replace(/[\s  ]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; };
  var r2 = function (n) { return Math.round((n + Number.EPSILON) * 100) / 100; };
  var fmt = function (n) {
    var s = r2(n).toFixed(2).split('.');
    return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + s[1];
  };
  var money = function (n) { return fmt(n) + ' ' + CFG.config.currency; };
  var bs = function (id) { return bootstrap.Modal.getOrCreateInstance($(id)); };
  var STORE = 'hoc-pos-cart', PREFS = 'hoc-pos-prefs';
  var prefs = { view: 'grid', sound: !!CFG.config.sound, autoPrint: !!CFG.config.autoPrint, sort: '', inStock: false };
  try { Object.assign(prefs, JSON.parse(localStorage.getItem(PREFS) || '{}')); } catch (e) { /* ignoré */ }
  function savePrefs() { try { localStorage.setItem(PREFS, JSON.stringify(prefs)); } catch (e) { /* ignoré */ } }

  /** Bip court (Web Audio) à l'ajout d'un article. */
  var audioCtx = null;
  function beep(ok) {
    if (!prefs.sound) { return; }
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      var o = audioCtx.createOscillator(), g = audioCtx.createGain();
      o.frequency.value = ok === false ? 220 : 1046; o.type = 'sine'; g.gain.value = 0.06;
      o.connect(g); g.connect(audioCtx.destination); o.start(); o.stop(audioCtx.currentTime + (ok === false ? 0.25 : 0.07));
    } catch (e) { /* audio indisponible */ }
  }

  /* ------------------------------------------------------------------
     État du panier
     ------------------------------------------------------------------ */
  var state = {
    customer: { id: CFG.walkIn.id, name: CFG.walkIn.name, walk_in: true },
    items: [], discount_type: 'percent', discount_value: 0, notes: '', draft_id: null
  };
  var seq = 0;

  function save() { try { localStorage.setItem(STORE, JSON.stringify(state)); } catch (e) { /* stockage indisponible */ } }
  function restore() {
    try {
      var s = JSON.parse(localStorage.getItem(STORE) || 'null');
      if (s && Array.isArray(s.items)) { state = s; s.items.forEach(function (it) { it.key = ++seq; }); }
    } catch (e) { /* ignoré */ }
  }

  /** Quantité facturée (surface en m² pour les travaux au m²). */
  function billedQty(it) {
    if (it.is_area) { return Math.round(num(it.width) * num(it.height) / 10000 * num(it.quantity) * 1000) / 1000; }
    return num(it.quantity);
  }

  /** Miroir de SaleCalculator::compute(). */
  function compute() {
    var subtotal = 0;
    var lines = state.items.map(function (it) {
      var gross = r2(billedQty(it) * num(it.unit_price) * (1 - num(it.discount_percent) / 100));
      subtotal += gross;
      return { it: it, gross: gross };
    });
    subtotal = r2(subtotal);
    var dv = num(state.discount_value), discount = 0;
    if (state.discount_type === 'percent') { discount = r2(subtotal * Math.max(0, Math.min(100, dv)) / 100); }
    else if (state.discount_type === 'amount') { discount = r2(Math.max(0, Math.min(subtotal, dv))); }
    var allocated = 0, largest = -1;
    lines.forEach(function (l, i) {
      l.share = subtotal > 0 ? r2(discount * l.gross / subtotal) : 0; allocated += l.share;
      if (largest < 0 || l.gross > lines[largest].gross) { largest = i; }
    });
    if (largest >= 0) { lines[largest].share = r2(lines[largest].share + (discount - allocated)); }
    var tax = 0, net = 0;
    lines.forEach(function (l) {
      var n = r2(l.gross - l.share), t = r2(n * num(l.it.tax_rate) / 100);
      l.net = n; l.tax = t; l.ttc = r2(n + t); l.grossTtc = r2(l.gross * (1 + num(l.it.tax_rate) / 100));
      net += n; tax += t;
    });
    return { lines: lines, subtotal: subtotal, discount: discount, tax: r2(tax), total: r2(net + tax) };
  }

  /* ------------------------------------------------------------------
     Catalogue
     ------------------------------------------------------------------ */
  var grid = $('posGrid'), search = $('posSearch'), currentCat = 'quick', lastItems = [], searchTimer = null, reqSeq = 0;

  function loadProducts(q, cat) {
    var my = ++reqSeq;
    var url = CFG.urls.products + (CFG.urls.products.indexOf('?') >= 0 ? '&' : '?') + new URLSearchParams({ q: q || '', category: cat || '', customer_id: state.customer.id });
    grid.classList.add('loading');
    return HOC.fetchJson(url).then(function (d) {
      if (my !== reqSeq) { return d; }
      lastItems = arrange(d.items);
      renderGrid(lastItems, q);
      return d;
    }).finally(function () { grid.classList.remove('loading'); });
  }

  /** Tri et filtre choisis par le caissier (appliqués côté navigateur sur la page de résultats). */
  function arrange(items) {
    var list = items.slice();
    if (prefs.inStock) { list = list.filter(function (it) { return !it.track_stock || it.stock > 0; }); }
    var ttc = function (it) { return it.price * (1 + it.tax_rate / 100); };
    if (prefs.sort === 'name') { list.sort(function (a, b) { return a.name.localeCompare(b.name, 'fr'); }); }
    if (prefs.sort === 'price_asc') { list.sort(function (a, b) { return ttc(a) - ttc(b); }); }
    if (prefs.sort === 'price_desc') { list.sort(function (a, b) { return ttc(b) - ttc(a); }); }
    if (prefs.sort === 'stock') { list.sort(function (a, b) { return (b.track_stock ? b.stock : 1e9) - (a.track_stock ? a.stock : 1e9); }); }
    return list;
  }

  /** Initiales colorées quand l'article n'a pas de photo. */
  function monogram(name) {
    var w = String(name || '?').replace(/[^\p{L}\p{N} ]/gu, ' ').trim().split(/\s+/).filter(Boolean);
    return ((w[0] || '?').charAt(0) + (w[1] ? w[1].charAt(0) : (w[0] || '').charAt(1) || '')).toUpperCase();
  }

  /** Quantité déjà au panier pour un article du catalogue (pastille sur la carte). */
  function inCart(it) {
    return state.items.reduce(function (t, x) {
      return t + ((x.type === it.type && (x.product_id || x.pack_id) === it.id) ? num(x.quantity) : 0);
    }, 0);
  }
  function refreshBadges() {
    grid.querySelectorAll('.pos-card').forEach(function (b) {
      var it = lastItems[+b.dataset.i]; if (!it) { return; }
      var q = inCart(it), badge = b.querySelector('.pos-card-qty');
      b.classList.toggle('in-cart', q > 0);
      if (badge) { badge.textContent = q > 0 ? String(r2(q)).replace('.', ',') : ''; }
    });
  }

  function renderGrid(items, q) {
    if (!items.length) {
      grid.innerHTML = '<div class="pos-empty"><i class="bi bi-search"></i>' + (q ? 'Aucun article pour « ' + esc(q) + ' ».' : (currentCat === 'quick' ? 'Aucun bouton rapide : cochez « Bouton rapide au point de vente » sur vos articles les plus vendus.' : 'Aucun article dans cette catégorie.'))
        + '<button class="btn btn-sm btn-outline-dark mt-2" type="button" data-custom>Ajouter un article libre</button></div>';
      return;
    }
    grid.innerHTML = items.map(function (it, i) {
      var low = it.track_stock && it.stock <= 0;
      return '<button type="button" class="pos-card' + (low ? ' out' : '') + '" data-i="' + i + '" style="--accent:' + esc(it.color || '#6c757d') + '">'
        + '<span class="pos-card-qty" aria-label="Quantité au panier"></span>'
        + '<span class="pos-card-img">' + (it.image ? '<img src="' + esc(it.image) + '" alt="" loading="lazy">'
          : '<span class="pos-mono">' + esc(monogram(it.name)) + '</span>' + (it.type === 'pack' ? '<i class="bi bi-boxes pos-card-kind"></i>' : (it.is_area ? '<i class="bi bi-aspect-ratio pos-card-kind"></i>' : ''))) + '</span>'
        + '<span class="pos-card-name">' + esc(it.name) + '</span>'
        + '<span class="pos-card-price">' + money(it.price * (1 + it.tax_rate / 100)) + '<small> / ' + esc(it.unit) + '</small></span>'
        + (it.track_stock ? '<span class="pos-card-stock' + (low ? ' text-danger' : '') + '">Stock ' + fmt(it.stock).replace(',00', '') + '</span>' : '')
        + (it.source === 'customer' ? '<span class="pos-card-tag">Prix client</span>' : (it.source === 'price_list' ? '<span class="pos-card-tag">Tarif</span>' : ''))
        + '</button>';
    }).join('');
    refreshBadges();
  }

  grid.addEventListener('click', function (e) {
    if (e.target.closest('[data-custom]')) { openCustom(); return; }
    var b = e.target.closest('.pos-card'); if (!b) { return; }
    var ps = parseSearch();
    addItem(lastItems[+b.dataset.i], ps.mult);
    if (ps.mult !== 1) { search.value = ps.q; }
  });

  $('posChips').addEventListener('click', function (e) {
    var c = e.target.closest('.pos-chip'); if (!c) { return; }
    document.querySelectorAll('.pos-chip').forEach(function (x) { x.classList.toggle('active', x === c); });
    // Sous-catégories de la catégorie choisie
    document.querySelectorAll('.pos-subchips').forEach(function (row) { row.classList.toggle('d-none', row.dataset.parent !== c.dataset.cat); });
    currentCat = c.dataset.cat; search.value = '';
    loadProducts('', currentCat);
  });
  document.querySelectorAll('.pos-subchips').forEach(function (row) {
    row.addEventListener('click', function (e) {
      var c = e.target.closest('.pos-subchip'); if (!c) { return; }
      var on = !c.classList.contains('active');
      row.querySelectorAll('.pos-subchip').forEach(function (x) { x.classList.toggle('active', on && x === c); });
      currentCat = on ? c.dataset.cat : row.dataset.parent; search.value = '';
      loadProducts('', currentCat);
    });
  });

  /** « 3*code » : multiplicateur de quantité devant la recherche. */
  function parseSearch() {
    var v = search.value.trim(), m = v.match(/^(\d+(?:[.,]\d+)?)\s*\*\s*(.*)$/);
    return m ? { mult: Math.max(0.001, num(m[1])), q: m[2].trim() } : { mult: 1, q: v };
  }
  search.addEventListener('input', function () {
    clearTimeout(searchTimer);
    var q = parseSearch().q;
    searchTimer = setTimeout(function () { loadProducts(q, q ? '' : currentCat); }, 220);
  });
  // Scanner de codes-barres : saisie rapide terminée par Entrée → ajout direct si correspondance exacte
  search.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter') { return; }
    e.preventDefault();
    clearTimeout(searchTimer);
    var ps = parseSearch(), q = ps.q; if (!q) { return; }
    loadProducts(q, '').then(function (d) {
      var hit = d.exact || (d.items.length === 1 ? d.items[0] : null);
      if (hit) { addItem(hit, ps.mult); search.value = ''; search.focus(); } else if (!d.items.length) { beep(false); }
    });
  });

  /* ------------------------------------------------------------------
     Ajout au panier
     ------------------------------------------------------------------ */
  var pendingArea = null;

  function addItem(p, mult) {
    if (!p) { return; }
    mult = mult && mult > 0 ? mult : 1;
    if (!p.decimal) { mult = Math.max(1, Math.round(mult)); }
    if (p.is_area) { pendingArea = p; openArea(p, Math.max(1, Math.round(mult))); return; }
    // Même article sans modification : on incrémente la quantité
    var same = state.items.find(function (it) {
      return it.type === p.type && (it.product_id || it.pack_id) === p.id && !it.is_area && !it.manual_price && num(it.discount_percent) === num(p.discount);
    });
    if (same) { same.quantity = r2(num(same.quantity) + mult); }
    else { state.items.push(fromCatalog(p, { quantity: mult })); }
    render(); flash(same ? state.items.indexOf(same) : state.items.length - 1); beep();
  }

  function fromCatalog(p, extra) {
    return Object.assign({
      key: ++seq, type: p.type, product_id: p.type === 'product' ? p.id : null, pack_id: p.type === 'pack' ? p.id : null,
      name: p.name, code: p.code, unit: p.unit, is_area: !!p.is_area, decimal: !!p.decimal, quantity: 1, width: null, height: null,
      unit_price: p.price, catalog_price: p.price, min_price: p.min_price || 0, discount_percent: p.discount || 0,
      default_discount: p.discount || 0, tax_rate: p.tax_rate, allow_override: p.allow_override !== false, manual_price: false, notes: '', stamp: !!p.stamp
    }, extra);
  }

  function openArea(p, copies) {
    $('areaProduct').textContent = p.name + ' — ' + money(p.price * (1 + p.tax_rate / 100)) + ' TTC / m²';
    $('aW').value = ''; $('aH').value = ''; $('aQ').value = String(copies || 1); areaPreview();
    bs('areaModal').show();
    setTimeout(function () { $('aW').focus(); }, 300);
  }
  function areaPreview() {
    var s = num($('aW').value) * num($('aH').value) / 10000 * Math.max(1, num($('aQ').value));
    var p = pendingArea;
    $('areaPreview').innerHTML = 'Surface : <strong>' + fmt(s).replace(/,?0+$/, '') + ' m²</strong>' + (p ? ' · ' + money(s * p.price * (1 + p.tax_rate / 100)) + ' TTC' : '');
  }
  ['aW', 'aH', 'aQ'].forEach(function (id) { $(id).addEventListener('input', areaPreview); });
  $('areaForm').addEventListener('submit', function (e) {
    e.preventDefault();
    if (num($('aW').value) <= 0 || num($('aH').value) <= 0) { return; }
    state.items.push(fromCatalog(pendingArea, { width: num($('aW').value), height: num($('aH').value), quantity: Math.max(1, Math.round(num($('aQ').value))) }));
    bs('areaModal').hide(); render(); flash(state.items.length - 1); beep();
  });

  function openCustom() {
    $('customForm').reset(); bs('customModal').show();
    setTimeout(function () { $('cDesc').focus(); }, 300);
  }
  $('posCustomBtn').addEventListener('click', openCustom);
  $('customForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var rate = num($('cTax').value), price = num($('cPrice').value);
    if ($('cPriceMode').value === 'ttc' && rate > 0) { price = Math.round(price / (1 + rate / 100) * 10000) / 10000; }
    var unitSel = $('cUnit').selectedOptions[0];
    state.items.push({
      key: ++seq, type: 'custom', product_id: null, pack_id: null, name: $('cDesc').value.trim(), description: $('cDesc').value.trim(), code: '',
      unit: unitSel ? unitSel.dataset.symbol : 'u', unit_id: unitSel ? +unitSel.value : null, is_area: false, decimal: true,
      quantity: Math.max(0.001, num($('cQty').value)), unit_price: price, catalog_price: price, min_price: 0, discount_percent: 0, default_discount: 0,
      tax_rate: rate, allow_override: true, manual_price: false, notes: '', save_to_catalog: $('cSave') ? $('cSave').checked : false
    });
    bs('customModal').hide(); render(); flash(state.items.length - 1);
  });

  /* ------------------------------------------------------------------
     Rendu du panier
     ------------------------------------------------------------------ */
  var linesEl = $('posLines');

  function render() {
    var c = compute();
    if (!state.items.length) {
      linesEl.innerHTML = '<div class="pos-empty-cart"><i class="bi bi-cart3"></i><div>Panier vide</div><small>Touchez un article ou scannez un code-barres</small></div>';
    } else {
      linesEl.innerHTML = c.lines.map(function (l, i) {
        var it = l.it, canPrice = CFG.perms.override && it.allow_override, canDisc = CFG.perms.discount;
        var below = it.min_price > 0 && num(it.unit_price) * (1 - num(it.discount_percent) / 100) < it.min_price - 0.0049;
        return '<div class="pos-line' + (below ? ' warn' : '') + '" data-k="' + it.key + '">'
          + '<div class="pos-line-head"><div class="pos-line-name">' + esc(it.name) + (it.type === 'custom' ? ' <span class="badge text-bg-light border">libre</span>' : '')
          + (it.type === 'pack' ? ' <span class="badge text-bg-dark">pack</span>' : '') + (it.manual_price ? ' <span class="badge text-bg-warning">prix modifié</span>' : '')
          + '</div><span class="text-nowrap"><button class="btn btn-sm btn-link pos-line-dup p-0 me-2" data-act="dup" title="Dupliquer la ligne" aria-label="Dupliquer"><i class="bi bi-copy"></i></button>'
          + '<button class="btn btn-sm btn-link text-danger p-0" data-act="remove" aria-label="Retirer"><i class="bi bi-x-lg"></i></button></span></div>'
          + (it.is_area ? '<div class="pos-line-dims"><input class="form-control form-control-sm" data-f="width" value="' + fmt(it.width).replace(',00', '') + '" inputmode="decimal" aria-label="Largeur cm"> × '
            + '<input class="form-control form-control-sm" data-f="height" value="' + fmt(it.height).replace(',00', '') + '" inputmode="decimal" aria-label="Hauteur cm"> cm'
            + ' <span class="text-body-secondary">= ' + fmt(billedQty(it)).replace(/,?0+$/, '') + ' m²</span></div>' : '')
          + '<div class="pos-line-body">'
          + '<div class="pos-qty"><button class="btn btn-sm btn-outline-secondary" data-act="minus" aria-label="Moins">−</button>'
          + '<input class="form-control form-control-sm" data-f="quantity" value="' + String(num(it.quantity)).replace('.', ',') + '" inputmode="decimal" aria-label="Quantité">'
          + '<button class="btn btn-sm btn-outline-secondary" data-act="plus" aria-label="Plus">+</button></div>'
          + '<div class="pos-price"><label>PU HT</label><input class="form-control form-control-sm" data-f="unit_price" value="' + fmt(it.unit_price) + '" inputmode="decimal"' + (canPrice ? '' : ' readonly') + ' aria-label="Prix unitaire HT"></div>'
          + '<div class="pos-disc' + (canDisc || num(it.discount_percent) ? '' : ' d-none') + '"><label>Rem. %</label><input class="form-control form-control-sm" data-f="discount_percent" value="' + String(num(it.discount_percent)).replace('.', ',') + '" inputmode="decimal"' + (canDisc ? '' : ' readonly') + ' aria-label="Remise %"></div>'
          + '<div class="pos-line-total">' + money(l.grossTtc) + '<small>TTC · TVA ' + String(num(it.tax_rate)).replace('.', ',') + ' %</small></div>'
          + '</div>'
          + (below ? '<div class="small text-danger"><i class="bi bi-exclamation-triangle"></i> Sous le prix minimum (' + money(it.min_price) + ' HT)' + (CFG.perms.belowMin ? '' : ' : non autorisé') + '</div>' : '')
          + (it.stamp ? '<div class="small text-warning-emphasis"><i class="bi bi-patch-check"></i> Cachet : client identifié et justificatifs légaux obligatoires</div>' : '')
          + '<input class="form-control form-control-sm pos-line-note' + (it.notes ? '' : ' empty') + '" data-f="notes" value="' + esc(it.notes || '') + '" placeholder="' + (it.stamp ? '+ texte du cachet (raison sociale, ICE, adresse…)' : '+ précision (finition, couleur, délai…)') + '" maxlength="255" aria-label="Précision">'
          + '</div>';
      }).join('');
    }
    $('posSubtotal').textContent = money(c.subtotal);
    $('posDiscountRow').classList.toggle('d-none', c.discount <= 0);
    $('posDiscount').textContent = '−' + money(c.discount);
    $('posTax').textContent = money(c.tax);
    $('posTotal').textContent = money(c.total);
    $('posPay').disabled = !state.items.length;
    $('posSuspend').disabled = !state.items.length;
    var count = state.items.reduce(function (t, it) { return t + (it.decimal || it.is_area ? 1 : num(it.quantity)); }, 0);
    $('posCount').textContent = r2(count); $('posCountM').textContent = r2(count);
    $('posTotalM').textContent = money(c.total); $('posPayM').disabled = !state.items.length;
    $('posMobileBar').classList.toggle('has-items', state.items.length > 0);
    refreshBadges();
    broadcastCart(c, count);
    save();
    return c;
  }

  function flash(i) {
    var el = linesEl.children[i];
    if (el) { el.classList.add('added'); el.scrollIntoView({ block: 'nearest' }); setTimeout(function () { el.classList.remove('added'); }, 600); }
  }

  function itemByEl(el) { var k = +el.closest('.pos-line').dataset.k; return state.items.find(function (x) { return x.key === k; }); }

  linesEl.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]'); if (!b) { return; }
    var it = itemByEl(b);
    if (b.dataset.act === 'remove') { state.items.splice(state.items.indexOf(it), 1); }
    if (b.dataset.act === 'dup') {
      var copy = JSON.parse(JSON.stringify(it)); copy.key = ++seq;
      state.items.splice(state.items.indexOf(it) + 1, 0, copy); render(); flash(state.items.indexOf(copy)); return;
    }
    if (b.dataset.act === 'plus') { it.quantity = num(it.quantity) + 1; }
    if (b.dataset.act === 'minus') { it.quantity = Math.max(it.decimal ? 0.001 : 1, num(it.quantity) - 1); }
    render();
  });
  linesEl.addEventListener('change', function (e) {
    var f = e.target.dataset.f; if (!f) { return; }
    var it = itemByEl(e.target);
    if (f === 'notes') { it.notes = e.target.value.trim(); save(); return; }
    var v = num(e.target.value);
    if (f === 'quantity') { v = it.decimal || it.is_area ? Math.max(0.001, v) : Math.max(1, Math.round(v)); if (it.is_area) { v = Math.max(1, Math.round(v)); } }
    if (f === 'unit_price') { v = Math.max(0, v); it.manual_price = Math.abs(v - it.catalog_price) > 0.0049; }
    if (f === 'discount_percent') { v = Math.max(0, Math.min(100, v)); if (v > CFG.config.maxDiscount && !CFG.perms.override) { alert('Remise maximale autorisée : ' + CFG.config.maxDiscount + ' %'); v = CFG.config.maxDiscount; } }
    if (f === 'width' || f === 'height') { v = Math.max(0.1, v); }
    it[f] = v; render();
  });
  linesEl.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('input')) { e.target.blur(); } });

  $('posDiscountValue').addEventListener('input', function () { state.discount_value = num(this.value); render(); markQuickDisc(); });
  function markQuickDisc() {
    document.querySelectorAll('#posQuickDisc [data-disc]').forEach(function (b) {
      b.classList.toggle('active', state.discount_type === 'percent' && num(b.dataset.disc) > 0 && num(b.dataset.disc) === num(state.discount_value));
    });
  }
  if ($('posQuickDisc')) {
    $('posQuickDisc').addEventListener('click', function (e) {
      var b = e.target.closest('[data-disc]'); if (!b) { return; }
      var v = num(b.dataset.disc);
      if (v > CFG.config.maxDiscount && !CFG.perms.override) { alert('Remise maximale autorisée : ' + CFG.config.maxDiscount + ' %'); return; }
      state.discount_type = 'percent'; state.discount_value = v;
      $('posDiscountType').value = 'percent'; $('posDiscountValue').value = v ? String(v).replace('.', ',') : '';
      render(); markQuickDisc();
    });
  }
  $('posDiscountType').addEventListener('change', function () { state.discount_type = this.value; render(); markQuickDisc(); });
  $('posNotesToggle').addEventListener('click', function () { $('posNotes').classList.toggle('d-none'); $('posNotes').focus(); });
  $('posNotes').addEventListener('input', function () { state.notes = this.value; save(); });

  function clearCart() {
    state.items = []; state.discount_value = 0; state.notes = ''; state.draft_id = null;
    $('posDiscountValue').value = ''; $('posNotes').value = ''; $('posNotes').classList.add('d-none'); markQuickDisc();
    setCustomer({ id: CFG.walkIn.id, name: CFG.walkIn.name, walk_in: true }, false);
    render();
  }
  $('posClear').addEventListener('click', function () { if (!state.items.length || confirm('Vider le panier ?')) { clearCart(); search.focus(); } });
  $('posClearTop').addEventListener('click', function () { $('posClear').click(); });

  /* Panier plein écran sur tablette / mobile */
  function cartSheet(open) { document.body.classList.toggle('pos-cart-open', open); if (open) { $('posCart').scrollTop = 0; } }
  $('posCartOpen').addEventListener('click', function () { cartSheet(true); });
  $('posCartClose').addEventListener('click', function () { cartSheet(false); });
  $('posPayM').addEventListener('click', function () { cartSheet(false); openPay(); });

  /* ------------------------------------------------------------------
     Écran client (second écran, même navigateur)
     ------------------------------------------------------------------ */
  var channel = 'BroadcastChannel' in window ? new BroadcastChannel('hoc-pos-display') : null;
  var lastCartMsg = null;
  function sendDisplay(msg) {
    if (channel) { try { channel.postMessage(msg); } catch (e) { /* ignoré */ } }
    try { localStorage.setItem('hoc-pos-display', JSON.stringify(msg)); } catch (e) { /* ignoré */ }
  }
  function broadcastCart(c, count) {
    lastCartMsg = { type: 'cart', data: {
      customer: state.customer.walk_in ? '' : state.customer.name, count: r2(count),
      subtotal: c.subtotal, discount: c.discount, tax: c.tax, total: c.total,
      lines: c.lines.map(function (l) {
        var q = billedQty(l.it);
        return { name: l.it.name, qty: (l.it.is_area ? fmt(l.it.width).replace(',00', '') + '×' + fmt(l.it.height).replace(',00', '') + ' cm · ' : '') + String(r2(q)).replace('.', ',') + ' ' + (l.it.is_area ? 'm²' : (l.it.unit || '')),
          unit: r2(num(l.it.unit_price) * (1 + num(l.it.tax_rate) / 100)), discount: num(l.it.discount_percent) || 0, note: l.it.notes || '', total: l.grossTtc };
      })
    } };
    sendDisplay(lastCartMsg);
  }
  if (channel) { channel.onmessage = function (e) { if (e.data && e.data.type === 'hello' && lastCartMsg) { channel.postMessage(lastCartMsg); } }; }

  /* Horloge de l'en-tête */
  function tick() { var el = $('posClock'); if (el) { el.textContent = new Date().toLocaleString('fr-FR', { weekday: 'short', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }); } }
  tick(); setInterval(tick, 20000);

  /* ------------------------------------------------------------------
     Client
     ------------------------------------------------------------------ */
  var custBox = $('posCustomerLookup'), custInfo = $('posCustomerInfo');

  function setCustomer(c, reprice) {
    state.customer = c;
    custBox.querySelector('[data-lookup-input]').value = c.walk_in ? '' : c.name;
    custBox.querySelector('[data-lookup-value]').value = c.walk_in ? '' : c.id;
    renderCustomer();
    if (reprice !== false) { repriceCart(); loadProducts(search.value.trim(), search.value.trim() ? '' : currentCat); }
    save();
  }
  function renderCustomer() {
    var c = state.customer;
    if (c.walk_in || !c.balance && c.balance !== 0) {
      custInfo.innerHTML = c.walk_in ? '<span class="text-body-secondary small"><i class="bi bi-shop"></i> Client comptoir — tarif détail</span>' : '';
      return;
    }
    custInfo.innerHTML = '<span class="badge text-bg-light border">' + esc(c.price_list || 'Détail') + '</span>'
      + (c.group_discount ? ' <span class="badge text-bg-light border">Remise groupe ' + String(c.group_discount).replace('.', ',') + ' %</span>' : '')
      + ' <span class="small ' + (c.balance > 0.004 ? 'text-danger' : 'text-body-secondary') + '">Solde ' + money(c.balance) + '</span>'
      + (c.credit_limit > 0 ? ' <span class="small text-body-secondary">· crédit dispo. ' + money(c.credit_available) + '</span>' : '')
      + (c.points ? ' <span class="small text-body-secondary">· ' + c.points + ' pts</span>' : '');
  }
  custBox.addEventListener('hoc:lookup', function (e) {
    HOC.fetchJson(HOC.withId(CFG.urls.customer, e.detail.id)).then(function (d) { setCustomer(d.customer, true); });
  });
  $('posCustomerReset').addEventListener('click', function () { setCustomer({ id: CFG.walkIn.id, name: CFG.walkIn.name, walk_in: true }, true); });

  /** Applique les prix du client aux lignes dont le prix n'a pas été modifié manuellement. */
  function repriceCart() {
    var ids = state.items.filter(function (it) { return it.type === 'product'; }).map(function (it) { return it.product_id; });
    if (!ids.length) { render(); return; }
    HOC.fetchJson(CFG.urls.prices, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ customer_id: state.customer.id, product_ids: ids }) })
      .then(function (d) {
        state.items.forEach(function (it) {
          var p = it.type === 'product' ? d.prices[it.product_id] : null; if (!p) { return; }
          if (!it.manual_price) { it.unit_price = p.price; }
          if (num(it.discount_percent) === num(it.default_discount)) { it.discount_percent = p.discount; }
          it.catalog_price = p.price; it.default_discount = p.discount; it.min_price = p.min_price; it.tax_rate = p.tax_rate;
        });
        render();
      });
  }

  /* ------------------------------------------------------------------
     Encaissement
     ------------------------------------------------------------------ */
  var payState = {};

  function openPay() {
    if (!state.items.length) { return; }
    if (CFG.config.stampBlockWalkIn && state.customer.walk_in && state.items.some(function (it) { return it.stamp; })) {
      toast('Ce panier contient un cachet : sélectionnez ou créez la fiche du client (justificatifs légaux obligatoires).');
      var ci = custBox.querySelector('[data-lookup-input]'); if (ci) { ci.focus(); }
      return;
    }
    var c = compute();
    payState = { total: c.total, amounts: {}, refs: {} };
    activeAmount = null; freshAmount = true; notesUsed = false;
    var cashM = CFG.methods.find(function (m) { return m.cash; });
    if (cashM) { payState.amounts[cashM.id] = c.total; }
    $('payTotal').textContent = money(c.total);
    $('payError').classList.add('d-none');
    var cust = state.customer;
    $('payCreditInfo').innerHTML = cust.walk_in ? 'Client comptoir : paiement intégral requis (sélectionnez un client pour une vente à crédit).'
      : (cust.credit_limit > 0 ? 'Crédit disponible : <strong>' + money(cust.credit_available) + '</strong>' : 'Aucun crédit autorisé pour ce client.');
    renderPay();
    $('payNotes').classList.toggle('d-none', !cashInput());
    bs('payModal').show();
    setTimeout(function () { var f = $('payMethods').querySelector('input'); if (f) { f.focus(); f.select(); } }, 350);
  }

  function renderPay() {
    var total = payState.total;
    $('payMethods').innerHTML = CFG.methods.filter(function (m) { return !m.credit; }).map(function (m) {
      var v = payState.amounts[m.id];
      var quick = m.cash ? [total, Math.ceil(total / 10) * 10, Math.ceil(total / 50) * 50, Math.ceil(total / 100) * 100, Math.ceil(total / 200) * 200]
        .filter(function (x, i, a) { return a.indexOf(x) === i; }).slice(0, 4) : [];
      return '<div class="pos-pay-method' + (v ? ' active' : '') + '" data-m="' + m.id + '">'
        + '<div class="d-flex align-items-center gap-2"><strong class="flex-grow-1"><i class="bi ' + ({ cash: 'bi-cash', card: 'bi-credit-card', transfer: 'bi-bank', cheque: 'bi-journal-text', mobile: 'bi-phone' }[m.code] || 'bi-wallet2') + '"></i> ' + esc(m.name) + '</strong>'
        + '<input class="form-control" style="max-width:150px" data-amount inputmode="decimal" placeholder="0,00" value="' + (v ? fmt(v) : '') + '" aria-label="Montant ' + esc(m.name) + '">'
        + '<button class="btn btn-sm btn-outline-dark" type="button" data-rest title="Reste à payer">Solde</button></div>'
        + (m.ref ? '<input class="form-control form-control-sm mt-2' + (v ? '' : ' d-none') + '" data-ref placeholder="Référence (n° chèque / virement / transaction) *" value="' + esc(payState.refs[m.id] || '') + '" maxlength="100">' : '')
        + (quick.length ? '<div class="pos-quick-cash mt-2">' + quick.map(function (q) { return '<button type="button" class="btn btn-sm btn-light border" data-quick="' + q + '">' + fmt(q).replace(',00', '') + '</button>'; }).join('') + '</div>' : '')
        + '</div>';
    }).join('');
    updatePaySummary();
  }

  function paidSum() { return r2(Object.keys(payState.amounts).reduce(function (s, k) { return s + num(payState.amounts[k]); }, 0)); }

  function updatePaySummary() {
    var received = paidSum(), total = payState.total;
    var due = r2(Math.max(0, total - received)), change = r2(Math.max(0, received - total));
    $('payReceived').textContent = money(received);
    $('payDue').textContent = money(due);
    $('payDueRow').classList.toggle('text-danger', due > 0);
    $('payChangeRow').classList.toggle('d-none', change <= 0);
    $('payChange').textContent = money(change);
    var cust = state.customer, err = '';
    var cashIn = CFG.methods.filter(function (m) { return m.cash; }).reduce(function (t, m) { return t + num(payState.amounts[m.id]); }, 0);
    if (change > cashIn + 0.004) { err = 'Le montant reçu dépasse le total : seul un paiement en espèces peut donner lieu à un rendu de monnaie.'; }
    CFG.methods.forEach(function (m) {
      if (!err && m.ref && num(payState.amounts[m.id]) > 0 && !(payState.refs[m.id] || '').trim()) { err = 'Saisissez la référence du paiement « ' + m.name + ' » (n° de chèque, de virement ou de transaction).'; }
    });
    if (due > 0.004) {
      if (!CFG.perms.credit) { err = 'Paiement incomplet : vous n\'êtes pas autorisé à vendre à crédit.'; }
      else if (cust.walk_in) { err = 'Paiement incomplet : sélectionnez un client enregistré pour laisser ' + money(due) + ' à crédit.'; }
      else if (!(cust.credit_limit > 0)) { err = 'Ce client n\'a pas de crédit autorisé.'; }
      else if (due > cust.credit_available + 0.004) { err = 'Limite de crédit dépassée (disponible ' + money(cust.credit_available) + ').'; }
    }
    $('payConfirm').innerHTML = due > 0.004 && !err ? '<i class="bi bi-check2-circle"></i> Valider (' + money(due) + ' à crédit)' : '<i class="bi bi-check2-circle"></i> Valider la vente';
    var box = $('payError'); box.textContent = err; box.classList.toggle('d-none', !err);
    $('payConfirm').disabled = !!err;
  }

  $('payMethods').addEventListener('input', function (e) {
    var row = e.target.closest('[data-m]'); if (!row) { return; }
    var id = row.dataset.m;
    if (e.target.matches('[data-amount]')) {
      payState.amounts[id] = num(e.target.value);
      row.classList.toggle('active', payState.amounts[id] > 0);
      var ref = row.querySelector('[data-ref]'); if (ref) { ref.classList.toggle('d-none', !(payState.amounts[id] > 0)); }
      updatePaySummary();
    }
    if (e.target.matches('[data-ref]')) { payState.refs[id] = e.target.value; updatePaySummary(); }
  });
  $('payMethods').addEventListener('click', function (e) {
    var row = e.target.closest('[data-m]'); if (!row) { return; }
    var id = row.dataset.m, input = row.querySelector('[data-amount]');
    if (e.target.closest('[data-quick]')) { payState.amounts[id] = num(e.target.closest('[data-quick]').dataset.quick); }
    else if (e.target.closest('[data-rest]')) {
      var others = paidSum() - num(payState.amounts[id]);
      payState.amounts[id] = r2(Math.max(0, payState.total - others));
    } else { return; }
    input.value = payState.amounts[id] ? fmt(payState.amounts[id]) : '';
    input.dispatchEvent(new Event('input', { bubbles: true }));
  });

  /* Billets et pavé numérique (écran tactile) */
  var activeAmount = null, freshAmount = true, notesUsed = false;
  $('payMethods').addEventListener('focusin', function (e) {
    if (e.target.matches('[data-amount]')) { activeAmount = e.target; freshAmount = true; }
  });
  function cashInput() {
    var m = CFG.methods.find(function (x) { return x.cash; });
    return m ? $('payMethods').querySelector('[data-m="' + m.id + '"] [data-amount]') : null;
  }
  function setAmount(input, value) {
    input.value = value; input.dispatchEvent(new Event('input', { bubbles: true }));
  }
  $('payNotes').addEventListener('click', function (e) {
    var b = e.target.closest('[data-note]'); if (!b) { return; }
    var input = cashInput(); if (!input) { return; }
    // Premier billet : remplace le montant proposé ; billets suivants : s'additionnent
    var v = (notesUsed ? num(input.value) : 0) + num(b.dataset.note);
    notesUsed = true; activeAmount = input; freshAmount = false;
    setAmount(input, fmt(v));
    b.classList.add('pulse'); setTimeout(function () { b.classList.remove('pulse'); }, 250);
  });
  $('payKeypad').addEventListener('mousedown', function (e) { e.preventDefault(); }); // garde le focus du champ
  $('payKeypad').addEventListener('click', function (e) {
    var b = e.target.closest('[data-key]'); if (!b) { return; }
    var input = activeAmount && document.body.contains(activeAmount) ? activeAmount : cashInput(); if (!input) { return; }
    var k = b.dataset.key, v = freshAmount ? '' : input.value.replace(/[\s  ]/g, '');
    if (k === 'clear') { v = ''; }
    else if (k === 'del') { v = (freshAmount ? input.value.replace(/[\s  ]/g, '') : v).slice(0, -1); }
    else if (k === ',') { if (v.indexOf(',') < 0) { v = (v || '0') + ','; } }
    else if (!/,\d\d$/.test(v)) { v = (v === '0' ? '' : v) + k; }
    freshAmount = false; activeAmount = input; notesUsed = true;
    setAmount(input, v);
  });

  function payload() {
    return {
      customer_id: state.customer.id, draft_id: state.draft_id, notes: state.notes,
      discount_type: num(state.discount_value) > 0 ? state.discount_type : 'none', discount_value: num(state.discount_value),
      items: state.items.map(function (it) {
        return { type: it.type, product_id: it.product_id, pack_id: it.pack_id, description: it.description || it.name, quantity: num(it.quantity),
          width: it.width, height: it.height, unit_price: num(it.unit_price), discount_percent: num(it.discount_percent), tax_rate: num(it.tax_rate),
          unit_id: it.unit_id || null, notes: it.notes || '', save_to_catalog: !!it.save_to_catalog };
      })
    };
  }

  var busy = false, lastSale = null, statTotal = CFG.stats ? CFG.stats.total : 0;
  $('payConfirm').addEventListener('click', function () {
    if (busy) { return; }
    var p = payload();
    p.payments = Object.keys(payState.amounts).filter(function (k) { return num(payState.amounts[k]) > 0; })
      .map(function (k) { return { method_id: +k, amount: num(payState.amounts[k]), reference: payState.refs[k] || '' }; });
    busy = true; $('payConfirm').disabled = true; $('payConfirm').innerHTML = '<span class="spinner-border spinner-border-sm"></span> Enregistrement…';
    HOC.fetchJson(CFG.urls.checkout, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p) })
      .then(function (d) {
        lastSale = d.sale;
        if ($('posStatCount')) { $('posStatCount').textContent = String(+$('posStatCount').textContent + 1); statTotal = r2(statTotal + d.sale.total); $('posStatTotal').textContent = money(statTotal); }
        sendDisplay({ type: 'sale', data: { number: d.sale.number, total: d.sale.total, change: d.sale.change || 0 } });
        try { localStorage.setItem('hoc-pos-last', JSON.stringify({ number: d.sale.number, receipt_url: d.sale.receipt_url })); } catch (e) { /* ignoré */ }
        bs('payModal').hide();
        $('doneNumber').textContent = 'Ticket ' + d.sale.number + ' · ' + money(d.sale.total);
        if (d.sale.production_id) { $('doneNumber').textContent += ' · ordre de production créé'; }
        var st = d.sale.stamps || [];
        $('doneStamps').classList.toggle('d-none', !st.length);
        $('doneStamps').innerHTML = st.length ? '<div class="fw-semibold mb-1"><i class="bi bi-patch-check"></i> ' + (st.length > 1 ? st.length + ' cachets enregistrés' : 'Cachet enregistré') + ' au registre</div>'
          + 'Joignez maintenant les justificatifs du client (RC, carte d\'auto-entrepreneur, CIN…) : '
          + st.map(function (s) { return '<a class="fw-semibold" target="_blank" href="' + esc(s.url) + '">' + esc(s.number) + '</a>'; }).join(', ') : '';
        $('doneChange').classList.toggle('d-none', !(d.sale.change > 0));
        $('doneChange').innerHTML = 'Monnaie à rendre<strong>' + money(d.sale.change) + '</strong>';
        $('doneDue').classList.toggle('d-none', !(d.sale.due > 0));
        $('doneDue').textContent = 'Reste dû par le client : ' + money(d.sale.due) + ' (ajouté à son compte).';
        $('doneA4').href = d.sale.a4_url; $('doneShow').href = d.sale.show_url; $('doneSlip').href = d.sale.slip_url;
        $('doneSlip').classList.toggle('btn-accent', d.sale.due > 0); $('doneSlip').classList.toggle('btn-outline-dark', !(d.sale.due > 0));
        clearCart();
        bs('doneModal').show();
        if (prefs.autoPrint) { printReceipt(CFG.config.receiptWidth); }
        if (CFG.config.drawerAuto && window.HOC.drawer && p.payments.some(function (x) { var m = CFG.methods.find(function (mm) { return mm.id === x.method_id; }); return m && m.cash; })) {
          HOC.drawer.open({ auto: true, log: false, silent: true }); // vente déjà tracée
        }
        loadProducts('', currentCat); // stocks à jour
      })
      .catch(function (err) {
        var box = $('payError'); box.textContent = err.message || 'Erreur lors de l\'enregistrement.'; box.classList.remove('d-none');
        $('payConfirm').disabled = false; updatePaySummary();
      })
      .finally(function () { busy = false; });
  });

  /** Impression du ticket dans une fenêtre dédiée (évite d'imprimer le POS). */
  function printReceipt(w) {
    if (!lastSale) { try { lastSale = JSON.parse(localStorage.getItem('hoc-pos-last') || 'null'); } catch (e) { /* ignoré */ } }
    if (!lastSale) { toast('Aucune vente récente à réimprimer.'); return; }
    var u = lastSale.receipt_url + (lastSale.receipt_url.indexOf('?') >= 0 ? '&' : '?') + 'w=' + w + '&print=1';
    window.open(u, 'hoc_receipt', 'width=420,height=700');
  }
  document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { printReceipt(+b.dataset.print); }); });
  // « Entrée » pour enchaîner la vente suivante, même pendant l'animation d'ouverture
  var doneShown = false, doneClosePending = false;
  function closeDone() { if (doneShown) { bs('doneModal').hide(); } else { doneClosePending = true; } }
  $('doneModal').addEventListener('shown.bs.modal', function () { doneShown = true; if (doneClosePending) { doneClosePending = false; bs('doneModal').hide(); } });
  $('doneModal').addEventListener('hidden.bs.modal', function () { doneShown = false; search.focus(); });
  $('posPay').addEventListener('click', openPay);

  /* ------------------------------------------------------------------
     Ventes en attente
     ------------------------------------------------------------------ */
  $('posSuspend').addEventListener('click', function () {
    if (!state.items.length) { return; }
    var label = prompt('Nom de la vente en attente (ex. client au téléphone, BAT à valider) :', state.customer.walk_in ? '' : state.customer.name);
    if (label === null) { return; }
    var p = payload(); p.label = label;
    HOC.fetchJson(CFG.urls.suspend, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p) })
      .then(function () { clearCart(); toast('Vente mise en attente.'); })
      .catch(function (err) { alert(err.message); });
  });

  $('posDrafts').addEventListener('click', function () {
    $('draftsList').innerHTML = '<div class="p-4 text-center"><span class="spinner-border"></span></div>';
    bs('draftsModal').show();
    HOC.fetchJson(CFG.urls.drafts).then(function (d) {
      if (!d.drafts.length) { $('draftsList').innerHTML = '<div class="hoc-empty"><i class="bi bi-inboxes"></i>Aucune vente en attente.</div>'; return; }
      $('draftsList').innerHTML = '<div class="list-group list-group-flush">' + d.drafts.map(function (x) {
        return '<div class="list-group-item d-flex align-items-center gap-3"><div class="flex-grow-1"><strong>' + esc(x.label || x.customer) + '</strong>'
          + '<div class="small text-body-secondary">' + esc(x.customer) + ' · ' + x.lines + ' ligne(s) · ' + esc(x.date) + ' · ' + esc(x.user || '') + '</div></div>'
          + '<strong>' + money(x.total) + '</strong><button class="btn btn-sm btn-dark" data-resume="' + x.id + '">Reprendre</button>'
          + '<button class="btn btn-sm btn-outline-danger" data-del="' + x.id + '" aria-label="Supprimer"><i class="bi bi-trash"></i></button></div>';
      }).join('') + '</div>';
    });
  });
  $('draftsList').addEventListener('click', function (e) {
    var r = e.target.closest('[data-resume]'), del = e.target.closest('[data-del]');
    if (r) {
      if (state.items.length && !confirm('Le panier actuel sera remplacé. Continuer ?')) { return; }
      resumeDraft(r.dataset.resume);
    }
    if (del && confirm('Supprimer définitivement cette vente en attente ?')) {
      HOC.fetchJson(HOC.withId(CFG.urls.deleteDraft, del.dataset.del), { method: 'POST' }).then(function () { del.closest('.list-group-item').remove(); });
    }
  });
  function resumeDraft(id) {
      HOC.fetchJson(HOC.withId(CFG.urls.resume, id)).then(function (d) {
        var dr = d.draft;
        state.items = dr.items.map(function (it) {
          return Object.assign(it, { key: ++seq, manual_price: Math.abs(it.unit_price - it.catalog_price) > 0.0049, default_discount: it.discount_percent, min_price: 0,
            name: it.type === 'custom' ? it.description : it.name });
        });
        state.discount_type = dr.discount_type === 'none' ? 'percent' : dr.discount_type; state.discount_value = dr.discount_value;
        state.notes = dr.notes || ''; state.draft_id = dr.id;
        $('posDiscountType').value = state.discount_type; $('posDiscountValue').value = state.discount_value || '';
        $('posNotes').value = state.notes;
        HOC.fetchJson(HOC.withId(CFG.urls.customer, dr.customer_id)).then(function (c) { setCustomer(c.customer, false); render(); });
        bs('draftsModal').hide(); render(); toast('Vente reprise : validez-la ou remettez-la en attente.');
      }).catch(function (e) { toast(e.message || 'Impossible de reprendre la vente.'); });
  }

  function toast(msg) {
    var t = document.createElement('div'); t.className = 'pos-toast'; t.textContent = msg; document.body.appendChild(t);
    setTimeout(function () { t.classList.add('show'); }, 10);
    setTimeout(function () { t.classList.remove('show'); setTimeout(function () { t.remove(); }, 300); }, 2500);
  }

  /* ------------------------------------------------------------------
     Options de la caisse
     ------------------------------------------------------------------ */
  function applyPrefs() {
    grid.classList.toggle('list', prefs.view === 'list');
    $('optViewLabel').textContent = prefs.view === 'list' ? 'Affichage grille' : 'Affichage liste';
    $('optSoundLabel').textContent = prefs.sound ? 'Son activé' : 'Son coupé';
    $('optSoundIcon').className = 'bi ' + (prefs.sound ? 'bi-volume-up' : 'bi-volume-mute');
    $('optPrintLabel').textContent = prefs.autoPrint ? 'Impression auto : oui' : 'Impression auto : non';
  }
  $('posMore').addEventListener('click', function () { bs('optionsModal').show(); });
  $('optionsModal').addEventListener('click', function (e) {
    var b = e.target.closest('[data-opt]'); if (!b) { return; }
    var o = b.dataset.opt;
    var close = function () { bs('optionsModal').hide(); };
    if (o === 'recent') { close(); openRecent(); }
    if (o === 'reprint') { close(); printReceipt(CFG.config.receiptWidth); }
    if (o === 'deposit' || o === 'withdrawal') { close(); openMove(o); }
    if (o === 'report') { close(); openReport(); }
    if (o === 'display') { close(); openDisplay(); }
    if (o === 'pricecheck') { close(); openPriceCheck(); }
    if (o === 'quote') { close(); cartToQuote(); }
    if (o === 'discount') { close(); lineDiscountAll(); }
    if (o === 'view') { prefs.view = prefs.view === 'list' ? 'grid' : 'list'; savePrefs(); applyPrefs(); }
    if (o === 'sound') { prefs.sound = !prefs.sound; savePrefs(); applyPrefs(); beep(); }
    if (o === 'autoprint') { prefs.autoPrint = !prefs.autoPrint; savePrefs(); applyPrefs(); toast(prefs.autoPrint ? 'Le ticket sera imprimé après chaque vente.' : 'Impression automatique désactivée.'); }
    if (o === 'fullscreen') {
      close();
      if (document.fullscreenElement) { document.exitFullscreen(); } else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen().catch(function () { toast('Plein écran indisponible : utilisez F11.'); }); }
    }
    if (o === 'shortcuts') { close(); bs('keysModal').show(); }
  });

  /* Écran client */
  function openDisplay() {
    var w = window.open(CFG.urls.display, 'hoc_display', 'width=1280,height=800');
    if (!w) { toast('Fenêtre bloquée : autorisez les fenêtres pop-up pour ce site.'); return; }
    toast('Écran client ouvert : déplacez la fenêtre sur le second écran puis appuyez sur F11.');
    setTimeout(function () { if (lastCartMsg) { sendDisplay(lastCartMsg); } }, 1200);
  }

  /* Consulter un prix (sans ajouter au panier) */
  var priceTimer = null, priceSeq = 0;
  function openPriceCheck() {
    $('priceSearch').value = ''; bs('priceModal').show();
    setTimeout(function () { $('priceSearch').focus(); }, 350);
  }
  function priceLookup(q) {
    var my = ++priceSeq;
    if (!q) { $('priceResult').innerHTML = '<div class="text-body-secondary small">Le prix affiché tient compte du client sélectionné (tarif, remise).</div>'; return; }
    $('priceResult').innerHTML = '<div class="text-center p-3"><span class="spinner-border spinner-border-sm"></span></div>';
    var url = CFG.urls.products + (CFG.urls.products.indexOf('?') >= 0 ? '&' : '?') + new URLSearchParams({ q: q, category: '', customer_id: state.customer.id });
    HOC.fetchJson(url).then(function (d) {
      if (my !== priceSeq) { return; }
      var items = d.exact ? [d.exact] : d.items.slice(0, 8);
      if (!items.length) { $('priceResult').innerHTML = '<div class="hoc-empty"><i class="bi bi-search"></i>Aucun article pour « ' + esc(q) + ' ».</div>'; beep(false); return; }
      $('priceResult').innerHTML = items.map(function (it, i) {
        var ttc = it.price * (1 + it.tax_rate / 100), disc = num(it.discount);
        return '<div class="pos-price-card' + (i === 0 && items.length === 1 ? ' single' : '') + '">'
          + '<div class="pos-price-img">' + (it.image ? '<img src="' + esc(it.image) + '" alt="">' : '<span class="pos-mono">' + esc(monogram(it.name)) + '</span>') + '</div>'
          + '<div class="flex-grow-1 min-w-0"><div class="fw-semibold">' + esc(it.name) + '</div>'
          + '<div class="small text-body-secondary">' + esc(it.code || '') + (it.track_stock ? ' · <span class="' + (it.stock > 0 ? 'text-success' : 'text-danger') + '">Stock ' + fmt(it.stock).replace(',00', '') + ' ' + esc(it.unit) + '</span>' : ' · stock non suivi')
          + (it.source === 'customer' ? ' · <span class="badge text-bg-warning">Prix client</span>' : (it.source === 'price_list' ? ' · <span class="badge text-bg-info">Tarif</span>' : '')) + '</div></div>'
          + '<div class="text-end"><div class="pos-price-value">' + money(disc ? ttc * (1 - disc / 100) : ttc) + '</div><div class="small text-body-secondary">TTC / ' + esc(it.unit) + (disc ? ' · remise ' + String(disc).replace('.', ',') + ' %' : '') + '<br>' + money(it.price) + ' HT</div>'
          + '<button class="btn btn-sm btn-outline-dark mt-1" type="button" data-padd="' + i + '"><i class="bi bi-cart-plus"></i> Ajouter</button></div></div>';
      }).join('');
      $('priceResult').dataset.items = JSON.stringify(items);
    }).catch(function () { $('priceResult').innerHTML = '<div class="alert alert-warning">Recherche impossible.</div>'; });
  }
  $('priceSearch').addEventListener('input', function () { var v = this.value.trim(); clearTimeout(priceTimer); priceTimer = setTimeout(function () { priceLookup(v); }, 220); });
  $('priceSearch').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(priceTimer); priceLookup(this.value.trim()); this.select(); } });
  $('priceResult').addEventListener('click', function (e) {
    var b = e.target.closest('[data-padd]'); if (!b) { return; }
    var items = JSON.parse($('priceResult').dataset.items || '[]');
    bs('priceModal').hide(); addItem(items[+b.dataset.padd], 1);
  });

  /* Tri et filtre du catalogue */
  function markSort() {
    document.querySelectorAll('#posSortMenu [data-sort]').forEach(function (b) { b.classList.toggle('active', b.dataset.sort === (prefs.sort || '')); });
    $('posInStock').checked = !!prefs.inStock;
    $('posSortDot').classList.toggle('d-none', !prefs.sort && !prefs.inStock);
  }
  $('posSortMenu').addEventListener('click', function (e) {
    var b = e.target.closest('[data-sort]'); if (!b) { return; }
    prefs.sort = b.dataset.sort; savePrefs(); markSort();
    var q = parseSearch().q;
    if (!prefs.sort) { loadProducts(q, q ? '' : currentCat); return; } // ordre d'origine (pertinence / ventes)
    lastItems = arrange(lastItems); renderGrid(lastItems, q);
  });
  $('posInStock').addEventListener('change', function () {
    prefs.inStock = this.checked; savePrefs(); markSort();
    var q = parseSearch().q; loadProducts(q, q ? '' : currentCat);
  });
  markSort();

  /* Dernières ventes */
  var recentTimer = null;
  function openRecent() { $('recentSearch').value = ''; bs('recentModal').show(); loadRecent(''); setTimeout(function () { $('recentSearch').focus(); }, 350); }
  function loadRecent(q) {
    $('recentList').innerHTML = '<div class="p-4 text-center"><span class="spinner-border"></span></div>';
    HOC.fetchJson(CFG.urls.recent + (CFG.urls.recent.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(q)).then(function (d) {
      var title = d.scope === 'session' ? 'Ventes de la session en cours' : (d.scope === 'today' ? 'Ventes du jour' : 'Résultats de recherche');
      if (!d.sales.length) { $('recentList').innerHTML = '<div class="hoc-empty"><i class="bi bi-receipt"></i>Aucune vente.</div>'; return; }
      var total = d.sales.filter(function (x) { return x.status !== 'cancelled'; }).reduce(function (t, x) { return t + x.total; }, 0);
      $('recentList').innerHTML = '<div class="px-3 py-2 small text-body-secondary border-bottom d-flex justify-content-between"><span>' + title + ' · ' + d.sales.length + ' vente(s)</span><strong>' + money(total) + '</strong></div>'
        + '<div class="list-group list-group-flush">' + d.sales.map(function (x) {
          var cls = x.status === 'cancelled' ? 'text-bg-secondary' : (x.status === 'completed' ? (x.due > 0 ? 'text-bg-warning' : 'text-bg-success') : 'text-bg-info');
          return '<div class="list-group-item d-flex flex-wrap align-items-center gap-2"><div class="flex-grow-1"><strong>' + esc(x.number) + '</strong> <span class="badge ' + cls + '">' + esc(x.due > 0 && x.status === 'completed' ? 'Reste ' + money(x.due) : x.status_label) + '</span>'
            + '<div class="small text-body-secondary">' + esc(d.scope === 'search' ? x.date : x.time) + ' · ' + esc(x.customer) + ' · ' + x.lines + ' ligne(s)</div></div>'
            + '<strong class="me-1">' + money(x.total) + '</strong>'
            + '<div class="btn-group btn-group-sm"><button class="btn btn-outline-dark" data-rprint="' + esc(x.receipt_url) + '" title="Réimprimer le ticket"><i class="bi bi-printer"></i></button>'
            + '<a class="btn btn-outline-dark" target="_blank" href="' + esc(x.a4_url) + '" title="Bon A4"><i class="bi bi-file-earmark-text"></i></a>'
            + '<a class="btn btn-outline-dark" href="' + esc(x.show_url) + '" title="Détail"><i class="bi bi-eye"></i></a>'
            + (x.return_url ? '<a class="btn btn-outline-danger" href="' + esc(x.return_url) + '" title="Retour / remboursement"><i class="bi bi-arrow-return-left"></i></a>' : '')
            + '</div></div>';
        }).join('') + '</div>';
    }).catch(function (e) { $('recentList').innerHTML = '<div class="alert alert-danger m-3">' + esc(e.message || 'Erreur') + '</div>'; });
  }
  $('recentSearch').addEventListener('input', function () { var v = this.value.trim(); clearTimeout(recentTimer); recentTimer = setTimeout(function () { loadRecent(v); }, 250); });
  $('recentList').addEventListener('click', function (e) {
    var b = e.target.closest('[data-rprint]'); if (!b) { return; }
    var u = b.dataset.rprint; window.open(u + (u.indexOf('?') >= 0 ? '&' : '?') + 'w=' + CFG.config.receiptWidth + '&print=1', 'hoc_receipt', 'width=420,height=700');
  });

  /* Rapport X */
  function openReport() {
    $('reportBody').innerHTML = '<div class="p-4 text-center"><span class="spinner-border"></span></div>';
    $('reportClose').classList.add('d-none');
    bs('reportModal').show();
    HOC.fetchJson(CFG.urls.report).then(function (d) {
      var r = d.report;
      $('reportBody').innerHTML = '<div class="small text-body-secondary mb-2">Session ' + esc(r.number) + ' · ouverte le ' + esc(r.opened_at) + (r.opened_by ? ' par ' + esc(r.opened_by) : '') + '<br>Édité le ' + esc(new Date().toLocaleString('fr-FR')) + '</div>'
        + '<table class="table table-sm pos-report-table"><tbody>'
        + '<tr><td>Ventes</td><td>' + r.sales.count + ' · <strong>' + money(r.sales.total) + '</strong></td></tr>'
        + (r.sales.credit > 0 ? '<tr><td>Dont à crédit</td><td>' + money(r.sales.credit) + '</td></tr>' : '')
        + (r.sales.cancelled ? '<tr><td>Ventes annulées</td><td>' + r.sales.cancelled + '</td></tr>' : '')
        + '<tr><td>Fond de caisse</td><td>' + money(r.opening) + '</td></tr>'
        + '</tbody></table><div class="fw-semibold small text-uppercase text-body-secondary">Par mode de paiement</div><table class="table table-sm pos-report-table"><tbody>'
        + (r.by_method.length ? r.by_method.map(function (m) { return '<tr><td>' + esc(m.method) + ' <small class="text-body-secondary">(' + m.count + ')</small>' + (m.out > 0 ? '<br><small class="text-body-secondary">Entrées ' + money(m.in) + ' · sorties ' + money(m.out) + '</small>' : '') + '</td><td><strong>' + money(m.net) + '</strong></td></tr>'; }).join('') : '<tr><td colspan="2" class="text-body-secondary">Aucun mouvement.</td></tr>')
        + '</tbody></table>'
        + '<div class="pos-pay-total"><span>Espèces attendues en caisse</span><strong>' + money(r.expected) + '</strong></div>'
        + (r.top.length ? '<div class="fw-semibold small text-uppercase text-body-secondary mt-3">Meilleures ventes</div><table class="table table-sm pos-report-table mb-0"><tbody>' + r.top.map(function (t) { return '<tr><td>' + esc(t.name) + ' <small class="text-body-secondary">× ' + String(t.qty).replace('.', ',') + '</small></td><td>' + money(t.total) + '</td></tr>'; }).join('') + '</tbody></table>' : '');
      if (r.close_url) { $('reportClose').href = r.close_url; $('reportClose').classList.remove('d-none'); }
    }).catch(function (e) { $('reportBody').innerHTML = '<div class="alert alert-warning mb-0">' + esc(e.message || 'Rapport indisponible.') + '</div>'; });
  }
  $('reportPrint').addEventListener('click', function () {
    var w = window.open('', 'hoc_report', 'width=420,height=700'); if (!w) { return; }
    w.document.write('<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Rapport X</title><style>body{font:13px/1.4 monospace;margin:10px;max-width:' + (CFG.config.receiptWidth === 58 ? 200 : 290) + 'px}table{width:100%;border-collapse:collapse}td{padding:2px 0;border-bottom:1px dashed #999}td:last-child{text-align:right}.pos-pay-total{display:flex;justify-content:space-between;font-weight:bold;margin-top:8px;border-top:2px solid #000;padding-top:4px}small{color:#555}</style></head><body><h3 style="margin:0 0 6px">RAPPORT X</h3>'
      + $('reportBody').innerHTML + '<script>window.onload=function(){window.print();}<\/script></body></html>');
    w.document.close();
  });

  /* Entrée / sortie d'espèces */
  function openMove(type) {
    $('mvType').value = type; $('moveTitle').textContent = type === 'deposit' ? 'Entrée d\'espèces' : 'Sortie d\'espèces';
    $('mvAmount').value = ''; $('mvDesc').value = ''; $('mvError').classList.add('d-none');
    bs('moveModal').show(); setTimeout(function () { $('mvAmount').focus(); }, 350);
  }
  $('moveForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = $('mvSubmit'); btn.disabled = true;
    HOC.fetchJson(CFG.urls.cashMove, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ type: $('mvType').value, amount: num($('mvAmount').value), description: $('mvDesc').value.trim() }) })
      .then(function (d) { bs('moveModal').hide(); toast(d.message + ' Espèces attendues : ' + money(d.expected)); })
      .catch(function (err) { $('mvError').textContent = err.message || 'Erreur.'; $('mvError').classList.remove('d-none'); })
      .finally(function () { btn.disabled = false; });
  });

  /* Panier → devis */
  function cartToQuote() {
    if (!state.items.length) { toast('Le panier est vide.'); return; }
    if (state.customer.walk_in) { toast('Choisissez d\'abord un client enregistré pour établir un devis.'); var ci = custBox.querySelector('[data-lookup-input]'); ci.focus(); return; }
    if (!confirm('Créer un devis pour ' + state.customer.name + ' avec le contenu du panier ?')) { return; }
    HOC.fetchJson(CFG.urls.quote, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload()) })
      .then(function (d) {
        clearCart(); toast('Devis ' + d.number + ' créé.');
        setTimeout(function () { window.location.href = d.url; }, 700);
      })
      .catch(function (err) { alert(err.message || 'Impossible de créer le devis.'); });
  }

  /* Remise sur chaque ligne */
  function lineDiscountAll() {
    if (!state.items.length) { toast('Le panier est vide.'); return; }
    if (!CFG.perms.discount) { toast('Vous n\'avez pas le droit d\'accorder des remises.'); return; }
    var v = prompt('Remise (%) à appliquer à chaque ligne du panier :', '10'); if (v === null) { return; }
    v = Math.max(0, Math.min(100, num(v)));
    if (v > CFG.config.maxDiscount && !CFG.perms.override) { alert('Remise maximale autorisée : ' + CFG.config.maxDiscount + ' %'); return; }
    state.items.forEach(function (it) { it.discount_percent = v; }); render(); toast('Remise de ' + String(v).replace('.', ',') + ' % appliquée à ' + state.items.length + ' ligne(s).');
  }

  /* ------------------------------------------------------------------
     Raccourcis clavier
     ------------------------------------------------------------------ */
  document.addEventListener('keydown', function (e) {
    if (e.key === 'F2') { e.preventDefault(); search.focus(); search.select(); }
    if (e.key === 'F9') { e.preventDefault(); if (!document.querySelector('.modal.show')) { openPay(); } }
    var free = !document.querySelector('.modal.show');
    if (e.key === 'F3') { e.preventDefault(); if (free) { openCustom(); } }
    if (e.key === 'F4') { e.preventDefault(); if (free) { var ci = custBox.querySelector('[data-lookup-input]'); ci.focus(); ci.select(); } }
    if (e.key === 'F6') { e.preventDefault(); if (free) { $('posSuspend').click(); } }
    if (e.key === 'F7') { e.preventDefault(); if (free) { $('posDrafts').click(); } }
    if (e.key === 'F8') { e.preventDefault(); if (free) { bs('optionsModal').show(); } }
    if (e.key === 'F12' && CFG.perms.drawer && window.HOC.drawer) { e.preventDefault(); HOC.drawer.open({ reason: 'Ouverture manuelle (POS, F12)' }); }
    if (e.key === 'F1') { e.preventDefault(); if (free) { openPriceCheck(); } }
    if (e.key === 'Escape' && document.body.classList.contains('pos-cart-open') && free) { cartSheet(false); }
    if (e.key === 'F10') { e.preventDefault(); if (free) { openRecent(); } }
    if ((e.ctrlKey || e.metaKey) && (e.key === 'p' || e.key === 'P') && free) { e.preventDefault(); printReceipt(CFG.config.receiptWidth); }
    if (e.key === 'Enter' && $('doneModal').classList.contains('show')) { e.preventDefault(); closeDone(); }
  });

  /* ------------------------------------------------------------------
     Démarrage
     ------------------------------------------------------------------ */
  restore();
  $('posDiscountType').value = state.discount_type || 'percent';
  $('posDiscountValue').value = state.discount_value || '';
  if (state.notes) { $('posNotes').value = state.notes; $('posNotes').classList.remove('d-none'); }
  if (state.customer && !state.customer.walk_in) {
    HOC.fetchJson(HOC.withId(CFG.urls.customer, state.customer.id))
      .then(function (d) { setCustomer(d.customer, false); repriceCart(); })
      .catch(function () { setCustomer({ id: CFG.walkIn.id, name: CFG.walkIn.name, walk_in: true }, true); });
  } else {
    state.customer = { id: CFG.walkIn.id, name: CFG.walkIn.name, walk_in: true }; renderCustomer();
  }
  render();
  applyPrefs(); markQuickDisc();
  loadProducts('', currentCat);
  if (!document.getElementById('posClosed')) { search.focus(); }
  // Ouverture directe d'une vente en attente (ex. devis converti en vente au comptoir)
  var resumeId = new URLSearchParams(window.location.search).get('resume');
  if (resumeId && /^\d+$/.test(resumeId)) {
    resumeDraft(resumeId);
    if (window.history.replaceState) {
      var u = new URL(window.location.href); u.searchParams.delete('resume'); window.history.replaceState(null, '', u.toString());
    }
  }
})();
