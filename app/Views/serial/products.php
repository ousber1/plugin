<?php
/** Types de produits numérotés. @var array $products @var array $templates @var array $series @var ?array $edit */
use App\Core\Lang;
use App\Core\View;
use App\Services\Serial\SerialProducts;

$e = $edit ?? ['name' => '', 'name_ar' => '', 'icon' => 'bi-ticket-perforated', 'width_mm' => 85.6, 'height_mm' => 53.98, 'bleed_mm' => 2, 'double_sided' => 0, 'default_template_id' => null, 'default_series_id' => null, 'is_active' => 1];
$canEdit = can('serial.settings');
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-tags', 'title' => t('sr.menu.products'), 'sub' => t('sr.products_sub'), 'back' => 'serial/products', 'active' => 'products']); ?>
<div class="row g-3">
  <div class="<?= $canEdit ? 'col-xl-8' : 'col-12' ?>">
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th><?= e(t('sr.product_type')) ?></th><th><?= e(t('sr.format')) ?></th><th><?= e(t('sr.default_template')) ?></th><th><?= e(t('sr.default_series')) ?></th><th class="text-end"><?= e(t('sr.menu.batches_short')) ?></th><th></th></tr></thead><tbody>
      <?php foreach ($products as $p): ?>
        <tr class="<?= (int) $p['is_active'] ? '' : 'opacity-50' ?>">
          <td><i class="bi <?= e($p['icon']) ?> text-primary me-1"></i><b><?= e($p['name']) ?></b><?php if ($p['name_ar']): ?> <span class="text-body-secondary small" dir="rtl"><?= e($p['name_ar']) ?></span><?php endif; ?>
            <div class="small text-body-secondary"><code><?= e($p['code']) ?></code> · <?= (int) $p['is_system'] ? e(t('sr.system')) : e(t('sr.custom')) ?></div></td>
          <td class="small"><?= e(+$p['width_mm'] . ' × ' . +$p['height_mm']) ?> mm · <?= e(t('sr.bleed')) ?> <?= e(+$p['bleed_mm']) ?><?= (int) $p['double_sided'] ? '<br><span class="sr-chip"><i class="bi bi-layers"></i> ' . e(t('sr.duplex')) . '</span>' : '' ?></td>
          <td class="small"><?= $p['template_name'] ? '<a href="' . e(url('serial/templates/' . $p['default_template_id'])) . '">' . e($p['template_name']) . '</a>' : '—' ?><div class="text-body-secondary"><?= (int) $p['templates'] ?> <?= e(t('sr.templates_n')) ?></div></td>
          <td class="small"><?= e($p['series_name'] ?? '—') ?></td>
          <td class="text-end"><?= (int) $p['batches'] ?></td>
          <td class="text-end text-nowrap">
            <?php if (can('serial.generate')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('serial/batch', array_filter(['template' => $p['default_template_id']]))) ?>" title="<?= e(t('sr.produce')) ?>"><i class="bi bi-lightning-charge"></i></a><?php endif; ?>
            <?php if ($canEdit): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('serial/products', ['edit' => $p['id']])) ?>" title="<?= e(t('sr.edit')) ?>"><i class="bi bi-pencil"></i></a><?php endif; ?>
          </td></tr>
      <?php endforeach; ?>
    </tbody></table></div></div>
  </div>
  <?php if ($canEdit): ?>
  <div class="col-xl-4">
    <form class="card sr-sticky" method="post" action="<?= e(url($edit ? 'serial/products/' . $edit['id'] : 'serial/products')) ?>"><?= csrf_field() ?>
      <div class="card-header fw-semibold"><i class="bi bi-<?= $edit ? 'pencil' : 'plus-lg' ?>"></i> <?= e($edit ? t('sr.edit_type') : t('sr.new_type')) ?></div>
      <div class="card-body vstack gap-2">
        <div><label class="form-label small"><?= e(t('sr.name')) ?></label><input class="form-control" name="name" required maxlength="120" value="<?= e($e['name']) ?>"></div>
        <div><label class="form-label small"><?= e(t('sr.name_ar')) ?></label><input class="form-control" name="name_ar" maxlength="120" dir="rtl" value="<?= e((string) $e['name_ar']) ?>"></div>
        <div><label class="form-label small"><?= e(t('sr.icon')) ?></label><div class="d-flex flex-wrap gap-1">
          <?php foreach (SerialProducts::ICONS as $ic): ?><label class="btn btn-sm btn-outline-secondary<?= $e['icon'] === $ic ? ' active' : '' ?>"><input type="radio" class="d-none" name="icon" value="<?= e($ic) ?>"<?= $e['icon'] === $ic ? ' checked' : '' ?> onchange="this.closest('div').querySelectorAll('label').forEach(l=>l.classList.toggle('active',l.contains(this)))"><i class="bi <?= e($ic) ?>"></i></label><?php endforeach; ?></div></div>
        <div class="row g-2"><div class="col-4"><label class="form-label small"><?= e(t('sr.width')) ?> (mm)</label><input class="form-control" type="number" step="0.01" min="10" max="450" name="width_mm" value="<?= e(+$e['width_mm']) ?>" required></div>
          <div class="col-4"><label class="form-label small"><?= e(t('sr.height')) ?> (mm)</label><input class="form-control" type="number" step="0.01" min="10" max="450" name="height_mm" value="<?= e(+$e['height_mm']) ?>" required></div>
          <div class="col-4"><label class="form-label small"><?= e(t('sr.bleed')) ?> (mm)</label><input class="form-control" type="number" step="0.5" min="0" max="10" name="bleed_mm" value="<?= e(+$e['bleed_mm']) ?>"></div></div>
        <div><label class="form-label small"><?= e(t('sr.default_template')) ?></label><select class="form-select" name="default_template_id"><option value="">—</option>
          <?php foreach ($templates as $t): ?><option value="<?= (int) $t['id'] ?>"<?= (int) $e['default_template_id'] === (int) $t['id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
        <div><label class="form-label small"><?= e(t('sr.default_series')) ?></label><select class="form-select" name="default_series_id"><option value="">—</option>
          <?php foreach ($series as $s): ?><option value="<?= (int) $s['id'] ?>"<?= (int) $e['default_series_id'] === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="double_sided" value="1" id="pDs"<?= (int) $e['double_sided'] ? ' checked' : '' ?>><label class="form-check-label" for="pDs"><?= e(t('sr.duplex')) ?></label></div>
        <div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="pAct"<?= (int) $e['is_active'] ? ' checked' : '' ?>><label class="form-check-label" for="pAct"><?= e(t('sr.active')) ?></label></div>
      </div>
      <div class="card-footer d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-floppy"></i> <?= e(t('sr.save')) ?></button>
        <?php if ($edit): ?><a class="btn btn-outline-secondary" href="<?= e(url('serial/products')) ?>"><?= e(t('sr.cancel')) ?></a><?php endif; ?></div>
    </form>
    <?php if ($edit && !(int) $edit['is_system']): ?>
      <form method="post" action="<?= e(url('serial/products/' . $edit['id'] . '/delete')) ?>" class="mt-2" onsubmit="return confirm('<?= e(t('sr.confirm_delete')) ?>')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> <?= e(t('sr.delete')) ?></button></form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
</div>
