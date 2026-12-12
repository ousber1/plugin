<?php
/** Hero "Mur vivant": a living-room wall whose frame changes artwork every few seconds. Var: $hs */
$items = \App\Services\HeroStudio::products(5);
?>
<section <?= $this->insert('storefront/sections/home/hero_styles/_attrs', ['hs' => $hs]) ?>>
    <div class="container hs-inner">
        <div class="row align-items-center g-5">
            <div class="col-lg-5"><?= $this->insert('storefront/sections/home/hero_styles/_text', ['hs' => $hs]) ?></div>
            <div class="col-lg-7">
                <div class="hs-room">
                    <div class="hs-room-light" aria-hidden="true"></div>
                    <div class="hs-wallframe" data-hs-cycle>
                        <?php foreach ($items as $i => $p): ?>
                            <a class="hs-slide<?= $i === 0 ? ' is-on' : '' ?>" href="<?= e(route('product.show', ['slug' => $p['slug']])) ?>" <?= $i > 0 ? 'tabindex="-1" aria-hidden="true"' : '' ?>>
                                <img src="<?= e(upload_url((string) $p['main_image'])) ?>" alt="<?= e($p['title']) ?>" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async">
                                <span class="hs-caption"><?= e($p['title']) ?> · <?= e(money((string) $p['display_price'])) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <div class="hs-console" aria-hidden="true"><span class="hs-vase"></span><span class="hs-books"></span></div>
                    <div class="hs-floor" aria-hidden="true"></div>
                </div>
            </div>
        </div>
    </div>
</section>
