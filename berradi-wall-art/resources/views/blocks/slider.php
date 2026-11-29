<?php
/** Block: slideshow of banners (autoplay pauses on hover / focus and for visitors who prefer reduced motion). */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== '' || $i['image'] !== ''));
if ($items === []) {
    return;
}
?>
<div class="pb-slides pb-h-<?= e($d['height']) ?>" data-pb-slides data-autoplay="<?= $d['autoplay'] ? (int) $d['interval'] * 1000 : 0 ?>" style="--pb-hero-overlay:<?= (int) $d['overlay'] / 100 ?>" aria-roledescription="carousel">
    <?php foreach ($items as $i => $it): ?>
        <div class="pb-slide-item<?= $i === 0 ? ' is-active' : '' ?>" role="group" aria-roledescription="slide" aria-label="<?= $i + 1 ?> / <?= count($items) ?>"<?= $i === 0 ? '' : ' aria-hidden="true"' ?>>
            <?php if ($it['image'] !== ''): ?>
                <picture class="pb-hero-bg">
                    <?php if ($it['mobile_image'] !== ''): ?><source media="(max-width: 767px)" srcset="<?= e(upload_url($it['mobile_image'])) ?>"><?php endif; ?>
                    <img src="<?= e(upload_url($it['image'])) ?>" alt="" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?>>
                </picture>
                <span class="pb-hero-shade"></span>
            <?php endif; ?>
            <div class="container pb-hero-inner">
                <div class="pb-hero-text">
                    <?php if ($it['eyebrow'] !== ''): ?><span class="eyebrow pb-accent-text"><?= e($it['eyebrow']) ?></span><?php endif; ?>
                    <?php if ($it['title'] !== ''): ?><p class="pb-hero-title"><?= e($it['title']) ?></p><?php endif; ?>
                    <?php if ($it['text'] !== ''): ?><p class="pb-hero-lead"><?= nl2br(e($it['text'])) ?></p><?php endif; ?>
                    <?php if ($it['button'] !== '' && $it['url'] !== ''): ?><div class="pb-actions"><a class="btn btn-gold btn-lg" href="<?= e(Markup::href($it['url'])) ?>"<?= $i === 0 ? '' : ' tabindex="-1"' ?>><?= e($it['button']) ?></a></div><?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (count($items) > 1): ?>
        <button type="button" class="pb-slides-nav prev" data-dir="-1" aria-label="<?= e(__('pb.previous')) ?>"><i class="bi bi-chevron-left"></i></button>
        <button type="button" class="pb-slides-nav next" data-dir="1" aria-label="<?= e(__('pb.next')) ?>"><i class="bi bi-chevron-right"></i></button>
        <div class="pb-slides-dots"><?php foreach ($items as $i => $it): ?><button type="button" class="<?= $i === 0 ? 'active' : '' ?>" data-go="<?= $i ?>" aria-label="<?= e(__('pb.slide_n', ['n' => $i + 1])) ?>"></button><?php endforeach; ?></div>
    <?php endif; ?>
</div>
