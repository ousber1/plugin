<?php
/** Block: countdown to the end of an offer (hidden automatically once finished). */
use App\Services\PageBuilder\Markup;

if ($d['ends_at'] === '') {
    if ($preview) {
        echo '<p class="pb-empty mb-0">' . e(__('pb.countdown_no_date')) . '</p>';
    }
    return;
}
$end = new DateTimeImmutable($d['ends_at']);
?>
<div class="pb-countdown" data-pb-countdown="<?= e($end->format(DATE_ATOM)) ?>">
    <?php if ($d['title'] !== ''): ?><h2 class="pb-cd-title"><?= e($d['title']) ?></h2><?php endif; ?>
    <?php if ($d['text'] !== ''): ?><p class="pb-lead"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
    <div class="pb-cd-clock" aria-live="off">
        <?php foreach (['d' => 'days', 'h' => 'hours', 'm' => 'minutes', 's' => 'seconds'] as $k => $label): ?>
            <span class="pb-cd-unit"><strong data-cd="<?= $k ?>">--</strong><small><?= e(__('pb.cd_' . $label)) ?></small></span>
        <?php endforeach; ?>
    </div>
    <p class="small mt-2 mb-0 opacity-75"><?= e(__('pb.cd_until', ['date' => format_date($end->format('Y-m-d H:i:s'), true)])) ?></p>
    <?php if ($d['button'] !== '' && $d['url'] !== ''): ?><a class="btn btn-gold btn-lg mt-3" href="<?= e(Markup::href($d['url'])) ?>"><?= e($d['button']) ?></a><?php endif; ?>
</div>
