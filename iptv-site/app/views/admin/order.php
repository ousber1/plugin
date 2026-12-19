<?php defined('APP') || exit; $snap = json_decode($order['plan_snapshot'], true) ?: []; $o = $order; ?>
<div class="a-title"><div><h1>Order <?= e($order['number']) ?></h1><p><?php include __DIR__ . '/../partials/order-status.php'; ?></p></div><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/orders')) ?>">← Orders</a></div>
<div class="a-grid">
    <section class="a-card span2">
        <h2>Details</h2>
        <dl class="dl">
            <div><dt>Customer</dt><dd><a href="<?= e(url('admin/customers/' . $cust['id'])) ?>"><?= e($cust['name']) ?></a> · <?= e($cust['email']) ?></dd></div>
            <div><dt>Plan (snapshot)</dt><dd><?= e($snap['name'] ?? '') ?> · <?= (int) ($snap['months'] ?? 0) ?> mo · <?= (int) ($snap['connections'] ?? 1) ?> conn. · package <?= e(($snap['package_id'] ?? '') ?: '—') ?></dd></div>
            <div><dt>Type</dt><dd><?= $order['purpose'] === 'renew' ? 'Renewal of sub #' . (int) $order['subscription_id'] : e(purpose_label($order['purpose'])) ?></dd></div>
            <div><dt>Amount</dt><dd><?= e(money($order['amount'], $order['currency'])) ?></dd></div>
            <div><dt>Gateway</dt><dd><?= e($order['gateway']) ?><?= $order['gateway_ref'] ? ' · ref ' . e($order['gateway_ref']) : '' ?></dd></div>
            <?php if ($order['txid']) : ?><div><dt>TXID</dt><dd class="mono"><?= e($order['manual_coin']) ?> · <?= e($order['txid']) ?></dd></div><?php endif; ?>
            <div><dt>Created</dt><dd><?= e(fmt_date($order['created_at'], true)) ?></dd></div>
            <div><dt>Paid</dt><dd><?= e(fmt_date($order['paid_at'], true)) ?></dd></div>
            <div><dt>Activation</dt><dd><?= $job ? '<a href="' . e(url('admin/jobs/' . $job['id'])) . '">Job #' . (int) $job['id'] . ' — ' . e($job['state']) . '</a>' : 'Not started (starts after payment)' ?></dd></div>
        </dl>
        <h2 class="mt">Payment events</h2>
        <?php if (!$events) : ?><p class="muted">No gateway callbacks received.</p><?php endif; ?>
        <ul class="a-list"><?php foreach ($events as $ev) : ?><li><span class="dot-s <?= $ev['verified'] ? 'ok' : 'warn' ?>"></span><span><strong><?= e($ev['gateway'] . ': ' . $ev['status']) ?></strong><small class="muted"><?= $ev['verified'] ? 'verified with gateway API' : 'not verified' ?> · <?= e(fmt_date($ev['created_at'], true)) ?></small></span></li><?php endforeach; ?></ul>
    </section>
    <section class="a-card">
        <h2>Actions</h2>
        <form method="post" action="<?= e(url('admin/orders/' . $order['number'])) ?>" class="form">
            <?= App\Csrf::field() ?>
            <label>Reason (audit log)<input name="reason" required placeholder="e.g. TXID verified on explorer"></label>
            <?php if (in_array($order['status'], ['pending', 'awaiting_review', 'partially_paid'], true)) : ?>
                <button class="btn btn-primary btn-block" name="do" value="mark_paid" data-confirm="Mark this order as paid and start activation?">Confirm payment & activate</button>
                <button class="btn btn-ghost btn-block" name="do" value="cancel">Cancel order</button>
            <?php endif; ?>
            <?php if ($order['status'] === 'paid') : ?><button class="btn btn-ghost btn-block" name="do" value="refunded" data-confirm="Mark as refunded?">Mark as refunded</button><?php endif; ?>
        </form>
        <p class="muted small">Only confirm a manual payment after checking the transaction on a block explorer: correct address, amount and confirmations.</p>
    </section>
</div>
