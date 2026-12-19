<?php defined('APP') || exit;
$pct = static function (float $now, float $prev): string {
    if ($prev <= 0) { return $now > 0 ? '<span class="trend up">new</span>' : '<span class="trend">—</span>'; }
    $p = ($now - $prev) / $prev * 100;
    return '<span class="trend ' . ($p >= 0 ? 'up' : 'down') . '">' . ($p >= 0 ? '▲ ' : '▼ ') . number_format(abs($p), 1) . '%</span>';
};
$max = max(1, ...array_values(array_map(fn($d) => $d["rev"], $daily)));
$gwTotal = array_sum(array_column($byGateway, 'n')) ?: 0;
$gwNames = ['nowpayments' => 'NOWPayments', 'btcpay' => 'BTCPay', 'manual' => 'Wallet transfer', 'admin' => 'Admin'];
$gwColors = ['#7c5cff', '#22c3a6', '#f5a524', '#ef5da8'];
?>
<div class="a-title"><div><h1>Dashboard</h1><p>Overview of the last 30 days.</p></div>
    <div class="a-title-actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/plans')) ?>"><?= icon('card', 16) ?> Plans</a><a class="btn btn-primary btn-sm" href="<?= e(url('admin/orders?status=awaiting_review')) ?>"><?= icon('check', 16) ?> Verify payments</a></div></div>

<div class="kpis">
    <div class="kpi"><span class="k-ic violet"><?= icon('chart', 22) ?></span><div><small>Revenue (30d)</small><strong><?= e(money($rev)) ?></strong><?= $pct($rev, $revPrev) ?></div></div>
    <div class="kpi"><span class="k-ic teal"><?= icon('receipt', 22) ?></span><div><small>Paid orders</small><strong><?= (int) $ord ?></strong><?= $pct($ord, $ordPrev) ?></div></div>
    <div class="kpi"><span class="k-ic amber"><?= icon('users', 22) ?></span><div><small>Customers</small><strong><?= (int) $customers ?></strong><span class="trend up">+<?= (int) $newCust ?> new</span></div></div>
    <div class="kpi"><span class="k-ic pink"><?= icon('tv', 22) ?></span><div><small>Active subscriptions</small><strong><?= (int) $activeSubs ?></strong><span class="trend <?= $expiring ? 'down' : '' ?>"><?= (int) $expiring ?> expiring in 7d</span></div></div>
</div>

<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Sales overview</h2><span class="muted small">Daily paid revenue</span></div>
        <div class="bars" role="img" aria-label="Daily revenue chart for the last 30 days">
            <?php foreach ($daily as $d => $v) : ?><div class="bar" style="--h:<?= round($v['rev'] / $max * 100, 1) ?>%" title="<?= e(fmt_date($d) . ': ' . money($v['rev']) . ' · ' . $v['n'] . ' order(s)') ?>"><i></i></div><?php endforeach; ?>
        </div>
        <div class="bars-x muted small"><span><?= e(fmt_date(array_key_first($daily))) ?></span><span>Today</span></div>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Payment methods</h2></div>
        <?php if (!$gwTotal) : ?><p class="muted">No paid orders yet.</p><?php else :
            $acc = 0; $stops = [];
            foreach ($byGateway as $i => $g) { $from = $acc; $acc += $g['n'] / $gwTotal * 100; $stops[] = $gwColors[$i % 4] . ' ' . round($from, 2) . '% ' . round($acc, 2) . '%'; } ?>
            <div class="donut" style="background:conic-gradient(<?= e(implode(',', $stops)) ?>)"><span><strong><?= (int) $gwTotal ?></strong><small>orders</small></span></div>
            <ul class="legend"><?php foreach ($byGateway as $i => $g) : ?><li><i style="background:<?= $gwColors[$i % 4] ?>"></i><?= e($gwNames[$g['gateway']] ?? $g['gateway']) ?><b><?= round($g['n'] / $gwTotal * 100) ?>%</b></li><?php endforeach; ?></ul>
        <?php endif; ?>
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
                <td><?= e(money($o['amount'], $o['currency'])) ?></td>
                <td><?php include __DIR__ . '/../partials/order-status.php'; ?></td>
            </tr><?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Top plans</h2></div>
        <?php if (!$byPlan) : ?><p class="muted">No sales yet.</p><?php endif; ?>
        <?php $topMax = max(1, ...array_map(fn($p) => (float) $p['rev'], $byPlan ?: [['rev' => 1]])); foreach ($byPlan as $p) : ?>
            <div class="top-item"><div class="ti-row"><strong><?= e($p['name']) ?></strong><span><?= e(money($p['rev'])) ?></span></div><div class="meter"><i style="width:<?= round($p['rev'] / $topMax * 100) ?>%"></i></div><small class="muted"><?= (int) $p['n'] ?> sold</small></div>
        <?php endforeach; ?>
    </section>
</div>

<div class="a-grid">
    <section class="a-card">
        <div class="a-card-head"><h2>Needs attention</h2><a href="<?= e(url('admin/jobs')) ?>">Queue</a></div>
        <?php if (!$review) : ?><p class="muted"><?= icon('check', 16) ?> Nothing waiting. All activations are complete.</p><?php endif; ?>
        <ul class="a-list"><?php foreach ($review as $j) : ?><li><a href="<?= e(url('admin/jobs/' . $j['id'])) ?>"><span class="dot-s warn"></span><span><strong>Job #<?= (int) $j['id'] ?> · <?= e($j['type']) ?></strong><small class="muted"><?= e($j['review_reason'] ?: $j['last_error']) ?></small></span></a></li><?php endforeach; ?></ul>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Recent activity</h2></div>
        <ul class="a-list"><?php foreach ($activity as $a) : ?><li><span class="dot-s"></span><span><strong><?= e(ucfirst(str_replace('_', ' ', $a['action']))) ?></strong><small class="muted"><?= e($a['target']) ?> · <?= e(fmt_date($a['created_at'], true)) ?></small></span></li><?php endforeach; ?></ul>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Quick actions</h2></div>
        <div class="qa">
            <a href="<?= e(url('admin/plans')) ?>"><?= icon('card', 20) ?>Edit plans</a>
            <a href="<?= e(url('admin/posts/new')) ?>"><?= icon('doc', 20) ?>New blog post</a>
            <a href="<?= e(url('admin/settings?tab=payments')) ?>"><?= icon('lock', 20) ?>Crypto payments</a>
            <a href="<?= e(url('admin/settings?tab=provisioning')) ?>"><?= icon('bolt', 20) ?>MegaOTT</a>
            <a href="<?= e(url('admin/settings?tab=seo')) ?>"><?= icon('globe', 20) ?>SEO</a>
            <a href="<?= e(url('admin/messages')) ?>"><?= icon('mail', 20) ?>Messages</a>
        </div>
    </section>
</div>
