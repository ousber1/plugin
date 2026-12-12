<?php $this->layout('layouts/storefront', ['seo' => $seo]) ?>
<section class="section-sm">
    <div class="container">
        <p class="mb-2"><a href="<?= e(route('customer.support')) ?>"><i class="bi bi-arrow-<?= is_rtl() ? 'right' : 'left' ?> me-1"></i><?= e(__('support.my_requests')) ?></a></p>
        <h1 class="h3 mb-1"><?= e($t['subject']) ?></h1>
        <p class="text-muted-bwa small mb-4"><?= e($t['reference']) ?> · <?= e(__('support.type_' . $t['ticket_type'])) ?><?= $order ? ' · ' . e($order['order_number']) : '' ?><?= $item ? ' · ' . e($item['title']) : '' ?>
            · <span class="badge-status <?= in_array($t['status'], ['resolved', 'closed'], true) ? 'is-success' : '' ?>"><?= e(__('support.st_' . $t['status'])) ?></span>
            <?php if ($t['resolution']): ?> · <strong><?= e(__('support.res_' . $t['resolution'])) ?></strong><?php endif; ?></p>
        <div class="support-thread">
            <?php foreach ($messages as $m): ?>
                <div class="sm-msg <?= $m['author'] === 'staff' ? 'is-staff' : 'is-me' ?>">
                    <div class="sm-meta"><?= e($m['author'] === 'staff' ? brand() : __('support.you')) ?> · <?= e(format_date((string) $m['created_at'], true)) ?></div>
                    <div class="sm-body"><?= nl2br(e($m['body'])) ?></div>
                    <?php if ($m['photos'] !== []): ?><div class="sm-photos"><?php foreach ($m['photos'] as $n => $ph): ?><a href="<?= e(route('customer.support.photo', ['ref' => $t['reference'], 'msg' => $m['id'], 'n' => $n])) ?>" target="_blank" rel="noopener"><img src="<?= e(route('customer.support.photo', ['ref' => $t['reference'], 'msg' => $m['id'], 'n' => $n])) ?>" alt="" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($t['status'] !== 'closed'): ?>
            <form method="post" action="<?= e(route('customer.support.reply', ['ref' => $t['reference']])) ?>" enctype="multipart/form-data" class="card-bwa mt-4" novalidate data-once>
                <?= csrf_field() ?>
                <div class="card-body">
                    <?= $this->insert('partials/field', ['name' => 'message', 'label' => __('support.your_reply'), 'type' => 'textarea', 'rows' => 4, 'required' => true, 'attrs' => 'maxlength="4000"']) ?>
                    <div class="row g-2 mb-3"><?php for ($i = 1; $i <= \App\Services\Sales\Support::MAX_PHOTOS; $i++): ?><div class="col-md-4"><input class="form-control form-control-sm" type="file" name="photo_<?= $i ?>" accept="image/jpeg,image/png,image/webp" aria-label="<?= e(__('support.photos') . ' ' . $i) ?>"></div><?php endfor; ?></div>
                    <?php if (error('photo_1')): ?><div class="text-danger small mb-2"><?= e((string) error('photo_1')) ?></div><?php endif; ?>
                    <button class="btn btn-bwa" type="submit"><?= e(__('support.send_reply')) ?></button>
                </div>
            </form>
        <?php else: ?>
            <p class="small text-muted-bwa mt-4"><?= e(__('support.closed_note')) ?> <a href="<?= e(route('customer.support.create')) ?>"><?= e(__('support.new_title')) ?></a></p>
        <?php endif; ?>
    </div>
</section>
