<?php
$this->layout('layouts/admin', ['title' => $title]);
$icon = ['ok' => 'bi-check-circle-fill text-success', 'warn' => 'bi-exclamation-triangle-fill text-warning', 'fail' => 'bi-x-circle-fill text-danger'];
$scoreClass = $score >= 85 ? 'is-good' : ($score >= 60 ? 'is-mid' : 'is-low');
$btn = function (string $action, string $label, string $cls = 'btn-outline-bwa') {
    return '<form method="post" action="' . e(route('admin.optimize.run')) . '" class="d-inline" data-once>' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '"><button class="btn btn-sm ' . $cls . '" type="submit">' . e($label) . '</button></form>';
};
?>
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="admin-card h-100"><div class="card-body text-center">
            <div class="opt-score <?= $scoreClass ?>" style="--score:<?= (int) $score ?>"><span><?= (int) $score ?></span><small>/100</small></div>
            <h2 class="h6 mt-3 mb-1"><?= e(__('admin2.score_title')) ?></h2>
            <p class="small text-muted-bwa mb-0"><?= e(__('admin2.score_help')) ?></p>
        </div></div>
    </div>
    <div class="col-lg-8">
        <div class="admin-card h-100"><div class="card-body">
            <h2 class="h6 mb-3"><i class="bi bi-lightning-charge me-1 text-gold"></i><?= e(__('admin2.quick_actions')) ?></h2>
            <div class="opt-actions">
                <?php foreach ([['optimize_images', 'bi-image', 'btn-bwa'], ['make_webp', 'bi-file-earmark-image', 'btn-outline-bwa'], ['clear_cache', 'bi-arrow-repeat', 'btn-outline-bwa'], ['optimize_db', 'bi-database-check', 'btn-outline-bwa'], ['cleanup', 'bi-trash3', 'btn-outline-bwa'], ['fill_alt', 'bi-card-text', 'btn-outline-bwa'], ['fill_seo', 'bi-google', 'btn-outline-bwa']] as [$a, $i, $cls]): ?>
                    <div class="opt-action">
                        <i class="bi <?= $i ?>"></i>
                        <div class="flex-grow-1"><strong><?= e(__('admin2.act_' . $a)) ?></strong><small><?= e(__('admin2.act_' . $a . '_help')) ?></small></div>
                        <?= $btn($a, __('admin2.run'), $cls) ?>
                    </div>
                <?php endforeach; ?>
                <?php if ((bool) setting('images_webp', false)): ?><div class="small text-success mt-1"><i class="bi bi-check2-circle me-1"></i><?= e(__('admin2.webp_on')) ?> <?= $btn('webp_off', __('admin2.webp_turn_off'), 'btn-link btn-sm p-0 ms-1') ?></div><?php endif; ?>
            </div>
        </div></div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="admin-card h-100">
            <div class="card-header"><h2><i class="bi bi-hdd-network me-2 text-gold"></i><?= e(__('admin2.server_title')) ?></h2></div>
            <ul class="list-group list-group-flush">
                <?php foreach ($server as $c): ?>
                    <li class="list-group-item d-flex gap-3 align-items-start">
                        <i class="bi <?= $icon[$c['state']] ?? $icon['warn'] ?> mt-1"></i>
                        <div class="flex-grow-1">
                            <strong class="small d-block"><?= e(__('admin2.chk_' . $c['key'])) ?><?= $c['detail'] !== '' ? ' — ' . e($c['detail']) : '' ?></strong>
                            <?php if ($c['state'] !== 'ok'): ?><span class="small text-muted-bwa"><?= e(__('admin2.fix_' . $c['key'])) ?></span><?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="admin-card h-100">
            <div class="card-header"><h2><i class="bi bi-bag-check me-2 text-gold"></i><?= e(__('admin2.catalogue_title')) ?></h2></div>
            <ul class="list-group list-group-flush">
                <?php foreach ($catalogue as $c): $ok = $c['count'] === 0; ?>
                    <li class="list-group-item d-flex gap-3 align-items-center">
                        <i class="bi <?= $ok ? $icon['ok'] : $icon['warn'] ?>"></i>
                        <div class="flex-grow-1">
                            <strong class="small d-block"><?= e(__('admin2.cat_' . $c['key'])) ?></strong>
                            <span class="small text-muted-bwa">
                                <?php if ($c['key'] === 'heavy_images'): ?>
                                    <?= e(__('admin2.heavy_detail', ['n' => $c['count'], 'mb' => number_format($c['total'] / 1048576, 1, ',', ' ')])) ?>
                                <?php else: ?>
                                    <?= e(__('admin2.count_of', ['n' => $c['count'], 'total' => $c['total']])) ?>
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php if (!$ok && $c['fix'] !== null): ?><?= $btn($c['fix'], __('admin2.fix_now')) ?>
                        <?php elseif (!$ok && $c['link'] !== null && app()->router()->has($c['link'])): ?><a class="btn btn-sm btn-link" href="<?= e(route($c['link'])) ?>"><?= e(__('admin2.open')) ?></a><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<p class="small text-muted-bwa mt-4"><i class="bi bi-info-circle me-1"></i><?= e(__('admin2.optimize_note')) ?></p>
