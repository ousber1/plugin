<?php
/** Lot : correspondance des colonnes, validation, génération par tranches, export. @var array $b @var array $records @var string $status @var array $counts @var array $fields @var array $logos */
use App\Services\Qr\QrDesign;
use App\Services\Qr\QrSheet;
$title = $b['number'] . ' — ' . $b['name'];
$sub = t('qr.src.' . $b['source']) . ' · ' . t('qr.type.' . $b['qr_type']) . ' · ' . t('qr.mode.' . $b['mode']);
$icon = 'bi-stack';
$actions = '<a class="btn btn-outline-secondary" href="' . e(url('qr/bulk/' . $b['id'] . '/report')) . '"><i class="bi bi-filetype-csv"></i> ' . e(t('qr.csv_report')) . '</a>';
if ((int) $b['generated_rows'] > 0) {
    $actions .= '<a class="btn btn-outline-primary" href="' . e(url('qr/codes', ['bulk_batch_id' => $b['id']])) . '"><i class="bi bi-grid-3x3-gap"></i> ' . e(t('qr.see_codes')) . '</a>';
}
require __DIR__ . '/_head.php';
$locked = in_array($b['status'], ['generating', 'generated'], true);
$d = $b['design'];
$remaining = (int) ($counts['valid'] ?? 0);
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="qr-kpis">
  <?php foreach (['valid' => ['#198754', 'bi-check2'], 'invalid' => ['#dc3545', 'bi-x-octagon'], 'duplicate' => ['#f59e0b', 'bi-files'], 'generated' => ['#1f3a93', 'bi-qr-code'], 'failed' => ['#6c757d', 'bi-bug']] as $st => [$col, $ic]): ?>
    <a class="qr-kpi" style="--k:<?= $col ?>" href="<?= e(url('qr/bulk/' . $b['id'], ['status' => $st])) ?>"><small><i class="bi <?= $ic ?>"></i> <?= e(t('qr.rec.' . $st)) ?></small><b id="cnt-<?= $st ?>"><?= (int) ($counts[$st] ?? 0) ?></b></a>
  <?php endforeach; ?>
  <div class="qr-kpi" style="--k:#20c997"><small><i class="bi bi-patch-check"></i> <?= e(t('qr.verified')) ?></small><b id="cnt-verified"><?= (int) $b['verified_rows'] ?></b></div>
