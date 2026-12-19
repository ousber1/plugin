<?php defined('APP') || exit;
$main = $subs[0] ?? null;
$days = $main && $main['expires_at'] ? (int) floor((strtotime($main['expires_at'] . ' UTC') - time()) / 86400) : null;
$plans = App\Controllers\Pages::plans();
$first = explode(' ', trim((string) $user['name']))[0] ?: 'there';
?>
<div class="page-title"><div><h1>Welcome back, <?= e($first) ?> 👋</h1><p class="muted">Here is an overview of your subscription.</p></div>
    <a class="btn btn-primary" href="<?= e(url('account/plans')) ?>"><?= icon('plus', 18) ?> New subscription</a></div>

<div class="grid-2">
    <section class="card sub-hero">
        <?php if ($main) : ?>
            <div class="sub-hero-top"><span class="sub-ic"><?= icon('tv', 26) ?></span><div><small class="muted">Current subscription</small><h2><?= e($main['nickname']) ?></h2><p class="muted"><?= e($main['plan_name']) ?></p></div><?php $s = $main; include __DIR__ . '/../partials/sub-status.php'; ?></div>
            <div class="kv3">
                <div><small>Expires</small><strong><?= e(fmt_date($main['expires_at'])) ?></strong></div>
                <div><small>Days left</small><strong class="<?= $days !== null && $days <= 7 ? 'warn-t' : '' ?>"><?= $days === null ? '—' : max(0, $days) ?></strong></div>
                <div><small>Connections</small><strong><?= (int) ($main['max_connections'] ?: 1) ?></strong></div>
            </div>
            <div class="btn-row">
                <a class="btn btn-primary" href="<?= e(url('account/subscriptions')) ?>"><?= icon('eye', 18) ?> Login details</a>
                <?php if ($main['provider_id'] && $plans) : ?><a class="btn btn-ghost" href="<?= e(url('checkout/' . $plans[0]['slug'] . '?renew=' . $main['id'])) ?>"><?= icon('refresh', 18) ?> Renew</a><?php endif; ?>
            </div>
        <?php else : ?>
            <div class="empty-state"><?= icon('tv', 40) ?><h2>No active subscription yet</h2><p class="muted">Choose a plan to get your streaming account. It activates automatically after payment.</p><a class="btn btn-primary" href="<?= e(url('account/plans')) ?>">Choose a plan</a></div>
        <?php endif; ?>
    </section>
    <section class="card ref-card">
        <span class="ref-ic"><?= icon('gift', 26) ?></span>
        <h2>Invite friends, earn days</h2>
        <p>Get <strong><?= (int) setting('referral_days', '30') ?> free days</strong> when a friend you invite makes their first purchase.</p>
        <div class="copy-field"><input readonly value="<?= e(abs_url('register?ref=' . $user['ref_code'])) ?>" aria-label="Referral link"><button class="btn btn-gold btn-sm" type="button" data-copy><?= icon('copy', 16) ?> Copy</button></div>
        <div class="mini-stats"><div><strong><?= (int) $refCnt ?></strong><small>Invited</small></div><div><strong><?= (int) $user['reward_days'] ?></strong><small>Days earned</small></div></div>
    </section>
</div>

<div class="tiles">
    <a class="tile" href="<?= e(url('account/plans')) ?>"><?= icon('card', 22) ?><span>Plans & billing</span></a>
    <a class="tile" href="<?= e(url('account/devices')) ?>"><?= icon('grid', 22) ?><span>Apps & guides</span></a>
    <a class="tile" href="<?= e(url('account/orders')) ?>"><?= icon('receipt', 22) ?><span>Transactions <b><?= (int) $orderCnt ?></b></span></a>
    <a class="tile" href="<?= e(url('account/support')) ?>"><?= icon('support', 22) ?><span>Get support</span></a>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-head"><h2>Recent transactions</h2><a href="<?= e(url('account/orders')) ?>">View all</a></div>
        <?php if (!$orders) : ?><p class="muted">No transactions yet.</p><?php else : ?>
        <ul class="list">
            <?php foreach ($orders as $o) : ?><li><a href="<?= e(url('order/' . $o['number'])) ?>"><span><strong><?= e(json_decode($o['plan_snapshot'], true)['name'] ?? 'Plan') ?></strong><small class="muted"><?= e($o['number']) ?> · <?= e(fmt_date($o['created_at'])) ?></small></span><span class="end"><strong><?= e(money($o['amount'], $o['currency'])) ?></strong><?php include __DIR__ . '/../partials/order-status.php'; ?></span></a></li><?php endforeach; ?>
        </ul><?php endif; ?>
    </section>
    <section class="card">
        <div class="card-head"><h2>Your accounts</h2><a href="<?= e(url('account/subscriptions')) ?>">Manage</a></div>
        <?php if (!$subs) : ?><p class="muted">Your streaming accounts will appear here.</p><?php else : ?>
        <ul class="list">
            <?php foreach (array_slice($subs, 0, 5) as $s) : ?><li><a href="<?= e(url('account/subscriptions')) ?>"><span><strong><?= e($s['nickname']) ?></strong><small class="muted">Expires <?= e(fmt_date($s['expires_at'])) ?></small></span><span class="end"><?php include __DIR__ . '/../partials/sub-status.php'; ?></span></a></li><?php endforeach; ?>
        </ul><?php endif; ?>
    </section>
</div>
