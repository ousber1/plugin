<?php
$this->layout('layouts/storefront', ['seo' => $seo]);
$rowsN = 8;
?>
<section class="page-hero">
    <div class="container">
        <?= $this->insert('storefront/partials/breadcrumbs', ['crumbs' => [[__('nav.home'), '/'], [__('b2b.nav'), '/business'], [__('b2b.bulk_title'), null]]]) ?>
        <h1 class="page-title mt-4"><?= e(__('b2b.bulk_title')) ?></h1>
        <p class="page-lead"><?= e(__('b2b.bulk_intro')) ?></p>
        <?php if ($pro > 0): ?><p class="badge-status is-success d-inline-block"><i class="bi bi-patch-check me-1"></i><?= e(__('b2b.line', ['pct' => rtrim(rtrim(number_format($pro, 2, '.', ''), '0'), '.')])) ?></p><?php endif; ?>
    </div>
</section>
<section class="section-sm">
    <div class="container">
        <?php if ($catalogue === []): ?>
            <div class="empty-state card-bwa py-5"><i class="bi bi-boxes"></i><p><?= e(__('b2b.bulk_none')) ?></p><a class="btn btn-bwa" href="<?= e(route('business.quote')) ?>"><?= e(__('b2b.quote_title')) ?></a></div>
        <?php else: ?>
        <form method="post" action="<?= e(route('business.order.add')) ?>" class="card-bwa" data-once>
            <?= csrf_field() ?>
            <div class="card-body p-3 p-md-4">
                <div class="table-responsive">
                    <table class="table align-middle bulk-table mb-0">
                        <thead><tr><th><?= e(__('b2b.product')) ?></th><th style="width:8rem"><?= e(__('b2b.quantity')) ?></th></tr></thead>
                        <tbody>
                        <?php for ($i = 0; $i < $rowsN; $i++): ?>
                            <tr>
                                <td><select class="form-select" name="line[<?= $i ?>]" aria-label="<?= e(__('b2b.product') . ' ' . ($i + 1)) ?>">
                                    <option value=""><?= e(__('packs.choose_product')) ?></option>
                                    <?php foreach ($catalogue as $p): ?>
                                        <?php foreach ($p['options'] as $o): ?>
                                            <option value="<?= (int) $p['id'] ?><?= $o['variant_id'] ? ':' . (int) $o['variant_id'] : '' ?>"><?= e($p['title'] . ($o['name'] !== '' ? ' — ' . $o['name'] : '') . ' · ' . money($o['price'])) ?><?php if ($p['tiers'] !== []): $t = end($p['tiers']); ?> · <?= e(__('b2b.tier_from', ['qty' => $t['min_qty'], 'pct' => rtrim(rtrim($t['discount_percent'], '0'), '.')])) ?><?php endif; ?></option>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </select></td>
                                <td><input class="form-control" type="number" name="qty[<?= $i ?>]" min="0" max="999" value="" placeholder="0" aria-label="<?= e(__('b2b.quantity') . ' ' . ($i + 1)) ?>"></td>
                            </tr>
                        <?php endfor; ?>
                        </tbody>
                    </table>
                </div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3">
                    <p class="small text-muted-bwa mb-0"><i class="bi bi-info-circle me-1"></i><?= e(__('b2b.bulk_help')) ?></p>
                    <button class="btn btn-bwa btn-lg" type="submit"><i class="bi bi-bag-plus me-1"></i><?= e(__('b2b.bulk_add')) ?></button>
                </div>
            </div>
        </form>
        <?php endif; ?>
    </div>
</section>
