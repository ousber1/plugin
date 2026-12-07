<?php
/** Block (v3.1): promotes the shop's gift card page (hidden when gift cards are not available). */
if (!app()->router()->has('gift_card')) {
    return;
}
?>
<div class="pb-giftcard">
    <div class="pb-giftcard-visual" aria-hidden="true">
        <span class="pb-giftcard-card"><span class="brand"><?= e(brand()) ?></span><i class="bi bi-gift"></i><span class="chip"></span></span>
    </div>
    <div class="pb-giftcard-text">
        <?php if ($d['title'] !== ''): ?><h2 class="section-title mb-2"><?= e($d['title']) ?></h2><?php endif; ?>
        <?php if ($d['text'] !== ''): ?><p class="mb-3"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
        <?php if ($d['button'] !== ''): ?><a class="btn btn-bwa" href="<?= e(route('gift_card')) ?>"><?= e($d['button']) ?></a><?php endif; ?>
    </div>
</div>
