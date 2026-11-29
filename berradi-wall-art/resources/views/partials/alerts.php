<?php
/** Flash alert (toast) + validation summary. */
$alert = \App\Core\Session::getFlash('alert');
$errs = errors();
?>
<div class="toast-stack" role="status" aria-live="polite">
    <?php if (is_array($alert) && !empty($alert['message'])): ?>
        <div class="alert alert-<?= e(in_array($alert['type'] ?? '', ['success', 'danger', 'warning', 'info'], true) ? $alert['type'] : 'info') ?> alert-dismissible mb-2">
            <?= e($alert['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= e(__('common.close')) ?>"></button>
        </div>
    <?php endif; ?>
    <?php if ($errs !== [] && empty($hideErrorToast)): ?>
        <div class="alert alert-danger alert-dismissible mb-2">
            <strong class="d-block"><?= e(__('validation.failed')) ?></strong>
            <?php $msgs = array_slice(array_values(array_unique(array_map(fn ($m) => is_array($m) ? (string) ($m[0] ?? '') : (string) $m, $errs))), 0, 6); ?>
            <?php if ($msgs !== []): ?><ul class="mb-0 mt-1 ps-3 small"><?php foreach ($msgs as $m): if ($m === '') continue; ?><li><?= e($m) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= e(__('common.close')) ?>"></button>
        </div>
    <?php endif; ?>
</div>
