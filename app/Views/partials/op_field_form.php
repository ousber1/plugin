<?php /** Formulaire d'un champ du configurateur. @var array $f @var array $types */ $i = e((string) $f['id']); ?>
<div class="row g-1 small">
  <div class="col-6"><input class="form-control form-control-sm" name="label_fr" required maxlength="120" value="<?= e((string) $f['label_fr']) ?>" placeholder="<?= e(t('op.admin.label_fr')) ?>" aria-label="<?= e(t('op.admin.label_fr')) ?>"></div>
  <div class="col-6"><input class="form-control form-control-sm" dir="rtl" name="label_ar" maxlength="120" value="<?= e((string) $f['label_ar']) ?>" placeholder="<?= e(t('op.admin.label_ar')) ?>" aria-label="<?= e(t('op.admin.label_ar')) ?>"></div>
  <div class="col-4"><select class="form-select form-select-sm" name="field_type" aria-label="<?= e(t('op.admin.field_type')) ?>"><?php foreach ($types as $t): ?><option value="<?= $t ?>" <?= $f['field_type'] === $t ? 'selected' : '' ?>><?= e(t('op.admin.ft.' . $t)) ?></option><?php endforeach; ?></select></div>
  <div class="col-4"><input class="form-control form-control-sm" name="code" maxlength="40" pattern="[a-z0-9_]*" value="<?= e((string) $f['code']) ?>" placeholder="code" aria-label="code"></div>
  <div class="col-2"><input class="form-control form-control-sm" name="min_value" inputmode="decimal" value="<?= e($f['min_value'] === null ? '' : (string) (float) $f['min_value']) ?>" placeholder="min" aria-label="min"></div>
  <div class="col-2"><input class="form-control form-control-sm" name="max_value" inputmode="decimal" value="<?= e($f['max_value'] === null ? '' : (string) (float) $f['max_value']) ?>" placeholder="max" aria-label="max"></div>
  <div class="col-6"><input class="form-control form-control-sm" name="help_fr" maxlength="255" value="<?= e((string) $f['help_fr']) ?>" placeholder="<?= e(t('op.admin.help_fr')) ?>" aria-label="<?= e(t('op.admin.help_fr')) ?>"></div>
  <div class="col-6"><input class="form-control form-control-sm" dir="rtl" name="help_ar" maxlength="255" value="<?= e((string) $f['help_ar']) ?>" placeholder="<?= e(t('op.admin.help_ar')) ?>" aria-label="<?= e(t('op.admin.help_ar')) ?>"></div>
  <div class="col-12 d-flex flex-wrap gap-3 align-items-center">
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_required" value="1" id="fr<?= $i ?>" <?= (int) $f['is_required'] ? 'checked' : '' ?>><label class="form-check-label" for="fr<?= $i ?>"><?= e(t('op.admin.required')) ?></label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="fa<?= $i ?>" <?= (int) $f['is_active'] ? 'checked' : '' ?>><label class="form-check-label" for="fa<?= $i ?>"><?= e(t('op.admin.visible')) ?></label></div>
    <button class="btn btn-sm btn-primary ms-auto"><?= e(t('op.save')) ?></button>
  </div>
</div>
