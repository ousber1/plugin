<?php $this->layout('layouts/storefront', ['seo' => $seo]); ?>
<?php $arrow = is_rtl() ? 'left' : 'right'; ?>
<section class="section-sm cart-page">
    <div class="container">
        <nav class="crumbs-line small mb-2" aria-label="breadcrumb"><a href="<?= e(route('home')) ?>"><i class="bi bi-house me-1"></i><?= e(__('nav.home')) ?></a><i class="bi bi-chevron-<?= $arrow ?> mx-2"></i><span><?= e(__('cart.title')) ?></span></nav>
        <?php if ($lines === []): ?>
            <div class="cart-empty card-bwa text-center">
                <span class="cart-empty-ico"><i class="bi bi-cart3"></i></span>
                <h1 class="page-title"><?= e(__('cart.title')) ?></h1>
                <p class="cart-empty-text"><?= e(__('cart.empty')) ?></p>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                    <a class="btn btn-bwa" href="<?= e(route('shop.index')) ?>"><?= e(__('nav.shop')) ?> <i class="bi bi-arrow-<?= $arrow ?> ms-1"></i></a>
                    <a class="btn btn-outline-bwa" href="<?= e(route('builder.index')) ?>"><?= e(__('nav.custom')) ?></a>
                </div>
            </div>
        <?php else: ?>
            <?php $count = (int) $totals['item_count']; $cartRow = $cart ?? \App\Services\Sales\CartService::current(false); ?>
            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="cart-head">
                        <h1 class="page-title"><?= e(__('cart.title')) ?></h1>
                        <span class="cart-count"><i class="bi bi-cart3 me-1"></i><?= e(__($count === 1 ? 'cart.count_one' : 'cart.count_many', ['n' => $count])) ?></span>
                    </div>
                    <div class="card-bwa cart-lines">
                        <?php foreach ($lines as $l): ?>
                            <div class="cart-line<?= $l['available'] ? '' : ' is-unavailable' ?>">
                                <a class="cl-thumb" href="<?= e((string) $l['url']) ?>">
                                    <?php if ($l['preview_url']): ?><img src="<?= e($l['preview_url']) ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-image"></i><?php endif; ?>
                                </a>
                                <div class="cl-info">
                                    <a class="cl-title" href="<?= e((string) $l['url']) ?>"><?= e($l['title']) ?></a>
                                    <?php if ($l['details'] !== ''): ?><div class="small text-muted-bwa"><?= e($l['details']) ?></div><?php endif; ?>
                                    <?= $this->insert('partials/personalization', ['options' => ['personalization' => $l['personalization'] ?? []]]) ?>
                                    <?php if ($l['kind'] === 'design'): ?><span class="badge-status mt-1 d-inline-block"><i class="bi bi-camera me-1"></i><?= e(__('cart.custom_design')) ?></span><?php endif; ?>
                                    <?php if ($l['error']): ?><div class="small text-danger mt-1"><i class="bi bi-exclamation-circle me-1"></i><?= e($l['error']) ?></div><?php endif; ?>
                                    <div class="cl-unit small mt-1"><?= e(money($l['unit_price'])) ?><?php if (!empty($l['regular_price']) && \App\Helpers\Money::compare($l['regular_price'], $l['unit_price']) > 0): ?> <del class="text-muted-bwa"><?= e(money($l['regular_price'])) ?></del><?php endif; ?></div>
                                </div>
                                <div class="cl-side">
                                    <div class="cl-total"><?= e(money($l['line_total'])) ?></div>
                                    <form method="post" action="<?= e(route('cart.update', ['id' => $l['id']])) ?>" class="cl-qty" data-autosubmit-qty>
                                        <?= csrf_field() ?>
                                        <div class="qty-input" data-qty>
                                            <button type="button" data-step="-1" aria-label="<?= e(__('product.decrease')) ?>">−</button>
                                            <input type="number" name="quantity" value="<?= (int) $l['quantity'] ?>" min="1" max="50" aria-label="<?= e(__('product.quantity')) ?>">
                                            <button type="button" data-step="1" aria-label="<?= e(__('product.increase')) ?>">+</button>
                                        </div>
                                        <noscript><button class="btn btn-sm btn-outline-bwa mt-1" type="submit"><?= e(__('cart.update')) ?></button></noscript>
                                    </form>
                                    <form method="post" action="<?= e(route('cart.remove', ['id' => $l['id']])) ?>" class="cl-remove">
                                        <?= csrf_field() ?>
                                        <button class="cl-remove-btn" type="submit" aria-label="<?= e(__('cart.remove')) ?>"><i class="bi bi-trash3 me-1"></i><span><?= e(__('cart.delete')) ?></span></button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if ((bool) setting('gift_wrap_enabled', false)): ?>
                            <form method="post" action="<?= e(route('cart.gift_wrap')) ?>" class="cart-wrap" data-autosubmit-change>
                                <?= csrf_field() ?>
                                <input type="hidden" name="on" value="0">
                                <span class="cart-wrap-ico"><i class="bi bi-gift"></i></span>
                                <span class="cart-wrap-text"><strong><?= e(__('gift.wrap')) ?></strong><small><?= e(__('cart.wrap_help')) ?></small></span>
                                <label class="cart-wrap-check"><input class="form-check-input" type="checkbox" name="on" value="1" <?= !empty($cartRow['gift_wrap']) ? 'checked' : '' ?>> <?= e(__('cart.wrap_add')) ?> <strong>(+<?= e(money((string) setting('gift_wrap_price', '0'))) ?>)</strong></label>
                                <noscript><button class="btn btn-sm btn-outline-bwa" type="submit"><?= e(__('cart.update')) ?></button></noscript>
                            </form>
                        <?php endif; ?>
                    </div>

                    <div class="cart-tools">
                        <div class="cart-tool">
                            <h2 class="cart-tool-title"><i class="bi bi-tag"></i><?= e(__('cart.code_any')) ?></h2>
                            <?= $this->insert('storefront/cart/codes', ['totals' => $totals, 'cart' => $cart ?? null, 'compact' => true]) ?>
                        </div>
                        <div class="cart-tool">
                            <h2 class="cart-tool-title"><i class="bi bi-truck"></i><?= e(__('cart.shipping_estimate')) ?></h2>
                            <form method="get" action="<?= e(route('cart.index')) ?>" data-shipping-estimator data-url="<?= e(route('cart.shipping')) ?>">
                                <label class="visually-hidden" for="ship-city"><?= e(__('cart.shipping_city')) ?></label>
                                <div class="input-group">
                                    <input class="form-control" id="ship-city" name="city" list="ma-cities" value="<?= e($city) ?>" autocomplete="address-level2" placeholder="<?= e(__('cart.shipping_city')) ?>">
                                    <button class="btn btn-bwa" type="submit" aria-label="<?= e(__('cart.update')) ?>"><i class="bi bi-arrow-repeat"></i></button>
                                </div>
                            </form>
                            <datalist id="ma-cities"><?php foreach ($cities as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
                        </div>
                    </div>
                    <?= $this->insert('storefront/partials/upsell_cart', ['upsell' => $upsell ?? []]) ?>
                    <a class="btn-link-bwa d-inline-block mt-4" href="<?= e(route('shop.index')) ?>"><i class="bi bi-arrow-<?= is_rtl() ? 'right' : 'left' ?> me-1"></i><?= e(__('cart.continue')) ?></a>
                </div>
                <div class="col-lg-4">
                    <div class="summary-stack">
                        <div class="card-bwa summary-card">
                            <h2 class="summary-title"><?= e(__('cart.summary_title')) ?></h2>
                            <div class="card-body">
                                <div data-totals><?= $this->insert('storefront/partials/totals', ['totals' => $totals]) ?></div>
                                <?php if ($totals['has_unavailable']): ?><div class="alert alert-warning small mt-3 mb-0"><?= e(__('cart.remove_unavailable')) ?></div><?php endif; ?>
                                <?php $minShort = \App\Controllers\Storefront\CheckoutController::minimumShortfall($lines); ?>
                                <?php if ($minShort !== null): ?><div class="alert alert-warning small mt-3 mb-0" role="status"><i class="bi bi-info-circle me-1"></i><?= e(__('cart.min_order', ['min' => money((string) setting('min_order_amount', '0')), 'missing' => money($minShort)])) ?></div><?php endif; ?>
                                <a class="btn btn-bwa btn-lg w-100 mt-3<?= $totals['has_unavailable'] || $totals['item_count'] === 0 || $minShort !== null ? ' disabled' : '' ?>" href="<?= e(route('checkout.index')) ?>"><i class="bi bi-lock me-2"></i><?= e(__('cart.checkout')) ?> <i class="bi bi-arrow-<?= $arrow ?> ms-1"></i></a>
                                <p class="summary-cod"><i class="bi bi-cash-coin me-1"></i><?= e(__('product.trust_cod')) ?></p>
                            </div>
                        </div>
                        <div class="card-bwa trust-card">
                            <h2 class="trust-card-title"><i class="bi bi-shield-check"></i><?= e(__('cart.trust_title')) ?></h2>
                            <ul>
                                <li><i class="bi bi-truck"></i><?= e(__('cart.trust_delivery')) ?></li>
                                <li><i class="bi bi-box-seam"></i><?= e(__('cart.trust_tracking')) ?></li>
                                <li><i class="bi bi-cash-coin"></i><?= e(__('cart.trust_cod')) ?></li>
                                <li><i class="bi bi-patch-check"></i><?= e(__('cart.trust_quality')) ?></li>
                                <li><i class="bi bi-lock"></i><?= e(__('cart.secure')) ?></li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
