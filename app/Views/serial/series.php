<?php
/** Gestionnaire de numérotation. @var array $series @var array $products @var ?array $edit @var array $allocations @var ?array $preview */
use App\Core\Lang;
use App\Core\Session;
use App\Core\View;
use App\Services\Serial\SerialFormat;
use App\Services\Serial\SerialSeries;

$e = $edit ?? array_merge(['name' => '', 'product_id' => null, 'mode' => 'sequential', 'pattern' => '{prefix}{n}{suffix}', 'prefix' => 'HC-', 'suffix' => '', 'separator_char' => '-', 'digits' => 6,
    'zero_pad' => 1, 'num_format' => 'numeric', 'step' => 1, 'start_number' => 1, 'end_number' => null, 'random_length' => 8, 'charset' => 'safe', 'is_active' => 1, 'next_number' => 1], array_filter(array_map(static fn($k) => Session::old($k, null), array_combine($k = ['name', 'mode', 'pattern', 'prefix', 'suffix', 'separator_char', 'digits', 'step', 'start_number', 'end_number', 'random_length', 'charset'], $k)), static fn($v) => $v !== null));
$used = $edit && (int) $edit['next_number'] > (int) $edit['start_number'];
$canEdit = can('serial.settings');
$examples = ['{prefix}{n}{suffix}' => 'HC-000001', '{prefix}{yyyy}{sep}{n}' => 'TKT-2026-000001', '{prefix}{n}{check}' => 'MEM-000017', '{yy}{mm}{sep}{n}' => '2612-000001', '{prefix}{rand}{sep}{n}' => 'AC-X7Q-000001'];
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-sort-numeric-down', 'title' => t('sr.menu.numbering'), 'sub' => t('sr.series_sub'), 'back' => 'serial/series', 'active' => 'numbering',
    'actions' => $edit && $canEdit ? '<a class="btn btn-outline-primary" href="' . e(url('serial/series')) . '"><i class="bi bi-plus-lg"></i> ' . e(t('sr.new_series')) . '</a>' : '']); ?>
