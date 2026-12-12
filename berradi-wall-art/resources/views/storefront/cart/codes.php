<?php
/**
 * Cart summary: one field for coupon / gift card / referral codes, the codes in use, and the loyalty points switch.
 * Vars: $totals, $cart.
 */
$customer = \App\Services\Auth::customer();
$chips = [];
if ($totals['coupon']) {
    $chips[] = ['coupon', 'bi-ticket-perforated', (string) $totals['coupon']['code']];
}
if (!empty($totals['gift_card'])) {
    $chips[] = ['gift', 'bi-gift', __('giftcard.chip', ['code' => substr((string) $totals['gift_card']['code'], -4), 'balance' => money((string) $totals['gift_card']['balance'])])];
}
if (!empty($totals['referral'])) {
    $chips[] = ['referral', 'bi-people', __('loyalty.referral_chip', ['code' => $totals['referral']['code']])];
} elseif (!empty($cart['referral_code'])) {
    $chips[] = ['referral', 'bi-people', __('loyalty.referral_inactive', ['code' => $cart['referral_code']])];
}
$points = null;
if ($customer !== null && \App\Services\Marketing\Loyalty::enabled()) {
    $balance = \App\Services\Marketing\Loyalty::balance((int) $customer['id']);
    $goods = \App\Helpers\Money::toCents($totals['subtotal']);
    foreach ($totals['discounts'] ?? [] as $d) {
        if ($d['kind'] !== 'points') {
            $goods -= \App\Helpers\Money::toCents((string) $d['amount']);
        }
    }
    $can = \App\Services\Marketing\Loyalty::redeemable((int) $customer['id'], max(0, $goods));
    $points = ['balance' => $balance, 'can' => $can, 'on' => !empty($cart['use_points'])];
}
?>
<?php foreach ($chips as [$kind, $icon, $label]): ?>
    <form method="post" action="<?= e(route('cart.coupon')) ?>" class="d-flex justify-content-between align-items-center coupon-applied mb-2">
        <?= csrf_field() ?>
        <span><i class="bi <?= $icon ?> me-1"></i><?= e($label) ?></span>
        <button class="btn btn-link btn-sm p-0" type="submit" name="remove" value="<?= $kind ?>"><?= e(__('cart.remove')) ?></button>
    </form>
<?php endforeach; ?>
<form method="post" action="<?= e(route('cart.coupon')) ?>" class="mb-3">
    <?= csrf_field() ?>
    <label class="<?= !empty($compact) ? 'visually-hidden' : 'form-label' ?>" for="coupon"><?= e(__('cart.code_any')) ?></label>
    <div class="input-group">
        <input class="form-control" id="coupon" name="code" maxlength="50" autocomplete="off" style="text-transform:uppercase" placeholder="<?= e(__('cart.code_any_ph')) ?>">
        <button class="btn <?= !empty($compact) ? 'btn-bwa' : 'btn-outline-bwa' ?>" type="submit"><?= e(__('shop.apply')) ?></button>
    </div>
</form>
<?php if ($points !== null): ?>
    <form method="post" action="<?= e(route('cart.points')) ?>" class="points-box mb-3">
        <?= csrf_field() ?>
        <div class="d-flex justify-content-between align-items-center gap-2">
            <span class="small"><i class="bi bi-stars text-gold me-1"></i><?= e(__('loyalty.cart_balance', ['n' => $points['balance']])) ?></span>
            <?php if ($points['on']): ?>
                <button class="btn btn-link btn-sm p-0" type="submit" name="use" value="0"><?= e(__('loyalty.dont_use')) ?></button>
            <?php elseif ($points['can']['points'] > 0): ?>
                <button class="btn btn-outline-bwa btn-sm" type="submit" name="use" value="1"><?= e(__('loyalty.use', ['n' => $points['can']['points'], 'amount' => money($points['can']['discount'])])) ?></button>
            <?php endif; ?>
        </div>
        <?php if (!$points['on'] && $points['can']['points'] === 0): ?><p class="small text-muted-bwa mb-0 mt-1"><?= e(__('loyalty.min_note', ['n' => (int) setting('loyalty_min_redeem', 100)])) ?></p><?php endif; ?>
    </form>
<?php endif; ?>
