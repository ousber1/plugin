<?php
/** @var array<string,mixed> $totals */
$ship = $totals['shipping'];
?>
<dl class="totals">
    <div><dt><?= e(__('cart.subtotal')) ?></dt><dd><?= e(money($totals['subtotal'])) ?></dd></div>
    <?php if (isset($totals['discounts'])): ?>
        <?php foreach ($totals['discounts'] as $dl): ?>
            <div class="is-discount"><dt><?= e(match ($dl['kind']) {
                'promotion' => __('promo.line', ['name' => $dl['label']]),
                'bundle' => __('packs.line', ['name' => $dl['label']]),
                'business' => __('b2b.line', ['pct' => $dl['label']]),
                'coupon' => __('cart.discount') . ' (' . $dl['label'] . ')',
                'referral' => __('loyalty.referral_line'),
                'points' => __('loyalty.points_line', ['n' => $dl['label']]),
                'payment' => __('payment_methods.discount_line', ['name' => $dl['label']]),
                default => __('cart.discount'),
            }) ?></dt><dd>−<?= e(money($dl['amount'])) ?></dd></div>
        <?php endforeach; ?>
    <?php elseif (\App\Helpers\Money::toCents($totals['discount']) > 0): ?>
        <div class="is-discount"><dt><?= e(__('cart.discount')) ?><?= $totals['coupon'] ? ' (' . e($totals['coupon']['code']) . ')' : '' ?></dt><dd>−<?= e(money($totals['discount'])) ?></dd></div>
    <?php endif; ?>
    <?php if (\App\Helpers\Money::toCents((string) ($totals['gift_wrap'] ?? '0')) > 0): ?><div><dt><i class="bi bi-gift me-1"></i><?= e(__('gift.wrap_line')) ?></dt><dd><?= e(money((string) $totals['gift_wrap'])) ?></dd></div><?php endif; ?>
    <?php if (\App\Helpers\Money::toCents((string) ($totals['payment_fee'] ?? '0')) > 0): ?><div data-total-fee><dt><i class="bi bi-credit-card me-1"></i><?= e(__('payment_methods.fee_line', ['name' => (string) ($totals['payment_method']['name'] ?? '')])) ?></dt><dd><?= e(money((string) $totals['payment_fee'])) ?></dd></div><?php endif; ?>
    <div><dt><?= e(__('cart.shipping')) ?></dt><dd data-total-shipping><?= $ship === null ? '<span class="text-muted-bwa small">' . e(__('cart.shipping_choose_city')) . '</span>' : ($ship['free'] ? e(__('cart.free')) : e(money($totals['shipping_total']))) ?></dd></div>
    <?php if (\App\Helpers\Money::toCents($totals['tax_total']) > 0): ?>
        <div class="is-tax"><dt><?= e($totals['tax_included'] ? __('cart.tax_included', ['label' => (string) setting('tax_label', 'TVA'), 'rate' => rtrim(rtrim($totals['tax_rate'], '0'), '.')]) : __('cart.tax_added', ['label' => (string) setting('tax_label', 'TVA'), 'rate' => rtrim(rtrim($totals['tax_rate'], '0'), '.')])) ?></dt><dd data-total-tax><?= e(money($totals['tax_total'])) ?></dd></div>
    <?php endif; ?>
    <div class="is-total"><dt><?= e(__('cart.total')) ?></dt><dd data-total-grand><?= e(money($totals['grand_total'])) ?></dd></div>
    <?php if (!empty($totals['gift_card']) && \App\Helpers\Money::toCents((string) $totals['gift_card_amount']) > 0): ?>
        <div class="is-discount"><dt><i class="bi bi-gift me-1"></i><?= e(__('giftcard.paid_with')) ?></dt><dd>−<?= e(money($totals['gift_card_amount'])) ?></dd></div>
        <div class="is-total"><dt><?= e(__('giftcard.to_pay')) ?></dt><dd data-total-to-pay><?= e(money($totals['to_pay'])) ?></dd></div>
    <?php endif; ?>
</dl>
<?php if (!empty($totals['shipping_promotion']) && $ship !== null && $ship['free']): ?><p class="small text-success mb-1"><i class="bi bi-truck me-1"></i><?= e((string) $totals['shipping_promotion']['name']) ?></p><?php endif; ?>
<?php if ($ship !== null): ?>
    <p class="small text-muted-bwa mb-0" data-total-estimate><i class="bi bi-truck me-1"></i><?= e(__('cart.delivery_between', ['min' => format_date($ship['date_min']), 'max' => format_date($ship['date_max'])])) ?></p>
    <?php if (!$ship['free'] && $ship['threshold'] !== null): ?><p class="small text-gold mb-0" data-free-hint><?= e(__('cart.free_from', ['amount' => money($ship['threshold'])])) ?></p><?php endif; ?>
<?php endif; ?>
<?php
// free-shipping progress (Apparence → Widgets)
$threshold = $ship !== null ? $ship['threshold'] : ((string) setting('shipping_free_threshold', '') !== '' ? (string) setting('shipping_free_threshold') : null);
if (\App\Core\App::instance()->isInstalled() && \App\Services\Marketing\Widgets::on('free_shipping_bar') && $threshold !== null && \App\Helpers\Money::toCents((string) $threshold) > 0):
    $goal = \App\Helpers\Money::toCents((string) $threshold);
    $have = max(0, \App\Helpers\Money::toCents($totals['subtotal']) - \App\Helpers\Money::toCents($totals['discount']));
    $left = max(0, $goal - $have);
    $pct = min(100, (int) floor($have * 100 / $goal)); ?>
    <div class="free-ship-bar mt-3" data-free-ship-bar>
        <p class="small mb-1"><?= $left > 0 ? e(__('widgets.free_ship_left', ['amount' => money(\App\Helpers\Money::fromCents($left))])) : '<i class="bi bi-check-circle-fill text-success me-1"></i>' . e(__('widgets.free_ship_done')) ?></p>
        <div class="fsb-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>" aria-label="<?= e(__('widgets.free_ship_progress')) ?>"><span style="width:<?= $pct ?>%"></span></div>
    </div>
<?php endif; ?>
