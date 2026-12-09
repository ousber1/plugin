<?php
/** Product page section (gallery, options, add to cart). Vars: product page context (see storefront/product/show.php). */

            // product page style: the product's own choice, else the theme's
            $layout = \App\Services\Theme::productLayout($p);
            $market = $layout === 'marketplace'; // v3.5 marketplace style (price first, pill buttons, details & shop in panels)
            $studio = $layout === 'studio'; // v3.6 three columns: photos | title, price, highlights | numbered personalisation card
            [$galleryCol, $summaryCol] = match ($layout) {
                'wide' => ['col-12', 'col-12 col-lg-10 col-xl-8 mx-auto'],
                'showcase' => ['col-lg-7 col-xl-7', 'col-lg-5 col-xl-5'],
                'centered' => ['col-12 col-lg-8 col-xl-7 mx-auto', 'col-12 col-lg-7 col-xl-6 mx-auto'],
                'marketplace' => ['col-lg-7 col-xl-8', 'col-lg-5 col-xl-4'],
                'studio' => ['col-lg-5 col-xl-4', 'col-lg-7 col-xl-8'],
                default => ['col-lg-7', 'col-lg-5'],
            };
?>
<section class="pt-4 pb-4 product-main-section pdp-layout-<?= e($layout) ?>">
    <div class="container">
        <?= $this->insert('storefront/partials/breadcrumbs', ['crumbs' => $crumbs]) ?>
        <div class="row g-4 g-lg-5 mt-1">
            <?php
            $wallStage = $default !== null && $p['family'] === 'wall' && (float) $default['width_cm'] > 0;
            $zoomable = $p['family'] !== 'wall' && $images !== [];
            $lightbox = array_map(fn ($img) => ['src' => upload_url($img['path']), 'alt' => (string) ($img['alt'] ?: $p['title'])], $images);
            // v2.5 videos in the gallery (uploaded file, or YouTube / Vimeo loaded only when the visitor presses play)
            $videos = $p['videos'] ?? [];
            $slides = \App\Services\Catalog\ProductMedia::slides($images, $videos, (string) ($p['video_position'] ?? 'second'));
            if (array_filter($videos, fn ($v) => $v['provider'] !== 'file') !== []) {
                \App\Services\Csp::allow('frame-src', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com');
            }
            $videoFirst = $videos !== [] && ($slides[0]['type'] ?? '') === 'video';
            $fallbackPoster = $images !== [] ? upload_url($images[0]['path']) : '';
            ?>
            <div class="<?= e($galleryCol) ?>">
                <div class="product-gallery layout-<?= e($layout) ?><?= count($slides) > 1 ? ' has-thumbs' : '' ?><?= $videoFirst ? ' is-video' : '' ?>" data-gallery data-lightbox-images="<?= e((string) json_encode($lightbox, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                    <div class="gallery-stage<?= $zoomable ? ' is-zoomable' : '' ?>" data-stage>
                        <?php if ($wallStage): ?>
                            <div class="gallery-views">
                                <button type="button" class="view-toggle active" data-view="art"><?= e(__('product.view_art')) ?></button>
                                <button type="button" class="view-toggle" data-open-wall aria-haspopup="dialog"><i class="bi bi-house me-1"></i><?= e(__('product.view_room')) ?></button>
                            </div>
                        <?php endif; ?>
                        <span class="pdp-badges">
                            <?php if ($p['on_sale']): ?><span class="pbadge is-sale">-<?= (int) $p['discount_percent'] ?>%</span><?php endif; ?>
                            <?php if ((int) $p['is_new'] === 1): ?><span class="pbadge"><?= e(__('shop.badge_new')) ?></span><?php endif; ?>
                            <?php if ((int) $p['is_best_seller'] === 1): ?><span class="pbadge is-dark"><?= e(__('shop.badge_best')) ?></span><?php endif; ?>
                            <?php if ((int) $p['is_customizable'] === 1 || !empty($p['personalization'])): ?><span class="pbadge is-gold"><i class="bi bi-pencil"></i> <?= e(__('pdp.personalizable')) ?></span><?php endif; ?>
                        </span>
                        <div class="stage-art" data-stage="art">
                            <span class="art-wall is-large<?= $p['family'] !== 'wall' ? ' is-photo' : '' ?>">
                                <?php if ($images !== []): ?>
                                    <img class="art-piece <?= $effect ?>" src="<?= e(upload_url($images[0]['path'])) ?>" alt="<?= e($images[0]['alt'] ?: $p['title']) ?>" data-main-image data-index="0">
                                <?php else: ?>
                                    <span class="art-piece art-placeholder <?= $effect ?>"><?= e(mb_substr((string) $p['title'], 0, 1)) ?></span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php foreach ($videos as $vi => $vid): ?>
                            <div class="stage-video" data-stage-video="<?= $vi ?>"<?= $videoFirst && $vi === 0 ? '' : ' hidden' ?>>
                                <?= $this->insert('storefront/product/video_player', ['v' => $vid, 'poster' => $vid['poster_url'] ?: $fallbackPoster, 'title' => (string) ($vid['title'] ?: $p['title']), 'autostart' => $videoFirst && $vi === 0]) ?>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($videos !== []): ?>
                            <button type="button" class="stage-video-btn" data-video-open="0"><i class="bi bi-play-circle-fill"></i><span><?= e(__('media.watch')) ?></span></button>
                            <button type="button" class="stage-video-close" data-video-close aria-label="<?= e(__('media.back_photos')) ?>"><i class="bi bi-images"></i><span><?= e(__('media.photos')) ?></span></button>
                        <?php endif; ?>
                        <?php if ($images !== []): ?>
                            <button type="button" class="stage-expand" data-lightbox-open aria-label="<?= e(__('pdp.enlarge')) ?>"><i class="bi bi-arrows-fullscreen"></i></button>
                            <?php if (count($images) > 1): ?>
                                <button type="button" class="stage-nav prev" data-stage-nav="-1" aria-label="<?= e(__('pb.previous')) ?>"><i class="bi bi-chevron-left"></i></button>
                                <button type="button" class="stage-nav next" data-stage-nav="1" aria-label="<?= e(__('pb.next')) ?>"><i class="bi bi-chevron-right"></i></button>
                                <span class="stage-count" aria-hidden="true"><span data-stage-current>1</span> / <?= count($images) ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php if (count($slides) > 1 && !in_array($layout, ['grid', 'stacked'], true)): ?>
                        <div class="gallery-thumbs">
                            <?php $ii = 0; $vn = 0; foreach ($slides as $si => $sl): ?>
                                <?php if ($sl['type'] === 'video'): $thumbPoster = $sl['poster_url'] ?: ($images !== [] ? upload_url($images[0]['thumb_path'] ?: $images[0]['path']) : ''); ?>
                                    <button type="button" class="thumb is-video<?= $videoFirst && $vn === 0 ? ' active' : '' ?>" data-video-open="<?= $vn ?>" aria-label="<?= e(__('media.video_n', ['n' => $vn + 1])) ?>">
                                        <?php if ($thumbPoster !== ''): ?><img src="<?= e($thumbPoster) ?>" alt="" loading="lazy"><?php endif; ?>
                                        <span class="thumb-play" aria-hidden="true"><i class="bi bi-play-fill"></i></span>
                                    </button>
                                <?php $vn++; else: ?>
                                    <button type="button" class="thumb<?= $ii === 0 && !$videoFirst ? ' active' : '' ?>" data-thumb="<?= e(upload_url($sl['path'])) ?>" data-index="<?= $ii ?>" aria-label="<?= e(__('product.image_n', ['n' => $ii + 1])) ?>">
                                        <img src="<?= e(upload_url($sl['thumb_path'] ?: $sl['path'])) ?>" alt="" loading="lazy">
                                    </button>
                                <?php $ii++; endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif (count($images) > 1): ?>
                        <div class="gallery-grid<?= $layout === 'stacked' ? ' is-stacked' : '' ?>">
                            <?php foreach (array_slice($images, 1, null, true) as $i => $img): ?>
                                <button type="button" class="grid-shot" data-lightbox-open="<?= $i ?>" aria-label="<?= e(__('product.image_n', ['n' => $i + 1])) ?>">
                                    <img src="<?= e(upload_url($img['path'])) ?>" alt="<?= e($img['alt'] ?: $p['title']) ?>" loading="lazy">
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="<?= e($summaryCol) ?>">
                <div class="product-summary">
                    <?php if ($studio): ?><div class="row g-4 studio-row"><div class="col-xl-5 studio-info"><?php endif; ?>
                    <?php if ($p['collection']): ?>
                        <a class="eyebrow" href="<?= e(route('collections.show', ['slug' => $p['collection']['slug']])) ?>"><?= e($p['collection']['name']) ?></a>
                    <?php elseif ($p['category']): ?>
                        <a class="eyebrow" href="<?= e(route('shop.category', ['slug' => $p['category']['slug']])) ?>"><?= e($p['category']['name']) ?></a>
                    <?php endif; ?>
                    <h1 class="product-name mt-2"><?= e($p['title']) ?></h1>
                    <?php if ((int) $p['review_count'] > 0): ?>
                        <a href="#reviews" class="product-rating mb-2 d-inline-flex">
                            <?= $this->insert('storefront/partials/stars', ['rating' => (float) $p['avg_rating']]) ?>
                            <span><?= e(__('product.reviews_count', ['count' => (int) $p['review_count'], 'rating' => (string) $p['avg_rating']])) ?></span>
                        </a>
                    <?php endif; ?>
                    <?php if ($market):
                        // the shop line under the title: real figures of all approved reviews of the shop
                        $shopStats = ['avg' => 0.0, 'n' => 0];
                        try {
                            $sr = \App\Core\Database::instance()->fetch('SELECT AVG(rating) AS a, COUNT(*) AS n FROM reviews WHERE is_approved = 1');
                            $shopStats = ['avg' => round((float) ($sr['a'] ?? 0), 1), 'n' => (int) ($sr['n'] ?? 0)];
                        } catch (\Throwable) {
                        }
                    ?>
                        <div class="mp-shop-line">
                            <a href="<?= e(url('/')) ?>" class="mp-shop-name"><?= e(brand()) ?></a>
                            <?php if ($shopStats['n'] > 0): ?>
                                <span class="mp-shop-rating"><?= $this->insert('storefront/partials/stars', ['rating' => $shopStats['avg']]) ?> <span>(<?= $shopStats['n'] ?>)</span></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="product-price-lg my-3" data-price-box>
                        <?php if ($default !== null): ?>
                            <span class="now" data-price><?= e(money($default['effective_price'])) ?></span>
                            <del class="was<?= $default['effective_price'] === $default['regular_price'] ? ' d-none' : '' ?>" data-regular><?= e(money($default['regular_price'])) ?></del>
                        <?php else: ?>
                            <span class="now" data-price><?= e(money($p['display_price'])) ?></span>
                            <?php if ($p['on_sale']): ?><del class="was"><?= e(money($p['compare_price'])) ?></del><?php endif; ?>
                        <?php endif; ?>
                        <?php if ($p['on_sale'] && !empty($p['promo_ends_at'])): ?>
                            <div class="promo-ends"><i class="bi bi-clock me-1"></i><?= e(__('product.promo_until', ['date' => format_date($p['promo_ends_at'])])) ?></div>
                        <?php endif; ?>
                        <?php foreach (\App\Services\Marketing\Promotions::active() as $pr): if (!\App\Services\Marketing\Promotions::covers($pr, (int) $p['id'], $p['category_id'] !== null ? (int) $p['category_id'] : null, (string) $p['product_type'])) continue; ?>
                            <div class="promo-auto"><i class="bi bi-lightning-charge-fill me-1"></i><strong><?= e((string) $pr['name']) ?></strong> · <?= e(\App\Services\Marketing\Promotions::describe($pr)) ?><?= $pr['ends_at'] ? ' · ' . e(__('product.promo_until', ['date' => format_date((string) $pr['ends_at'])])) : '' ?></div>
                        <?php break; endforeach; ?>
                        <div class="tax-note"><?= e(setting('tax_enabled', true) && setting('tax_prices_include_tax', true) ? __('product.price_ttc', ['tax' => (string) setting('tax_label', 'TVA')]) : __('product.price_ht')) ?></div>
                    </div>
                    <?php
                    $regCents = \App\Helpers\Money::toCents((string) ($default['regular_price'] ?? $p['compare_price']));
                    $nowCents = \App\Helpers\Money::toCents((string) ($default['effective_price'] ?? $p['display_price']));
                    $saveCents = max(0, $regCents - $nowCents);
                    ?>
                    <div class="price-save<?= $saveCents > 0 ? '' : ' d-none' ?>" data-saving>
                        <span class="save-pct" data-saving-pct>-<?= $regCents > 0 ? (int) round($saveCents * 100 / $regCents) : 0 ?>%</span>
                        <span><?= e(__('pdp.you_save')) ?> <strong data-saving-amount><?= e(money(\App\Helpers\Money::fromCents($saveCents))) ?></strong></span>
                    </div>

                    <?php if (!empty($p['short_description'])): ?><p class="product-lead"><?= e($p['short_description']) ?></p><?php endif; ?>
                    <?php if (!empty($p['highlight_list'])): ?>
                        <ul class="pdp-highlights" aria-label="<?= e(__('media.highlights')) ?>">
                            <?php foreach ($p['highlight_list'] as $hl): ?><li><i class="bi bi-check2" aria-hidden="true"></i><span><?= e($hl) ?></span></li><?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($studio): ?>
                        </div><div class="col-xl-7"><div class="studio-card">
                        <p class="studio-card-title"><i class="bi bi-magic" aria-hidden="true"></i><?= e(__(((int) $p['is_customizable'] === 1 || !empty($p['personalization'])) ? 'pdp.studio_title' : 'pdp.studio_title_plain')) ?></p>
                    <?php endif; ?>

                    <form class="product-form" data-product-form data-base-cents="<?= \App\Helpers\Money::toCents((string) ($default['effective_price'] ?? $p['display_price'])) ?>"
                          data-currency="<?= e((string) setting('currency_symbol', 'DH')) ?>" data-currency-before="<?= setting('currency_position', 'after') === 'before' ? '1' : '0' ?>" data-mode="<?= $p['family'] === 'wall' ? 'wall' : 'options' ?>" data-variants="<?= e(json_encode($variantJson, JSON_UNESCAPED_UNICODE)) ?>" data-whatsapp="<?= e($whatsapp) ?>"
                          method="post" action="<?= e($router->has('cart.add') ? route('cart.add') : '#') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                        <input type="hidden" name="variant_id" value="<?= (int) ($default['id'] ?? 0) ?>" data-variant-input>

                        <?php if ($p['family'] !== 'wall'): ?>
                            <?= $this->insert('storefront/product/gift_options', ['p' => $p, 'variants' => $variants, 'default' => $default]) ?>
                        <?php elseif (count($variants) > 0): ?>
                            <?php if (count($sizes) > 0): ?>
                                <fieldset class="option-group">
                                    <legend><?= e(__('product.size')) ?> <span class="option-value" data-label="size"><?= e($default['size_label'] ?? '') ?></span></legend>
                                    <div class="option-chips">
                                        <?php foreach ($sizes as $s): ?>
                                            <label class="chip"><input type="radio" name="opt_size" value="<?= e($s) ?>" <?= ($default['size_label'] ?? '') === $s ? 'checked' : '' ?>><span><?= e($s) ?></span></label>
                                        <?php endforeach; ?>
                                    </div>
                                </fieldset>
                            <?php endif; ?>
                            <?php if (count($materials) > 1): ?>
                                <fieldset class="option-group">
                                    <legend><?= e(__('product.material')) ?> <span class="option-value" data-label="material"><?= e($materials[(string) ($default['product_material_id'] ?? '')] ?? '') ?></span></legend>
                                    <div class="option-chips">
                                        <?php foreach ($materials as $id => $name): ?>
                                            <label class="chip"><input type="radio" name="opt_material" value="<?= e((string) $id) ?>" data-name="<?= e($name) ?>" <?= (string) ($default['product_material_id'] ?? '') === (string) $id ? 'checked' : '' ?>><span><?= e($name) ?></span></label>
                                        <?php endforeach; ?>
                                    </div>
                                </fieldset>
                            <?php else: ?>
                                <input type="hidden" name="opt_material" value="<?= e((string) array_key_first($materials)) ?>">
                            <?php endif; ?>
                            <?php if (count($frames) > 1): ?>
                                <fieldset class="option-group">
                                    <legend><?= e(__('product.frame')) ?> <span class="option-value" data-label="frame"><?= e($frames[(string) ($default['frame_id'] ?? '')] ?? '') ?></span></legend>
                                    <div class="option-chips">
                                        <?php foreach ($frames as $id => $name): ?>
                                            <label class="chip"><input type="radio" name="opt_frame" value="<?= e((string) $id) ?>" data-name="<?= e($name) ?>" <?= (string) ($default['frame_id'] ?? '') === (string) $id ? 'checked' : '' ?>><span><?= e($name) ?></span></label>
                                        <?php endforeach; ?>
                                    </div>
                                </fieldset>
                            <?php else: ?>
                                <input type="hidden" name="opt_frame" value="<?= e((string) array_key_first($frames)) ?>">
                            <?php endif; ?>
                            <p class="small text-danger d-none" data-unavailable><?= e(__('product.combination_unavailable')) ?></p>
                        <?php endif; ?>
                        <?php if ($p['family'] === 'wall' && ($p['personalization'] !== [] || $p['tiers'] !== [])): ?>
                            <?= $this->insert('storefront/product/gift_options', ['p' => $p, 'variants' => $variants, 'default' => $default, 'skipOptions' => true]) ?>
                        <?php endif; ?>

                        <div class="d-flex flex-wrap gap-2 align-items-stretch mt-4">
                            <div class="qty-input" data-qty>
                                <button type="button" data-step="-1" aria-label="<?= e(__('product.decrease')) ?>">−</button>
                                <input type="number" name="quantity" value="<?= (int) old('quantity', max(1, (int) $p['min_qty'])) ?>" min="<?= max(1, (int) $p['min_qty']) ?>" max="<?= max(1, (int) $p['max_qty']) ?>" aria-label="<?= e(__('product.quantity')) ?>">
                                <button type="button" data-step="1" aria-label="<?= e(__('product.increase')) ?>">+</button>
                            </div>
                            <?php if ((int) $p['is_customizable'] === 1 && $router->has('builder.index')): ?>
                                <a class="btn btn-bwa btn-lg flex-grow-1" href="<?= e(route('builder.index', ['product' => $p['slug']])) ?>"><i class="bi bi-camera me-2"></i><?= e(__('product.customize')) ?></a>
                            <?php elseif ($router->has('cart.add')): ?>
                                <button type="submit" class="btn btn-bwa btn-lg flex-grow-1" data-buy <?= $p['out_of_stock'] ? 'disabled' : '' ?>><i class="bi bi-bag me-2"></i><?= e(__('product.add_to_cart')) ?></button>
                                <?php if ($router->has('checkout.index')): ?>
                                    <button type="submit" name="buy_now" value="1" class="btn btn-gold btn-lg w-100" data-buy-now <?= $p['out_of_stock'] ? 'disabled' : '' ?>><i class="bi bi-lightning-charge me-2"></i><?= e(__('pdp.buy_now')) ?></button>
                                <?php endif; ?>
                            <?php elseif ($whatsapp !== ''): ?>
                                <a class="btn btn-bwa btn-lg flex-grow-1" href="<?= e($whatsapp) ?>" target="_blank" rel="noopener" data-whatsapp-order><i class="bi bi-whatsapp me-2"></i><?= e(__('product.order_whatsapp')) ?></a>
                            <?php endif; ?>
                        </div>

                        <?php if ($p['out_of_stock']): ?><p class="small text-danger mt-2"><?= e(__('shop.out_of_stock')) ?></p><?php endif; ?>
                    </form>
                    <?php if ($p['out_of_stock'] && \App\Services\Sales\StockAlerts::enabled() && $router->has('stock.alert')): ?>
                        <form method="post" action="<?= e(route('stock.alert')) ?>" class="stock-alert mt-3" data-stock-alert novalidate>
                            <?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                            <label class="form-label small fw-semibold" for="sa-email"><i class="bi bi-bell me-1"></i><?= e(__('stock.notify_title')) ?></label>
                            <div class="input-group">
                                <input class="form-control" type="email" id="sa-email" name="email" autocomplete="email" required placeholder="<?= e(__('stock.email_placeholder')) ?>" value="<?= e((string) (\App\Services\Auth::customer()['email'] ?? '')) ?>">
                                <button class="btn btn-bwa" type="submit"><?= e(__('stock.notify_button')) ?></button>
                            </div>
                            <p class="small text-muted-bwa mt-1 mb-0"><?= e(__('stock.notify_note')) ?></p>
                        </form>
                    <?php endif; ?>
                    <?php if ($router->has('wishlist.toggle')): $inWish = \App\Services\Sales\Wishlist::has((int) $p['id']); ?>
                        <div class="pdp-extra-actions">
                            <form method="post" action="<?= e(route('wishlist.toggle')) ?>" data-wish-form>
                                <?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                                <button type="submit" class="btn btn-link btn-sm wish-inline<?= $inWish ? ' is-on' : '' ?>" aria-pressed="<?= $inWish ? 'true' : 'false' ?>" data-wish-btn><i class="bi <?= $inWish ? 'bi-heart-fill' : 'bi-heart' ?>"></i><span data-on="<?= e(__('wish.in_list')) ?>" data-off="<?= e(__('wish.add')) ?>"><?= e(__($inWish ? 'wish.in_list' : 'wish.add')) ?></span></button>
                            </form>
                            <button type="button" class="btn btn-link btn-sm" data-compare-add="<?= (int) $p['id'] ?>" data-on="<?= e(__('wish.compare_in')) ?>" data-off="<?= e(__('wish.compare_add')) ?>"><i class="bi bi-layout-three-columns"></i><span><?= e(__('wish.compare_add')) ?></span></button>
                        </div>
                    <?php endif; ?>
                    <?php if ($studio): ?></div><?php endif; ?>

                    <?php
                    // stock (real figures) and delivery estimate (production time + shipping delay)
                    $tracked = (int) ($p['track_stock'] ?? 0) === 1;
                    $stockNow = $tracked ? (int) ($default !== null ? min((int) $p['stock_quantity'], (int) $default['stock_quantity']) : (int) $p['stock_quantity']) : null;
                    $prodDays = (int) ($p['production_days'] ?? 0) > 0 ? (int) $p['production_days'] : (int) setting('production_days', 3);
                    $dMin = (new DateTimeImmutable('today'))->modify('+' . ($prodDays + (int) setting('shipping_min_days', 2)) . ' days');
                    $dMax = (new DateTimeImmutable('today'))->modify('+' . ($prodDays + (int) setting('shipping_max_days', 5)) . ' days');
                    $fmtDay = function (DateTimeImmutable $d): string {
                        if (class_exists('IntlDateFormatter')) {
                            $f = new IntlDateFormatter(locale() === 'ar' ? 'ar_MA' : 'fr_FR', IntlDateFormatter::NONE, IntlDateFormatter::NONE, null, null, 'EEE d MMM');
                            $out = $f->format($d);
                            if (is_string($out) && $out !== '') {
                                return $out;
                            }
                        }
                        return format_date($d->format('Y-m-d'));
                    };
                    ?>
                    <ul class="pdp-facts">
                        <li class="pdp-stock <?= $p['out_of_stock'] ? 'is-out' : ($stockNow !== null && $stockNow <= 5 ? 'is-low' : 'is-in') ?>" data-stock-line data-low="<?= e(__('pdp.stock_low', ['n' => '__N__'])) ?>" data-in="<?= e(__('pdp.in_stock')) ?>" data-out="<?= e(__('shop.out_of_stock')) ?>" data-made="<?= e(__('pdp.made_to_order', ['days' => $prodDays])) ?>">
                            <span class="dot"></span>
                            <span data-stock-text><?= e($p['out_of_stock'] ? __('shop.out_of_stock') : ($stockNow === null ? __('pdp.made_to_order', ['days' => $prodDays]) : ($stockNow <= 5 ? __('pdp.stock_low', ['n' => $stockNow]) : __('pdp.in_stock')))) ?></span>
                        </li>
                        <?php $occ = \App\Services\Catalog\Occasions::forProduct((int) $p['id'], $prodDays); if ($occ !== null && $occ['deadline'] !== null): ?>
                            <li class="pdp-occasion"><i class="bi bi-<?= e((string) $occ['icon']) ?>"></i><span><?= e(__('occasions.product_line', ['event' => $occ['name'], 'date' => \App\Services\Catalog\Occasions::fmt($occ['deadline'])])) ?></span></li>
                        <?php endif; ?>
                        <li><i class="bi bi-truck"></i><span><?= e(__('pdp.delivery_estimate')) ?> <strong><?= e(__('pdp.between', ['min' => $fmtDay($dMin), 'max' => $fmtDay($dMax)])) ?></strong></span></li>
                        <?php if ((string) setting('shipping_free_threshold', '') !== ''): ?><li><i class="bi bi-gift"></i><span><?= e(__('product.free_shipping_from', ['amount' => money((string) setting('shipping_free_threshold'))])) ?></span></li><?php endif; ?>
                        <?php if ($whatsapp !== ''): ?><li><i class="bi bi-whatsapp"></i><a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener"><?= e(__('pdp.ask_question')) ?></a></li><?php endif; ?>
                    </ul>

                    <?php if ($p['family'] === 'wall'): ?>
                        <details class="mat-compare mb-3">
                            <summary><i class="bi bi-layers me-1"></i><?= e(__('compare_mat.title')) ?></summary>
                            <div class="table-responsive mt-2"><table class="table table-sm small mb-1">
                                <thead><tr><th></th><?php foreach (['canvas', 'poster', 'framed', 'photo'] as $mc): ?><th><?= e(__('compare_mat.m_' . $mc)) ?></th><?php endforeach; ?></tr></thead>
                                <tbody><?php foreach (['look', 'hang', 'best', 'care'] as $row): ?><tr><th><?= e(__('compare_mat.r_' . $row)) ?></th><?php foreach (['canvas', 'poster', 'framed', 'photo'] as $mc): ?><td><?= e(__('compare_mat.' . $mc . '_' . $row)) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
                            </table></div>
                            <?php if ((bool) setting('gallery_wall_enabled', false) && $router->has('gallery_wall')): ?><a class="small" href="<?= e(route('gallery_wall')) ?>"><i class="bi bi-grid-1x2 me-1"></i><?= e(__('compare_mat.compose')) ?></a><?php endif; ?>
                        </details>
                    <?php endif; ?>
                    <?php $payMethods = \App\Core\App::instance()->isInstalled() ? \App\Services\Payments\PaymentRegistry::available() : []; ?>
                    <ul class="trust-list">
                        <?php if (in_array('cod', array_column($payMethods, 'code'), true)): ?><li><i class="bi bi-cash-coin"></i><?= e(__('product.trust_cod')) ?></li><?php endif; ?>
                        <li><i class="bi bi-brush"></i><?= e(__('product.trust_handmade')) ?></li>
                    </ul>
                    <?php if (\App\Services\Marketing\Widgets::on('trust_payments') && $payMethods !== []): ?>
                        <div class="trust-payments mb-3"><span class="small text-muted-bwa"><i class="bi bi-shield-lock me-1"></i><?= e(__('widgets.secure_payment')) ?></span>
                            <div class="d-flex flex-wrap gap-1 mt-1">
                                <?php foreach ($payMethods as $pm): $pmAdj = \App\Services\Payments\PaymentRegistry::adjustmentLabel($pm); ?>
                                    <span class="chip-sm pay-chip"><?php if (!empty($pm['logo'])): ?><img src="<?= e(upload_url((string) $pm['logo'])) ?>" alt="" loading="lazy"><?php endif; ?><?= e((string) $pm['name']) ?><?php if ($pmAdj !== '' && (int) $pm['fee_is_discount'] === 1): ?> <strong class="text-success"><?= e($pmAdj) ?></strong><?php endif; ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (\App\Services\Marketing\Widgets::on('share')): $shareUrl = absolute_url('product/' . $p['slug']); ?>
                        <div class="share-row mb-3" aria-label="<?= e(__('widgets.share')) ?>">
                            <span class="small text-muted-bwa me-1"><?= e(__('widgets.share')) ?></span>
                            <a href="<?= e('https://wa.me/?text=' . rawurlencode($p['title'] . ' ' . $shareUrl)) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a>
                            <a href="<?= e('https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($shareUrl)) ?>" target="_blank" rel="noopener" aria-label="Facebook"><i class="bi bi-facebook"></i></a>
                            <a href="<?= e('https://pinterest.com/pin/create/button/?url=' . rawurlencode($shareUrl) . '&description=' . rawurlencode((string) $p['title'])) ?>" target="_blank" rel="noopener" aria-label="Pinterest"><i class="bi bi-pinterest"></i></a>
                            <button type="button" data-copy-link="<?= e($shareUrl) ?>" aria-label="<?= e(__('widgets.copy_link')) ?>" title="<?= e(__('widgets.copy_link')) ?>"><i class="bi bi-link-45deg"></i></button>
                        </div>
                    <?php endif; ?>
                    <?php if (\App\Core\App::instance()->isInstalled() && ($market || \App\Services\Theme::current()['details'] === 'accordion')): $parts = compact('p', 'variants', 'sizes', 'materials', 'frames'); ?>
                        <div class="pdp-accordion mb-3">
                            <details open><summary><?= e(__($market ? 'pdp.item_details' : 'product.description')) ?></summary><div class="pdp-acc-body"><?= $this->insert('storefront/product/parts/description', $parts) ?></div></details>
                            <details><summary><?= e(__('product.specifications')) ?></summary><div class="pdp-acc-body"><?= $this->insert('storefront/product/parts/specs', $parts) ?></div></details>
                            <details><summary><?= e(__('product.delivery_returns')) ?></summary><div class="pdp-acc-body"><?= $this->insert('storefront/product/parts/delivery', $parts) ?></div></details>
                            <?php if ($market): $logo = (string) setting('company_logo', ''); $city = trim((string) setting('company_city', '')); ?>
                                <details open class="mp-seller"><summary><?= e(__('pdp.meet_shop')) ?></summary><div class="pdp-acc-body">
                                    <div class="mp-seller-card">
                                        <span class="mp-seller-logo"><?php if ($logo !== ''): ?><img src="<?= e(upload_url($logo)) ?>" alt=""><?php else: ?><?= e(mb_strtoupper(mb_substr(brand(), 0, 1))) ?><?php endif; ?></span>
                                        <span class="mp-seller-text"><strong><?= e(brand()) ?></strong><small><?= e(__('pdp.shop_made_in', ['city' => $city !== '' ? $city : __('pdp.morocco')])) ?></small></span>
                                    </div>
                                    <ul class="mp-seller-facts">
                                        <li><i class="bi bi-brush"></i><?= e(__('product.trust_handmade')) ?></li>
                                        <li><i class="bi bi-clock-history"></i><?= e(__('pdp.made_to_order', ['days' => $prodDays])) ?></li>
                                    </ul>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php if ($whatsapp !== ''): ?><a class="btn btn-outline-dark btn-sm rounded-pill" href="<?= e($whatsapp) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-1"></i><?= e(__('pdp.message_shop')) ?></a><?php endif; ?>
                                        <?php if ($router->has('page.contact')): ?><a class="btn btn-link btn-sm" href="<?= e(route('page.contact')) ?>"><?= e(__('nav.contact')) ?></a><?php endif; ?>
                                    </div>
                                </div></details>
                            <?php endif; ?>
                            <a class="pdp-acc-link" href="#reviews"><?= e(__('product.reviews')) ?> (<?= (int) $p['review_count'] ?>)<i class="bi bi-arrow-down-short"></i></a>
                        </div>
                    <?php endif; ?>
                    <?php if ($studio): ?></div></div><?php endif; ?>
                    <p class="small text-muted-bwa mb-0"><?= e(__('product.sku')) ?>: <span data-sku><?= e($default['sku'] ?? $p['sku']) ?></span></p>
                </div>
            </div>
        </div>
    </div>
</section>