<div class="row g-3">
  <div class="col-xl-4">
    <div class="card"><div class="card-header fw-semibold"><i class="bi bi-list-ol"></i> <?= e(t('sr.series_list')) ?></div>
      <div class="list-group list-group-flush">
        <?php foreach ($series as $s): $cfg = SerialSeries::config($s); ?>
          <a class="list-group-item list-group-item-action<?= $edit && (int) $edit['id'] === (int) $s['id'] ? ' active' : '' ?><?= (int) $s['is_active'] ? '' : ' opacity-50' ?>" href="<?= e(url('serial/series', ['edit' => $s['id']])) ?>">
            <div class="d-flex justify-content-between gap-2"><b><?= e($s['name']) ?></b><span class="small"><?= $s['mode'] === 'random' ? '<i class="bi bi-shuffle"></i> ' . e(t('sr.mode.random')) : '' ?></span></div>
            <div class="small"><?= e(t('sr.next')) ?> : <span class="sr-mono"><?= e($s['mode'] === 'random' ? SerialFormat::format($cfg, (int) $s['next_number']) . ' …' : SerialFormat::format($cfg, (int) $s['next_number'])) ?></span></div>
            <div class="small opacity-75"><?= number_format((int) $s['reserved'], 0, ',', ' ') ?> <?= e(t('sr.reserved')) ?><?= (int) $s['voided'] ? ' · ' . number_format((int) $s['voided'], 0, ',', ' ') . ' ' . e(t('sr.voided')) : '' ?><?= $s['end_number'] !== null ? ' · ' . e(t('sr.until')) . ' ' . e(SerialFormat::format($cfg, (int) $s['end_number'])) : '' ?></div>
          </a>
        <?php endforeach; ?>
        <?php if (!$series): ?><div class="list-group-item text-body-secondary"><?= e(t('sr.no_series')) ?></div><?php endif; ?>
      </div></div>
  </div>
  <div class="col-xl-8">
    <form class="card" id="seriesForm" method="post" action="<?= e(url($edit ? 'serial/series/' . $edit['id'] : 'serial/series')) ?>"><?= csrf_field() ?>
      <fieldset<?= $canEdit ? '' : ' disabled' ?>>
      <div class="card-header fw-semibold"><i class="bi bi-<?= $edit ? 'pencil' : 'plus-lg' ?>"></i> <?= e($edit ? $edit['name'] : t('sr.new_series')) ?></div>
      <div class="card-body">
        <?php if ($used): ?><div class="alert alert-info small py-2"><i class="bi bi-lock"></i> <?= e(t('sr.series_locked')) ?></div><?php endif; ?>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small"><?= e(t('sr.name')) ?></label><input class="form-control" name="name" required maxlength="120" value="<?= e($e['name']) ?>"></div>
          <div class="col-md-6"><label class="form-label small"><?= e(t('sr.product_type')) ?></label><select class="form-select" name="product_id"><option value="">—</option>
            <?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $e['product_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="sr-card-sel my-3">
          <label><input type="radio" name="mode" value="sequential"<?= $e['mode'] !== 'random' ? ' checked' : '' ?><?= $used ? ' disabled' : '' ?>><span><i class="bi bi-sort-numeric-down"></i><b><?= e(t('sr.mode.sequential')) ?></b><small><?= e(t('sr.mode.sequential_help')) ?></small></span></label>
          <label><input type="radio" name="mode" value="random"<?= $e['mode'] === 'random' ? ' checked' : '' ?><?= $used ? ' disabled' : '' ?>><span><i class="bi bi-shuffle"></i><b><?= e(t('sr.mode.random')) ?></b><small><?= e(t('sr.mode.random_help')) ?></small></span></label>
        </div>
        <?php if ($used): ?><input type="hidden" name="mode" value="<?= e($e['mode']) ?>"><?php endif; ?>
        <div class="row g-2">
          <div class="col-sm-4"><label class="form-label small"><?= e(t('sr.prefix')) ?></label><input class="form-control sr-mono" name="prefix" maxlength="40" value="<?= e($e['prefix']) ?>"></div>
          <div class="col-sm-4"><label class="form-label small"><?= e(t('sr.suffix')) ?></label><input class="form-control sr-mono" name="suffix" maxlength="40" value="<?= e($e['suffix']) ?>"></div>
          <div class="col-sm-4"><label class="form-label small"><?= e(t('sr.separator')) ?></label><input class="form-control sr-mono" name="separator_char" maxlength="5" value="<?= e($e['separator_char']) ?>"></div>
          <div class="col-12"><label class="form-label small"><?= e(t('sr.pattern')) ?></label>
            <div class="input-group"><input class="form-control sr-mono" name="pattern" id="srPattern" maxlength="120" value="<?= e($e['pattern']) ?>">
              <select class="form-select flex-grow-0 w-auto" id="srPatternPick" aria-label="<?= e(t('sr.examples')) ?>"><option value=""><?= e(t('sr.examples')) ?></option>
                <?php foreach ($examples as $pat => $ex): ?><option value="<?= e($pat) ?>"><?= e($ex) ?></option><?php endforeach; ?></select></div>
            <div class="sr-chipset mt-1"><?php foreach (['{prefix}', '{n}', '{suffix}', '{sep}', '{yyyy}', '{yy}', '{mm}', '{dd}', '{check}', '{rand}'] as $tk): ?><button type="button" data-tok="<?= e($tk) ?>"><?= e($tk) ?></button><?php endforeach; ?></div>
            <div class="form-text"><?= e(t('sr.pattern_help')) ?></div></div>
        </div>
        <div class="row g-2 mt-1" data-show="sequential">
          <div class="col-6 col-md-3"><label class="form-label small"><?= e(t('sr.start')) ?></label><input class="form-control" type="number" min="0" name="start_number" value="<?= e((string) $e['start_number']) ?>"<?= $used ? ' readonly' : '' ?>></div>
          <div class="col-6 col-md-3"><label class="form-label small"><?= e(t('sr.end')) ?></label><input class="form-control" type="number" min="0" name="end_number" value="<?= e((string) ($e['end_number'] ?? '')) ?>" placeholder="∞"></div>
          <div class="col-6 col-md-2"><label class="form-label small"><?= e(t('sr.step')) ?></label><input class="form-control" type="number" min="1" max="1000" name="step" value="<?= (int) $e['step'] ?>"<?= $used ? ' readonly' : '' ?>></div>
          <div class="col-6 col-md-2"><label class="form-label small"><?= e(t('sr.digits')) ?></label><input class="form-control" type="number" min="1" max="18" name="digits" value="<?= (int) $e['digits'] ?>"></div>
          <div class="col-md-2"><label class="form-label small"><?= e(t('sr.num_format')) ?></label><select class="form-select" name="num_format"<?= $used ? ' disabled' : '' ?>>
            <?php foreach (SerialFormat::FORMATS as $f): ?><option value="<?= e($f) ?>"<?= $e['num_format'] === $f ? ' selected' : '' ?>><?= e(t('sr.fmt.' . $f)) ?></option><?php endforeach; ?></select>
            <?php if ($used): ?><input type="hidden" name="num_format" value="<?= e($e['num_format']) ?>"><?php endif; ?></div>
          <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="zero_pad" value="1" id="zp"<?= (int) $e['zero_pad'] ? ' checked' : '' ?>><label class="form-check-label" for="zp"><?= e(t('sr.zero_pad')) ?></label></div></div>
        </div>
        <div class="row g-2 mt-1" data-show="random">
          <div class="col-md-4"><label class="form-label small"><?= e(t('sr.random_length')) ?></label><input class="form-control" type="number" min="4" max="32" name="random_length" value="<?= (int) $e['random_length'] ?>"></div>
          <div class="col-md-8"><label class="form-label small"><?= e(t('sr.charset')) ?></label><select class="form-select" name="charset">
            <?php foreach (array_keys(SerialFormat::CHARSETS) as $cs): ?><option value="<?= e($cs) ?>"<?= $e['charset'] === $cs ? ' selected' : '' ?>><?= e(t('sr.cs.' . $cs)) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="form-check form-switch mt-3"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="sa"<?= (int) $e['is_active'] ? ' checked' : '' ?>><label class="form-check-label" for="sa"><?= e(t('sr.active')) ?></label></div>
      </div>
      <div class="card-body border-top bg-body-tertiary">
        <div class="d-flex flex-wrap gap-2 align-items-end mb-2">
          <div class="fw-semibold me-auto"><i class="bi bi-eye"></i> <?= e(t('sr.preview_20')) ?></div>
          <div><label class="form-label small mb-0"><?= e(t('sr.quantity')) ?></label><input class="form-control form-control-sm" type="number" min="0" id="pvQty" value="1000" style="width:8rem"></div>
        </div>
        <div class="sr-numbers" id="pvNumbers"><?php foreach ($preview['numbers'] ?? [] as $n): ?><span><?= e($n) ?></span><?php endforeach; ?></div>
        <div class="small mt-2" id="pvInfo"></div>
      </div>
      <?php if ($canEdit): ?><div class="card-footer d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-floppy"></i> <?= e(t('sr.save')) ?></button></div><?php endif; ?>
      </fieldset>
    </form>
    <?php if ($edit && $canEdit && !$allocations): ?>
      <form method="post" action="<?= e(url('serial/series/' . $edit['id'] . '/delete')) ?>" class="mt-2" onsubmit="return confirm('<?= e(t('sr.confirm_delete')) ?>')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> <?= e(t('sr.delete')) ?></button></form>
    <?php endif; ?>
    <?php if ($edit): ?>
    <div class="card mt-3"><div class="card-header fw-semibold"><i class="bi bi-journal-text"></i> <?= e(t('sr.allocations')) ?></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th><?= e(t('sr.range')) ?></th><th class="text-end"><?= e(t('sr.quantity')) ?></th><th><?= e(t('sr.status')) ?></th><th><?= e(t('sr.batch')) ?></th><th><?= e(t('sr.date')) ?></th></tr></thead><tbody>
        <?php $cfg = SerialSeries::config($edit); foreach ($allocations as $a): ?>
          <tr><td class="sr-mono small"><?= e(SerialFormat::format($cfg, (int) $a['first_number'])) ?> → <?= e(SerialFormat::format($cfg, (int) $a['last_number'])) ?><?= $edit['mode'] === 'random' ? ' <span class="text-body-secondary">(' . e(t('sr.index')) . ')</span>' : '' ?></td>
            <td class="text-end"><?= number_format((int) $a['quantity'], 0, ',', ' ') ?><?= (int) $a['void_count'] ? '<div class="small text-danger">' . (int) $a['void_count'] . ' ' . e(t('sr.voided')) . '</div>' : '' ?></td>
            <td><span class="badge text-bg-<?= ['reserved' => 'secondary', 'used' => 'success', 'partial' => 'warning', 'void' => 'danger'][$a['status']] ?>"><?= e(t('sr.al.' . $a['status'])) ?></span></td>
            <td class="small"><?= $a['batch_id'] ? '<a href="' . e(url('serial/batches/' . $a['batch_id'])) . '">' . e((string) $a['batch_number']) . '</a>' : e((string) $a['note']) ?></td>
            <td class="small"><?= e(date('d/m/Y H:i', strtotime((string) $a['created_at']))) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$allocations): ?><tr><td colspan="5" class="text-center text-body-secondary py-3"><?= e(t('sr.no_allocation')) ?></td></tr><?php endif; ?>
      </tbody></table></div>
      <div class="card-footer small text-body-secondary"><i class="bi bi-shield-lock"></i> <?= e(t('sr.never_reused')) ?></div></div>
    <?php endif; ?>
  </div>
