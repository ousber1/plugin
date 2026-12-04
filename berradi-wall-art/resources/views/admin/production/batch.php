<?php $this->layout('layouts/admin', ['title' => __('workshop.batch_title')]); ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <span class="small text-muted-bwa"><?= e(__('workshop.batch_intro', ['n' => $total])) ?></span>
    <div class="d-flex gap-2">
        <a class="btn btn-sm btn-outline-bwa" href="<?= e(route('admin.production.index')) ?>"><i class="bi bi-kanban me-1"></i><?= e(__('workshop.board')) ?></a>
        <button type="button" class="btn btn-sm btn-bwa" data-print-card><i class="bi bi-printer me-1"></i><?= e(__('orders.print')) ?></button>
    </div>
</div>
<?php if ($groups === []): ?>
    <div class="admin-card"><div class="card-body"><div class="empty-state"><i class="bi bi-check2-all"></i><?= e(__('workshop.batch_none')) ?></div></div></div>
<?php endif; ?>
<?php foreach ($groups as $g): ?>
    <div class="admin-card mb-3 batch-group">
        <div class="card-header">
            <h2><i class="bi <?= ['wall' => 'bi-easel', 'gift' => 'bi-gift', 'laser' => 'bi-lightning-charge'][$g['family']] ?? 'bi-box' ?> me-2 text-gold"></i><?= e($g['label']) ?></h2>
            <span class="badge-status"><?= e(__('workshop.pieces', ['n' => $g['qty']])) ?></span>
        </div>
        <div class="table-responsive"><table class="table table-sm admin-table mb-0">
            <thead><tr><th style="width:28px"></th><th><?= e(__('workshop.col_job')) ?></th><th><?= e(__('orders.item')) ?></th><th><?= e(__('orders.specs')) ?></th><th><?= e(__('orders.qty')) ?></th><th><?= e(__('workshop.col_due')) ?></th><th class="no-print"></th></tr></thead>
            <tbody>
            <?php foreach ($g['rows'] as $r): $due = $r['requested_delivery_date'] ?: ($r['deadline_at'] ? substr((string) $r['deadline_at'], 0, 10) : null); $late = $due !== null && $due < date('Y-m-d'); ?>
                <tr>
                    <td><span class="check-box"></span></td>
                    <td><a href="<?= e(route('admin.production.show', ['id' => $r['job_id']])) ?>"><?= e($r['job_number']) ?></a><span class="d-block small text-muted-bwa"><a href="<?= e(route('admin.orders.show', ['id' => $r['order_id']])) ?>"><?= e($r['order_number']) ?></a></span></td>
                    <td><?= e($r['title']) ?><?php if ($r['priority'] === 'urgent' || $r['priority'] === 'high'): ?> <span class="badge-status is-danger"><?= e(__('production.priority_' . $r['priority'])) ?></span><?php endif; ?></td>
                    <td class="small"><?= $r['width_cm'] ? e(cm($r['width_cm']) . ' × ' . cm($r['height_cm']) . ' cm') . ' · ' : '' ?><?= e((string) $r['material_name']) ?><?= $r['frame_name'] ? ' · ' . e((string) $r['frame_name']) : '' ?><?= (int) $r['panels'] > 1 ? ' · ' . e(__('orders.n_panels', ['n' => (int) $r['panels']])) : '' ?>
                        <?= $this->insert('partials/personalization', ['options' => $r['options'], 'plain' => true]) ?></td>
                    <td><strong><?= (int) $r['quantity'] ?></strong></td>
                    <td class="small <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= $due ? e(format_date($due)) : '—' ?><span class="d-block text-muted-bwa"><?= e(__('production.stage_' . $r['current_stage'])) ?></span></td>
                    <td class="no-print text-nowrap">
                        <?php if ((int) $r['photos'] > 0 && can('artwork.view')): ?>
                            <a class="btn btn-sm btn-outline-bwa" href="<?= e(route('admin.artwork.auto_print', ['itemId' => $r['item_id'], 'cid' => $r['first_photo']])) ?>" title="<?= e(__('workshop.auto_print')) ?>"><i class="bi bi-printer"></i></a>
                            <a class="btn btn-sm btn-outline-bwa" href="<?= e(route('admin.artwork.show', ['itemId' => $r['item_id']])) ?>" title="<?= e(__('admin.nav_artwork')) ?>"><i class="bi bi-image"></i></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
<?php endforeach; ?>
