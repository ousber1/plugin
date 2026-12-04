<?php /** Commandes de design. Variables : $orders, $f, $p, $counts, $designers */
use App\Controllers\DesignController as DC; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-palette"></i> <?= e($title) ?></h1><p class="text-body-secondary mb-0">Brief, versions, retours client, révisions et validation.</p></div>
  <?php if (can('design.manage')): ?><a class="btn btn-dark" href="<?= e(url('design/create')) ?>"><i class="bi bi-plus-lg"></i> Nouvelle commande</a><?php endif; ?>
</div>
<?php if (can('production.view')) { \App\Core\View::partial('production_nav', ['active' => 'design']); } ?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-sm <?= $f['status'] === '' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('design')) ?>">Toutes <span class="badge text-bg-secondary"><?= (int) array_sum($counts) ?></span></a>
  <a class="btn btn-sm <?= $f['status'] === 'open' ? 'btn-dark' : 'btn-outline-primary' ?>" href="<?= e(url('design', ['status' => 'open'])) ?>">En cours <span class="badge text-bg-primary"><?= (int) array_sum(array_diff_key($counts, ['delivered' => 1, 'cancelled' => 1])) ?></span></a>
  <?php foreach (DC::STATUSES as $k => [$l, $c]): if (empty($counts[$k])) { continue; } ?>
    <a class="btn btn-sm <?= $f['status'] === $k ? 'btn-dark' : 'btn-outline-' . $c ?>" href="<?= e(url('design', ['status' => $k])) ?>"><?= e($l) ?> <span class="badge text-bg-<?= $c ?>"><?= (int) $counts[$k] ?></span></a>
  <?php endforeach; ?>
</div>
<form class="card card-body py-2 mb-3" method="get" action="<?= e(url('design')) ?>"><?= route_field('design') ?><input type="hidden" name="status" value="<?= e($f['status']) ?>">
  <div class="row g-2"><div class="col-md-6"><input class="form-control form-control-sm" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="N°, intitulé, client…" aria-label="Rechercher"></div>
    <div class="col-md-4"><select class="form-select form-select-sm" name="designer" aria-label="Designer"><option value="">Tous les designers</option><?php foreach ($designers as $u): ?><option value="<?= (int) $u['id'] ?>" <?= $f['designer'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-grid"><button class="btn btn-sm btn-dark">Filtrer</button></div></div>
</form>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>N°</th><th>Design</th><th>Client</th><th>Designer</th><th>Statut</th><th class="text-end">Révisions</th><th>Échéance</th><th class="text-end">Tarif</th></tr></thead><tbody>
  <?php if (!$orders): ?><tr><td colspan="8"><div class="hoc-empty"><i class="bi bi-palette"></i>Aucune commande de design.</div></td></tr><?php endif; ?>
  <?php foreach ($orders as $d):
    $late = $d['deadline'] && !in_array($d['status'], ['validated', 'delivered', 'cancelled'], true) && $d['deadline'] < date('Y-m-d H:i:s');
    $over = (int) $d['max_revisions'] > 0 && (int) $d['revisions_count'] > (int) $d['max_revisions']; ?>
    <tr class="<?= $late ? 'table-danger' : '' ?>">
      <td class="text-nowrap"><a class="fw-semibold" href="<?= e(url('design/' . $d['id'])) ?>"><?= e($d['number']) ?></a></td>
      <td><?= e($d['title']) ?><div class="small text-body-secondary"><?= e(DC::TYPES[$d['design_type']] ?? '') ?><?= $d['po_number'] ? ' · ' . e($d['po_number']) : '' ?></div></td>
      <td class="small"><?= e($d['customer_name']) ?></td><td class="small"><?= e($d['designer'] ?? '—') ?></td>
      <td><?= DC::badge($d['status']) ?></td>
      <td class="text-end <?= $over ? 'text-danger fw-semibold' : '' ?>"><?= (int) $d['revisions_count'] ?>/<?= (int) $d['max_revisions'] ?></td>
      <td class="small text-nowrap <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= $d['deadline'] ? e(format_date($d['deadline'], true)) : '—' ?></td>
      <td class="text-end small"><?= (float) $d['fee'] ? e(money($d['fee'])) : '—' ?></td>
    </tr>
  <?php endforeach; ?></tbody></table></div>
  <?php \App\Core\View::partial('pagination', ['p' => $p]); ?>
</div>
