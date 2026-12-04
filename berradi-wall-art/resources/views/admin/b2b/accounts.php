<?php
$this->layout('layouts/admin', ['title' => __('admin.nav_b2b')]);
$tabs = ['pending' => __('b2b.st_pending'), 'approved' => __('b2b.st_approved'), 'rejected' => __('b2b.st_rejected'), 'all' => __('b2b.st_all')];
?>
<p class="text-muted-bwa small"><?= e(__('b2b.admin_intro')) ?></p>
<ul class="nav nav-pills mb-3 gap-1">
    <?php foreach ($tabs as $k => $label): ?><li class="nav-item"><a class="nav-link<?= $filter === $k ? ' active' : '' ?>" href="<?= e(route('admin.b2b.accounts', ['status' => $k])) ?>"><?= e($label) ?><?= isset($counts[$k]) ? ' <span class="badge text-bg-light">' . (int) $counts[$k] . '</span>' : '' ?></a></li><?php endforeach; ?>
</ul>
<div class="admin-card">
    <div class="table-responsive">
        <table class="table table-bwa align-middle">
            <thead><tr><th><?= e(__('b2b.company')) ?></th><th><?= e(__('admin.customer')) ?></th><th><?= e(__('b2b.sector')) ?></th><th class="text-end"><?= e(__('admin.orders')) ?></th><th><?= e(__('b2b.decision')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $c): ?>
                <tr>
                    <td><strong><?= e((string) $c['company_name']) ?></strong><?= $c['ice'] ? '<div class="small text-muted-bwa">ICE ' . e((string) $c['ice']) . '</div>' : '' ?>
                        <?php if ($c['business_requested_at']): ?><div class="small text-muted-bwa"><?= e(format_date((string) $c['business_requested_at'])) ?></div><?php endif; ?></td>
                    <td><a href="<?= e(route('admin.customers.show', ['id' => $c['id']])) ?>"><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></a><div class="small text-muted-bwa"><?= e((string) $c['email']) ?></div><div class="small" dir="ltr"><?= e((string) $c['phone']) ?></div></td>
                    <td class="small"><?= e($c['business_sector'] ? __('b2b.sector_' . $c['business_sector']) : '—') ?></td>
                    <td class="text-end small"><?= (int) $c['orders'] ?><div class="text-muted-bwa"><?= e(money((string) $c['spent'])) ?></div></td>
                    <td>
                        <form method="post" action="<?= e(route('admin.b2b.decide', ['id' => $c['id']])) ?>" class="d-flex flex-wrap gap-1 align-items-center">
                            <?= csrf_field() ?>
                            <select class="form-select form-select-sm" name="business_status" style="width:auto" aria-label="<?= e(__('b2b.decision')) ?>">
                                <?php foreach (['pending', 'approved', 'rejected', 'none'] as $st): ?><option value="<?= $st ?>" <?= $c['business_status'] === $st ? 'selected' : '' ?>><?= e(__('b2b.st_' . $st)) ?></option><?php endforeach; ?>
                            </select>
                            <div class="input-group input-group-sm" style="width:7rem"><input class="form-control" name="business_discount" inputmode="decimal" value="<?= e(rtrim(rtrim((string) $c['business_discount'], '0'), '.') ?: '10') ?>" aria-label="<?= e(__('b2b.discount')) ?>"><span class="input-group-text">%</span></div>
                            <button class="btn btn-sm btn-bwa" type="submit"><?= e(__('common.save')) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-briefcase"></i><?= e(__('common.no_results')) ?></div></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php if (can('settings.manage') || can('customers.manage')): ?>
<form method="post" action="<?= e(route('admin.b2b.settings')) ?>" class="admin-card mt-4">
    <?= csrf_field() ?>
    <div class="card-body d-flex flex-wrap gap-3 align-items-end">
        <label class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" name="b2b_enabled" value="1" <?= (bool) setting('b2b_enabled', true) ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('b2b.enabled_switch')) ?></span></label>
        <div><label class="form-label small" for="b2b-days"><?= e(__('b2b.reply_days')) ?></label><input class="form-control form-control-sm" id="b2b-days" type="number" min="1" max="30" name="b2b_quote_reply_days" value="<?= (int) setting('b2b_quote_reply_days', 2) ?>" style="width:6rem"></div>
        <button class="btn btn-sm btn-outline-bwa" type="submit"><?= e(__('common.save')) ?></button>
        <a class="small ms-auto" href="<?= e(url('business')) ?>" target="_blank" rel="noopener"><?= e(__('b2b.see_page')) ?> <i class="bi bi-box-arrow-up-right"></i></a>
    </div>
</form>
<?php endif; ?>
