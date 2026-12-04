<?php
$this->layout('layouts/admin', ['title' => $t['reference']]);
use App\Services\Sales\Support;
$wa = whatsapp_link((string) $t['phone'], __('support.wa_text', ['name' => (string) $t['first_name'], 'ref' => (string) $t['reference']]));
?>
<p><a href="<?= e(route('admin.support.index')) ?>"><i class="bi bi-arrow-left me-1"></i><?= e(__('admin.nav_support')) ?></a></p>
<div class="row g-4">
    <div class="col-lg-8">
        <h2 class="h5 mb-1"><?= e($t['subject']) ?></h2>
        <p class="small text-muted-bwa"><?= e(__('support.type_' . $t['ticket_type'])) ?><?= $t['reason'] ? ' · ' . e(__('support.reason_' . $t['reason'])) : '' ?> · <?= e(format_date((string) $t['created_at'], true)) ?></p>
        <div class="support-thread">
            <?php foreach ($messages as $m): ?>
                <div class="sm-msg <?= $m['author'] === 'staff' ? 'is-me' : 'is-staff' ?><?= (int) $m['is_internal'] ? ' is-internal' : '' ?>">
                    <div class="sm-meta"><?= e($m['author'] === 'staff' ? (string) ($m['user_name'] ?? brand()) : trim($t['first_name'] . ' ' . $t['last_name'])) ?> · <?= e(format_date((string) $m['created_at'], true)) ?><?= (int) $m['is_internal'] ? ' · <i class="bi bi-lock"></i> ' . e(__('support.internal')) : '' ?></div>
                    <div class="sm-body"><?= nl2br(e($m['body'])) ?></div>
                    <?php if ($m['photos'] !== []): ?><div class="sm-photos"><?php foreach ($m['photos'] as $n => $ph): $u = route('admin.support.photo', ['id' => $t['id'], 'msg' => $m['id'], 'n' => $n]); ?><a href="<?= e($u) ?>" target="_blank" rel="noopener"><img src="<?= e($u) ?>" alt="" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <form method="post" action="<?= e(route('admin.support.reply', ['id' => $t['id']])) ?>" class="admin-card mt-3"><div class="card-body">
            <?= csrf_field() ?>
            <label class="form-label small" for="sp-msg"><?= e(__('support.answer')) ?></label>
            <textarea class="form-control mb-2<?= error('message') ? ' is-invalid' : '' ?>" id="sp-msg" name="message" rows="5" maxlength="4000"><?= e((string) old('message', '')) ?></textarea>
            <?php if (error('message')): ?><div class="invalid-feedback d-block mb-2"><?= e((string) error('message')) ?></div><?php endif; ?>
            <div class="row g-2 align-items-end">
                <div class="col-md-4"><label class="form-label small" for="sp-st"><?= e(__('admin.status')) ?></label><select class="form-select form-select-sm" id="sp-st" name="status"><?php foreach (Support::STATUSES as $s): ?><option value="<?= $s ?>" <?= ($t['status'] === 'open' ? 'waiting_customer' : $t['status']) === $s ? 'selected' : '' ?>><?= e(__('support.st_' . $s)) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-4"><label class="form-label small" for="sp-res"><?= e(__('support.resolution')) ?></label><select class="form-select form-select-sm" id="sp-res" name="resolution"><option value="">—</option><?php foreach (Support::RESOLUTIONS as $s): ?><option value="<?= $s ?>" <?= $t['resolution'] === $s ? 'selected' : '' ?>><?= e(__('support.res_' . $s)) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-4"><label class="form-check mb-1"><input class="form-check-input" type="checkbox" name="internal" value="1"><span class="form-check-label small"><?= e(__('support.internal_note')) ?></span></label></div>
            </div>
            <button class="btn btn-bwa btn-sm mt-3" type="submit"><?= e(__('support.send_reply')) ?></button>
            <p class="small text-muted-bwa mt-2 mb-0"><?= e(__('support.answer_help')) ?></p>
        </div></form>
    </div>
    <div class="col-lg-4">
        <div class="admin-card mb-3"><div class="card-body small">
            <p class="fw-semibold mb-1"><a href="<?= e(route('admin.customers.show', ['id' => $t['customer_id']])) ?>"><?= e(trim($t['first_name'] . ' ' . $t['last_name'])) ?></a></p>
            <div><?= e((string) $t['email']) ?></div><div dir="ltr"><?= e((string) $t['phone']) ?></div>
            <?php if ($wa !== '' && $t['phone']): ?><a class="btn btn-sm btn-outline-success mt-2" href="<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a><?php endif; ?>
        </div></div>
        <?php if ($t['order_number']): ?>
            <div class="admin-card mb-3"><div class="card-body small">
                <p class="fw-semibold mb-1"><?= e(__('support.order')) ?> <a href="<?= e(route('admin.orders.show', ['id' => $t['order_id']])) ?>"><?= e($t['order_number']) ?></a></p>
                <?php if ($item): ?><div><?= e($item['title']) ?> × <?= (int) $item['quantity'] ?> · <?= e(money((string) $item['unit_price'])) ?></div><?php endif; ?>
                <p class="text-muted-bwa mt-2 mb-0"><?= e(__('support.actions_help')) ?></p>
            </div></div>
        <?php endif; ?>
        <?php if ($history !== []): ?>
            <div class="admin-card"><div class="card-body small">
                <p class="fw-semibold mb-1"><?= e(__('support.other_requests')) ?></p>
                <?php foreach ($history as $h): ?><div><a href="<?= e(route('admin.support.show', ['id' => $h['id']])) ?>"><?= e($h['reference']) ?></a> · <?= e(__('support.st_' . $h['status'])) ?></div><?php endforeach; ?>
            </div></div>
        <?php endif; ?>
    </div>
</div>
