<?php
/** Gestionnaire de séries de numérotation. @var array $series @var array $types @var ?array $customer */
$title = t('st.numbering');
$sub = t('st.numbering_sub');
$icon = 'bi-123';
require __DIR__ . '/_head.php';
$manage = can('stationery.numbering.manage');
?>
<div class="st row g-3" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="<?= $manage ? 'col-xl-8' : 'col-12' ?>"><div class="st-card p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th><?= e(t('st.series')) ?></th><th><?= e(t('st.customer')) ?></th><th><?= e(t('st.next_code')) ?></th><th class="text-end"><?= e(t('st.res.printed')) ?></th><th class="text-end"><?= e(t('st.res.reserved')) ?></th><th><?= e(t('st.reset_rule')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($series as $s): ?><tr class="<?= (int) $s['is_active'] ? '' : 'opacity-50' ?>">
    <td><a class="fw-semibold" href="<?= e(url('stationery/numbering/' . $s['id'])) ?>"><?= e($s['name']) ?></a><div class="small text-body-secondary"><?= e((string) $s['type_name']) ?></div></td>
    <td><?= e((string) ($s['customer_name'] ?? t('st.all_customers'))) ?></td>
    <td class="st-num"><?= e(\App\Services\Stationery\StationeryNumbering::preview((int) $s['id'], 1)[0] ?? '—') ?></td>
    <td class="text-end"><?= number_format((int) $s['printed'], 0, ',', ' ') ?></td><td class="text-end"><?= number_format((int) $s['reserved'], 0, ',', ' ') ?></td>
    <td class="small"><?= e(t('st.reset.' . $s['reset_rule'])) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('stationery/numbering/' . $s['id'])) ?>"><i class="bi bi-eye"></i></a></td></tr><?php endforeach; ?>
  <?php if (!$series): ?><tr><td colspan="7"><div class="st-empty"><i class="bi bi-123"></i><?= e(t('st.none')) ?></div></td></tr><?php endif; ?>
  </tbody></table></div></div></div>
<?php if ($manage): ?><div class="col-xl-4"><form class="st-card" method="post" action="<?= e(url('stationery/numbering')) ?>"><?= csrf_field() ?>
  <h2><i class="bi bi-plus-lg"></i> <?= e(t('st.series_new')) ?></h2>
  <div class="row g-2">
    <div class="col-12"><label class="form-label small"><?= e(t('st.name')) ?> *</label><input class="form-control" name="name" required maxlength="150" value="<?= e($customer ? $customer['name'] : '') ?>"></div>
    <div class="col-12"><label class="form-label small"><?= e(t('st.customer')) ?></label><select class="form-select" name="customer_id"><option value=""><?= e(t('st.all_customers')) ?></option>
      <?php foreach (\App\Core\Database::instance()->fetchAll("SELECT id, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE deleted_at IS NULL AND is_walk_in = 0 ORDER BY name LIMIT 2000") as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $customer && (int) $customer['id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><label class="form-label small"><?= e(t('st.document')) ?></label><select class="form-select" name="document_type_id"><option value=""></option><?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-4"><label class="form-label small"><?= e(t('st.prefix')) ?></label><input class="form-control" name="prefix" maxlength="20" value="BC-"></div>
    <div class="col-4"><label class="form-label small"><?= e(t('st.separator')) ?></label><input class="form-control" name="separator_char" maxlength="3" value="-"></div>
    <div class="col-4"><label class="form-label small"><?= e(t('st.suffix')) ?></label><input class="form-control" name="suffix" maxlength="20"></div>
    <div class="col-4"><label class="form-label small"><?= e(t('st.digits')) ?></label><input class="form-control" type="number" min="1" max="12" name="digits" value="6"></div>
    <div class="col-4"><label class="form-label small"><?= e(t('st.start_number')) ?></label><input class="form-control" type="number" min="1" name="start_number" value="1"></div>
    <div class="col-4"><label class="form-label small"><?= e(t('st.end_number')) ?></label><input class="form-control" type="number" min="1" name="end_number"></div>
    <div class="col-12"><label class="form-label small"><?= e(t('st.reset_rule')) ?></label><select class="form-select" name="reset_rule"><option value="never"><?= e(t('st.reset.never')) ?></option><option value="yearly"><?= e(t('st.reset.yearly')) ?></option></select></div>
    <div class="col-12"><label class="form-label small"><?= e(t('st.pattern')) ?></label><input class="form-control font-monospace" name="pattern" maxlength="120" placeholder="{prefix}{yyyy}{sep}{n}{suffix}"><div class="form-text"><?= e(t('st.pattern_help')) ?></div></div>
  </div>
  <button class="btn btn-primary mt-2"><i class="bi bi-plus-lg"></i> <?= e(t('st.create')) ?></button>
</form></div><?php endif; ?>
</div>
