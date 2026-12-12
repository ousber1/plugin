<?php
/**
 * Bon de retrait / reçu d'acompte — A4 : exemplaire client + exemplaire agence, à découper.
 * Page autonome (navigateur et dompdf). Variables : $o, $customer, $ref, $qr, $creator, $forPdf, $title
 */
use App\Services\OrderSlipService;

$pdf = !empty($forPdf);
$logo = $pdf ? \App\Services\DocumentRenderer::dataUri((string) setting('business_logo', '')) : ((string) setting('business_logo', '') !== '' ? asset((string) setting('business_logo')) : '');
$docTitle = OrderSlipService::title($o);
$hasDeposit = (float) $o['deposit'] > 0.004;
$paidInFull = (float) $o['balance'] <= 0.004;
$who = (int) $customer['is_walk_in'] === 1 ? ($o['contact_name'] ?: 'Client comptoir') : \App\Services\CustomerService::displayName($customer);
$legal = implode(' · ', array_filter([
    setting('business_ice') ? 'ICE ' . setting('business_ice') : '', setting('business_rc') ? 'RC ' . setting('business_rc') : '',
    setting('business_if') ? 'IF ' . setting('business_if') : '']));
$contact = implode(' · ', array_filter([setting('business_phone') ? 'Tél. ' . setting('business_phone') : '', setting('business_whatsapp') ? 'WhatsApp ' . setting('business_whatsapp') : '', setting('business_email')]));
$font = $pdf ? "'DejaVu Sans', sans-serif" : "Inter, 'Segoe UI', system-ui, sans-serif";

