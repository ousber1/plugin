<?php
/**
 * Profil de marque d'un client (plusieurs par client : filiales, enseignes).
 * @var ?array $p @var int $id @var ?array $customer @var array $fonts @var array $designs @var array $others @var ?array $perm @var array $hidden @var array $portalTemplates
 */
$title = $id ? $p['label'] : t('st.profile_new');
$sub = $customer ? $customer['name'] . ' · ' . $customer['code'] : '';
$icon = 'bi-person-vcard';
$actions = $id && can('stationery.create') ? '<a class="btn btn-primary" href="' . e(url('stationery/new', ['customer_id' => $customer['id']])) . '"><i class="bi bi-file-earmark-plus"></i> ' . e(t('st.new')) . '</a>' : '';
require __DIR__ . '/_head.php';
$v = static fn(string $k) => (string) (\App\Core\Session::old($k, $p[$k] ?? '') ?? '');
$socials = json_decode((string) ($p['socials'] ?? ''), true) ?: [];
$prefs = json_decode((string) ($p['preferences'] ?? ''), true) ?: [];
$edit = can('stationery.edit');
if (!$customer): ?><div class="alert alert-warning"><?= e(t('st.err.customer_required')) ?></div><?php return; endif; ?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
<div class="col-xl-8">
<form class="st-card" method="post" enctype="multipart/form-data" action="<?= e(url($id ? 'stationery/profiles/' . $id : 'stationery/profiles')) ?>"><?= csrf_field() ?>
  <input type="hidden" name="customer_id" value="<?= (int) $customer['id'] ?>">
  <fieldset <?= $edit ? '' : 'disabled' ?>>
  <h2><i class="bi bi-building"></i> <?= e(t('st.identity')) ?></h2>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label"><?= e(t('st.profile_label')) ?></label><input class="form-control" name="label" maxlength="120" value="<?= e($v('label')) ?>" placeholder="<?= e(t('st.profile_label_ph')) ?>"></div>
    <div class="col-md-4"><label class="form-label"><?= e(t('st.company_name')) ?> *</label><input class="form-control" name="company_name" required maxlength="190" value="<?= e($v('company_name')) ?>"></div>
    <div class="col-md-4"><label class="form-label"><?= e(t('st.company_name_ar')) ?></label><input class="form-control" dir="rtl" name="company_name_ar" maxlength="190" value="<?= e($v('company_name_ar')) ?>"></div>
    <div class="col-md-6"><label class="form-label"><?= e(t('st.activity')) ?></label><input class="form-control" name="activity" maxlength="190" value="<?= e($v('activity')) ?>"></div>
    <div class="col-md-6"><label class="form-label"><?= e(t('st.activity_ar')) ?></label><input class="form-control" dir="rtl" name="activity_ar" maxlength="190" value="<?= e($v('activity_ar')) ?>"></div>
    <div class="col-md-5"><label class="form-label"><?= e(t('st.address')) ?></label><input class="form-control" name="address" maxlength="255" value="<?= e($v('address')) ?>"></div>
    <div class="col-md-4"><label class="form-label"><?= e(t('st.address_ar')) ?></label><input class="form-control" dir="rtl" name="address_ar" maxlength="255" value="<?= e($v('address_ar')) ?>"></div>
    <div class="col-md-3"><label class="form-label"><?= e(t('st.city')) ?></label><input class="form-control" name="city" maxlength="100" value="<?= e($v('city')) ?>"></div>
    <div class="col-md-3"><label class="form-label"><?= e(t('st.phone')) ?></label><input class="form-control" name="phone" maxlength="40" value="<?= e($v('phone')) ?>"></div>
    <div class="col-md-3"><label class="form-label"><?= e(t('st.phone2')) ?></label><input class="form-control" name="phone2" maxlength="40" value="<?= e($v('phone2')) ?>"></div>
    <div class="col-md-3"><label class="form-label"><?= e(t('st.email')) ?></label><input class="form-control" type="email" name="email" maxlength="190" value="<?= e($v('email')) ?>"></div>
    <div class="col-md-3"><label class="form-label"><?= e(t('st.website')) ?></label><input class="form-control" name="website" maxlength="190" value="<?= e($v('website')) ?>"></div>
  </div>
  <h2 class="mt-4"><i class="bi bi-bank"></i> <?= e(t('st.legal_ids')) ?></h2>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label">ICE</label><input class="form-control" name="ice" maxlength="15" pattern="\d{15}" value="<?= e($v('ice')) ?>"></div>
    <div class="col-md-2"><label class="form-label">IF</label><input class="form-control" name="if_number" maxlength="30" value="<?= e($v('if_number')) ?>"></div>
    <div class="col-md-2"><label class="form-label">RC</label><input class="form-control" name="rc" maxlength="40" value="<?= e($v('rc')) ?>"></div>
    <div class="col-md-2"><label class="form-label">Patente</label><input class="form-control" name="patente" maxlength="40" value="<?= e($v('patente')) ?>"></div>
    <div class="col-md-2"><label class="form-label">CNSS</label><input class="form-control" name="cnss" maxlength="40" value="<?= e($v('cnss')) ?>"></div>
  </div>
  <h2 class="mt-4"><i class="bi bi-palette"></i> <?= e(t('st.brand')) ?></h2>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label"><?= e(t('st.logo')) ?></label><input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp">
      <?php if ($id && $p['logo']): ?><img class="mt-2 border rounded p-1" src="<?= e(url('stationery/profiles/' . $id . '/logo')) ?>" alt="" style="max-height:60px;max-width:100%"><?php endif; ?>
      <div class="form-text"><?= e(t('st.logo_help')) ?></div></div>
    <div class="col-md-2"><label class="form-label"><?= e(t('st.brand_color')) ?></label><input class="form-control form-control-color w-100" type="color" name="brand_color" value="<?= e($v('brand_color') ?: '#1f3a93') ?>"></div>
    <div class="col-md-2"><label class="form-label"><?= e(t('st.brand2_color')) ?></label><input class="form-control form-control-color w-100" type="color" name="brand2_color" value="<?= e($v('brand2_color') ?: '#f39c12') ?>"></div>
    <div class="col-md-2"><label class="form-label"><?= e(t('st.font')) ?></label><select class="form-select" name="font_family">
      <?php foreach (array_merge([['sans', 'Sans'], ['serif', 'Serif'], ['mono', 'Mono']], array_map(static fn($f) => ['cf_' . $f['id'], $f['name']], $fonts)) as [$k, $n]): ?><option value="<?= e($k) ?>" <?= $v('font_family') === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label"><?= e(t('st.pref_language')) ?></label><select class="form-select" name="pref_language"><?php foreach (['fr', 'ar', 'mixed'] as $l): ?><option value="<?= $l ?>" <?= ($prefs['language'] ?? 'fr') === $l ? 'selected' : '' ?>><?= e(t('st.lang.' . $l)) ?></option><?php endforeach; ?></select></div>
    <?php foreach (\App\Services\Stationery\StationeryProfiles::SOCIALS as $s): ?><div class="col-md-4 col-lg"><label class="form-label text-capitalize"><?= e($s) ?></label><input class="form-control" name="socials[<?= e($s) ?>]" maxlength="120" value="<?= e((string) ($socials[$s] ?? '')) ?>"></div><?php endforeach; ?>
    <div class="col-md-6"><label class="form-label"><?= e(t('st.authorized_contact')) ?></label><input class="form-control" name="authorized_contact" maxlength="150" value="<?= e($v('authorized_contact')) ?>"></div>
    <div class="col-md-6"><label class="form-label"><?= e(t('st.authorized_phone')) ?></label><input class="form-control" name="authorized_phone" maxlength="40" value="<?= e($v('authorized_phone')) ?>"></div>
    <div class="col-12"><label class="form-label"><?= e(t('st.pref_notes')) ?></label><input class="form-control" name="pref_notes" maxlength="500" value="<?= e((string) ($prefs['notes'] ?? '')) ?>"></div>
    <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_default" value="1" <?= !$id || (int) ($p['is_default'] ?? 0) ? 'checked' : '' ?>> <?= e(t('st.default_profile')) ?></label></div>
  </div>
  <h2 class="mt-4"><i class="bi bi-heart-pulse"></i> <?= e(t('st.medical_section')) ?></h2>
  <div class="st-medical mb-2"><i class="bi bi-shield-exclamation"></i> <?= e(t('st.medical_rule')) ?></div>
  <div class="row g-3">
    <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_medical" value="1" <?= (int) ($p['is_medical'] ?? 0) ? 'checked' : '' ?>> <?= e(t('st.is_medical')) ?></label></div>
    <div class="col-md-4"><label class="form-label"><?= e(t('st.medical_title')) ?></label><input class="form-control" name="medical_title" maxlength="150" value="<?= e($v('medical_title')) ?>" placeholder="Dr …"></div>
    <div class="col-md-4"><label class="form-label"><?= e(t('st.medical_specialty')) ?></label><input class="form-control" name="medical_specialty" maxlength="150" value="<?= e($v('medical_specialty')) ?>"></div>
    <div class="col-md-4"><label class="form-label"><?= e(t('st.medical_registration')) ?></label><input class="form-control" name="medical_registration" maxlength="80" value="<?= e($v('medical_registration')) ?>"></div>
    <p class="small text-body-secondary mb-0"><?= e(t('st.medical_edit_resets')) ?></p>
  </div>
  <button class="btn btn-primary mt-3"><i class="bi bi-floppy"></i> <?= e(t('st.save')) ?></button>
  </fieldset>
