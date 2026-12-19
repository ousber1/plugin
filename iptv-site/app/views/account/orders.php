<?php defined('APP') || exit;
$qs = static function (array $add) use ($filter): string {
    $q = array_filter(['status' => $filter, 'hide_expired' => query('hide_expired'), 'page' => null] + [], fn($v) => $v !== null && $v !== '');
    $q = array_filter(array_merge($q, $add), fn($v) => $v !== null && $v !== '');
    return url('account/orders' . ($q ? '?' . http_build_query($q) : ''));
};
$jobLbl = ['succeeded' => ['Activated', 'ok'], 'pending' => ['Activating', 'info'], 'working' => ['Activating', 'info'], 'needs_review' => ['Being checked', 'warn'], 'failed' => ['Being checked', 'warn']];
$methods = ['nowpayments' => 'Crypto', 'btcpay' => 'Bitcoin', 'manual' => 'Wallet transfer', 'gift' => 'Gift code'];
?>
<div class="p-head"><h1>Transactions</h1><p>Your orders, payments and activation status</p></div>

<div class="p-tabs-row">
    <nav class="p-filter" aria-label="Filter">
        <?php foreach (['' => ['All', $counts['a']], 'paid' => ['Paid', $counts['p']], 'pending' => ['Awaiting payment', $counts['w']], 'closed' => ['Closed', $counts['c']]] as $k => [$l, $n]) : ?>
            <a href="<?= e($qs(['status' => $k, 'page' => null])) ?>"<?= $filter === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?> <b><?= (int) $n ?></b></a>
        <?php endforeach; ?>
    </nav>
    <a class="p-toggle<?= query('hide_expired') === '1' ? ' on' : '' ?>" href="<?= e($qs(['hide_expired' => query('hide_expired') === '1' ? null : '1', 'page' => null])) ?>"><span></span> Hide expired payment requests</a>
</div>

<section class="p-card table-card">
<?php if (!$orders) : ?>
    <div class="p-empty sm"><?= icon('receipt', 30) ?><p>No transactions yet</p><a href="<?= e(url('account/plans')) ?>">Make your first purchase</a></div>
<?php else : ?>
<table class="table">
    <thead><tr><th>Order</th><th>Date</th><th>Plan</th><th>Type</th><th>Amount</th><th>Method</th><th>Payment</th><th>Activation</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($orders as $o) : $snap = json_decode($o['plan_snapshot'], true);
        $act = $o['purpose'] === 'gift' ? ($o['status'] === 'paid' ? ['Code issued', 'ok'] : null) : ($o['job_state'] ? ($jobLbl[$o['job_state']] ?? [ucfirst($o['job_state']), 'muted']) : null); ?>
        <tr>
            <td data-l="Order"><strong><?= e($o['number']) ?></strong></td>
            <td data-l="Date"><?= e(fmt_date($o['created_at'])) ?></td>
            <td data-l="Plan"><?= e($snap['name'] ?? '') ?></td>
            <td data-l="Type"><?= e(purpose_label($o['purpose'])) ?></td>
            <td data-l="Amount"><?= e(money($o['amount'], $o['currency'])) ?></td>
            <td data-l="Method"><?= e($methods[$o['gateway']] ?? $o['gateway']) ?></td>
            <td data-l="Payment"><?php include __DIR__ . '/../partials/order-status.php'; ?></td>
            <td data-l="Activation"><?php if ($act) : ?><span class="pill pill-<?= $act[1] ?>"><?= e($act[0]) ?></span><?php else : ?><span class="muted">—</span><?php endif; ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?= e(url('order/' . $o['number'])) ?>">View</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
</section>
<?php if ($pages > 1) : ?>
<nav class="p-pager" aria-label="Pages">
    <?php if ($page > 1) : ?><a href="<?= e($qs(['page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
    <span>Page <?= $page ?> of <?= $pages ?> · <?= (int) $total ?> orders</span>
    <?php if ($page < $pages) : ?><a href="<?= e($qs(['page' => $page + 1])) ?>">Next →</a><?php endif; ?>
</nav>
<?php endif; ?>