$copy = static function (string $label) use ($o, $customer, $ref, $qr, $creator, $logo, $docTitle, $hasDeposit, $paidInFull, $who, $legal, $contact): string {
    ob_start(); ?>
  <div class="copy">
    <table class="w"><tr>
      <td class="brand">
        <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" class="logo"><br><?php endif; ?>
        <div class="bname"><?= e(setting('business_name')) ?></div>
        <div class="muted"><?= e(trim(setting('business_address') . ' ' . setting('business_city'))) ?></div>
        <div class="muted"><?= e($contact) ?></div>
      </td>
      <td class="head-right">
        <div class="label-copy"><?= e($label) ?></div>
        <div class="title"><?= e($docTitle) ?></div>
        <table class="ref-box"><tr>
          <td><div class="k">Référence</div><div class="ref"><?= e($o['number']) ?></div>
            <div class="k" style="margin-top:4px">Code de retrait</div><div class="code"><?= e(implode(' ', str_split($o['pickup_code'], 3))) ?></div></td>
          <?php if ($qr): ?><td class="qr"><img src="<?= e($qr) ?>" alt="QR <?= e($o['number']) ?>"></td><?php endif; ?>
        </tr></table>
      </td>
    </tr></table>

    <table class="w info"><tr>
      <td style="width:50%"><div class="k">Client</div><div class="v"><?= e($who) ?></div>
        <div class="muted"><?= e(implode(' · ', array_filter([$o['contact_phone'], (int) $customer['is_walk_in'] === 1 ? null : $customer['code']]))) ?></div></td>
      <td style="width:25%"><div class="k">Émis le</div><div class="v"><?= e(format_date($o['created_at'], true)) ?></div><div class="muted"><?= e($ref) ?></div></td>
      <td style="width:25%" class="pickup"><div class="k">Retrait prévu</div><div class="v big"><?= $o['expected_date'] ? e(format_date($o['expected_date'])) : 'Dès que prêt' ?></div>
        <?php if ($o['delay_reason']): ?><div class="muted"><?= e($o['delay_reason']) ?></div><?php endif; ?></td>
    </tr></table>

    <div class="k" style="margin-top:6px">Travaux commandés</div>
    <div class="work"><?= nl2br(e(mb_strimwidth((string) $o['description'], 0, 900, '…'))) ?></div>

    <table class="w amounts"><tr>
      <td><div class="k">Prix total TTC</div><div class="amt"><?= e(money($o['total'])) ?></div></td>
      <td><div class="k">Acompte versé</div><div class="amt"><?= e(money($o['deposit'])) ?></div></td>
      <td class="due<?= $paidInFull ? ' paid' : '' ?>"><div class="k"><?= $paidInFull ? 'Payé intégralement' : 'Reste à payer au retrait' ?></div><div class="amt"><?= e(money($o['balance'])) ?></div></td>
    </tr></table>
    <?php if ($hasDeposit): ?><div class="muted words">Acompte reçu : <?= e(amount_in_words((float) $o['deposit'])) ?>.</div><?php endif; ?>

    <table class="w foot"><tr>
      <td class="terms"><?= e((string) setting('order_slip_terms', '')) ?></td>
      <td class="sign"><div class="k">Pour <?= e(setting('business_name')) ?></div><div class="muted"><?= e((string) $creator) ?></div></td>
      <td class="sign"><div class="k">Signature du client</div></td>
    </tr></table>
    <?php if ($legal): ?><div class="legal"><?= e($legal) ?></div><?php endif; ?>
  </div>
<?php return (string) ob_get_clean();
};
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<style>
  @page { size: A4; margin: 8mm; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: <?= $font ?>; color: #18181b; font-size: <?= $pdf ? '7.6pt' : '11.5px' ?>; background: <?= $pdf ? '#fff' : '#e4e4e7' ?>; }
  .sheet { width: 194mm; margin: <?= $pdf ? '0' : '14px auto' ?>; background: #fff; <?= $pdf ? '' : 'padding: 8mm; box-shadow: 0 2px 16px rgba(0,0,0,.08);' ?> }
  .w { width: 100%; border-collapse: collapse; }
  .w td { vertical-align: top; }
  .copy { border: 1.4px solid #0b0b0c; border-radius: 6px; padding: <?= $pdf ? '3mm 4mm' : '4mm 5mm' ?>; height: <?= $pdf ? '122mm' : '127mm' ?>; overflow: hidden; page-break-inside: avoid; position: relative; }
  .logo { max-height: <?= $pdf ? '11mm' : '15mm' ?>; max-width: 45mm; margin-bottom: 1mm; }
  .bname { font-weight: bold; font-size: 1.35em; }
  .muted { color: #52525b; font-size: .92em; }
  .head-right { text-align: right; width: 52%; }
  .label-copy { display: inline-block; background: #0b0b0c; color: #fff; font-size: .78em; letter-spacing: .08em; text-transform: uppercase; padding: 1px 7px; border-radius: 3px; }
  .title { font-weight: bold; font-size: 1.45em; letter-spacing: .02em; margin: 1.5mm 0; }
  .ref-box { margin-left: auto; border: 1.4px solid #ff3d00; border-radius: 5px; border-collapse: separate; }
  .ref-box td { padding: 1.5mm 2.5mm; text-align: left; vertical-align: middle; }
  .ref { font-weight: bold; font-size: 1.55em; color: #ff3d00; letter-spacing: .02em; }
  .code { font-weight: bold; font-size: 1.25em; font-family: 'DejaVu Sans Mono', 'Courier New', monospace; letter-spacing: .12em; }
  .qr img { width: <?= $pdf ? '17mm' : '21mm' ?>; height: <?= $pdf ? '17mm' : '21mm' ?>; display: block; }
  .k { font-size: .76em; text-transform: uppercase; letter-spacing: .07em; color: #71717a; font-weight: bold; }
  .v { font-weight: bold; font-size: 1.08em; }
  .big { font-size: 1.25em; }
  .info { margin-top: <?= $pdf ? '2mm' : '3mm' ?>; border-top: 1px solid #d4d4d8; border-bottom: 1px solid #d4d4d8; }
  .info td { padding: 2mm 2mm 2mm 0; }
  .pickup .v { color: #0b0b0c; }
  .work { border: 1px solid #e4e4e7; background: #fafafa; border-radius: 4px; padding: 2mm 2.5mm; margin-top: 1mm; height: <?= $pdf ? '12mm' : '17mm' ?>; overflow: hidden; line-height: 1.3; }
  .amounts { margin-top: <?= $pdf ? '2mm' : '3mm' ?>; border-collapse: separate; border-spacing: 0; }
  .amounts td + td { border-left: 0 !important; }
  .amounts td { border: 1px solid #d4d4d8; border-radius: 5px; padding: 2mm 3mm; width: 33.3%; }
  .amt { font-weight: bold; font-size: 1.45em; }
  .due { background: #0b0b0c; border-color: #0b0b0c !important; }
  .due .k { color: #fdba74; } .due .amt { color: #fff; font-size: 1.6em; }
  .due.paid { background: #067647; border-color: #067647 !important; } .due.paid .k { color: #bbf7d0; }
  .words { margin-top: 1.5mm; font-style: italic; }
  .foot { margin-top: <?= $pdf ? '2mm' : '3mm' ?>; }
  .terms { font-size: <?= $pdf ? '.78em' : '.82em' ?>; color: #52525b; width: 50%; padding-right: 3mm; line-height: 1.35; }
  .sign { width: 25%; border: 1px dashed #a1a1aa; border-radius: 4px; height: <?= $pdf ? '13mm' : '17mm' ?>; padding: 1.5mm 2mm; }
  .sign + .sign { border-left: 0; }
  .legal { position: absolute; bottom: 2mm; left: 5mm; right: 5mm; text-align: center; font-size: .75em; color: #a1a1aa; }
  .cut { text-align: center; color: #a1a1aa; font-size: .8em; margin: <?= $pdf ? '2.5mm' : '4mm' ?> 0; border-top: 1px dashed #a1a1aa; height: 0; line-height: 0; }
  .cut span { background: #fff; padding: 0 3mm; }
  .toolbar { text-align: center; margin: 12px; font-family: system-ui, sans-serif; }
  .toolbar a, .toolbar button { display: inline-block; padding: 6px 12px; margin: 0 3px; border-radius: 6px; border: 1px solid #999; background: #fff; color: #000; text-decoration: none; font-size: 13px; cursor: pointer; }
  .toolbar .primary { background: #0b0b0c; color: #fff; border-color: #0b0b0c; }
  @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; box-shadow: none; width: auto; } .toolbar { display: none; } }
</style></head>
<body>
<?php if (!$pdf): ?><div class="toolbar">
  <button class="primary" onclick="window.print()">Imprimer (A4, 2 exemplaires)</button>
  <a href="<?= e(url('order-slips/' . $o['id'] . '/print', ['format' => 'pdf'])) ?>">Télécharger le PDF</a>
  <a href="<?= e(url('order-slips/' . $o['id'] . '/ticket')) ?>">Ticket 80 mm</a>
  <a href="<?= e(url('order-slips/' . $o['id'])) ?>">Retour</a>
</div><?php endif; ?>
<div class="sheet">
  <?= $copy('Exemplaire client') ?>
  <div class="cut"><span>✂ découper ici</span></div>
  <?= $copy('Exemplaire agence') ?>
</div>
<?php if (!$pdf && \App\Core\Request::get('auto')): ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script><?php endif; ?>
</body></html>
