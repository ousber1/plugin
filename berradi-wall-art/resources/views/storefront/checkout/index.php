<?php
$this->layout('layouts/storefront', ['seo' => $seo]);
$guest = $customer === null;
$selectedMethod = (string) ($selectedMethod ?? old('payment_method', $methods[0]['code'] ?? ''));
$payNote = trim((string) setting(locale() === 'ar' ? 'payment_checkout_note_ar' : 'payment_checkout_note', ''));
?>
<section class="section-sm">
    <div class="container">
        <nav class="crumbs-line small mb-2" aria-label="breadcrumb"><a href="<?= e(route('home')) ?>"><i class="bi bi-house me-1"></i><?= e(__('nav.home')) ?></a><i class="bi bi-chevron-<?= is_rtl() ? 'left' : 'right' ?> mx-2"></i><a href="<?= e(route('cart.index')) ?>"><?= e(__('cart.title')) ?></a><i class="bi bi-chevron-<?= is_rtl() ? 'left' : 'right' ?> mx-2"></i><span><?= e(__('checkout.title')) ?></span></nav>
        <div class="co-head">
            <h1 class="page-title"><?= e(__('checkout.title')) ?></h1>
            <ol class="co-steps" aria-label="<?= e(__('checkout.steps')) ?>">
                <li class="is-done"><a href="<?= e(route('cart.index')) ?>"><span class="co-step-num"><i class="bi bi-check-lg"></i></span><span class="co-step-label"><?= e(__('checkout.step_cart')) ?></span></a></li>
                <li class="is-current" data-step-link="co-contact"><a href="#co-contact"><span class="co-step-num">2</span><span class="co-step-label"><?= e(__('checkout.step_info')) ?></span></a></li>
                <li data-step-link="co-address"><a href="#co-address"><span class="co-step-num">3</span><span class="co-step-label"><?= e(__('checkout.step_delivery')) ?></span></a></li>
                <li data-step-link="co-payment"><a href="#co-payment"><span class="co-step-num">4</span><span class="co-step-label"><?= e(__('checkout.step_payment')) ?></span></a></li>
            </ol>
        </div>
        <?php if (error('cart') || error('coupon')): ?>
            <div class="alert alert-danger"><?= e(error('cart') ?? error('coupon')) ?> <a href="<?= e(route('cart.index')) ?>"><?= e(__('checkout.review_cart')) ?></a></div>
        <?php endif; ?>
        <form method="post" action="<?= e(route('checkout.place')) ?>" novalidate data-once data-checkout data-shipping-url="<?= e(route('cart.shipping')) ?>" data-totals-url="<?= e(route('checkout.totals')) ?>">
            <?= csrf_field() ?>
            <div class="row g-4">
                <div class="col-lg-7">
                    <?php if ($guest): ?>
                        <div class="checkout-login card-bwa p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="small"><i class="bi bi-person-circle me-2 text-gold"></i><?= e(__('checkout.have_account')) ?></span>
                            <a class="btn btn-sm btn-outline-bwa" href="<?= e(route('customer.login')) ?>"><?= e(__('auth.sign_in')) ?></a>
                        </div>
                    <?php endif; ?>

                    <div class="card-bwa co-card mb-4" id="co-contact">
                        <div class="co-card-head"><span class="co-ico"><i class="bi bi-envelope"></i></span><div><h2><?= e(__('checkout.contact_title')) ?></h2><p><?= e(__('checkout.contact_sub')) ?></p></div></div>
                        <div class="card-body">
                            <?php if ($addresses !== []): ?>
                                <div class="saved-addresses mb-3">
                                    <span class="filter-title"><?= e(__('checkout.saved_addresses')) ?></span>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ($addresses as $a): ?>
                                            <button type="button" class="chip-btn" data-fill-address="<?= e(json_encode(['full_name' => $a['full_name'], 'phone' => $a['phone'], 'city' => $a['city'], 'address' => trim($a['address_line1'] . ' ' . $a['address_line2']), 'postal_code' => $a['postal_code']], JSON_UNESCAPED_UNICODE)) ?>">
                                                <i class="bi bi-geo-alt"></i><?= e(($a['label'] ?: $a['city']) . ' — ' . mb_substr($a['address_line1'], 0, 28)) ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <div class="row">
                                <div class="col-md-6"><?= $this->insert('partials/field', ['name' => 'full_name', 'label' => __('checkout.full_name'), 'value' => $prefill['full_name'], 'required' => true, 'attrs' => 'autocomplete="name"']) ?></div>
                                <div class="col-md-6"><?= $this->insert('partials/field', ['name' => 'phone', 'label' => __('auth.phone'), 'type' => 'tel', 'value' => $prefill['phone'], 'required' => true, 'placeholder' => '06 00 00 00 00', 'attrs' => 'autocomplete="tel"', 'help' => __('checkout.phone_help')]) ?></div>
                                <div class="col-12"><?= $this->insert('partials/field', ['name' => 'email', 'label' => __('auth.email') . ($guest && !(bool) setting('checkout_require_email', false) ? ' (' . __('checkout.recommended') . ')' : ''), 'required' => $guest && (bool) setting('checkout_require_email', false), 'type' => 'email', 'value' => $prefill['email'], 'attrs' => 'autocomplete="email"' . ($guest ? '' : ' readonly'), 'help' => __('checkout.email_help')]) ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="card-bwa co-card mb-4" id="co-address">
                        <div class="co-card-head"><span class="co-ico"><i class="bi bi-geo-alt"></i></span><div><h2><?= e(__('checkout.address_title')) ?></h2><p><?= e(__('checkout.address_sub')) ?></p></div></div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4">
                                    <label class="form-label" for="f_country"><?= e(__('checkout.country')) ?></label>
                                    <select class="form-select mb-3" id="f_country" name="country"><option value="MA" selected><?= e(__('checkout.morocco')) ?></option></select>
                                </div>
                                <div class="col-md-8"><?= $this->insert('partials/field', ['name' => 'city', 'label' => __('checkout.city'), 'value' => $prefill['city'], 'required' => true, 'attrs' => 'list="ma-cities" autocomplete="address-level2" data-city']) ?></div>
                                <?php $mainCities = array_values(array_slice(array_unique(array_merge(array_values(array_intersect(['Casablanca', 'Rabat', 'Marrakech', 'Fès', 'Tanger', 'Agadir', 'El Jadida'], $cities)), $cities)), 0, 6)); ?>
                                <?php if ($mainCities !== []): ?>
                                    <div class="col-12 co-cities mb-3"><span class="co-cities-label"><i class="bi bi-geo"></i><?= e(__('checkout.main_cities')) ?></span><?php foreach ($mainCities as $mc): ?><button type="button" class="co-city" data-city-chip="<?= e($mc) ?>"><i class="bi bi-geo-alt"></i><?= e($mc) ?></button><?php endforeach; ?></div>
                                <?php endif; ?>
                                <div class="col-md-8"><?= $this->insert('partials/field', ['name' => 'address', 'label' => __('checkout.address'), 'value' => $prefill['address'], 'required' => true, 'attrs' => 'autocomplete="street-address"', 'placeholder' => __('checkout.address_placeholder')]) ?></div>
                                <div class="col-md-4"><?= $this->insert('partials/field', ['name' => 'postal_code', 'label' => __('checkout.postal_code'), 'value' => $prefill['postal_code'], 'attrs' => 'autocomplete="postal-code" inputmode="numeric"']) ?></div>
                                <div class="col-12"><?= $this->insert('partials/field', ['name' => 'delivery_instructions', 'label' => __('checkout.instructions'), 'type' => 'textarea', 'rows' => 2, 'placeholder' => __('checkout.instructions_placeholder')]) ?></div>
                            </div>
                            <datalist id="ma-cities"><?php foreach ($cities as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
                            <?php if (!$guest): ?>
                                <div class="form-check"><input class="form-check-input" type="checkbox" name="save_address" value="1" id="save_address" <?= $addresses === [] ? 'checked' : '' ?>><label class="form-check-label small" for="save_address"><?= e(__('checkout.save_address')) ?></label></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card-bwa co-card mb-4" id="co-payment">
                        <div class="co-card-head"><span class="co-ico"><i class="bi bi-credit-card-2-front"></i></span><div><h2><?= e(__('checkout.payment')) ?></h2><p><?= e(__('checkout.payment_sub')) ?></p></div></div>
                        <div class="card-body">
                            <div class="alert alert-warning mb-0<?= ($offered ?? array_column($methods, 'code')) === [] ? '' : ' d-none' ?>" data-no-payment><?= e(__('checkout.no_payment_method')) ?></div>
                            <div class="payment-methods">
                                <?php foreach ($methods as $m): $adj = \App\Services\Payments\PaymentRegistry::adjustmentLabel($m); ?>
                                    <label class="payment-option<?= in_array($m['code'], $offered ?? array_column($methods, 'code'), true) ? '' : ' d-none' ?>" data-payment-option="<?= e($m['code']) ?>">
                                        <input type="radio" name="payment_method" value="<?= e($m['code']) ?>" <?= $selectedMethod === $m['code'] ? 'checked' : '' ?>>
                                        <span class="po-body">
                                            <strong>
                                                <?php if (!empty($m['logo'])): ?><img class="po-logo" src="<?= e(upload_url((string) $m['logo'])) ?>" alt="" loading="lazy">
                                                <?php else: ?><i class="bi <?= ['cod' => 'bi-cash-coin', 'bank_transfer' => 'bi-bank', 'manual' => 'bi-receipt'][$m['code']] ?? 'bi-credit-card' ?> me-2"></i><?php endif; ?>
                                                <?= e($m['name']) ?>
                                                <?php if (!empty($m['badge'])): ?><span class="po-badge"><?= e((string) $m['badge']) ?></span><?php endif; ?>
                                                <?php if ($adj !== ''): ?><span class="po-adj<?= (int) $m['fee_is_discount'] === 1 ? ' is-discount' : '' ?>"><?= e($adj) ?></span><?php endif; ?>
                                            </strong>
                                            <?php if (!empty($m['description'])): ?><small><?= e($m['description']) ?></small><?php endif; ?>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="small text-muted-bwa mt-2 mb-0 d-none" data-payment-changed><i class="bi bi-info-circle me-1"></i><?= e(__('payment_methods.list_changed')) ?></p>
                            <?php if (error('payment_method')): ?><div class="invalid-feedback d-block"><?= e(error('payment_method')) ?></div><?php endif; ?>
                            <p class="small text-muted-bwa mt-3 mb-0"><i class="bi bi-info-circle me-1"></i><?= e($payNote !== '' ? $payNote : __('checkout.no_online_charge')) ?></p>
                        </div>
                    </div>

                    <?php if ($guest): ?>
                        <div class="card-bwa co-card mb-4">
                            <div class="co-card-head"><span class="co-ico"><i class="bi bi-person"></i></span><div><h2><?= e(__('checkout.account_optional')) ?></h2></div></div>
                            <div class="card-body">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="create_account" value="1" id="create_account" <?= old('create_account') ? 'checked' : '' ?> data-toggle-target="#account-fields">
                                    <label class="form-check-label" for="create_account"><?= e(__('checkout.create_account')) ?></label>
                                </div>
                                <div id="account-fields" class="row <?= old('create_account') ? '' : 'd-none' ?>">
                                    <div class="col-md-6"><?= $this->insert('partials/field', ['name' => 'password', 'label' => __('auth.password'), 'type' => 'password', 'autocomplete' => 'new-password', 'help' => __('auth.password_rules')]) ?></div>
                                    <div class="col-md-6"><?= $this->insert('partials/field', ['name' => 'password_confirmation', 'label' => __('auth.password_confirm'), 'type' => 'password', 'autocomplete' => 'new-password']) ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php $cartRow = \App\Services\Sales\CartService::current(false); $giftOn = (bool) old('is_gift', !empty($cartRow['gift_wrap']) && (bool) setting('gift_wrap_enabled', false)); ?>
                    <div class="card-bwa co-card mb-4 gift-box">
                        <div class="card-body">
                            <label class="form-check form-switch mb-0 gift-switch">
                                <input class="form-check-input" type="checkbox" role="switch" name="is_gift" value="1" id="is_gift" data-toggle-target="#gift-fields" <?= $giftOn ? 'checked' : '' ?>>
                                <span class="form-check-label"><i class="bi bi-gift me-1 text-gold"></i><strong><?= e(__('gift.is_gift')) ?></strong> <span class="small text-muted-bwa d-block d-sm-inline"><?= e(__('gift.is_gift_help')) ?></span></span>
                            </label>
                            <div id="gift-fields" class="mt-3 <?= $giftOn ? '' : 'd-none' ?>">
                                <?php if ((bool) setting('gift_wrap_enabled', false)): ?>
                                    <label class="gift-option">
                                        <input class="form-check-input" type="checkbox" name="gift_wrap" value="1" data-gift-wrap data-url="<?= e(route('cart.gift_wrap')) ?>" <?= !empty($cartRow['gift_wrap']) ? 'checked' : '' ?>>
                                        <span><strong><?= e(__('gift.wrap')) ?></strong> <span class="text-gold">+<?= e(money((string) setting('gift_wrap_price', '0'))) ?></span><small class="d-block text-muted-bwa"><?= e(__('gift.wrap_help')) ?></small></span>
                                    </label>
                                <?php endif; ?>
                                <?php if ((bool) setting('gift_message_enabled', false)): ?>
                                    <label class="form-label mt-3" for="gift_message"><?= e(__('gift.message')) ?></label>
                                    <textarea class="form-control<?= invalid('gift_message') ?>" id="gift_message" name="gift_message" rows="3" maxlength="400" dir="auto" data-count placeholder="<?= e(__('gift.message_ph')) ?>"><?= e((string) old('gift_message', '')) ?></textarea>
                                    <div class="form-text"><?= e(__('gift.message_help')) ?></div>
                                <?php endif; ?>
                                <label class="gift-option mt-3"><input class="form-check-input" type="checkbox" name="gift_hide_prices" value="1" <?= old('gift_hide_prices', '1') ? 'checked' : '' ?>><span><strong><?= e(__('gift.hide_prices')) ?></strong><small class="d-block text-muted-bwa"><?= e(__('gift.hide_prices_help')) ?></small></span></label>
                                <div class="row g-2 mt-2">
                                    <div class="col-md-6"><?= $this->insert('partials/field', ['name' => 'recipient_name', 'label' => __('gift.recipient_name'), 'help' => __('gift.recipient_help')]) ?></div>
                                    <div class="col-md-6"><?= $this->insert('partials/field', ['name' => 'recipient_phone', 'label' => __('gift.recipient_phone'), 'type' => 'tel']) ?></div>
                                    <?php if ((bool) setting('gift_delivery_date_enabled', false)): $earliest = date('Y-m-d', strtotime('+' . ((int) setting('production_days', 3) + (int) setting('shipping_min_days', 2)) . ' days')); ?>
                                        <div class="col-md-6"><?= $this->insert('partials/field', ['name' => 'requested_delivery_date', 'label' => __('gift.date'), 'type' => 'date', 'attrs' => 'min="' . $earliest . '" max="' . date('Y-m-d', strtotime('+120 days')) . '"', 'help' => __('gift.date_help', ['date' => format_date($earliest)])]) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php if ((bool) setting('checkout_notes_enabled', true)): ?><?= $this->insert('partials/field', ['name' => 'customer_notes', 'label' => __('checkout.notes'), 'type' => 'textarea', 'rows' => 2]) ?><?php endif; ?>
                </div>

                <div class="col-lg-5">
                    <div class="summary-stack">
                    <div class="card-bwa summary-card">
                        <h2 class="summary-title"><?= e(__('cart.summary_title')) ?> <small>(<?= (int) $totals['item_count'] ?>)</small></h2>
                        <div class="card-body">
                            <ul class="order-lines compact list-unstyled">
                                <?php foreach ($lines as $l): ?>
                                    <li>
                                        <span class="ol-thumb"><?php if ($l['preview_url']): ?><img src="<?= e($l['preview_url']) ?>" alt=""><?php else: ?><i class="bi bi-image"></i><?php endif; ?><span class="ol-qty"><?= (int) $l['quantity'] ?></span></span>
                                        <span class="ol-main"><strong><?= e($l['title']) ?></strong><small><?= e($l['details']) ?></small></span>
                                        <span class="ol-total"><?= e(money($l['line_total'])) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div data-totals><?= $this->insert('storefront/partials/totals', ['totals' => $totals]) ?></div>
                            <?php if ($guest && (bool) setting('checkout_remember_details', true)): ?>
                                <div class="form-check mt-3 small" data-remember-box data-l-filled="<?= e(__('checkout.remember_filled')) ?>" data-l-forget="<?= e(__('checkout.remember_forget')) ?>">
                                    <input class="form-check-input" type="checkbox" id="remember_details" data-remember-details>
                                    <label class="form-check-label" for="remember_details"><?= e(__('checkout.remember_details')) ?></label>
                                    <div class="text-muted-bwa"><?= e(__('checkout.remember_help')) ?></div>
                                </div>
                            <?php endif; ?>
                            <div class="form-check mt-4">
                                <input class="form-check-input<?= invalid('accept_terms') ?>" type="checkbox" name="accept_terms" value="1" id="accept_terms">
                                <label class="form-check-label small" for="accept_terms"><?= e(__('checkout.terms_before')) ?> <a href="<?= e(route('page.terms')) ?>" target="_blank"><?= e(__('pages.terms')) ?></a>.</label>
                                <?php if (error('accept_terms')): ?><div class="invalid-feedback d-block"><?= e(__('auth.terms_required')) ?></div><?php endif; ?>
                            </div>
                            <button type="submit" class="btn btn-bwa btn-lg w-100 mt-3" data-loading="<?= e(__('checkout.placing')) ?>" <?= $methods === [] || $totals['has_unavailable'] ? 'disabled' : '' ?>><i class="bi bi-lock me-2"></i><?= e(__('checkout.place_order')) ?></button>
                            <p class="small text-muted-bwa text-center mt-2 mb-0"><?= e(__('checkout.confirm_call')) ?></p>
                        </div>
                    </div>
                    <div class="card-bwa trust-card co-info">
                        <ul>
                            <li><i class="bi bi-truck"></i><span><strong><?= e(__('cart.trust_delivery')) ?></strong><small><?= e(__('checkout.info_delivery')) ?></small></span></li>
                            <li><i class="bi bi-cash-coin"></i><span><strong><?= e(__('cart.trust_cod')) ?></strong><small><?= e(__('checkout.info_cod')) ?></small></span></li>
                            <?php $wa = whatsapp_link(null, __('common.whatsapp_greeting')); if ($wa !== ''): ?><li><i class="bi bi-whatsapp"></i><span><strong><?= e(__('checkout.info_help')) ?></strong><small><a href="<?= e($wa) ?>" target="_blank" rel="noopener"><?= e(__('checkout.info_whatsapp')) ?></a></small></span></li><?php endif; ?>
                            <li><i class="bi bi-box-seam"></i><span><strong><?= e(__('cart.trust_tracking')) ?></strong><small><?= e(__('checkout.info_tracking')) ?></small></span></li>
                        </ul>
                    </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</section>
