<?php
/** Hero "Éditorial": large centred typography and an endless ribbon of products. Var: $hs */
$items = \App\Services\HeroStudio::products(8);
$hs['align'] = 'center';
?>
<section <?= $this->insert('storefront/sections/home/hero_styles/_attrs', ['hs' => $hs]) ?>>
    <div class="container hs-inner hs-narrow"><?= $this->insert('storefront/sections/home/hero_styles/_text', ['hs' => $hs]) ?></div>
    <?php if (count($items) >= 3): ?>
        <div class="hs-marquee" aria-label="<?= e(__('hero.selection')) ?>">
            <div class="hs-track">
                <?php foreach ([0, 1] as $copy): foreach ($items as $p): ?>
                    <a class="hs-card" href="<?= e(route('product.show', ['slug' => $p['slug']])) ?>" <?= $copy ? 'tabindex="-1" aria-hidden="true"' : '' ?>>
                        <img src="<?= e(upload_url((string) $p['main_image'])) ?>" alt="<?= $copy ? '' : e($p['title']) ?>" loading="lazy" decoding="async">
                        <span><?= e($p['title']) ?><strong><?= e(money((string) $p['display_price'])) ?></strong></span>
                    </a>
                <?php endforeach; endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
