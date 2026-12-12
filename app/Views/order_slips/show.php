<?php /** Bon de retrait. Variables : $o, $live, $customer, $sale, $invoice, $people */
use App\Services\OrderSlipService;
[$sl, $sc] = OrderSlipService::STATUSES[$o['status']];
$late = $o['status'] === 'open' && $o['expected_date'] && $o['expected_date'] < date('Y-m-d');
$changed = abs($live['balance'] - (float) $o['balance']) > 0.004;
$walkIn = (int) $customer['is_walk_in'] === 1;
$manual = (int) $o['is_manual'] === 1;
$methods = $manual ? OrderSlipService::methods() : []; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-bag-check"></i> <?= e($o['number']) ?> <span class="badge text-bg-<?= e($sc) ?> fs-6 align-middle"><?= e($sl) ?></span><?= $late ? ' <span class="badge text-bg-danger fs-6 align-middle">En retard</span>' : '' ?></h1>
    <div class="text-body-secondary"><?= e(OrderSlipService::title($o)) ?> · Code de retrait <code class="fs-6"><?= e($o['pickup_code']) ?></code>
      · <?= $manual ? '<span class="badge text-bg-light border">Bon manuel</span>' : '' ?><?= $sale ? 'Ticket <a href="' . e(url('sales/' . $sale['id'])) . '">' . e($sale['number']) . '</a>' : '' ?><?= $invoice ? 'Facture <a href="' . e(url('invoices/' . $invoice['id'])) . '">' . e($invoice['number']) . '</a>' : '' ?></div></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-dark" target="_blank" href="<?= e(url('order-slips/' . $o['id'] . '/print', ['auto' => 1])) ?>"><i class="bi bi-printer"></i> Imprimer A4</a>
    <a class="btn btn-outline-dark" target="hoc_receipt" href="<?= e(url('order-slips/' . $o['id'] . '/ticket', ['auto' => 1])) ?>"><i class="bi bi-receipt"></i> Ticket 80 mm</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('order-slips/' . $o['id'] . '/print', ['format' => 'pdf', 'download' => 1])) ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
    <?php $wa = $o['contact_phone'] ?: ($customer['whatsapp'] ?: $customer['phone']); if ($wa): ?>
      <a class="btn btn-outline-success" target="_blank" rel="noopener" href="<?= e(whatsapp_link($wa, 'Bonjour, votre commande ' . setting('business_name') . ' — bon ' . $o['number'] . ' (code ' . $o['pickup_code'] . ')'
        . ($o['expected_date'] ? ' sera prête le ' . format_date($o['expected_date']) : '') . '. Total ' . money($live['total']) . ', acompte ' . money($live['paid']) . ', reste à payer ' . money($live['balance']) . '. Merci !')) ?>"><i class="bi bi-whatsapp"></i> WhatsApp</a>
    <?php endif; ?>
  </div>
</div>
<?php if (\App\Core\Request::get('print')): ?>
  <div class="alert alert-success d-flex flex-wrap align-items-center gap-2"><i class="bi bi-check-circle"></i> Bon établi. Imprimez-le pour le client :
    <a class="btn btn-sm btn-dark" target="_blank" href="<?= e(url('order-slips/' . $o['id'] . '/print', ['auto' => 1])) ?>">A4</a>
    <a class="btn btn-sm btn-outline-dark" target="hoc_receipt" href="<?= e(url('order-slips/' . $o['id'] . '/ticket', ['auto' => 1])) ?>">Ticket</a></div>
<?php endif; ?>
<?php if ($o['status'] === 'cancelled'): ?><div class="alert alert-secondary">Annulé : <?= e($o['cancel_reason']) ?></div><?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="card card-body h-100"><div class="small text-body-secondary">Prix total TTC</div><div class="fs-3 fw-bold"><?= e(money($live['total'])) ?></div></div></div>
  <div class="col-md-4"><div class="card card-body h-100"><div class="small text-body-secondary">Déjà payé</div><div class="fs-3 fw-bold"><?= e(money($live['paid'])) ?></div>
    <div class="small text-body-secondary">Acompte à l'émission : <?= e(money($o['deposit'])) ?></div></div></div>
  <div class="col-md-4"><div class="card card-body h-100 <?= $live['balance'] > 0.004 ? 'text-bg-dark' : 'text-bg-success' ?>"><div class="small opacity-75">Reste à payer aujourd'hui</div><div class="fs-3 fw-bold"><?= e(money($live['balance'])) ?></div>
    <?php if ($changed): ?><div class="small opacity-75">Imprimé sur le bon : <?= e(money($o['balance'])) ?></div><?php endif; ?>
    <?php if ($manual && (float) $o['final_payment'] > 0): ?><div class="small opacity-75">Solde encaissé au retrait : <?= e(money($o['final_payment'])) ?></div><?php endif; ?>
    <?php if (!$manual && $live['balance'] > 0.004 && $o['status'] === 'open' && !$walkIn && can('payments.create')): ?>
      <a class="btn btn-sm btn-light mt-2 align-self-start" href="<?= e(url('payments/create', array_filter(['customer' => $o['customer_id'], 'sale' => $o['sale_id'], 'invoice' => $o['invoice_id']]))) ?>"><i class="bi bi-cash-coin"></i> Encaisser le solde</a><?php endif; ?>
  </div></div>
