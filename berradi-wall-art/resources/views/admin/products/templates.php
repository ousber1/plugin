<?php
$this->layout('layouts/admin', ['title' => __('templates.title')]);
use App\Services\Catalog\HomeGiftCatalog;
use App\Services\Catalog\PhotoGiftCatalog;

$grouped = array_merge(...array_values(PhotoGiftCatalog::GROUPS));
$bathLed = HomeGiftCatalog::keys();
$priority = PhotoGiftCatalog::PRIORITY;
$created = fn (array $keys) => count(array_filter($keys, fn ($k) => isset($templates[$k]) && \App\Services\Catalog\PhotoGiftShop::inCatalogue($templates[$k]['sku'], $existing)));
$card = function (string $key, array $t) use ($existing, $priority): string {
    ob_start();
    $title = locale() === 'ar' ? $t['title'][1] : $t['title'][0];
    $short = locale() === 'ar' ? $t['short'][1] : $t['short'][0];
    $exists = \App\Services\Catalog\PhotoGiftShop::inCatalogue($t['sku'], $existing); ?>
            <div class="col-md-6 col-xl-4">
                <div class="admin-card h-100"><div class="card-body d-flex flex-column">
                    <h3 class="h6 mb-2"><?= e($title) ?></h3>
                    <div class="d-flex flex-wrap gap-1 mb-2">
                        <span class="badge-status is-muted"><?= e(__('shop.type_' . $t['type'])) ?></span>
                        <?php if (in_array($key, $priority, true)): ?><span class="badge-status is-success"><i class="bi bi-star-fill me-1"></i><?= e(__('templates.priority')) ?></span><?php endif; ?>
                        <?php if ($exists): ?><span class="badge-status"><i class="bi bi-check2 me-1"></i><?= e(__('templates.in_catalogue')) ?></span><?php endif; ?>
                        <?php if (!empty($t['art'])): ?><span class="badge-status is-info" data-template-media><i class="bi bi-images me-1"></i><?= e(__('templates.media_included', ['n' => count($t['art'])])) ?><?= !empty($t['video']) && HomeGiftCatalog::videoFile($key) !== null ? ' + ' . e(__('templates.video_included')) : '' ?></span><?php endif; ?>
                    </div>
                    <p class="small text-muted-bwa mb-2"><?= e($short) ?></p>
                    <ul class="small mb-3 ps-3">
                        <li><?= e(__('templates.price_from', ['price' => money($t['price'])])) ?></li>
                        <?php if ($t['variants'] !== []): ?><li><?= e(__('templates.n_variants', ['n' => count($t['variants'])])) ?> : <?= e(implode(', ', array_map(fn ($v) => implode(' ', array_filter([$v[0], $v[1]])), array_slice($t['variants'], 0, 4)))) ?><?= count($t['variants']) > 4 ? '…' : '' ?></li><?php endif; ?>
                        <li><?= e(__('templates.fields')) ?> : <?= e(implode(', ', array_map(fn ($f) => locale() === 'ar' ? $f['ar'] : $f['fr'], $t['fields']))) ?></li>
                        <?php if ($t['tiers'] !== []): ?><li><?= e(__('templates.tiers', ['list' => implode(' · ', array_map(fn ($x) => $x[0] . '+ : −' . $x[1] . ' %', $t['tiers']))])) ?></li><?php endif; ?>
                        <?php if (!empty($t['proof'])): ?><li><?= e(__('templates.proof')) ?></li><?php endif; ?>
                    </ul>
                    <form method="post" action="<?= e(route('admin.products.templates.create')) ?>" class="mt-auto">
                        <?= csrf_field() ?><input type="hidden" name="template" value="<?= e($key) ?>">
                        <button class="btn btn-sm <?= $exists ? 'btn-outline-bwa' : 'btn-bwa' ?> w-100" type="submit"><i class="bi bi-plus-lg me-1"></i><?= e($exists ? __('templates.create_again') : __('templates.create')) ?></button>
                    </form>
                </div></div>
            </div>
    <?php return (string) ob_get_clean();
};
?>
<div class="admin-card mb-4 catalogue-setup"><div class="card-body">
    <div class="d-flex flex-wrap gap-3 align-items-start">
        <span class="setup-icon"><i class="bi bi-gift"></i></span>
        <div class="flex-grow-1" style="min-width:260px">
            <h2 class="h5 mb-1"><?= e(__('templates.setup_title')) ?></h2>
            <p class="small text-muted-bwa mb-2"><?= e(__('templates.setup_text')) ?></p>
            <p class="small mb-0"><strong><?= e(__('templates.setup_counts', ['priority' => $created($priority) . '/' . count($priority), 'new' => $created($grouped) . '/' . count($grouped)])) ?></strong> · <?= e(__('templates.setup_counts_bath', ['n' => $created($bathLed) . '/' . count($bathLed)])) ?></p>
        </div>
    </div>
    <form method="post" action="<?= e(route('admin.products.templates.install')) ?>" class="mt-3" data-once>
        <?= csrf_field() ?>
        <div class="row g-2">
            <?php foreach (['priority' => count($priority), 'new' => count($grouped), 'bath_led' => count($bathLed), 'all' => count($templates)] as $scope => $n): ?>
                <div class="col-md-6 col-xl-3">
                    <label class="pb-starter h-100"><input type="radio" name="scope" value="<?= $scope ?>" <?= $scope === 'priority' ? 'checked' : '' ?>><span><strong><?= e(__('templates.scope_' . $scope, ['n' => $n])) ?></strong><small><?= e(__('templates.scope_' . $scope . '_text')) ?></small></span></label>
                </div>
            <?php endforeach; ?>
        </div>
        <label class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" role="switch" name="home" value="1" checked><span class="form-check-label"><?= e(__('templates.setup_home')) ?></span></label>
        <button class="btn btn-bwa mt-2" type="submit"><i class="bi bi-magic me-1"></i><?= e(__('templates.setup_button')) ?></button>
        <p class="small text-muted-bwa mt-2 mb-0"><i class="bi bi-info-circle me-1"></i><?= e(__('templates.setup_note')) ?></p>
    </form>
