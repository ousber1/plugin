<?php
/**
 * Hero "Diaporama boutique" (v3.6): light background, large serif title on the left and a product photo on the right,
 * one slide per product (arrows, dots, swipe). The first slide carries your hero texts and buttons; the next ones
 * show real products of the catalogue (category, title, short description, link). Var: $hs
 */
$items = \App\Services\HeroStudio::products(4);
$slides = [];
foreach ($items as $i => $p) {
    $url = route('product.show', ['slug' => $p['slug']]);
    $slides[] = $i === 0
        ? ['eyebrow' => $hs['eyebrow'], 'title' => $hs['title'], 'text' => $hs['subtitle'], 'btn' => $hs['btn1_label'], 'url' => $hs['btn1_url'], 'img' => (string) ($hs['image'] ?: $p['main_image']), 'alt' => (string) $p['title'], 'link' => $url, 'first' => true]
        : ['eyebrow' => (string) ($p['category_name'] ?? ''), 'title' => (string) $p['title'], 'text' => \App\Helpers\Str::limit((string) ($p['short_description'] ?? ''), 150), 'btn' => __('hero.slide_cta'), 'url' => $url, 'img' => (string) $p['main_image'], 'alt' => (string) $p['title'], 'link' => $url, 'first' => false];
}
if ($slides === []) {
    $slides[] = ['eyebrow' => $hs['eyebrow'], 'title' => $hs['title'], 'text' => $hs['subtitle'], 'btn' => $hs['btn1_label'], 'url' => $hs['btn1_url'], 'img' => $hs['image'], 'alt' => '', 'link' => $hs['btn1_url'], 'first' => true];
}
$arrow = is_rtl() ? 'left' : 'right';
?>
<section <?= $this->insert('storefront/sections/home/hero_styles/_attrs', ['hs' => $hs, 'extra' => 'hs-slides-wrap']) ?>>
    <div class="container hs-inner">
        <div class="hs-slides pb-slides" data-pb-slides data-autoplay="<?= $hs['animate'] ? 6500 : 0 ?>" aria-roledescription="carousel">
            <?php foreach ($slides as $i => $s): ?>
                <div class="pb-slide-item hs-slide<?= $i === 0 ? ' is-active' : '' ?>" role="group" aria-roledescription="slide" aria-label="<?= $i + 1 ?> / <?= count($slides) ?>"<?= $i === 0 ? '' : ' aria-hidden="true"' ?>>
                    <div class="hs-slide-text">
                        <?php if ($s['eyebrow'] !== ''): ?><p class="hs-eyebrow"><?= e($s['eyebrow']) ?></p><?php endif; ?>
                        <?php if ($s['first']): ?>
                            <h1 class="hs-title"><?= \App\Services\HeroStudio::titleHtml($s['title']) ?> <i class="bi bi-heart hs-heart" aria-hidden="true"></i></h1>
                        <?php else: ?>
                            <p class="hs-title"><?= e($s['title']) ?></p>
                        <?php endif; ?>
                        <?php if ($s['text'] !== ''): ?><p class="hs-sub"><?= e($s['text']) ?></p><?php endif; ?>
                        <div class="hs-ctas">
                            <?php if ($s['btn'] !== ''): ?><a class="btn hs-btn-main btn-lg" href="<?= e($s['url']) ?>"<?= $i === 0 ? '' : ' tabindex="-1"' ?>><?php if ($s['first']): ?><i class="bi bi-gift" aria-hidden="true"></i> <?= e($s['btn']) ?><?php else: ?><?= e($s['btn']) ?> <i class="bi bi-arrow-<?= $arrow ?>" aria-hidden="true"></i><?php endif; ?></a><?php endif; ?>
                            <?php if ($s['first'] && $hs['btn2_label'] !== ''): ?><a class="btn hs-btn-ghost btn-lg" href="<?= e($hs['btn2_url']) ?>"><?= e($hs['btn2_label']) ?></a><?php endif; ?>
                        </div>
                        <?php if ($s['first'] && $hs['points'] !== []): ?>
                            <ul class="hs-slide-points">
                                <?php foreach ($hs['points'] as $k => $pt): ?><li><i class="bi bi-<?= ['gem', 'images', 'truck'][$k] ?? 'check2' ?>" aria-hidden="true"></i><span><?= e($pt) ?></span></li><?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($s['first'] && $hs['show_rating'] && $hs['rating']['count'] > 0): ?>
                            <p class="hs-slide-rating"><span class="hs-stars" aria-hidden="true"><?= str_repeat('<i class="bi bi-star-fill"></i>', (int) round($hs['rating']['avg'])) ?></span><?= e(__('hero.rating', ['avg' => number_format((float) $hs['rating']['avg'], 1, locale() === 'fr' ? ',' : '.', ''), 'count' => $hs['rating']['count']])) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($s['img'] !== ''): ?>
                        <a class="hs-slide-art" href="<?= e($s['link']) ?>" tabindex="-1" aria-hidden="true"><img src="<?= e(upload_url($s['img'])) ?>" alt="<?= e($s['alt']) ?>" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async"></a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if (count($slides) > 1): ?>
                <button type="button" class="pb-slides-nav prev" data-dir="-1" aria-label="<?= e(__('pb.previous')) ?>"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="pb-slides-nav next" data-dir="1" aria-label="<?= e(__('pb.next')) ?>"><i class="bi bi-chevron-right"></i></button>
                <div class="pb-slides-dots"><?php foreach ($slides as $i => $s): ?><button type="button" class="<?= $i === 0 ? 'active' : '' ?>" data-go="<?= $i ?>" aria-label="<?= e(__('pb.slide_n', ['n' => $i + 1])) ?>"></button><?php endforeach; ?></div>
            <?php endif; ?>
        </div>
    </div>
</section>
