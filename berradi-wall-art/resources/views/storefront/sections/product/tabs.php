<?php
/**
 * Product page section: description, specifications, delivery, reviews.
 * Theme layout "tabs": all four as tabs. Theme layout "accordion": the first three are beside the buy button
 * (see main.php), this section then shows the customer reviews only.
 */
$accordion = \App\Core\App::instance()->isInstalled() && (\App\Services\Theme::current()['details'] === 'accordion' || \App\Services\Theme::productLayout($p) === 'marketplace');
$parts = compact('p', 'variants', 'sizes', 'materials', 'frames');
?>
<?php if ($accordion): ?>
    <section class="pb-5 pdp-reviews-section" id="reviews">
        <div class="container">
            <h2 class="section-title h3 mb-4"><?= e(__('product.reviews')) ?> <span class="text-muted-bwa fs-6">(<?= (int) $p['review_count'] ?>)</span></h2>
            <?= $this->insert('storefront/product/parts/reviews', $parts) ?>
        </div>
    </section>
<?php else: ?>
    <section class="pb-4">
        <div class="container">
            <div class="product-tabs mt-2">
                <ul class="nav settings-tabs border-bottom" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-desc" type="button" role="tab"><?= e(__('product.description')) ?></button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-specs" type="button" role="tab"><?= e(__('product.specifications')) ?></button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-delivery" type="button" role="tab"><?= e(__('product.delivery_returns')) ?></button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-reviews" type="button" role="tab" id="reviews"><?= e(__('product.reviews')) ?> (<?= (int) $p['review_count'] ?>)</button></li>
                </ul>
                <div class="tab-content py-4">
                    <div class="tab-pane fade show active" id="tab-desc" role="tabpanel"><?= $this->insert('storefront/product/parts/description', $parts) ?></div>
                    <div class="tab-pane fade" id="tab-specs" role="tabpanel"><?= $this->insert('storefront/product/parts/specs', $parts) ?></div>
                    <div class="tab-pane fade" id="tab-delivery" role="tabpanel"><?= $this->insert('storefront/product/parts/delivery', $parts) ?></div>
                    <div class="tab-pane fade" id="tab-reviews" role="tabpanel"><?= $this->insert('storefront/product/parts/reviews', $parts) ?></div>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>
