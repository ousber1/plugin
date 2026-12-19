<?php defined('APP') || exit; require_once __DIR__ . '/../partials/charts.php';
$gwNames = ['nowpayments' => 'NOWPayments', 'btcpay' => 'BTCPay', 'manual' => 'Wallet transfer', 'admin' => 'Admin'];
$labels = array_map(static fn($d) => date('M j', strtotime($d . ' UTC')), array_keys($daily));
$hour = (int) gmdate('G');
?>
<div class="a-title"><div><h1>Welcome back, <?= e(strtok((string) $user['name'], ' ') ?: 'admin') ?></h1><p><?= e($label) ?> at a glance.</p></div>
    <div class="a-title-actions"><div class="seg"><?php foreach (['7d' => '7 days', '30d' => '30 days', '90d' => '90 days', '12m' => '12 months'] as $rk => $rl) : ?><a href="<?= e(url('admin?range=' . $rk)) ?>"<?= $rk === $key ? ' aria-current="true"' : '' ?>><?= e($rl) ?></a><?php endforeach; ?></div>
    <a class="btn btn-primary btn-sm" href="<?= e(url('admin/pages')) ?>"><?= icon('grid', 16) ?> Edit website</a></div></div>

<?php if ($pendingPay) : ?><p class="a-alert"><?= icon('bell', 16) ?> <?= (int) $pendingPay ?> payment(s) waiting for your confirmation. <a href="<?= e(url('admin/orders?status=awaiting_review')) ?>">Review now →</a></p><?php endif; ?>

<div class="kpis kpis-6">
    <div class="kpi"><span class="k-ic violet"><?= icon('chart', 22) ?></span><div><small>Revenue</small><strong><?= e(money($rev)) ?></strong><?= trend_badge($rev, $revPrev) ?></div></div>
    <div class="kpi"><span class="k-ic teal"><?= icon('receipt', 22) ?></span><div><small>Paid orders</small><strong><?= (int) $ord ?></strong><?= trend_badge($ord, $ordPrev) ?></div></div>
    <div class="kpi"><span class="k-ic amber"><?= icon('eye', 22) ?></span><div><small>Visitors</small><strong><?= number_format($visitors) ?></strong><?= trend_badge($visitors, $visPrev) ?></div></div>
    <div class="kpi"><span class="k-ic pink"><?= icon('star', 22) ?></span><div><small>Conversion</small><strong><?= number_format($conv, 2) ?>%</strong><span class="trend">visitors → paid</span></div></div>
    <div class="kpi"><span class="k-ic violet"><?= icon('users', 22) ?></span><div><small>Customers</small><strong><?= (int) $customers ?></strong><span class="trend up">+<?= (int) $newCust ?> new</span></div></div>
    <div class="kpi"><span class="k-ic teal"><?= icon('tv', 22) ?></span><div><small>Active subscriptions</small><strong><?= (int) $activeSubs ?></strong><span class="trend <?= $expiring ? 'down' : '' ?>"><?= (int) $expiring ?> expire in 7 days</span></div></div>
</div>

<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Sales & traffic</h2><span class="legend-inline"><i style="background:#7c5cff"></i>Revenue <i style="background:#22c3a6"></i>Visitors</span></div>
        <?php $vmax = max(1, ...array_column($daily, 'v')); $rmax = max(1, ...array_column($daily, 'rev')); ?>
        <?= chart_lines($labels, ['Revenue' => ['#7c5cff', array_column($daily, 'rev')]], 230, 'money') ?>
        <div class="spark-row"><span class="muted small">Visitors per day</span><?= chart_lines($labels, ['Visitors' => ['#22c3a6', array_column($daily, 'v')]], 110) ?></div>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2><span class="live-dot"></span> Live now</h2><a href="<?= e(url('admin/analytics')) ?>">Analytics</a></div>
        <p class="live-n"><strong><?= (int) $live ?></strong> <span>visitors in the last 5 minutes</span></p>
        <h3 class="small">Top traffic sources</h3>
        <?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $sources), 'int', 'No visits yet.') ?>
        <h3 class="small mt">Most viewed pages</h3>
        <?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $topPages), 'int', 'No visits yet.') ?>
    </section>
</div>

