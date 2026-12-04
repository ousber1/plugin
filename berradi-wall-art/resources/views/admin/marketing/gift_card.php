<?php $this->layout('layouts/admin', ['title' => __('giftcard.title') . ' · ' . $card['code']]); ?>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<a class="small d-inline-block mb-3" href="<?= e(route('admin.marketing.gift_cards')) ?>"><i class="bi bi-arrow-<?= is_rtl() ? 'right' : 'left' ?> me-1"></i><?= e(__('giftcard.title')) ?></a>
<div class="row g-3">
    <div class="col-lg-5">
        <div class="gift-card-visual mb-3">
            <?php [$bn, $bs] = brand_parts(); ?><div class="gcv-brand"><?= e(mb_strtoupper($bn)) ?> <span><?= e(mb_strtoupper($bs)) ?></span></div>
            <div class="gcv-amount"><?= e(money((string) $card['balance'])) ?></div>
            <div class="gcv-code"><?= e($card['code']) ?></div>
            <?php if ($card['recipient_name']): ?><div class="gcv-to"><?= e(__('giftcard.recipient')) ?> : <?= e((string) $card['recipient_name']) ?></div><?php endif; ?>
            <?php if ($card['message']): ?><div class="gcv-msg">« <?= e((string) $card['message']) ?> »</div><?php endif; ?>
            <div class="gcv-exp"><?= e($card['expires_at'] ? __('giftcard.valid_until', ['date' => format_date((string) $card['expires_at'])]) : __('giftcard.no_expiry')) ?></div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-outline-bwa" data-print-card><i class="bi bi-printer me-1"></i><?= e(__('giftcard.print')) ?></button>
            <?php if ($card['recipient_email']): ?><form method="post" action="<?= e(route('admin.marketing.gift_cards.action', ['id' => $card['id']])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="email"><button class="btn btn-sm btn-outline-bwa" type="submit"><i class="bi bi-envelope me-1"></i><?= e(__('giftcard.send_email')) ?></button></form><?php endif; ?>
            <form method="post" action="<?= e(route('admin.marketing.gift_cards.action', ['id' => $card['id']])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><button class="btn btn-sm <?= (int) $card['is_active'] ? 'btn-link text-danger' : 'btn-bwa' ?>" type="submit"><?= e(__((int) $card['is_active'] ? 'giftcard.disable' : 'giftcard.enable')) ?></button></form>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="admin-card mb-3"><div class="card-body">
            <h2 class="h6"><?= e(__('giftcard.adjust')) ?></h2>
            <form method="post" action="<?= e(route('admin.marketing.gift_cards.action', ['id' => $card['id']])) ?>" class="row g-2 align-items-end" novalidate>
                <?= csrf_field() ?><input type="hidden" name="action" value="adjust">
                <div class="col-4"><label class="form-label small"><?= e(__('giftcard.adjust_amount')) ?></label><input class="form-control form-control-sm<?= invalid('amount') ?>" name="amount" placeholder="-50 / 100"></div>
                <div class="col-5"><label class="form-label small"><?= e(__('giftcard.adjust_note')) ?></label><input class="form-control form-control-sm<?= invalid('note') ?>" name="note" maxlength="255"></div>
                <div class="col-3"><button class="btn btn-sm btn-bwa w-100" type="submit"><?= e(__('common.save')) ?></button></div>
            </form>
        </div></div>
        <div class="admin-card"><div class="card-body">
            <h2 class="h6"><?= e(__('giftcard.history')) ?></h2>
            <table class="table table-sm mb-0">
                <tbody>
                <?php foreach ($moves as $m): ?>
                    <tr>
                        <td class="small text-muted-bwa"><?= e(format_date((string) $m['created_at'], true)) ?></td>
                        <td><?= e(__('giftcard.k_' . $m['kind'])) ?><?php if ($m['order_number']): ?> · <a href="<?= e(route('admin.orders.show', ['id' => $m['order_id']])) ?>"><?= e($m['order_number']) ?></a><?php endif; ?><?= $m['note'] ? '<span class="d-block small text-muted-bwa">' . e((string) $m['note']) . '</span>' : '' ?></td>
                        <td class="small text-muted-bwa"><?= e((string) ($m['user_name'] ?? '')) ?></td>
                        <td class="text-end fw-semibold <?= (float) $m['amount'] < 0 ? 'text-danger' : 'text-success' ?>"><?= (float) $m['amount'] > 0 ? '+' : '' ?><?= e(money((string) $m['amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div></div>
    </div>
</div>
