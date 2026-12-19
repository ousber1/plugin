<?php defined('APP') || exit; $st = query('status'); $q = query('q'); $pages = max(1, (int) ceil($total / 30)); ?>
<div class="a-title"><div><h1>Orders</h1><p><?= (int) $total ?> order(s)</p></div></div>
<section class="a-card">
    <form class="a-filters" method="get" action="<?= e(url('admin/orders')) ?>">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Order number, email or TXID">
        <select name="status"><option value="">All statuses</option><?php foreach (['pending', 'awaiting_review', 'paid', 'partially_paid', 'expired', 'cancelled', 'refunded'] as $s) : ?><option value="<?= $s ?>"<?= $st === $s ? ' selected' : '' ?>><?= e(App\Orders::statusLabel($s)) ?></option><?php endforeach; ?></select>
        <button class="btn btn-primary btn-sm">Filter</button>
    </form>
    <div class="t-wrap"><table class="a-table">
        <thead><tr><th>Order</th><th>Customer</th><th>Plan</th><th>Type</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr></thead>
        <tbody>
        <?php if (!$orders) : ?><tr><td colspan="8" class="muted">No orders found.</td></tr><?php endif; ?>
        <?php foreach ($orders as $o) : ?><tr>
            <td><a href="<?= e(url('admin/orders/' . $o['number'])) ?>"><strong><?= e($o['number']) ?></strong></a></td>
            <td><?= e($o['uname']) ?><small class="muted d-block"><?= e($o['email']) ?></small></td>
            <td><?= e(json_decode($o['plan_snapshot'], true)['name'] ?? '') ?></td>
            <td><?= $o['purpose'] === 'renew' ? 'Renewal' : 'New' ?></td>
            <td><?= e(money($o['amount'], $o['currency'])) ?></td>
            <td><?= e($o['gateway']) ?></td>
            <td><?php include __DIR__ . '/../partials/order-status.php'; ?></td>
            <td><?= e(fmt_date($o['created_at'], true)) ?></td>
        </tr><?php endforeach; ?>
        </tbody>
    </table></div>
    <?php if ($pages > 1) : ?><nav class="pager"><?php for ($i = 1; $i <= $pages; $i++) : ?><a href="<?= e(url('admin/orders?' . http_build_query(['status' => $st, 'q' => $q, 'page' => $i]))) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
</section>
