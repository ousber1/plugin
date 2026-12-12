<?php
/** Block: steps / timeline. */
$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<ol class="pb-timeline">
    <?php foreach ($items as $i => $it): ?>
        <li><span class="pb-tl-dot"><?= e($it['label'] !== '' ? $it['label'] : (string) ($i + 1)) ?></span><div><strong><?= e($it['title']) ?></strong><?php if ($it['text'] !== ''): ?><p><?= nl2br(e($it['text'])) ?></p><?php endif; ?></div></li>
    <?php endforeach; ?>
</ol>
