<?php /** Projets d'imbrication enregistrés. Variables : $rows, $p, $type, $status, $q */
use App\Services\CustomerService;
use App\Services\NestingService; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-folder2-open"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Projets DTF et sticker enregistrés : rouvrez-les pour modifier l'imbrication, réexporter ou valider la production.</p></div>
  <?php if (can('nesting.manage')): ?><div class="d-flex gap-2"><a class="btn btn-dark" href="<?= e(url('nesting/dtf')) ?>"><i class="bi bi-plus-lg"></i> DTF</a><a class="btn btn-accent" href="<?= e(url('nesting/sticker')) ?>"><i class="bi bi-plus-lg"></i> Sticker</a></div><?php endif; ?>
</div>
<form class="card card-body mb-3" method="get" action="<?= e(url('nesting')) ?>"><?= route_field('nesting') ?>
  <div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small" for="fType">Type</label><select class="form-select" id="fType" name="type"><option value="">Tous</option>
      <?php foreach (NestingService::TYPES as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small" for="fStatus">Statut</label><select class="form-select" id="fStatus" name="status"><option value="">Actifs (hors archives)</option>
      <?php foreach (NestingService::STATUSES as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label small" for="fQ">Recherche</label><input type="search" class="form-control" id="fQ" name="q" value="<?= e($q) ?>" placeholder="N° NST-, nom, client…"></div>
    <div class="col-md-2"><button class="btn btn-dark w-100"><i class="bi bi-funnel"></i> Filtrer</button></div>
  </div>
</form>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Projet</th><th>Type</th><th>Client</th><th class="text-end">Visuels</th><th class="text-end">Exemplaires</th><th class="text-end">Longueur</th><th class="text-end">Utilisation</th><th class="text-end">Coût</th><th>Statut</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="9"><div class="hoc-empty"><i class="bi bi-grid-3x3-gap"></i>Aucun projet.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): [$sl, $sc] = NestingService::STATUSES[$r['status']]; ?>
    <tr>
      <td><a class="fw-semibold" href="<?= e(url('nesting/' . $r['id'])) ?>"><?= e($r['name']) ?></a><div class="small text-body-secondary"><?= e($r['number']) ?> · <?= e(format_date($r['updated_at'] ?? $r['created_at'], true)) ?><?= $r['po_number'] ? ' · ' . e($r['po_number']) : '' ?></div></td>
      <td class="text-nowrap"><i class="bi <?= e(NestingService::TYPES[$r['type']][1]) ?>"></i> <?= e(NestingService::TYPES[$r['type']][0]) ?><div class="small text-body-secondary"><?= e(number_fr((float) $r['roll_width_cm'], 0)) ?> cm</div></td>
      <td><?= $r['customer_id'] ? e(CustomerService::displayName($r)) : '<span class="text-body-secondary">—</span>' ?></td>
      <td class="text-end"><?= (int) $r['designs'] ?></td>
      <td class="text-end"><?= (int) $r['placed_copies'] ?> / <?= (int) $r['total_copies'] ?></td>
      <td class="text-end text-nowrap"><?= e(number_fr((float) $r['used_length_cm'] / 100, 2)) ?> m</td>
      <td class="text-end"><?= e(number_fr((float) $r['utilization'], 1)) ?> %</td>
      <td class="text-end text-nowrap"><?= e(money((float) $r['total_cost'])) ?></td>
      <td><span class="badge text-bg-<?= e($sc) ?>"><?= e($sl) ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
