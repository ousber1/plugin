<?php
/** Hero "Mosaïque": text and four category tiles (the shop's real categories). Var: $hs */
$cats = \App\Services\HeroStudio::categories(4);
?>
<section <?= $this->insert('storefront/sections/home/hero_styles/_attrs', ['hs' => $hs]) ?>>
    <div class="container hs-inner">
        <div class="row align-items-center g-5">
            <div class="col-lg-5"><?= $this->insert('storefront/sections/home/hero_styles/_text', ['hs' => $hs]) ?></div>
            <div class="col-lg-7">
                <div class="hs-mosaic-grid hs-count-<?= count($cats) ?>">
                    <?php foreach ($cats as $i => $c): ?>
                        <a class="hs-tile hs-rise" style="--d:<?= $i + 2 ?>" href="<?= e(route('shop.category', ['slug' => $c['slug']])) ?>">
                            <img src="<?= e(upload_url((string) $c['image'])) ?>" alt="" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async">
                            <span class="hs-tile-label"><strong><?= e($c['name']) ?></strong><small><?= e(__('hero.n_products', ['n' => (int) $c['product_count']])) ?></small></span>
                            <i class="bi bi-arrow-up-<?= is_rtl() ? 'left' : 'right' ?> hs-tile-go" aria-hidden="true"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>
