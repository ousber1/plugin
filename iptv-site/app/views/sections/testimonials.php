<?php defined('APP') || exit; ?>
<section<?= $attrs ?>><div class="wrap">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <div class="tgrid">
        <?php foreach ($d['items'] ?? [] as $t) : $r = max(1, min(5, (int) ($t['rating'] ?: 5))); ?>
        <figure class="tcard">
            <div class="stars" aria-label="<?= $r ?> out of 5 stars"><?= str_repeat('★', $r) ?><span><?= str_repeat('★', 5 - $r) ?></span></div>
            <blockquote>“<?= e($t['quote']) ?>”</blockquote>
            <figcaption><span class="tav"><?= e(mb_strtoupper(mb_substr((string) $t['name'], 0, 1))) ?></span><span><strong><?= e($t['name']) ?></strong><?php if ($t['meta'] !== '') : ?><small><?= e($t['meta']) ?></small><?php endif; ?></span></figcaption>
        </figure>
        <?php endforeach; ?>
    </div>
</div></section>
