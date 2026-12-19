<?php
/** Panier + validation (fichiers, livraison, consignes) en une seule étape. */
use App\Services\Portal\Portal;

$money = static fn($v) => Portal::money((float) $v);
?>
<div class="op-title"><div><h1><?= e(t('op.cart')) ?></h1><p><?= e(t('op.cart_sub')) ?></p></div>
  <a class="btn btn-outline-secondary" href="<?= e(url('client')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('op.add_more')) ?></a></div>

<?php if (!$lines): ?>
  <div class="op-card op-empty"><i class="bi bi-bag"></i><?= e(t('op.cart_empty')) ?><div class="mt-3"><a class="btn op-btn-brand" href="<?= e(url('client')) ?>"><?= e(t('op.browse')) ?></a></div></div>
<?php else: ?>
<form method="post" action="<?= e(url('client/checkout')) ?>" enctype="multipart/form-data" id="op-checkout" class="op-config" data-max="<?= (int) $maxMb ?>">
  <?= csrf_field() ?>
  <div>
    <?php $n = 0; foreach ($lines as $key => $l): $n++; $p = $l['p']; $e = $l['e']; ?>
      <div class="op-card">
        <div class="d-flex gap-3">
          <div class="op-pimg rounded-3 flex-shrink-0" style="width:5.5rem;aspect-ratio:1"><?php if ($p['images']): ?><img src="<?= e(asset($p['images'][0])) ?>" alt=""><?php else: ?><i class="bi bi-image fs-3"></i><?php endif; ?></div>
          <div class="flex-grow-1 min-w-0">
            <div class="d-flex justify-content-between gap-2"><strong><?= $n ?>. <?= e(Portal::localized($p, 'name')) ?></strong>
              <span class="fw-bold text-nowrap"><?= $e['quote_only'] ? e(t('op.on_quote')) : e($money($e['ttc'])) ?></span></div>
            <div class="small op-muted">
              <?= e(t('op.quantity')) ?> : <?= (int) $e['qty'] ?><?php if ($e['width']): ?> · <?= e(rtrim(rtrim((string) $e['width'], '0'), '.')) ?> × <?= e(rtrim(rtrim((string) $e['height'], '0'), '.')) ?> cm (<?= e(number_format($e['area_m2'], 2, ',', ' ')) ?> m²)<?php endif; ?>
              <?php foreach ($e['options'] as $o): ?> · <?= e($o['label']) ?> : <?= e($o['value']) ?><?php endforeach; ?>
            </div>
            <?php if (!$e['ok']): ?><div class="small text-danger"><?= e(implode(' ', $e['errors'])) ?></div><?php endif; ?>
            <?php if (!empty($l['c']['instructions'])): ?><div class="small mt-1"><i class="bi bi-chat-left-text"></i> <?= e($l['c']['instructions']) ?></div><?php endif; ?>
            <div class="d-flex gap-2 mt-2">
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('client/p/' . $p['slug'], ['edit' => $key])) ?>"><i class="bi bi-pencil"></i> <?= e(t('op.edit')) ?></a>
              <button class="btn btn-sm btn-outline-danger" form="rm-<?= e($key) ?>"><i class="bi bi-trash"></i> <?= e(t('op.remove')) ?></button>
            </div>
          </div>
        </div>
        <?php if (!empty($pc)): ?>
        <div class="op-drop mt-3" data-drop>
          <input type="file" name="files[<?= e($key) ?>][]" multiple accept=".pdf,.ai,.eps,.svg,.psd,.tif,.tiff,.png,.jpg,.jpeg,.zip">
          <i class="bi bi-cloud-arrow-up"></i>
          <div class="fw-semibold"><?= e(t('op.drop_files')) ?></div>
          <div class="small op-muted"><?= e(t('op.drop_help', ['mb' => $maxMb])) ?></div>
          <ul class="op-flist"></ul>
          <input class="form-control form-control-sm mt-2" name="file_notes[<?= e($key) ?>]" maxlength="500" placeholder="<?= e(t('op.file_note_ph')) ?>" onclick="event.stopPropagation()">
        </div>
        <?php if (Portal::localized($p, 'artwork_specs') !== ''): ?><div class="small op-muted mt-2"><i class="bi bi-file-earmark-check"></i> <?= e(Portal::localized($p, 'artwork_specs')) ?></div><?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <?php if (!empty($pc)): ?>
    <div class="op-card">
      <h2><i class="bi bi-truck"></i> <?= e(t('op.delivery')) ?></h2>
      <div class="op-choices mb-3" role="radiogroup" aria-label="<?= e(t('op.delivery')) ?>">
        <label class="op-choice"><input type="radio" name="delivery_mode" value="pickup" checked><span><i class="bi bi-shop"></i> <?= e(t('op.mode.pickup')) ?><small><?= e(t('op.free')) ?></small></span></label>
        <label class="op-choice"><input type="radio" name="delivery_mode" value="local"><span><i class="bi bi-bicycle"></i> <?= e(t('op.mode.local')) ?><small>+<?= e($money($fees['local'])) ?></small></span></label>
        <label class="op-choice"><input type="radio" name="delivery_mode" value="city"><span><i class="bi bi-truck"></i> <?= e(t('op.mode.city')) ?><small>+<?= e($money($fees['city'])) ?></small></span></label>
      </div>
      <div id="op-address" hidden>
        <?php if ($addresses): ?>
          <select class="form-select mb-2" name="address_id" id="op-addr-select">
            <?php foreach ($addresses as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e($a['label'] . ' — ' . $a['recipient'] . ', ' . $a['address'] . ', ' . $a['city']) ?></option><?php endforeach; ?>
            <option value=""><?= e(t('op.new_address')) ?></option>
          </select>
        <?php endif; ?>
        <div class="row g-2" id="op-addr-new" <?= $addresses ? 'hidden' : '' ?>>
          <div class="col-sm-6"><input class="form-control" name="recipient" placeholder="<?= e(t('op.recipient')) ?>" value="<?= e((string) $pc['full_name']) ?>"></div>
          <div class="col-sm-6"><input class="form-control" name="recipient_phone" inputmode="tel" placeholder="<?= e(t('op.phone')) ?>" value="<?= e((string) $pc['phone']) ?>"></div>
          <div class="col-sm-8"><input class="form-control" name="delivery_address" placeholder="<?= e(t('op.address')) ?>" value="<?= e((string) $pc['address']) ?>"></div>
          <div class="col-sm-4"><input class="form-control" name="delivery_city" placeholder="<?= e(t('op.city')) ?>" value="<?= e((string) $pc['city']) ?>"></div>
          <div class="col-12"><input class="form-control" name="delivery_instructions" maxlength="255" placeholder="<?= e(t('op.delivery_instructions')) ?>"></div>
        </div>
      </div>
    </div>
    <div class="op-card">
      <h2><i class="bi bi-card-text"></i> <?= e(t('op.details')) ?></h2>
      <div class="row g-2">
        <div class="col-md-8"><label class="form-label small" for="t"><?= e(t('op.project_title')) ?></label><input class="form-control" id="t" name="title" maxlength="190" placeholder="<?= e(t('op.project_title_ph')) ?>"></div>
        <div class="col-md-4"><label class="form-label small" for="dd"><?= e(t('op.desired_date')) ?></label><input class="form-control" type="date" id="dd" name="desired_date" min="<?= date('Y-m-d') ?>"></div>
        <div class="col-12"><label class="form-label small" for="nt"><?= e(t('op.notes')) ?></label><textarea class="form-control" id="nt" name="notes" rows="3" maxlength="5000" placeholder="<?= e(t('op.notes_ph')) ?>"></textarea></div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <aside class="op-summary">
    <div class="op-card">
      <div class="small op-muted"><?= e(t('op.estimate_total')) ?></div>
      <div class="op-total"><?= e($money($total)) ?></div>
      <div class="small op-muted mb-3"><?= e(t('op.estimate_note')) ?></div>
      <?php if (!empty($pc)): ?>
        <div class="op-progress mb-2" hidden id="op-progress"><span></span></div>
        <div class="text-danger small mb-2" id="op-submit-error" role="alert"></div>
        <button class="btn op-btn-brand w-100 btn-lg" id="op-submit"><i class="bi bi-send"></i> <?= e(t('op.submit')) ?></button>
        <p class="small op-muted mt-2 mb-0"><i class="bi bi-shield-check"></i> <?= e(t('op.submit_note')) ?></p>
      <?php else: ?>
        <p class="small"><?= e(t('op.login_to_order')) ?></p>
        <a class="btn op-btn-brand w-100 mb-2" href="<?= e(url('client/login')) ?>"><?= e(t('op.login')) ?></a>
        <a class="btn btn-outline-secondary w-100" href="<?= e(url('client/register')) ?>"><?= e(t('op.create_account')) ?></a>
      <?php endif; ?>
    </div>
  </aside>
</form>
<?php foreach ($lines as $key => $l): ?><form id="rm-<?= e($key) ?>" method="post" action="<?= e(url('client/cart/remove')) ?>"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($key) ?>"></form><?php endforeach; ?>
<script>window.OP_I18N = <?= json_encode(['too_big' => t('op.err.too_big', ['mb' => $maxMb]), 'bad_type' => t('op.err.bad_type'), 'error' => t('op.err.network'),
    'sending' => t('op.sending'), 'remove' => t('op.remove')], JSON_UNESCAPED_UNICODE) ?>;</script>
<?php endif; ?>
