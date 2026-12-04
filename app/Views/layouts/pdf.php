<?php
/** Gabarit PDF (dompdf) des relevés et rapports : CSS autonome, aucune ressource externe. Variables : $content, $title, $docHeadRight, $landscape */
$logo = \App\Services\DocumentRenderer::dataUri((string) setting('business_logo', ''));
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><title><?= e($title ?? 'Document') ?></title>
<style>
  @page { margin: 12mm 11mm 16mm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: <?= !empty($landscape) ? '8.5' : '9' ?>pt; color: #18181b; }
  .head { width: 100%; border-bottom: 2.5px solid #0b0b0c; margin-bottom: 10px; padding-bottom: 6px; }
  .head td { vertical-align: top; border: 0; padding: 0; }
  .head img { max-height: 48px; max-width: 160px; }
  .doc-title { font-size: 15pt; font-weight: bold; }
  .doc-accent { color: #ff3d00; }
  table { border-collapse: collapse; }
  .table { width: 100%; margin-bottom: 10px; }
  .table th, .table td { border: 0.6px solid #d4d4d8; padding: 3px 4px; vertical-align: top; }
  .table thead th { background: #0b0b0c; color: #fff; font-weight: bold; text-align: left; }
  .table tfoot td, .table-light td, tr.table-light td { background: #f4f4f5; }
  .text-end { text-align: right; } .text-center { text-align: center; }
  th.text-end { text-align: right !important; }
  .fw-bold, .fw-semibold { font-weight: bold; } .small { font-size: 85%; }
  .text-secondary, .text-body-secondary { color: #71717a; } .text-danger { color: #b42318; } .text-success { color: #067647; }
  .border { border: 0.6px solid #d4d4d8; } .rounded { border-radius: 4px; } .p-3 { padding: 8px; } .mb-0 { margin-bottom: 0; } .mb-3, .mb-4 { margin-bottom: 10px; } .mt-4 { margin-top: 12px; }
  .no-print, form, .btn { display: none !important; }
  .kpis { width: 100%; margin-bottom: 10px; } .kpis td { border: 0.6px solid #d4d4d8; padding: 5px; width: 25%; }
  .kpis .v { font-size: 11pt; font-weight: bold; }
  h2, .h5 { font-size: 11pt; margin: 10px 0 5px; }
  .badge { font-size: 80%; padding: 1px 3px; border: 0.6px solid #a1a1aa; border-radius: 3px; }
</style></head>
<body>
<table class="head"><tr>
  <td><?php if ($logo): ?><img src="<?= $logo ?>" alt=""><br><?php endif; ?>
    <strong style="font-size:11pt"><?= e(setting('business_name')) ?></strong><br>
    <span class="text-secondary"><?= e(setting('business_activity')) ?></span><br>
    <?= e(trim(setting('business_address') . ' ' . setting('business_city'))) ?><br>
    <span class="small"><?= e(implode(' · ', array_filter([setting('business_phone') ? 'Tél. ' . setting('business_phone') : '', setting('business_email'),
        setting('business_ice') ? 'ICE ' . setting('business_ice') : '']))) ?></span></td>
  <td class="text-end"><?= $docHeadRight ?? '' ?></td>
</tr></table>
<?= $content ?>
</body></html>
