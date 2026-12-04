<?php
/** Bouton « Lancer la production » / lien vers l'ordre existant. Variables : $type (quotation|sales-order|invoice|sale), $id */
if (!can('production.view')) { return; }
$col = ['quotation' => 'quotation_id', 'sales-order' => 'sales_order_id', 'invoice' => 'invoice_id', 'sale' => 'sale_id'][$type];
$po = \App\Core\Database::instance()->fetch("SELECT id, number, status FROM production_orders WHERE {$col} = ? AND deleted_at IS NULL AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [(int) $id]);
if ($po): ?>
  <a class="btn btn-outline-primary" href="<?= e(url('production/' . $po['id'])) ?>"><i class="bi bi-gear-wide-connected"></i> <?= e($po['number']) ?> · <?= e(status_map('production')[$po['status']][0] ?? '') ?></a>
<?php elseif (can('production.create') && ($allowed ?? true)): ?>
  <form method="post" action="<?= e(url('production/from/' . $type . '/' . (int) $id)) ?>" data-confirm="Créer un ordre de production à partir de ce document ?"><?= csrf_field() ?><button class="btn btn-outline-primary"><i class="bi bi-gear-wide-connected"></i> Lancer la production</button></form>
<?php endif;
