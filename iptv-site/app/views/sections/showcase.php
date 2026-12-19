<?php defined('APP') || exit; $items = $d['items'] ?? []; $half = (int) ceil(count($items) / 2); ?>
<section<?= $attrs ?>><div class="wrap">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <div class="showcase<?= $d['image'] === '' ? ' no-img' : '' ?>">
        <ul class="sc-col"><?php foreach (array_slice($items, 0, $half) as $it) : ?><li><span class="f-ic"><?= icon($it['icon'] ?: 'star', 20) ?></span><div><h3><?= e($it['title']) ?></h3><p><?= e($it['text']) ?></p></div></li><?php endforeach; ?></ul>
        <?php if ($d['image'] !== '') : ?><figure class="sc-img"><img src="<?= e(App\Builder::img($d['image'])) ?>" alt="<?= e($d['title']) ?>" loading="lazy"></figure><?php endif; ?>
        <ul class="sc-col"><?php foreach (array_slice($items, $half) as $it) : ?><li><span class="f-ic"><?= icon($it['icon'] ?: 'star', 20) ?></span><div><h3><?= e($it['title']) ?></h3><p><?= e($it['text']) ?></p></div></li><?php endforeach; ?></ul>
    </div>
</div></section>
