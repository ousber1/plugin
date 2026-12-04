<?php $this->layout('layouts/admin', ['title' => __('admin.nav_whatsapp')]); ?>
<p class="text-muted-bwa small"><?= e(__('whatsapp.intro')) ?></p>
<h2 class="h6 text-uppercase ls-1 mt-3"><?= e(__('whatsapp.due', ['n' => count($due)])) ?></h2>
<div class="admin-card mb-4"><div class="table-responsive">
    <table class="table table-bwa align-middle">
        <thead><tr><th><?= e(__('support.order')) ?></th><th><?= e(__('admin.customer')) ?></th><th><?= e(__('admin.status')) ?></th><th><?= e(__('whatsapp.message')) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($due as $o): ?>
            <tr>
                <td><a href="<?= e(route('admin.orders.show', ['id' => $o['id']])) ?>"><?= e($o['order_number']) ?></a><div class="small text-muted-bwa"><?= e(format_date((string) $o['placed_at'])) ?></div></td>
                <td><?= e($o['customer_name']) ?><div class="small" dir="ltr"><?= e($o['customer_phone']) ?></div></td>
                <td class="small"><?= e(\App\Services\Sales\OrderStatus::label((string) $o['status'])) ?></td>
                <td class="small"><span class="badge text-bg-light border"><?= e(__('whatsapp.step_' . $o['step'])) ?></span></td>
                <td class="text-end"><form method="post" action="<?= e(route('admin.whatsapp.open', ['order' => $o['id'], 'step' => $o['step']])) ?>" target="_blank"><?= csrf_field() ?><button class="btn btn-sm btn-success" type="submit"><i class="bi bi-whatsapp me-1"></i><?= e(__('whatsapp.open')) ?></button></form></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($due === []): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-whatsapp"></i><?= e(__('whatsapp.none')) ?></div></td></tr><?php endif; ?>
        </tbody>
    </table>
</div></div>
<?php if (can('settings.manage')): ?>
<form method="post" action="<?= e(route('admin.whatsapp.templates')) ?>" class="admin-card" id="templates"><div class="card-body">
    <?= csrf_field() ?>
    <h2 class="h6 text-uppercase ls-1"><?= e(__('whatsapp.templates')) ?></h2>
    <p class="small text-muted-bwa"><?= e(__('whatsapp.placeholders')) ?> <code><?= e(implode(' ', \App\Services\Sales\WhatsappMessages::PLACEHOLDERS)) ?></code></p>
    <?php foreach ($tpl as $step => $byLang): ?>
        <p class="fw-semibold small mb-1 mt-3"><?= e(__('whatsapp.step_' . $step)) ?></p>
        <div class="row g-2">
            <div class="col-md-6"><textarea class="form-control form-control-sm" name="tpl_<?= $step ?>_fr" rows="4" maxlength="1000" aria-label="<?= e(__('whatsapp.step_' . $step)) ?> FR"><?= e($byLang['fr']) ?></textarea></div>
            <div class="col-md-6"><textarea class="form-control form-control-sm" name="tpl_<?= $step ?>_ar" rows="4" maxlength="1000" dir="rtl" aria-label="<?= e(__('whatsapp.step_' . $step)) ?> AR"><?= e($byLang['ar']) ?></textarea></div>
        </div>
    <?php endforeach; ?>
    <div class="mt-3"><label class="form-label small" for="wa-rd"><?= e(__('whatsapp.review_days')) ?></label><input class="form-control form-control-sm" id="wa-rd" type="number" min="0" max="30" name="whatsapp_review_days" value="<?= (int) setting('whatsapp_review_days', 3) ?>" style="width:6rem"></div>
    <button class="btn btn-bwa btn-sm mt-3" type="submit"><?= e(__('common.save')) ?></button>
</div></form>
<?php endif; ?>
