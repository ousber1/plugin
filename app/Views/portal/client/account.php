<?php
/** Compte client : profil, préférences, adresses, sécurité. */
$tab = in_array($_GET['tab'] ?? '', ['profile', 'addresses', 'security'], true) ? $_GET['tab'] : 'profile';
?>
<div class="op-title"><div><h1><?= e(t('op.account')) ?></h1><p><?= e($pc['email']) ?> · <?= e(t('op.client_code', ['c' => (string) $pc['customer_code']])) ?></p></div></div>
<div class="op-tabs" role="tablist">
  <?php foreach (['profile' => 'bi-person', 'addresses' => 'bi-geo-alt', 'security' => 'bi-shield-lock'] as $k => $i): ?>
    <button type="button" role="tab" data-tab="<?= $k ?>" class="<?= $tab === $k ? 'active' : '' ?>"><i class="bi <?= $i ?>"></i> <?= e(t('op.acc.' . $k)) ?></button>
  <?php endforeach; ?>
</div>
<section class="op-pane <?= $tab === 'profile' ? 'active' : '' ?>" data-pane="profile">
  <form class="op-card" method="post" action="<?= e(url('client/account')) ?>"><?= csrf_field() ?>
    <div class="row g-2">
      <div class="col-md-6"><label class="form-label small" for="fn"><?= e(t('op.full_name')) ?></label><input class="form-control" id="fn" name="full_name" required value="<?= e((string) $pc['full_name']) ?>"></div>
      <div class="col-md-6"><label class="form-label small" for="cn"><?= e(t('op.company')) ?></label><input class="form-control" id="cn" name="company_name" value="<?= e((string) $pc['company_name']) ?>"></div>
      <div class="col-md-4"><label class="form-label small" for="ph"><?= e(t('op.phone')) ?></label><input class="form-control" id="ph" name="phone" inputmode="tel" required value="<?= e((string) $pc['phone']) ?>"></div>
      <div class="col-md-4"><label class="form-label small" for="wa">WhatsApp</label><input class="form-control" id="wa" name="whatsapp" inputmode="tel" value="<?= e((string) $pc['whatsapp']) ?>"></div>
      <div class="col-md-4"><label class="form-label small" for="ic">ICE</label><input class="form-control" id="ic" name="ice" inputmode="numeric" maxlength="15" value="<?= e((string) $pc['ice']) ?>"></div>
      <div class="col-md-8"><label class="form-label small" for="ad"><?= e(t('op.address')) ?></label><input class="form-control" id="ad" name="address" value="<?= e((string) $pc['address']) ?>"></div>
      <div class="col-md-4"><label class="form-label small" for="ct"><?= e(t('op.city')) ?></label><input class="form-control" id="ct" name="city" value="<?= e((string) $pc['city']) ?>"></div>
    </div>
    <h2 class="mt-4"><i class="bi bi-bell"></i> <?= e(t('op.prefs')) ?></h2>
    <div class="row g-2">
      <div class="col-md-4"><label class="form-label small" for="lg"><?= e(t('op.language')) ?></label><select class="form-select" id="lg" name="lang"><option value="fr" <?= $pc['lang'] === 'fr' ? 'selected' : '' ?>>Français</option><option value="ar" <?= $pc['lang'] === 'ar' ? 'selected' : '' ?>>العربية / الدارجة</option></select></div>
      <div class="col-md-8 d-flex flex-wrap gap-3 align-items-end">
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="ne" name="notify_email" value="1" <?= (int) $pc['notify_email'] ? 'checked' : '' ?>><label class="form-check-label" for="ne"><?= e(t('op.notify_email')) ?></label></div>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="nw" name="notify_whatsapp" value="1" <?= (int) $pc['notify_whatsapp'] ? 'checked' : '' ?>><label class="form-check-label" for="nw"><?= e(t('op.notify_whatsapp')) ?></label></div>
      </div>
    </div>
    <button class="btn op-btn-brand mt-3"><?= e(t('op.save')) ?></button>
  </form>
