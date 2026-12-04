<?php /** Relevé fournisseur (impression / PDF). Variables : $s, $from, $to, $st */
$kinds = ['invoice' => 'Facture', 'payment' => 'Règlement', 'return' => 'Retour']; ?>
<table style="width:100%" class="mb-3"><tr>
  <td style="vertical-align:top"><div class="doc-title">RELEVÉ FOURNISSEUR</div>
    <div>Période du <strong><?= e(format_date($from)) ?></strong> au <strong><?= e(format_date($to)) ?></strong></div>
    <div class="text-secondary small">Édité le <?= e(format_date(date('Y-m-d H:i:s'), true)) ?></div></td>
  <td style="vertical-align:top;width:45%"><div class="border rounded p-3"><div class="small text-secondary">Fournisseur <?= e($s['code']) ?></div>
    <div class="fw-bold"><?= e($s['company'] ?: $s['name']) ?></div><div><?= e(trim(($s['address'] ?? '') . ' ' . ($s['city'] ?? ''))) ?></div>
    <?php if ($s['ice']): ?><div class="small">ICE : <?= e($s['ice']) ?></div><?php endif; ?></div></td>
</tr></table>
<form method="get" class="no-print d-flex flex-wrap gap-2 align-items-end mb-3" action="<?= e(url('suppliers/' . $s['id'] . '/statement')) ?>"><?= route_field('suppliers/' . $s['id'] . '/statement') ?>
  <div><label class="form-label small mb-0" for="from">Du</label><input class="form-control form-control-sm" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div><label class="form-label small mb-0" for="to">Au</label><input class="form-control form-control-sm" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <button class="btn btn-sm btn-outline-dark">Afficher</button></form>
<table class="table table-sm table-bordered align-middle">
  <thead><tr><th style="width:80px">Date</th><th>Type</th><th>Pièce</th><th>Libellé</th><th class="text-end">Facturé</th><th class="text-end">Réglé / avoir</th><th class="text-end">Solde dû</th></tr></thead><tbody>
  <tr class="table-light"><td colspan="6" class="fw-semibold">Solde au <?= e(format_date($from)) ?></td><td class="text-end fw-semibold"><?= e(money($st['opening'])) ?></td></tr>
  <?php if (!$st['rows']): ?><tr><td colspan="7" class="text-center text-secondary">Aucune opération sur la période.</td></tr><?php endif; ?>
  <?php foreach ($st['rows'] as $r): ?><tr><td><?= e(format_date($r['d'])) ?></td><td><?= e($kinds[$r['kind']] ?? $r['kind']) ?></td><td><?= e($r['ref']) ?></td><td class="small"><?= e($r['label']) ?></td>
    <td class="text-end"><?= (float) $r['credit'] ? e(money($r['credit'])) : '' ?></td><td class="text-end"><?= (float) $r['debit'] ? e(money($r['debit'])) : '' ?></td><td class="text-end"><?= e(money($r['balance'])) ?></td></tr><?php endforeach; ?></tbody>
  <tfoot><tr class="fw-semibold"><td colspan="4" class="text-end">Totaux de la période</td><td class="text-end"><?= e(money($st['credit'])) ?></td><td class="text-end"><?= e(money($st['debit'])) ?></td><td></td></tr>
    <tr class="fw-bold"><td colspan="6" class="text-end">Solde au <?= e(format_date($to)) ?> <?= $st['closing'] > 0.004 ? '(dû au fournisseur)' : ($st['closing'] < -0.004 ? '(en notre faveur)' : '') ?></td><td class="text-end doc-accent"><?= e(money($st['closing'])) ?></td></tr></tfoot></table>
