<?php
/**
 * v2.6 countdown bar (Apparence → Widgets): text + time left until the end date, optional link. Hidden once ended.
 */
$cd = \App\Services\Marketing\Widgets::countdown();
if ($cd === null) {
    return;
}
$left = $cd['end'] - time();
$parts = ['d' => intdiv($left, 86400), 'h' => intdiv($left % 86400, 3600), 'm' => intdiv($left % 3600, 60), 's' => $left % 60];
?>
<div class="countdown-bar" data-cd-bar="<?= (int) $cd['end'] ?>" data-now="<?= time() ?>" role="region" aria-label="<?= e(__('widgets.countdown')) ?>">
    <div class="container">
        <span class="cd-text"><i class="bi bi-lightning-charge-fill me-1" aria-hidden="true"></i><?= e($cd['text']) ?></span>
        <span class="cd-clock" dir="ltr" aria-label="<?= e(__('widgets.time_left')) ?>">
            <?php foreach ($parts as $k => $v): if ($k === 'd' && $v === 0) continue; ?>
                <span class="cd-unit"><b data-cd="<?= $k ?>"><?= str_pad((string) $v, 2, '0', STR_PAD_LEFT) ?></b><small><?= e(__('widgets.unit_' . $k)) ?></small></span>
            <?php endforeach; ?>
        </span>
        <?php if ($cd['link'] !== ''): ?><a class="cd-link" href="<?= e(\App\Services\PageBuilder\Markup::href($cd['link'])) ?>"<?= str_starts_with($cd['link'], 'https://') ? ' target="_blank" rel="noopener"' : '' ?>><?= e(__('widgets.countdown_cta')) ?> <i class="bi bi-arrow-right-short rtl-flip"></i></a><?php endif; ?>
    </div>
</div>
