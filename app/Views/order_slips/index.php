<?php /** Liste des bons de retrait. Variables : $rows, $p, $status, $q, $counts, $toCollect */
use App\Services\OrderSlipService;
$tabs = ['open' => 'À retirer', 'late' => 'En retard', 'collected' => 'Retirés', 'cancelled' => 'Annulés', 'all' => 'Tous']; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-bag-check"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Commandes en délai ou avec acompte. Scannez le QR du bon ou saisissez son code pour l'ouvrir. Pour établir un bon : ouvrez le ticket ou la facture › « Bon de retrait / acompte », ou créez un bon manuel.</p></div>
  <a class="btn btn-dark" href="<?= e(url('order-slips/create', ['manual' => 1])) ?>"><i class="bi bi-plus-lg"></i> Nouveau bon manuel</a>
</div>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">À retirer</div><div class="fs-3 fw-bold"><?= (int) $counts['open'] ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Prévus aujourd'hui</div><div class="fs-3 fw-bold"><?= (int) $counts['today'] ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100 <?= (int) $counts['late'] ? 'border-danger' : '' ?>"><div class="small text-body-secondary">En retard</div><div class="fs-3 fw-bold <?= (int) $counts['late'] ? 'text-danger' : '' ?>"><?= (int) $counts['late'] ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Soldes à encaisser au retrait</div><div class="fs-3 fw-bold"><?= e(money($toCollect)) ?></div></div></div>
</div>
<form class="card card-body mb-3" method="get" action="<?= e(url('order-slips')) ?>"><?= route_field('order-slips') ?>
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <div class="btn-group flex-wrap" role="group"><?php foreach ($tabs as $k => $label): ?><a class="btn btn-sm <?= $status === $k ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('order-slips', ['status' => $k] + ($q !== '' ? ['q' => $q] : []))) ?>"><?= e($label) ?></a><?php endforeach; ?></div>
    <div class="input-group ms-auto" style="max-width:24rem"><span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
      <input type="search" class="form-control" name="q" value="<?= e($q) ?>" placeholder="Réf. BR-, code, client, téléphone…" autofocus aria-label="Rechercher"><button class="btn btn-dark">OK</button></div>
  </div>
</form>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Référence</th><th>Client</th><th>Retrait prévu</th><th class="text-end">Total</th><th class="text-end">Acompte</th><th class="text-end">Reste à payer</th><th>Statut</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="7"><div class="hoc-empty"><i class="bi bi-bag"></i>Aucun bon.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): [$sl, $sc] = OrderSlipService::STATUSES[$r['status']]; $late = $r['status'] === 'open' && $r['expected_date'] && $r['expected_date'] < date('Y-m-d'); ?>
    <tr>
      <td class="text-nowrap"><a class="fw-semibold" href="<?= e(url('order-slips/' . $r['id'])) ?>"><?= e($r['number']) ?></a><div class="small text-body-secondary"><code><?= e($r['pickup_code']) ?></code> · <?= e($r['sale_number'] ?? $r['invoice_number'] ?? ((int) $r['is_manual'] ? 'Manuel' : '')) ?></div></td>
      <td><?= (int) $r['is_walk_in'] === 1 ? e($r['contact_name'] ?: 'Client comptoir') : e(\App\Services\CustomerService::displayName($r)) ?><div class="small text-body-secondary"><?= e($r['contact_phone'] ?? '') ?></div></td>
      <td class="text-nowrap <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= $r['expected_date'] ? e(format_date($r['expected_date'])) : '<span class="text-body-secondary">Dès que prêt</span>' ?><?= $late ? '<div class="small">En retard</div>' : '' ?></td>
      <td class="text-end text-nowrap"><?= e(money($r['total'])) ?></td>
      <td class="text-end text-nowrap"><?= e(money($r['deposit'])) ?></td>
      <td class="text-end text-nowrap fw-semibold <?= (float) $r['live_balance'] > 0.004 ? '' : 'text-success' ?>"><?= (float) $r['live_balance'] > 0.004 ? e(money($r['live_balance'])) : 'Payé' ?></td>
      <td><span class="badge text-bg-<?= e($sc) ?>"><?= e($sl) ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