</section>
<section class="op-pane <?= $tab === 'addresses' ? 'active' : '' ?>" data-pane="addresses">
  <div class="row g-3">
    <div class="col-lg-6"><div class="op-card"><h2><i class="bi bi-geo-alt"></i> <?= e(t('op.addresses')) ?></h2>
      <?php if (!$addresses): ?><p class="op-muted small"><?= e(t('op.no_addresses')) ?></p><?php endif; ?>
      <?php foreach ($addresses as $a): ?>
        <div class="d-flex gap-2 p-2 border rounded-3 mb-2 small"><div class="flex-grow-1"><strong><?= e($a['label']) ?></strong><?= (int) $a['is_default'] ? ' <span class="badge text-bg-primary">' . e(t('op.default')) . '</span>' : '' ?>
          <div><?= e($a['recipient']) ?> · <span dir="ltr"><?= e($a['phone']) ?></span></div><div class="op-muted"><?= e($a['address']) ?>, <?= e($a['city']) ?></div></div>
          <form method="post" action="<?= e(url('client/account/address/' . $a['id'] . '/delete')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" aria-label="<?= e(t('op.remove')) ?>"><i class="bi bi-trash"></i></button></form></div>
      <?php endforeach; ?></div></div>
    <div class="col-lg-6"><form class="op-card" method="post" action="<?= e(url('client/account/address')) ?>"><?= csrf_field() ?><h2><i class="bi bi-plus-circle"></i> <?= e(t('op.new_address')) ?></h2>
      <div class="row g-2">
        <div class="col-6"><input class="form-control" name="label" placeholder="<?= e(t('op.addr_label')) ?>"></div><div class="col-6"><input class="form-control" name="recipient" required placeholder="<?= e(t('op.recipient')) ?>"></div>
        <div class="col-6"><input class="form-control" name="phone" required inputmode="tel" placeholder="<?= e(t('op.phone')) ?>"></div><div class="col-6"><input class="form-control" name="city" required placeholder="<?= e(t('op.city')) ?>"></div>
        <div class="col-12"><input class="form-control" name="address" required placeholder="<?= e(t('op.address')) ?>"></div>
        <div class="col-12"><input class="form-control" name="instructions" placeholder="<?= e(t('op.delivery_instructions')) ?>"></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="df"><label class="form-check-label small" for="df"><?= e(t('op.default')) ?></label></div></div>
      </div><button class="btn op-btn-brand mt-2"><?= e(t('op.save')) ?></button></form></div>
  </div>
</section>
<section class="op-pane <?= $tab === 'security' ? 'active' : '' ?>" data-pane="security">
  <div class="row g-3">
    <div class="col-lg-6"><form class="op-card" method="post" action="<?= e(url('client/account/password')) ?>"><?= csrf_field() ?><h2><i class="bi bi-key"></i> <?= e(t('op.change_password')) ?></h2>
      <input class="form-control mb-2" type="password" name="current" required autocomplete="current-password" placeholder="<?= e(t('op.current_password')) ?>" aria-label="<?= e(t('op.current_password')) ?>">
      <input class="form-control mb-2" type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="<?= e(t('op.new_password')) ?>" aria-label="<?= e(t('op.new_password')) ?>">
      <input class="form-control mb-2" type="password" name="password_confirm" required autocomplete="new-password" placeholder="<?= e(t('op.password_confirm')) ?>" aria-label="<?= e(t('op.password_confirm')) ?>">
      <small class="op-muted d-block mb-2"><?= e(t('op.password_rules')) ?></small><button class="btn op-btn-brand"><?= e(t('op.save_password')) ?></button></form></div>
    <div class="col-lg-6"><div class="op-card"><h2><i class="bi bi-laptop"></i> <?= e(t('op.sessions')) ?></h2>
      <?php foreach ($sessions as $s): ?><div class="small border-bottom py-1"><span class="text-truncate d-block"><?= e(mb_strimwidth((string) $s['user_agent'], 0, 70, '…')) ?></span><span class="op-muted"><?= e($s['ip_address']) ?> · <?= e(format_date($s['last_seen_at'], true)) ?></span></div><?php endforeach; ?>
      <form method="post" action="<?= e(url('client/account/sessions')) ?>" class="mt-2"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><?= e(t('op.revoke_sessions')) ?></button></form></div></div>
  </div>
</section>
