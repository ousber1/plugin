<?php defined('APP') || exit;
$monthly = (float) $plan['price'] / max(1, (int) $plan['months']);
$gwIcons = ['nowpayments' => 'globe', 'btcpay' => 'bolt', 'manual' => 'card'];
$sel = $target !== '' ? $target : 'new';
$ok = is_array($promo ?? null);
$total = $ok ? $promo['amount'] : (float) $plan['price'];
?>
<ol class="stepper"><li class="done"><span>1</span> Choose plan</li><li class="cur"><span>2</span> Details & payment</li><li><span>3</span> Activation</li></ol>
<div class="checkout">
    <form class="card form" method="post" action="<?= e(url('checkout/' . $plan['slug'])) ?>" data-checkout>
        <?= App\Csrf::field() ?>
        <h1 class="h2">Checkout</h1>
        <fieldset>
            <legend>What is this for?</legend>
            <label class="opt"><input type="radio" name="target" value="new"<?= $sel === 'new' ? ' checked' : '' ?>><span><strong>A new account</strong><small>Get new login details</small></span></label>
            <?php foreach ($renewable as $r) : ?>
                <label class="opt"><input type="radio" name="target" value="<?= (int) $r['id'] ?>"<?= $sel === (string) $r['id'] ? ' checked' : '' ?>><span><strong>Renew “<?= e($r['nickname']) ?>”</strong><small>Expires <?= e(fmt_date($r['expires_at'])) ?> · keeps the same login</small></span></label>
            <?php endforeach; ?>
            <label class="opt"><input type="radio" name="target" value="gift"<?= $sel === 'gift' ? ' checked' : '' ?>><span><strong>As a gift</strong><small>You get a single-use code to give to someone</small></span></label>
        </fieldset>
        <label data-gift-only<?= $sel === 'gift' ? '' : ' hidden' ?>>Send the code to <small class="muted">(optional email)</small><input type="email" name="gift_email" maxlength="190" placeholder="friend@example.com"></label>
        <label data-new-only>Account name <small class="muted">(optional)</small><input name="nickname" maxlength="80" placeholder="e.g. Living room TV"></label>
        <fieldset>
            <legend>Payment method</legend>
            <?php if (!$gateways) : ?><p class="alert alert-warn">Payments are not available right now. Please contact support.</p><?php endif; ?>
            <?php $i = 0; foreach ($gateways as $k => $label) : ?>
                <label class="opt"><input type="radio" name="gateway" value="<?= e($k) ?>" required<?= $i++ ? '' : ' checked' ?>><span class="opt-ic"><?= icon($gwIcons[$k] ?? 'card', 20) ?></span><span><strong><?= e(strtok($label, '—')) ?></strong><?php if (str_contains($label, '—')) : ?><small><?= e(trim(substr($label, strpos($label, '—') + 3))) ?></small><?php endif; ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <?php if ($ok) : ?><input type="hidden" name="coupon" value="<?= e($code) ?>"><?php endif; ?>
        <p class="muted small">By paying you agree to our <a href="<?= e(url('terms')) ?>" target="_blank">Terms</a> and <a href="<?= e(url('refund-policy')) ?>" target="_blank">Refund Policy</a>. This is a one-time payment; nothing renews automatically.</p>
        <button class="btn btn-primary btn-lg btn-block"<?= $gateways ? '' : ' disabled' ?>><?= icon('lock', 18) ?> Pay <?= e(money($total)) ?></button>
    </form>
    <aside class="card summary">
        <h2>Order summary</h2>
        <div class="sum-plan"><span class="sub-ic"><?= icon('tv', 22) ?></span><div><strong><?= e($plan['name']) ?></strong><small class="muted"><?= (int) $plan['months'] ?> month<?= (int) $plan['months'] > 1 ? 's' : '' ?> · <?= (int) $plan['connections'] ?> connection<?= (int) $plan['connections'] > 1 ? 's' : '' ?></small></div></div>
        <dl><div><dt>Price</dt><dd><?= e(money($plan['price'])) ?></dd></div><?php if ((int) $plan['months'] > 1) : ?><div><dt>Per month</dt><dd><?= e(money($monthly)) ?></dd></div><?php endif; ?><?php if ($ok) : ?><div class="disc"><dt>Promo <?= e($code) ?></dt><dd>−<?= e(money($promo['discount'])) ?></dd></div><?php endif; ?><div class="total"><dt>Total</dt><dd><?= e(money($total)) ?></dd></div></dl>
        <form class="promo" method="get" action="<?= e(url('checkout/' . $plan['slug'])) ?>">
            <?php if ($target === 'gift') : ?><input type="hidden" name="gift" value="1"><?php elseif ($target !== '') : ?><input type="hidden" name="renew" value="<?= e($target) ?>"><?php endif; ?>
            <label for="promo-code" class="small">Promo code</label>
            <div class="promo-row"><input id="promo-code" name="coupon" value="<?= e($code ?? '') ?>" maxlength="40" placeholder="Enter code" autocomplete="off"><button class="btn btn-ghost btn-sm">Apply</button></div>
            <?php if (is_string($promo ?? null)) : ?><p class="promo-msg bad"><?= e($promo) ?></p><?php elseif ($ok) : ?><p class="promo-msg good">Code applied: you save <?= e(money($promo['discount'])) ?>.</p><?php endif; ?>
        </form>
        <ul class="checks small"><li>Activated automatically after payment</li><li>No automatic renewal</li><li>Setup guides for every device</li></ul>
        <a class="link" href="<?= e(url('account/plans')) ?>">← Change plan</a>
    </aside>
</div>
