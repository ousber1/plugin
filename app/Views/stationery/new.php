<?php
/**
 * Nouveau document : client → profil de marque → type de document → modèle → quantité.
 * @var ?array $customer @var array $profiles @var array $categories @var array $types @var int $typeId @var int $templateId
 * @var array $templates @var array $series @var array $papers
 */
use App\Core\Lang;
$title = t('st.new');
$sub = t('st.new_sub');
$icon = 'bi-file-earmark-plus';
require __DIR__ . '/_head.php';
$ar = Lang::locale() === 'ar';
$byCat = [];
foreach ($types as $t) {
    $byCat[(int) $t['category_id']][] = $t;
}
$type = null;
foreach ($types as $t) {
    if ((int) $t['id'] === $typeId) {
        $type = $t;
    }
}
$q = static fn(array $extra) => url('stationery/new', array_filter(['customer_id' => $customer['id'] ?? null, 'type' => $typeId ?: null] + $extra));
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="st-steps"><span class="<?= $customer ? '' : 'on' ?>">1. <?= e(t('st.step.customer')) ?></span><span class="<?= $customer && !$type ? 'on' : '' ?>">2. <?= e(t('st.step.type')) ?></span>
  <span class="<?= $customer && $type ? 'on' : '' ?>">3. <?= e(t('st.step.template')) ?></span></div>