</div></div>

<p class="text-muted-bwa small"><?= e(__('templates.intro')) ?></p>
<?php foreach (HomeGiftCatalog::GROUPS as $group => $keys): ?>
    <h2 class="h5 mt-4 mb-1"><i class="bi <?= $group === 'bath' ? 'bi-droplet-half' : 'bi-lamp' ?> text-gold me-2"></i><?= e(__('templates.group_' . $group)) ?> <span class="badge-status is-success ms-1"><?= e(__('templates.new_badge')) ?></span></h2>
    <p class="small text-muted-bwa mb-3"><?= e(__('templates.group_' . $group . '_text')) ?></p>
    <div class="row g-3" data-template-group="<?= e($group) ?>">
        <?php foreach ($keys as $key): if (isset($templates[$key])) echo $card($key, $templates[$key]); endforeach; ?>
    </div>
<?php endforeach; ?>
<?php foreach (PhotoGiftCatalog::GROUPS as $group => $keys): ?>
    <h2 class="h5 mt-4 mb-3"><i class="bi <?= ['photo' => 'bi-camera', 'wall' => 'bi-easel', 'creative' => 'bi-lightbulb', 'occasion' => 'bi-box2-heart'][$group] ?> text-gold me-2"></i><?= e(__('templates.group_' . $group)) ?></h2>
    <div class="row g-3">
        <?php foreach ($keys as $key): if (isset($templates[$key])) echo $card($key, $templates[$key]); endforeach; ?>
    </div>
<?php endforeach; ?>
<?php foreach (['gift' => 'bi-gift', 'laser' => 'bi-lightning-charge'] as $family => $icon): ?>
    <h2 class="h5 mt-4 mb-3"><i class="bi <?= $icon ?> text-gold me-2"></i><?= e(__('templates.family_' . $family)) ?></h2>
    <div class="row g-3">
        <?php foreach ($templates as $key => $t): if ($t['family'] !== $family || in_array($key, $grouped, true) || in_array($key, $bathLed, true)) continue; echo $card($key, $t); endforeach; ?>
    </div>
<?php endforeach; ?>
