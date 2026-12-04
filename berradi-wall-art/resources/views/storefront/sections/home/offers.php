<?php
/** Home section: 11. Special offers. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$promoBanners = \App\Services\CatalogService::banners('promo', 2);
$offers = \App\Services\CatalogService::byFlag('promo', 4);
?>
<?php if ($promoBanners !== [] || $offers !== []): ?>
    <section class="section offers-section">
        <div class="container">
            <?php foreach ($promoBanners as $b): ?>
                <div class="promo-banner mb-4">
                    <?php if (!empty($b['image'])): ?><img src="<?= e(upload_url($b['image'])) ?>" alt="" loading="lazy"><?php endif; ?>
                    <div class="promo-content">
                        <span class="eyebrow text-gold"><?= e(__('home.offers_eyebrow')) ?></span>
                        <h2 class="mt-2"><?= e($b['title']) ?></h2>
                        <?php if (!empty($b['subtitle'])): ?><p><?= e($b['subtitle']) ?></p><?php endif; ?>
                        <?php if (!empty($b['link_url'])): ?><a class="btn btn-gold" href="<?= e($b['link_url']) ?>"><?= e($b['button_text'] ?: __('home.discover')) ?></a><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if ($offers !== []): ?>
                <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('home.offers_eyebrow'), 'title' => __('shop.offers'), 'link' => route('shop.offers')]) ?>
                <?= $this->insert('storefront/partials/product_grid', ['items' => $offers]) ?>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
