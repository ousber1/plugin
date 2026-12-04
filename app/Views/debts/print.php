<?php /** Balance âgée imprimable / PDF. Variables : $side, $rows, $totals, $asOf */
use App\Services\DebtService; ?>
<table class="table table-sm table-bordered">
  <thead><tr><th><?= $side === 'customers' ? 'Client' : 'Fournisseur' ?></th><th>Téléphone</th><?php foreach (DebtService::BUCKETS as $l): ?><th class="text-end"><?= e($l) ?></th><?php endforeach; ?><th class="text-end">Solde dû</th><th>Plus ancienne échéance</th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="9" class="text-center text-secondary">Aucun solde dû.</td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?> <span class="small text-secondary">(<?= e($r['code']) ?>)</span></td><td class="small"><?= e($r['phone'] ?? '') ?></td>
    <?php foreach (DebtService::BUCKETS as $k => $_): ?><td class="text-end"><?= $r[$k] > 0 ? e(money($r[$k], false)) : '' ?></td><?php endforeach; ?>
    <td class="text-end fw-bold"><?= e(money($r['balance'], false)) ?></td><td><?= e(format_date($r['oldest_due'])) ?></td></tr><?php endforeach; ?></tbody>
  <tfoot><tr class="fw-bold"><td colspan="2">Total (<?= count($rows) ?>)</td><?php foreach (DebtService::BUCKETS as $k => $_): ?><td class="text-end"><?= e(money($totals[$k], false)) ?></td><?php endforeach; ?><td class="text-end"><?= e(money($totals['balance'])) ?></td><td></td></tr></tfoot></table>
<p class="small text-secondary">Montants TTC en DH. Les règlements et avoirs sont imputés sur les pièces les plus anciennes ; l'ancienneté est calculée par rapport à l'échéance de chaque pièce.</p>
