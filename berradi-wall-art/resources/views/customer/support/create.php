<?php
$this->layout('layouts/storefront', ['seo' => $seo]);
use App\Services\Sales\Support;
$type = (string) old('type', $type);
$reasons = array_combine(Support::REASONS, array_map(fn ($r) => __('support.reason_' . $r), Support::REASONS));
$selItem = (string) old('order_item_id', '');
?>
<section class="section-sm">
    <div class="container">
        <h1 class="mb-4"><?= e(__('support.new_title')) ?></h1>
        <div class="row g-4">
            <div class="col-lg-3"><?= $this->insert('customer/account/_nav', ['current' => 'customer.support']) ?></div>
            <div class="col-lg-9">
                <form method="post" action="<?= e(route('customer.support.store')) ?>" enctype="multipart/form-data" class="card-bwa support-form" novalidate data-once data-support-form>
                    <?= csrf_field() ?>
                    <div class="card-body p-4">
                        <fieldset class="mb-3">
                            <legend class="form-label"><?= e(__('support.what')) ?></legend>
                            <div class="support-types">
                                <?php foreach (Support::TYPES as $t): ?>
                                    <label class="support-type"><input type="radio" name="type" value="<?= $t ?>" <?= $type === $t ? 'checked' : '' ?>><span><i class="bi <?= ['return' => 'bi-arrow-return-left', 'exchange' => 'bi-arrow-left-right', 'reprint' => 'bi-printer', 'question' => 'bi-chat-dots'][$t] ?>"></i><?= e(__('support.type_' . $t)) ?><small><?= e(__('support.type_help_' . $t)) ?></small></span></label>
                                <?php endforeach; ?>
                            </div>
                            <?php if (error('type')): ?><div class="text-danger small mt-1"><?= e((string) error('type')) ?></div><?php endif; ?>
                        </fieldset>

                        <div data-for-claim>
                            <?php if ($returnable === []): ?>
                                <div class="alert alert-info small"><?= e(__('support.no_returnable', ['days' => (int) setting('returns_window_days', 14)])) ?></div>
                            <?php else: ?>
                                <label class="form-label" for="sv-item"><?= e(__('support.which_item')) ?> <span class="text-gold">*</span></label>
                                <select class="form-select<?= error('order_item_id') ? ' is-invalid' : '' ?>" id="sv-item" name="order_item_id">
                                    <option value=""><?= e(__('support.choose_item')) ?></option>
                                    <?php foreach ($returnable as $o): ?>
                                        <optgroup label="<?= e($o['order_number'] . ' · ' . format_date((string) $o['delivered_at'])) ?>">
                                            <?php foreach ($o['items'] as $it): ?><option value="<?= (int) $it['id'] ?>" <?= $selItem === (string) $it['id'] ? 'selected' : '' ?>><?= e($it['title'] . ' × ' . (int) $it['quantity'] . ($it['personalised'] ? ' · ' . __('support.personalised') : '')) ?></option><?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (error('order_item_id')): ?><div class="invalid-feedback d-block"><?= e((string) error('order_item_id')) ?></div><?php endif; ?>
                                <div class="mt-3"><?= $this->insert('partials/field', ['name' => 'reason', 'label' => __('support.reason'), 'type' => 'select', 'options' => ['' => '—'] + $reasons]) ?></div>
                                <p class="small text-muted-bwa"><i class="bi bi-info-circle me-1"></i><?= e(__('support.personalised_rule')) ?></p>
                            <?php endif; ?>
                        </div>

                        <div data-for-question>
                            <?= $this->insert('partials/field', ['name' => 'order_id', 'label' => __('support.order_optional'), 'type' => 'select', 'value' => (string) old('order_id', ''),
                                'options' => ['' => '—'] + array_column(array_map(fn ($o) => ['k' => (string) $o['id'], 'v' => $o['order_number']], $orders), 'v', 'k')]) ?>
                            <?= $this->insert('partials/field', ['name' => 'subject', 'label' => __('support.subject'), 'attrs' => 'maxlength="200"']) ?>
                        </div>

                        <?= $this->insert('partials/field', ['name' => 'message', 'label' => __('support.message'), 'type' => 'textarea', 'rows' => 5, 'required' => true, 'attrs' => 'maxlength="4000" placeholder="' . e(__('support.message_ph')) . '"']) ?>
                        <p class="form-label mb-1"><?= e(__('support.photos')) ?></p>
                        <p class="small text-muted-bwa mb-2"><?= e(__('support.photos_help')) ?></p>
                        <div class="row g-2 mb-3">
                            <?php for ($i = 1; $i <= Support::MAX_PHOTOS; $i++): ?><div class="col-md-4"><input class="form-control form-control-sm<?= $i === 1 && error('photo_1') ? ' is-invalid' : '' ?>" type="file" name="photo_<?= $i ?>" accept="image/jpeg,image/png,image/webp" aria-label="<?= e(__('support.photos') . ' ' . $i) ?>"></div><?php endfor; ?>
                        </div>
                        <?php if (error('photo_1')): ?><div class="text-danger small mb-3"><?= e((string) error('photo_1')) ?></div><?php endif; ?>
                        <button class="btn btn-bwa btn-lg" type="submit"><?= e(__('support.send')) ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>
