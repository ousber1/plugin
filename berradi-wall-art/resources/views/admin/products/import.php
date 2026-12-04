<?php $this->layout('layouts/admin', ['title' => __('csv.title')]); ?>
<a class="small d-inline-block mb-3" href="<?= e(route('admin.products.index')) ?>"><i class="bi bi-arrow-<?= is_rtl() ? 'right' : 'left' ?> me-1"></i><?= e(__('admin.nav_products')) ?></a>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($analysis === null): ?>
    <div class="row g-3">
        <div class="col-lg-7"><div class="admin-card"><div class="card-body">
            <h2 class="h6"><i class="bi bi-upload text-gold me-1"></i><?= e(__('csv.import')) ?></h2>
            <p class="small text-muted-bwa"><?= e(__('csv.intro')) ?></p>
            <form method="post" action="<?= e(route('admin.products.import.analyse')) ?>" enctype="multipart/form-data" data-once>
                <?= csrf_field() ?>
                <input class="form-control mb-3" type="file" name="csv" accept=".csv,text/csv" required aria-label="CSV">
                <button class="btn btn-bwa" type="submit"><i class="bi bi-search me-1"></i><?= e(__('csv.analyse')) ?></button>
            </form>
        </div></div></div>
        <div class="col-lg-5"><div class="admin-card"><div class="card-body small">
            <h2 class="h6"><?= e(__('csv.how')) ?></h2>
            <ol class="ps-3 mb-3">
                <li><?= e(__('csv.how_1')) ?></li>
                <li><?= e(__('csv.how_2')) ?></li>
                <li><?= e(__('csv.how_3')) ?></li>
            </ol>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-sm btn-outline-bwa" href="<?= e(route('admin.products.export')) ?>"><i class="bi bi-download me-1"></i><?= e(__('csv.export_products')) ?></a>
                <a class="btn btn-sm btn-outline-bwa" href="<?= e(route('admin.products.export')) ?>?kind=variants"><i class="bi bi-download me-1"></i><?= e(__('csv.export_variants')) ?></a>
            </div>
            <p class="mt-3 mb-1"><strong><?= e(__('csv.columns')) ?></strong></p>
            <code class="d-block text-wrap"><?= e(implode('; ', \App\Services\Admin\ProductCsv::PRODUCT_COLUMNS)) ?></code>
            <code class="d-block text-wrap mt-1"><?= e(implode('; ', \App\Services\Admin\ProductCsv::VARIANT_COLUMNS)) ?></code>
        </div></div></div>
    </div>
<?php else: $nc = count($analysis['create']); $nu = count($analysis['update']); $ne = count($analysis['errors']); ?>
    <div class="admin-card mb-3"><div class="card-body">
        <h2 class="h6"><?= e(__('csv.preview_' . $analysis['kind'])) ?></h2>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <span class="badge-status is-success"><?= e(__('csv.n_create', ['n' => $nc])) ?></span>
            <span class="badge-status"><?= e(__('csv.n_update', ['n' => $nu])) ?></span>
            <span class="badge-status <?= $ne ? 'is-danger' : 'is-muted' ?>"><?= e(__('csv.n_errors', ['n' => $ne])) ?></span>
        </div>
        <p class="small text-muted-bwa"><?= e(__('csv.columns_used', ['cols' => implode(', ', $analysis['columns'])])) ?></p>
        <?php if ($ne > 0): ?>
            <div class="alert alert-warning small"><strong><?= e(__('csv.errors_title')) ?></strong>
                <ul class="mb-0 ps-3 mt-1"><?php foreach (array_slice($analysis['errors'], 0, 50) as $er): ?><li><?= e(__('csv.line', ['n' => $er['line']])) ?> : <?= e($er['message']) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>
        <?php if ($nc + $nu > 0): ?>
            <div class="table-responsive mb-3" style="max-height:340px"><table class="table table-sm small mb-0">
                <thead><tr><th><?= e(__('csv.line', ['n' => ''])) ?></th><th></th><th>SKU</th><th><?= e(__('csv.changes')) ?></th></tr></thead>
                <tbody>
                    <?php foreach (array_slice(array_merge(array_map(fn ($r) => $r + ['op' => 'create'], $analysis['create']), array_map(fn ($r) => $r + ['op' => 'update'], $analysis['update'])), 0, 200) as $r): ?>
                        <tr><td><?= (int) $r['line'] ?></td><td><span class="badge-status <?= $r['op'] === 'create' ? 'is-success' : '' ?>"><?= e(__('csv.op_' . $r['op'])) ?></span></td><td><code><?= e((string) ($r['data']['sku'] ?? $r['data']['variant_sku'] ?? '')) ?></code></td>
                            <td><?= e(mb_strimwidth(implode(' · ', array_map(fn ($k, $v) => $k . ' = ' . (is_null($v) ? '∅' : (string) $v), array_keys($r['data']), $r['data'])), 0, 160, '…')) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
            <form method="post" action="<?= e(route('admin.products.import.apply')) ?>" class="d-flex flex-wrap gap-2 align-items-center" data-once>
                <?= csrf_field() ?><input type="hidden" name="token" value="<?= e((string) $token) ?>">
                <button class="btn btn-bwa" type="submit"><i class="bi bi-check2 me-1"></i><?= e(__('csv.apply', ['n' => $nc + $nu])) ?></button>
                <a class="btn btn-link" href="<?= e(route('admin.products.import')) ?>"><?= e(__('common.cancel')) ?></a>
                <?php if ($ne > 0): ?><span class="small text-muted-bwa"><?= e(__('csv.errors_skipped')) ?></span><?php endif; ?>
            </form>
        <?php else: ?>
            <a class="btn btn-outline-bwa" href="<?= e(route('admin.products.import')) ?>"><?= e(__('csv.retry')) ?></a>
        <?php endif; ?>
    </div></div>
<?php endif; ?>
