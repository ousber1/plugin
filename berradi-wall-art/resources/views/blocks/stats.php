<?php
/** Block: key figures entered by the owner. */
$items = array_values(array_filter($d['items'], fn ($i) => $i['value'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-stats">
    <?php foreach ($items as $it): ?>
        <div class="pb-stat"><strong class="pb-accent-text"><?= e($it['value']) ?></strong><span><?= e($it['label']) ?></span></div>
    <?php endforeach; ?>
</div>
