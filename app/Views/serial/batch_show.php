<?php
/**
 * Détail d'un lot : progression en direct, actions (pause / reprise / annulation / régénération / approbation), fichiers, validation, numéros.
 * @var array $b @var array $snap @var array $statusCounts @var array $records @var string $q @var string $firstSerial @var string $lastSerial @var bool $random
 * @var array $papers @var array $history @var array $boot
 */
use App\Controllers\SerialController;
use App\Core\Lang;
use App\Core\View;

$qs = static fn(string $u, array $p): string => $u . (str_contains($u, '?') ? '&' : '?') . http_build_query($p);
$active = in_array($b['status'], ['queued', 'running'], true);
$files = $b['files'];
$val = $b['validation'];
$fileUrl = static fn(string $f, bool $force = false) => $qs(url('serial/batches/' . $b['id'] . '/file'), $force ? ['f' => $f, 'force' => 1] : ['f' => $f]);
$canGen = can('serial.generate');
$tpl = $b['tpl'];
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-box-seam', 'title' => $b['number'] . ($b['name'] ? ' — ' . $b['name'] : ''), 'sub' => ($b['template_name'] ?? '') . ' · ' . $b['series_name'] . ($b['customer_name'] ? ' · ' . $b['customer_name'] : ''),
    'back' => 'serial/batches/' . $b['id'], 'active' => 'history']); ?>

<div class="row g-3 mb-3">
  <div class="col-lg-8"><div class="card h-100"><div class="card-body">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <span class="badge fs-6 text-bg-<?= e(SerialController::BATCH_BADGE[$b['status']] ?? 'secondary') ?>" id="bsStatus"><?= e(t('sr.bs.' . $b['status'])) ?></span>
      <span class="text-body-secondary small" id="bsPhase"><?= e(t('sr.phase.' . $b['phase'])) ?></span>
      <?php if ($b['validated']): ?><span class="badge text-bg-success"><i class="bi bi-patch-check"></i> <?= e(t('sr.validated')) ?></span><?php endif; ?>
      <?php if ((int) $b['regenerations']): ?><span class="badge text-bg-light border"><?= e(t('sr.regenerations')) ?> : <?= (int) $b['regenerations'] ?></span><?php endif; ?>
      <span class="ms-auto d-flex flex-wrap gap-1">
      <?php if ($canGen): ?>
        <?php if ($active): ?><form method="post" action="<?= e(url('serial/batches/' . $b['id'] . '/pause')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-warning"><i class="bi bi-pause-fill"></i> <?= e(t('sr.pause')) ?></button></form><?php endif; ?>
        <?php if (in_array($b['status'], ['paused', 'failed'], true)): ?><form method="post" action="<?= e(url('serial/batches/' . $b['id'] . '/resume')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary"><i class="bi bi-play-fill"></i> <?= e(t('sr.resume')) ?></button></form><?php endif; ?>
        <?php if ($b['status'] === 'completed' && $b['validated']): ?><form method="post" action="<?= e(url('serial/batches/' . $b['id'] . '/approve')) ?>" onsubmit="return confirm(<?= e(json_encode(t('sr.approve_confirm'))) ?>)"><?= csrf_field() ?><button class="btn btn-sm btn-success"><i class="bi bi-check2-circle"></i> <?= e(t('sr.approve')) ?></button></form><?php endif; ?>
        <?php if (in_array($b['status'], ['completed', 'failed', 'paused'], true)): ?><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#regenModal"><i class="bi bi-arrow-repeat"></i> <?= e(t('sr.regenerate')) ?></button><?php endif; ?>
        <?php if ($b['status'] !== 'cancelled'): ?><button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelModal"><i class="bi bi-x-circle"></i> <?= e(t('sr.cancel_batch')) ?></button><?php endif; ?>
      <?php endif; ?></span>
    </div>
    <div class="progress mb-2" style="height:14px" role="progressbar" aria-label="<?= e(t('sr.progress')) ?>"><div class="progress-bar<?= $active ? ' progress-bar-striped progress-bar-animated' : '' ?>" id="bsBar" style="width:<?= (int) $snap['progress'] ?>%"><?= (int) $snap['progress'] ?> %</div></div>
    <div class="small text-body-secondary" id="bsDetail"><?= number_format((int) $snap['records_done'], 0, ',', ' ') ?> / <?= number_format((int) $snap['quantity'], 0, ',', ' ') ?> <?= e(t('sr.records')) ?><?= $snap['parts_total'] ? ' · ' . (int) $snap['parts_done'] . ' / ' . (int) $snap['parts_total'] . ' ' . e(t('sr.parts')) : '' ?></div>
    <?php if ($b['last_error']): ?><div class="alert alert-danger small mt-2 mb-0" id="bsError"><?= e($b['last_error']) ?></div><?php endif; ?>
    <div class="row g-2 mt-2 text-center">
      <div class="col-6 col-md-3"><div class="sr-stat"><b><?= number_format((int) $b['quantity'], 0, ',', ' ') ?></b><span><?= e(t('sr.copies')) ?></span></div></div>
      <div class="col-6 col-md-3"><div class="sr-stat"><b id="kSheets"><?= (int) $b['sheets'] ?: '—' ?></b><span><?= e(t('sr.sheets')) ?></span></div></div>
      <div class="col-6 col-md-3"><div class="sr-stat"><b id="kPages"><?= (int) $b['pages'] ?: '—' ?></b><span><?= e(t('sr.pages')) ?></span></div></div>
      <div class="col-6 col-md-3"><div class="sr-stat"><b><?= e(+$tpl['w'] . '×' . +$tpl['h']) ?></b><span>mm</span></div></div>
    </div>
  </div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-body small vstack gap-1">
    <div class="d-flex justify-content-between"><span class="text-body-secondary"><?= e(t('sr.range')) ?></span><span><?= $random ? e(t('sr.random_codes')) : '<code>' . e($firstSerial) . '</code> → <code>' . e($lastSerial) . '</code>' ?></span></div>
    <div class="d-flex justify-content-between"><span class="text-body-secondary"><?= e(t('sr.allocation')) ?></span><span><?= e(t('sr.al.' . ($b['allocation_status'] ?? 'reserved'))) ?><?= (int) $b['void_count'] ? ' · ' . e(t('sr.voided')) . ' ' . (int) $b['void_count'] : '' ?></span></div>
    <div class="d-flex justify-content-between"><span class="text-body-secondary"><?= e(t('sr.policy')) ?></span><span><?= e(t('sr.pol.' . ($tpl['settings']['policy'] ?? 'single_use'))) ?></span></div>
    <div class="d-flex justify-content-between"><span class="text-body-secondary"><?= e(t('sr.export_mode')) ?></span><span><?= e(t('sr.exp.' . ($b['options']['export'] ?? 'sheets'))) ?></span></div>
    <div class="d-flex justify-content-between"><span class="text-body-secondary"><?= e(t('sr.created')) ?></span><span><?= e(date('d/m/Y H:i', strtotime((string) $b['created_at']))) ?> · <?= e($b['created_by_name'] ?? '') ?></span></div>
    <hr class="my-1"><div class="fw-semibold"><?= e(t('sr.record_statuses')) ?></div>
    <div class="d-flex flex-wrap gap-1"><?php foreach (SerialController::STATUS_BADGE as $k => $c): if (empty($statusCounts[$k])) { continue; } ?>
      <span class="badge text-bg-<?= e($c) ?>"><?= e(t('sr.st.' . $k)) ?> · <?= number_format($statusCounts[$k], 0, ',', ' ') ?></span><?php endforeach; ?></div>
  </div></div></div>
