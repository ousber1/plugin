<?php
/**
 * Vérification : scan caméra (BarcodeDetector), lecteur USB ou saisie ; verdict ; actions ; journal.
 * @var string $q @var ?array $rec @var array $logs @var array $recent @var array $stats @var array $boot
 */
use App\Controllers\SerialController;
use App\Core\Lang;
use App\Core\View;
use App\Services\Serial\SerialVerify;

$v = $rec ? SerialVerify::verdict($rec) : null;
$tone = $v['tone'] ?? 'secondary';
$icon = ['success' => 'bi-check-circle-fill', 'warning' => 'bi-exclamation-triangle-fill', 'danger' => 'bi-x-octagon-fill'][$tone] ?? 'bi-question-circle';
$canSettings = can('serial.settings');
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-qr-code-scan', 'title' => t('sr.menu.verify'), 'sub' => t('sr.verify_sub'), 'back' => 'serial/verify', 'active' => 'verify']); ?>
<div class="row g-3">
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-body">
      <form id="vForm" method="get" action="<?= e(url('serial/verify')) ?>" class="mb-2"><?php if (!pretty_urls_active()): ?><input type="hidden" name="route" value="serial/verify"><?php endif; ?>
        <div class="input-group input-group-lg"><span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
          <input class="form-control" name="q" id="vQ" value="<?= e($q) ?>" autocomplete="off" autofocus placeholder="<?= e(t('sr.scan_placeholder')) ?>">
          <button class="btn btn-primary"><?= e(t('sr.check')) ?></button></div></form>
      <div class="d-flex flex-wrap gap-2 align-items-center small">
        <button type="button" class="btn btn-outline-secondary btn-sm" id="vCam"><i class="bi bi-camera-video"></i> <?= e(t('sr.camera')) ?></button>
        <label class="ms-auto"><?= e(t('sr.auto_action')) ?></label>
        <select class="form-select form-select-sm w-auto" id="vAuto"><option value=""><?= e(t('sr.auto.none')) ?></option><option value="use"><?= e(t('sr.auto.use')) ?></option><option value="redeem"><?= e(t('sr.auto.redeem')) ?></option></select>
      </div>
      <div class="sr-cam mt-2" id="vScan" hidden><video id="vVideo" playsinline muted></video><div class="sr-cam-aim"></div>
        <button type="button" class="btn btn-sm btn-light sr-cam-close" id="vStop" aria-label="<?= e(t('sr.close')) ?>"><i class="bi bi-x-lg"></i></button></div>
      <div class="small text-body-secondary mt-2" id="vCamMsg"><?= e(t('sr.scan_help')) ?></div>
    </div></div>
    <div class="card"><div class="card-header fw-semibold small"><?= e(t('sr.status_overview')) ?></div><div class="card-body"><div class="sr-status sr-status-sm">
      <?php foreach ($stats as $k => $n): ?><div class="border-start border-4 border-<?= e(SerialController::STATUS_BADGE[$k] ?? 'secondary') ?> ps-2"><b><?= number_format($n, 0, ',', ' ') ?></b><small><?= e(t('sr.st.' . $k)) ?></small></div><?php endforeach; ?>
    </div></div></div>
  </div>

  <div class="col-lg-7">
    <div id="vResult">
    <?php if ($q !== '' && !$rec): ?>
      <div class="sr-verdict sr-verdict-danger"><i class="bi bi-x-octagon-fill"></i><div><b><?= e(t('sr.not_found_code')) ?></b><div class="small"><code><?= e($q) ?></code></div></div></div>
    <?php elseif ($rec): ?>
      <div class="sr-verdict sr-verdict-<?= e($tone) ?>"><i class="bi <?= e($icon) ?>"></i><div><b><?= e($v['label']) ?></b><div class="fs-4 font-monospace"><?= e($rec['serial']) ?></div></div></div>
      <div class="card mt-2"><div class="card-body small">
        <div class="row g-2">
          <div class="col-6"><span class="text-body-secondary d-block"><?= e(t('sr.status')) ?></span><span class="badge text-bg-<?= e(SerialController::STATUS_BADGE[$rec['status']] ?? 'secondary') ?>"><?= e(t('sr.st.' . $rec['status'])) ?></span><?= (int) $rec['use_count'] ? ' ×' . (int) $rec['use_count'] : '' ?></div>
          <div class="col-6"><span class="text-body-secondary d-block"><?= e(t('sr.policy')) ?></span><?= e(t('sr.pol.' . $rec['policy'])) ?></div>
          <div class="col-6"><span class="text-body-secondary d-block"><?= e(t('sr.batch')) ?></span><a href="<?= e(url('serial/batches/' . $rec['batch_id'])) ?>"><?= e($rec['batch_number']) ?></a> · #<?= (int) $rec['seq'] ?></div>
          <div class="col-6"><span class="text-body-secondary d-block"><?= e(t('sr.product_series')) ?></span><?= e(($rec['product_name'] ?? '—') . ' · ' . $rec['series_name']) ?></div>
          <?php if ($rec['expires_on']): ?><div class="col-6"><span class="text-body-secondary d-block"><?= e(t('sr.expires')) ?></span><?= e(format_date($rec['expires_on'])) ?></div><?php endif; ?>
          <?php if ($rec['customer_name']): ?><div class="col-6"><span class="text-body-secondary d-block"><?= e(t('sr.customer')) ?></span><?= e($rec['customer_name']) ?></div><?php endif; ?>
          <?php if ($rec['status_at']): ?><div class="col-12"><span class="text-body-secondary d-block"><?= e(t('sr.last_change')) ?></span><?= e(format_date($rec['status_at'], true)) ?> · <?= e($rec['status_by_name'] ?? '') ?></div><?php endif; ?>
          <?php if ($rec['data']): ?><div class="col-12"><span class="text-body-secondary d-block"><?= e(t('sr.data')) ?></span><dl class="row mb-0"><?php foreach (array_slice($rec['data'], 0, 12, true) as $k => $val): if (!is_scalar($val)) { continue; } ?><dt class="col-4 fw-normal text-body-secondary"><?= e((string) $k) ?></dt><dd class="col-8 mb-0"><?= e((string) $val) ?></dd><?php endforeach; ?></dl></div><?php endif; ?>
        </div>
        <hr>
        <div class="d-flex flex-wrap gap-2">
          <?php $acts = ['use' => ['bi-check2-square', 'primary'], 'redeem' => ['bi-cash-coin', 'success'], 'activate' => ['bi-lightning', 'outline-secondary'], 'expire' => ['bi-hourglass-bottom', 'outline-warning']];
          foreach ($acts as $a => [$ic, $c]): ?>
            <form method="post" action="<?= e(url('serial/records/' . $rec['id'] . '/act')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $a ?>"><button class="btn btn-sm btn-<?= $c ?>"><i class="bi <?= $ic ?>"></i> <?= e(t('sr.act.' . $a)) ?></button></form>
          <?php endforeach; ?>
          <form method="post" action="<?= e(url('serial/records/' . $rec['id'] . '/act')) ?>" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input class="form-control form-control-sm" name="note" required maxlength="200" placeholder="<?= e(t('sr.reason')) ?>"><button class="btn btn-sm btn-outline-danger text-nowrap"><i class="bi bi-x-circle"></i> <?= e(t('sr.act.cancel')) ?></button></form>
          <?php if ($canSettings && in_array($rec['status'], ['used', 'redeemed', 'expired', 'cancelled'], true)): ?>
            <form method="post" action="<?= e(url('serial/records/' . $rec['id'] . '/act')) ?>" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="action" value="reactivate"><input class="form-control form-control-sm" name="note" required maxlength="200" placeholder="<?= e(t('sr.reason')) ?>"><button class="btn btn-sm btn-outline-dark text-nowrap"><i class="bi bi-arrow-counterclockwise"></i> <?= e(t('sr.act.reactivate')) ?></button></form>
          <?php endif; ?>
          <?php if (can('serial.generate')): ?><a class="btn btn-sm btn-outline-secondary ms-auto" href="<?= e(url('serial/records/' . $rec['id'] . '/pdf')) ?>" target="_blank" rel="noopener"><i class="bi bi-filetype-pdf"></i> PDF</a><?php endif; ?>
        </div>
      </div></div>
      <?php if ($logs): ?><div class="card mt-2"><div class="card-header small fw-semibold"><?= e(t('sr.journal')) ?></div><div class="table-responsive"><table class="table table-sm small mb-0">
        <?php foreach ($logs as $l): ?><tr><td class="text-nowrap"><?= e(format_date($l['created_at'], true)) ?></td><td><?= e(t('sr.act.' . $l['action'])) ?></td><td><span class="badge text-bg-<?= $l['result'] === 'ok' ? 'success' : 'warning' ?>"><?= e(t('sr.res.' . $l['result'])) ?></span></td><td><?= e(t('sr.ch.' . $l['channel'])) ?></td><td><?= e($l['user_name'] ?? '') ?></td><td class="text-body-secondary"><?= e($l['message'] ?? '') ?></td></tr><?php endforeach; ?>
      </table></div></div><?php endif; ?>
    <?php else: ?>
      <div class="sr-verdict sr-verdict-idle"><i class="bi bi-qr-code-scan"></i><div><b><?= e(t('sr.ready_scan')) ?></b><div class="small"><?= e(t('sr.ready_scan_help')) ?></div></div></div>
    <?php endif; ?>
    </div>
    <div class="card mt-3"><div class="card-header small fw-semibold"><i class="bi bi-activity"></i> <?= e(t('sr.recent_checks')) ?></div><div class="table-responsive"><table class="table table-sm table-hover small mb-0">
      <?php foreach ($recent as $l): ?><tr><td class="text-nowrap"><?= e(format_date($l['created_at'], true)) ?></td><td><?= $l['serial'] ? '<a href="' . e(url('serial/records/' . $l['record_id'])) . '"><code>' . e($l['serial']) . '</code></a>' : '<code class="text-body-secondary">' . e(mb_strimwidth((string) $l['query'], 0, 24, '…')) . '</code>' ?></td>
        <td><?= e(t('sr.act.' . $l['action'])) ?></td><td><span class="badge text-bg-<?= $l['result'] === 'ok' ? 'success' : ($l['result'] === 'not_found' ? 'secondary' : 'warning') ?>"><?= e(t('sr.res.' . $l['result'])) ?></span></td><td><?= e(t('sr.ch.' . $l['channel'])) ?></td><td><?= e($l['user_name'] ?? '') ?></td></tr><?php endforeach; ?>
      <?php if (!$recent): ?><tr><td class="text-center text-body-secondary py-3"><?= e(t('sr.no_checks')) ?></td></tr><?php endif; ?></table></div></div>
  </div>
