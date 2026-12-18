<?php
/** Paramètres du module. @var array $values @var array $papers @var int $storage */
use App\Core\Lang;
use App\Core\View;
$v = $values;
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-gear', 'title' => t('sr.menu.settings'), 'sub' => t('sr.settings_sub'), 'back' => 'serial/settings', 'active' => 'settings']); ?>
<div class="row g-3">
  <div class="col-lg-7">
    <form class="card" method="post" action="<?= e(url('serial/settings')) ?>"><?= csrf_field() ?>
      <div class="card-body vstack gap-3">
        <div><label class="form-label small fw-semibold"><?= e(t('sr.verify_base_url')) ?></label><input class="form-control sr-mono" name="serial_verify_base_url" value="<?= e($v['serial_verify_base_url']) ?>" placeholder="<?= e(url('v')) ?>">
          <div class="form-text"><?= e(t('sr.verify_base_help')) ?></div></div>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="serial_public_verify" value="1" id="pv"<?= $v['serial_public_verify'] ? ' checked' : '' ?>><label class="form-check-label" for="pv"><?= e(t('sr.public_verify')) ?></label>
          <div class="form-text"><?= e(t('sr.public_verify_help')) ?></div></div>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small"><?= e(t('sr.default_ecc')) ?></label><select class="form-select" name="serial_qr_ecc"><?php foreach (['L', 'M', 'Q', 'H'] as $x): ?><option<?= $v['serial_qr_ecc'] === $x ? ' selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label small"><?= e(t('sr.default_paper')) ?></label><select class="form-select" name="serial_default_paper_id"><option value="0">—</option>
            <?php foreach ($papers as $p): ?><option value="<?= $p['id'] ?>"<?= $v['serial_default_paper_id'] === $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label small"><?= e(t('sr.sheets_per_file')) ?></label><input class="form-control" type="number" min="1" max="500" name="serial_sheets_per_file" value="<?= $v['serial_sheets_per_file'] ?>"></div>
          <div class="col-md-6"><label class="form-label small"><?= e(t('sr.tick_seconds')) ?></label><input class="form-control" type="number" min="1" max="10" name="serial_tick_seconds" value="<?= $v['serial_tick_seconds'] ?>"></div>
          <div class="col-md-6"><label class="form-label small"><?= e(t('sr.max_quantity')) ?></label><input class="form-control" type="number" min="100" max="1000000" name="serial_max_quantity" value="<?= $v['serial_max_quantity'] ?>"></div>
          <div class="col-md-6"><label class="form-label small"><?= e(t('sr.individual_max')) ?></label><input class="form-control" type="number" min="10" max="20000" name="serial_individual_max" value="<?= $v['serial_individual_max'] ?>"></div>
        </div>
      </div>
      <div class="card-footer"><button class="btn btn-primary"><i class="bi bi-floppy"></i> <?= e(t('sr.save')) ?></button></div>
    </form>
  </div>
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-hdd"></i> <?= e(t('sr.storage')) ?></div>
      <div class="card-body"><div class="fs-4 fw-bold"><?= e(number_format($storage / 1048576, 1, ',', ' ')) ?> Mo</div><div class="small text-body-secondary mb-3"><?= e(t('sr.storage_help')) ?></div>
        <form method="post" action="<?= e(url('serial/settings/purge')) ?>" class="d-flex gap-2 align-items-end" onsubmit="return confirm('<?= e(t('sr.confirm_purge')) ?>')"><?= csrf_field() ?>
          <div><label class="form-label small"><?= e(t('sr.older_than_days')) ?></label><input class="form-control" type="number" name="days" min="7" value="90" style="width:7rem"></div>
          <button class="btn btn-outline-danger"><i class="bi bi-trash"></i> <?= e(t('sr.purge')) ?></button></form></div></div>
    <div class="card"><div class="card-header fw-semibold"><i class="bi bi-shield-lock"></i> <?= e(t('sr.permissions')) ?></div>
      <ul class="list-group list-group-flush small">
        <?php foreach (['view', 'design', 'generate', 'verify', 'settings'] as $pk): ?><li class="list-group-item"><code>serial.<?= $pk ?></code> — <?= e(t('sr.perm.' . $pk)) ?></li><?php endforeach; ?>
      </ul></div>
  </div>
</div>
</div>
