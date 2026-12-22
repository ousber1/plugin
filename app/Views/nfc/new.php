<?php
/** Nouvelle commande de cartes NFC. @var array $customers @var array $products @var array $finishings @var int $customerId @var array $profiles */
$title = t('nfc.new');
$sub = t('nfc.new_sub');
$icon = 'bi-plus-square';
require __DIR__ . '/_head.php';
$contacts = [];
$socials = [];
$labels = ['unit' => t('nfc.q.unit'), 'discount' => t('nfc.q.discount'), 'cost' => t('nfc.q.cost'), 'made' => t('nfc.q.made'), 'profit' => t('nfc.q.profit'), 'error' => t('nfc.err.generic')];
foreach (['material', 'chip', 'printing', 'assembly', 'finishing', 'design', 'programming', 'qc', 'finishing_labor', 'packaging', 'hosting', 'other'] as $lk) {
    $labels['l-' . str_replace('_', '-', $lk)] = t('nfc.cost.' . $lk);
}
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<?php if (!$products): ?><div class="alert alert-warning"><?= e(t('nfc.no_products')) ?> <a href="<?= e(url('nfc/products')) ?>"><?= e(t('nfc.menu.products')) ?></a></div><?php endif; ?>
<form method="get" action="<?= e(url('nfc/new')) ?>" class="qr-card row g-2 align-items-end"><?= route_field('nfc/new') ?>
  <div class="col-md-8"><label class="form-label small fw-semibold"><?= e(t('nfc.customer')) ?></label>
    <select class="form-select" name="customer_id" onchange="this.form.submit()"><option value=""><?= e(t('nfc.choose_customer')) ?></option>
      <?php foreach ($customers as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $customerId === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?><?= $c['phone'] ? ' — ' . e($c['phone']) : '' ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-4"><noscript><button class="btn btn-outline-primary"><?= e(t('nfc.continue')) ?></button></noscript></div>
</form>
<?php if ($customerId && $products): ?>
<form method="post" action="<?= e(url('nfc/jobs')) ?>" data-nfc-quote="<?= e(url('nfc/quote')) ?>"><?= csrf_field() ?>
<input type="hidden" name="customer_id" value="<?= (int) $customerId ?>">
<div class="row g-3">
  <div class="col-lg-8">
    <div class="qr-card"><h2><i class="bi bi-credit-card-2-front"></i> <?= e(t('nfc.product')) ?></h2>
      <div class="row g-2">
        <div class="col-md-8" data-quote-field><label class="form-label small"><?= e(t('nfc.product')) ?></label><select class="form-select" name="card_product_id" required>
          <?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e(nfc_name($p)) ?> — <?= e(t('nfc.route.' . $p['route'])) ?> · <?= e($p['chip_code']) ?> · <?= e($p['material_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4" data-quote-field><label class="form-label small"><?= e(t('nfc.qty')) ?></label><input class="form-control" type="number" name="quantity" min="1" max="10000" value="10" required></div>
      </div>
      <?php if ($finishings): ?><div class="mt-2" data-quote-field><label class="form-label small"><?= e(t('nfc.finishings')) ?></label><div class="d-flex flex-wrap gap-3">
        <?php foreach ($finishings as $f): ?><label class="form-check"><input class="form-check-input" type="checkbox" name="finishings[]" value="<?= e($f['code']) ?>"> <?= e(nfc_name($f)) ?> <small class="text-secondary">(<?= e(t('nfc.route.' . ($f['applies_to'] === 'all' ? 'any' : $f['applies_to']))) ?>)</small></label><?php endforeach; ?>
      </div></div><?php endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-person-badge"></i> <?= e(t('nfc.profile')) ?></h2>
      <p class="qr-note"><i class="bi bi-shield-lock"></i> <?= e(t('nfc.profile_note')) ?></p>
      <label class="form-label small"><?= e(t('nfc.existing_profile')) ?></label>
      <select class="form-select mb-3" name="profile_id"><option value=""><?= e(t('nfc.create_profile')) ?></option>
        <?php foreach ($profiles as $p): if ($p['status'] === 'revoked') { continue; } ?><option value="<?= (int) $p['id'] ?>"><?= e($p['number'] . ' — ' . $p['full_name']) ?> (<?= e(t('nfc.pstatus.' . $p['status'])) ?>)</option><?php endforeach; ?></select>
      <div id="nfc-new-profile">
        <div class="row g-2 mb-2">
          <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.full_name')) ?> *</label><input class="form-control" name="full_name" maxlength="150"></div>
          <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.job_title')) ?></label><input class="form-control" name="job_title" maxlength="150"></div>
          <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.company')) ?></label><input class="form-control" name="company" maxlength="150"></div>
          <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.profile_lang')) ?></label><select class="form-select" name="language"><option value="fr">Français</option><option value="ar">العربية</option></select></div>
        </div>
        <?php require __DIR__ . '/_contact_rows.php'; ?>
      </div>
    </div>
    <div class="qr-card"><h2><i class="bi bi-calendar-check"></i> <?= e(t('nfc.planning')) ?></h2>
      <div class="row g-2">
        <div class="col-md-4"><label class="form-label small"><?= e(t('nfc.deadline')) ?></label><input class="form-control" type="date" name="deadline" min="<?= e(date('Y-m-d')) ?>"></div>
        <div class="col-md-8"><label class="form-label small"><?= e(t('nfc.notes')) ?></label><input class="form-control" name="notes" maxlength="1000"></div>
      </div>
      <label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="create_order" value="1" checked> <?= e(t('nfc.create_order')) ?></label>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="qr-card nfc-quote"><h2><i class="bi bi-calculator"></i> <?= e(t('nfc.quote')) ?></h2>
      <div id="nfc-quote-out" <?php foreach ($labels as $lk => $lv): ?>data-<?= e($lk) ?>="<?= e($lv) ?>" <?php endforeach; ?>><div class="text-secondary small"><?= e(t('nfc.loading')) ?></div></div>
      <button class="btn btn-primary w-100 mt-2"><i class="bi bi-check2-circle"></i> <?= e(t('nfc.create_job')) ?></button>
    </div>
  </div>
</div>
</form>
<?php endif; ?>
</div>
<script src="<?= e(asset('js/nfc.js')) ?>"></script>
