<?php $this->layout('layouts/storefront', ['title' => (string) $order['order_number'], 'noindex' => true]) ?>
<section class="section-sm">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <a class="small text-muted-bwa" href="<?= e(route('customer.orders')) ?>"><i class="bi bi-arrow-<?= is_rtl() ? 'right' : 'left' ?> me-1"></i><?= e(__('account.orders')) ?></a>
                <h1 class="mb-0 mt-1"><?= e($order['order_number']) ?></h1>
                <span class="small text-muted-bwa"><?= e(__('track.placed_on', ['date' => format_date($order['placed_at'], true)])) ?></span>
            </div>
            <a class="btn btn-outline-bwa btn-sm" href="<?= e(route('page.contact', ['order' => $order['order_number']])) ?>"><i class="bi bi-chat-dots me-1"></i><?= e(__('account.contact_support')) ?></a>
        </div>
        <div class="row g-4">
            <div class="col-lg-3"><?= $this->insert('customer/account/_nav', ['current' => 'customer.orders']) ?></div>
            <div class="col-lg-9">
                <div class="card-bwa mb-4"><div class="card-body"><?= $this->insert('storefront/partials/order_timeline', ['order' => $order]) ?></div></div>
                <div class="row g-4">
                    <div class="col-md-7">
                        <div class="card-bwa h-100">
                            <div class="card-header"><?= e(__('account.items')) ?></div>
                            <div class="card-body">
                                <?= $this->insert('storefront/partials/order_items', ['items' => $items]) ?>
                                <?php foreach ($reviewable as $rv): ?>
                                    <form method="post" action="<?= e(route('customer.orders.review', ['number' => $order['order_number']])) ?>" class="border-top pt-3 mt-3" enctype="multipart/form-data" novalidate>
                                        <?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $rv['product_id'] ?>">
                                        <p class="fw-semibold mb-2"><?= e(__('reviews.review_title', ['title' => $rv['title']])) ?></p>
                                        <div class="d-flex flex-wrap gap-3 mb-2" role="radiogroup" aria-label="<?= e(__('reviews.rating')) ?>">
                                            <?php for ($i = 5; $i >= 1; $i--): ?><label class="form-check form-check-inline mb-0"><input class="form-check-input" type="radio" name="rating" value="<?= $i ?>" <?= $i === 5 ? 'checked' : '' ?>> <span class="text-gold"><?= str_repeat('★', $i) ?></span></label><?php endfor; ?>
                                        </div>
                                        <input class="form-control mb-2" name="title" maxlength="191" placeholder="<?= e(__('reviews.title_ph')) ?>" aria-label="<?= e(__('reviews.title_ph')) ?>">
                                        <textarea class="form-control mb-2" name="body" rows="3" maxlength="3000" placeholder="<?= e(__('reviews.body_ph')) ?>" aria-label="<?= e(__('reviews.your_review')) ?>" required></textarea>
                                        <label class="form-label small mb-1" for="rv_photo_<?= (int) $rv['product_id'] ?>"><i class="bi bi-camera me-1"></i><?= e(__('reviews.photo_label')) ?></label>
                                        <input class="form-control form-control-sm mb-1<?= invalid('photo') ?>" type="file" id="rv_photo_<?= (int) $rv['product_id'] ?>" name="photo" accept="image/jpeg,image/png,image/webp">
                                        <?php if (error('photo')): ?><div class="invalid-feedback d-block"><?= e(error('photo')) ?></div><?php endif; ?>
                                        <div class="form-text mb-2"><?= e(__('reviews.photo_help')) ?></div>
                                        <button class="btn btn-outline-bwa btn-sm" type="submit"><?= e(__('reviews.send')) ?></button>
                                        <span class="small text-muted-bwa ms-2"><?= e(__('reviews.moderated')) ?></span>
                                    </form>
                                <?php endforeach; ?>
                                <?= $this->insert('storefront/partials/order_totals', ['order' => $order]) ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <div class="card-bwa mb-4">
                            <div class="card-header"><?= e(__('checkout.delivery')) ?></div>
                            <div class="card-body small">
                                <strong><?= e($order['customer_name']) ?></strong><br><span dir="ltr"><?= e($order['customer_phone']) ?></span><br>
                                <?= e($order['shipping_address']) ?><br><?= e($order['shipping_city']) ?> <?= e((string) $order['shipping_postal_code']) ?>
                                <?php foreach ($shipments as $s): ?>
                                    <div class="shipment-box mt-3"><strong><?= e($s['courier']) ?></strong><?php if ($s['tracking_number']): ?><br><?= e(__('track.tracking_number')) ?> <span dir="ltr"><?= e($s['tracking_number']) ?></span><?php endif; ?></div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="card-bwa mb-4">
                            <div class="card-header"><?= e(__('checkout.payment')) ?></div>
                            <div class="card-body small">
                                <?= e($method['name'] ?? '') ?><br>
                                <span class="badge-status mt-2 d-inline-block <?= $order['payment_status'] === 'paid' ? 'is-success' : '' ?>"><?= e(__('account.payment_' . $order['payment_status'])) ?></span>
                                <?php if ($invoices !== []): ?>
                                    <div class="mt-3">
                                        <?php foreach ($invoices as $inv): ?>
                                            <?php if (app()->router()->has('customer.invoices.download')): ?>
                                                <a class="d-block" href="<?= e(route('customer.invoices.download', ['id' => $inv['id']])) ?>"><i class="bi bi-file-earmark-pdf me-1"></i><?= e($inv['invoice_number']) ?></a>
                                            <?php else: ?>
                                                <span class="d-block"><i class="bi bi-file-earmark-text me-1"></i><?= e($inv['invoice_number']) ?></span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="text-muted-bwa mt-2 mb-0"><?= e(__('account.invoice_after_payment')) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ((bool) setting('reorder_enabled', true) && app()->router()->has('customer.orders.reorder') && !in_array($order['status'], ['new', 'awaiting_confirmation'], true)): ?>
                            <form method="post" action="<?= e(route('customer.orders.reorder', ['number' => $order['order_number']])) ?>" class="mb-3" data-reorder>
                                <?= csrf_field() ?><button class="btn btn-bwa w-100" type="submit"><i class="bi bi-arrow-repeat me-1"></i><?= e(__('account.reorder')) ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if (app()->router()->has('customer.support.create')): ?>
                            <div class="card-bwa mb-3"><div class="card-body small">
                                <p class="fw-semibold mb-1"><i class="bi bi-life-preserver me-1 text-gold"></i><?= e(__('support.problem_title')) ?></p>
                                <p class="text-muted-bwa mb-2"><?= e(__('support.problem_text')) ?></p>
                                <a class="btn btn-sm btn-outline-bwa w-100" href="<?= e(route('customer.support.create') . '?type=' . ($order['status'] === 'delivered' ? 'reprint' : 'question')) ?>"><?= e(__('support.problem_button')) ?></a>
                            </div></div>
                        <?php endif; ?>
                        <?php if ($cancellable): ?>
                            <div class="card-bwa">
                                <div class="card-body">
                                    <form method="post" action="<?= e(route('customer.orders.cancel', ['number' => $order['order_number']])) ?>" data-confirm="<?= e(__('account.confirm_cancel')) ?>">
                                        <?= csrf_field() ?>
                                        <label class="form-label small" for="reason"><?= e(__('account.cancel_reason')) ?></label>
                                        <textarea class="form-control mb-2" id="reason" name="reason" rows="2" maxlength="500"></textarea>
                                        <button class="btn btn-outline-danger btn-sm w-100" type="submit"><?= e(__('account.cancel_order')) ?></button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
