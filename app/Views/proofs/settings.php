<?php
/** Réglages des BAT. Variables : $values, $storage, $automations */
use App\Core\Lang;

$v = $values;
$sw = static function (string $k) use ($v): void { ?>
  <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="s_<?= $k ?>" name="<?= $k ?>" value="1"<?= $v[$k] ? ' checked' : '' ?>>
    <label class="form-check-label" for="s_<?= $k ?>"><?= e(t('cp.set.' . $k)) ?></label></div>
<?php };
?>
<div class="cp" dir="<?= e(Lang::dir()) ?>">
<?php \App\Core\View::partial('cp_head', ['icon' => 'bi-gear', 'title' => e(t('cp.menu.settings')), 'sub' => e(t('cp.settings_sub')), 'active' => 'settings', 'back' => 'proofs/settings']); ?>
<form method="post" action="<?= e(url('proofs/settings')) ?>" class="row g-3"><?= csrf_field() ?>
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h6 fw-bold"><i class="bi bi-link-45deg"></i> <?= e(t('cp.set.links')) ?></h2>
    <div class="row g-2 mb-2">
      <div class="col-sm-6"><label class="form-label small" for="s_days"><?= e(t('cp.set.proof_link_days')) ?></label><input id="s_days" type="number" min="1" max="180" class="form-control" name="proof_link_days" value="<?= (int) $v['proof_link_days'] ?>"></div>
      <div class="col-sm-6"><label class="form-label small" for="s_mb"><?= e(t('cp.set.proof_max_mb')) ?></label><input id="s_mb" type="number" min="1" max="500" class="form-control" name="proof_max_mb" value="<?= (int) $v['proof_max_mb'] ?>"></div>
    </div>
    <?php $sw('proof_otp_default'); $sw('proof_download_default'); $sw('proof_store_ip'); ?>
    <h2 class="h6 fw-bold mt-3"><i class="bi bi-bell"></i> <?= e(t('cp.set.reminders')) ?></h2>
    <div class="row g-2 mb-2">
      <div class="col-sm-4"><label class="form-label small" for="s_rh"><?= e(t('cp.set.proof_reminder_hours')) ?></label><input id="s_rh" class="form-control" name="proof_reminder_hours" value="<?= e($v['proof_reminder_hours']) ?>" pattern="[0-9, ]*"></div>
      <div class="col-sm-4"><label class="form-label small" for="s_esc"><?= e(t('cp.set.proof_escalate_hours')) ?></label><input id="s_esc" type="number" min="0" max="720" class="form-control" name="proof_escalate_hours" value="<?= (int) $v['proof_escalate_hours'] ?>"></div>
      <div class="col-sm-4"><label class="form-label small" for="s_dw"><?= e(t('cp.set.proof_deadline_warn_hours')) ?></label><input id="s_dw" type="number" min="0" max="240" class="form-control" name="proof_deadline_warn_hours" value="<?= (int) $v['proof_deadline_warn_hours'] ?>"></div>
    </div>
    <div class="form-text mb-2"><?= e(t('cp.set.reminders_help')) ?></div>
    <?php $sw('proof_expire_on_deadline'); ?>
    <h2 class="h6 fw-bold mt-3"><i class="bi bi-gear-wide-connected"></i> <?= e(t('cp.set.production')) ?></h2>
    <?php $sw('proof_block_production'); $sw('proof_require_for_production'); ?>
    <div class="form-text"><?= e(t('cp.set.production_help')) ?></div>
  </div></div></div>
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h6 fw-bold"><i class="bi bi-file-earmark-check"></i> <?= e(t('cp.set.statement')) ?></h2>
    <p class="small text-body-secondary"><?= e(t('cp.set.statement_help')) ?></p>
    <label class="form-label small" for="s_fr">Français</label>
    <textarea id="s_fr" class="form-control mb-2" name="proof_statement_fr" rows="4" required minlength="30" maxlength="2000"><?= e($v['proof_statement_fr']) ?></textarea>
    <label class="form-label small" for="s_ar">العربية</label>
    <textarea id="s_ar" class="form-control" dir="rtl" name="proof_statement_ar" rows="4" maxlength="2000"><?= e($v['proof_statement_ar']) ?></textarea>
    <h2 class="h6 fw-bold mt-4"><i class="bi bi-whatsapp text-success"></i> <?= e(t('cp.set.automations')) ?></h2>
    <ul class="list-unstyled small mb-2">
      <?php foreach ($automations as $a): ?><li class="d-flex justify-content-between border-bottom py-1"><span><?= e($a['name']) ?> <code class="small"><?= e($a['code']) ?></code></span>
        <span><?= $a['template_name'] ? '<span class="badge text-bg-light border">' . e($a['template_name']) . '</span> ' : '' ?><span class="badge text-bg-<?= $a['is_enabled'] ? 'success' : 'secondary' ?>"><?= e($a['is_enabled'] ? t('cp.on') : t('cp.off')) ?></span></span></li><?php endforeach; ?>
    </ul>
    <?php if (can('whatsapp.manage') || can('settings.manage')): ?><a class="btn btn-sm btn-outline-success" href="<?= e(url('whatsapp/settings')) ?>#automations"><i class="bi bi-sliders"></i> <?= e(t('cp.set.edit_automations')) ?></a><?php endif; ?>
    <p class="small text-body-secondary mt-3 mb-0"><i class="bi bi-hdd"></i> <?= e(t('cp.set.storage', ['size' => number_format($storage / 1048576, 1, ',', ' ')])) ?></p>
  </div></div></div>
  <div class="col-12"><button class="btn btn-primary"><i class="bi bi-check2"></i> <?= e(t('cp.save')) ?></button></div>
</form>
</div>