</div>

<?php if ($b['status'] === 'completed'): ?>
<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header fw-semibold"><i class="bi bi-clipboard-check"></i> <?= e(t('sr.validation')) ?>
    <?= $val && $val['ok'] ? '<span class="badge text-bg-success float-end">OK</span>' : '<span class="badge text-bg-danger float-end">' . e(t('sr.blocked')) . '</span>' ?></div>
    <div class="card-body small">
      <?php foreach ($val['checks'] ?? [] as $k => $ok): ?><div><i class="bi <?= $ok ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?>"></i> <?= e(t('sr.chk.' . $k)) ?></div><?php endforeach; ?>
      <?php foreach ($val['errors'] ?? [] as $m): ?><div class="text-danger"><i class="bi bi-x-octagon"></i> <?= e($m) ?></div><?php endforeach; ?>
      <?php foreach ($val['warnings'] ?? [] as $m): ?><div class="text-warning-emphasis"><i class="bi bi-exclamation-triangle"></i> <?= e($m) ?></div><?php endforeach; ?>
    </div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header fw-semibold"><i class="bi bi-file-earmark-pdf"></i> <?= e(t('sr.files')) ?></div>
    <div class="list-group list-group-flush small">
    <?php if ($canGen): ?>
      <?php foreach ($files['parts'] ?? [] as $p): ?><a class="list-group-item list-group-item-action d-flex justify-content-between" href="<?= e($fileUrl($p['name'], !$b['validated'])) ?>" target="_blank" rel="noopener">
        <span><i class="bi bi-filetype-pdf text-danger"></i> <?= e($p['name']) ?></span><span class="text-body-secondary"><?= e(t('sr.sheets')) ?> <?= (int) $p['sheets'][0] ?>–<?= (int) $p['sheets'][1] ?> · <?= (int) $p['pages'] ?> p · <?= e(number_format($p['size'] / 1048576, 1, ',', ' ')) ?> Mo</span></a><?php endforeach; ?>
      <?php if (!empty($files['individual'])): ?><a class="list-group-item list-group-item-action" href="<?= e($fileUrl($files['individual'], !$b['validated'])) ?>"><i class="bi bi-file-zip"></i> <?= e($files['individual']) ?></a><?php endif; ?>
      <?php if (!empty($files['cutlines'])): ?><a class="list-group-item list-group-item-action" href="<?= e($fileUrl($files['cutlines'], !$b['validated'])) ?>" target="_blank" rel="noopener"><i class="bi bi-scissors"></i> <?= e($files['cutlines']) ?> <span class="text-body-secondary">— <?= e(t('sr.cutline_pdf')) ?></span></a><?php endif; ?>
      <?php if (!empty($files['svg'])): ?><a class="list-group-item list-group-item-action" href="<?= e($fileUrl($files['svg'], !$b['validated'])) ?>"><i class="bi bi-bezier2"></i> <?= e($files['svg']) ?> <span class="text-body-secondary">— <?= e(t('sr.cutline_svg')) ?></span></a><?php endif; ?>
      <a class="list-group-item list-group-item-action" href="<?= e(url('serial/batches/' . $b['id'] . '/csv')) ?>"><i class="bi bi-filetype-csv"></i> <?= e(t('sr.records_csv')) ?></a>
      <?php if (!$b['validated']): ?><div class="list-group-item text-danger"><i class="bi bi-shield-exclamation"></i> <?= e(t('sr.not_validated_note')) ?></div><?php endif; ?>
    <?php else: ?><div class="list-group-item text-body-secondary"><?= e(t('sr.no_permission_files')) ?></div><?php endif; ?>
    </div></div></div>
