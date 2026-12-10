<?php
/**
 * Écran client (second écran tourné vers le client).
 * Page autonome : reçoit le panier du POS ouvert dans le même navigateur (BroadcastChannel « hoc-pos-display »).
 * Aucune donnée n'est envoyée au serveur.
 */
$name = (string) setting('business_name', 'HO CREATIVE');
$logo = (string) setting('business_logo', '');
$tagline = (string) setting('business_activity', '');
$currency = (string) setting('currency_symbol', 'DH');
?>
<!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Écran client — <?= e($name) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
  :root { --accent: <?= e(preg_match('/^#[0-9a-f]{6}$/i', (string) setting('accent_color', '')) ? (string) setting('accent_color') : '#ff3d00') ?>; --bg: #0b0b0c; --panel: #141416; --line: #26262a; --muted: #a1a1aa; }
  * { box-sizing: border-box; }
  html, body { height: 100%; margin: 0; }
  body { background: radial-gradient(1200px 600px at 85% -10%, color-mix(in srgb, var(--accent) 28%, transparent), transparent 60%), var(--bg);
    color: #fafafa; font-family: Inter, system-ui, sans-serif; display: flex; flex-direction: column; overflow: hidden; }
  header { display: flex; align-items: center; gap: 1rem; padding: 1.2rem 2rem; }
  .logo { width: 52px; height: 52px; border-radius: 14px; background: var(--accent); display: grid; place-items: center; font-weight: 800; font-size: 1.3rem; overflow: hidden; }
  .logo img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
  .brand { font-weight: 800; font-size: 1.4rem; letter-spacing: -.01em; }
  .tag { color: var(--muted); font-size: .9rem; }
  .clock { margin-left: auto; font-variant-numeric: tabular-nums; color: var(--muted); font-size: 1.1rem; }
  main { flex: 1; min-height: 0; display: grid; grid-template-columns: minmax(0, 1fr) minmax(320px, 38%); gap: 1.5rem; padding: 0 2rem 2rem; }
  .lines { background: var(--panel); border: 1px solid var(--line); border-radius: 22px; padding: 1rem 1.4rem; overflow-y: auto; }
  .line { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .2rem 1rem; padding: .9rem 0; border-bottom: 1px dashed var(--line); animation: in .35s ease; }
  .line:last-child { border-bottom: 0; }
  .line .n { font-weight: 600; font-size: 1.15rem; }
  .line .d { color: var(--muted); font-size: .95rem; }
  .line .t { font-weight: 700; font-size: 1.15rem; text-align: right; grid-row: span 2; align-self: center; font-variant-numeric: tabular-nums; }
  @keyframes in { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
  .summary { display: flex; flex-direction: column; gap: 1rem; }
  .card { background: var(--panel); border: 1px solid var(--line); border-radius: 22px; padding: 1.4rem; }
  .row { display: flex; justify-content: space-between; color: var(--muted); font-size: 1.05rem; padding: .25rem 0; font-variant-numeric: tabular-nums; }
  .total { background: var(--accent); color: #fff; border-radius: 22px; padding: 1.6rem 1.4rem; }
  .total small { display: block; font-size: 1rem; opacity: .85; text-transform: uppercase; letter-spacing: .08em; }
  .total strong { display: block; font-size: clamp(2.4rem, 6vw, 4.6rem); line-height: 1.05; font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
  .cust { color: var(--muted); font-size: .95rem; }
  .idle, .thanks { position: fixed; inset: 0; display: grid; place-items: center; text-align: center; padding: 2rem; transition: opacity .4s; }
  .idle h1, .thanks h1 { font-size: clamp(2rem, 5vw, 3.6rem); margin: 0 0 .4rem; font-weight: 800; letter-spacing: -.02em; }
  .idle p, .thanks p { color: var(--muted); font-size: 1.2rem; margin: 0; }
  .idle .big-logo { width: 120px; height: 120px; border-radius: 30px; margin: 0 auto 1.5rem; font-size: 3rem; }
  .thanks .ok { font-size: 5rem; color: #22c55e; }
  .thanks .change { margin-top: 1.2rem; display: inline-block; background: rgba(34,197,94,.14); border: 1px solid rgba(34,197,94,.35); border-radius: 18px; padding: 1rem 1.6rem; }
  .thanks .change strong { display: block; font-size: 2.6rem; color: #4ade80; font-variant-numeric: tabular-nums; }
  .hidden { opacity: 0; pointer-events: none; }
  .hint { position: fixed; bottom: .8rem; left: 50%; transform: translateX(-50%); color: #52525b; font-size: .8rem; }
  @media (max-width: 800px) { main { grid-template-columns: 1fr; padding: 0 1rem 1rem; } header { padding: 1rem; } }
</style>
</head>
<body>
<header>
  <div class="logo"><?php if ($logo !== ''): ?><img src="<?= e(asset($logo)) ?>" alt=""><?php else: ?>HO<?php endif; ?></div>
  <div><div class="brand"><?= e($name) ?></div><?php if ($tagline !== ''): ?><div class="tag"><?= e($tagline) ?></div><?php endif; ?></div>
  <div class="clock" id="clock"></div>
</header>
<main id="cart" class="hidden">
  <section class="lines" id="lines" aria-live="polite"></section>
  <aside class="summary">
    <div class="card">
      <div class="cust" id="cust"></div>
      <div class="row"><span>Articles</span><span id="count">0</span></div>
      <div class="row"><span>Sous-total HT</span><span id="sub">0,00</span></div>
      <div class="row" id="discRow"><span>Remise</span><span id="disc">0,00</span></div>
      <div class="row"><span>TVA</span><span id="tax">0,00</span></div>
    </div>
    <div class="total"><small>Total à payer</small><strong id="total">0,00</strong></div>
  </aside>
</main>
<div class="idle" id="idle">
  <div>
    <div class="logo big-logo"><?php if ($logo !== ''): ?><img src="<?= e(asset($logo)) ?>" alt=""><?php else: ?>HO<?php endif; ?></div>
    <h1>Bienvenue chez <?= e($name) ?></h1>
    <p><?= e($tagline !== '' ? $tagline : 'Votre commande s\'affichera ici.') ?></p>
  </div>
</div>
<div class="thanks hidden" id="thanks">
  <div>
    <div class="ok"><i class="bi bi-check-circle-fill"></i></div>
    <h1>Merci pour votre confiance !</h1>
    <p id="thanksTotal"></p>
    <div class="change" id="thanksChange"></div>
  </div>
</div>
<div class="hint" id="hint">Écran client — reste synchronisé avec le point de vente ouvert dans ce navigateur. Appuyez sur F11 pour le plein écran.</div>
<script>
(function () {
  'use strict';
  var CUR = <?= json_encode($currency, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
  var $ = function (id) { return document.getElementById(id); };
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
  var fmt = function (n) { var s = (Math.round((+n || 0) * 100) / 100).toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + s[1]; };
  var money = function (n) { return fmt(n) + ' ' + CUR; };
  function tick() { $('clock').textContent = new Date().toLocaleString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }); }
  tick(); setInterval(tick, 15000);

  var thanksTimer = null;
  function show(which) {
    $('idle').classList.toggle('hidden', which !== 'idle');
    $('cart').classList.toggle('hidden', which !== 'cart');
    $('thanks').classList.toggle('hidden', which !== 'thanks');
    $('hint').style.display = which === 'idle' ? '' : 'none';
  }
  function renderCart(d) {
    if (!d.lines || !d.lines.length) { show('idle'); return; }
    $('lines').innerHTML = d.lines.map(function (l) {
      return '<div class="line"><div class="n">' + esc(l.name) + '</div><div class="t">' + money(l.total) + '</div>'
        + '<div class="d">' + esc(l.qty) + ' × ' + money(l.unit) + (l.discount ? ' · remise ' + esc(l.discount) + ' %' : '') + (l.note ? ' · ' + esc(l.note) : '') + '</div></div>';
    }).join('');
    $('lines').scrollTop = $('lines').scrollHeight;
    $('cust').textContent = d.customer || '';
    $('count').textContent = d.count;
    $('sub').textContent = money(d.subtotal);
    $('discRow').style.display = d.discount > 0 ? '' : 'none';
    $('disc').textContent = '−' + money(d.discount);
    $('tax').textContent = money(d.tax);
    $('total').textContent = money(d.total);
    show('cart');
  }
  function handle(msg) {
    if (!msg || !msg.type) { return; }
    var thanking = !$('thanks').classList.contains('hidden');
    // Panier vidé juste après la vente : on laisse le message de remerciement affiché
    if (msg.type === 'cart' && thanking && !(msg.data.lines && msg.data.lines.length)) { return; }
    clearTimeout(thanksTimer);
    if (msg.type === 'cart') { renderCart(msg.data); }
    if (msg.type === 'sale') {
      $('thanksTotal').textContent = 'Ticket ' + msg.data.number + ' · ' + money(msg.data.total);
      $('thanksChange').style.display = msg.data.change > 0 ? '' : 'none';
      $('thanksChange').innerHTML = 'Votre monnaie<strong>' + money(msg.data.change) + '</strong>';
      show('thanks');
      thanksTimer = setTimeout(function () { show('idle'); }, 9000);
    }
  }
  if ('BroadcastChannel' in window) {
    var ch = new BroadcastChannel('hoc-pos-display');
    ch.onmessage = function (e) { handle(e.data); };
    ch.postMessage({ type: 'hello' }); // le POS renvoie l'état courant
  }
  // Repli : dernier état mémorisé (rechargement de l'écran)
  try { var last = JSON.parse(localStorage.getItem('hoc-pos-display') || 'null'); if (last) { handle(last); } } catch (e) { /* ignoré */ }
  window.addEventListener('storage', function (e) { if (e.key === 'hoc-pos-display' && e.newValue) { try { handle(JSON.parse(e.newValue)); } catch (x) { /* ignoré */ } } });
})();
</script>
</body>
</html>
