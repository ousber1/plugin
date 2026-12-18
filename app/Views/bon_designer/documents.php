<?php
/** Bons générés : recherche, filtres, sélection et impression / export PDF. */
use App\Controllers\BonDesignerController;
use App\Core\Lang;
use App\Core\View;
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-file-earmark-pdf', 'title' => t('bd.documents'), 'sub' => t('bd.documents_sub'), 'back' => 'bon-designer/documents', 'active' => 'export']); ?>
<form method="get" action="<?= e(url('bon-designer/documents')) ?>" class="row g-2 mb-3">
  <?php if (!pretty_urls_active()): ?><input type="hidden" name="route" value="bon-designer/documents"><?php endif; ?>
  <div class="col-md-4"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('bd.search_ph')) ?>"></div>
  <div class="col-md-3"><select class="form-select" name="series"><option value=""><?= e(t('bd.all_series')) ?></option><?php foreach ($series as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $seriesId === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><select class="form-select" name="status"><option value=""><?= e(t('bd.all_status')) ?></option><?php foreach (array_keys(BonDesignerController::STATUS_BADGE) as $st): ?><option value="<?= e($st) ?>"<?= $status === $st ? ' selected' : '' ?>><?= e(t('bd.status.' . $st)) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary w-100"><i class="bi bi-search"></i> <?= e(t('bd.filter')) ?></button></div>
</form>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0" id="docTable">
      <thead><tr><th style="width:2rem"><input class="form-check-input" type="checkbox" id="selAll" aria-label="<?= e(t('bd.select_all')) ?>"></th><th><?= e(t('bd.number')) ?></th><th><?= e(t('bd.template')) ?></th><th><?= e(t('bd.customer')) ?></th><th><?= e(t('bd.status')) ?></th><th class="text-end"><?= e(t('bd.prints')) ?></th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td><input class="form-check-input" type="checkbox" value="<?= (int) $r['id'] ?>" data-sel<?= $r['status'] === 'cancelled' ? ' disabled' : '' ?> aria-label="<?= e($r['number']) ?>"></td>
          <td><a class="bd-num text-decoration-none" href="<?= e(url('bon-designer/documents/' . $r['id'])) ?>"><?= e($r['number']) ?></a><div class="small text-body-secondary"><?= e($r['series_name']) ?> · <?= e(date('d/m/Y', strtotime((string) $r['created_at']))) ?></div></td>
          <td class="small"><?= e((string) $r['template_name']) ?><div class="text-body-secondary"><?= (int) $r['filled'] ? e(t('bd.filled')) : e(t('bd.blank')) ?></div></td>
          <td class="small"><?= e((string) ($r['full_name'] ?? '')) ?></td>
          <td><span class="badge text-bg-<?= e(BonDesignerController::STATUS_BADGE[$r['status']]) ?>"><?= e(t('bd.status.' . $r['status'])) ?></span></td>
          <td class="text-end"><?= (int) $r['print_count'] ?></td>
          <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('bon-designer/documents/' . $r['id'])) ?>"><i class="bi bi-eye"></i></a></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-body-secondary py-5"><?= e(t('bd.no_documents')) ?></td></tr><?php endif; ?>
      </tbody></table></div></div>
    <?php View::partial('pagination', ['p' => $p]); ?>
  </div>
  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-check2-square"></i> <?= e(t('bd.print_selected')) ?> <span class="badge text-bg-primary" id="selCount">0</span></div><div class="card-body">
      <?php View::partial('bd_print_form', ['hidden' => [], 'defaultMode' => $defaultMode, 'formId' => 'selForm']); ?>
    </div></div>
    <?php if ($series): ?><div class="card"><div class="card-header fw-semibold"><i class="bi bi-123"></i> <?= e(t('bd.print_range')) ?></div><div class="card-body">
      <form method="post" action="<?= e(url('bon-designer/print')) ?>" target="_blank" class="row g-2"><?= csrf_field() ?>
        <div class="col-12"><select class="form-select form-select-sm" name="series"><?php foreach ($series as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $seriesId === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small mb-0"><?= e(t('bd.from_seq')) ?></label><input class="form-control form-control-sm" type="number" min="1" name="from" placeholder="1"></div>
        <div class="col-6"><label class="form-label small mb-0"><?= e(t('bd.to_seq')) ?></label><input class="form-control form-control-sm" type="number" min="1" name="to"></div>
        <div class="col-12"><select class="form-select form-select-sm" name="mode"><?php foreach (['both', 'original', 'duplicate'] as $m): ?><option value="<?= $m ?>"<?= $defaultMode === $m ? ' selected' : '' ?>><?= e(t('bd.mode.' . $m)) ?></option><?php endforeach; ?></select></div>
        <div class="col-12 d-flex gap-2"><button class="btn btn-sm btn-primary" name="dl" value="0"><i class="bi bi-printer"></i> <?= e(t('bd.print')) ?></button><button class="btn btn-sm btn-outline-primary" name="dl" value="1"><i class="bi bi-download"></i> PDF</button></div>
        <div class="col-12 small text-body-secondary"><?= e(t('bd.range_help')) ?></div>
      </form></div></div><?php endif; ?>
  </div>
</div>
</div>
<script>
(() => {
  const form = document.getElementById('selForm'); const boxes = [...document.querySelectorAll('[data-sel]')]; const cnt = document.getElementById('selCount');
  const sync = () => { form.querySelectorAll('input[name="ids[]"]').forEach(i => i.remove()); const ids = boxes.filter(b => b.checked).map(b => b.value);
    ids.forEach(v => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = v; form.appendChild(i); });
    cnt.textContent = ids.length; form.querySelectorAll('button').forEach(b => b.disabled = !ids.length);
    form.querySelectorAll('small[data-mult]').forEach(s => { s.textContent = ids.length ? (ids.length * +s.dataset.mult) + ' ' + <?= json_encode(t('bd.pages_a5'), JSON_UNESCAPED_UNICODE) ?> : ''; }); };
  boxes.forEach(b => b.addEventListener('change', sync));
  document.getElementById('selAll').addEventListener('change', (ev) => { boxes.forEach(b => { if (!b.disabled) b.checked = ev.target.checked; }); sync(); });
  sync();
})();
</script>
