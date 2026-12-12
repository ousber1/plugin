<?php
/**
 * Hero "Plein écran": your photo full width with a slow zoom and the text on a glass card.
 * Without your own photo (product photos are too small to fill the screen): the text with a large framed artwork.
 * Var: $hs
 */
$img = $hs['image'];
$first = $img === '' ? (\App\Services\HeroStudio::products(1)[0] ?? null) : null;
?>
<section <?= $this->insert('storefront/sections/home/hero_styles/_attrs', ['hs' => $hs, 'extra' => $img === '' ? 'hs-noimg' : '']) ?>>
    <?php if ($img !== ''): ?>
        <picture class="hs-bgpic" aria-hidden="true">
            <?php if ($hs['image_mobile'] !== ''): ?><source media="(max-width: 767px)" srcset="<?= e(upload_url($hs['image_mobile'])) ?>"><?php endif; ?>
            <img src="<?= e(upload_url($img)) ?>" alt="" fetchpriority="high" decoding="async">
        </picture>
        <div class="hs-shade" aria-hidden="true"></div>
        <div class="container hs-inner">
            <div class="hs-glass"><?= $this->insert('storefront/sections/home/hero_styles/_text', ['hs' => $hs]) ?></div>
        </div>
        <span class="hs-scroll" aria-hidden="true"><span></span></span>
    <?php else: ?>
        <div class="hs-glow" aria-hidden="true"></div>
        <div class="container hs-inner">
            <div class="row align-items-center g-5">
                <div class="<?= $first !== null ? 'col-lg-7' : 'col-lg-9' ?>"><div class="hs-glass"><?= $this->insert('storefront/sections/home/hero_styles/_text', ['hs' => $hs]) ?></div></div>
                <?php if ($first !== null): ?>
                    <div class="col-lg-5">
                        <a class="hs-spot-art" href="<?= e(route('product.show', ['slug' => $first['slug']])) ?>"><img src="<?= e(upload_url((string) $first['main_image'])) ?>" alt="<?= e($first['title']) ?>" fetchpriority="high" decoding="async"></a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
