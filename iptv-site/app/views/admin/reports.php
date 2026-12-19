<?php defined('APP') || exit; require_once __DIR__ . '/../partials/charts.php';
$labels = array_map(static fn($m) => date('M y', strtotime($m . '-01 UTC')), array_keys($months));
$gw = ['nowpayments' => 'NOWPayments', 'btcpay' => 'BTCPay', 'manual' => 'Wallet transfer', 'admin' => 'Admin'];
?>
<div class="a-title"><div><h1>Sales reports</h1><p>All-time totals and the last 12 months. Paid orders only.</p></div>
    <div class="a-title-actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/export/orders?range=12m')) ?>"><?= icon('doc', 16) ?> Orders CSV</a><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/export/customers')) ?>"><?= icon('users', 16) ?> Customers CSV</a><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/export/subscriptions')) ?>"><?= icon('tv', 16) ?> Subscriptions CSV</a></div></div>

<div class="kpis">
    <div class="kpi"><span class="k-ic violet"><?= icon('chart', 22) ?></span><div><small>Total revenue</small><strong><?= e(money($totals['rev'])) ?></strong><span class="trend"><?= (int) $totals['n'] ?> paid orders</span></div></div>
    <div class="kpi"><span class="k-ic teal"><?= icon('receipt', 22) ?></span><div><small>Average order</small><strong><?= e(money($totals['aov'])) ?></strong><span class="trend"><?= e(money($totals['disc'])) ?> in discounts</span></div></div>
    <div class="kpi"><span class="k-ic amber"><?= icon('users', 22) ?></span><div><small>Paying customers</small><strong><?= (int) $buyers ?></strong><span class="trend up"><?= (int) $repeat ?> bought again</span></div></div>
    <div class="kpi"><span class="k-ic pink"><?= icon('refresh', 22) ?></span><div><small>Repeat rate</small><strong><?= $buyers ? number_format($repeat / $buyers * 100, 1) : '0' ?>%</strong><span class="trend">customers with 2+ orders</span></div></div>
</div>

<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Monthly revenue</h2><span class="legend-inline"><i style="background:#7c5cff"></i>Revenue</span></div>
        <?= chart_lines($labels, ['Revenue' => ['#7c5cff', array_column($months, 'rev')]], 240, 'money') ?>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>New vs renewals</h2></div>
        <?= chart_donut([['New accounts', array_sum(array_column($months, 'new'))], ['Renewals', array_sum(array_column($months, 'renew'))]]) ?>
        <p class="muted small">Last 12 months.</p>
    </section>
</div>

<section class="a-card">
    <div class="a-card-head"><h2>Month by month</h2></div>
    <div class="t-wrap"><table class="a-table">
        <thead><tr><th>Month</th><th class="num">Revenue</th><th class="num">Orders</th><th class="num">New</th><th class="num">Renewals</th><th class="num">New customers</th></tr></thead>
        <tbody><?php foreach (array_reverse($months, true) as $m => $r) : ?><tr><td><strong><?= e(date('F Y', strtotime($m . '-01 UTC'))) ?></strong></td><td class="num"><?= e(money($r['rev'])) ?></td><td class="num"><?= (int) $r['n'] ?></td><td class="num"><?= (int) $r['new'] ?></td><td class="num"><?= (int) $r['renew'] ?></td><td class="num"><?= (int) $r['cust'] ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
</section>

<div class="a-grid mt">
    <section class="a-card"><div class="a-card-head"><h2>By plan</h2></div><?= chart_bars(array_map(static fn($r) => [(string) $r['label'], (float) $r['rev'], $r['n'] . ' sold'], $byPlan), 'money', 'No sales yet.') ?></section>
    <section class="a-card"><div class="a-card-head"><h2>By payment method</h2></div><?= chart_bars(array_map(static fn($r) => [$gw[$r['label']] ?? $r['label'], (float) $r['rev'], $r['n'] . ' orders'], $byGw), 'money', 'No sales yet.') ?></section>
    <section class="a-card"><div class="a-card-head"><h2>Promo codes</h2><a href="<?= e(url('admin/coupons')) ?>">Manage</a></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n'], money($r['disc']) . ' discount · ' . money($r['rev']) . ' revenue'], $byCoupon), 'int', 'No promo codes used yet.') ?></section>
</div>

<div class="a-grid">
    <section class="a-card"><div class="a-card-head"><h2>Subscriptions by status</h2></div><?= chart_donut(array_map(static fn($r) => [$r['label'], (int) $r['n']], $subs)) ?></section>
    <section class="a-card">
        <div class="a-card-head"><h2>Expiring in 14 days</h2><span class="muted small">Renewal opportunities</span></div>
        <?php if (!$expiring) : ?><p class="muted">Nothing expiring soon.</p><?php endif; ?>
        <ul class="a-list"><?php foreach ($expiring as $s) : ?><li><a href="<?= e(url('admin/customers/' . $s['uid'])) ?>"><span class="dot-s warn"></span><span><strong><?= e($s['nickname'] ?: $s['plan_name']) ?></strong><small class="muted"><?= e($s['email']) ?> · <?= e(fmt_date($s['expires_at'])) ?></small></span></a></li><?php endforeach; ?></ul>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Top customers</h2></div>
        <?= chart_bars(array_map(static fn($r) => [$r['name'] ?: $r['email'], (float) $r['rev'], $r['n'] . ' orders · ' . $r['email']], $topCust), 'money', 'No customers yet.') ?>
    </section>
</div>
