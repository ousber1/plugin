<?php $this->layout('layouts/admin', ['title' => __('giftcard.title')]); ?>
<p class="text-muted-bwa small"><?= e(__('giftcard.intro')) ?></p>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="admin-card"><div class="card-body"><span class="small text-muted-bwa d-block"><?= e(__('giftcard.title')) ?></span><strong class="fs-4"><?= (int) $totals['n'] ?></strong></div></div></div>
    <div class="col-md-4"><div class="admin-card"><div class="card-body"><span class="small text-muted-bwa d-block"><?= e(__('giftcard.initial')) ?></span><strong class="fs-4"><?= e(money((string) $totals['issued'])) ?></strong></div></div></div>
    <div class="col-md-4"><div class="admin-card"><div class="card-body"><span class="small text-muted-bwa d-block"><?= e(__('giftcard.balance')) ?></span><strong class="fs-4"><?= e(money((string) $totals['outstanding'])) ?></strong></div></div></div>
</div>
<details class="admin-card mb-3" <?= errors() !== [] ? 'open' : '' ?>>
    <summary class="card-body fw-semibold text-gold"><i class="bi bi-plus-lg me-1"></i><?= e(__('giftcard.new')) ?></summary>
    <form method="post" action="<?= e(route('admin.marketing.gift_cards.store')) ?>" class="card-body border-top" novalidate data-once>
        <?= csrf_field() ?>
        <div class="row g-2">
            <div class="col-6 col-md-2"><label class="form-label small"><?= e(__('giftcard.amount')) ?> *</label><input class="form-control form-control-sm<?= invalid('amount') ?>" name="amount" inputmode="decimal" value="<?= e((string) old('amount', '')) ?>" required></div>
            <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('giftcard.recipient')) ?></label><input class="form-control form-control-sm" name="recipient_name" maxlength="150" value="<?= e((string) old('recipient_name', '')) ?>"></div>
            <div class="col-md-4"><label class="form-label small"><?= e(__('giftcard.recipient_email')) ?></label><input class="form-control form-control-sm<?= invalid('recipient_email') ?>" type="email" name="recipient_email" maxlength="191" value="<?= e((string) old('recipient_email', '')) ?>"></div>
            <div class="col-md-3"><label class="form-label small"><?= e(__('giftcard.sender')) ?></label><input class="form-control form-control-sm" name="sender_name" maxlength="150" value="<?= e((string) old('sender_name', '')) ?>"></div>
            <div class="col-md-8"><label class="form-label small"><?= e(__('giftcard.message')) ?></label><input class="form-control form-control-sm" name="message" maxlength="500" value="<?= e((string) old('message', '')) ?>"></div>
            <div class="col-md-4"><label class="form-label small"><?= e(__('giftcard.expires')) ?></label><input class="form-control form-control-sm" type="date" name="expires_at" value="<?= e((string) old('expires_at', date('Y-m-d', strtotime('+1 year')))) ?>"></div>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
            <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="send_email" value="1"><span class="form-check-label small"><?= e(__('giftcard.send_email')) ?></span></label>
            <button class="btn btn-sm btn-bwa" type="submit"><i class="bi bi-gift me-1"></i><?= e(__('giftcard.create')) ?></button>
        </div>
    </form>
</details>
<form method="get" class="mb-3" style="max-width:360px"><div class="input-group input-group-sm"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="<?= e(__('giftcard.search')) ?>"><button class="btn btn-outline-bwa"><i class="bi bi-search"></i></button></div></form>
<?php if ($rows === []): ?>
    <div class="admin-card"><div class="card-body"><div class="empty-state"><i class="bi bi-gift"></i><?= e(__('giftcard.none')) ?></div></div></div>
<?php else: ?>
    <div class="admin-card"><div class="table-responsive"><table class="table admin-table mb-0">
        <thead><tr><th><?= e(__('giftcard.code')) ?></th><th><?= e(__('giftcard.recipient')) ?></th><th class="text-end"><?= e(__('giftcard.initial')) ?></th><th class="text-end"><?= e(__('giftcard.balance')) ?></th><th><?= e(__('giftcard.expires')) ?></th><th><?= e(__('giftcard.status')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $g): ?>
            <tr>
                <td><a href="<?= e(route('admin.marketing.gift_cards.show', ['id' => $g['id']])) ?>"><code><?= e($g['code']) ?></code></a></td>
                <td><?= e((string) $g['recipient_name']) ?><?php if ($g['recipient_email']): ?><span class="d-block small text-muted-bwa"><?= e((string) $g['recipient_email']) ?></span><?php endif; ?></td>
                <td class="text-end"><?= e(money((string) $g['initial_amount'])) ?></td>
                <td class="text-end fw-semibold"><?= e(money((string) $g['balance'])) ?></td>
                <td class="small"><?= $g['expires_at'] ? e(format_date((string) $g['expires_at'])) : '—' ?></td>
                <td><span class="badge-status <?= (int) $g['is_active'] ? 'is-success' : 'is-muted' ?>"><?= e(__((int) $g['is_active'] ? 'giftcard.active' : 'giftcard.disabled')) ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div></div>
<?php endif; ?>
