<?php defined('APP') || exit; $plans = App\Controllers\Pages::plans(); ?>
<div class="page-title"><div><h1>My subscriptions</h1><p class="muted">Your streaming accounts and their login details.</p></div>
    <a class="btn btn-primary" href="<?= e(url('account/plans')) ?>"><?= icon('plus', 18) ?> Add another account</a></div>

<?php foreach ($pending as $o) : ?>
    <div class="alert alert-info"><?= icon('clock', 18) ?> Order <a href="<?= e(url('order/' . $o['number'])) ?>"><?= e($o['number']) ?></a> is <?= e(strtolower(App\Orders::statusLabel($o['status']))) ?>. Your new account appears here once the payment is confirmed.</div>
<?php endforeach; ?>

<?php if (!$subs && !$pending) : ?>
    <div class="card empty-state"><?= icon('tv', 40) ?><h2>No accounts yet</h2><p class="muted">Buy a plan to get your first streaming account.</p><a class="btn btn-primary" href="<?= e(url('account/plans')) ?>">Choose a plan</a></div>
<?php endif; ?>

<div class="sub-list">
<?php foreach ($subs as $s) :
    $days = $s['expires_at'] ? (int) floor((strtotime($s['expires_at'] . ' UTC') - time()) / 86400) : null; ?>
    <article class="card sub">
        <header class="sub-head">
            <span class="sub-ic"><?= icon('tv', 22) ?></span>
            <div class="grow">
                <form class="rename" method="post" action="<?= e(url('account/subscriptions/' . $s['id'] . '/rename')) ?>"><?= App\Csrf::field() ?><input name="nickname" value="<?= e($s['nickname']) ?>" maxlength="80" aria-label="Account name"><button class="link">Save</button></form>
                <small class="muted"><?= e($s['plan_name']) ?></small>
            </div>
            <?php include __DIR__ . '/../partials/sub-status.php'; ?>
        </header>
        <div class="kv4">
            <div><small>Activated</small><strong><?= e(fmt_date($s['activated_at'])) ?></strong></div>
            <div><small>Expires</small><strong><?= e(fmt_date($s['expires_at'])) ?></strong></div>
            <div><small>Days left</small><strong><?= $days === null ? '—' : max(0, $days) ?></strong></div>
            <div><small>Connections</small><strong><?= (int) ($s['max_connections'] ?: 1) ?></strong></div>
        </div>
        <?php if (in_array($s['status'], ['active', 'expired'], true) && $s['credentials']) : ?>
            <div class="creds" data-creds="<?= e(url('account/subscriptions/' . $s['id'] . '/reveal')) ?>">
                <?php foreach (['server' => 'Server URL', 'username' => 'Username', 'password' => 'Password', 'm3u' => 'M3U playlist'] as $k => $lbl) : ?>
                    <div class="cred"><small><?= e($lbl) ?></small><code data-field="<?= $k ?>">••••••••••</code><button type="button" class="icon-btn sm" data-copy-field="<?= $k ?>" aria-label="Copy <?= e($lbl) ?>" disabled><?= icon('copy', 16) ?></button></div>
                <?php endforeach; ?>
                <button type="button" class="btn btn-ghost btn-sm" data-reveal><?= icon('eye', 16) ?> Show login details</button>
            </div>
        <?php elseif ($s['status'] === 'pending') : ?>
            <p class="alert alert-info"><?= icon('clock', 18) ?> Your account is being activated. This usually takes a few minutes.</p>
        <?php elseif ($s['status'] === 'review') : ?>
            <p class="alert alert-warn"><?= icon('shield', 18) ?> Our team is finishing the activation of this account. You will get an email when it is ready.</p>
        <?php endif; ?>
        <?php if ($s['provider_id'] && $plans && in_array($s['status'], ['active', 'expired'], true)) : ?>
            <div class="btn-row"><a class="btn btn-primary btn-sm" href="<?= e(url('checkout/' . $plans[0]['slug'] . '?renew=' . $s['id'])) ?>"><?= icon('refresh', 16) ?> Renew this account</a><a class="btn btn-ghost btn-sm" href="<?= e(url('account/devices')) ?>">Setup guides</a></div>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
</div>