</div>
</div>
<script>
(() => {
  const f = document.getElementById('seriesForm');
  const url = <?= json_encode(url('serial/series/preview'), JSON_HEX_TAG) ?>;
  const id = <?= (int) ($edit['id'] ?? 0) ?>;
  const L = <?= json_encode(['last' => t('sr.last_number'), 'exceeds' => t('sr.exceeds'), 'conflict' => t('sr.conflict'), 'random' => t('sr.random_note')], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
  const box = document.getElementById('pvNumbers'), info = document.getElementById('pvInfo');
  const modeToggle = () => { const m = f.querySelector('[name=mode]:checked')?.value || f.querySelector('input[type=hidden][name=mode]')?.value || 'sequential';
    f.querySelectorAll('[data-show]').forEach((n) => { n.hidden = n.dataset.show !== m; }); };
  let tm;
  const run = () => { clearTimeout(tm); tm = setTimeout(async () => {
    const q = new URLSearchParams(new FormData(f)); q.delete('_csrf'); q.set('draft', '1'); q.set('id', id); q.set('quantity', document.getElementById('pvQty').value || '0');
    f.querySelectorAll('select[disabled]').forEach((s) => q.set(s.name, s.value));
    try {
      const r = await fetch(url + (url.includes('?') ? '&' : '?') + q, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }); const d = await r.json();
      if (!d.success) { box.replaceChildren(); info.className = 'small mt-2 text-danger'; info.textContent = d.message; return; }
      box.replaceChildren(...d.numbers.map((n) => Object.assign(document.createElement('span'), { textContent: n })));
      const msgs = [L.last + ' : ' + d.last_formatted];
      if (d.random) msgs.push(L.random);
      if (d.exceeds) msgs.push('⚠ ' + L.exceeds);
      if (d.conflicts.length) msgs.push('⚠ ' + L.conflict + ' ' + d.conflicts.map((c) => c.batch_number || '').join(', '));
      info.className = 'small mt-2 ' + (d.exceeds || d.conflicts.length ? 'text-danger' : 'text-body-secondary'); info.textContent = msgs.join(' · ');
    } catch { /* hors ligne */ }
  }, 250); };
  f.addEventListener('input', run); f.addEventListener('change', () => { modeToggle(); run(); });
  document.getElementById('pvQty').addEventListener('input', run);
  const pat = document.getElementById('srPattern');
  document.getElementById('srPatternPick').addEventListener('change', (e) => { if (e.target.value) { pat.value = e.target.value; e.target.value = ''; run(); } });
  f.querySelectorAll('[data-tok]').forEach((b) => b.addEventListener('click', () => { const s = pat.selectionStart ?? pat.value.length; pat.value = pat.value.slice(0, s) + b.dataset.tok + pat.value.slice(pat.selectionEnd ?? s); pat.focus(); run(); }));
  modeToggle(); run();
})();
</script>
