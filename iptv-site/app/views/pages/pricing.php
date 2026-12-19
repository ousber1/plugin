<?php defined('APP') || exit; require_once __DIR__ . '/../partials/icon.php';
$h1 = 'Plans & pricing'; $sub = 'One payment, no contract, no automatic renewal. Every plan includes the full channel and on-demand library.'; $crumbs = ['Pricing'];
include __DIR__ . '/../partials/page-head.php'; ?>
<section class="section"><div class="wrap">
    <?php if (!$plans) : ?><p class="empty">Plans will be available soon.</p><?php endif; ?>
    <div class="plan-grid"><?php foreach ($plans as $p) { include __DIR__ . '/../partials/plan-card.php'; } ?></div>
    <div class="info-grid">
        <div class="info"><?= icon('lock', 22) ?><h3>Crypto payments</h3><p>Pay with Bitcoin, USDT, Ethereum, Litecoin and more. Your account activates when the payment is confirmed.</p></div>
        <div class="info"><?= icon('refresh', 22) ?><h3>Renew any time</h3><p>Renewing adds time to the same account, so you keep your login details and devices.</p></div>
        <div class="info"><?= icon('users', 22) ?><h3>Several accounts</h3><p>Need more screens? Buy an additional account from your dashboard.</p></div>
    </div>
</div></section>
