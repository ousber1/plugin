<?php /** Formulaire d'une option tarifée. @var array $o @var array $modes */ $i = e((string) $o['id']); ?>
<div class="row g-1 small">
  <div class="col-6"><input class="form-control form-control-sm" name="label_fr" required maxlength="120" value="<?= e((string) $o['label_fr']) ?>" placeholder="<?= e(t('op.admin.label_fr')) ?>" aria-label="<?= e(t('op.admin.label_fr')) ?>"></div>
  <div class="col-6"><input class="form-control form-control-sm" dir="rtl" name="label_ar" maxlength="120" value="<?= e((string) $o['label_ar']) ?>" placeholder="<?= e(t('op.admin.label_ar')) ?>" aria-label="<?= e(t('op.admin.label_ar')) ?>"></div>
  <div class="col-6"><select class="form-select form-select-sm" name="price_mode" aria-label="<?= e(t('op.admin.price_mode')) ?>"><?php foreach ($modes as $m): ?><option value="<?= $m ?>" <?= $o['price_mode'] === $m ? 'selected' : '' ?>><?= e(t('op.admin.pmode.' . $m)) ?></option><?php endforeach; ?></select></div>
  <div class="col-3"><input class="form-control form-control-sm" name="price_value" inputmode="decimal" value="<?= e((string) (float) $o['price_value']) ?>" aria-label="<?= e(t('op.admin.price_value')) ?>"></div>
  <div class="col-3"><button class="btn btn-sm btn-primary w-100"><?= e(t('op.save')) ?></button></div>
  <div class="col-12 d-flex gap-3">
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="od<?= $i ?>" <?= (int) $o['is_default'] ? 'checked' : '' ?>><label class="form-check-label" for="od<?= $i ?>"><?= e(t('op.default')) ?></label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="oa<?= $i ?>" <?= (int) $o['is_active'] ? 'checked' : '' ?>><label class="form-check-label" for="oa<?= $i ?>"><?= e(t('op.admin.visible')) ?></label></div>
  </div>
</div>
