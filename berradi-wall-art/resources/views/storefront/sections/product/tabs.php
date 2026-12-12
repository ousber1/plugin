<?php
/**
 * Product page section: description, specifications, delivery, reviews.
 * Theme layout "tabs": all four as tabs. Theme layout "accordion": the first three are beside the buy button
 * (see main.php), this section then shows the customer reviews only.
 */
$accordion = \App\Core\App::instance()->isInstalled() && (\App\Services\Theme::current()['details'] === 'accordion' || \App\Services\Theme::productLayout($p) === 'marketplace');
$parts = compact('p', 'variants', 'sizes', 'materials', 'frames');
// v3.6 "studio" product page: pill tabs and a "Besoin d'aide ?" card (WhatsApp, phone, opening hours) beside them
$studioTabs = \App\Core\App::instance()->isInstalled() && \App\Services\Theme::productLayout($p) === 'studio';
$helpWa = $studioTabs ? whatsapp_link(null, __('common.whatsapp_greeting')) : '';
$helpPhone = $studioTabs ? (string) setting('company_phone', '') : '';
$helpHours = $studioTabs && \App\Services\Marketing\Widgets::on('store_hours') ? \App\Services\Marketing\Widgets::storeHours() : null;
$helpCard = $studioTabs && ($helpWa !== '' || $helpPhone !== '');
?>
<?php if ($accordion): ?>
    <section class="pb-5 pdp-reviews-section" id="reviews">
        <div class="container">
            <h2 class="section-title h3 mb-4"><?= e(__('product.reviews')) ?> <span class="text-muted-bwa fs-6">(<?= (int) $p['review_count'] ?>)</span></h2>
            <?= $this->insert('storefront/product/parts/reviews', $parts) ?>
        </div>
    </section>
<?php else: ?>
    <section class="pb-4<?= $studioTabs ? ' studio-tabs' : '' ?>">
        <div class="container">
            <?php if ($helpCard): ?><div class="row g-4"><div class="col-lg-8"><?php endif; ?>
            <div class="product-tabs mt-2">
                <ul class="nav <?= $studioTabs ? 'pill-tabs' : 'settings-tabs border-bottom' ?>" role="tablist">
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
            <?php if ($helpCard): ?>
                </div>
                <div class="col-lg-4">
                    <aside class="help-card">
                        <p class="help-card-title"><i class="bi bi-headset" aria-hidden="true"></i><?= e(__('pdp.need_help')) ?></p>
                        <p class="small mb-3"><?= e(__('pdp.need_help_text')) ?></p>
                        <?php if ($helpWa !== ''): ?><a class="btn btn-light w-100 rounded-pill mb-3" href="<?= e($helpWa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-2 text-success"></i><?= e(__('pdp.chat_whatsapp')) ?></a><?php endif; ?>
                        <?php if ($helpPhone !== ''): ?><p class="mb-1"><i class="bi bi-telephone me-2"></i><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $helpPhone)) ?>" dir="ltr"><?= e($helpPhone) ?></a></p><?php endif; ?>
                        <?php if ($helpHours !== null): ?><p class="mb-0 small"><i class="bi bi-clock me-2"></i><?= e($helpHours['text']) ?></p><?php endif; ?>
                    </aside>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
