<?php defined('APP') || exit; $f = query('status'); $rows = $f ? array_filter($orders, fn($o) => $o['status'] === $f) : $orders; ?>
<div class="page-title"><div><h1>Transactions</h1><p class="muted">Your orders and payment status.</p></div></div>
<nav class="filters"><?php foreach (['' => 'All', 'paid' => 'Paid', 'pending' => 'Awaiting payment', 'awaiting_review' => 'Being verified', 'expired' => 'Expired'] as $k => $l) : ?><a href="<?= e(url('account/orders' . ($k ? '?status=' . $k : ''))) ?>"<?= $f === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>
<section class="card table-card">
<?php if (!$rows) : ?><p class="muted pad">No transactions.</p><?php else : ?>
<table class="table">
    <thead><tr><th>Order</th><th>Date</th><th>Plan</th><th>Type</th><th>Amount</th><th>Method</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $o) : $snap = json_decode($o['plan_snapshot'], true); ?>
        <tr>
            <td data-l="Order"><strong><?= e($o['number']) ?></strong></td>
            <td data-l="Date"><?= e(fmt_date($o['created_at'])) ?></td>
            <td data-l="Plan"><?= e($snap['name'] ?? '') ?></td>
            <td data-l="Type"><?= $o['purpose'] === 'renew' ? 'Renewal' : 'New account' ?></td>
            <td data-l="Amount"><?= e(money($o['amount'], $o['currency'])) ?></td>
            <td data-l="Method"><?= e(['nowpayments' => 'Crypto', 'btcpay' => 'Bitcoin', 'manual' => 'Wallet transfer'][$o['gateway']] ?? $o['gateway']) ?></td>
            <td data-l="Status"><?php include __DIR__ . '/../partials/order-status.php'; ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?= e(url('order/' . $o['number'])) ?>">View</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
</section>
