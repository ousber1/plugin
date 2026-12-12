<?php
/** Block (v3.0): large scrolling words in the display font (still for visitors who prefer reduced motion). */
$items = array_values(array_filter($d['items'], fn ($i) => $i['text'] !== ''));
if ($items === []) {
    return;
}
$row = '';
foreach ($items as $it) {
    $row .= '<span class="pb-bigmq-item">' . e($it['text']) . '</span><span class="pb-bigmq-sep">✦</span>';
}
?>
<div class="pb-marquee pb-bigmq speed-<?= e($d['speed']) ?><?= $d['outline'] ? ' is-outline' : '' ?>" aria-label="<?= e(implode(' · ', array_column($items, 'text'))) ?>">
    <div class="pb-mq-track" aria-hidden="true"><div class="pb-mq-group"><?= $row . $row ?></div><div class="pb-mq-group"><?= $row . $row ?></div></div>
</div>
