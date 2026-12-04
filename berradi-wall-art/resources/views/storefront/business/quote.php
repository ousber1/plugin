<?php
$this->layout('layouts/storefront', ['seo' => $seo]);
$types = ['' => '—'] + array_combine(\App\Services\Sales\Business::PRODUCT_TYPES, array_map(fn ($t) => __('b2b.type_' . $t), \App\Services\Sales\Business::PRODUCT_TYPES));
?>
<section class="page-hero">
    <div class="container">
        <?= $this->insert('storefront/partials/breadcrumbs', ['crumbs' => [[__('nav.home'), '/'], [__('b2b.nav'), '/business'], [__('b2b.quote_title'), null]]]) ?>
        <h1 class="page-title mt-4"><?= e(__('b2b.quote_title')) ?></h1>
        <p class="page-lead"><?= e(__('b2b.quote_intro')) ?></p>
    </div>
</section>
<section class="section-sm">
    <div class="container">
        <div class="card-bwa"><div class="card-body p-4 p-md-5">
            <form method="post" action="<?= e(route('business.quote.send')) ?>" novalidate data-once>
                <?= csrf_field() ?>
                <div class="hp-field" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <div class="row">
                    <div class="col-md-6"><?= $this->insert('partials/field', ['name' => 'company_name', 'label' => __('b2b.company'), 'required' => true, 'value' => $prefill['company_name'], 'attrs' => 'maxlength="150" autocomplete="organization"']) ?></div>
                    <div class="col-md-6"><?= $this->insert('partials/field', ['name' => 'ice', 'label' => 'ICE', 'value' => $prefill['ice'], 'attrs' => 'inputmode="numeric" maxlength="15"', 'help' => __('b2b.ice_help')]) ?></div>
                    <div class="col-md-4"><?= $this->insert('partials/field', ['name' => 'contact_name', 'label' => __('b2b.contact'), 'required' => true, 'value' => $prefill['contact_name'], 'attrs' => 'autocomplete="name"']) ?></div>
                    <div class="col-md-4"><?= $this->insert('partials/field', ['name' => 'email', 'label' => __('auth.email'), 'type' => 'email', 'required' => true, 'value' => $prefill['email'], 'attrs' => 'autocomplete="email"']) ?></div>
                    <div class="col-md-4"><?= $this->insert('partials/field', ['name' => 'phone', 'label' => __('auth.phone'), 'type' => 'tel', 'required' => true, 'value' => $prefill['phone'], 'attrs' => 'autocomplete="tel"']) ?></div>
                    <div class="col-md-3"><?= $this->insert('partials/field', ['name' => 'city', 'label' => __('checkout.city'), 'attrs' => 'autocomplete="address-level2"']) ?></div>
                    <div class="col-md-3"><?= $this->insert('partials/field', ['name' => 'product_type', 'label' => __('b2b.product_type'), 'type' => 'select', 'options' => $types]) ?></div>
                    <div class="col-md-2"><?= $this->insert('partials/field', ['name' => 'quantity', 'label' => __('b2b.quantity'), 'type' => 'number', 'required' => true, 'value' => '10', 'attrs' => 'min="1" max="100000"']) ?></div>
                    <div class="col-md-2"><?= $this->insert('partials/field', ['name' => 'needed_by', 'label' => __('b2b.needed_by'), 'type' => 'date', 'attrs' => 'min="' . date('Y-m-d') . '"']) ?></div>
                    <div class="col-md-2"><?= $this->insert('partials/field', ['name' => 'budget', 'label' => __('b2b.budget'), 'attrs' => 'maxlength="60"']) ?></div>
                    <div class="col-12"><?= $this->insert('partials/field', ['name' => 'message', 'label' => __('b2b.message'), 'type' => 'textarea', 'rows' => 6, 'required' => true, 'attrs' => 'placeholder="' . e(__('b2b.message_ph')) . '"']) ?></div>
                </div>
                <button type="submit" class="btn btn-bwa btn-lg"><?= e(__('b2b.quote_send')) ?></button>
                <p class="small text-muted-bwa mt-3 mb-0"><?= e(__('b2b.quote_reply', ['days' => (int) setting('b2b_quote_reply_days', 2)])) ?></p>
            </form>
        </div></div>
    </div>
</section>
