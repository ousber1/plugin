<?php
/** Lecteurs NFC et pont local. @var array $readers @var array $hw @var ?array $secret @var bool $demo @var string $endpoint */
$title = t('nfc.menu.hardware');
$sub = t('nfc.hardware_sub');
$icon = 'bi-usb-symbol';
$actions = '<a class="btn btn-outline-primary" href="' . e(url('nfc/hardware/bridge.zip')) . '"><i class="bi bi-download"></i> ' . e(t('nfc.download_bridge')) . '</a>';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<?php if ($secret): ?>
<div class="qr-card border-success"><h2><i class="bi bi-key"></i> <?= e(t('nfc.secret_once')) ?></h2>
  <p class="small"><?= e(t('nfc.secret_hint')) ?></p>
  <div class="nfc-secret mb-2">[server]<br>url = <?= e($endpoint) ?><br>key_id = <?= e($secret['key_id']) ?><br>secret = <?= e($secret['secret']) ?></div>
</div>
<?php endif; ?>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="qr-card"><h2><i class="bi bi-usb-symbol"></i> <?= e(t('nfc.readers')) ?></h2>
      <div class="table-responsive"><table class="table table-sm align-middle qr-table mb-0"><thead><tr><th><?= e(t('nfc.name')) ?></th><th><?= e(t('nfc.device')) ?></th><th><?= e(t('nfc.status')) ?></th><th><?= e(t('nfc.last_seen')) ?></th><th><?= e(t('nfc.verified_n')) ?></th><th><?= e(t('nfc.failures')) ?></th><th></th></tr></thead><tbody>
      <?php if (!$readers): ?><tr><td colspan="7" class="text-secondary"><?= e(t('nfc.no_readers')) ?></td></tr><?php endif; ?>
      <?php foreach ($readers as $r): $on = $r['last_seen_at'] && strtotime($r['last_seen_at']) >= time() - 120; ?>
        <tr><td><span class="nfc-dot d-inline-block<?= $on ? ' on' : '' ?>"></span> <b><?= e($r['name']) ?></b><?= nfc_demo($r['is_demo']) ?><br><small class="text-secondary"><?= e($r['location'] ?? '') ?> · <span class="qr-mono"><?= e($r['key_id']) ?></span></small></td>
          <td class="small"><?= e($r['device_name'] ?: '—') ?><?= $r['bridge_version'] ? '<br><span class="text-secondary">bridge ' . e($r['bridge_version']) . '</span>' : '' ?></td>
          <td><?= nfc_badge('reader', $r['status']) ?></td><td class="small"><?= e($r['last_seen_at'] ? format_date($r['last_seen_at'], true) : t('nfc.never_seen')) ?></td>
          <td><?= (int) $r['verified'] ?></td><td><?= (int) $r['failures'] ?></td>
          <td class="text-end text-nowrap">
            <form method="post" action="<?= e(url('nfc/hardware/' . $r['id'] . '/secret')) ?>" class="d-inline" onsubmit="return confirm(<?= e(json_encode(t('nfc.confirm_secret'))) ?>)"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="<?= e(t('nfc.new_secret')) ?>"><i class="bi bi-key"></i></button></form>
            <form method="post" action="<?= e(url('nfc/hardware/' . $r['id'] . '/toggle')) ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm <?= $r['status'] === 'disabled' ? 'btn-outline-success' : 'btn-outline-danger' ?>" title="<?= e(t($r['status'] === 'disabled' ? 'nfc.enable' : 'nfc.disable')) ?>"><i class="bi <?= $r['status'] === 'disabled' ? 'bi-play' : 'bi-pause' ?>"></i></button></form>
          </td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </div>
    <div class="qr-card"><h2><i class="bi bi-journal-code"></i> <?= e(t('nfc.hw_log')) ?></h2>
      <div class="table-responsive nfc-log"><table class="table table-sm mb-0"><thead><tr><th><?= e(t('nfc.date')) ?></th><th><?= e(t('nfc.reader')) ?></th><th><?= e(t('nfc.event')) ?></th><th>IP</th><th><?= e(t('nfc.details')) ?></th></tr></thead><tbody>
      <?php if (!$hw): ?><tr><td colspan="5" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
      <?php foreach ($hw as $h): ?><tr class="<?= in_array($h['event'], ['auth_failed', 'replay', 'refused'], true) ? 'bad' : '' ?>"><td class="text-nowrap"><?= e(format_date($h['created_at'], true)) ?></td><td><?= e($h['reader_name'] ?? '—') ?></td><td><?= e($h['event']) ?></td><td class="qr-mono"><?= e($h['ip'] ?? '') ?></td><td class="small qr-mono"><?= e(mb_substr((string) ($h['details'] ?? ''), 0, 160)) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="qr-card"><h2><i class="bi bi-plus-circle"></i> <?= e(t('nfc.add_reader')) ?></h2>
      <form method="post" action="<?= e(url('nfc/hardware')) ?>"><?= csrf_field() ?>
        <input class="form-control form-control-sm mb-2" name="name" required maxlength="100" placeholder="<?= e(t('nfc.reader_name')) ?>">
        <input class="form-control form-control-sm mb-2" name="location" maxlength="100" placeholder="<?= e(t('nfc.location')) ?>">
        <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_demo" value="1"<?= $demo ? '' : ' disabled' ?>> <?= e(t('nfc.demo_reader')) ?></label>
        <?php if (!$demo): ?><p class="small text-secondary"><?= e(t('nfc.demo_disabled')) ?></p><?php endif; ?>
        <button class="btn btn-sm btn-primary w-100"><?= e(t('nfc.create')) ?></button>
      </form>
    </div>
    <div class="qr-card"><h2><i class="bi bi-hdd-network"></i> <?= e(t('nfc.bridge_setup')) ?></h2>
      <ol class="small ps-3 mb-2"><li><?= e(t('nfc.bs1')) ?></li><li><?= e(t('nfc.bs2')) ?></li><li><?= e(t('nfc.bs3')) ?></li><li><?= e(t('nfc.bs4')) ?></li></ol>
      <div class="qr-mono small">pip install pyscard<br>python bridge.py --config bridge.ini --list-readers<br>python bridge.py --config bridge.ini</div>
      <p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.bridge_compat')) ?></p>
    </div>
  </div>
</div>
</div>