<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Recent orders</h2><a href="<?= e(url('admin/orders')) ?>">View all</a></div>
        <?php if (!$recent) : ?><p class="muted">No orders yet.</p><?php else : ?>
        <div class="t-wrap"><table class="a-table">
            <thead><tr><th>Order</th><th>Customer</th><th>Plan</th><th>Amount</th><th>Status</th></tr></thead>
            <tbody><?php foreach ($recent as $o) : ?><tr>
                <td><a href="<?= e(url('admin/orders/' . $o['number'])) ?>"><strong><?= e($o['number']) ?></strong></a><small class="muted d-block"><?= e(fmt_date($o['created_at'], true)) ?></small></td>
                <td><?= e($o['uname']) ?><small class="muted d-block"><?= e($o['email']) ?></small></td>
                <td><?= e(json_decode($o['plan_snapshot'], true)['name'] ?? '') ?></td>
                <td><?= e(money($o['amount'], $o['currency'])) ?><?php if (!empty($o['coupon_code'])) : ?><small class="muted d-block"><?= e($o['coupon_code']) ?></small><?php endif; ?></td>
                <td><?php include __DIR__ . '/../partials/order-status.php'; ?></td>
            </tr><?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Payment methods</h2></div>
        <?= chart_donut(array_map(static fn($g) => [$gwNames[$g['gateway']] ?? $g['gateway'], (int) $g['n']], $byGateway)) ?>
    </section>
</div>

<div class="a-grid">
    <section class="a-card">
        <div class="a-card-head"><h2>Top plans</h2><a href="<?= e(url('admin/reports')) ?>">Reports</a></div>
        <?= chart_bars(array_map(static fn($p) => [(string) $p['name'], (float) $p['rev'], $p['n'] . ' sold'], $byPlan), 'money', 'No sales in this period.') ?>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Needs attention</h2><a href="<?= e(url('admin/jobs')) ?>">Queue</a></div>
        <?php if (!$review) : ?><p class="muted"><?= icon('check', 16) ?> Nothing waiting. All activations are complete.</p><?php endif; ?>
        <ul class="a-list"><?php foreach ($review as $j) : ?><li><a href="<?= e(url('admin/jobs/' . $j['id'])) ?>"><span class="dot-s warn"></span><span><strong>Job #<?= (int) $j['id'] ?> · <?= e($j['type']) ?></strong><small class="muted"><?= e($j['review_reason'] ?: $j['last_error']) ?></small></span></a></li><?php endforeach; ?></ul>
        <h3 class="small mt">New customers</h3>
        <ul class="a-list"><?php foreach ($newUsers as $nu) : ?><li><a href="<?= e(url('admin/customers/' . $nu['id'])) ?>"><span class="dot-s ok"></span><span><strong><?= e($nu['name'] ?: $nu['email']) ?></strong><small class="muted"><?= e($nu['email']) ?> · <?= e(fmt_date($nu['created_at'])) ?></small></span></a></li><?php endforeach; ?><?php if (!$newUsers) : ?><li class="muted">No customers yet.</li><?php endif; ?></ul>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Quick actions</h2></div>
        <div class="qa">
            <a href="<?= e(url('admin/pages')) ?>"><?= icon('grid', 20) ?>Edit home page</a>
            <a href="<?= e(url('admin/plans')) ?>"><?= icon('card', 20) ?>Plans & prices</a>
            <a href="<?= e(url('admin/coupons')) ?>"><?= icon('gift', 20) ?>Promo codes</a>
            <a href="<?= e(url('admin/settings?tab=appearance')) ?>"><?= icon('star', 20) ?>Appearance</a>
            <a href="<?= e(url('admin/posts/new')) ?>"><?= icon('doc', 20) ?>New blog post</a>
            <a href="<?= e(url('admin/settings?tab=payments')) ?>"><?= icon('lock', 20) ?>Crypto payments</a>
            <a href="<?= e(url('admin/settings?tab=provisioning')) ?>"><?= icon('bolt', 20) ?>MegaOTT</a>
            <a href="<?= e(url('admin/system')) ?>"><?= icon('monitor', 20) ?>System status</a>
        </div>
        <h3 class="small mt">Recent activity</h3>
        <ul class="a-list"><?php foreach (array_slice($activity, 0, 5) as $a) : ?><li><span class="dot-s"></span><span><strong><?= e(ucfirst(str_replace('_', ' ', $a['action']))) ?></strong><small class="muted"><?= e($a['target']) ?> · <?= e(fmt_date($a['created_at'], true)) ?></small></span></li><?php endforeach; ?></ul>
    </section>
</div>
