<?php /** Éditeur de lignes d'achat (purchases.js). Variables : $lines, $freeLines (bool, défaut true) */
$freeLines ??= true;
$rates = [20, 14, 10, 7, 0];
$fmt = static fn($n, int $d) => $n === null || $n === '' ? '' : number_fr($n, $d); ?>
<div class="card mb-4" data-purchase-lines data-price-url="<?= e(url('purchases/price')) ?>">
  <div class="card-header d-flex flex-wrap gap-2 align-items-center">
    <span class="fw-semibold me-auto">Articles</span>
    <select class="form-select form-select-sm w-auto" data-add-type aria-label="Type d'article">
      <option value="material" data-url="<?= e(url('materials/lookup')) ?>">Matière première</option>
      <option value="product" data-url="<?= e(url('products/lookup')) ?>">Produit</option>
    </select>
    <div class="hoc-lookup" style="min-width:16rem" data-lookup="<?= e(url('materials/lookup')) ?>" data-add-lookup>
      <input class="form-control form-control-sm" type="search" placeholder="Rechercher et ajouter…" autocomplete="off" data-lookup-input aria-label="Rechercher un article"><input type="hidden" data-lookup-value></div>
    <?php if ($freeLines): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-add-free><i class="bi bi-plus-lg"></i> Ligne libre</button><?php endif; ?>
  </div>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th style="min-width:14rem">Désignation</th><th style="width:7rem">Qté</th><th style="width:9rem">Coût unit. HT</th><th style="width:6.5rem">TVA</th><th class="text-end" style="width:8rem">Total HT</th><th style="width:2.5rem"></th></tr></thead>
    <tbody data-lines-body>
    <?php foreach ($lines as $l): $type = $l['item_type'] ?? 'free'; ?>
      <tr data-line>
        <td><input type="hidden" name="item_type[]" value="<?= e($type) ?>"><input type="hidden" name="item_id[]" value="<?= (int) ($l['item_id'] ?? 0) ?>">
          <div class="input-group input-group-sm"><span class="input-group-text" title="<?= $type === 'material' ? 'Matière' : ($type === 'product' ? 'Produit' : 'Ligne libre') ?>"><i class="bi <?= $type === 'material' ? 'bi-layers' : ($type === 'product' ? 'bi-box' : 'bi-pencil') ?>"></i></span>
          <input class="form-control" name="description[]" value="<?= e($l['description'] ?? '') ?>" maxlength="255" required aria-label="Désignation"></div></td>
        <td><div class="input-group input-group-sm"><input class="form-control" name="quantity[]" inputmode="decimal" value="<?= e($fmt($l['quantity'] ?? 1, 3)) ?>" data-qty required aria-label="Quantité"><?php if (!empty($l['unit'])): ?><span class="input-group-text"><?= e($l['unit']) ?></span><?php endif; ?></div></td>
        <td><input class="form-control form-control-sm" name="unit_cost[]" inputmode="decimal" value="<?= e($fmt($l['unit_cost'] ?? 0, 4)) ?>" data-cost aria-label="Coût unitaire HT"></td>
        <td><select class="form-select form-select-sm" name="tax_rate[]" data-tax aria-label="TVA"><?php foreach ($rates as $r): ?><option value="<?= $r ?>" <?= (float) ($l['tax_rate'] ?? 20) == $r ? 'selected' : '' ?>><?= $r ?> %</option><?php endforeach; ?></select></td>
        <td class="text-end fw-semibold text-nowrap" data-line-total>—</td>
        <td><button type="button" class="btn btn-sm btn-link text-danger" data-remove aria-label="Retirer la ligne"><i class="bi bi-x-lg"></i></button></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot class="small">
      <tr data-empty-row class="<?= $lines ? 'd-none' : '' ?>"><td colspan="6"><div class="hoc-empty py-3"><i class="bi bi-cart"></i>Recherchez une matière ou un produit pour l'ajouter.</div></td></tr>
      <tr><td colspan="4" class="text-end">Total HT</td><td class="text-end fw-semibold text-nowrap" data-sum-ht>0,00</td><td></td></tr>
      <tr><td colspan="4" class="text-end">TVA</td><td class="text-end text-nowrap" data-sum-tax>0,00</td><td></td></tr>
      <tr class="fs-6"><td colspan="4" class="text-end fw-bold">Total TTC</td><td class="text-end fw-bold text-nowrap" data-sum-ttc>0,00</td><td></td></tr>
    </tfoot>
  </table></div>
</div>
<template data-line-template>
  <tr data-line>
    <td><input type="hidden" name="item_type[]"><input type="hidden" name="item_id[]" value="0">
      <div class="input-group input-group-sm"><span class="input-group-text"><i class="bi"></i></span><input class="form-control" name="description[]" maxlength="255" required aria-label="Désignation"></div></td>
    <td><div class="input-group input-group-sm"><input class="form-control" name="quantity[]" inputmode="decimal" value="1" data-qty required aria-label="Quantité"><span class="input-group-text d-none" data-unit></span></div></td>
    <td><input class="form-control form-control-sm" name="unit_cost[]" inputmode="decimal" value="0" data-cost aria-label="Coût unitaire HT"><div class="form-text small d-none" data-price-hint></div></td>
    <td><select class="form-select form-select-sm" name="tax_rate[]" data-tax aria-label="TVA"><?php foreach ($rates as $r): ?><option value="<?= $r ?>" <?= $r === 20 ? 'selected' : '' ?>><?= $r ?> %</option><?php endforeach; ?></select></td>
    <td class="text-end fw-semibold text-nowrap" data-line-total>—</td>
    <td><button type="button" class="btn btn-sm btn-link text-danger" data-remove aria-label="Retirer la ligne"><i class="bi bi-x-lg"></i></button></td>
  </tr>
</template>
