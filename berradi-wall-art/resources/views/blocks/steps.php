<?php
/** Block (v2.9): numbered steps of a process (line, cards or circles). */
$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== '' || $i['text'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-2"><?= e($d['title']) ?></h2><?php endif; ?>
<?php if ($d['subtitle'] !== ''): ?><p class="text-muted-bwa mb-4"><?= nl2br(e($d['subtitle'])) ?></p><?php endif; ?>
<ol class="pb-steps is-<?= e($d['look']) ?>" style="--pb-steps:<?= count($items) ?>">
    <?php foreach ($items as $n => $it): ?>
        <li class="pb-step">
            <span class="pb-step-badge"><i class="bi bi-<?= e($it['icon']) ?>" aria-hidden="true"></i><b><?= $n + 1 ?></b></span>
            <?php if ($it['title'] !== ''): ?><h3 class="h6 mb-1"><?= e($it['title']) ?></h3><?php endif; ?>
            <?php if ($it['text'] !== ''): ?><p class="small mb-0"><?= nl2br(e($it['text'])) ?></p><?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>
