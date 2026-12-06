<?php
/** Block (v2.9): a real, currently valid public coupon (Marketing → Coupons) with a copy button. Hidden otherwise. */
$c = $d['code'] !== '' ? \App\Services\Marketing\Widgets::coupon($d['code']) : null;
if ($c === null) {
    return;
}
?>
<div class="pb-coupon">
    <span class="pb-coupon-off pb-accent-text"><?= e($c['label']) ?></span>
    <?php if ($d['title'] !== ''): ?><h2 class="h4 mb-1"><?= e($d['title']) ?></h2><?php endif; ?>
    <?php if ($d['text'] !== ''): ?><p class="mb-3"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
    <div class="pb-coupon-code">
        <code dir="ltr"><?= e($c['code']) ?></code>
        <button type="button" class="btn btn-gold" data-pb-copy="<?= e($c['code']) ?>"><i class="bi bi-clipboard me-1"></i><?= e($d['button'] !== '' ? $d['button'] : __('pb.copy_code')) ?><span class="pb-copied"><?= e(__('pb.code_copied')) ?></span></button>
    </div>
    <?php if ($c['min'] !== '' || $c['ends'] !== ''): ?>
        <p class="small text-muted-bwa mt-2 mb-0">
            <?php if ($c['min'] !== ''): ?><?= e(__('widgets.coupon_min', ['amount' => $c['min']])) ?><?php endif; ?>
            <?php if ($c['min'] !== '' && $c['ends'] !== ''): ?> · <?php endif; ?>
            <?php if ($c['ends'] !== ''): ?><?= e(__('widgets.coupon_until', ['date' => $c['ends']])) ?><?php endif; ?>
        </p>
    <?php endif; ?>
</div>
