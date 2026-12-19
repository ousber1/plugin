<?php defined('APP') || exit; $plans = App\Controllers\Pages::plans(); $n = count($subs); ?>
<div class="p-head">
    <h1>My Accounts</h1>
    <p><?= $n ?> streaming account<?= $n === 1 ? '' : 's' ?></p>
</div>

<a class="p-dashed" href="<?= e(url('account/plans')) ?>"><?= icon('plus', 18) ?> Add another account</a>

<?php foreach ($pending as $o) : ?>
    <div class="p-notice info"><?= icon('clock', 18) ?><div><strong>Order <?= e($o['number']) ?></strong><p><?= e(App\Orders::statusLabel($o['status'])) ?>. Your new account appears here once the payment is confirmed. <a href="<?= e(url('order/' . $o['number'])) ?>">View order</a></p></div></div>
<?php endforeach; ?>

<?php if (!$subs) : ?>
    <section class="p-card p-empty-card">
        <span class="p-empty-ic"><?= icon('globe', 26) ?></span>
        <h2>No streaming accounts yet</h2>
        <p>Subscribe to a plan to get started</p>
        <a class="btn btn-primary" href="<?= e(url('account/plans')) ?>">Choose a plan</a>
    </section>
<?php endif; ?>

<div class="acc-list">
<?php foreach ($subs as $s) :
    $days = $s['expires_at'] ? (int) floor((strtotime($s['expires_at'] . ' UTC') - time()) / 86400) : null; ?>
    <article class="p-card acc">
        <header class="acc-head">
            <span class="p-ic ic-blue"><?= icon('tv', 20) ?></span>
            <div class="grow">
                <form class="rename" method="post" action="<?= e(url('account/subscriptions/' . $s['id'] . '/rename')) ?>"><?= App\Csrf::field() ?><input name="nickname" value="<?= e($s['nickname']) ?>" maxlength="80" aria-label="Account name"><button class="link">Rename</button></form>
                <small class="muted"><?= e($s['plan_name']) ?></small>
            </div>
            <?php include __DIR__ . '/../partials/sub-status.php'; ?>
        </header>
        <div class="acc-top">
            <div><small>Activated</small><strong><?= e(fmt_date($s['activated_at'])) ?></strong></div>
            <div><small>Expires</small><strong><?= e(fmt_date($s['expires_at'])) ?></strong></div>
            <div><small>Days left</small><strong class="<?= $days !== null && $days <= 7 ? 't-warn' : '' ?>"><?= $days === null ? '—' : max(0, $days) ?></strong></div>
            <div><small>Connections</small><strong><?= (int) ($s['max_connections'] ?: 1) ?></strong></div>
        </div>
        <?php if (in_array($s['status'], ['active', 'expired'], true) && $s['credentials']) : ?>
            <div class="creds p-creds" data-creds="<?= e(url('account/subscriptions/' . $s['id'] . '/reveal')) ?>">
                <?php foreach (['server' => 'Server URL', 'username' => 'Username', 'password' => 'Password', 'm3u' => 'M3U URL'] as $k => $lbl) : ?>
                    <div class="cred"><small><?= e($lbl) ?></small><code data-field="<?= $k ?>">••••••••••</code><button type="button" class="icon-btn sm" data-copy-field="<?= $k ?>" aria-label="Copy <?= e($lbl) ?>" disabled><?= icon('copy', 16) ?></button></div>
                <?php endforeach; ?>
                <button type="button" class="btn btn-ghost btn-sm" data-reveal><?= icon('eye', 16) ?> Show login details</button>
            </div>
        <?php elseif ($s['status'] === 'pending') : ?>
            <p class="p-notice info"><?= icon('clock', 18) ?> <span>Your account is being activated. This usually takes a few minutes.</span></p>
        <?php elseif ($s['status'] === 'review') : ?>
            <p class="p-notice warn"><?= icon('shield', 18) ?> <span>Our team is finishing the activation of this account. You will get an email when it is ready.</span></p>
        <?php elseif ($s['status'] === 'suspended') : ?>
            <p class="p-notice warn"><?= icon('lock', 18) ?> <span>This account is suspended. <a href="<?= e(url('account/support?new=1')) ?>">Contact support</a>.</span></p>
        <?php endif; ?>
        <div class="btn-row">
            <?php if ($s['provider_id'] && $plans && in_array($s['status'], ['active', 'expired'], true)) : ?><a class="btn btn-primary btn-sm" href="<?= e(url('account/plans?renew=' . $s['id'])) ?>"><?= icon('refresh', 16) ?> Renew this account</a><?php endif; ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('account/devices')) ?>">Setup guides</a>
        </div>
    </article>
<?php endforeach; ?>
</div>
