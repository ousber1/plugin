<?php
$this->layout('layouts/admin', ['title' => __('admin.nav_support')]);
use App\Services\Sales\Support;
?>
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="admin-card"><div class="card-body"><div class="small text-muted-bwa"><?= e(__('support.k_active')) ?></div><div class="h4 mb-0"><?= (int) ($stats['active'] ?? 0) ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="admin-card"><div class="card-body"><div class="small text-muted-bwa"><?= e(__('support.k_unread')) ?></div><div class="h4 mb-0"><?= (int) ($stats['unread'] ?? 0) ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="admin-card"><div class="card-body"><div class="small text-muted-bwa"><?= e(__('support.k_claims')) ?></div><div class="h4 mb-0"><?= (int) ($stats['claims30'] ?? 0) ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="admin-card"><div class="card-body"><div class="small text-muted-bwa"><?= e(__('support.k_time')) ?></div><div class="h4 mb-0"><?= $stats['avg_hours'] !== null ? e(__('support.hours', ['n' => (int) round((float) $stats['avg_hours'])])) : '—' ?></div></div></div></div>
</div>
<?php if ($reasons !== []): ?><p class="small text-muted-bwa"><?= e(__('support.top_reasons')) ?> <?php foreach ($reasons as $r): ?><span class="badge text-bg-light border me-1"><?= e(__('support.reason_' . $r['reason'])) ?> · <?= (int) $r['n'] ?></span><?php endforeach; ?></p><?php endif; ?>
<form method="get" class="filter-bar mb-3">
    <select class="form-select" name="status" aria-label="<?= e(__('admin.status')) ?>">
        <option value="active" <?= $f === 'active' ? 'selected' : '' ?>><?= e(__('support.f_active')) ?></option>
        <option value="all" <?= $f === 'all' ? 'selected' : '' ?>><?= e(__('b2b.st_all')) ?></option>
        <?php foreach (Support::STATUSES as $s): ?><option value="<?= $s ?>" <?= $f === $s ? 'selected' : '' ?>><?= e(__('support.st_' . $s)) ?></option><?php endforeach; ?>
    </select>
    <select class="form-select" name="type" aria-label="<?= e(__('support.what')) ?>">
        <option value=""><?= e(__('b2b.st_all')) ?></option>
        <?php foreach (Support::TYPES as $s): ?><option value="<?= $s ?>" <?= $type === $s ? 'selected' : '' ?>><?= e(__('support.type_' . $s)) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-outline-bwa" type="submit"><?= e(__('admin.apply')) ?></button>
</form>
<div class="admin-card"><div class="table-responsive">
    <table class="table table-bwa align-middle">
        <thead><tr><th><?= e(__('support.reference')) ?></th><th><?= e(__('admin.customer')) ?></th><th><?= e(__('support.subject')) ?></th><th><?= e(__('admin.status')) ?></th><th><?= e(__('admin.date')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $t): ?>
            <tr class="<?= (int) $t['staff_unread'] ? 'fw-semibold' : '' ?>">
                <td><a href="<?= e(route('admin.support.show', ['id' => $t['id']])) ?>"><?= e($t['reference']) ?></a><?= (int) $t['staff_unread'] ? ' <span class="badge text-bg-warning">' . e(__('support.new_answer')) . '</span>' : '' ?></td>
                <td><?= e(trim($t['first_name'] . ' ' . $t['last_name'])) ?><?= $t['order_number'] ? '<div class="small text-muted-bwa">' . e($t['order_number']) . '</div>' : '' ?></td>
                <td><?= e($t['subject']) ?><div class="small text-muted-bwa"><?= e(__('support.type_' . $t['ticket_type'])) ?><?= $t['reason'] ? ' · ' . e(__('support.reason_' . $t['reason'])) : '' ?></div></td>
                <td><span class="badge-status <?= in_array($t['status'], ['resolved', 'closed'], true) ? 'is-success' : ($t['status'] === 'open' ? 'is-dark' : '') ?>"><?= e(__('support.st_' . $t['status'])) ?></span><?= $t['resolution'] ? '<div class="small">' . e(__('support.res_' . $t['resolution'])) . '</div>' : '' ?></td>
                <td class="small"><?= e(format_date((string) ($t['last_message_at'] ?? $t['created_at']), true)) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($rows === []): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-life-preserver"></i><?= e(__('common.no_results')) ?></div></td></tr><?php endif; ?>
        </tbody>
    </table>
</div></div>
<form method="post" action="<?= e(route('admin.support.settings')) ?>" class="admin-card mt-4"><div class="card-body d-flex flex-wrap gap-3 align-items-end">
    <?= csrf_field() ?>
    <div><label class="form-label small" for="rw"><?= e(__('support.window')) ?></label><div class="input-group input-group-sm" style="width:9rem"><input class="form-control" id="rw" type="number" min="0" max="90" name="returns_window_days" value="<?= (int) setting('returns_window_days', 14) ?>"><span class="input-group-text"><?= e(__('occasions.days')) ?></span></div></div>
    <label class="form-check form-switch mb-1"><input class="form-check-input" type="checkbox" role="switch" name="returns_photo_required" value="1" <?= (bool) setting('returns_photo_required', true) ? 'checked' : '' ?>><span class="form-check-label small"><?= e(__('support.photo_required')) ?></span></label>
    <button class="btn btn-sm btn-outline-bwa" type="submit"><?= e(__('common.save')) ?></button>
</div></form>
