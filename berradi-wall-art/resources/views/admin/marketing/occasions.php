<?php
$this->layout('layouts/admin', ['title' => __('occasions.title')]);
use App\Services\Catalog\Occasions;
?>
<p class="text-muted-bwa small"><?= e(__('occasions.intro_admin')) ?></p>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e(route('admin.occasions.save')) ?>">
    <?= csrf_field() ?>
    <div class="admin-card mb-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="occasion_banner_enabled" value="1" <?= (bool) setting('occasion_banner_enabled', true) ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('occasions.banner_switch')) ?></span></label>
        <span class="small text-muted-bwa"><?= e(__('occasions.deadline_rule', ['days' => (int) setting('production_days', 3) + (int) setting('shipping_max_days', 5)])) ?></span>
    </div></div>
    <div class="table-responsive admin-card">
        <table class="table table-admin align-middle mb-0">
            <thead><tr><th><?= e(__('occasions.occasion')) ?></th><th><?= e(__('occasions.date')) ?></th><th><?= e(__('occasions.yearly')) ?></th><th><?= e(__('occasions.countdown')) ?></th><th><?= e(__('occasions.message')) ?></th><th><?= e(__('occasions.status')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $id = (int) $r['id']; ?>
                <tr>
                    <td><i class="bi bi-<?= e((string) ($r['icon'] ?: 'calendar')) ?> me-1 text-gold"></i><strong><?= e($r['name']) ?></strong>
                        <div class="small text-muted-bwa"><?= e(__('occasions.n_products', ['n' => $r['products']])) ?><?= (int) $r['is_active'] ? '' : ' · ' . e(__('occasions.hidden')) ?></div></td>
                    <td><input class="form-control form-control-sm" type="date" name="event_date[<?= $id ?>]" value="<?= e((string) old('event_date.' . $id, (string) ($r['event_date'] ?? ''))) ?>" aria-label="<?= e(__('occasions.date') . ' ' . $r['name']) ?>" style="min-width:9.5rem"></td>
                    <td class="text-center"><input class="form-check-input" type="checkbox" name="yearly[<?= $id ?>]" value="1" <?= (int) $r['yearly'] ? 'checked' : '' ?> aria-label="<?= e(__('occasions.yearly') . ' ' . $r['name']) ?>"></td>
                    <td><div class="input-group input-group-sm" style="max-width:7.5rem"><input class="form-control" type="number" min="1" max="120" name="countdown_days[<?= $id ?>]" value="<?= (int) $r['countdown_days'] ?>" aria-label="<?= e(__('occasions.countdown') . ' ' . $r['name']) ?>"><span class="input-group-text"><?= e(__('occasions.days')) ?></span></div></td>
                    <td style="min-width:16rem">
                        <input class="form-control form-control-sm mb-1" name="intro[<?= $id ?>]" maxlength="500" value="<?= e((string) ($r['intro'] ?? '')) ?>" placeholder="<?= e(__('occasions.message_ph')) ?>" aria-label="<?= e(__('occasions.message') . ' FR') ?>">
                        <input class="form-control form-control-sm" name="intro_ar[<?= $id ?>]" maxlength="500" dir="rtl" value="<?= e($r['intro_ar']) ?>" placeholder="AR" aria-label="<?= e(__('occasions.message') . ' AR') ?>">
                    </td>
                    <td class="small">
                        <?php if ($r['state'] !== null): ?>
                            <span class="badge-status is-success"><?= e(__('occasions.live', ['n' => $r['state']['days_left']])) ?></span>
                            <div class="text-muted-bwa mt-1"><?= $r['state']['deadline'] !== null ? e(__('occasions.order_before', ['date' => Occasions::fmt($r['state']['deadline'])])) : e(__('occasions.too_late_short')) ?></div>
                        <?php elseif ($r['next'] !== null): ?>
                            <span class="badge-status is-muted"><?= e(Occasions::fmt($r['next'])) ?></span>
                        <?php else: ?>
                            <span class="text-muted-bwa"><?= e(__('occasions.no_date')) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <button class="btn btn-bwa mt-3" type="submit"><?= e(__('common.save')) ?></button>
</form>
