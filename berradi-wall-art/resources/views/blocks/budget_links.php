<?php
/** Block (v3.0): shop by budget — each budget opens the shop filtered by price. */
if (!app()->router()->has('shop.index')) {
    return;
}
$budgets = array_values(array_unique(array_filter(array_map('intval', preg_split('/[,;\s]+/', (string) $d['budgets']) ?: []), fn ($b) => $b > 0 && $b < 1000000)));
sort($budgets);
if ($budgets === []) {
    return;
}
$links = [];
$prev = 0;
foreach ($budgets as $b) {
    $links[] = ['label' => $prev === 0 ? __('pb.budget_under', ['amount' => money((string) $b)]) : __('pb.budget_between', ['min' => money((string) $prev), 'max' => money((string) $b)]),
        'url' => route('shop.index') . '?' . http_build_query(array_filter(['min' => $prev ?: null, 'max' => $b])), 'amount' => $b];
    $prev = $b;
}
$links[] = ['label' => __('pb.budget_over', ['amount' => money((string) $prev)]), 'url' => route('shop.index') . '?' . http_build_query(['min' => $prev]), 'amount' => null];
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-budgets is-<?= e($d['look']) ?>">
    <?php foreach ($links as $i => $l): ?>
        <a class="pb-budget" href="<?= e($l['url']) ?>"><i class="bi bi-<?= ['gift', 'gift-fill', 'stars', 'gem', 'award', 'trophy'][min($i, 5)] ?>" aria-hidden="true"></i><span><?= e($l['label']) ?></span></a>
    <?php endforeach; ?>
</div>
