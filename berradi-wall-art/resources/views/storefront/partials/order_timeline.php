<?php
/**
 * Order progress: 5 steps with icons, the date each step was reached, and what happens next.
 * Vars: $order, optional $history (status changes, oldest first).
 */
use App\Services\Sales\OrderStatus;
$reached = OrderStatus::milestone((string) $order['status']);
$cancelled = in_array($order['status'], [OrderStatus::CANCELLED, OrderStatus::RETURNED], true);
$history = $history ?? \App\Services\Sales\OrderService::history((int) $order['id']);
$steps = array_keys(OrderStatus::TIMELINE);
$icons = ['received' => 'bi-receipt', 'confirmed' => 'bi-telephone-inbound', 'production' => 'bi-brush', 'shipped' => 'bi-truck', 'delivered' => 'bi-house-heart'];
// date each step was first reached (a skipped step takes the date of the next one)
$dates = [0 => $order['placed_at'] ?? null];
foreach ($history as $h) {
    $m = OrderStatus::milestone((string) $h['to_status']);
    for ($i = 1; $i <= $m; $i++) {
        $dates[$i] ??= $h['created_at'];
    }
}
$pct = $reached <= 0 ? 0 : (int) round($reached / (count($steps) - 1) * 100);
$nextKey = $order['status'] === OrderStatus::AWAITING_ARTWORK_APPROVAL ? 'artwork' : ($steps[$reached] ?? 'received');
?>
<?php if ($cancelled): ?>
    <div class="alert alert-danger mb-0"><i class="bi bi-x-circle me-2"></i><?= e(OrderStatus::label((string) $order['status'])) ?></div>
<?php else: ?>
    <div class="order-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>" aria-label="<?= e(__('track.progress')) ?>">
        <span style="width: <?= $pct ?>%"></span>
    </div>
    <ol class="order-timeline">
        <?php foreach ($steps as $i => $step): ?>
            <li class="<?= $i < $reached ? 'done' : ($i === $reached ? 'current' : '') ?>">
                <span class="dot"><i class="bi <?= $i < $reached ? 'bi-check-lg' : $icons[$step] ?>"></i></span>
                <span class="lbl"><?= e(__('track.step_' . $step)) ?></span>
                <?php if ($i <= $reached && !empty($dates[$i])): ?><span class="when"><?= e(format_date((string) $dates[$i])) ?></span><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <div class="order-next">
        <i class="bi <?= $nextKey === 'artwork' ? 'bi-envelope-paper' : $icons[$nextKey] ?? 'bi-info-circle' ?>"></i>
        <div>
            <span class="small text-muted-bwa"><?= e(__('track.current_status')) ?> :</span> <strong><?= e(OrderStatus::label((string) $order['status'])) ?></strong>
            <p class="mb-0 small"><?= e(__('track.next_' . $nextKey)) ?></p>
        </div>
    </div>
<?php endif; ?>
