<?php
/** Home section: 7. Featured categories. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$categories = \App\Services\CatalogService::categories(true);
if ($categories === []) {
    $categories = array_slice(\App\Services\CatalogService::categories(), 0, 8);
}
?>
<?php if ($categories !== []): ?>
    <section class="section">
        <div class="container">
            <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('home.categories_eyebrow'), 'title' => __('home.categories_title'), 'link' => route('shop.index'), 'linkLabel' => __('home.all_categories')]) ?>
            <div class="category-scroller">
                <?php foreach ($categories as $cat): ?>
                    <a href="<?= e(route('shop.category', ['slug' => $cat['slug']])) ?>" class="category-tile">
                        <?php if (!empty($cat['image'])): ?>
                            <img src="<?= e(upload_url($cat['image'])) ?>" alt="<?= e($cat['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <span class="tile-monogram"><?= e(mb_substr((string) $cat['name'], 0, 1)) ?></span>
                        <?php endif; ?>
                        <span class="tile-label"><?= e($cat['name']) ?><?php if ((int) $cat['product_count'] > 0): ?><small><?= e(__('collections.pieces', ['count' => (int) $cat['product_count']])) ?></small><?php endif; ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>
