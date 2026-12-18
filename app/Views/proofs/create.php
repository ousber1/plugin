<?php
/** Nouvelle épreuve. @var array $d valeurs par défaut @var ?array $customer @var ?array $production @var ?array $salesOrder @var array $prodFiles @var array $orders @var array $users @var int $maxMb */
use App\Core\Lang;
use App\Services\Proof\ProofService;
?>
<div class="cp" dir="<?= e(Lang::dir()) ?>">
<?php \App\Core\View::partial('cp_head', ['icon' => 'bi-plus-circle', 'title' => e(t('cp.menu.create')), 'sub' => e(t('cp.create_sub')), 'active' => 'create', 'back' => 'proofs/create']); ?>
<form method="post" action="<?= e(url('proofs')) ?>" enctype="multipart/form-data" class="row g-3" data-cp-create>
  <?= csrf_field() ?>
  <div class="col-lg-7">
    <div class="cp-panel"><h3><i class="bi bi-link-45deg"></i> <?= e(t('cp.create.link')) ?></h3><div class="cp-pbody">
      <?php if ($production): ?>
        <input type="hidden" name="production_order_id" value="<?= (int) $production['id'] ?>">
        <div class="alert alert-light border d-flex gap-2 align-items-center py-2"><i class="bi bi-gear fs-5"></i><div><b><?= e($production['number']) ?></b> — <?= e($production['title']) ?><br>
          <span class="small"><?= e(t('cp.f.customer')) ?> : <?= e(($customer['company_name'] ?? '') ?: ($customer['full_name'] ?? '')) ?></span></div></div>
      <?php elseif ($salesOrder): ?>
        <input type="hidden" name="sales_order_id" value="<?= (int) $salesOrder['id'] ?>">
        <div class="alert alert-light border py-2"><i class="bi bi-receipt"></i> <b><?= e($salesOrder['number']) ?></b> — <?= e(($customer['company_name'] ?? '') ?: ($customer['full_name'] ?? '')) ?></div>
      <?php else: ?>
        <label class="form-label"><?= e(t('cp.create.order')) ?></label>
        <select class="form-select" name="production_order_id" data-cp-order="<?= e(url('proofs/create')) ?>">
          <option value=""><?= e(t('cp.create.order_ph')) ?></option>
          <?php foreach ($orders as $o): ?><option value="<?= (int) $o['id'] ?>"><?= e($o['number'] . ' — ' . $o['title'] . ' (' . ($o['company_name'] ?: $o['full_name']) . ')') ?></option><?php endforeach; ?>
        </select>
        <div class="form-text"><?= e(t('cp.create.order_help')) ?></div>
        <div class="mt-3"><label class="form-label"><?= e(t('cp.create.or_customer')) ?></label>
          <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>"><input class="form-control" data-lookup-input autocomplete="off" placeholder="<?= e(t('cp.create.customer_ph')) ?>" value="<?= e($customer ? ($customer['company_name'] ?: $customer['full_name']) : '') ?>"><input type="hidden" name="customer_id" data-lookup-value value="<?= e($customer['id'] ?? '') ?>"></div></div>
      <?php endif; ?>
    </div></div>

    <div class="cp-panel mt-3"><h3><i class="bi bi-card-text"></i> <?= e(t('cp.create.details')) ?></h3><div class="cp-pbody row g-2">
      <div class="col-md-8"><label class="form-label"><?= e(t('cp.f.project')) ?> *</label><input class="form-control" name="title" required maxlength="190" value="<?= e(old('title', $d['title'])) ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('cp.f.category')) ?></label><select class="form-select" name="category">
        <?php foreach (ProofService::CATEGORIES as $c): ?><option value="<?= $c ?>"<?= old('category', $d['category']) === $c ? ' selected' : '' ?>><?= e(t('cp.cat.' . $c)) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('cp.f.deadline')) ?></label><input type="datetime-local" class="form-control" name="deadline" value="<?= e(old('deadline', $d['deadline'])) ?>"></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('cp.f.designer')) ?></label><select class="form-select" name="designer_id"><option value="">—</option>
        <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) old('designer_id', $d['designer_id'] ?: auth_user()['id']) === (int) $u['id'] ? ' selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label"><?= e(t('cp.f.instructions')) ?></label><textarea class="form-control" name="instructions" rows="3" maxlength="4000" placeholder="<?= e(t('cp.create.instructions_ph')) ?>"><?= e(old('instructions', '')) ?></textarea></div>
      <div class="col-12"><label class="form-label"><?= e(t('cp.f.internal_notes')) ?></label><textarea class="form-control" name="internal_notes" rows="2" maxlength="4000"><?= e(old('internal_notes', '')) ?></textarea></div>
    </div></div>
  </div>
  <div class="col-lg-5">
    <div class="cp-panel"><h3><i class="bi bi-images"></i> <?= e(t('cp.create.files')) ?></h3><div class="cp-pbody">
      <label class="cp-drop d-block" data-cp-drop><i class="bi bi-cloud-arrow-up fs-2 d-block"></i><?= e(t('cp.drop')) ?><br><span class="text-body-secondary small"><?= e(t('cp.formats', ['mb' => $maxMb])) ?></span>
        <input type="file" name="files[]" multiple accept=".pdf,.png,.jpg,.jpeg,.tif,.tiff,.svg" class="d-none" data-cp-input></label>
      <ul class="small mt-2 mb-0 ps-3" data-cp-chosen></ul>
      <?php if ($prodFiles): ?>
        <div class="small fw-semibold mt-3 mb-1"><?= e(t('cp.create.from_order')) ?></div>
        <?php foreach ($prodFiles as $pf): ?><label class="form-check small"><input class="form-check-input" type="checkbox" name="production_files[]" value="<?= (int) $pf['id'] ?>"> <?= e($pf['original_name']) ?></label><?php endforeach; ?>
      <?php endif; ?>
    </div></div>
    <div class="cp-panel mt-3"><h3><i class="bi bi-shield-lock"></i> <?= e(t('cp.create.portal')) ?></h3><div class="cp-pbody">
      <div class="mb-2"><label class="form-label small"><?= e(t('cp.f.lang')) ?></label><select class="form-select form-select-sm" name="lang"><option value="fr">Français</option><option value="ar"<?= Lang::locale() === 'ar' ? ' selected' : '' ?>>العربية</option></select></div>
      <label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="allow_download" value="1"<?= $downloadDefault ? ' checked' : '' ?>> <?= e(t('cp.f.allow_download')) ?></label>
      <label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="require_otp" value="1"<?= $otpDefault ? ' checked' : '' ?>> <?= e(t('cp.f.require_otp')) ?></label>
      <div class="form-text"><?= e(t('cp.create.otp_help')) ?></div>
    </div></div>
    <button class="btn btn-primary btn-lg w-100 mt-3"><i class="bi bi-check2"></i> <?= e(t('cp.create.submit')) ?></button>
  </div>
</form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var ord = document.querySelector('[data-cp-order]');
  if (ord) { ord.addEventListener('change', function () { if (!ord.value) { return; } var u = new URL(ord.getAttribute('data-cp-order'), location.href); u.searchParams.set('production', ord.value); location.href = u.toString(); }); }
  var drop = document.querySelector('[data-cp-drop]'), input = document.querySelector('[data-cp-input]'), list = document.querySelector('[data-cp-chosen]');
  if (!drop) { return; }
  function show() { list.innerHTML = ''; Array.prototype.forEach.call(input.files, function (f) { var li = document.createElement('li'); li.textContent = f.name + ' (' + (f.size / 1048576).toFixed(2) + ' Mo)'; list.appendChild(li); }); }
  input.addEventListener('change', show);
  ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
  ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
  drop.addEventListener('drop', function (e) { if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; show(); } });
});
</script>
