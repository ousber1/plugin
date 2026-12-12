<?php
/** Block (v2.9): progress bars with a label and a percentage entered by the owner. */
$items = array_values(array_filter($d['items'], fn ($i) => $i['label'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-2"><?= e($d['title']) ?></h2><?php endif; ?>
<?php if ($d['text'] !== ''): ?><p class="text-muted-bwa mb-4"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
<div class="pb-progress">
    <?php foreach ($items as $it): ?>
        <div class="pb-bar">
            <div class="d-flex justify-content-between small mb-1"><span><?= e($it['label']) ?></span><strong><?= (int) $it['value'] ?> %</strong></div>
            <div class="pb-bar-track" role="progressbar" aria-label="<?= e($it['label']) ?>" aria-valuenow="<?= (int) $it['value'] ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= (int) $it['value'] ?>%"></span></div>
        </div>
    <?php endforeach; ?>
</div>
