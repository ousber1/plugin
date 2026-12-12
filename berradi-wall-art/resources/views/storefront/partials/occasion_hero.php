<?php
/** v2.3 occasion page: countdown and last day to order. Var: $oc (Occasions::state) */
use App\Services\Catalog\Occasions;
?>
<div class="occasion-hero card-bwa">
    <div class="card-body">
        <div class="oh-date"><i class="bi bi-<?= e((string) $oc['icon']) ?>"></i><span><?= e(Occasions::fmt($oc['date'])) ?></span></div>
        <div class="oh-text">
            <p class="h5 mb-1"><?= e($oc['days_left'] === 0 ? __('occasions.today') : __('occasions.in_days', ['n' => $oc['days_left']])) ?></p>
            <?php if ($oc['intro'] !== ''): ?><p class="mb-2"><?= e($oc['intro']) ?></p><?php endif; ?>
            <?php if ($oc['deadline'] !== null): ?>
                <p class="mb-0"><i class="bi bi-truck me-1 text-gold"></i><?= e(__('occasions.order_before_long', ['date' => Occasions::fmt($oc['deadline']), 'event' => $oc['name']])) ?></p>
                <div class="oh-count" data-countdown="<?= e($oc['deadline']->format('Y-m-d') . 'T23:59:59') ?>" data-d="<?= e(__('occasions.d')) ?>" data-h="<?= e(__('occasions.h')) ?>" data-m="<?= e(__('occasions.m')) ?>"></div>
            <?php else: ?>
                <p class="mb-0 text-danger"><i class="bi bi-exclamation-circle me-1"></i><?= e(__('occasions.too_late')) ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>
