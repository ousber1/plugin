<?php
/** v2.3 shop-wide strip during the countdown of the nearest occasion (Marketing → Occasions & saisons). */
if (!\App\Core\App::instance()->isInstalled()) {
    return;
}
$oc = \App\Services\Catalog\Occasions::upcoming();
if ($oc === null) {
    return;
}
use App\Services\Catalog\Occasions;
?>
<div class="occasion-strip" role="region" aria-label="<?= e($oc['name']) ?>">
    <div class="container">
        <i class="bi bi-<?= e((string) $oc['icon']) ?>" aria-hidden="true"></i>
        <span><strong><?= e($oc['name']) ?></strong> · <?= e($oc['days_left'] === 0 ? __('occasions.today') : __('occasions.in_days', ['n' => $oc['days_left']])) ?></span>
        <span class="os-deadline"><?= e(__('occasions.order_before', ['date' => Occasions::fmt($oc['deadline'])])) ?>
            <span class="os-count" data-countdown="<?= e($oc['deadline']->format('Y-m-d') . 'T23:59:59') ?>" data-d="<?= e(__('occasions.d')) ?>" data-h="<?= e(__('occasions.h')) ?>" data-m="<?= e(__('occasions.m')) ?>"></span></span>
        <a href="<?= e($oc['url']) ?>"><?= e(__('occasions.see_gifts')) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?>"></i></a>
    </div>
</div>
