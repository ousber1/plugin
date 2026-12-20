<?php
/** Profils de marque clients. @var array $rows @var \App\Core\Paginator $pager @var string $q */
$title = t('st.profiles');
$sub = t('st.profiles_sub');
$icon = 'bi-person-vcard';
require __DIR__ . '/_head.php';
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-2 mb-3">
  <form class="col-md-6" method="get" action="<?= e(url('stationery/profiles')) ?>"><?= route_field('stationery/profiles') ?><div class="input-group"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('st.search_profiles')) ?>"><button class="btn btn-outline-primary"><i class="bi bi-search"></i></button></div></form>
  <?php if (can('stationery.edit')): ?><form class="col-md-6" method="get" action="<?= e(url('stationery/profiles/new')) ?>"><?= route_field('stationery/profiles/new') ?><div class="input-group">
    <select class="form-select" name="customer_id" required><option value=""><?= e(t('st.choose_customer')) ?></option>
      <?php foreach (\App\Core\Database::instance()->fetchAll("SELECT id, code, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE deleted_at IS NULL AND is_walk_in = 0 ORDER BY name LIMIT 2000") as $c): ?>
        <option value="<?= (int) $c['id'] ?>"><?= e($c['name'] . ' — ' . $c['code']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-primary"><i class="bi bi-plus-lg"></i> <?= e(t('st.profile_new')) ?></button></div></form><?php endif; ?>
</div>
<div class="st-card p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th></th><th><?= e(t('st.profile')) ?></th><th><?= e(t('st.customer')) ?></th><th>ICE</th><th><?= e(t('st.colors')) ?></th><th class="text-end"><?= e(t('st.designs')) ?></th></tr></thead><tbody>
  <?php foreach ($rows as $p): ?>
    <tr><td style="width:56px"><?php if ($p['logo']): ?><img src="<?= e(url('stationery/profiles/' . $p['id'] . '/logo')) ?>" alt="" style="max-width:48px;max-height:32px"><?php else: ?><i class="bi bi-building fs-4 text-body-secondary"></i><?php endif; ?></td>
      <td><a class="fw-semibold" href="<?= e(url('stationery/profiles/' . $p['id'])) ?>"><?= e($p['label']) ?></a><?= (int) $p['is_default'] ? ' <span class="badge text-bg-light border">' . e(t('st.default')) . '</span>' : '' ?>
        <?php if ((int) $p['is_medical']): ?><span class="badge <?= $p['medical_verified_at'] ? 'text-bg-success' : 'text-bg-danger' ?>"><?= e($p['medical_verified_at'] ? t('st.medical_ok') : t('st.medical_pending')) ?></span><?php endif; ?>
        <div class="small text-body-secondary"><?= e(trim(($p['city'] ?? '') . ' ' . ($p['phone'] ?? ''))) ?></div></td>
      <td><?= e($p['customer_name']) ?></td><td class="small"><?= e((string) $p['ice']) ?></td>
      <td><span class="st-copy"><i style="background:<?= e($p['brand_color']) ?>"></i><i style="background:<?= e($p['brand2_color']) ?>"></i></span></td>
      <td class="text-end"><?= (int) $p['designs'] ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6"><div class="st-empty"><i class="bi bi-person-vcard"></i><?= e(t('st.none')) ?></div></td></tr><?php endif; ?>
  </tbody></table></div><?php \App\Core\View::partial('pagination', ['p' => $pager]); ?></div>
</div>
