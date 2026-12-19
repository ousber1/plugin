<?php defined('APP') || exit;
$P     = App\Portal::all();
$main  = $subs[0] ?? null;
$first = explode(' ', trim((string) $user['name']))[0] ?: 'there';
$plans = App\Controllers\Pages::plans();
$stLbl = ['active' => ['Active', 'ok'], 'expired' => ['Expired', 'bad'], 'pending' => ['Activating', 'info'], 'review' => ['Under review', 'warn'], 'suspended' => ['Suspended', 'bad']];
[$subLabel, $subCls] = $main ? ($stLbl[$main['status']] ?? [ucfirst($main['status']), 'muted']) : ($pendingOrder ? ['Awaiting payment', 'warn'] : ['Inactive', 'bad']);
$days  = $main && $main['expires_at'] ? (int) floor((strtotime($main['expires_at'] . ' UTC') - time()) / 86400) : null;
$canWatch = $P['web_player_url'] !== '' && $main && $main['status'] === 'active';
?>
<div class="p-head">
    <h1 data-greet="<?= e($first) ?>">Welcome, <?= e($first) ?>!</h1>
    <p>Here's an overview of your account</p>
</div>

<?php if ($P['notice']['on'] === '1' && ($P['notice']['title'] !== '' || $P['notice']['text'] !== '')) : ?>
<div class="p-notice" data-notice="<?= e($P['notice']['id']) ?>">
    <?= icon('info', 18) ?>
    <div><strong><?= e($P['notice']['title']) ?></strong><p><?= e($P['notice']['text']) ?></p></div>
    <button type="button" class="p-x" data-notice-close aria-label="Dismiss"><?= icon('x', 16) ?></button>
</div>
<?php endif; ?>

<div class="p-stats">
    <div class="p-stat"><span class="p-ic ic-green"><?= icon('shield', 20) ?></span><div><small>Subscription</small><strong class="t-<?= $subCls ?>"><?= e($subLabel) ?></strong></div></div>
    <div class="p-stat"><span class="p-ic ic-blue"><?= icon('clock', 20) ?></span><div><small>Expires</small><strong><?= $main && $main['expires_at'] ? e(fmt_date($main['expires_at'])) : 'N/A' ?></strong></div></div>
    <div class="p-stat"><span class="p-ic ic-indigo"><?= icon('gift', 20) ?></span><div><small>Referrals</small><strong><?= (int) $refCnt ?></strong></div></div>
    <div class="p-stat"><span class="p-ic ic-amber"><?= icon('receipt', 20) ?></span><div><small>Transactions</small><strong><?= (int) $orderCnt ?></strong></div></div>
</div>