</div>

<div class="row g-4">
  <div class="col-xl-7">
    <div class="card mb-4"><div class="card-header fw-semibold">Travaux commandés</div><div class="card-body" style="white-space:pre-line"><?= e((string) $o['description']) ?></div></div>
    <?php if ($o['status'] === 'open'): ?>
      <div class="card mb-4 border-success"><div class="card-body">
        <form method="post" action="<?= e(url('order-slips/' . $o['id'] . '/collect')) ?>" class="row g-2 align-items-end"><?= csrf_field() ?>
          <div class="col-12 fw-semibold"><i class="bi bi-bag-check"></i> Retrait de la commande</div>
          <div class="col-md-7"><label class="form-label small" for="collected_name">Retirée par *</label><input class="form-control" id="collected_name" name="collected_name" required maxlength="150" value="<?= e($o['contact_name'] ?? '') ?>"></div>
          <div class="col-md-5"><button class="btn btn-success w-100"><i class="bi bi-check2-circle"></i> Commande retirée</button></div>
          <?php if ($manual && $live['balance'] > 0.004): ?>
            <div class="col-md-7"><label class="form-label small" for="settle_method_id">Encaisser le solde de <?= e(money($live['balance'])) ?></label>
              <select class="form-select" id="settle_method_id" name="settle_method_id">
                <?php foreach ($methods as $i => $m): ?><option value="<?= (int) $m['id'] ?>" <?= $i === 0 ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
                <?php if (!$walkIn): ?><option value="">Ne pas encaisser maintenant</option><?php endif; ?>
              </select></div>
            <?php if (!$walkIn): ?><div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="allow_unpaid" value="1" id="allow_unpaid"><label class="form-check-label small" for="allow_unpaid">Si « Ne pas encaisser » : remettre la commande avec un solde impayé</label></div></div><?php endif; ?>
          <?php elseif ($live['balance'] > 0.004): ?>
            <div class="col-12"><?php if ($walkIn): ?><div class="small text-danger">Client comptoir : encaissez le solde de <?= e(money($live['balance'])) ?> avant le retrait.</div>
            <?php else: ?><div class="form-check"><input class="form-check-input" type="checkbox" name="allow_unpaid" value="1" id="allow_unpaid"><label class="form-check-label small" for="allow_unpaid">Remettre la commande avec un solde impayé de <?= e(money($live['balance'])) ?> (reste au compte du client)</label></div><?php endif; ?></div>
          <?php endif; ?>
        </form>
      </div></div>
    <?php endif; ?>
  </div>
  <div class="col-xl-5">
    <div class="card mb-4"><div class="card-body"><dl class="row small mb-0">
      <dt class="col-5">Client</dt><dd class="col-7"><?= $walkIn ? 'Client comptoir' : '<a href="' . e(url('customers/' . $customer['id'])) . '">' . e(\App\Services\CustomerService::displayName($customer)) . '</a>' ?></dd>
      <dt class="col-5">Contact</dt><dd class="col-7"><?= e(trim(($o['contact_name'] ?? '') . ' ' . ($o['contact_phone'] ?? '')) ?: '—') ?></dd>
      <dt class="col-5">Retrait prévu</dt><dd class="col-7 <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= $o['expected_date'] ? e(format_date($o['expected_date'])) : 'Dès que prêt' ?></dd>
      <?php if ($o['delay_reason']): ?><dt class="col-5">Motif du délai</dt><dd class="col-7"><?= e($o['delay_reason']) ?></dd><?php endif; ?>
      <dt class="col-5">Établi</dt><dd class="col-7"><?= e(format_date($o['created_at'], true)) ?> · <?= e($people['creator'] ?? '') ?></dd>
      <?php if ($o['collected_at']): ?><dt class="col-5">Retiré</dt><dd class="col-7"><?= e(format_date($o['collected_at'], true)) ?> par <?= e($o['collected_name']) ?> (<?= e($people['collector'] ?? '') ?>)</dd><?php endif; ?>
      <?php if ($o['notes']): ?><dt class="col-5">Notes</dt><dd class="col-7" style="white-space:pre-line"><?= e($o['notes']) ?></dd><?php endif; ?>
    </dl></div></div>
    <?php if ($o['status'] === 'open' && can('pos.cancel')): ?>
      <div class="card"><div class="card-body"><form method="post" action="<?= e(url('order-slips/' . $o['id'] . '/cancel')) ?>" class="d-flex gap-2" data-confirm="<?= $manual ? 'Annuler ce bon ? L&#039;acompte encaissé reste en caisse (remboursement éventuel à faire en sortie de caisse).' : 'Annuler ce bon ? La vente et ses paiements ne sont pas modifiés.' ?>"><?= csrf_field() ?>
        <input class="form-control form-control-sm" name="reason" required maxlength="255" placeholder="Motif d'annulation du bon" aria-label="Motif"><button class="btn btn-sm btn-outline-danger text-nowrap">Annuler le bon</button></form></div></div>
    <?php endif; ?>
  </div>
</div>