</div>
<div class="row g-3">
  <div class="col-xl-5">
    <div class="qr-card"><h2><i class="bi bi-arrow-left-right"></i> <?= e(t('qr.mapping')) ?></h2>
      <form method="post" action="<?= e(url('qr/bulk/' . $b['id'] . '/mapping')) ?>" class="row g-2"><?= csrf_field() ?>
        <fieldset class="contents" <?= $locked ? 'disabled' : '' ?> style="display:contents">
        <?php foreach ($fields as $f): if ($f === 'scheme') { continue; } $cur = (string) ($b['mapping'][$f] ?? ''); $const = str_starts_with($cur, '='); ?>
          <div class="col-5 small d-flex align-items-center"><label for="mp-<?= e($f) ?>"><?= e(t('qr.f.' . $f)) ?></label></div>
          <div class="col-7"><select class="form-select form-select-sm" id="mp-<?= e($f) ?>" name="mapping[<?= e($f) ?>]"><option value="">—</option>
            <?php foreach ($b['columns'] as $col): ?><option value="<?= e($col) ?>" <?= $cur === $col ? 'selected' : '' ?>><?= e($col) ?></option><?php endforeach; ?>
            <?php if ($const): ?><option value="<?= e($cur) ?>" selected><?= e(t('qr.constant')) ?> : <?= e(substr($cur, 1)) ?></option><?php endif; ?></select></div>
        <?php endforeach; ?>
        <div class="col-5 small d-flex align-items-center"><label for="mp-name"><?= e(t('qr.label_column')) ?></label></div>
        <div class="col-7"><select class="form-select form-select-sm" id="mp-name" name="name_column"><option value="">—</option><?php foreach ($b['columns'] as $col): ?><option value="<?= e($col) ?>" <?= $b['name_column'] === $col ? 'selected' : '' ?>><?= e($col) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><hr class="my-2"><h3 class="h6"><?= e(t('qr.sec.style')) ?></h3></div>
        <div class="col-6"><label class="form-label small" for="bd-m"><?= e(t('qr.f.module')) ?></label><select class="form-select form-select-sm" id="bd-m" name="design[module]"><?php foreach (QrDesign::MODULES as $m): ?><option value="<?= $m ?>" <?= $d['module'] === $m ? 'selected' : '' ?>><?= e(t('qr.module.' . $m)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small" for="bd-e"><?= e(t('qr.f.eye_outer')) ?></label><select class="form-select form-select-sm" id="bd-e" name="design[eye_outer]"><?php foreach (QrDesign::EYES as $m): ?><option value="<?= $m ?>" <?= $d['eye_outer'] === $m ? 'selected' : '' ?>><?= e(t('qr.eye.' . $m)) ?></option><?php endforeach; ?></select></div>
        <input type="hidden" name="design[eye_inner]" value="<?= e($d['eye_inner']) ?>">
        <div class="col-4"><label class="form-label small" for="bd-fg"><?= e(t('qr.f.fg')) ?></label><input type="color" class="form-control form-control-color w-100" id="bd-fg" name="design[fg]" value="<?= e($d['fg']) ?>"></div>
        <div class="col-4"><label class="form-label small" for="bd-bg"><?= e(t('qr.f.bg')) ?></label><input type="color" class="form-control form-control-color w-100" id="bd-bg" name="design[bg]" value="<?= e($d['bg']) ?>"></div>
        <div class="col-4"><label class="form-label small" for="bd-ecc"><?= e(t('qr.f.ecc')) ?></label><select class="form-select form-select-sm" id="bd-ecc" name="design[ecc]"><?php foreach (QrDesign::ECC as $l): ?><option value="<?= $l ?>" <?= $d['ecc'] === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small" for="bd-s"><?= e(t('qr.f.size_mm')) ?></label><input class="form-control form-control-sm" type="number" id="bd-s" name="design[size_mm]" min="5" max="1000" step="0.5" value="<?= e((string) $d['size_mm']) ?>"></div>
        <div class="col-6"><label class="form-label small" for="bd-cap"><?= e(t('qr.f.caption')) ?></label><input class="form-control form-control-sm" id="bd-cap" name="design[caption]" maxlength="40" value="<?= e($d['caption']) ?>" dir="auto"></div>
        <div class="col-12"><label class="form-label small" for="bd-logo"><?= e(t('qr.f.logo')) ?></label><select class="form-select form-select-sm" id="bd-logo" name="logo_asset_id"><option value="0"><?= e(t('qr.no_logo')) ?></option><?php foreach ($logos as $l): ?><option value="<?= (int) $l['id'] ?>" <?= (int) $d['logo']['asset_id'] === (int) $l['id'] ? 'selected' : '' ?>><?= e($l['original_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><button class="btn btn-outline-primary w-100"><i class="bi bi-check2-all"></i> <?= e(t('qr.validate_rows')) ?></button></div>
        </fieldset>
        <?php if ($locked): ?><p class="small text-body-secondary mb-0"><?= e(t('qr.err.batch_locked')) ?></p><?php endif; ?>
      </form></div>
  </div>
  <div class="col-xl-7">
    <div class="qr-card"><h2><i class="bi bi-lightning-charge"></i> <?= e(t('qr.generation')) ?></h2>
      <p class="small text-body-secondary"><?= e(t('qr.generation_help')) ?></p>
      <div class="progress mb-2" style="height:14px" role="progressbar" aria-label="<?= e(t('qr.generation')) ?>"><div class="progress-bar progress-bar-striped" id="genBar" style="width:<?= (int) $b['total_rows'] ? round((int) $b['generated_rows'] / max(1, (int) $b['generated_rows'] + $remaining) * 100) : 0 ?>%"></div></div>
      <p class="small mb-2" id="genMsg"><?= e(t('qr.remaining', ['n' => $remaining])) ?></p>
      <button class="btn btn-primary" id="genBtn" type="button" data-url="<?= e(url('qr/bulk/' . $b['id'] . '/generate')) ?>" <?= $remaining ? '' : 'disabled' ?>><i class="bi bi-play-fill"></i> <?= e(t('qr.generate_verify', ['n' => $remaining])) ?></button>
      <button class="btn btn-outline-secondary" id="genStop" type="button" hidden><i class="bi bi-pause-fill"></i> <?= e(t('qr.pause')) ?></button>
    </div>
    <?php if ((int) $b['generated_rows'] > 0 && can('qr.export')): ?>
    <div class="qr-card"><h2><i class="bi bi-file-zip"></i> <?= e(t('qr.export_zip')) ?></h2>
      <form method="post" action="<?= e(url('qr/bulk/' . $b['id'] . '/zip')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-12 d-flex flex-wrap gap-3">
          <div class="form-check"><input class="form-check-input" type="checkbox" id="zs" name="formats[]" value="svg" checked><label class="form-check-label small" for="zs">SVG</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" id="zp" name="formats[]" value="png" checked><label class="form-check-label small" for="zp">PNG</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" id="zh" name="sheet" value="1"><label class="form-check-label small" for="zh"><?= e(t('qr.include_sheet')) ?></label></div>
        </div>
        <div class="col-md-4"><label class="form-label small" for="zd">PNG dpi</label><select class="form-select form-select-sm" id="zd" name="dpi"><?php foreach ([150, 300, 600] as $dp): ?><option value="<?= $dp ?>" <?= $dp === 300 ? 'selected' : '' ?>><?= $dp ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label small" for="zpp"><?= e(t('qr.paper')) ?></label><select class="form-select form-select-sm" id="zpp" name="paper"><?php foreach (array_keys(QrSheet::PAPERS) as $p): ?><option><?= e($p) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label small" for="zpr"><?= e(t('qr.preset')) ?></label><select class="form-select form-select-sm" id="zpr" name="preset"><?php foreach (array_keys(QrSheet::PRESETS) as $k): ?><option value="<?= e($k) ?>"><?= e(t('qr.preset.' . $k)) ?></option><?php endforeach; ?></select></div>
        <input type="hidden" name="marks" value="1">
        <div class="col-12"><button class="btn btn-success"><i class="bi bi-download"></i> <?= e(t('qr.download_zip')) ?></button></div>
      </form></div>
    <?php endif; ?>
    <div class="qr-card p-0"><h2 class="p-3 pb-0"><i class="bi bi-table"></i> <?= e(t('qr.rows')) ?><?= $status ? ' — ' . e(t('qr.rec.' . $status)) : '' ?> <?php if ($status): ?><a class="ms-auto small" href="<?= e(url('qr/bulk/' . $b['id'])) ?>"><?= e(t('qr.all')) ?></a><?php endif; ?></h2>
      <div class="table-responsive" style="max-height:520px"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>#</th><th><?= e(t('qr.col.name')) ?></th><th><?= e(t('qr.col.status')) ?></th><th><?= e(t('qr.encoded')) ?></th></tr></thead>
        <tbody><?php foreach ($records as $r): $errs = json_decode((string) $r['errors_json'], true) ?: []; ?>
          <tr><td><?= (int) $r['row_no'] ?></td><td><?= e($r['label'] ?? '') ?></td>
            <td><span class="badge <?= ['valid' => 'text-bg-success', 'invalid' => 'text-bg-danger', 'duplicate' => 'text-bg-warning', 'generated' => 'text-bg-primary', 'failed' => 'text-bg-secondary'][$r['status']] ?? 'text-bg-light' ?>"><?= e(t('qr.rec.' . $r['status'])) ?></span>
              <?php if ($r['qr_id']): ?><a class="small ms-1" href="<?= e(url('qr/codes/' . $r['qr_id'])) ?>"><?= e($r['qr_number']) ?></a><?= $r['verify_status'] === 'passed' ? ' <i class="bi bi-patch-check-fill text-success" title="' . e(t('qr.verified')) . '"></i>' : '' ?><?php endif; ?>
              <?php if ($errs): $msgs = [];
                if (isset($errs['_'])) {
                    $msgs[] = t('qr.err.' . $errs['_'], ['row' => (string) ($errs['row'] ?? ''), 'number' => (string) ($errs['number'] ?? '')]) . (isset($errs['message']) ? ' — ' . $errs['message'] : '');
                } else {
                    foreach ($errs as $k => $c) { $msgs[] = t('qr.f.' . $k) . ' : ' . t('qr.err.' . $c); }
                } ?><div class="small text-danger"><?= e(implode(' · ', $msgs)) ?></div><?php endif; ?></td>
            <td class="qr-mono small text-truncate" style="max-width:280px" dir="ltr"><?= e(mb_strimwidth((string) $r['payload'], 0, 90, '…')) ?></td></tr>
        <?php endforeach; ?></tbody></table></div></div>
  </div>
</div>
</div>
<script>
(function () {
  const btn = document.getElementById('genBtn');
  const stop = document.getElementById('genStop');
  if (!btn) return;
  const csrf = <?= json_encode(csrf_token()) ?>;
  const T = <?= json_encode(['remaining' => t('qr.remaining', ['n' => '%n']), 'done' => t('qr.bulk_done'), 'error' => t('qr.err.generic')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  let running = false;
  async function step() {
    if (!running) return;
    const fd = new FormData(); fd.append('_csrf', csrf); fd.append('limit', '20');
    try {
      const res = await fetch(btn.dataset.url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf }, credentials: 'same-origin' });
      const r = await res.json();
      if (!r.success) throw new Error(r.message || T.error);
      document.getElementById('cnt-generated').textContent = r.generated;
      document.getElementById('cnt-verified').textContent = r.verified;
      document.getElementById('cnt-valid').textContent = r.remaining;
      const tot = r.generated + r.remaining;
      document.getElementById('genBar').style.width = (tot ? Math.round(r.generated / tot * 100) : 100) + '%';
      document.getElementById('genMsg').textContent = r.remaining ? T.remaining.replace('%n', r.remaining) : T.done;
      if (r.remaining && r.done > 0) { setTimeout(step, 50); } else { running = false; stop.hidden = true; setTimeout(() => location.reload(), 600); }
    } catch (e) { running = false; stop.hidden = true; btn.disabled = false; document.getElementById('genMsg').textContent = e.message; }
  }
  btn.addEventListener('click', () => { running = true; btn.disabled = true; stop.hidden = false; step(); });
  stop.addEventListener('click', () => { running = false; stop.hidden = true; btn.disabled = false; });
})();
</script>
