<?php /** Liste des bons de livraison. Variables : $rows, $p, $status, $q, $counts, $statuses */
$tabs = ['open' => 'À livrer', 'ready' => 'Préparés', 'in_delivery' => 'En livraison', 'delivered' => 'Livrés', 'cancelled' => 'Annulés', 'all' => 'Tous']; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-truck"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Établissez un bon depuis une facture, un ticket, un bon de commande ou un ordre de production (bouton « Bon de livraison »), ou saisissez-le à la main. Scannez le QR d'un bon pour l'ouvrir.</p></div>
  <?php if (can('deliveries.manage')): ?><a class="btn btn-dark" href="<?= e(url('deliveries/create')) ?>"><i class="bi bi-plus-lg"></i> Nouveau bon manuel</a><?php endif; ?>
</div>
<div class="row g-3 mb-3">
  <div class="col-4"><div class="card card-body h-100"><div class="small text-body-secondary">Préparés</div><div class="fs-3 fw-bold"><?= (int) $counts['ready'] ?></div></div></div>
  <div class="col-4"><div class="card card-body h-100"><div class="small text-body-secondary">En livraison</div><div class="fs-3 fw-bold text-primary"><?= (int) $counts['in_delivery'] ?></div></div></div>
  <div class="col-4"><div class="card card-body h-100"><div class="small text-body-secondary">Livrés aujourd'hui</div><div class="fs-3 fw-bold text-success"><?= (int) $counts['today'] ?></div></div></div>
</div>
<form class="card card-body mb-3" method="get" action="<?= e(url('deliveries')) ?>"><?= route_field('deliveries') ?>
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <div class="btn-group flex-wrap" role="group"><?php foreach ($tabs as $k => $label): ?><a class="btn btn-sm <?= $status === $k ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('deliveries', ['status' => $k] + ($q !== '' ? ['q' => $q] : []))) ?>"><?= e($label) ?></a><?php endforeach; ?></div>
    <div class="input-group ms-auto" style="max-width:24rem"><span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
      <input type="search" class="form-control" name="q" value="<?= e($q) ?>" placeholder="N° BL-, client, destinataire, QR…" autofocus aria-label="Rechercher"><button class="btn btn-dark">OK</button></div>
  </div>
</form>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Numéro</th><th>Client</th><th>Date</th><th>Livraison</th><th class="text-center">Lignes</th><th>Statut</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="6"><div class="hoc-empty"><i class="bi bi-truck"></i>Aucun bon de livraison.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): [$sl, $sc] = $statuses[$r['status']]; ?>
    <tr>
      <td class="text-nowrap"><a class="fw-semibold" href="<?= e(url('deliveries/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td>
      <td><?= (int) $r['is_walk_in'] === 1 ? e($r['contact_name'] ?: 'Client comptoir') : e(\App\Services\CustomerService::displayName($r)) ?><div class="small text-body-secondary"><?= e($r['contact_phone'] ?? '') ?></div></td>
      <td class="text-nowrap"><?= e(format_date($r['delivery_date'])) ?></td>
      <td class="small"><?= e(mb_strimwidth((string) $r['address'], 0, 60, '…')) ?><?= $r['status'] === 'delivered' ? '<div class="text-success">Reçu par ' . e($r['recipient_name']) . '</div>' : '' ?></td>
      <td class="text-center"><?= (int) $r['lines_count'] ?></td>
      <td><span class="badge text-bg-<?= e($sc) ?>"><?= e($sl) ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
