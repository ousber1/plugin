<?php
/** Détail d'une estimation. Variables : $e, $r, $customer, $quotation, $machine, $product */
use App\Services\CostCalculator;
$groups = ['material' => 'Matières', 'ink' => 'Encre / toner', 'machine' => 'Machine', 'finishing' => 'Finitions', 'labor' => 'Main d\'œuvre',
    'design' => 'Design', 'installation' => 'Installation', 'transport' => 'Transport', 'extra' => 'Divers'];
$byGroup = [];
foreach ($r['lines'] ?? [] as $l) { $byGroup[$l['group']][] = $l; }
$min = (int) $e['production_minutes'];
?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($e['title']) ?></h1>
    <p class="text-body-secondary mb-0">Calculateur <?= e(CostCalculator::CALCULATORS[$e['calculator']][0] ?? $e['calculator']) ?> · <?= e(format_date($e['created_at'], true)) ?><?= $customer ? ' · <a href="' . e(url('customers/' . $customer['id'])) . '">' . e(\App\Services\CustomerService::displayName($customer)) . '</a>' : '' ?></p></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-dark" href="<?= e(url('calculator/' . $e['calculator'], ['from' => $e['id']])) ?>"><i class="bi bi-pencil"></i> Recalculer / modifier</a>
    <button class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Imprimer</button>
    <form method="post" action="<?= e(url('calculator/estimates/' . $e['id'] . '/delete')) ?>" data-confirm="Supprimer cette estimation ?"><?= csrf_field() ?><button class="btn btn-outline-danger"><i class="bi bi-trash"></i></button></form>
  </div>
</div>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card"><div class="card-header fw-semibold d-flex justify-content-between"><span>Détail du coût de revient</span><span class="small text-body-secondary"><?= e($r['summary']['text'] ?? '') ?></span></div>
      <div class="card-body">
        <?php foreach ($byGroup as $g => $lines): ?>
          <div class="hoc-calc-group"><div class="hoc-calc-gh"><span><?= e($groups[$g] ?? $g) ?></span><span><?= e(money(array_sum(array_column($lines, 'amount')))) ?></span></div>
            <?php foreach ($lines as $l): ?><div class="hoc-calc-line"><div><?= e($l['label']) ?><?php if ($l['detail']): ?><small><?= e($l['detail']) ?></small><?php endif; ?></div><span><?= e(money($l['amount'])) ?></span></div><?php endforeach; ?>
          </div>
        <?php endforeach; ?>
        <?php if (!empty($r['warnings'])): ?><div class="alert alert-warning small mt-3 mb-0"><i class="bi bi-exclamation-triangle"></i> <?= implode('<br>', array_map('e', $r['warnings'])) ?></div><?php endif; ?>
      </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-body hoc-calc-totals">
      <div><span>Quantité</span><span><?= e(rtrim(rtrim(number_format((float) $e['quantity'], 3, ',', ' '), '0'), ',')) ?></span></div>
      <div><span>Coût de revient</span><strong><?= e(money($e['total_cost'])) ?></strong></div>
      <div><span>Coût unitaire</span><span><?= e(money($e['unit_cost'])) ?></span></div>
      <div><span>Marge sur prix</span><span><?= e(rtrim(rtrim(number_format((float) $e['margin_percent'], 2, ',', ''), '0'), ',')) ?> % · <?= e(money((float) $e['selling_price'] - (float) $e['total_cost'])) ?></span></div>
      <div class="hoc-calc-price"><span>Prix de vente HT</span><strong><?= e(money($e['selling_price'])) ?></strong></div>
      <div><span>Prix TTC</span><span><?= e(money($r['price_ttc'] ?? 0)) ?></span></div>
      <div><span>Temps estimé</span><span><?= $min ? e((intdiv($min, 60) ? intdiv($min, 60) . ' h ' : '') . ($min % 60) . ' min') : '—' ?></span></div>
      <?php if ($machine): ?><div><span>Machine</span><span><a href="<?= e(url('machines/' . $machine['id'])) ?>"><?= e($machine['name']) ?></a></span></div><?php endif; ?>
    </div></div>
    <div class="card mb-3"><div class="card-header fw-semibold">Devis</div><div class="card-body">
      <?php if ($quotation): ?>
        <p class="mb-0">Devis <a href="<?= e(url('quotations/' . $quotation['id'])) ?>"><?= e($quotation['number']) ?></a> <?= status_badge('quotation', $quotation['status']) ?></p>
      <?php elseif (can('quotations.create')): ?>
        <form method="post" action="<?= e(url('calculator/estimates/' . $e['id'] . '/quote')) ?>"><?= csrf_field() ?>
          <?php if (!$customer): ?><label class="form-label">Client</label>
            <div class="hoc-lookup mb-2" data-lookup="<?= e(url('customers/lookup')) ?>"><input class="form-control" data-lookup-input placeholder="Rechercher un client…"><input type="hidden" name="customer_id" data-lookup-value required></div><?php endif; ?>
          <button class="btn btn-accent w-100"><i class="bi bi-file-earmark-text"></i> Créer le devis (<?= e(money($e['selling_price'])) ?> HT)</button>
        </form>
      <?php else: ?><p class="text-body-secondary small mb-0">Aucun devis lié.</p><?php endif; ?>
    </div></div>
    <?php if (can('products.edit')): ?>
      <div class="card"><div class="card-header fw-semibold">Coût de revient d'un produit</div><div class="card-body">
        <?php if ($product): ?><p class="small mb-2">Produit lié : <a href="<?= e(url('products/' . $product['id'])) ?>"><?= e($product['name']) ?></a> (coût actuel <?= e(money($product['estimated_cost'])) ?>)</p><?php endif; ?>
        <form method="post" action="<?= e(url('calculator/estimates/' . $e['id'] . '/product')) ?>"><?= csrf_field() ?>
          <?php if (!$product): ?><div class="hoc-lookup mb-2" data-lookup="<?= e(url('products/lookup')) ?>"><input class="form-control" data-lookup-input placeholder="Rechercher un produit…"><input type="hidden" name="product_id" data-lookup-value required></div><?php endif; ?>
          <button class="btn btn-outline-dark w-100"><i class="bi bi-box-arrow-in-right"></i> Reporter <?= e(money($e['unit_cost'])) ?> / unité sur la fiche produit</button>
        </form>
      </div></div>
    <?php endif; ?>
  </div>
</div>
