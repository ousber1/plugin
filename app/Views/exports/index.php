<?php
/** Export des données. Variables : $sets (groupe => [clé => [label, count, dated]]), $zip */
$icons = ['Référentiels' => 'bi-people', 'Ventes' => 'bi-receipt', 'Finances' => 'bi-wallet2', 'Stock & production' => 'bi-box-seam', 'Système' => 'bi-shield-check'];
$defaults = ['customers', 'products', 'sales', 'invoices', 'payments', 'expenses'];
?>
<div class="hoc-page-head">
  <div>
    <h1 class="h3 fw-bold mb-1"><i class="bi bi-filetype-csv"></i> Export des données</h1>
    <p class="text-body-secondary mb-0">Fichiers CSV compatibles Excel (séparateur « ; », UTF-8), regroupés dans une archive ZIP.</p>
  </div>
  <?php if (can('backups.manage')): ?><a class="btn btn-outline-secondary" href="<?= e(url('backups')) ?>"><i class="bi bi-cloud-arrow-up"></i> Sauvegardes</a><?php endif; ?>
</div>
<form method="post" action="<?= e(url('exports')) ?>" id="exportForm"><?= csrf_field() ?>
  <div class="card mb-3"><div class="card-body">
    <div class="row g-3 align-items-end">
      <div class="col-6 col-md-3"><label class="form-label small" for="exFrom">Du</label><input class="form-control" type="date" id="exFrom" name="from"></div>
      <div class="col-6 col-md-3"><label class="form-label small" for="exTo">Au</label><input class="form-control" type="date" id="exTo" name="to"></div>
      <div class="col-md-6 small text-body-secondary"><i class="bi bi-info-circle"></i> La période s'applique aux données datées (<i class="bi bi-calendar3"></i>) ; laissez vide pour tout exporter. Les référentiels sont toujours exportés en entier.</div>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-2 small">
      <?php foreach (['Ce mois' => [date('Y-m-01'), date('Y-m-d')], 'Mois dernier' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
          'Cette année' => [date('Y-01-01'), date('Y-m-d')], 'Année dernière' => [(date('Y') - 1) . '-01-01', (date('Y') - 1) . '-12-31'], 'Tout' => ['', '']] as $l => [$a, $b]): ?>
        <a href="#" class="link-secondary" data-period="<?= e($a) ?>|<?= e($b) ?>"><?= e($l) ?></a>
      <?php endforeach; ?>
    </div>
  </div></div>

  <div class="d-flex flex-wrap gap-2 mb-2">
    <button class="btn btn-sm btn-outline-secondary" type="button" data-check="all"><i class="bi bi-check2-all"></i> Tout cocher</button>
    <button class="btn btn-sm btn-outline-secondary" type="button" data-check="none"><i class="bi bi-x-lg"></i> Tout décocher</button>
  </div>
  <div class="row g-3 mb-3">
    <?php foreach ($sets as $group => $items): ?>
      <div class="col-md-6 col-xl-4">
        <div class="card h-100"><div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 fw-bold mb-0"><i class="bi <?= e($icons[$group] ?? 'bi-table') ?>"></i> <?= e($group) ?></h2>
            <button class="btn btn-sm btn-link p-0" type="button" data-group-toggle>Tout</button>
          </div>
          <?php foreach ($items as $key => $s): ?>
            <div class="form-check d-flex justify-content-between gap-2">
              <span><input class="form-check-input" type="checkbox" name="sets[]" value="<?= e($key) ?>" id="ex-<?= e($key) ?>" <?= in_array($key, $defaults, true) ? 'checked' : '' ?>>
                <label class="form-check-label" for="ex-<?= e($key) ?>"><?= e($s['label']) ?><?= $s['dated'] ? ' <i class="bi bi-calendar3 text-body-secondary small" title="Filtrable par période"></i>' : '' ?></label></span>
              <span class="badge text-bg-light border"><?= e(number_fr($s['count'], 0)) ?></span>
            </div>
          <?php endforeach; ?>
        </div></div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-3">
    <button class="btn btn-dark btn-lg"><i class="bi bi-download"></i> Télécharger <span id="exCount"></span></button>
    <span class="small text-body-secondary"><?= $zip ? 'Archive ZIP avec un fichier CSV par jeu de données et un fichier LISEZMOI.' : 'Extension zip absente : un seul jeu de données à la fois (CSV).' ?>
      Les mots de passe et jetons ne sont jamais exportés.</span>
  </div>
</form>
<script>
(function () {
  var form = document.getElementById('exportForm');
  var boxes = function (root) { return Array.prototype.slice.call((root || form).querySelectorAll('input[name="sets[]"]')); };
  var count = function () { var n = boxes().filter(function (b) { return b.checked; }).length; document.getElementById('exCount').textContent = n ? '(' + n + ')' : ''; };
  form.addEventListener('change', count); count();
  form.querySelectorAll('[data-check]').forEach(function (btn) {
    btn.addEventListener('click', function () { var on = btn.getAttribute('data-check') === 'all'; boxes().forEach(function (b) { b.checked = on; }); count(); });
  });
  form.querySelectorAll('[data-group-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () { var list = boxes(btn.closest('.card')); var on = list.some(function (b) { return !b.checked; }); list.forEach(function (b) { b.checked = on; }); count(); });
  });
  form.querySelectorAll('[data-period]').forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); var p = a.getAttribute('data-period').split('|'); form.from.value = p[0]; form.to.value = p[1]; });
  });
})();
</script>
