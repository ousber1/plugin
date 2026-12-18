<?php
/** Données variables. @var array $imports @var array $templates */
use App\Core\Lang;
use App\Core\View;
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-table', 'title' => t('sr.menu.data'), 'sub' => t('sr.data_sub'), 'back' => 'serial/data', 'active' => 'data']); ?>
<div class="row g-3">
  <div class="col-xl-5">
    <div class="card"><div class="card-header p-0"><ul class="nav nav-tabs card-header-tabs m-0 px-2 pt-2" role="tablist">
      <?php foreach ([['file', 'bi-file-earmark-spreadsheet'], ['manual', 'bi-keyboard'], ['customers', 'bi-people'], ['products', 'bi-box']] as $i => [$k, $ic]): ?>
        <li class="nav-item"><button class="nav-link<?= $i ? '' : ' active' ?>" data-bs-toggle="tab" data-bs-target="#src-<?= e($k) ?>" type="button"><i class="bi <?= e($ic) ?>"></i> <?= e(t('sr.src.' . $k)) ?></button></li>
      <?php endforeach; ?></ul></div>
      <div class="card-body tab-content">
        <?php $common = static function () use ($templates): void { ?>
          <div class="row g-2 mb-2"><div class="col-md-6"><label class="form-label small"><?= e(t('sr.data_name')) ?></label><input class="form-control" name="name" maxlength="150"></div>
            <div class="col-md-6"><label class="form-label small"><?= e(t('sr.for_template')) ?></label><select class="form-select" name="template_id"><option value="">—</option>
              <?php foreach ($templates as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select></div></div>
        <?php }; ?>
        <form class="tab-pane fade show active" id="src-file" method="post" enctype="multipart/form-data" action="<?= e(url('serial/data')) ?>"><?= csrf_field() ?><input type="hidden" name="kind" value="file">
          <?php $common(); ?>
          <label class="form-label small"><?= e(t('sr.file_xlsx_csv')) ?></label><input class="form-control" type="file" name="file" accept=".xlsx,.csv,.txt" required>
          <div class="form-text"><?= e(t('sr.file_help')) ?></div>
          <button class="btn btn-primary mt-3"><i class="bi bi-upload"></i> <?= e(t('sr.import')) ?></button>
          <?php if ($templates): ?><div class="mt-3 small"><i class="bi bi-file-earmark-excel text-success"></i> <?= e(t('sr.download_xlsx_model')) ?> :
            <?php foreach (array_slice($templates, 0, 6) as $t): ?><a class="sr-chip text-decoration-none" href="<?= e(url('serial/data/template/' . $t['id'])) ?>"><?= e($t['name']) ?></a> <?php endforeach; ?></div><?php endif; ?>
        </form>
        <form class="tab-pane fade" id="src-manual" method="post" action="<?= e(url('serial/data')) ?>"><?= csrf_field() ?><input type="hidden" name="kind" value="manual">
          <?php $common(); ?>
          <label class="form-label small"><?= e(t('sr.manual_rows')) ?></label><textarea class="form-control sr-mono" name="text" rows="8" required placeholder="Nom;Place;Date&#10;Nadia B.;A12;2026-12-31&#10;Youssef K.;A13;2026-12-31"></textarea>
          <div class="form-text"><?= e(t('sr.manual_help')) ?></div>
          <button class="btn btn-primary mt-3"><i class="bi bi-check-lg"></i> <?= e(t('sr.create_list')) ?></button>
        </form>
        <form class="tab-pane fade" id="src-customers" method="post" action="<?= e(url('serial/data')) ?>"><?= csrf_field() ?><input type="hidden" name="kind" value="customers">
          <?php $common(); ?>
          <div class="input-group mb-2"><span class="input-group-text"><i class="bi bi-search"></i></span><input class="form-control" data-search="<?= e(url('serial/data/customers')) ?>" data-target="custPick" data-name="customer_ids[]" placeholder="<?= e(t('sr.search_customer')) ?>"></div>
          <div id="custPick" class="vstack gap-1 small mb-2"></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="all_customers" value="1" id="allC"><label class="form-check-label" for="allC"><?= e(t('sr.all_customers')) ?></label></div>
          <div class="form-text"><?= e(t('sr.customers_help')) ?></div>
          <button class="btn btn-primary mt-3"><i class="bi bi-check-lg"></i> <?= e(t('sr.create_list')) ?></button>
        </form>
        <form class="tab-pane fade" id="src-products" method="post" action="<?= e(url('serial/data')) ?>"><?= csrf_field() ?><input type="hidden" name="kind" value="products">
          <?php $common(); ?>
          <div class="input-group mb-2"><span class="input-group-text"><i class="bi bi-search"></i></span><input class="form-control" data-search="<?= e(url('serial/data/products')) ?>" data-target="prodPick" data-name="product_ids[]" placeholder="<?= e(t('sr.search_product')) ?>"></div>
          <div id="prodPick" class="vstack gap-1 small mb-2"></div>
          <div class="col-6"><label class="form-label small"><?= e(t('sr.copies_per_product')) ?></label><input class="form-control" type="number" name="copies" min="1" max="1000" value="1"></div>
          <button class="btn btn-primary mt-3"><i class="bi bi-check-lg"></i> <?= e(t('sr.create_list')) ?></button>
        </form>
      </div></div>
  </div>
  <div class="col-xl-7">
    <div class="card"><div class="card-header fw-semibold"><i class="bi bi-database"></i> <?= e(t('sr.data_lists')) ?></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th><?= e(t('sr.name')) ?></th><th><?= e(t('sr.source')) ?></th><th class="text-end"><?= e(t('sr.rows')) ?></th><th><?= e(t('sr.columns')) ?></th><th><?= e(t('sr.date')) ?></th></tr></thead><tbody>
        <?php foreach ($imports as $i): ?>
          <tr><td><a class="fw-semibold" href="<?= e(url('serial/data/' . $i['id'])) ?>"><?= e($i['name']) ?></a><?php if ($i['original_name']): ?><div class="small text-body-secondary"><?= e($i['original_name']) ?></div><?php endif; ?></td>
            <td><span class="sr-chip"><?= e(t('sr.src.' . ($i['source'] === 'xlsx' || $i['source'] === 'csv' ? 'file' : $i['source']))) ?><?= in_array($i['source'], ['xlsx', 'csv'], true) ? ' · ' . strtoupper($i['source']) : '' ?></span></td>
            <td class="text-end"><?= number_format((int) $i['row_count'], 0, ',', ' ') ?></td>
            <td class="small text-body-secondary text-truncate" style="max-width:14rem"><?= e(implode(', ', array_slice(json_decode((string) $i['headers'], true) ?: [], 0, 5))) ?></td>
            <td class="small"><?= e(date('d/m/Y H:i', strtotime((string) $i['created_at']))) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$imports): ?><tr><td colspan="5" class="text-center text-body-secondary py-4"><?= e(t('sr.no_data')) ?></td></tr><?php endif; ?>
      </tbody></table></div></div>
  </div>
</div>
</div>
<script>
document.querySelectorAll('[data-search]').forEach((inp) => {
  const box = document.getElementById(inp.dataset.target); let tm;
  inp.addEventListener('input', () => { clearTimeout(tm); tm = setTimeout(async () => {
    const u = inp.dataset.search + (inp.dataset.search.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent(inp.value);
    const d = await (await fetch(u, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    const kept = [...box.querySelectorAll('input:checked')].map((c) => c.closest('label'));
    box.replaceChildren(...kept);
    (d.items || []).forEach((it) => { if (box.querySelector(`input[value="${it.id}"]`)) return;
      const l = document.createElement('label'); l.className = 'form-check';
      l.innerHTML = '<input class="form-check-input" type="checkbox">' + '<span class="form-check-label"></span>';
      l.querySelector('input').name = inp.dataset.name; l.querySelector('input').value = it.id;
      l.querySelector('span').textContent = [it.name, it.company_name, it.code, it.barcode, it.phone].filter(Boolean).join(' · ');
      box.append(l); });
  }, 250); });
});
</script>
