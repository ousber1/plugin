<?php
/** Bon de retrait / reçu d'acompte — ticket thermique 80 ou 58 mm. Variables : $o, $customer, $ref, $qr, $creator, $width, $title */
use App\Services\OrderSlipService;

$who = (int) $customer['is_walk_in'] === 1 ? ($o['contact_name'] ?: 'Client comptoir') : \App\Services\CustomerService::displayName($customer);
$logo = (string) setting('business_logo', '');
$paid = (float) $o['balance'] <= 0.004;
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<style>
  @page { size: <?= (int) $width ?>mm auto; margin: 0; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #e4e4e7; font-family: "DejaVu Sans Mono", "Courier New", monospace; color: #000; }
  .ticket { width: <?= (int) $width ?>mm; margin: 12px auto; background: #fff; padding: 4mm <?= $width === 58 ? 2 : 4 ?>mm; font-size: <?= $width === 58 ? 10 : 11.5 ?>px; line-height: 1.35; }
  <?php if ((int) $width === 80): ?>.ticket, .ticket * { font-weight: bold !important; }<?php endif; ?>
  .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }
  .logo { max-width: 70%; max-height: 20mm; filter: grayscale(1); }
  .title { font-size: 1.2em; margin: 1mm 0; }
  .ref { font-size: 1.6em; letter-spacing: .03em; }
  .code { font-size: 1.5em; letter-spacing: .25em; border: 2px solid #000; display: inline-block; padding: 1mm 3mm; margin: 1mm 0; }
  .qr { width: 26mm; height: 26mm; }
  hr { border: 0; border-top: 1px dashed #000; margin: 2mm 0; }
  table { width: 100%; border-collapse: collapse; } td { padding: .4mm 0; vertical-align: top; }
  .due td { font-size: 1.35em; border-top: 2px solid #000; padding-top: 1mm; }
  .work { white-space: pre-line; }
  .toolbar { text-align: center; margin: 10px; font-family: system-ui, sans-serif; }
  .toolbar button, .toolbar a { padding: 6px 12px; margin: 0 3px; border-radius: 6px; border: 1px solid #999; background: #fff; color: #000; text-decoration: none; font-size: 13px; cursor: pointer; }
  @media print { body { background: #fff; } .ticket { margin: 0; } .toolbar { display: none; } }
</style></head>
<body>
<div class="toolbar">
  <button onclick="window.print()">Imprimer</button>
  <a href="<?= e(url('order-slips/' . $o['id'] . '/ticket', ['w' => $width === 80 ? 58 : 80])) ?>"><?= $width === 80 ? '58 mm' : '80 mm' ?></a>
  <a href="<?= e(url('order-slips/' . $o['id'] . '/print')) ?>">A4</a>
  <a href="<?= e(url('order-slips/' . $o['id'])) ?>">Retour</a>
</div>
<div class="ticket">
  <div class="c">
    <?php if ($logo !== ''): ?><img class="logo" src="<?= e(asset($logo)) ?>" alt=""><br><?php endif; ?>
    <div class="b"><?= e(setting('business_name')) ?></div>
    <div><?= e(trim(setting('business_address') . ' ' . setting('business_city'))) ?></div>
    <?php if (setting('business_phone')): ?><div>Tél. <?= e(setting('business_phone')) ?></div><?php endif; ?>
  </div>
  <hr>
  <div class="c b title"><?= e(OrderSlipService::title($o)) ?></div>
  <div class="c b ref"><?= e($o['number']) ?></div>
  <div class="c">Code de retrait</div>
  <div class="c"><span class="code b"><?= e($o['pickup_code']) ?></span></div>
  <?php if ($qr): ?><div class="c"><img class="qr" src="<?= e($qr) ?>" alt=""></div><?php endif; ?>
  <hr>
  <table>
    <tr><td>Client</td><td class="r b"><?= e($who) ?></td></tr>
    <?php if ($o['contact_phone']): ?><tr><td>Tél.</td><td class="r"><?= e($o['contact_phone']) ?></td></tr><?php endif; ?>
    <tr><td>Émis le</td><td class="r"><?= e(format_date($o['created_at'], true)) ?></td></tr>
    <?php if ($ref): ?><tr><td>Pièce</td><td class="r"><?= e($ref) ?></td></tr><?php endif; ?>
    <tr><td class="b">Retrait prévu</td><td class="r b"><?= $o['expected_date'] ? e(format_date($o['expected_date'])) : 'Dès que prêt' ?></td></tr>
  </table>
  <?php if ($o['delay_reason']): ?><div><?= e($o['delay_reason']) ?></div><?php endif; ?>
  <hr>
  <div class="work"><?= e(mb_strimwidth((string) $o['description'], 0, 600, '…')) ?></div>
  <hr>
  <table>
    <tr><td>Prix total TTC</td><td class="r"><?= e(money($o['total'])) ?></td></tr>
    <tr><td>Acompte versé</td><td class="r"><?= e(money($o['deposit'])) ?></td></tr>
    <tr class="due"><td class="b"><?= $paid ? 'PAYÉ' : 'RESTE À PAYER' ?></td><td class="r b"><?= e(money($o['balance'])) ?></td></tr>
  </table>
  <hr>
  <div style="font-size:.88em"><?= e((string) setting('order_slip_terms', '')) ?></div>
  <hr>
  <div class="c">Présentez ce bon au retrait. Merci !</div>
</div>
<?php if (\App\Core\Request::get('auto')): ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script><?php endif; ?>
</body></html>
