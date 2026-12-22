<?php
/** Modèles de cartes. @var array $rows @var array $usage */
$title = t('nfc.menu.templates');
$sub = t('nfc.templates_sub');
$icon = 'bi-grid';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
<?php foreach ($rows as $tp): $lay = $tp['layout']; $bg = '#1f3a93';
    foreach ($lay['pages'][0]['elements'] ?? [] as $el) { if (($el['type'] ?? '') === 'rect' && ($el['w'] ?? 0) >= ($lay['page']['w'] ?? 85) - 1) { $bg = $el['fill'] ?? $bg; break; } }
    $bg = preg_match('/^#[0-9a-f]{3,6}$/i', (string) $bg) ? $bg : '#1f3a93'; ?>
  <div class="col-sm-6 col-lg-4 col-xl-3"><div class="nfc-tpl<?= (int) $tp['is_active'] ? '' : ' opacity-50' ?>">
    <div class="sw" style="background:<?= e($bg) ?>;<?= in_array(strtolower($bg), ['#fff', '#ffffff'], true) ? 'color:#111;border:1px solid #ddd' : '' ?>"><?= e(nfc_name($tp)) ?></div>
    <b><?= e(nfc_name($tp)) ?></b>
    <small class="text-secondary"><?= e(t('nfc.route.' . $tp['route'])) ?> · <?= (float) $lay['page']['w'] ?>×<?= (float) $lay['page']['h'] ?> mm · <?= (int) $lay['page']['sides'] ?> <?= e(t('nfc.sides')) ?><?= (int) $tp['is_system'] ? ' · ' . e(t('nfc.system')) : '' ?></small>
    <small><?= e(t('nfc.used_n', ['n' => (int) ($usage[$tp['id']] ?? 0)])) ?></small>
    <div class="d-flex gap-2 mt-auto"><a class="btn btn-sm btn-outline-primary" target="_blank" href="<?= e(url('nfc/templates/' . $tp['id'] . '/preview')) ?>"><i class="bi bi-file-earmark-pdf"></i> <?= e(t('nfc.preview')) ?></a>
      <form method="post" action="<?= e(url('nfc/templates/' . $tp['id'] . '/toggle')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><?= e(t((int) $tp['is_active'] ? 'nfc.disable' : 'nfc.enable')) ?></button></form></div>
  </div></div>
<?php endforeach; ?>
</div>
<p class="small text-secondary mt-3"><?= e(t('nfc.templates_hint')) ?></p>
</div>
