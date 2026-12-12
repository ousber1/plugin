/* =====================================================================
   HO CREATIVE — Calculateur matière : imbrication réelle (HocNesting) sans fichiers.
   ===================================================================== */
(function () {
  'use strict';
  var boot = document.getElementById('calcBoot');
  if (!boot || !window.HocNesting) { return; }
  var B = JSON.parse(boot.textContent);
  var $ = function (id) { return document.getElementById(id); };
  var nf = function (v, d) { return Number(v || 0).toLocaleString('fr-FR', { minimumFractionDigits: d, maximumFractionDigits: d }); };
  var money = function (v) { return nf(v, 2) + ' ' + B.currency; };
  var num = function (id) { var v = parseFloat(String($(id).value).replace(',', '.')); return isFinite(v) && v >= 0 ? v : 0; };
  var body = $('cBody'), timer = null, last = null;

  function type() { return document.querySelector('input[name=type]:checked').value; }
  function fillMaterials() {
    var t = type(), sel = $('cMat');
    sel.innerHTML = B.materials.filter(function (m) { return m.type === t; }).map(function (m) {
      return '<option value="' + m.id + '">' + m.name.replace(/[<>&]/g, '') + ' — ' + nf(m.roll_width_cm, 0) + ' cm</option>';
    }).join('');
    applyMaterial();
    document.querySelectorAll('.cut-only').forEach(function (el) { el.classList.toggle('d-none', t !== 'sticker'); });
  }
  function applyMaterial() {
    var t = type(), m = B.materials.filter(function (x) { return String(x.id) === $('cMat').value; })[0];
    $('cWidth').value = m ? Number(m.roll_width_cm) : (t === 'dtf' ? 30 : 100);
    $('cWidth').readOnly = t === 'dtf';
    $('cSpacing').value = t === 'dtf' ? 0.3 : 0.5;
    $('cMargin').value = t === 'dtf' ? 0.5 : 1;
    $('cCost').value = m ? Number(m.cost_per_m) : 0;
    $('cInk').value = m ? Number(m.ink_cost_per_m2) : 0;
    $('cPrint').value = m ? Number(m.print_cost_per_m) : 0;
    $('cSale').value = m ? Number(m.sale_price_per_m) : 0;
    schedule();
  }
  function addRow(n, w, h, q) {
    var tr = document.createElement('tr');
    tr.innerHTML = '<td><input class="form-control form-control-sm" data-k="name" maxlength="190" aria-label="Nom"></td>'
      + '<td><input class="form-control form-control-sm" data-k="w" type="number" step="0.1" min="0.1" aria-label="Largeur"></td>'
      + '<td><input class="form-control form-control-sm" data-k="h" type="number" step="0.1" min="0.1" aria-label="Hauteur"></td>'
      + '<td><input class="form-control form-control-sm" data-k="qty" type="number" step="1" min="1" max="5000" aria-label="Quantité"></td>'
      + '<td><button type="button" class="btn btn-sm btn-link text-danger" data-del title="Supprimer la ligne"><i class="bi bi-x-lg"></i></button></td>';
    tr.querySelector('[data-k=name]').value = n || ('Visuel ' + (body.children.length + 1));
    tr.querySelector('[data-k=w]').value = w || '';
    tr.querySelector('[data-k=h]').value = h || '';
    tr.querySelector('[data-k=qty]').value = q || 1;
    body.appendChild(tr);
  }
  function rows() {
    return Array.prototype.map.call(body.children, function (tr) {
      var g = function (k) { return tr.querySelector('[data-k=' + k + ']').value; };
      return { name: g('name').trim(), w: parseFloat(g('w')) || 0, h: parseFloat(g('h')) || 0, qty: Math.min(5000, parseInt(g('qty'), 10) || 0) };
    }).filter(function (r) { return r.w > 0 && r.h > 0 && r.qty > 0; });
  }
  function schedule() { clearTimeout(timer); timer = setTimeout(run, 250); }

  function run() {
    var list = rows(), t = type(), W = num('cWidth'), mg = num('cMargin'), pad = t === 'sticker' ? num('cBleed') : 0;
    var warn = $('cWarn');
    warn.classList.add('d-none');
    if (!list.length || W - 2 * mg <= 0) { last = null; show(null); return; }
    var items = list.map(function (r, i) { return { id: i, w: r.w + 2 * pad, h: r.h + 2 * pad, qty: r.qty, rotate: true }; });
    var strategy = $('cStrategy').value;
    var res = HocNesting.pack(items, { width: W - 2 * mg, spacing: num('cSpacing'), marginLeft: mg, marginTop: 1, rotate: $('cRotate').checked,
      strategy: strategy, timeBudgetMs: strategy === 'max' ? 2500 : 1000 });
    var bottom = 0, printed = 0;
    res.placements.forEach(function (p) {
      bottom = Math.max(bottom, p.y + p.h);
      var r = list[p.id]; printed += (r.w + 2 * pad) * (r.h + 2 * pad);
    });
    var L = res.placements.length ? bottom + 1 : 0, m = L / 100, mat = W * L / 10000, pr = printed / 10000;
    var cost = res.placements.length ? m * num('cCost') + pr * num('cInk') + m * num('cPrint') + num('cExtra') : 0;
    var price = m * num('cSale');
    last = { res: res, W: W, L: L, mg: mg, list: list };
    show({ L: L, mat: mat, pr: pr, cost: cost, price: price, placed: res.placements.length, total: list.reduce(function (a, r) { return a + r.qty; }, 0), runs: res.runs, ms: res.ms });
    if (res.unplaced.length) {
      warn.textContent = res.unplaced.length + ' exemplaire(s) impossible(s) à placer : visuel plus large que la largeur utile du rouleau.';
      warn.classList.remove('d-none');
    }
  }
  function show(s) {
    var set = function (id, v) { $(id).textContent = v; };
    if (!s) { ['rLength', 'rArea', 'rUtil', 'rWaste', 'rCost', 'rPer', 'rPrice', 'rMargin'].forEach(function (id) { set(id, '—'); }); set('cInfo', ''); draw(); return; }
    set('rLength', nf(s.L / 100, 2) + ' m');
    set('rArea', nf(s.mat, 2) + ' m²');
    set('rUtil', nf(s.mat ? s.pr / s.mat * 100 : 0, 1) + ' %');
    set('rWaste', nf(Math.max(0, s.mat - s.pr), 2) + ' m²');
    set('rCost', money(s.cost));
    set('rPer', money(s.placed ? s.cost / s.placed : 0));
    set('rPrice', money(s.price));
    set('rMargin', money(s.price - s.cost) + (s.price > 0 ? ' (' + nf((s.price - s.cost) / s.price * 100, 1) + ' %)' : ''));
    set('cInfo', s.placed + ' / ' + s.total + ' exemplaires · ' + s.runs + ' essais en ' + s.ms + ' ms');
    draw();
  }
  var COLORS = ['#ff3d00', '#2563eb', '#16a34a', '#9333ea', '#d97706', '#0891b2', '#db2777', '#4b5563'];
  function draw() {
    var cv = $('cCanvas'), dpr = window.devicePixelRatio || 1, w = cv.clientWidth;
    // Hauteur adaptée aux proportions du rouleau (pas de grande zone vide sous un rouleau long).
    var h = last ? Math.max(70, Math.min(320, Math.round((w - 10) / Math.max(last.L, 1) * last.W + 10))) : 70;
    cv.style.height = h + 'px';
    cv.width = w * dpr; cv.height = h * dpr;
    var cx = cv.getContext('2d');
    cx.setTransform(dpr, 0, 0, dpr, 0, 0);
    cx.clearRect(0, 0, w, h);
    if (!last) { return; }
    // Rouleau horizontal : la longueur suit l'axe X pour tenir dans la largeur de la carte.
    var s = Math.min((w - 10) / Math.max(last.L, 1), (h - 10) / last.W), ox = 5, oy = 5;
    cx.fillStyle = '#fff'; cx.strokeStyle = '#a1a1aa';
    cx.fillRect(ox, oy, last.L * s, last.W * s); cx.strokeRect(ox + .5, oy + .5, last.L * s, last.W * s);
    last.res.placements.forEach(function (p) {
      cx.fillStyle = COLORS[p.id % COLORS.length] + 'cc';
      cx.fillRect(ox + p.y * s, oy + p.x * s, p.h * s, p.w * s);
    });
  }

  document.querySelectorAll('input[name=type]').forEach(function (r) { r.addEventListener('change', fillMaterials); });
  $('cMat').addEventListener('change', applyMaterial);
  $('cAdd').addEventListener('click', function () { addRow(); body.lastElementChild.querySelector('[data-k=w]').focus(); });
  body.addEventListener('click', function (e) { if (e.target.closest('[data-del]')) { e.target.closest('tr').remove(); schedule(); } });
  document.getElementById('calcForm').addEventListener('input', schedule);
  document.getElementById('calcForm').addEventListener('change', schedule);
  window.addEventListener('resize', draw);
  document.getElementById('calcForm').addEventListener('submit', function (e) {
    var list = rows();
    if (!list.length) { e.preventDefault(); alert('Ajoutez au moins un visuel avec largeur, hauteur et quantité.'); return; }
    $('calcRows').value = JSON.stringify(list);
    $('calcName').value = (type() === 'dtf' ? 'Devis DTF ' : 'Devis stickers ') + new Date().toLocaleDateString('fr-FR');
  });

  addRow('Logo poitrine', 9, 9, 20);
  addRow('Dos', 28, 35, 10);
  fillMaterials();
  window.HOCCalc = { run: run, last: function () { return last; } };
})();
