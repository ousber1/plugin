<?php
/**
 * Histogramme SVG accessible (sans bibliothèque). @var array $series liste de ['label' => string, 'value' => int]
 * @var string $chartLabel @var int $chartHeight
 */
$vals = array_map(static fn($s) => (int) $s['value'], $series);
$max = max(1, ...($vals ?: [1]));
$n = max(1, count($series));
$H = (int) ($chartHeight ?? 160);
$bw = 100 / $n;
$step = (int) max(1, ceil($n / 8));
?>
<figure class="qr-chart mb-0" role="img" aria-label="<?= e($chartLabel ?? '') ?>">
  <svg viewBox="0 0 100 <?= $H ?>" preserveAspectRatio="none" class="w-100" style="height:<?= $H ?>px">
    <?php foreach ([0.25, 0.5, 0.75] as $gl): ?><line x1="0" x2="100" y1="<?= round($H - 18 - ($H - 24) * $gl, 2) ?>" y2="<?= round($H - 18 - ($H - 24) * $gl, 2) ?>" class="qr-grid" vector-effect="non-scaling-stroke"/><?php endforeach; ?>
    <?php foreach ($series as $i => $s): $h = ($H - 24) * ((int) $s['value'] / $max); ?>
      <rect x="<?= round($i * $bw + $bw * 0.15, 3) ?>" y="<?= round($H - 18 - $h, 2) ?>" width="<?= round($bw * 0.7, 3) ?>" height="<?= round(max($h, (int) $s['value'] > 0 ? 1 : 0), 2) ?>" class="qr-bar"><title><?= e($s['label'] . ' : ' . (int) $s['value']) ?></title></rect>
    <?php endforeach; ?>
  </svg>
  <div class="qr-chart-x" style="grid-template-columns:repeat(<?= $n ?>,1fr)"><?php foreach ($series as $i => $s): ?><span><?= $i % $step === 0 ? e($s['label']) : '' ?></span><?php endforeach; ?></div>
  <figcaption class="visually-hidden"><?= e($chartLabel ?? '') ?> — max <?= $max ?></figcaption>
</figure>
