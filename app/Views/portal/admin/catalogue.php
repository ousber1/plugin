<?php /** Catalogue en ligne : catégories et produits. @var array $categories @var array $products */
use App\Core\Lang;
$byCat = [];
foreach ($products as $p) { $byCat[(int) $p['category_id']][] = $p; }
$mv = static fn(string $kind, int $id, int $dir, string $icon) => '<form method="post" action="' . e(url('portal/catalogue/move')) . '" class="d-inline">' . csrf_field()
    . '<input type="hidden" name="kind" value="' . $kind . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="dir" value="' . $dir . '">'
    . '<button class="btn btn-sm btn-link p-0 px-1" aria-label="' . e(t($dir < 0 ? 'op.admin.up' : 'op.admin.down')) . '"><i class="bi ' . $icon . '"></i></button></form>';
?>
<div class="opa">
<?php \App\Core\View::partial('op_head', ['title' => t('op.admin.catalogue'), 'active' => 'catalogue',
    'actions' => '<a class="btn btn-sm btn-primary" href="' . e(url('portal/products/create')) . '"><i class="bi bi-plus-lg"></i> ' . e(t('op.admin.new_product')) . '</a>']); ?>
<div class="row g-3">
  <div class="col-lg-8">
    <?php foreach ($categories as $c): ?>
      <div class="card mb-3">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi <?= e($c['icon']) ?> text-primary"></i><strong class="me-auto"><?= e($c['name_fr']) ?></strong><?php if ($c['name_ar']): ?><span class="small text-body-secondary" dir="rtl"><?= e($c['name_ar']) ?></span><?php endif; ?>
          <?php if (!(int) $c['is_active']): ?><span class="badge text-bg-secondary"><?= e(t('op.admin.hidden')) ?></span><?php endif; ?>
          <?= $mv('category', (int) $c['id'], -1, 'bi-arrow-up') . $mv('category', (int) $c['id'], 1, 'bi-arrow-down') ?>
          <button class="btn btn-sm btn-link p-0 px-1" data-bs-toggle="collapse" data-bs-target="#cat<?= (int) $c['id'] ?>" aria-label="<?= e(t('op.admin.edit')) ?>"><i class="bi bi-pencil"></i></button>
        </div>
        <form class="collapse card-body border-bottom bg-body-tertiary" id="cat<?= (int) $c['id'] ?>" method="post" action="<?= e(url('portal/catalogue/category')) ?>"><?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <?php \App\Core\View::partial('op_category_fields', ['c' => $c]); ?>
          <div class="d-flex gap-2 mt-2"><button class="btn btn-sm btn-primary"><?= e(t('op.save')) ?></button></div>
        </form>
        <ul class="list-group list-group-flush">
          <?php foreach ($byCat[(int) $c['id']] ?? [] as $p): ?>
            <li class="list-group-item d-flex align-items-center gap-2 small">
              <?php if ($p['images']): ?><img class="opa-thumb" src="<?= e(asset($p['images'][0])) ?>" alt=""><?php else: ?><span class="opa-thumb"><i class="bi bi-image text-body-secondary"></i></span><?php endif; ?>
              <div class="me-auto min-w-0"><a class="fw-semibold" href="<?= e(url('portal/products/' . $p['id'])) ?>"><?= e($p['name_fr']) ?></a>
                <div class="text-body-secondary"><?= e($p['pricing_mode'] === 'quote' ? t('op.on_quote') : t('op.admin.price_basis.' . $p['price_basis'])) ?><?= $p['product_id'] ? ' · <i class="bi bi-link-45deg"></i> POS' : '' ?><?= (int) $p['requires_proof'] ? ' · BAT' : '' ?></div></div>
              <?php if ((int) $p['is_featured']): ?><i class="bi bi-star-fill text-warning" title="<?= e(t('op.admin.featured')) ?>"></i><?php endif; ?>
              <?php if (!(int) $p['is_active']): ?><span class="badge text-bg-secondary"><?= e(t('op.admin.hidden')) ?></span><?php endif; ?>
              <?= $mv('product', (int) $p['id'], -1, 'bi-arrow-up') . $mv('product', (int) $p['id'], 1, 'bi-arrow-down') ?>
              <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="<?= e(url('client/p/' . $p['slug'])) ?>" aria-label="<?= e(t('op.admin.open_portal')) ?>"><i class="bi bi-eye"></i></a>
            </li>
          <?php endforeach; ?>
          <?php if (empty($byCat[(int) $c['id']])): ?><li class="list-group-item small text-body-secondary d-flex"><span class="me-auto"><?= e(t('op.admin.empty_category')) ?></span>
            <form method="post" action="<?= e(url('portal/catalogue/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="kind" value="category"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <button class="btn btn-sm btn-link text-danger p-0" onclick="return confirm(<?= e(json_encode(t('op.admin.delete_q'))) ?>)"><?= e(t('op.admin.delete')) ?></button></form></li><?php endif; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="col-lg-4">
    <form class="card" method="post" action="<?= e(url('portal/catalogue/category')) ?>"><?= csrf_field() ?>
      <div class="card-header fw-semibold"><i class="bi bi-folder-plus"></i> <?= e(t('op.admin.new_category')) ?></div>
      <div class="card-body"><?php \App\Core\View::partial('op_category_fields', ['c' => ['name_fr' => '', 'name_ar' => '', 'description_fr' => '', 'description_ar' => '', 'icon' => 'bi-grid', 'is_active' => 1]]); ?>
        <button class="btn btn-primary btn-sm mt-2"><?= e(t('op.admin.add')) ?></button></div>
    </form>
  </div>
</div>
</div>
