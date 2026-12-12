<?php
/** Hero "Cadeaux": centred text with a search bar and product photos floating around. Var: $hs */
$items = \App\Services\HeroStudio::products(6);
$hs['align'] = 'center';
?>
<section <?= $this->insert('storefront/sections/home/hero_styles/_attrs', ['hs' => $hs]) ?>>
    <div class="hs-orbit" aria-hidden="true">
        <?php foreach ($items as $i => $p): ?>
            <span class="hs-bubble hs-b<?= $i + 1 ?>" style="--i:<?= $i ?>"><img src="<?= e(upload_url((string) $p['main_image'])) ?>" alt="" loading="<?= $i < 2 ? 'eager' : 'lazy' ?>" decoding="async"></span>
        <?php endforeach; ?>
    </div>
    <div class="container hs-inner hs-narrow"><?= $this->insert('storefront/sections/home/hero_styles/_text', ['hs' => $hs]) ?></div>
    <?php if ($items !== []): ?>
        <div class="hs-chips container">
            <?php foreach (array_slice($items, 0, 4) as $p): ?>
                <a class="hs-chip" href="<?= e(route('product.show', ['slug' => $p['slug']])) ?>"><img src="<?= e(upload_url((string) $p['main_image'])) ?>" alt="" loading="lazy" decoding="async"><span><?= e($p['title']) ?></span></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