</form>
</div>
<div class="col-xl-4">
  <?php if ($id && (int) $p['is_medical']): ?>
    <div class="st-card"><h2><i class="bi bi-patch-check"></i> <?= e(t('st.medical_verification')) ?></h2>
      <?php if ($p['medical_verified_at']): ?><div class="alert alert-success py-2 small"><?= e(t('st.medical_verified_on', ['d' => format_date($p['medical_verified_at'], true)])) ?><br><?= e((string) $p['medical_verification']) ?></div>
      <?php else: ?><div class="alert alert-danger py-2 small"><?= e(t('st.medical_not_verified')) ?></div><?php endif; ?>
      <?php if (can('stationery.medical.verify')): ?><form method="post" action="<?= e(url('stationery/profiles/' . $id . '/verify')) ?>"><?= csrf_field() ?>
        <label class="form-label small"><?= e(t('st.medical_evidence')) ?></label><input class="form-control mb-2" name="evidence" required minlength="5" maxlength="255" placeholder="<?= e(t('st.medical_evidence_ph')) ?>">
        <button class="btn btn-sm btn-success"><i class="bi bi-shield-check"></i> <?= e(t('st.medical_verify')) ?></button></form><?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if ($others): ?><div class="st-card"><h2><i class="bi bi-diagram-2"></i> <?= e(t('st.other_profiles')) ?></h2>
    <?php foreach ($others as $o): ?><div class="small py-1 border-bottom"><a href="<?= e(url('stationery/profiles/' . $o['id'])) ?>" class="<?= (int) $o['id'] === $id ? 'fw-bold' : '' ?>"><?= e($o['label']) ?></a><?= (int) $o['is_default'] ? ' ★' : '' ?></div><?php endforeach; ?>
    <a class="btn btn-sm btn-outline-secondary mt-2" href="<?= e(url('stationery/profiles/new', ['customer_id' => $customer['id']])) ?>"><i class="bi bi-plus"></i> <?= e(t('st.profile_add_branch')) ?></a></div><?php endif; ?>
  <?php if ($perm && can('stationery.portal.manage')): ?>
    <form class="st-card" method="post" action="<?= e(url('stationery/customers/' . $customer['id'] . '/portal')) ?>"><?= csrf_field() ?>
      <h2><i class="bi bi-buildings"></i> <?= e(t('st.portal_rights')) ?></h2>
      <?php foreach (['can_order', 'can_custom', 'can_reorder'] as $k): ?><label class="form-check"><input class="form-check-input" type="checkbox" name="<?= $k ?>" value="1" <?= $perm[$k] ? 'checked' : '' ?>> <?= e(t('st.perm.' . $k)) ?></label><?php endforeach; ?>
      <?php if ($portalTemplates): ?><label class="form-label small mt-2"><?= e(t('st.hidden_templates')) ?></label>
        <select class="form-select form-select-sm" name="hidden_templates[]" multiple size="5"><?php foreach ($portalTemplates as $tp): ?><option value="<?= (int) $tp['id'] ?>" <?= in_array((int) $tp['id'], $hidden, true) ? 'selected' : '' ?>><?= e($tp['name']) ?></option><?php endforeach; ?></select><?php endif; ?>
      <button class="btn btn-sm btn-primary mt-2"><?= e(t('st.save')) ?></button></form>
  <?php endif; ?>
  <?php if ($designs): ?><div class="st-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('st.history')) ?></h2>
    <?php foreach ($designs as $dd): ?><div class="small py-1 border-bottom d-flex justify-content-between"><a href="<?= e(url('stationery/designs/' . $dd['id'])) ?>"><?= e($dd['number']) ?></a><span class="text-truncate mx-2"><?= e($dd['type_name']) ?></span><?php $s = $dd['status']; require __DIR__ . '/_status.php'; ?></div><?php endforeach; ?></div><?php endif; ?>
  <?php if ($id && can('stationery.delete')): ?><form method="post" action="<?= e(url('stationery/profiles/' . $id . '/delete')) ?>" onsubmit="return confirm(<?= e(json_encode(t('st.delete_confirm'))) ?>)"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> <?= e(t('st.delete')) ?></button></form><?php endif; ?>
</div>
</div>
</div>
