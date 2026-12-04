<?php
/** Hero "Galerie": text and a floating collage of three framed products, the first with its price tag. Var: $hs */
$items = \App\Services\HeroStudio::products(3);
?>
<section <?= $this->insert('storefront/sections/home/hero_styles/_attrs', ['hs' => $hs]) ?>>
    <div class="hs-glow" aria-hidden="true"></div>
    <div class="container hs-inner">
        <div class="row align-items-center g-5">
            <div class="col-lg-6"><?= $this->insert('storefront/sections/home/hero_styles/_text', ['hs' => $hs]) ?></div>
            <div class="col-lg-6">
                <div class="hs-collage hs-count-<?= count($items) ?>">
                    <?php foreach ($items as $i => $p): ?>
                        <a class="hs-piece hs-piece-<?= $i + 1 ?>" href="<?= e(route('product.show', ['slug' => $p['slug']])) ?>" <?= $i > 0 ? 'tabindex="-1"' : '' ?>>
                            <span class="hs-frame"><img src="<?= e(upload_url((string) $p['main_image'])) ?>" alt="<?= e($p['title']) ?>" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async"></span>
                            <?php if ($i === 0): ?>
                                <span class="hs-tag"><span class="hs-tag-name"><?= e($p['title']) ?></span><strong><?= e(money((string) $p['display_price'])) ?></strong></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                    <?php if ($items === []): ?><div class="hs-piece hs-piece-1"><span class="hs-frame hs-frame-empty"></span></div><?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
