<?php
/** Home section: 6. New arrivals. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$newArrivals = \App\Services\CatalogService::byFlag('new', 8, 'newest');
$promoBanners = \App\Services\CatalogService::banners('promo', 2);
$offers = \App\Services\CatalogService::byFlag('promo', 4);
?>
<?php if ($newArrivals !== []): ?>
    <section class="section <?= $promoBanners === [] && $offers === [] ? 'bg-white border-top border-bottom' : '' ?>">
        <div class="container">
            <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('home.new_eyebrow'), 'title' => __('shop.new_arrivals'), 'link' => route('shop.new')]) ?>
            <?= $this->insert('storefront/partials/product_grid', ['items' => $newArrivals]) ?>
        </div>
    </section>
<?php endif; ?>
