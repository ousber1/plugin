<?php
/**
 * Bon de livraison — A4 ou A5, navigateur et dompdf.
 * Variables : $dn, $customer, $items, $refs, $qr, $trackUrl, $creator, $terms, $format (a4|a5), $forPdf, $title
 */
$pdf = !empty($forPdf);
$a5 = ($format ?? 'a4') === 'a5';
$logo = $pdf ? \App\Services\DocumentRenderer::dataUri((string) setting('business_logo', '')) : ((string) setting('business_logo', '') !== '' ? asset((string) setting('business_logo')) : '');
$walkIn = (int) $customer['is_walk_in'] === 1;
$who = $walkIn ? ($dn['contact_name'] ?: 'Client comptoir') : \App\Services\CustomerService::displayName($customer);
$legal = implode(' · ', array_filter([
    setting('business_ice') ? 'ICE ' . setting('business_ice') : '', setting('business_rc') ? 'RC ' . setting('business_rc') : '',
    setting('business_if') ? 'IF ' . setting('business_if') : '', setting('business_patente') ? 'Patente ' . setting('business_patente') : '']));
$contact = implode(' · ', array_filter([setting('business_phone') ? 'Tél. ' . setting('business_phone') : '', setting('business_email'), setting('business_website')]));
$addr = trim(implode(', ', array_filter([setting('business_address', ''), setting('business_city', '')])));
$font = $pdf ? "'DejaVu Sans', sans-serif" : "Inter, 'Segoe UI', system-ui, sans-serif";
$W = $a5 ? 128 : 190;          // largeur utile (mm)
$fs = $a5 ? ($pdf ? '7pt' : '10px') : ($pdf ? '8.6pt' : '12px');
$qty = static fn($v) => number_fr($v, (float) $v == (int) $v ? 0 : 3);
$total = array_sum(array_map(static fn($i) => (float) $i['quantity'], $items));
[$stLabel] = status_map('delivery')[$dn['status']];
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<style>
  @page { size: <?= $a5 ? 'A5' : 'A4' ?>; margin: <?= $a5 ? '8mm 10mm' : '10mm' ?>; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: <?= $font ?>; color: #18181b; font-size: <?= $fs ?>; background: <?= $pdf ? '#fff' : '#e4e4e7' ?>; }
  .sheet { width: <?= $W ?>mm; margin: <?= $pdf ? '0' : '14px auto' ?>; background: #fff; <?= $pdf ? '' : 'padding: ' . ($a5 ? '8mm 10mm' : '10mm') . '; box-shadow: 0 2px 16px rgba(0,0,0,.08); width: ' . ($W + ($a5 ? 20 : 20)) . 'mm;' ?> position: relative; }
  .w { width: 100%; border-collapse: collapse; }
  .w td { vertical-align: top; }
  .logo { max-height: <?= $a5 ? '12mm' : '17mm' ?>; max-width: 50mm; margin-bottom: 1mm; }
  .bname { font-weight: bold; font-size: 1.3em; }
  .muted { color: #52525b; }
  .small { font-size: .88em; }
  .title { font-weight: bold; font-size: <?= $a5 ? '1.55em' : '1.9em' ?>; letter-spacing: .03em; }
  .title span { color: #ff3d00; }
  .num { font-weight: bold; font-size: 1.35em; }
  .qr img { width: <?= $a5 ? '22mm' : '28mm' ?>; height: <?= $a5 ? '22mm' : '28mm' ?>; display: block; margin-left: auto; }
  .k { font-size: .76em; text-transform: uppercase; letter-spacing: .07em; color: #71717a; font-weight: bold; }
  .v { font-weight: bold; }
  .box { border: 1px solid #d4d4d8; border-radius: 5px; padding: <?= $a5 ? '2mm 2.5mm' : '3mm 4mm' ?>; }
  .gap { height: <?= $a5 ? '3mm' : '5mm' ?>; }
  .items { width: 100%; border-collapse: collapse; }
  .items th { background: #0b0b0c; color: #fff; text-align: left; padding: <?= $a5 ? '1.6mm 2mm' : '2.2mm 3mm' ?>; font-size: .82em; text-transform: uppercase; letter-spacing: .05em; }
  .items td { border-bottom: 1px solid #e4e4e7; padding: <?= $a5 ? '1.6mm 2mm' : '2.2mm 3mm' ?>; vertical-align: top; }
  .items .r { text-align: right; white-space: nowrap; }
  .items tfoot td { font-weight: bold; border-bottom: 0; border-top: 1.5px solid #0b0b0c; }
  .status { display: inline-block; border: 1.4px solid #0b0b0c; border-radius: 4px; padding: 0 6px; font-weight: bold; font-size: .85em; text-transform: uppercase; letter-spacing: .05em; }
  .status.delivered { border-color: #067647; color: #067647; }
  .status.cancelled { border-color: #b42318; color: #b42318; }
  .terms { font-size: .82em; color: #52525b; line-height: 1.35; }
  .sign td { width: 50%; border: 1px dashed #a1a1aa; border-radius: 4px; height: <?= $a5 ? '20mm' : '28mm' ?>; padding: 2mm 3mm; }
  .sign td + td { border-left: 0; }
  .legal { text-align: center; font-size: .78em; color: #a1a1aa; margin-top: 3mm; }
  .cancelled-mark { position: absolute; top: 40%; left: 0; right: 0; text-align: center; font-size: 4em; font-weight: bold; color: rgba(180,35,24,.18); transform: rotate(-18deg); }
  .toolbar { text-align: center; margin: 12px; font-family: system-ui, sans-serif; }
  .toolbar a, .toolbar button { display: inline-block; padding: 6px 12px; margin: 2px 3px; border-radius: 6px; border: 1px solid #999; background: #fff; color: #000; text-decoration: none; font-size: 13px; cursor: pointer; }
  .toolbar .primary { background: #0b0b0c; color: #fff; border-color: #0b0b0c; }
  .toolbar .on { border-color: #0b0b0c; font-weight: bold; }
  @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; box-shadow: none; width: auto; } .toolbar { display: none; } }
</style></head>
<body>
<?php if (!$pdf): ?><div class="toolbar">
  <button class="primary" onclick="window.print()">Imprimer (<?= $a5 ? 'A5' : 'A4' ?>)</button>
  <a class="<?= $a5 ? '' : 'on' ?>" href="<?= e(url('deliveries/' . $dn['id'] . '/print', ['format' => 'a4'])) ?>">Format A4</a>
  <a class="<?= $a5 ? 'on' : '' ?>" href="<?= e(url('deliveries/' . $dn['id'] . '/print', ['format' => 'a5'])) ?>">Format A5</a>
  <a href="<?= e(url('deliveries/' . $dn['id'] . '/print', ['format' => $a5 ? 'a5' : 'a4', 'pdf' => 1])) ?>">PDF</a>
  <a href="<?= e(url('deliveries/' . $dn['id'])) ?>">Retour</a>
</div><?php endif; ?>
<div class="sheet">
  <?php if ($dn['status'] === 'cancelled'): ?><div class="cancelled-mark">ANNULÉ</div><?php endif; ?>
  <table class="w"><tr>
    <td style="width:55%"><?php if ($logo): ?><img class="logo" src="<?= e($logo) ?>" alt=""><br><?php endif; ?>
      <div class="bname"><?= e(setting('business_name', 'HO CREATIVE')) ?></div>
      <?php if ($addr): ?><div class="muted small"><?= e($addr) ?></div><?php endif; ?>
      <?php if ($contact): ?><div class="muted small"><?= e($contact) ?></div><?php endif; ?></td>
    <td style="text-align:right"><?php if ($qr): ?><div class="qr"><img src="<?= e($qr) ?>" alt="QR suivi"></div><div class="small muted">Scannez pour suivre la livraison</div><?php endif; ?></td>
  </tr></table>
  <div class="gap"></div>
  <table class="w"><tr>
    <td><div class="title">BON DE <span>LIVRAISON</span></div>
      <div class="num"><?= e($dn['number']) ?></div>
      <div class="small muted">Date : <?= e(format_date($dn['delivery_date'])) ?><?= $refs ? ' · ' . e(implode(' · ', $refs)) : '' ?></div>
      <div style="margin-top:1mm"><span class="status <?= e($dn['status']) ?>"><?= e($stLabel) ?></span></div></td>
    <td style="width:<?= $a5 ? '52%' : '45%' ?>"><div class="box">
      <div class="k">Client / destinataire</div>
      <div class="v"><?= e($who) ?></div>
      <?php if (!$walkIn && $dn['contact_name'] && $dn['contact_name'] !== $who): ?><div>À l'attention de <?= e($dn['contact_name']) ?></div><?php endif; ?>
      <?php if ($dn['address']): ?><div><?= e($dn['address']) ?></div><?php endif; ?>
      <?php if ($dn['contact_phone']): ?><div>Tél. <?= e($dn['contact_phone']) ?></div><?php endif; ?>
      <?php if (!$walkIn && !empty($customer['ice'])): ?><div class="small muted">ICE <?= e($customer['ice']) ?></div><?php endif; ?>
    </div></td>
  </tr></table>
  <div class="gap"></div>
  <table class="items">
    <thead><tr><th style="width:6%">#</th><th>Désignation</th><?php if (!$a5): ?><th style="width:18%">Dimensions</th><?php endif; ?><th class="r" style="width:<?= $a5 ? '20%' : '14%' ?>">Commandé</th><th class="r" style="width:<?= $a5 ? '18%' : '14%' ?>">Livré</th></tr></thead>
    <tbody><?php foreach ($items as $i => $it): ?>
      <tr><td><?= $i + 1 ?></td><td><?= nl2br(e($it['description'])) ?><?= $a5 && $it['dimensions'] ? '<div class="small muted">' . e($it['dimensions']) . '</div>' : '' ?></td>
        <?php if (!$a5): ?><td><?= e($it['dimensions'] ?? '—') ?></td><?php endif; ?>
        <td class="r muted"><?= $it['ordered_quantity'] !== null ? e($qty($it['ordered_quantity'])) : '—' ?></td>
        <td class="r v"><?= e($qty($it['quantity'])) ?> <?= e($it['unit'] ?? '') ?></td></tr>
    <?php endforeach; ?></tbody>
    <tfoot><tr><td colspan="<?= $a5 ? 3 : 4 ?>">Total des articles livrés</td><td class="r"><?= e($qty($total)) ?></td></tr></tfoot>
  </table>
  <?php if ($dn['notes']): ?><div class="gap"></div><div class="box"><div class="k">Observations</div><div style="white-space:pre-line"><?= e($dn['notes']) ?></div></div><?php endif; ?>
  <div class="gap"></div>
  <table class="w"><tr>
    <td style="width:50%;padding-right:3mm"><div class="k">Livraison</div>
      <div>Livreur : <?= e($dn['driver_name'] ?: '................................') ?></div>
      <div>Établi par : <?= e((string) $creator) ?></div>
      <?php if ($dn['status'] === 'delivered'): ?><div class="v" style="color:#067647">Reçu par <?= e($dn['recipient_name']) ?> le <?= e(format_date($dn['delivered_at'], true)) ?></div><?php endif; ?></td>
    <td class="terms"><?= e($terms) ?></td>
  </tr></table>
  <div class="gap"></div>
  <table class="w sign" style="border-collapse:separate;border-spacing:0"><tr>
    <td><div class="k">Pour <?= e(setting('business_name', 'HO CREATIVE')) ?></div><div class="small muted">Cachet et signature</div></td>
    <td><div class="k">Réception client</div><div class="small muted">Nom, date, signature<?= $walkIn ? '' : ' et cachet' ?> — « Reçu conforme »</div></td>
  </tr></table>
  <?php if ($legal): ?><div class="legal"><?= e($legal) ?></div><?php endif; ?>
</div>
<?php if (!$pdf && \App\Core\Request::get('auto')): ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script><?php endif; ?>
</body></html>
