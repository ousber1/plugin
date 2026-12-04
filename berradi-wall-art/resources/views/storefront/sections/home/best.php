<?php
/** Home section: 5. Best sellers. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$bestSellers = \App\Services\CatalogService::byFlag('best_seller', 8);
?>
<?php if ($bestSellers !== []): ?>
    <section class="section">
        <div class="container">
            <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('home.best_eyebrow'), 'title' => __('nav.best_sellers'), 'link' => route('shop.best_sellers')]) ?>
            <?= $this->insert('storefront/partials/product_grid', ['items' => $bestSellers]) ?>
        </div>
    </section>
<?php endif; ?>
