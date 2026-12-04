<?php $this->layout('layouts/admin', ['title' => __('admin.nav_quote_requests')]); ?>
<ul class="nav nav-pills mb-3 gap-1">
    <li class="nav-item"><a class="nav-link<?= $filter === '' ? ' active' : '' ?>" href="<?= e(route('admin.b2b.quotes')) ?>"><?= e(__('b2b.st_all')) ?></a></li>
    <?php foreach (\App\Services\Sales\Business::QUOTE_STATUSES as $st): ?><li class="nav-item"><a class="nav-link<?= $filter === $st ? ' active' : '' ?>" href="<?= e(route('admin.b2b.quotes', ['status' => $st])) ?>"><?= e(__('b2b.qs_' . $st)) ?><?= isset($counts[$st]) ? ' <span class="badge text-bg-light">' . (int) $counts[$st] . '</span>' : '' ?></a></li><?php endforeach; ?>
</ul>
<div class="admin-card">
    <div class="table-responsive">
        <table class="table table-bwa align-middle">
            <thead><tr><th><?= e(__('b2b.reference')) ?></th><th><?= e(__('b2b.company')) ?></th><th><?= e(__('b2b.quantity')) ?></th><th><?= e(__('b2b.needed_by')) ?></th><th><?= e(__('occasions.status')) ?></th><th><?= e(__('admin.created')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><a class="fw-semibold" href="<?= e(route('admin.b2b.quotes.show', ['id' => $r['id']])) ?>"><?= e($r['reference']) ?></a></td>
                    <td><?= e($r['company_name']) ?><div class="small text-muted-bwa"><?= e($r['contact_name']) ?> · <span dir="ltr"><?= e($r['phone']) ?></span></div></td>
                    <td><?= (int) $r['quantity'] ?><?= $r['product_type'] ? ' <span class="small text-muted-bwa">' . e(__('b2b.type_' . $r['product_type'])) . '</span>' : '' ?></td>
                    <td class="small"><?= $r['needed_by'] ? e(format_date((string) $r['needed_by'])) : '—' ?></td>
                    <td><span class="badge-status <?= in_array($r['status'], ['won'], true) ? 'is-success' : ($r['status'] === 'lost' ? 'is-danger' : ($r['status'] === 'new' ? 'is-dark' : '')) ?>"><?= e(__('b2b.qs_' . $r['status'])) ?></span></td>
                    <td class="small"><?= e(format_date((string) $r['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-envelope-paper"></i><?= e(__('common.no_results')) ?></div></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
