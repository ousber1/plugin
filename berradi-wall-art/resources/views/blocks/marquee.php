<?php
/** Block: scrolling text band (pauses on hover, still for visitors who prefer reduced motion). */
$items = array_values(array_filter($d['items'], fn ($i) => $i['text'] !== ''));
if ($items === []) {
    return;
}
$row = '';
foreach ($items as $it) {
    $row .= '<span class="pb-mq-item"><i class="bi bi-' . e($it['icon']) . '"></i>' . e($it['text']) . '</span>';
}
?>
<div class="pb-marquee speed-<?= e($d['speed']) ?>" aria-label="<?= e(implode(' · ', array_column($items, 'text'))) ?>">
    <div class="pb-mq-track" aria-hidden="true"><div class="pb-mq-group"><?= $row . $row ?></div><div class="pb-mq-group"><?= $row . $row ?></div></div>
</div>
