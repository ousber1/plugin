<?php
/** Block: call-to-action banner (optional promo code to copy). */
use App\Services\PageBuilder\Markup;
?>
<div class="pb-cta<?= $d['image'] !== '' ? ' has-image' : '' ?>">
    <?php if ($d['image'] === ''): ?><span class="pb-cta-badge" aria-hidden="true"><i class="bi bi-gift"></i></span><?php endif; ?>
    <div class="pb-cta-text">
        <?php if ($d['eyebrow'] !== ''): ?><span class="eyebrow"><?= e($d['eyebrow']) ?></span><?php endif; ?>
        <?php if ($d['title'] !== ''): ?><h2 class="pb-cta-title"><?= \App\Services\HeroStudio::titleHtml($d['title']) ?></h2><?php endif; ?>
        <?php if ($d['text'] !== ''): ?><p class="mb-0"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
        <?php $pts = array_values(array_filter(array_map('trim', explode("\n", (string) ($d['points'] ?? ''))), fn ($l) => $l !== '')); ?>
        <?php if ($pts !== []): ?>
            <ul class="pb-cta-points">
                <?php foreach (array_slice($pts, 0, 4) as $k => $pt): ?><li><i class="bi bi-<?= ['images', 'fonts', 'palette', 'stars'][$k] ?>" aria-hidden="true"></i><span><?= e($pt) ?></span></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <div class="pb-cta-actions">
        <?php if ($d['code'] !== ''): ?>
            <button type="button" class="pb-code" data-pb-copy="<?= e($d['code']) ?>" title="<?= e(__('pb.copy_code')) ?>"><i class="bi bi-ticket-perforated"></i> <?= e($d['code']) ?> <span class="visually-hidden"><?= e(__('pb.copy_code')) ?></span></button>
        <?php endif; ?>
        <?php if ($d['button'] !== '' && $d['url'] !== ''): ?><a class="btn btn-bwa btn-lg" href="<?= e(Markup::href($d['url'])) ?>"><?= e($d['button']) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?> pb-cta-arrow" aria-hidden="true"></i></a><?php endif; ?>
    </div>
    <?php if ($d['image'] !== ''): ?><img class="pb-cta-img" src="<?= e(upload_url($d['image'])) ?>" alt="" loading="lazy"><?php endif; ?>
</div>
