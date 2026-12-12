<?php
/** Block: gift finder — recipient, occasion and budget lead to the matching products of the shop. */
$menu = \App\Services\Catalog\Navigation::menu();
if (!app()->router()->has('shop.index') || ($menu['recipients'] === [] && $menu['occasions'] === [])) {
    return;
}
$budgets = array_values(array_filter(array_map('intval', preg_split('/[,;\s]+/', (string) $d['budgets']) ?: []), fn ($b) => $b > 0 && $b < 1000000));
?>
<div class="pb-finder">
    <?php if ($d['title'] !== ''): ?><h2 class="section-title mb-2"><?= e($d['title']) ?></h2><?php endif; ?>
    <?php if ($d['text'] !== ''): ?><p class="pb-lead mb-4"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
    <form method="get" action="<?= e(route('shop.index')) ?>" class="pb-finder-form">
        <?php if ($menu['recipients'] !== []): ?>
            <label><span><?= e(__('pb.finder_for')) ?></span>
                <select class="form-select" name="for"><option value=""><?= e(__('pb.finder_anyone')) ?></option><?php foreach ($menu['recipients'] as $r): ?><option value="<?= e($r['slug']) ?>"><?= e($r['name']) ?></option><?php endforeach; ?></select>
            </label>
        <?php endif; ?>
        <?php if ($menu['occasions'] !== []): ?>
            <label><span><?= e(__('pb.finder_occasion')) ?></span>
                <select class="form-select" name="occasion"><option value=""><?= e(__('pb.finder_any_occasion')) ?></option><?php foreach ($menu['occasions'] as $o): ?><option value="<?= e($o['slug']) ?>"><?= e($o['name']) ?></option><?php endforeach; ?></select>
            </label>
        <?php endif; ?>
        <?php if ($budgets !== []): ?>
            <label><span><?= e(__('pb.finder_budget')) ?></span>
                <select class="form-select" name="max"><option value=""><?= e(__('pb.finder_any_budget')) ?></option><?php foreach ($budgets as $b): ?><option value="<?= $b ?>"><?= e(__('pb.finder_up_to', ['amount' => money((string) $b)])) ?></option><?php endforeach; ?></select>
            </label>
        <?php endif; ?>
        <button class="btn btn-bwa btn-lg" type="submit"><i class="bi bi-search-heart me-2"></i><?= e($d['button'] !== '' ? $d['button'] : __('gifts.discover')) ?></button>
    </form>
</div>