<div class="st-card">
  <h2><i class="bi bi-person"></i> <?= e(t('st.step.customer')) ?></h2>
  <?php if ($customer): ?>
    <div class="d-flex flex-wrap gap-2 align-items-center"><strong><?= e($customer['name']) ?></strong> <span class="text-body-secondary"><?= e($customer['code']) ?></span>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('stationery/new', array_filter(['type' => $typeId ?: null]))) ?>"><?= e(t('st.change')) ?></a>
      <?php if (!$profiles && can('stationery.edit')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('stationery/profiles/new', ['customer_id' => $customer['id']])) ?>"><i class="bi bi-person-vcard"></i> <?= e(t('st.profile_create')) ?></a><?php endif; ?>
    </div>
    <?php if (!$profiles): ?><div class="alert alert-info py-2 mt-2 mb-0 small"><?= e(t('st.no_profile_hint')) ?></div><?php endif; ?>
  <?php else: ?>
    <form method="get" action="<?= e(url('stationery/new')) ?>" class="row g-2">
      <?= route_field('stationery/new') ?><?php if ($typeId): ?><input type="hidden" name="type" value="<?= (int) $typeId ?>"><?php endif; ?>
      <div class="col-md-8"><select class="form-select" name="customer_id" id="stCustomer" required data-search-url="<?= e(url('search')) ?>">
        <option value=""><?= e(t('st.choose_customer')) ?></option>
        <?php foreach (\App\Core\Database::instance()->fetchAll("SELECT id, code, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE deleted_at IS NULL AND is_walk_in = 0 ORDER BY name LIMIT 2000") as $c): ?>
          <option value="<?= (int) $c['id'] ?>"><?= e($c['name'] . ' — ' . $c['code']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4"><button class="btn btn-primary w-100"><?= e(t('st.continue')) ?> <i class="bi bi-arrow-right"></i></button></div>
    </form>
  <?php endif; ?>
</div>

<?php if ($customer): ?>
<div class="st-card">
  <h2><i class="bi bi-grid-1x2"></i> <?= e(t('st.step.type')) ?></h2>
  <?php foreach ($categories as $cat): if (empty($byCat[(int) $cat['id']])) { continue; } ?>
    <h3 class="h6 mt-3 mb-2"><i class="bi <?= e($cat['icon']) ?>"></i> <?= e($ar && $cat['name_ar'] ? $cat['name_ar'] : $cat['name']) ?></h3>
    <?php if ($cat['code'] === 'medical'): ?><div class="st-medical mb-2"><i class="bi bi-shield-exclamation"></i> <?= e(t('st.medical_rule')) ?></div><?php endif; ?>
    <div class="row g-2">
    <?php foreach ($byCat[(int) $cat['id']] as $t): ?>
      <div class="col-sm-6 col-lg-4 col-xxl-3"><a class="st-type<?= (int) $t['id'] === $typeId ? ' active' : '' ?>" href="<?= e($q(['type' => $t['id']])) ?>">
        <i class="bi <?= (int) $t['is_carnet'] ? 'bi-journals' : ((int) $t['is_numbered'] ? 'bi-123' : 'bi-file-earmark-text') ?>"></i>
        <span><?= e($ar && $t['name_ar'] ? $t['name_ar'] : $t['name']) ?><small><?= e($t['page_format'] === 'custom' ? round((float) $t['width_mm']) . '×' . round((float) $t['height_mm']) . ' mm' : $t['page_format']) ?><?= (int) $t['sides'] === 2 ? ' · R/V' : '' ?></small></span></a></div>
    <?php endforeach; ?></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($customer && $type): ?>
<form class="st-card" method="post" action="<?= e(url('stationery/designs')) ?>" id="stNewForm">
  <?= csrf_field() ?>
  <input type="hidden" name="customer_id" value="<?= (int) $customer['id'] ?>"><input type="hidden" name="document_type_id" value="<?= (int) $type['id'] ?>">
  <h2><i class="bi bi-collection"></i> <?= e(t('st.step.template')) ?> — <?= e($type['name']) ?></h2>
  <?php if ((int) $type['is_medical']): ?><div class="st-medical mb-3"><i class="bi bi-shield-exclamation"></i> <?= e(t('st.medical_rule')) ?></div><?php endif; ?>
  <div class="st-grid mb-3">
    <label class="st-tile"><input class="form-check-input" type="radio" name="template_id" value="0" <?= !$templateId ? 'checked' : '' ?>>
      <div class="st-thumb"><i class="bi bi-stars fs-1 text-body-secondary"></i></div><h3><?= e(t('st.auto_layout')) ?></h3><div class="st-meta"><?= e(t('st.auto_layout_help')) ?></div></label>
    <?php foreach ($templates as $tp): ?>
      <label class="st-tile"><input class="form-check-input" type="radio" name="template_id" value="<?= (int) $tp['id'] ?>" <?= (int) $tp['id'] === $templateId ? 'checked' : '' ?>>
        <div class="st-thumb"><img loading="lazy" alt="" src="<?= e(url('stationery/templates/' . $tp['id'] . '/svg')) ?>"></div>
        <h3><?= e($tp['name']) ?></h3><div class="st-meta"><?= e($tp['sector_name'] ?: t('st.lang.' . $tp['language'])) ?><?= $tp['customer_id'] ? ' · ' . e(t('st.customer_template')) : '' ?></div></label>
    <?php endforeach; ?>
  </div>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label"><?= e(t('st.profile')) ?></label><select class="form-select" name="profile_id">
      <?php foreach ($profiles as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['is_default'] ? 'selected' : '' ?>><?= e($p['label']) ?><?= (int) $p['is_medical'] ? ' ⚕' : '' ?></option><?php endforeach; ?>
      <?php if (!$profiles): ?><option value=""><?= e(t('st.no_profile')) ?></option><?php endif; ?></select></div>
    <div class="col-md-4"><label class="form-label"><?= e(t('st.title_label')) ?></label><input class="form-control" name="title" maxlength="190" placeholder="<?= e($type['name']) ?>"></div>
    <div class="col-md-2"><label class="form-label"><?= e((int) $type['is_carnet'] ? t('st.books') : t('st.qty')) ?></label><input class="form-control" type="number" min="1" max="1000000" name="quantity" value="<?= (int) $type['is_carnet'] ? 10 : (int) $type['default_qty'] ?>" required></div>
    <div class="col-md-2"><label class="form-label"><?= e(t('st.deadline')) ?></label><input class="form-control" type="date" name="deadline" min="<?= date('Y-m-d') ?>"></div>
    <?php if ((int) $type['is_numbered'] || (int) $type['is_carnet']): ?>
      <div class="col-md-4"><label class="form-label"><?= e(t('st.series')) ?></label><select class="form-select" name="numbering_id"><option value=""><?= e(t('st.series_auto')) ?></option>
        <?php foreach ($series as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select>
        <div class="form-text"><a href="<?= e(url('stationery/numbering', ['customer_id' => $customer['id']])) ?>"><?= e(t('st.series_create')) ?></a></div></div>
    <?php endif; ?>
    <div class="col-md-4"><label class="form-label"><?= e(t('st.paper')) ?></label><select class="form-select" name="paper_id"><option value=""><?= e(t('st.default')) ?></option>
      <?php foreach ($papers as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label"><?= e(t('st.instructions')) ?></label><input class="form-control" name="instructions" maxlength="4000"></div>
  </div>
  <div class="mt-3 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-vector-pen"></i> <?= e(t('st.create_open')) ?></button></div>
</form>
<?php endif; ?>
</div>
