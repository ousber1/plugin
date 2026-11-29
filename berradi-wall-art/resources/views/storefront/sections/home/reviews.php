<?php
/** Home section: 9. Customer reviews (approved real reviews only). Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$reviews = \App\Services\CatalogService::featuredReviews(6);
$reviewStats = \App\Services\CatalogService::reviewStats();
?>
<?php if ($reviews !== []): ?>
    <section class="section">
        <div class="container">
            <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('home.reviews_eyebrow'), 'title' => __('home.reviews_title'), 'center' => true,
                'lead' => $reviewStats['count'] > 0 ? __('home.reviews_stats', ['avg' => (string) $reviewStats['avg'], 'count' => $reviewStats['count']]) : null]) ?>
            <div class="row g-4">
                <?php foreach ($reviews as $r): ?>
                    <div class="col-md-6 col-lg-4">
                        <figure class="review-card h-100 mb-0">
                            <?= $this->insert('storefront/partials/stars', ['rating' => (float) $r['rating']]) ?>
                            <blockquote class="mt-3 mb-3" dir="auto"><?= e($r['body']) ?></blockquote>
                            <figcaption class="small text-muted-bwa">
                                <strong class="text-dark"><?= e($r['author_name']) ?></strong><?= $r['author_city'] ? ' · ' . e($r['author_city']) : '' ?>
                                <?php if (!empty($r['product_slug'])): ?><br><a href="<?= e(route('product.show', ['slug' => $r['product_slug']])) ?>"><?= e($r['product_title']) ?></a><?php endif; ?>
                            </figcaption>
                        </figure>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>
