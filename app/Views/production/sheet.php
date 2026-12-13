<?php
/**
 * Fiche de suivi A5 d'un ordre de production : accompagne le travail dans l'atelier.
 * QR code → page de suivi (client) ; le personnel connecté y trouve un lien vers l'ordre.
 * Variables : $o, $customer, $items, $refs, $qr, $trackUrl, $forPdf, $title
 */
$pdf = !empty($forPdf);
$pri = \App\Services\ProductionService::PRIORITIES;
$font = $pdf ? "'DejaVu Sans', sans-serif" : "Inter, 'Segoe UI', system-ui, sans-serif";
$who = (int) $customer['is_walk_in'] === 1 ? 'Client comptoir' : (trim((string) $customer['company_name']) ?: $customer['name']);
$steps = ['design' => 'Design / BAT', 'production' => 'Impression / fabrication', 'finishing' => 'Finition', 'quality_control' => 'Contrôle qualité', 'ready' => 'Prêt', 'delivery' => 'Livré / retiré'];
$urgent = in_array($o['priority'], ['high', 'urgent'], true);
$qty = static fn($v) => number_fr($v, (float) $v == (int) $v ? 0 : 2);
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<style>
  @page { size: A5; margin: 7mm 8mm; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: <?= $font ?>; color: #18181b; font-size: <?= $pdf ? '7.4pt' : '10.5px' ?>; background: <?= $pdf ? '#fff' : '#e4e4e7' ?>; }
  .sheet { width: 132mm; margin: <?= $pdf ? '0' : '14px auto' ?>; background: #fff; <?= $pdf ? '' : 'padding: 7mm 8mm; width: 148mm; min-height: 210mm; box-shadow: 0 2px 16px rgba(0,0,0,.08);' ?> }
  .w { width: 100%; border-collapse: collapse; }
  .w td { vertical-align: top; }
  .k { font-size: .74em; text-transform: uppercase; letter-spacing: .07em; color: #71717a; font-weight: bold; }
  .muted { color: #52525b; }
  .band { background: #0b0b0c; color: #fff; padding: 2.2mm 3mm; border-radius: 4px; }
  .band .t { font-size: .8em; letter-spacing: .12em; text-transform: uppercase; opacity: .8; }
  .band .n { font-size: 2em; font-weight: bold; letter-spacing: .02em; }
  .urgent { display: inline-block; background: #ff3d00; color: #fff; font-weight: bold; padding: .5mm 2mm; border-radius: 3px; font-size: .9em; letter-spacing: .05em; }
  .qr img { width: 30mm; height: 30mm; display: block; margin-left: auto; }
  .box { border: 1px solid #d4d4d8; border-radius: 4px; padding: 2mm 2.5mm; }
  .big { font-size: 1.25em; font-weight: bold; }
  .gap { height: 2.5mm; }
  .items { width: 100%; border-collapse: collapse; }
  .items th { text-align: left; border-bottom: 1.4px solid #0b0b0c; padding: 1.2mm 1.5mm; font-size: .78em; text-transform: uppercase; letter-spacing: .04em; }
  .items td { border-bottom: 1px solid #e4e4e7; padding: 1.3mm 1.5mm; vertical-align: top; }
  .items .r { text-align: right; white-space: nowrap; }
  .chk { width: 3.6mm; height: 3.6mm; border: 1.2px solid #0b0b0c; display: inline-block; vertical-align: middle; }
  .steps { width: 100%; border-collapse: collapse; }
  .steps td { border: 1px solid #a1a1aa; padding: 1.6mm 2mm; height: 8.5mm; vertical-align: middle; }
  .steps .lbl { width: 42%; font-weight: bold; }
  .steps .sub { color: #a1a1aa; font-size: .8em; }
  .instr { white-space: pre-line; line-height: 1.3; }
  .foot { font-size: .8em; color: #71717a; margin-top: 2mm; }
  .toolbar { text-align: center; margin: 12px; font-family: system-ui, sans-serif; }
  .toolbar a, .toolbar button { display: inline-block; padding: 6px 12px; margin: 2px 3px; border-radius: 6px; border: 1px solid #999; background: #fff; color: #000; text-decoration: none; font-size: 13px; cursor: pointer; }
  .toolbar .primary { background: #0b0b0c; color: #fff; border-color: #0b0b0c; }
  @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; box-shadow: none; width: auto; min-height: 0; } .toolbar { display: none; } }
</style></head>
<body>
<?php if (!$pdf): ?><div class="toolbar">
  <button class="primary" onclick="window.print()">Imprimer (A5)</button>
  <a href="<?= e(url('production/' . $o['id'] . '/sheet', ['pdf' => 1])) ?>">PDF A5</a>
  <a href="<?= e(url('production/' . $o['id'])) ?>">Retour</a>
</div><?php endif; ?>
<div class="sheet">
  <table class="w"><tr>
    <td><div class="band"><div class="t">Fiche de suivi · <?= e(setting('business_name', 'HO CREATIVE')) ?></div><div class="n"><?= e($o['number']) ?></div></div>
      <div class="gap"></div>
      <?php if ($urgent): ?><span class="urgent"><?= e(mb_strtoupper($pri[$o['priority']][0])) ?></span> <?php endif; ?>
      <span class="big"><?= e($o['title']) ?></span>
      <?php if ($refs): ?><div class="muted"><?= e(implode(' · ', $refs)) ?></div><?php endif; ?></td>
    <td style="width:34mm;text-align:right;padding-left:3mm"><?php if ($qr): ?><div class="qr"><img src="<?= e($qr) ?>" alt="QR suivi"></div><?php endif; ?><div class="muted" style="font-size:.8em">Scan : suivi de la commande</div></td>
  </tr></table>
  <div class="gap"></div>
  <table class="w" style="border-collapse:separate;border-spacing:0"><tr>
    <td class="box" style="width:50%"><div class="k">Client</div><div class="big"><?= e($who) ?></div><div><?= e($customer['phone'] ?: ($customer['whatsapp'] ?? '')) ?></div></td>
    <td class="box" style="border-left:0"><div class="k">Échéance</div><div class="big"><?= $o['deadline'] ? e(format_date($o['deadline'], true)) : '—' ?></div>
      <div class="muted">Créé le <?= e(format_date($o['created_at'])) ?><?= !empty($o['assignee']) ? ' · ' . e($o['assignee']) : '' ?><?= !empty($o['machine_name']) ? ' · ' . e($o['machine_name']) : '' ?></div></td>
  </tr></table>
  <div class="gap"></div>
  <table class="items">
    <thead><tr><th style="width:5mm"></th><th>Travail</th><th>Dimensions</th><th class="r">Qté</th><th>Matière / finition</th></tr></thead>
    <tbody><?php foreach ($items as $it): ?>
      <tr><td><span class="chk"><?= $it['is_done'] ? '✓' : '' ?></span></td>
        <td><?= nl2br(e($it['description'])) ?><?= $it['notes'] ? '<div class="muted">' . e($it['notes']) . '</div>' : '' ?></td>
        <td style="white-space:nowrap"><?= $it['width'] && $it['height'] ? e(number_fr($it['width'], 1) . ' × ' . number_fr($it['height'], 1) . ' ' . ($it['dimension_unit'] ?: 'cm')) : '—' ?></td>
        <td class="r"><b><?= e($qty($it['quantity'])) ?></b> <?= e($it['unit_symbol'] ?? '') ?></td>
        <td><?= e(implode(' · ', array_filter([$it['material_name'] ?? '', $it['finishing'] ?? '']))) ?: '—' ?></td></tr>
    <?php endforeach; ?></tbody>
  </table>
  <?php if ($o['instructions']): ?><div class="gap"></div><div class="box"><div class="k">Instructions</div><div class="instr"><?= e($o['instructions']) ?></div></div><?php endif; ?>
  <div class="gap"></div>
  <div class="k" style="margin-bottom:1mm">Suivi atelier</div>
  <table class="steps">
    <tr><td class="lbl" style="background:#f4f4f5">Étape</td><td style="background:#f4f4f5" class="k">Date / heure</td><td style="background:#f4f4f5;width:22%" class="k">Visa</td></tr>
    <?php foreach ($steps as $code => $label): ?>
      <tr><td class="lbl"><span class="chk"></span> &nbsp;<?= e($label) ?></td><td><span class="sub">___ / ___ &nbsp; ___ h ___</span></td><td></td></tr>
    <?php endforeach; ?>
  </table>
  <div class="foot">Statut au moment de l'impression : <?= e(status_map('production')[$o['status']][0]) ?> · imprimé le <?= e(format_date(date('Y-m-d H:i:s'), true)) ?><br>Suivi en ligne : <?= e($trackUrl) ?></div>
</div>
<?php if (!$pdf && \App\Core\Request::get('auto')): ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script><?php endif; ?>
</body></html>