</div>
<script>
(() => {
  const boot = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const L = (k) => boot.i18n['sr.js.' + k] ?? k;
  const csrf = <?= json_encode(csrf_token()) ?>;
  const $ = (id) => document.getElementById(id);
  const auto = $('vAuto');
  try { auto.value = localStorage.getItem('srAutoAction') || ''; } catch { /* rien */ }
  auto.addEventListener('change', () => { try { localStorage.setItem('srAutoAction', auto.value); } catch { /* rien */ } });
  const beep = (ok) => { try { const c = new AudioContext(), o = c.createOscillator(); o.frequency.value = ok ? 880 : 220; o.connect(c.destination); o.start(); o.stop(c.currentTime + (ok ? 0.12 : 0.35)); } catch { /* rien */ } };
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  function render(d) {
    const r = d.record || { found: false };
    if (!r.found) { beep(false); $('vResult').innerHTML = '<div class="sr-verdict sr-verdict-danger"><i class="bi bi-x-octagon-fill"></i><div><b>' + esc(d.message || L('not_found')) + '</b></div></div>'; return; }
    const tone = d.result && d.result !== 'ok' ? 'warning' : r.verdict.tone;
    const icon = { success: 'bi-check-circle-fill', warning: 'bi-exclamation-triangle-fill', danger: 'bi-x-octagon-fill' }[tone] || 'bi-question-circle';
    beep(tone === 'success');
    $('vResult').innerHTML = '<div class="sr-verdict sr-verdict-' + tone + '"><i class="bi ' + icon + '"></i><div><b>' + esc(d.message || r.verdict.label) + '</b><div class="fs-4 font-monospace">' + esc(r.serial) + '</div>'
      + '<div class="small">' + esc(r.status_label) + (r.use_count ? ' ×' + r.use_count : '') + ' · ' + esc(r.batch) + ' #' + r.seq + (r.product ? ' · ' + esc(r.product) : '') + (r.expires_on ? ' · ' + L('expires') + ' ' + esc(r.expires_on) : '') + '</div></div></div>'
      + '<a class="btn btn-sm btn-outline-secondary mt-2" href="' + esc(r.url) + '"><i class="bi bi-box-arrow-up-right"></i> ' + L('details') + '</a>';
  }
  async function lookup(code, channel) {
    const fd = new FormData(); fd.set('q', code); fd.set('channel', channel); if (auto.value) fd.set('action', auto.value);
    try { const res = await fetch(boot.lookup, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest' } }); render(await res.json()); }
    catch { $('vResult').innerHTML = '<div class="alert alert-danger">' + L('network') + '</div>'; }
  }
  // Lecteur USB / saisie : recherche AJAX (avec action automatique éventuelle)
  $('vForm').addEventListener('submit', (e) => { const v = $('vQ').value.trim(); if (!v) return; e.preventDefault(); lookup(v, 'staff'); $('vQ').select(); });
  // Caméra : BarcodeDetector (Chrome / Android / Edge) ; sinon saisie manuelle
  let stream = null, timer = null, last = '', lastAt = 0;
  async function stop() { clearInterval(timer); stream?.getTracks().forEach((t) => t.stop()); stream = null; $('vScan').hidden = true; }
  $('vStop').addEventListener('click', stop);
  $('vCam').addEventListener('click', async () => {
    if (!('BarcodeDetector' in window)) { $('vCamMsg').textContent = L('no_detector'); return; }
    try {
      const formats = (await BarcodeDetector.getSupportedFormats()).filter((f) => ['qr_code', 'code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'itf'].includes(f));
      const det = new BarcodeDetector({ formats });
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
      const v = $('vVideo'); v.srcObject = stream; await v.play(); $('vScan').hidden = false; $('vCamMsg').textContent = L('scanning');
      timer = setInterval(async () => {
        try { const codes = await det.detect(v); if (!codes.length) return; const c = codes[0].rawValue;
          if (c === last && Date.now() - lastAt < 3000) return; last = c; lastAt = Date.now(); $('vQ').value = c; lookup(c, 'scan'); } catch { /* image pas prête */ }
      }, 250);
    } catch (err) { $('vCamMsg').textContent = L('camera_denied'); stop(); }
  });
})();
</script>
</div>
