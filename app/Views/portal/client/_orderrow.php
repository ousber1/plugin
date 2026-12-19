<?php
/** Ligne de commande dans les listes. Variable : $o */
use App\Services\Portal\Portal;

$idx = Portal::timelineIndex((string) $o['status']);
$pct = $o['status'] === 'cancelled' ? 0 : (int) round(($idx + 1) / count(Portal::TIMELINE) * 100);
$ico = match (true) { $o['status'] === 'cancelled' => 'bi-x-circle', $o['status'] === 'completed' => 'bi-check2-circle', $idx >= 4 => 'bi-box2-heart', $idx >= 3 => 'bi-gear-wide-connected', $idx >= 1 => 'bi-receipt', default => 'bi-send' };
?>
<a class="op-order" href="<?= e(url('client/orders/' . $o['tracking_token'])) ?>">
  <span class="ico"><i class="bi <?= $ico ?>"></i></span>
  <span class="min-w-0"><span class="t d-block"><?= e($o['title']) ?></span>
    <small class="op-muted"><?= e($o['number']) ?> · <?= e(format_date($o['created_at'])) ?></small>
    <span class="bar d-block"><span style="width:<?= $pct ?>%"></span></span></span>
  <span class="text-end"><span class="badge text-bg-<?= Portal::color((string) $o['status']) ?>"><?= e(Portal::label((string) $o['status'])) ?></span>
    <?php if (!empty($o['quote_total'])): ?><small class="d-block fw-semibold mt-1"><?= e(Portal::money((float) $o['quote_total'])) ?></small><?php endif; ?></span>
</a>
