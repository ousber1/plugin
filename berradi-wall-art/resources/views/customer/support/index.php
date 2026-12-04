<?php $this->layout('layouts/storefront', ['seo' => $seo]) ?>
<section class="section-sm">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <h1 class="mb-0"><?= e(__('support.my_requests')) ?></h1>
            <a class="btn btn-bwa" href="<?= e(route('customer.support.create')) ?>"><i class="bi bi-plus-lg me-1"></i><?= e(__('support.new_title')) ?></a>
        </div>
        <div class="row g-4">
            <div class="col-lg-3"><?= $this->insert('customer/account/_nav', ['current' => 'customer.support']) ?></div>
            <div class="col-lg-9">
                <p class="small text-muted-bwa"><?= e(__('support.policy', ['days' => (int) setting('returns_window_days', 14)])) ?></p>
                <?php if ($tickets === []): ?>
                    <div class="empty-state card-bwa"><i class="bi bi-life-preserver"></i><?= e(__('support.none')) ?></div>
                <?php else: ?>
                    <div class="card-bwa"><div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th><?= e(__('support.reference')) ?></th><th><?= e(__('support.subject')) ?></th><th><?= e(__('admin.status')) ?></th><th><?= e(__('admin.date')) ?></th></tr></thead>
                            <tbody>
                            <?php foreach ($tickets as $t): ?>
                                <tr>
                                    <td class="fw-semibold"><a href="<?= e(route('customer.support.show', ['ref' => $t['reference']])) ?>"><?= e($t['reference']) ?></a><?= (int) $t['customer_unread'] ? ' <span class="badge text-bg-warning">' . e(__('support.new_answer')) . '</span>' : '' ?></td>
                                    <td><?= e($t['subject']) ?><div class="small text-muted-bwa"><?= e(__('support.type_' . $t['ticket_type'])) ?><?= $t['order_number'] ? ' · ' . e($t['order_number']) : '' ?></div></td>
                                    <td><span class="badge-status <?= in_array($t['status'], ['resolved', 'closed'], true) ? 'is-success' : ($t['status'] === 'waiting_customer' ? 'is-dark' : '') ?>"><?= e(__('support.st_' . $t['status'])) ?></span></td>
                                    <td class="small"><?= e(format_date((string) ($t['last_message_at'] ?? $t['created_at']))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
