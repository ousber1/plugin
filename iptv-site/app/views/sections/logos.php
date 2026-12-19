<?php defined('APP') || exit; $items = array_values(array_filter($d['items'] ?? [], static fn($i) => ($i['name'] ?? '') !== '' || ($i['image'] ?? '') !== '')); ?>
<section<?= $attrs ?>><div class="wrap">
    <?php if ($d['title'] !== '') : ?><p class="logos-title"><?= e($d['title']) ?></p><?php endif; ?>
    <div class="logos<?= !empty($d['marquee']) ? ' marquee' : '' ?>"><div class="logos-track">
        <?php foreach (!empty($d['marquee']) ? [0, 1] : [0] as $rep) : foreach ($items as $i) : ?>
            <span class="logo-item"<?= $rep ? ' aria-hidden="true"' : '' ?>><?php if ($i['image'] !== '') : ?><img src="<?= e(App\Builder::img($i['image'])) ?>" alt="<?= $rep ? '' : e($i['name']) ?>" loading="lazy" height="40"><?php else : ?><?= e($i['name']) ?><?php endif; ?></span>
        <?php endforeach; endforeach; ?>
    </div></div>
    <?php if ($d['note'] !== '') : ?><p class="logos-note"><?= e($d['note']) ?></p><?php endif; ?>
</div></section>
