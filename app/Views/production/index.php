<?php /** Liste des ordres de production. Variables : $orders, $f, $p, $counts, $users, $machines */
use App\Services\ProductionService;
$pri = ProductionService::PRIORITIES;
$chip = static function (string $key, string $label, $n, array $f, string $color = 'secondary'): string {
    $active = $f['status'] === $key;
    return '<a class="btn btn-sm ' . ($active ? 'btn-dark' : 'btn-outline-' . $color) . '" href="' . e(url('production', array_merge(current_query(), ['status' => $key]))) . '">' . e($label) . ' <span class="badge ' . ($active ? 'text-bg-light' : 'text-bg-' . $color) . '">' . (int) $n . '</span></a>';
}; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-gear-wide-connected"></i> <?= e($title) ?></h1><p class="text-body-secondary mb-0">Ordres de fabrication, de la commande à la livraison.</p></div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (can('calculator.use')): ?><a class="btn btn-outline-secondary" href="<?= e(url('calculator')) ?>"><i class="bi bi-calculator"></i> Calculateurs</a><?php endif; ?>
    <?php if (can('production.create')): ?><a class="btn btn-dark" href="<?= e(url('production/create')) ?>"><i class="bi bi-plus-lg"></i> Nouvel ordre</a><?php endif; ?>
  </div>
</div>
<?php \App\Core\View::partial('production_nav', ['active' => 'production']); ?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?= $chip('', 'Tous', array_sum(array_intersect_key($counts, status_map('production'))), $f) ?>
  <?= $chip('open', 'En cours', $counts['open'] ?? 0, $f, 'primary') ?>
  <?= $chip('late', 'En retard', $counts['late'] ?? 0, $f, 'danger') ?>
  <?php foreach (status_map('production') as $k => [$l, $c]): if (empty($counts[$k])) { continue; } ?><?= $chip($k, $l, $counts[$k], $f, $c) ?><?php endforeach; ?>
</div>
<form class="card card-body mb-3 py-2" method="get" action="<?= e(url('production')) ?>"><?= route_field('production') ?>
  <input type="hidden" name="status" value="<?= e($f['status']) ?>">
  <div class="row g-2 align-items-center">
    <div class="col-md-4"><input class="form-control form-control-sm" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="N°, intitulé, client…" aria-label="Rechercher"></div>
    <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="priority" aria-label="Priorité"><option value="">Toutes priorités</option><?php foreach ($pri as $k => [$l]): ?><option value="<?= $k ?>" <?= $f['priority'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="assigned" aria-label="Assigné à"><option value="">Tous les opérateurs</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= $f['assigned'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="machine" aria-label="Machine"><option value="">Toutes machines</option><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $f['machine'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2 d-flex gap-2"><button class="btn btn-sm btn-dark flex-grow-1">Filtrer</button><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('production', ['mine' => 1, 'status' => 'open'])) ?>" title="Mes travaux"><i class="bi bi-person-check"></i></a></div>
  </div>
</form>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>N°</th><th>Travail</th><th>Client</th><th>Statut</th><th>Priorité</th><th>Échéance</th><th>Assigné</th><th class="text-end">Avancement</th></tr></thead>
  <tbody>
  <?php if (!$orders): ?><tr><td colspan="8"><div class="hoc-empty"><i class="bi bi-gear-wide-connected"></i>Aucun ordre de production<?= $f['q'] || $f['status'] ? ' pour ces critères' : '' ?>.</div></td></tr><?php endif; ?>
  <?php foreach ($orders as $o):
    $late = $o['deadline'] && in_array($o['status'], ProductionService::OPEN, true) && $o['deadline'] < date('Y-m-d H:i:s');
    $pct = $o['items_count'] ? round($o['items_done'] / $o['items_count'] * 100) : 0; ?>
    <tr class="<?= $late ? 'table-danger' : '' ?>">
      <td class="text-nowrap"><a class="fw-semibold" href="<?= e(url('production/' . $o['id'])) ?>"><?= e($o['number']) ?></a></td>
      <td><?= e($o['title']) ?><div class="small text-body-secondary"><?= (int) $o['items_count'] ?> ligne(s)<?= $o['machine_name'] ? ' · ' . e($o['machine_name']) : '' ?><?= $o['files_count'] ? ' · <i class="bi bi-paperclip"></i>' . (int) $o['files_count'] : '' ?></div></td>
      <td class="small"><?= e($o['customer_name']) ?></td>
      <td><?= status_badge('production', $o['status']) ?></td>
      <td><span class="badge text-bg-<?= e($pri[$o['priority']][1]) ?><?= $o['priority'] === 'high' ? ' text-dark' : '' ?>"><?= e($pri[$o['priority']][0]) ?></span></td>
      <td class="small text-nowrap <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= $o['deadline'] ? e(format_date($o['deadline'], true)) : '—' ?><?= $late ? '<div><i class="bi bi-exclamation-triangle"></i> En retard</div>' : '' ?></td>
      <td class="small"><?= e($o['assignee'] ?? '—') ?></td>
      <td class="text-end" style="min-width:110px"><div class="small"><?= (int) $o['items_done'] ?>/<?= (int) $o['items_count'] ?></div><div class="progress" style="height:5px" role="progressbar" aria-label="Avancement" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width:<?= $pct ?>%"></div></div></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php \App\Core\View::partial('pagination', ['p' => $p]); ?>
</div>
