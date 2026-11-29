<?php
/** Block: section heading. */
$tag = in_array($d['tag'], ['h1', 'h2', 'h3'], true) ? $d['tag'] : 'h2';
if ($d['title'] === '' && $d['eyebrow'] === '' && $d['subtitle'] === '') {
    return;
}
?>
<div class="pb-heading pb-size-<?= e($d['size']) ?>">
    <?php if ($d['eyebrow'] !== ''): ?><span class="eyebrow pb-accent-text"><?= e($d['eyebrow']) ?></span><?php endif; ?>
    <?php if ($d['title'] !== ''): ?><<?= $tag ?> class="section-title"><?= e($d['title']) ?></<?= $tag ?>><?php endif; ?>
    <?php if ($d['rule']): ?><hr class="gold-rule"><?php endif; ?>
    <?php if ($d['subtitle'] !== ''): ?><p class="pb-lead"><?= nl2br(e($d['subtitle'])) ?></p><?php endif; ?>
</div>