<div class="p-split">
    <section class="p-card p-account">
        <div class="p-card-head"><h2>Account Details</h2><span class="p-badge b-<?= $subCls ?>"><?= e($subLabel) ?></span></div>
        <?php if ($main && in_array($main['status'], ['active', 'expired', 'suspended'], true)) : ?>
            <div class="acc-top">
                <div><small>Account</small><strong><?= e($main['nickname']) ?></strong></div>
                <div><small>Plan</small><strong><?= e($main['plan_name']) ?></strong></div>
                <div><small>Days left</small><strong class="<?= $days !== null && $days <= 7 ? 't-warn' : '' ?>"><?= $days === null ? '—' : max(0, $days) ?></strong></div>
                <div><small>Connections</small><strong><?= (int) ($main['max_connections'] ?: 1) ?></strong></div>
            </div>
            <?php if ($main['credentials'] && $main['status'] !== 'suspended') : ?>
            <div class="creds p-creds" data-creds="<?= e(url('account/subscriptions/' . $main['id'] . '/reveal')) ?>">
                <?php foreach (['server' => 'Server URL', 'username' => 'Username', 'password' => 'Password', 'm3u' => 'M3U URL'] as $k => $lbl) : ?>
                    <div class="cred"><small><?= e($lbl) ?></small><code data-field="<?= $k ?>">••••••••••</code><button type="button" class="icon-btn sm" data-copy-field="<?= $k ?>" aria-label="Copy <?= e($lbl) ?>" disabled><?= icon('copy', 16) ?></button></div>
                <?php endforeach; ?>
                <button type="button" class="btn btn-ghost btn-sm" data-reveal><?= icon('eye', 16) ?> Show login details</button>
            </div>
            <?php endif; ?>
            <div class="btn-row">
                <?php if ($main['provider_id'] && $plans && $main['status'] !== 'suspended') : ?><a class="btn btn-primary btn-sm" href="<?= e(url('account/plans?renew=' . $main['id'])) ?>"><?= icon('refresh', 16) ?> Renew this account</a><?php endif; ?>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('account/subscriptions')) ?>">All accounts</a>
            </div>
        <?php elseif ($main && $main['status'] === 'pending') : ?>
            <div class="p-empty"><?= icon('clock', 34) ?><p>Your account is being activated. This usually takes a few minutes.</p><a class="btn btn-ghost btn-sm" href="<?= e(url('account/subscriptions')) ?>">View status</a></div>
        <?php elseif ($main && $main['status'] === 'review') : ?>
            <div class="p-empty"><?= icon('shield', 34) ?><p>Our team is finishing your activation. You'll get an email when it's ready.</p></div>
        <?php elseif ($pendingOrder) : ?>
            <div class="p-empty"><?= icon('clock', 34) ?><p>Order <?= e($pendingOrder['number']) ?> is <?= e(strtolower(App\Orders::statusLabel($pendingOrder['status']))) ?>.</p><a class="btn btn-primary" href="<?= e(url('order/' . $pendingOrder['number'])) ?>">View order</a></div>
        <?php else : ?>
            <div class="p-empty"><p>No active subscription</p><a class="btn btn-primary" href="<?= e(url('account/plans')) ?>">Subscribe Now</a></div>
        <?php endif; ?>
    </section>

    <div class="p-actions">
        <?php if ($canWatch) : ?>
            <a class="p-action" href="<?= e($P['web_player_url']) ?>" target="_blank" rel="noopener"><span class="p-ic ic-blue"><?= icon('play', 20) ?></span><div><strong>Start Watching</strong><small>Open the web player</small></div></a>
        <?php else : ?>
            <div class="p-action is-off" aria-disabled="true"><span class="p-ic ic-blue"><?= icon('play', 20) ?></span><div><strong>Start Watching</strong><small><?= $P['web_player_url'] !== '' ? 'Needs an active subscription' : 'Web player coming soon' ?></small></div><span class="p-soon"><?= $P['web_player_url'] !== '' ? 'LOCKED' : 'SOON' ?></span></div>
        <?php endif; ?>
        <a class="p-action" href="<?= e(url('account/devices')) ?>"><span class="p-ic ic-blue"><?= icon('grid', 20) ?></span><div><strong>Download Apps</strong><small>Setup guides</small></div></a>
        <a class="p-action" href="<?= e(url('account/support?new=1')) ?>"><span class="p-ic ic-amber"><?= icon('plus', 20) ?></span><div><strong>Open Ticket</strong><small>Get support</small></div></a>
        <a class="p-action" href="<?= e(url('account/referrals')) ?>"><span class="p-ic ic-green"><?= icon('gift', 20) ?></span><div><strong>Refer a Friend</strong><small>Earn <?= (int) setting('referral_days', '30') ?> free days</small></div></a>
    </div>
</div>

<div class="p-two">
    <section class="p-card">
        <div class="p-card-head"><h2>Recent Transactions</h2><a href="<?= e(url('account/orders')) ?>">View All</a></div>
        <?php if (!$orders) : ?>
            <div class="p-empty sm"><?= icon('receipt', 30) ?><p>No transactions yet</p><a href="<?= e(url('account/plans')) ?>">Make your first purchase</a></div>
        <?php else : ?>
            <ul class="p-list">
            <?php foreach ($orders as $o) : $sn = json_decode($o['plan_snapshot'], true); ?>
                <li><a href="<?= e(url('order/' . $o['number'])) ?>"><span><strong><?= e($sn['name'] ?? 'Plan') ?><?= $o['purpose'] === 'gift' ? ' · Gift' : '' ?></strong><small><?= e($o['number']) ?> · <?= e(fmt_date($o['created_at'])) ?></small></span><span class="end"><strong><?= e(money($o['amount'], $o['currency'])) ?></strong><?php include __DIR__ . '/../partials/order-status.php'; ?></span></a></li>
            <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <section class="p-card">
        <div class="p-card-head"><h2>Recent Tickets</h2><a href="<?= e(url('account/support')) ?>">View All</a></div>
        <?php if (!$tickets) : ?>
            <div class="p-empty sm"><?= icon('support', 30) ?><p>No support tickets</p><a href="<?= e(url('account/support?new=1')) ?>">Create a ticket</a></div>
        <?php else : ?>
            <ul class="p-list">
            <?php foreach ($tickets as $t) : ?>
                <li><a href="<?= e(url('account/support/' . $t['id'])) ?>"><span><strong><?= e($t['subject']) ?></strong><small>#<?= (int) $t['id'] ?> · <?= e(fmt_date($t['updated_at'] ?: $t['created_at'])) ?></small></span><span class="end"><?php include __DIR__ . '/../partials/ticket-status.php'; ?></span></a></li>
            <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
