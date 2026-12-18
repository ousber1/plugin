<?php
/** Profil société : saisi une fois, repris par tous les bons ({company.*}). @var array $company */
use App\Core\Lang;
use App\Core\View;

$f = static fn(string $k): string => (string) old($k, $company[$k] ?? '');
$groups = [
    'identity' => [['name', 'text', 150, true], ['name_ar', 'text', 150, false, 'rtl'], ['activity', 'text', 150], ['activity_ar', 'text', 150, false, 'rtl'], ['slogan', 'text', 150]],
    'contact' => [['address', 'text', 255], ['address_ar', 'text', 255, false, 'rtl'], ['city', 'text', 80], ['phone', 'tel', 40], ['phone2', 'tel', 40], ['whatsapp', 'tel', 40], ['email', 'email', 150], ['website', 'text', 150]],
    'legal' => [['ice', 'text', 15], ['if', 'text', 30], ['rc', 'text', 30], ['patente', 'text', 30]],
];
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-building', 'title' => t('bd.company'), 'sub' => t('bd.company_sub'), 'back' => 'bon-designer/company', 'active' => 'company']); ?>
<form method="post" action="<?= e(url('bon-designer/company')) ?>" enctype="multipart/form-data" class="row g-3"><?= csrf_field() ?>
  <div class="col-lg-8">
    <?php foreach ($groups as $g => $fields): ?>
      <div class="card mb-3"><div class="card-header fw-semibold"><?= e(t('bd.company_group.' . $g)) ?></div><div class="card-body row g-3">
        <?php foreach ($fields as $fd): [$k, $type, $max] = $fd; $req = $fd[3] ?? false; $dir = $fd[4] ?? null; ?>
          <div class="col-md-6"><label class="form-label" for="c_<?= e($k) ?>"><?= e(t('bd.c.' . $k)) ?><?= $req ? ' *' : '' ?></label>
            <input class="form-control" id="c_<?= e($k) ?>" name="<?= e($k) ?>" type="<?= e($type) ?>" maxlength="<?= (int) $max ?>" value="<?= e($f($k)) ?>"<?= $req ? ' required' : '' ?><?= $dir ? ' dir="rtl"' : '' ?><?= $k === 'ice' ? ' inputmode="numeric" pattern="\d{15}"' : '' ?>></div>
        <?php endforeach; ?>
      </div></div>
    <?php endforeach; ?>
  </div>
  <div class="col-lg-4">
    <div class="card mb-3"><div class="card-header fw-semibold"><?= e(t('bd.c.logo')) ?></div><div class="card-body">
      <div class="bd-logo-box lg mb-2"><?php if ($company['logo'] !== ''): ?><img src="<?= e(asset($company['logo'])) ?>" alt="logo" id="logoPreview"><?php else: ?><img alt="" id="logoPreview" hidden><i class="bi bi-image"></i><?php endif; ?></div>
      <input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp" id="logoInput">
      <div class="form-text"><?= e(t('bd.logo_help')) ?></div>
      <?php if ($company['logo'] !== ''): ?><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="rmLogo"><label class="form-check-label" for="rmLogo"><?= e(t('bd.remove_logo')) ?></label></div><?php endif; ?>
    </div></div>
    <div class="card mb-3"><div class="card-header fw-semibold"><?= e(t('bd.c.colors')) ?></div><div class="card-body row g-3">
      <div class="col-6"><label class="form-label" for="c_brand"><?= e(t('bd.c.brand')) ?></label><input class="form-control form-control-color w-100" type="color" id="c_brand" name="brand" value="<?= e($f('brand')) ?>"></div>
      <div class="col-6"><label class="form-label" for="c_brand2"><?= e(t('bd.c.brand2')) ?></label><input class="form-control form-control-color w-100" type="color" id="c_brand2" name="brand2" value="<?= e($f('brand2')) ?>"></div>
      <div class="col-12 small text-body-secondary"><?= e(t('bd.colors_help')) ?></div>
    </div></div>
    <div class="alert alert-info small"><i class="bi bi-info-circle"></i> <?= e(t('bd.company_info')) ?></div>
    <button class="btn btn-primary w-100"><i class="bi bi-check2"></i> <?= e(t('bd.save')) ?></button>
  </div>
</form>
</div>
<script>
document.getElementById('logoInput')?.addEventListener('change', (ev) => {
  const f = ev.target.files[0]; const img = document.getElementById('logoPreview');
  if (f && img) { img.src = URL.createObjectURL(f); img.hidden = false; img.nextElementSibling?.remove(); }
});
</script>
