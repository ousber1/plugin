<?php /** Statistiques (visites, vCard, clics). @var array $stats */ ?>
<div class="qr-kpis">
  <div class="qr-kpi" style="--k:#1f3a93"><small><?= e(t('nfc.st.visits')) ?></small><b><?= (int) $stats['visits'] ?></b></div>
  <div class="qr-kpi" style="--k:#0d6efd"><small><?= e(t('nfc.st.uniques')) ?></small><b><?= (int) $stats['uniques'] ?></b></div>
  <div class="qr-kpi" style="--k:#198754"><small><?= e(t('nfc.st.vcards')) ?></small><b><?= (int) $stats['vcards'] ?></b></div>
  <div class="qr-kpi" style="--k:#6f42c1"><small><?= e(t('nfc.st.clicks')) ?></small><b><?= (int) $stats['clicks'] ?></b></div>
</div>
<?php $max = max(1, ...array_map(static fn($d) => (int) $d['visits'], array_values($stats['daily']) ?: [['visits' => 0]])); ?>
<div class="d-flex align-items-end gap-1 mb-2" style="height:90px" role="img" aria-label="<?= e(t('nfc.st.visits')) ?>">
  <?php foreach ($stats['daily'] as $d => $r): ?><div title="<?= e($d . ' : ' . $r['visits']) ?>" style="flex:1;min-width:2px;background:#1f3a93;opacity:.8;border-radius:2px 2px 0 0;height:<?= max(2, (int) round((int) $r['visits'] / $max * 90)) ?>px"></div><?php endforeach; ?>
</div>
<div class="row g-3 small">
  <?php foreach (['devices' => 'nfc.st.devices', 'referrers' => 'nfc.st.referrers', 'buttons' => 'nfc.st.buttons'] as $key => $lab): ?>
    <div class="col-md-4"><b><?= e(t($lab)) ?></b>
      <?php if (!$stats[$key]): ?><div class="text-secondary">—</div><?php endif; ?>
      <?php foreach ($stats[$key] as $row): $k = (string) $row['k']; $n = (int) $row['n']; ?><div class="d-flex justify-content-between"><span><?= e($key === 'buttons' ? (t('nfc.btn.' . $k) !== 'nfc.btn.' . $k ? t('nfc.btn.' . $k) : (string) $k) : ((string) $k ?: '—')) ?></span><b><?= (int) $n ?></b></div><?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</div>
<p class="small text-secondary mt-2 mb-0"><i class="bi bi-info-circle"></i> <?= e(t('nfc.attribution_note')) ?><?= $stats['bots'] ? ' ' . e(t('nfc.bots_excluded', ['n' => $stats['bots']])) : '' ?></p>
