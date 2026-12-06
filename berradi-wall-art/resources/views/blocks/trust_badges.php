<?php
/** Block (v2.9): compact row of reassurance badges. */
$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== ''));
if ($items === []) {
    return;
}
?>
<ul class="pb-badges is-<?= e($d['look']) ?>">
    <?php foreach ($items as $it): ?>
        <li><i class="bi bi-<?= e($it['icon']) ?> pb-accent-text" aria-hidden="true"></i><span><strong><?= e($it['title']) ?></strong><?php if ($it['text'] !== ''): ?><small><?= e($it['text']) ?></small><?php endif; ?></span></li>
    <?php endforeach; ?>
</ul>
