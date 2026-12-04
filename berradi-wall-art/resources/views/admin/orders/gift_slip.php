<?php
/** Delivery slip (bon de livraison) + gift message card to cut out. Prices hidden when the customer asked. */
$hide = (int) ($o['gift_hide_prices'] ?? 0) === 1;
[$bn, $bs] = brand_parts();
$to = trim((string) ($o['recipient_name'] ?: $o['customer_name']));
?><!doctype html>
<html lang="<?= e(locale()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e(__('gift.slip')) ?> <?= e($o['order_number']) ?></title>
<style>
    body { font-family: "Inter", system-ui, sans-serif; color: #171717; background: #fff; margin: 0; padding: 24px; font-size: 13px; }
    .sheet { max-width: 780px; margin: 0 auto; }
    header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #171717; padding-bottom: 12px; margin-bottom: 16px; gap: 16px; }
    .brand { font-family: Georgia, serif; font-size: 22px; letter-spacing: .2em; } .brand small { display: block; font-size: 9px; letter-spacing: .5em; color: #8c7246; font-family: Arial, sans-serif; }
    h1 { font-size: 18px; margin: 0; } .muted { color: #6F6A62; }
    table { width: 100%; border-collapse: collapse; margin: 12px 0; }
    th, td { text-align: start; padding: 8px 6px; border-bottom: 1px solid #E5E1D8; vertical-align: top; }
    th { font-size: 11px; text-transform: uppercase; letter-spacing: .08em; color: #6F6A62; }
    .box { border: 1px solid #E5E1D8; padding: 12px; border-radius: 4px; }
    .card { margin-top: 36px; border: 1px dashed #8c7246; width: 148mm; min-height: 105mm; padding: 14mm 12mm; box-sizing: border-box; position: relative; page-break-inside: avoid; display: flex; flex-direction: column; justify-content: center; text-align: center; }
    .card .scissors { position: absolute; top: -10px; inset-inline-start: 10px; background: #fff; color: #8c7246; font-size: 12px; padding: 0 4px; }
    .card .to { font-family: Georgia, serif; font-size: 18px; margin-bottom: 8mm; }
    .card .msg { font-family: Georgia, serif; font-size: 16px; line-height: 1.6; white-space: pre-line; }
    .card .sign { margin-top: 10mm; font-size: 10px; letter-spacing: .3em; color: #8c7246; }
    .toolbar { text-align: end; margin-bottom: 12px; } .toolbar button { background: #171717; color: #fff; border: 0; padding: 8px 16px; cursor: pointer; }
    @media print { .toolbar { display: none; } body { padding: 0; } }
</style>
</head>
<body>
<div class="sheet">
    <div class="toolbar"><button type="button" data-print><?= e(__('orders.print')) ?></button></div>
    <header>
        <div class="brand"><?= e(mb_strtoupper($bn)) ?><?php if ($bs !== ''): ?><small><?= e(mb_strtoupper($bs)) ?></small><?php endif; ?></div>
        <div style="text-align:end"><h1><?= e(__('gift.slip')) ?></h1><div class="muted"><?= e($o['order_number']) ?> · <?= e(format_date($o['placed_at'])) ?></div></div>
    </header>
    <div class="box">
        <strong><?= e(__('orders.deliver_to')) ?></strong><br><?= e($to) ?><br>
        <span dir="ltr"><?= e((string) ($o['recipient_phone'] ?: $o['customer_phone'])) ?></span><br>
        <?= e($o['shipping_address']) ?><br><?= e($o['shipping_city']) ?> <?= e((string) $o['shipping_postal_code']) ?>
        <?php if (!empty($o['requested_delivery_date'])): ?><br><strong><?= e(__('gift.deliver_on', ['date' => format_date((string) $o['requested_delivery_date'])])) ?></strong><?php endif; ?>
    </div>
    <table>
        <thead><tr><th><?= e(__('orders.item')) ?></th><th><?= e(__('orders.qty')) ?></th><?php if (!$hide): ?><th style="text-align:end"><?= e(__('cart.total')) ?></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
            <tr><td><?= e($it['title']) ?><?= $it['width_cm'] ? ' <span class="muted">· ' . e(cm($it['width_cm']) . ' × ' . cm($it['height_cm']) . ' cm') . '</span>' : '' ?></td><td><?= (int) $it['quantity'] ?></td><?php if (!$hide): ?><td style="text-align:end"><?= e(money((string) $it['line_total'])) ?></td><?php endif; ?></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($hide): ?><p class="muted"><?= e(__('gift.slip_no_prices')) ?></p><?php elseif (\App\Helpers\Money::toCents((string) $o['balance_due']) > 0): ?><p><strong><?= e(__('admin.balance_due')) ?> : <?= e(money((string) $o['balance_due'])) ?></strong></p><?php endif; ?>
    <p class="muted"><?= e(__('gift.slip_thanks', ['brand' => brand()])) ?></p>

    <?php if (!empty($o['gift_message']) || !empty($o['is_gift'])): ?>
        <div class="card">
            <span class="scissors">✂ <?= e(__('gift.cut_here')) ?></span>
            <div class="to"><?= e(__('gift.card_for', ['name' => $to])) ?></div>
            <div class="msg" dir="auto"><?= e((string) ($o['gift_message'] ?: __('gift.card_default'))) ?></div>
            <div class="sign"><?= e(mb_strtoupper(brand())) ?></div>
        </div>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/print.js')) ?>"></script>
</body>
</html>
