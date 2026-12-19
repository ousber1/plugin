<?php defined('APP') || exit; ?>
<div class="a-title"><div><h1><?= e($cust['name']) ?></h1><p><?= e($cust['email']) ?> · joined <?= e(fmt_date($cust['created_at'])) ?> · referral code <?= e($cust['ref_code']) ?></p></div><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/customers')) ?>">← Customers</a></div>
<div class="a-grid">
    <section class="a-card span2">
        <h2>Subscriptions</h2>
        <div class="t-wrap"><table class="a-table"><thead><tr><th>#</th><th>Name</th><th>Plan</th><th>Status</th><th>MegaOTT ID</th><th>Expires</th></tr></thead><tbody>
        <?php if (!$subs) : ?><tr><td colspan="6" class="muted">None.</td></tr><?php endif; ?>
        <?php foreach ($subs as $s) : ?><tr><td><?= (int) $s['id'] ?></td><td><?= e($s['nickname']) ?></td><td><?= e($s['plan_name']) ?></td><td><?php include __DIR__ . '/../partials/sub-status.php'; ?></td><td><?= e($s['provider_id'] ?: '—') ?></td><td><?= e(fmt_date($s['expires_at'])) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <h2 class="mt">Orders</h2>
        <div class="t-wrap"><table class="a-table"><thead><tr><th>Order</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead><tbody>
        <?php if (!$orders) : ?><tr><td colspan="4" class="muted">None.</td></tr><?php endif; ?>
        <?php foreach ($orders as $o) : ?><tr><td><a href="<?= e(url('admin/orders/' . $o['number'])) ?>"><?= e($o['number']) ?></a></td><td><?= e(money($o['amount'], $o['currency'])) ?></td><td><?php include __DIR__ . '/../partials/order-status.php'; ?></td><td><?= e(fmt_date($o['created_at'])) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
    <section class="a-card">
        <h2>Account</h2>
        <form method="post" action="<?= e(url('admin/customers/' . $cust['id'])) ?>" class="form"><?= App\Csrf::field() ?>
            <?php if ($cust['role'] === 'customer') : ?><button class="btn btn-ghost btn-block" name="do" value="<?= $cust['status'] === 'active' ? 'block' : 'unblock' ?>"><?= $cust['status'] === 'active' ? 'Block customer' : 'Unblock customer' ?></button><?php endif; ?>
        </form>
        <form method="post" action="<?= e(url('admin/customers/' . $cust['id'])) ?>" class="form mt"><?= App\Csrf::field() ?><input type="hidden" name="do" value="reward_days">
            <div class="row2"><label>Reward days<input type="number" name="reward_days" min="0" value="<?= (int) $cust['reward_days'] ?>"></label><label>Reason<input name="reason" placeholder="e.g. applied to sub #3"></label></div>
            <button class="btn btn-ghost btn-block">Update reward days</button>
        </form>
        <h2 class="mt">Add an existing line</h2>
        <p class="muted small">For a line you created directly in your panel.</p>
        <form method="post" action="<?= e(url('admin/customers/' . $cust['id'])) ?>" class="form"><?= App\Csrf::field() ?><input type="hidden" name="do" value="add_sub">
            <div class="row2"><label>Name<input name="nickname" placeholder="Account"></label><label>Plan<input name="plan_name"></label></div>
            <div class="row2"><label>MegaOTT ID<input name="provider_id" inputmode="numeric"></label><label>Expiry<input type="date" name="expiry" required></label></div>
            <label>Server URL<input name="server"></label>
            <div class="row2"><label>Username<input name="username" autocomplete="off"></label><label>Password<input name="password" autocomplete="off"></label></div>
            <div class="row2"><label>M3U URL<input name="m3u"></label><label>Connections<input type="number" name="connections" min="1"></label></div>
            <button class="btn btn-primary btn-block">Add subscription</button>
        </form>
    </section>
</div>
