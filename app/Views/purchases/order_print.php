<?php /** Bon de commande imprimable / PDF. Variables : $o, $lines */ ?>
<table style="width:100%" class="mb-3"><tr>
  <td style="vertical-align:top"><div class="small text-secondary">Commande n°</div><div class="fw-bold"><?= e($o['number']) ?></div>
    <div>Date : <?= e(format_date($o['order_date'])) ?></div><?= $o['expected_date'] ? '<div>Livraison souhaitée : <strong>' . e(format_date($o['expected_date'])) . '</strong></div>' : '' ?></td>
  <td style="vertical-align:top;width:45%"><div class="border rounded p-3"><div class="small text-secondary">Fournisseur</div><div class="fw-bold"><?= e($o['company'] ?: $o['supplier']) ?></div>
    <div><?= e(trim(($o['address'] ?? '') . ' ' . ($o['city'] ?? ''))) ?></div><div class="small"><?= e(implode(' · ', array_filter([$o['phone'], $o['email'], $o['ice'] ? 'ICE ' . $o['ice'] : null]))) ?></div></div></td>
</tr></table>
<table class="table table-sm table-bordered">
  <thead><tr><th>Désignation</th><th class="text-end">Quantité</th><th class="text-end">Prix unit. HT</th><th class="text-end">TVA</th><th class="text-end">Total HT</th></tr></thead><tbody>
  <?php foreach ($lines as $l): ?><tr><td><?= e($l['description']) ?></td><td class="text-end"><?= e(number_fr($l['quantity'], 3)) ?> <?= e($l['unit'] ?? '') ?></td>
    <td class="text-end"><?= e(money($l['unit_cost'])) ?></td><td class="text-end"><?= e(number_fr($l['tax_rate'], 0)) ?> %</td><td class="text-end"><?= e(money($l['line_total'])) ?></td></tr><?php endforeach; ?></tbody>
  <tfoot><tr><td colspan="4" class="text-end">Total HT</td><td class="text-end fw-semibold"><?= e(money($o['subtotal'])) ?></td></tr>
    <tr><td colspan="4" class="text-end">TVA</td><td class="text-end"><?= e(money($o['tax_total'])) ?></td></tr>
    <tr><td colspan="4" class="text-end fw-bold">Total TTC</td><td class="text-end fw-bold doc-accent"><?= e(money($o['total'])) ?></td></tr></tfoot></table>
<?php if ($o['notes']): ?><p class="small"><strong>Conditions :</strong> <?= nl2br(e($o['notes'])) ?></p><?php endif; ?>
<p class="small text-secondary mt-4">Merci de rappeler le n° de commande sur le bon de livraison et la facture.</p>
