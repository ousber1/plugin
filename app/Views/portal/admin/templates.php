<?php /** Modèles de notifications (français / darija). @var array $rows */ ?>
<div class="opa">
<?php \App\Core\View::partial('op_head', ['title' => t('op.admin.templates'), 'active' => 'templates']); ?>
<div class="alert alert-light border small"><i class="bi bi-braces"></i> <?= e(t('op.admin.placeholders')) ?> <code>{customer_name}</code> <code>{number}</code> <code>{status}</code> <code>{amount}</code> <code>{deposit}</code> <code>{balance}</code> <code>{url}</code> <code>{message}</code></div>
<div class="row g-3">
  <?php foreach ($rows as $tpl): ?>
    <div class="col-lg-6"><form class="card h-100" method="post" action="<?= e(url('portal/templates/' . $tpl['id'])) ?>"><?= csrf_field() ?>
      <div class="card-header d-flex align-items-center gap-2 small"><strong class="me-auto"><?= e(t('op.ev.' . $tpl['event'])) ?></strong><span class="badge text-bg-<?= $tpl['lang'] === 'fr' ? 'primary' : 'success' ?>"><?= $tpl['lang'] === 'fr' ? 'Français' : 'Darija' ?></span>
        <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="is_enabled" value="1" <?= (int) $tpl['is_enabled'] ? 'checked' : '' ?> aria-label="<?= e(t('op.admin.enabled')) ?>"></div></div>
      <div class="card-body" <?= $tpl['lang'] === 'darija' ? 'dir="rtl"' : '' ?>>
        <input class="form-control form-control-sm mb-2" name="subject" required maxlength="190" value="<?= e($tpl['subject']) ?>" aria-label="<?= e(t('op.admin.subject')) ?>">
        <textarea class="form-control form-control-sm" name="body" rows="4" required maxlength="2000" aria-label="<?= e(t('op.admin.body')) ?>"><?= e($tpl['body']) ?></textarea>
      </div>
      <div class="card-footer text-end"><button class="btn btn-sm btn-primary"><?= e(t('op.save')) ?></button></div>
    </form></div>
  <?php endforeach; ?>
</div>
</div>
