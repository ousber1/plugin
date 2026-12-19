<?php /** Champs d'une catégorie du catalogue. @var array $c */ ?>
<div class="row g-2">
  <div class="col-md-6"><input class="form-control form-control-sm" name="name_fr" required maxlength="120" value="<?= e((string) $c['name_fr']) ?>" placeholder="<?= e(t('op.admin.name_fr')) ?>" aria-label="<?= e(t('op.admin.name_fr')) ?>"></div>
  <div class="col-md-6"><input class="form-control form-control-sm" dir="rtl" name="name_ar" maxlength="120" value="<?= e((string) $c['name_ar']) ?>" placeholder="<?= e(t('op.admin.name_ar')) ?>" aria-label="<?= e(t('op.admin.name_ar')) ?>"></div>
  <div class="col-md-6"><input class="form-control form-control-sm" name="description_fr" maxlength="500" value="<?= e((string) $c['description_fr']) ?>" placeholder="<?= e(t('op.admin.desc_fr')) ?>" aria-label="<?= e(t('op.admin.desc_fr')) ?>"></div>
  <div class="col-md-6"><input class="form-control form-control-sm" dir="rtl" name="description_ar" maxlength="500" value="<?= e((string) $c['description_ar']) ?>" placeholder="<?= e(t('op.admin.desc_ar')) ?>" aria-label="<?= e(t('op.admin.desc_ar')) ?>"></div>
  <div class="col-7"><div class="input-group input-group-sm"><span class="input-group-text"><i class="bi <?= e((string) $c['icon']) ?>"></i></span><input class="form-control" name="icon" maxlength="40" pattern="bi-[a-z0-9\-]+" value="<?= e((string) $c['icon']) ?>" aria-label="<?= e(t('op.admin.icon')) ?>"></div></div>
  <div class="col-5 d-flex align-items-center"><div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int) $c['is_active'] ? 'checked' : '' ?> id="ca<?= (int) ($c['id'] ?? 0) ?>"><label class="form-check-label small" for="ca<?= (int) ($c['id'] ?? 0) ?>"><?= e(t('op.admin.visible')) ?></label></div></div>
</div>
