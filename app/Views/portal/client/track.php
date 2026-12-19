<?php
/** Suivi public (QR code) : étape et dates seulement. */
use App\Services\Portal\Portal;

$idx = Portal::timelineIndex((string) $r['status']);
$cancelled = $r['status'] === 'cancelled';
$icons = ['bi-send', 'bi-receipt', 'bi-check2-square', 'bi-gear-wide-connected', 'bi-box2-heart', 'bi-flag'];
?>
<div class="op-auth" style="max-width:46rem">
  <div class="op-card">
    <div class="text-center"><div class="op-muted small"><?= e(t('op.tracking')) ?></div><h1 class="h3 fw-bold"><?= e($r['number']) ?></h1>
      <span class="op-status text-bg-<?= Portal::color((string) $r['status']) ?>"><?= e(Portal::label((string) $r['status'])) ?></span></div>
    <div class="op-timeline <?= $cancelled ? 'op-cancel' : '' ?> mt-4">
      <?php foreach (array_keys(Portal::TIMELINE) as $i => $k): ?><div class="op-step <?= !$cancelled && $i < $idx ? 'done' : (!$cancelled && $i === $idx ? 'now' : '') ?>"><i class="bi <?= $icons[$i] ?>"></i><?= e(t('op.tl.' . $k)) ?></div><?php endforeach; ?>
    </div>
    <ul class="op-events mt-3"><?php foreach (array_reverse($history) as $h): ?><li><strong class="small d-block"><?= e(Portal::label((string) $h['to_status'])) ?></strong><time><?= e(format_date($h['created_at'], true)) ?></time></li><?php endforeach; ?></ul>
    <div class="text-center mt-2"><?php if ($own): ?><a class="btn op-btn-brand" href="<?= e(url('client/orders/' . $token)) ?>"><?= e(t('op.open_order')) ?></a>
      <?php else: ?><p class="small op-muted"><?= e(t('op.track_login')) ?></p><a class="btn btn-outline-secondary" href="<?= e(url('client/login')) ?>"><?= e(t('op.login')) ?></a><?php endif; ?></div>
  </div>
</div>
