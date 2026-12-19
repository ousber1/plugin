<?php defined('APP') || exit; ?>
<section<?= $attrs ?>><div class="wrap">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <div class="fgrid cols-<?= e($d['columns']) ?> st-<?= e($d['style']) ?>">
        <?php foreach ($d['items'] ?? [] as $it) : ?>
            <article class="fcard"><span class="f-ic"><?= icon($it['icon'] ?: 'star', 22) ?></span><h3><?= e($it['title']) ?></h3><?php if ($it['text'] !== '') : ?><p><?= nl2br(e($it['text'])) ?></p><?php endif; ?></article>
        <?php endforeach; ?>
    </div>
</div></section>
