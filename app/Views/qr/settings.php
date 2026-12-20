<?php
/** Réglages QR. @var array $s @var array $logos @var array $documents @var string $example @var array $log */
$title = t('qr.menu.settings');
$sub = t('qr.settings_sub');
$icon = 'bi-gear';
require __DIR__ . '/_head.php';
$num = static fn(string $k, string $label, string $help, string $attrs) => '<div class="col-md-6"><label class="form-label small" for="s-' . $k . '">' . e($label) . '</label><input class="form-control" id="s-' . $k . '" name="' . $k . '" type="number" ' . $attrs . ' value="' . e($s[$k]) . '" dir="ltr"><div class="form-text">' . e($help) . '</div></div>';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
  <div class="col-xl-7"><form method="post" action="<?= e(url('qr/settings')) ?>" class="qr-card row g-2"><?= csrf_field() ?>
    <h2 class="col-12"><i class="bi bi-link-45deg"></i> <?= e(t('qr.set.dynamic')) ?></h2>
    <div class="col-12"><label class="form-label small" for="s-base"><?= e(t('qr.set.public_base_url')) ?></label><input class="form-control" id="s-base" name="public_base_url" type="url" dir="ltr" value="<?= e($s['public_base_url']) ?>" placeholder="https://qr.example.ma">
      <div class="form-text"><?= e(t('qr.set.public_base_url_help')) ?> <code dir="ltr"><?= e($example) ?></code></div></div>
    <div class="col-12"><div class="alert alert-warning small py-2 mb-1"><i class="bi bi-exclamation-triangle"></i> <?= e(t('qr.set.base_url_warning')) ?></div></div>
    <?= $num('rate_limit_per_minute', t('qr.set.rate_limit'), t('qr.set.rate_limit_help'), 'min="5" max="1000"') ?>
    <?= $num('scan_retention_days', t('qr.set.retention'), t('qr.set.retention_help'), 'min="30" max="3650"') ?>
    <div class="col-12"><label class="form-label small" for="s-bd"><?= e(t('qr.set.blocked_domains')) ?></label><textarea class="form-control qr-mono" id="s-bd" name="blocked_domains" rows="3" dir="ltr"><?= e($s['blocked_domains']) ?></textarea><div class="form-text"><?= e(t('qr.set.blocked_domains_help')) ?></div></div>
    <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="s-cty" name="trust_country_header" value="1" <?= $s['trust_country_header'] === '1' ? 'checked' : '' ?>><label class="form-check-label small" for="s-cty"><?= e(t('qr.set.country')) ?></label></div><div class="form-text"><?= e(t('qr.set.country_help')) ?></div></div>
    <h2 class="col-12 mt-3"><i class="bi bi-rulers"></i> <?= e(t('qr.set.print')) ?></h2>
    <?= $num('min_module_mm', t('qr.set.min_module'), t('qr.set.min_module_help'), 'min="0.25" max="2" step="0.05"') ?>
    <?= $num('scan_distance_cm', t('qr.set.scan_distance'), t('qr.set.scan_distance_help'), 'min="5" max="5000"') ?>
    <div class="col-md-6"><label class="form-label small" for="s-ecc"><?= e(t('qr.set.default_ecc')) ?></label><select class="form-select" id="s-ecc" name="default_ecc"><?php foreach (['L', 'M', 'Q', 'H'] as $l): ?><option value="<?= $l ?>" <?= $s['default_ecc'] === $l ? 'selected' : '' ?>><?= e(t('qr.ecc.' . $l)) ?></option><?php endforeach; ?></select></div>
    <?= $num('default_size_mm', t('qr.set.default_size'), '', 'min="10" max="1000" step="0.5"') ?>
    <h2 class="col-12 mt-3"><i class="bi bi-hdd"></i> <?= e(t('qr.set.limits')) ?></h2>
    <?= $num('max_bulk_rows', t('qr.set.max_bulk'), '', 'min="10" max="20000"') ?>
    <?= $num('logo_max_kb', t('qr.set.logo_max'), '', 'min="100" max="10240"') ?>
    <?= $num('document_max_kb', t('qr.set.document_max'), '', 'min="500" max="51200"') ?>
    <div class="col-12 mt-2"><button class="btn btn-primary"><i class="bi bi-check2"></i> <?= e(t('qr.save')) ?></button></div>
  </form></div>
  <div class="col-xl-5">
    <div class="qr-card"><h2><i class="bi bi-images"></i> <?= e(t('qr.set.assets')) ?></h2>
      <?php foreach (array_merge($logos, $documents) as $a): ?>
        <div class="d-flex align-items-center gap-2 small py-1 border-bottom" data-asset="<?= (int) $a['id'] ?>">
          <?php if ($a['kind'] === 'logo'): ?><img src="<?= e(url('qr/assets/' . $a['id'])) ?>" alt="" width="28" height="28" style="object-fit:contain"><?php else: ?><i class="bi bi-file-earmark-pdf fs-5 text-danger"></i><?php endif; ?>
          <span class="text-truncate flex-fill"><?= e($a['original_name']) ?></span>
          <button class="btn btn-sm btn-link text-danger p-0" type="button" data-del="<?= e(url('qr/assets/' . $a['id'] . '/delete')) ?>" title="<?= e(t('qr.delete')) ?>"><i class="bi bi-trash"></i><span class="visually-hidden"><?= e(t('qr.delete')) ?></span></button>
        </div>
      <?php endforeach; ?>
      <?php if (!$logos && !$documents): ?><p class="small text-body-secondary mb-0"><?= e(t('qr.none')) ?></p><?php endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-journal-text"></i> <?= e(t('qr.activity')) ?></h2>
      <div style="max-height:420px;overflow:auto"><?php foreach ($log as $l): ?><div class="small py-1 border-bottom"><b><?= e(format_date($l['created_at'], true)) ?></b> · <?= e($l['user_name'] ?? '—') ?> · <span class="badge text-bg-light border"><?= e($l['action']) ?></span><br><?= e($l['details']) ?></div><?php endforeach; ?></div></div>
  </div>
</div>
</div>
<script>
document.querySelectorAll('[data-del]').forEach((b) => b.addEventListener('click', async () => {
  if (!confirm(<?= json_encode(t('qr.confirm_delete')) ?>)) return;
  const fd = new FormData(); fd.append('_csrf', <?= json_encode(csrf_token()) ?>);
  const r = await (await fetch(b.dataset.del, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })).json();
  if (r.success) b.closest('[data-asset]').remove(); else alert(r.message);
}));
</script>