</div>
<?php endif; ?>

<div class="card mb-3"><div class="card-header d-flex flex-wrap gap-2 align-items-center"><span class="fw-semibold me-auto"><i class="bi bi-list-ol"></i> <?= e(t('sr.records')) ?></span>
  <form method="get" action="<?= e(url('serial/batches/' . $b['id'])) ?>" class="d-flex gap-1"><?php if (!pretty_urls_active()): ?><input type="hidden" name="route" value="serial/batches/<?= (int) $b['id'] ?>"><?php endif; ?>
    <input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('sr.search_record')) ?>"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button></form></div>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 small">
    <thead><tr><th>#</th><th><?= e(t('sr.serial')) ?></th><th><?= e(t('sr.data')) ?></th><th><?= e(t('sr.sheet_slot')) ?></th><th><?= e(t('sr.status')) ?></th><th class="text-end"></th></tr></thead>
    <tbody><?php foreach ($records as $r): $d = json_decode((string) $r['data'], true) ?: []; ?>
      <tr><td><?= (int) $r['seq'] ?></td><td><code><?= e($r['serial']) ?></code></td>
        <td class="text-truncate" style="max-width:18rem"><?= e(implode(' · ', array_slice(array_map('strval', array_filter($d, static fn($v) => is_scalar($v) && (string) $v !== '')), 0, 4))) ?></td>
        <td><?= $r['sheet_no'] ? (int) $r['sheet_no'] . ' / ' . (int) $r['slot_no'] : '—' ?></td>
        <td><span class="badge text-bg-<?= e(SerialController::STATUS_BADGE[$r['status']] ?? 'secondary') ?>"><?= e(t('sr.st.' . $r['status'])) ?></span><?= (int) $r['use_count'] ? ' <small>×' . (int) $r['use_count'] . '</small>' : '' ?></td>
        <td class="text-end text-nowrap"><?php if (can('serial.verify')): ?><a class="btn btn-sm btn-link p-0 me-2" href="<?= e(url('serial/records/' . $r['id'])) ?>" title="<?= e(t('sr.menu.verify')) ?>"><i class="bi bi-qr-code-scan"></i></a><?php endif; ?>
          <?php if ($canGen && $b['status'] !== 'queued'): ?><a class="btn btn-sm btn-link p-0" href="<?= e(url('serial/records/' . $r['id'] . '/pdf')) ?>" target="_blank" rel="noopener" title="PDF"><i class="bi bi-filetype-pdf"></i></a><?php endif; ?></td></tr>
    <?php endforeach; ?><?php if (!$records): ?><tr><td colspan="6" class="text-center text-body-secondary py-3"><?= e($active ? t('sr.records_coming') : t('sr.no_records')) ?></td></tr><?php endif; ?></tbody></table></div>
  <?php if (count($records) === 50): ?><div class="card-footer small text-body-secondary"><?= e(t('sr.first_50')) ?></div><?php endif; ?></div>

