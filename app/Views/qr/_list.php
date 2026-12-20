<?php
/** Liste de répartition (appareils, OS, navigateurs…). @var array $items [['k','n']] @var string $prefix (clé de traduction facultative) */
$tot = max(1, array_sum(array_map(static fn($r) => (int) $r['n'], $items)));
?>
<?php if (!$items): ?><p class="text-body-secondary small mb-0"><?= e(t('qr.no_data')) ?></p><?php endif; ?>
<?php foreach ($items as $r): $lbl = !empty($prefix) && $r['k'] !== '—' ? t($prefix . $r['k']) : (string) $r['k']; ?>
  <div class="d-flex justify-content-between small"><span dir="auto"><?= e($lbl) ?></span><b><?= (int) $r['n'] ?> <span class="text-body-secondary fw-normal">(<?= round((int) $r['n'] / $tot * 100) ?> %)</span></b></div>
  <div class="progress mb-2" style="height:5px"><div class="progress-bar" style="width:<?= round((int) $r['n'] / $tot * 100) ?>%"></div></div>
<?php endforeach; ?>
