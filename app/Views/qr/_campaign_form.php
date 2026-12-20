<?php
/** Formulaire de campagne. @var array $c @var string $action @var array $customers */
use App\Services\Qr\QrCampaigns;
?>
<form method="post" action="<?= e($action) ?>" class="row g-2"><?= csrf_field() ?>
  <div class="col-12"><label class="form-label small" for="cn"><?= e(t('qr.col.name')) ?></label><input class="form-control" id="cn" name="name" required maxlength="150" value="<?= e($c['name']) ?>"></div>
  <div class="col-md-6"><label class="form-label small" for="cty"><?= e(t('qr.col.type')) ?></label><select class="form-select" id="cty" name="campaign_type"><?php foreach (QrCampaigns::TYPES as $ty): ?><option value="<?= $ty ?>" <?= $c['campaign_type'] === $ty ? 'selected' : '' ?>><?= e(t('qr.ctype.' . $ty)) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6"><label class="form-label small" for="ccu"><?= e(t('qr.f.customer_id')) ?></label><select class="form-select" id="ccu" name="customer_id"><option value="0">—</option><?php foreach ($customers as $cu): ?><option value="<?= (int) $cu['id'] ?>" <?= (int) $c['customer_id'] === (int) $cu['id'] ? 'selected' : '' ?>><?= e($cu['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-6"><label class="form-label small" for="cs"><?= e(t('qr.f.starts_on')) ?></label><input class="form-control" type="date" id="cs" name="starts_on" value="<?= e((string) $c['starts_on']) ?>"></div>
  <div class="col-6"><label class="form-label small" for="ce"><?= e(t('qr.f.ends_on')) ?></label><input class="form-control" type="date" id="ce" name="ends_on" value="<?= e((string) $c['ends_on']) ?>"></div>
  <div class="col-12"><label class="form-label small" for="cd"><?= e(t('qr.f.default_destination')) ?></label><input class="form-control" type="url" id="cd" name="default_destination" dir="ltr" value="<?= e((string) $c['default_destination']) ?>"><div class="form-text"><?= e(t('qr.default_destination_help')) ?></div></div>
  <div class="col-12"><label class="form-label small" for="cno"><?= e(t('qr.note')) ?></label><textarea class="form-control" id="cno" name="notes" rows="2"><?= e((string) $c['notes']) ?></textarea></div>
  <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="ca" name="is_active" value="1" <?= (int) $c['is_active'] ? 'checked' : '' ?>><label class="form-check-label small" for="ca"><?= e(t('qr.campaign_active')) ?></label></div></div>
  <div class="col-12"><button class="btn btn-primary"><i class="bi bi-check2"></i> <?= e(t('qr.save')) ?></button></div>
</form>
