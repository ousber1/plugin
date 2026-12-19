<?php defined('APP') || exit; ?>
<div class="page-title"><div><h1>Plans & billing</h1><p class="muted">One-time payments. Plans never renew automatically — we remind you before expiry.</p></div></div>
<?php if (!$plans) : ?><p class="card muted">No plans are available right now.</p><?php endif; ?>
<div class="plan-grid in-app"><?php foreach ($plans as $p) { include __DIR__ . '/../partials/plan-card.php'; } ?></div>
<div class="grid-3">
    <section class="card"><h2><?= icon('check', 20) ?> What's included</h2><ul class="checks"><?php foreach (array_slice(App\Settings::lines('features'), 0, 5) as [$t]) : ?><li><?= e($t) ?></li><?php endforeach; ?></ul></section>
    <section class="card"><h2><?= icon('lock', 20) ?> How to pay with crypto</h2><ol class="howto small"><li>Choose a plan and a payment method.</li><li>Send the exact amount shown on the payment page.</li><li>Your account activates automatically after the network confirms the payment.</li></ol></section>
    <section class="card"><h2><?= icon('refresh', 20) ?> Renewing</h2><p class="muted">To add time to an existing account, use <strong>Renew this account</strong> in <a href="<?= e(url('account/subscriptions')) ?>">My subscriptions</a>. Your login details stay the same.</p></section>
</div>
