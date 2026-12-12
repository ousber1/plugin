<?php $this->layout('layouts/admin', ['title' => __('carts.title')]); ?>
<p class="text-muted-bwa small"><?= e(__('carts.intro')) ?></p>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <span class="badge-status"><?= e(__('carts.count', ['n' => count($rows)])) ?></span>
    <span class="badge-status is-success"><?= e(__('carts.recovered', ['n' => $recovered])) ?></span>
    <a class="small ms-auto" href="<?= e(route('admin.marketing.loyalty')) ?>#reminders"><i class="bi bi-gear me-1"></i><?= e(__(setting('cart_reminder_auto', false) ? 'carts.auto_on' : 'carts.auto_off')) ?></a>
</div>
<?php if ($rows === []): ?>
    <div class="admin-card"><div class="card-body"><div class="empty-state"><i class="bi bi-cart-check"></i><?= e(__('carts.none')) ?></div></div></div>
<?php else: ?>
    <?php foreach ($rows as $c):
        $name = trim((string) ($c['first_name'] ?? '') . ' ' . (string) ($c['last_name'] ?? ''));
        $phone = preg_replace('/\D+/', '', (string) $c['phone']);
        if ($phone !== '' && str_starts_with($phone, '0')) {
            $phone = '212' . substr($phone, 1);
        }
        $wa = $phone !== '' ? whatsapp_link($phone, __('carts.whatsapp_message', ['name' => $name])) : ''; ?>
        <div class="admin-card mb-2"><div class="card-body d-flex flex-wrap gap-3 align-items-start">
            <div class="flex-grow-1" style="min-width:240px">
                <strong><?= e($name !== '' ? $name : __('carts.visitor')) ?></strong>
                <span class="small text-muted-bwa d-block"><?= e((string) $c['email']) ?><?= $c['phone'] ? ' · ' . e((string) $c['phone']) : '' ?></span>
                <ul class="small mb-0 mt-1 ps-3">
                    <?php foreach (array_slice($c['lines'], 0, 4) as $l): ?><li><?= e((string) $l['title']) ?> × <?= (int) $l['quantity'] ?></li><?php endforeach; ?>
                    <?php if (count($c['lines']) > 4): ?><li>…</li><?php endif; ?>
                </ul>
            </div>
            <div class="text-end">
                <strong class="d-block"><?= e(money((string) $c['total'])) ?></strong>
                <span class="small text-muted-bwa d-block"><?= e(__('carts.last_activity', ['date' => format_date((string) $c['last_activity_at'], true)])) ?></span>
                <?php if ($c['abandoned_notified_at']): ?><span class="small text-success d-block"><i class="bi bi-envelope-check me-1"></i><?= e(__('carts.reminded', ['date' => format_date((string) $c['abandoned_notified_at'], true)])) ?></span><?php endif; ?>
                <div class="d-flex gap-2 justify-content-end mt-2">
                    <?php if ($wa !== ''): ?><a class="btn btn-sm btn-outline-bwa" href="<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a><?php endif; ?>
                    <?php if ($c['email']): ?><form method="post" action="<?= e(route('admin.marketing.carts.remind', ['id' => $c['id']])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-bwa" type="submit"><i class="bi bi-envelope me-1"></i><?= e(__($c['abandoned_notified_at'] ? 'carts.remind_again' : 'carts.remind')) ?></button></form><?php endif; ?>
                </div>
            </div>
        </div></div>
    <?php endforeach; ?>
<?php endif; ?>
