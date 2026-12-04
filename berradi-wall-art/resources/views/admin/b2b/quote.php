<?php $this->layout('layouts/admin', ['title' => __('b2b.reference') . ' ' . $r['reference']]); ?>
<p><a href="<?= e(route('admin.b2b.quotes')) ?>"><i class="bi bi-arrow-left me-1"></i><?= e(__('admin.nav_quote_requests')) ?></a></p>
<div class="row g-4">
    <div class="col-lg-7">
        <div class="admin-card"><div class="card-body">
            <h2 class="h5"><?= e($r['company_name']) ?></h2>
            <dl class="row small mb-3">
                <dt class="col-4"><?= e(__('b2b.contact')) ?></dt><dd class="col-8"><?= e($r['contact_name']) ?></dd>
                <dt class="col-4"><?= e(__('auth.email')) ?></dt><dd class="col-8"><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a></dd>
                <dt class="col-4"><?= e(__('auth.phone')) ?></dt><dd class="col-8" dir="ltr"><?= e($r['phone']) ?><?php $wa = whatsapp_link($r['phone'], __('b2b.wa_reply', ['name' => $r['contact_name'], 'ref' => $r['reference']])); if ($wa !== ''): ?> <a class="ms-2" href="<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i></a><?php endif; ?></dd>
                <?php if ($r['ice']): ?><dt class="col-4">ICE</dt><dd class="col-8"><?= e($r['ice']) ?></dd><?php endif; ?>
                <?php if ($r['city']): ?><dt class="col-4"><?= e(__('checkout.city')) ?></dt><dd class="col-8"><?= e($r['city']) ?></dd><?php endif; ?>
                <dt class="col-4"><?= e(__('b2b.quantity')) ?></dt><dd class="col-8"><?= (int) $r['quantity'] ?><?= $r['product_type'] ? ' · ' . e(__('b2b.type_' . $r['product_type'])) : '' ?></dd>
                <?php if ($r['needed_by']): ?><dt class="col-4"><?= e(__('b2b.needed_by')) ?></dt><dd class="col-8"><?= e(format_date((string) $r['needed_by'])) ?></dd><?php endif; ?>
                <?php if ($r['budget']): ?><dt class="col-4"><?= e(__('b2b.budget')) ?></dt><dd class="col-8"><?= e($r['budget']) ?></dd><?php endif; ?>
                <dt class="col-4"><?= e(__('admin.created')) ?></dt><dd class="col-8"><?= e(format_date((string) $r['created_at'])) ?></dd>
            </dl>
            <p class="fw-semibold small mb-1"><?= e(__('b2b.message')) ?></p>
            <div class="border rounded p-3 small" style="white-space:pre-wrap"><?= e($r['message']) ?></div>
        </div></div>
    </div>
    <div class="col-lg-5">
        <div class="admin-card mb-3"><div class="card-body">
            <h2 class="h6 text-uppercase ls-1"><?= e(__('b2b.next_step')) ?></h2>
            <?php if ($quotation): ?>
                <p class="small mb-2"><?= e(__('b2b.linked_quote')) ?> <a href="<?= e(route('admin.quotations.show', ['id' => $quotation['id']])) ?>"><?= e($quotation['quotation_number']) ?></a> · <?= e(money((string) $quotation['grand_total'])) ?></p>
            <?php endif; ?>
            <a class="btn btn-bwa btn-sm" href="<?= e(route('admin.quotations.create') . ($customerId > 0 ? '?customer=' . $customerId : '')) ?>"><i class="bi bi-file-earmark-plus me-1"></i><?= e(__('b2b.make_quote')) ?></a>
            <?php if ($customerId === 0): ?><p class="small text-muted-bwa mt-2 mb-0"><?= e(__('b2b.no_customer_hint')) ?></p><?php endif; ?>
        </div></div>
        <form method="post" action="<?= e(route('admin.b2b.quotes.update', ['id' => $r['id']])) ?>" class="admin-card"><div class="card-body">
            <?= csrf_field() ?>
            <label class="form-label small" for="qr-status"><?= e(__('occasions.status')) ?></label>
            <select class="form-select form-select-sm mb-2" id="qr-status" name="status"><?php foreach (\App\Services\Sales\Business::QUOTE_STATUSES as $st): ?><option value="<?= $st ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= e(__('b2b.qs_' . $st)) ?></option><?php endforeach; ?></select>
            <?php if ($quotations !== []): ?>
                <label class="form-label small" for="qr-q"><?= e(__('b2b.linked_quote')) ?></label>
                <select class="form-select form-select-sm mb-2" id="qr-q" name="quotation_id"><option value=""></option><?php foreach ($quotations as $q): ?><option value="<?= (int) $q['id'] ?>" <?= (int) $r['quotation_id'] === (int) $q['id'] ? 'selected' : '' ?>><?= e($q['quotation_number'] . ' · ' . $q['status']) ?></option><?php endforeach; ?></select>
            <?php endif; ?>
            <label class="form-label small" for="qr-notes"><?= e(__('b2b.notes')) ?></label>
            <textarea class="form-control form-control-sm mb-2" id="qr-notes" name="admin_notes" rows="4"><?= e((string) $r['admin_notes']) ?></textarea>
            <button class="btn btn-sm btn-bwa" type="submit"><?= e(__('common.save')) ?></button>
        </div></form>
    </div>
</div>
