<?php
/** Génération par lots : série + modèle + plage, aperçu de la numérotation avant génération. @var array $series @var array $templates @var int $max @var string $defaultMode */
use App\Core\Lang;
use App\Core\View;
use App\Services\BonDesigner\BonSeriesService;

$selSeries = \App\Core\Request::int('series') ?: (int) ($series[0]['id'] ?? 0);
$cur = null;
foreach ($series as $s) { if ((int) $s['id'] === $selSeries) { $cur = $s; } }
$cur ??= $series[0] ?? null;
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-stack', 'title' => t('bd.batch'), 'sub' => t('bd.batch_sub'), 'back' => 'bon-designer/batch', 'active' => 'batch']); ?>
<?php if (!$series): ?><div class="alert alert-warning"><?= e(t('bd.no_series')) ?> <a href="<?= e(url('bon-designer/series')) ?>"><?= e(t('bd.manage')) ?></a></div><?php else: ?>
<form method="post" action="<?= e(url('bon-designer/batch')) ?>" class="row g-3" id="batchForm" data-preview="<?= e(url('bon-designer/series/0/preview')) ?>"><?= csrf_field() ?>
  <div class="col-lg-7"><div class="card"><div class="card-body row g-3">
    <div class="col-md-6"><label class="form-label" for="b_series"><?= e(t('bd.series')) ?></label><select class="form-select" name="series_id" id="b_series">
      <?php foreach ($series as $s): ?><option value="<?= (int) $s['id'] ?>" data-next="<?= (int) $s['next_number'] ?>" data-tpl="<?= (int) $s['template_id'] ?>"<?= $cur && (int) $cur['id'] === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?> (<?= e(BonSeriesService::format($s, (int) $s['next_number'])) ?>)</option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label" for="b_tpl"><?= e(t('bd.template')) ?></label><select class="form-select" name="template_id" id="b_tpl">
      <?php foreach ($templates as $tp): ?><option value="<?= (int) $tp['id'] ?>"<?= $cur && (int) $cur['template_id'] === (int) $tp['id'] ? ' selected' : '' ?>><?= e($tp['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label" for="b_start"><?= e(t('bd.start_number')) ?></label><input class="form-control" type="number" min="1" name="start" id="b_start" value="<?= (int) ($cur['next_number'] ?? 1) ?>"></div>
    <div class="col-md-4"><label class="form-label" for="b_count"><?= e(t('bd.count')) ?></label><input class="form-control" type="number" min="1" max="<?= (int) $max ?>" name="count" id="b_count" value="100" required></div>
    <div class="col-md-4"><label class="form-label" for="b_end"><?= e(t('bd.end_number')) ?></label><input class="form-control" type="number" min="1" name="end" id="b_end" value="<?= (int) ($cur['next_number'] ?? 1) + 99 ?>"></div>
    <div class="col-12"><div class="btn-group btn-group-sm" role="group" aria-label="presets"><?php foreach ([50, 100, 250, 500, 1000] as $n): if ($n > $max) { continue; } ?><button type="button" class="btn btn-outline-secondary" data-count="<?= $n ?>"><?= $n ?></button><?php endforeach; ?></div>
      <span class="small text-body-secondary ms-2"><?= e(t('bd.max_batch', ['max' => $max])) ?></span></div>
    <div class="col-12"><label class="form-label" for="b_note"><?= e(t('bd.note')) ?></label><input class="form-control" name="note" id="b_note" maxlength="200" placeholder="<?= e(t('bd.note_ph')) ?>"></div>
  </div></div></div>
  <div class="col-lg-5"><div class="card bd-batch-summary"><div class="card-body">
    <div class="small text-uppercase fw-bold text-body-secondary mb-2"><?= e(t('bd.numbering_preview')) ?></div>
    <div class="bd-range"><span class="bd-num" id="pvFirst">—</span><i class="bi bi-arrow-right"></i><span class="bd-num" id="pvLast">—</span></div>
    <div class="bd-kpis"><div><b id="pvDocs">0</b><span><?= e(t('bd.forms')) ?></span></div><div><b id="pvPages">0</b><span><?= e(t('bd.pages_a5')) ?></span></div></div>
    <ol class="bd-order small" id="pvOrder"></ol>
    <div class="alert alert-danger small d-none" id="pvConflict"></div>
    <div class="alert alert-warning small d-none" id="pvWarn"></div>
    <button class="btn btn-primary w-100 btn-lg" id="b_go"><i class="bi bi-lightning-charge"></i> <?= e(t('bd.generate')) ?></button>
    <div class="small text-body-secondary mt-2"><?= e(t('bd.after_generate')) ?></div>
  </div></div></div>
</form>
<?php endif; ?>
</div>
<script>
(() => {
  const f = document.getElementById('batchForm'); if (!f) return;
  const L = <?= json_encode(['orig' => t('bd.original'), 'dup' => t('bd.duplicate'), 'conflict' => t('bd.js.conflict'), 'gap' => t('bd.js.gap'), 'overflow' => t('bd.js.overflow')], JSON_UNESCAPED_UNICODE) ?>;
  const $ = (id) => document.getElementById(id); let timer;
  const sync = (src) => { const s = +f.start.value || 1; if (src === 'end') { f.count.value = Math.max(1, (+f.end.value || s) - s + 1); } else { f.end.value = s + (+f.count.value || 1) - 1; } };
  const preview = () => { clearTimeout(timer); timer = setTimeout(async () => {
    const url = f.dataset.preview.replace('/0/', '/' + f.series_id.value + '/');
    const r = await fetch(url + (url.includes('?') ? '&' : '?') + new URLSearchParams({start: f.start.value, count: f.count.value}), {headers: {'X-Requested-With': 'XMLHttpRequest'}});
    const d = await r.json(); if (!d.success) { $('pvConflict').textContent = d.message; $('pvConflict').classList.remove('d-none'); return; }
    $('pvFirst').textContent = d.first; $('pvLast').textContent = d.last; $('pvDocs').textContent = d.count.toLocaleString(); $('pvPages').textContent = d.pages.toLocaleString();
    const items = []; d.sample.slice(0, 2).forEach(n => { items.push(n + ' — ' + L.orig, n + ' — ' + L.dup); });
    if (d.count > 2) { items.push('…', d.last + ' — ' + L.orig, d.last + ' — ' + L.dup); }
    $('pvOrder').innerHTML = ''; items.forEach(t => { const li = document.createElement('li'); li.textContent = t; $('pvOrder').appendChild(li); });
    $('pvConflict').classList.toggle('d-none', !d.conflicts); $('pvConflict').textContent = d.conflicts ? L.conflict.replace('{n}', d.conflicts).replace('{list}', d.conflict_numbers.join(', ')).replace('{next}', d.next) : '';
    const w = []; if (d.gap) w.push(L.gap.replace('{next}', d.next)); if (d.overflow) w.push(L.overflow);
    $('pvWarn').classList.toggle('d-none', !w.length); $('pvWarn').textContent = w.join(' ');
    $('b_go').disabled = !!d.conflicts;
  }, 200); };
  f.addEventListener('input', (ev) => { if (ev.target.name === 'end') sync('end'); else if (['start', 'count'].includes(ev.target.name)) sync('count'); preview(); });
  f.series_id.addEventListener('change', () => { const o = f.series_id.selectedOptions[0]; f.start.value = o.dataset.next; if (+o.dataset.tpl) f.template_id.value = o.dataset.tpl; sync('count'); preview(); });
  f.querySelectorAll('[data-count]').forEach(b => b.addEventListener('click', () => { f.count.value = b.dataset.count; sync('count'); preview(); }));
  f.addEventListener('submit', () => { $('b_go').disabled = true; $('b_go').innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; });
  preview();
})();
</script>
