<?php defined('APP') || exit;
$snap = json_decode($order['plan_snapshot'], true) ?: [];
$st = $order['status'];
$jobState = $job['state'] ?? null;
$done = $st === 'paid' && $jobState === 'succeeded';
$step = $st === 'paid' ? 3 : 2;
?>
<ol class="stepper"><li class="done"><span>1</span> Choose plan</li><li class="<?= $step > 2 ? 'done' : 'cur' ?>"><span>2</span> Payment</li><li class="<?= $done ? 'done' : ($step === 3 ? 'cur' : '') ?>"><span>3</span> Activation</li></ol>
<div class="checkout" data-order-status="<?= e(url('order/' . $order['number'] . '/status')) ?>" data-state="<?= e($st . '|' . ($jobState ?? '')) ?>">
    <section class="card">
        <div class="card-head"><h1 class="h2">Order <?= e($order['number']) ?></h1><?php $o = $order; include __DIR__ . '/../partials/order-status.php'; ?></div>
        <?php if ($done) : ?>
            <div class="result ok"><?= icon('check', 36) ?><h2>Your account is active!</h2><p>Your login details are ready<?= $sub && $sub['expires_at'] ? ' — valid until ' . e(fmt_date($sub['expires_at'])) : '' ?>.</p><a class="btn btn-primary" href="<?= e(url('account/subscriptions')) ?>">View login details</a> <a class="btn btn-ghost" href="<?= e(url('account/devices')) ?>">Setup guides</a></div>
        <?php elseif ($st === 'paid') : ?>
            <div class="result info"><span class="spinner"></span><h2>Payment confirmed — activating</h2><p><?= $jobState === 'needs_review' ? 'Our team is finishing your activation. You will receive an email when it is ready.' : 'Your account is being created. This page updates automatically.' ?></p></div>
        <?php elseif ($st === 'awaiting_review') : ?>
            <div class="result info"><span class="spinner"></span><h2>We are verifying your payment</h2><p>This page updates automatically. You will also get an email.</p></div>
        <?php elseif ($st === 'pending' && $order['gateway'] === 'manual') : ?>
            <h2>Send <?= e(money($order['amount'], $order['currency'])) ?> in crypto</h2>
            <p class="muted"><?= e(setting('manual_note')) ?></p>
            <div class="wallets">
                <?php foreach ($wallets as [$label, $addr]) : ?>
                    <div class="wallet"><small><?= e($label) ?></small><div class="copy-field"><input readonly value="<?= e($addr) ?>" aria-label="<?= e($label) ?> address"><button class="btn btn-gold btn-sm" type="button" data-copy><?= icon('copy', 16) ?> Copy</button></div></div>
                <?php endforeach; ?>
            </div>
            <form class="form mt" method="post" action="<?= e(url('order/' . $order['number'] . '/txid')) ?>">
                <?= App\Csrf::field() ?>
                <div class="row2">
                    <label>Coin / network<select name="coin"><?php foreach ($wallets as [$label]) : ?><option><?= e($label) ?></option><?php endforeach; ?></select></label>
                    <label>Transaction ID (TXID)<input name="txid" required minlength="10" maxlength="140" autocomplete="off"></label>
                </div>
                <button class="btn btn-primary">I have paid — submit TXID</button>
            </form>
        <?php elseif ($st === 'pending') : ?>
            <div class="result info"><?= icon('lock', 34) ?><h2>Waiting for your payment</h2><p>Complete the payment on the secure crypto checkout. Once the network confirms it, your account activates automatically. This page updates by itself.</p>
                <form method="post" action="<?= e(url('order/' . $order['number'] . '/pay')) ?>"><?= App\Csrf::field() ?><button class="btn btn-primary btn-lg">Open payment page</button></form></div>
        <?php elseif ($st === 'partially_paid') : ?>
            <div class="result warn"><?= icon('shield', 34) ?><h2>Partial payment received</h2><p>The amount received is less than the order total. Please contact support with your order number.</p><a class="btn btn-primary" href="<?= e(url('account/support')) ?>">Contact support</a></div>
        <?php else : ?>
            <div class="result muted"><?= icon('clock', 34) ?><h2>This order is <?= e(strtolower(App\Orders::statusLabel($st))) ?></h2><p>No payment is expected. You can start a new order any time.</p><a class="btn btn-primary" href="<?= e(url('account/plans')) ?>">Choose a plan</a></div>
        <?php endif; ?>
    </section>
    <aside class="card summary">
        <h2>Summary</h2>
        <dl>
            <div><dt>Plan</dt><dd><?= e($snap['name'] ?? '') ?></dd></div>
            <div><dt>Duration</dt><dd><?= (int) ($snap['months'] ?? 0) ?> month(s)</dd></div>
            <div><dt>Type</dt><dd><?= $order['purpose'] === 'renew' ? 'Renewal' . ($sub ? ' of “' . e($sub['nickname']) . '”' : '') : e(purpose_label($order['purpose'])) ?></dd></div>
            <div><dt>Method</dt><dd><?= e(['nowpayments' => 'Crypto', 'btcpay' => 'Bitcoin / Lightning', 'manual' => 'Wallet transfer'][$order['gateway']] ?? $order['gateway']) ?></dd></div>
            <div><dt>Date</dt><dd><?= e(fmt_date($order['created_at'], true)) ?></dd></div>
            <?php if ($order['txid']) : ?><div><dt>TXID</dt><dd class="mono"><?= e(substr($order['txid'], 0, 10)) ?>…</dd></div><?php endif; ?>
            <div class="total"><dt>Total</dt><dd><?= e(money($order['amount'], $order['currency'])) ?></dd></div>
        </dl>
        <a class="link" href="<?= e(url('account/orders')) ?>">← All transactions</a>
    </aside>
</div>
