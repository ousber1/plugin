<?php
$this->layout('layouts/storefront', ['seo' => $seo]);
$data = ['layouts' => $layouts, 'wall' => \App\Services\Catalog\GalleryWall::WALL, 'artworks' => $artworks,
    'i18n' => ['pick' => __('gallery.pick_for'), 'empty' => __('gallery.slot_empty'), 'currency' => __('gallery.currency_fmt')]];
?>
<section class="page-hero">
    <div class="container">
        <span class="eyebrow d-block"><i class="bi bi-grid-1x2 me-1"></i><?= e(__('gallery.eyebrow')) ?></span>
        <h1 class="page-title mt-2"><?= e(__('gallery.title')) ?></h1>
        <p class="page-lead"><?= e(__('gallery.intro')) ?></p>
    </div>
</section>
<section class="section-sm" data-gallery-wall>
    <script type="application/json" data-gallery-data><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <div class="container">
        <?php if ($artworks === []): ?>
            <div class="empty-state text-center py-5"><i class="bi bi-grid-1x2 display-5 text-gold"></i><p class="mt-3"><?= e(__('gallery.no_art')) ?></p></div>
        <?php else: ?>
            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="gw-layouts mb-3" role="radiogroup" aria-label="<?= e(__('gallery.layout')) ?>">
                        <?php $first = true; foreach ($layouts as $key => $spots): ?>
                            <button type="button" class="gw-layout<?= $first ? ' active' : '' ?>" data-layout="<?= e($key) ?>" aria-pressed="<?= $first ? 'true' : 'false' ?>">
                                <span class="gw-mini"><?php foreach ($spots as [$x, $y, $w, $h]): ?><i style="left:<?= round($x / 2.4, 2) ?>%;top:<?= round($y / 1.5, 2) ?>%;width:<?= round($w / 2.4, 2) ?>%;height:<?= round($h / 1.5, 2) ?>%"></i><?php endforeach; ?></span>
                                <small><?= e(__('gallery.l_' . $key, ['n' => count($spots)])) ?></small>
                            </button>
                        <?php $first = false; endforeach; ?>
                    </div>
                    <div class="gw-wall" data-wall>
                        <div class="gw-stage" data-stage></div>
                        <div class="gw-sofa" aria-hidden="true"></div>
                    </div>
                    <p class="small text-muted-bwa mt-2"><i class="bi bi-hand-index me-1"></i><?= e(__('gallery.how')) ?></p>
                </div>
                <div class="col-lg-4">
                    <div class="card-bwa summary-card gw-panel">
                        <div class="card-body">
                            <h2 class="h6 mb-2" data-pick-title><?= e(__('gallery.choose_spot')) ?></h2>
                            <div class="gw-picker" data-picker>
                                <?php foreach ($artworks as $a): ?>
                                    <button type="button" class="gw-art" data-art="<?= (int) $a['id'] ?>" title="<?= e($a['title']) ?>">
                                        <?php if ($a['image']): ?><img src="<?= e($a['image']) ?>" alt="" loading="lazy"><?php else: ?><span><?= e(mb_substr($a['title'], 0, 1)) ?></span><?php endif; ?>
                                        <small><?= e($a['title']) ?></small>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="btn btn-outline-bwa btn-sm w-100 mt-2" data-autofill><i class="bi bi-magic me-1"></i><?= e(__('gallery.autofill')) ?></button>
                            <hr>
                            <ul class="gw-list list-unstyled small mb-2" data-list></ul>
                            <div class="d-flex justify-content-between align-items-baseline"><span><?= e(__('gallery.total')) ?></span><strong class="fs-5" data-total>—</strong></div>
                            <p class="small text-muted-bwa mb-3"><?= e(__('gallery.total_note')) ?></p>
                            <form method="post" action="<?= e(route('gallery_wall.add')) ?>" data-gw-form>
                                <?= csrf_field() ?>
                                <div data-gw-inputs></div>
                                <button class="btn btn-bwa w-100" type="submit" data-gw-submit disabled><i class="bi bi-bag me-1"></i><?= e(__('gallery.add_all')) ?></button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php $this->start('scripts'); ?>
<script src="<?= e(asset('js/gallery-wall.js')) ?>"></script>
<?php $this->stop(); ?>
