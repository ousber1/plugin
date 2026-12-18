<?php
/**
 * Générateur de lots : modèle + série + données + imposition + aperçu → lot de production.
 * @var array $templates @var ?array $tpl @var array $issues @var array $series @var int $defaultSeries @var array $imports @var int $importId @var array $papers @var array $boot
 */
use App\Core\Lang;
use App\Core\View;

$errors = array_filter($issues, static fn($i) => $i['level'] === 'error');
$importId = $importId ?: 0;
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-lightning-charge', 'title' => t('sr.menu.batch'), 'sub' => t('sr.batch_sub'), 'back' => 'serial/batch', 'active' => 'batch']); ?>
<?php if (!$tpl): ?><div class="alert alert-light border"><?= e(t('sr.no_template')) ?></div><?php elseif (!$series): ?>
  <div class="alert alert-warning"><?= e(t('sr.need_series')) ?> <a href="<?= e(url('serial/series')) ?>"><?= e(t('sr.menu.numbering')) ?></a></div>
<?php else: ?>
<ol class="sr-steps"><li class="current"><?= e(t('sr.step.template')) ?></li><li><?= e(t('sr.step.numbers')) ?></li><li><?= e(t('sr.step.data')) ?></li><li><?= e(t('sr.step.imposition')) ?></li><li><?= e(t('sr.step.check')) ?></li></ol>
<form id="batchForm" method="post" action="<?= e(url('serial/batch')) ?>" class="row g-3"><?= csrf_field() ?>
  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-header fw-semibold"><span class="badge rounded-pill text-bg-primary me-1">1</span> <?= e(t('sr.step.template')) ?></div>
      <div class="card-body vstack gap-2">
        <select class="form-select" name="template_id" id="bTpl" onchange="location.href=<?= e(json_encode(url('serial/batch'))) ?>+(<?= e(json_encode(url('serial/batch'))) ?>.includes('?')?'&':'?')+'template='+this.value">
          <?php foreach ($templates as $t): ?><option value="<?= (int) $t['id'] ?>"<?= (int) $t['id'] === (int) $tpl['id'] ? ' selected' : '' ?>><?= e($t['name']) ?> — <?= e(+$t['width_mm'] . '×' . +$t['height_mm']) ?></option><?php endforeach; ?></select>
        <div class="d-flex flex-wrap gap-1"><span class="sr-chip"><?= e(+$tpl['w'] . ' × ' . +$tpl['h']) ?> mm</span><?php if ($tpl['settings']['double']): ?><span class="sr-chip"><i class="bi bi-layers"></i> <?= e(t('sr.duplex')) ?></span><?php endif; ?>
          <?php if ($tpl['settings']['stub']['enabled']): ?><span class="sr-chip"><i class="bi bi-scissors"></i> <?= e(t('sr.stub')) ?></span><?php endif; ?><span class="sr-chip"><?= e(t('sr.pol.' . $tpl['settings']['policy'])) ?></span>
          <?php if (can('serial.design')): ?><a class="sr-chip text-decoration-none" href="<?= e(url('serial/templates/' . $tpl['id'])) ?>"><i class="bi bi-vector-pen"></i> <?= e(t('sr.edit')) ?></a><?php endif; ?></div>
        <?php foreach (array_slice($errors, 0, 4) as $i): ?><div class="alert alert-danger small py-1 px-2 mb-0"><i class="bi bi-x-octagon"></i> <?= e($i['message']) ?></div><?php endforeach; ?>
        <div><label class="form-label small mb-0"><?= e(t('sr.batch_name')) ?></label><input class="form-control form-control-sm" name="name" maxlength="150" placeholder="<?= e($tpl['name']) ?>"></div>
        <div class="position-relative"><label class="form-label small mb-0"><?= e(t('sr.customer_optional')) ?></label><input type="hidden" name="customer_id" id="bCust">
          <input class="form-control form-control-sm" id="bCustQ" autocomplete="off" placeholder="<?= e(t('sr.search_customer')) ?>"><div class="list-group position-absolute w-100 shadow-sm" style="z-index:5" id="bCustList"></div></div>
      </div></div>

    <div class="card mb-3"><div class="card-header fw-semibold"><span class="badge rounded-pill text-bg-primary me-1">2</span> <?= e(t('sr.step.numbers')) ?></div>
      <div class="card-body vstack gap-2">
        <select class="form-select" name="series_id" id="bSeries">
          <?php foreach ($series as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $defaultSeries === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
        <div class="row g-2"><div class="col-6"><label class="form-label small mb-0"><?= e(t('sr.start_optional')) ?></label><input class="form-control form-control-sm" type="number" min="0" name="start" id="bStart" placeholder="<?= e(t('sr.auto')) ?>"></div>
          <div class="col-6" data-src="none"><label class="form-label small mb-0"><?= e(t('sr.quantity')) ?></label><input class="form-control form-control-sm" type="number" min="1" name="quantity" id="bQty" value="1000"></div></div>
        <div class="sr-numbers" id="bNumbers"></div><div class="small" id="bNumInfo"></div>
      </div></div>

    <div class="card"><div class="card-header fw-semibold"><span class="badge rounded-pill text-bg-primary me-1">3</span> <?= e(t('sr.step.data')) ?></div>
      <div class="card-body vstack gap-2">
        <div class="btn-group btn-group-sm w-100"><input type="radio" class="btn-check" name="source" value="none" id="sN"<?= $importId ? '' : ' checked' ?>><label class="btn btn-outline-secondary" for="sN"><?= e(t('sr.src.none')) ?></label>
          <input type="radio" class="btn-check" name="source" value="import" id="sI"<?= $importId ? ' checked' : '' ?>><label class="btn btn-outline-secondary" for="sI"><?= e(t('sr.src.import')) ?></label></div>
        <div data-src="import"><select class="form-select form-select-sm" name="import_id" id="bImport"><option value="">—</option>
          <?php foreach ($imports as $i): ?><option value="<?= (int) $i['id'] ?>" data-rows="<?= (int) $i['row_count'] ?>"<?= $importId === (int) $i['id'] ? ' selected' : '' ?>><?= e($i['name']) ?> (<?= number_format((int) $i['row_count'], 0, ',', ' ') ?>)</option><?php endforeach; ?></select>
          <div class="small mt-1 d-flex gap-2"><a href="<?= e(url('serial/data')) ?>"><i class="bi bi-plus"></i> <?= e(t('sr.new_data')) ?></a><a href="#" id="bMapLink"><i class="bi bi-arrow-left-right"></i> <?= e(t('sr.mapping')) ?></a></div></div>
        <div class="small text-body-secondary" data-src="none"><?= e($tpl['fields'] ? t('sr.defaults_used') : t('sr.no_fields_needed')) ?></div>
      </div></div>
  </div>

  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-header d-flex flex-wrap gap-2 align-items-center"><span class="fw-semibold me-auto"><span class="badge rounded-pill text-bg-primary me-1">4</span> <?= e(t('sr.step.imposition')) ?></span>
      <span class="badge text-bg-warning" id="manualBadge" hidden><i class="bi bi-hand-index"></i> <?= e(t('sr.manual_layout')) ?></span>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="impReset"><i class="bi bi-magic"></i> <?= e(t('sr.auto_layout')) ?></button>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="impProof"><i class="bi bi-filetype-pdf"></i> <?= e(t('sr.sheet_proof')) ?></button></div>
      <div class="card-body"><div class="row g-3">
        <div class="col-md-5"><?php View::partial('sr_impose_fields', ['papers' => $papers, 'tpl' => $tpl, 'withExport' => true]); ?></div>
        <div class="col-md-7"><div class="sr-sheet-wrap" id="impSheet"></div><div class="mt-2" id="impInfo"></div></div>
      </div></div></div>

    <div class="card"><div class="card-header d-flex flex-wrap gap-2 align-items-center"><span class="fw-semibold me-auto"><span class="badge rounded-pill text-bg-primary me-1">5</span> <?= e(t('sr.step.check')) ?></span>
      <button type="button" class="btn btn-sm btn-outline-primary" id="bPreview"><i class="bi bi-eye"></i> <?= e(t('sr.preview_copies')) ?></button></div>
      <div class="card-body">
        <div class="row g-3"><div class="col-md-5"><ul class="list-unstyled small vstack gap-1 mb-3" id="bSummary"></ul>
          <div class="alert alert-info small py-2"><i class="bi bi-shield-lock"></i> <?= e(t('sr.reserve_note')) ?></div>
          <button class="btn btn-primary btn-lg w-100" id="bGo"<?= $errors ? ' disabled' : '' ?>><i class="bi bi-lightning-charge"></i> <?= e(t('sr.launch')) ?></button></div>
          <div class="col-md-7"><iframe id="bFrame" title="PDF" class="w-100 border rounded" style="height:24rem;background:#525659" hidden></iframe>
            <div class="sr-chipset mt-1" id="bLabels"></div></div></div>
      </div></div>
  </div>
  <input type="hidden" name="manual_slots" id="bManual">
</form>
<script src="<?= e(asset('js/serial-imposition.js')) ?>"></script>
<script>
(() => {
  const boot = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const L = (k) => boot.i18n['sr.js.' + k] ?? k;
  const f = document.getElementById('batchForm'), csrf = f._csrf.value;
  const $ = (id) => document.getElementById(id);
  const fmt = (n) => Number(n).toLocaleString('fr-FR');
  // Reprise des réglages faits sur la page Imposition
  if (new URLSearchParams(location.search).get('impose') === '1') {
    try { const q = new URLSearchParams(sessionStorage.getItem('srImpose') || ''); for (const [k, v] of q) { const el = f.elements[k]; if (!el || k === 'template_id' || k === 'quantity') continue;
      if (el instanceof RadioNodeList) { [...el].forEach((r) => { r.checked = r.value === v; }); } else if (el.type === 'checkbox') el.checked = v === '1'; else el.value = v; } } catch { /* rien */ }
  }
  const qty = () => (f.source.value === 'import' ? +($('bImport').selectedOptions[0]?.dataset.rows || 0) : +($('bQty').value || 0));
  const ed = SrImpose({ form: f, host: $('impSheet'), info: $('impInfo'), urls: boot.urls, i18n: boot.i18n, editable: true, resetBtn: $('impReset'), proofBtn: $('impProof'), manualBadge: $('manualBadge'),
    onLayout: (d) => { layout = d; summary(); } });
  let layout = null, nums = null;
  const srcToggle = () => { const s = f.source.value; f.querySelectorAll('[data-src]').forEach((n) => { n.hidden = n.dataset.src !== s; }); };
  async function numbers() {
    const q = new URLSearchParams({ id: $('bSeries').value, quantity: qty(), start: $('bStart').value });
    try { const d = await (await fetch(boot.urls.seriesPreview + (boot.urls.seriesPreview.includes('?') ? '&' : '?') + q, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
      if (!d.success) { $('bNumInfo').className = 'small text-danger'; $('bNumInfo').textContent = d.message; nums = null; summary(); return; }
      nums = d;
      $('bNumbers').replaceChildren(...d.numbers.slice(0, 12).map((n) => Object.assign(document.createElement('span'), { textContent: n })));
      const warn = []; if (d.exceeds) warn.push(L('exceeds')); if (d.conflicts.length) warn.push(L('conflict')); if (d.misaligned) warn.push(L('misaligned'));
      $('bNumInfo').className = 'small ' + (warn.length ? 'text-danger' : 'text-body-secondary');
      $('bNumInfo').textContent = (d.random ? L('random_note') : L('range') + ' : ' + d.numbers[0] + ' → ' + d.last_formatted) + (warn.length ? ' · ⚠ ' + warn.join(' · ') : '');
      summary();
    } catch { /* hors ligne */ }
  }
  function summary() {
    const items = [[L('copies'), fmt(qty())]];
    if (nums && !nums.random) items.push([L('range'), nums.numbers[0] + ' → ' + nums.last_formatted]);
    if (layout) { const sheets = Math.ceil(qty() / Math.max(1, layout.layout.per_sheet)); const pages = sheets * (f.duplex ? 2 : 1);
      items.push([L('per_sheet'), layout.layout.per_sheet], [L('sheets'), fmt(sheets)], [L('pages'), fmt(pages)], [L('paper'), layout.paper.name], [L('utilization'), layout.layout.utilization + ' %']); }
    $('bSummary').replaceChildren(...items.map(([a, b]) => { const li = document.createElement('li'); li.className = 'd-flex justify-content-between gap-2 border-bottom pb-1'; li.innerHTML = '<span class="text-body-secondary"></span><b></b>'; li.firstChild.textContent = a; li.lastChild.textContent = String(b); return li; }));
    const bad = !qty() || (nums && (nums.exceeds || nums.conflicts.length)) || (f.source.value === 'import' && !$('bImport').value);
    $('bGo').disabled = !!bad || <?= $errors ? 'true' : 'false' ?>;
    document.querySelectorAll('.sr-steps li').forEach((li, i) => { li.classList.toggle('done', i < 4 && !bad); li.classList.toggle('current', i === 4 && !bad); });
  }
  $('bPreview').addEventListener('click', async () => {
    const fd = new FormData(f); fd.set('quantity', qty());
    const res = await fetch(boot.urls.preview, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf } });
    if (!res.ok) { const d = await res.json().catch(() => ({})); $('bLabels').replaceChildren(Object.assign(document.createElement('div'), { className: 'alert alert-danger small py-1 mb-0', textContent: d.message || L('error') })); return; }
    const labels = JSON.parse(decodeURIComponent(res.headers.get('X-Serial-Labels') || '%5B%5D'));
    $('bFrame').hidden = false; $('bFrame').src = URL.createObjectURL(await res.blob()) + '#view=Fit';
    $('bLabels').replaceChildren(...labels.map((l, i) => Object.assign(document.createElement('button'), { type: 'button', textContent: [L('first'), L('middle'), L('last')][i] + ' · #' + l.seq + ' · ' + l.serial })));
  });
  $('bMapLink').addEventListener('click', (e) => { e.preventDefault(); if (!$('bImport').value) return; location.href = <?= json_encode(url('serial/data/__ID__'), JSON_HEX_TAG) ?>.replace('__ID__', $('bImport').value) + (<?= json_encode(url('serial/data/1'), JSON_HEX_TAG) ?>.includes('?') ? '&' : '?') + 'template=' + $('bTpl').value; });
  f.addEventListener('submit', (e) => { if ($('bGo').disabled) { e.preventDefault(); return; } $('bManual').value = ed.manualSlots() ? JSON.stringify(ed.manualSlots()) : ''; $('bGo').disabled = true; $('bGo').innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + L('reserving'); });
  ['bSeries', 'bStart', 'bQty', 'bImport'].forEach((id) => $(id).addEventListener('input', () => { numbers(); summary(); }));
  f.querySelectorAll('[name=source]').forEach((r) => r.addEventListener('change', () => { srcToggle(); numbers(); }));
  // Client commanditaire (facultatif)
  let tm; $('bCustQ').addEventListener('input', () => { clearTimeout(tm); $('bCust').value = ''; tm = setTimeout(async () => {
    if ($('bCustQ').value.length < 2) { $('bCustList').replaceChildren(); return; }
    const d = await (await fetch(<?= json_encode(url('serial/data/customers'), JSON_HEX_TAG) ?> + (<?= json_encode(url('serial/data/customers'), JSON_HEX_TAG) ?>.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent($('bCustQ').value), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    $('bCustList').replaceChildren(...(d.items || []).slice(0, 8).map((c) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'list-group-item list-group-item-action small'; b.textContent = [c.name, c.company_name, c.phone].filter(Boolean).join(' · ');
      b.addEventListener('click', () => { $('bCust').value = c.id; $('bCustQ').value = b.textContent; $('bCustList').replaceChildren(); }); return b; }));
  }, 250); });
  srcToggle(); numbers();
})();
</script>
<?php endif; ?>
</div>