<?php if ($history): ?><div class="card"><div class="card-header fw-semibold"><i class="bi bi-printer"></i> <?= e(t('sr.print_history')) ?></div><div class="table-responsive"><table class="table table-sm mb-0 small">
  <?php foreach ($history as $h): ?><tr><td><?= e(date('d/m/Y H:i', strtotime((string) $h['created_at']))) ?></td><td><?= e(t('sr.ph.' . $h['action'])) ?></td><td><?= e($h['file_name'] ?? '') ?> <?= $h['note'] ? '<span class="text-body-secondary">' . e($h['note']) . '</span>' : '' ?></td><td><?= e($h['user_name'] ?? '') ?></td></tr><?php endforeach; ?>
</table></div></div><?php endif; ?>

<?php if ($canGen): ?>
<div class="modal fade" id="cancelModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" action="<?= e(url('serial/batches/' . $b['id'] . '/cancel')) ?>"><?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title"><?= e(t('sr.cancel_batch')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
  <div class="modal-body"><p class="small"><?= e(t('sr.cancel_note')) ?></p><label class="form-label"><?= e(t('sr.reason')) ?></label><input class="form-control" name="reason" required maxlength="200"></div>
  <div class="modal-footer"><button class="btn btn-danger"><?= e(t('sr.cancel_batch')) ?></button></div></form></div></div>
<div class="modal fade" id="regenModal" tabindex="-1"><div class="modal-dialog modal-lg"><form class="modal-content" method="post" action="<?= e(url('serial/batches/' . $b['id'] . '/regenerate')) ?>"><?= csrf_field() ?>
  <input type="hidden" name="template_id" value="<?= (int) $b['template_id'] ?>">
  <div class="modal-header"><h5 class="modal-title"><?= e(t('sr.regenerate')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
  <div class="modal-body"><div class="alert alert-info small"><i class="bi bi-shield-lock"></i> <?= e(t('sr.regen_note')) ?></div>
    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="change_layout" value="1" id="chgL" onchange="document.getElementById('regenFields').hidden=!this.checked"><label class="form-check-label" for="chgL"><?= e(t('sr.change_layout')) ?></label></div>
    <div id="regenFields" hidden><?php View::partial('sr_impose_fields', ['papers' => $papers, 'tpl' => $tpl, 'withExport' => true]); ?></div></div>
  <div class="modal-footer"><button class="btn btn-primary"><i class="bi bi-arrow-repeat"></i> <?= e(t('sr.regenerate')) ?></button></div></form></div></div>
<?php endif; ?>

<?php if ($active || $b['status'] === 'queued'): ?>
<script>
(() => {
  const boot = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const L = (k) => boot.i18n['sr.js.' + k] ?? k;
  const csrf = <?= json_encode(csrf_token()) ?>;
  const bar = document.getElementById('bsBar'), det = document.getElementById('bsDetail'), ph = document.getElementById('bsPhase');
  let fails = 0;
  async function step() {
    try {
      const r = await fetch(boot.tick, { method: 'POST', headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest' } });
      const d = await r.json(); fails = 0;
      bar.style.width = d.progress + '%'; bar.textContent = d.progress + ' %';
      det.textContent = Number(d.records_done).toLocaleString('fr-FR') + ' / ' + Number(d.quantity).toLocaleString('fr-FR') + ' ' + L('records') + (d.parts_total ? ' · ' + d.parts_done + ' / ' + d.parts_total + ' ' + L('parts') : '');
      ph.textContent = L('phase_' + d.phase);
      if (d.sheets) document.getElementById('kSheets').textContent = d.sheets;
      if (d.pages) document.getElementById('kPages').textContent = d.pages;
      if (['queued', 'running'].includes(d.status)) { setTimeout(step, 400); } else { location.reload(); }
    } catch { if (++fails < 10) setTimeout(step, 3000); }
  }
  step();
})();
</script>
<?php endif; ?>
</div>
