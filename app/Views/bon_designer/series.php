<?php
/** Numérotation : séries (préfixe, suffixe, chiffres, prochain numéro), aperçu, verrouillage après usage. @var array $series @var array $templates @var ?array $edit */
use App\Core\Lang;
use App\Core\View;
use App\Services\BonDesigner\BonSeriesService;

$e = $edit ?? ['id' => null, 'name' => '', 'prefix' => 'BC-', 'suffix' => '', 'digits' => 4, 'next_number' => 1, 'template_id' => null, 'is_active' => 1, 'used' => 0];
$used = (int) ($e['used'] ?? 0);
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-123', 'title' => t('bd.numbering'), 'sub' => t('bd.numbering_sub'), 'back' => 'bon-designer/series', 'active' => 'numbering']); ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th><?= e(t('bd.series')) ?></th><th><?= e(t('bd.format')) ?></th><th><?= e(t('bd.next_number')) ?></th><th class="text-end"><?= e(t('bd.used')) ?></th><th></th></tr></thead><tbody>
      <?php foreach ($series as $s): ?>
        <tr class="<?= (int) $s['is_active'] ? '' : 'opacity-50' ?>"><td><div class="fw-semibold"><?= e($s['name']) ?></div><small class="text-body-secondary"><?= e((string) ($s['template_name'] ?? '')) ?></small></td>
          <td><code><?= e($s['prefix']) ?><?= str_repeat('0', (int) $s['digits']) ?><?= e($s['suffix']) ?></code></td>
          <td><span class="bd-num"><?= e(BonSeriesService::format($s, (int) $s['next_number'])) ?></span></td><td class="text-end"><?= (int) $s['used'] ?></td>
          <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('bon-designer/series', ['edit' => $s['id']])) ?>"><i class="bi bi-pencil"></i></a>
            <?php if (!(int) $s['used']): ?><form class="d-inline" method="post" action="<?= e(url('bon-designer/series/' . $s['id'] . '/delete')) ?>" onsubmit="return confirm(<?= e(json_encode(t('bd.confirm_delete'))) ?>)"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form><?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div></div>
    <div class="alert alert-light border small mt-3"><i class="bi bi-shield-lock"></i> <?= e(t('bd.numbering_rules')) ?></div>
  </div>
  <div class="col-lg-5">
    <form class="card" method="post" action="<?= e(url($e['id'] ? 'bon-designer/series/' . $e['id'] : 'bon-designer/series')) ?>" id="seriesForm"><?= csrf_field() ?>
      <div class="card-header fw-semibold"><?= e($e['id'] ? t('bd.edit_series') : t('bd.new_series')) ?></div>
      <div class="card-body row g-3">
        <div class="col-12"><label class="form-label" for="s_name"><?= e(t('bd.name')) ?> *</label><input class="form-control" id="s_name" name="name" maxlength="100" required value="<?= e((string) old('name', $e['name'])) ?>"></div>
        <div class="col-4"><label class="form-label" for="s_prefix"><?= e(t('bd.prefix')) ?></label><input class="form-control" id="s_prefix" name="prefix" maxlength="20" value="<?= e((string) old('prefix', $e['prefix'])) ?>"<?= $used ? ' readonly' : '' ?>></div>
        <div class="col-4"><label class="form-label" for="s_digits"><?= e(t('bd.digits')) ?></label><input class="form-control" id="s_digits" name="digits" type="number" min="1" max="10" value="<?= (int) old('digits', $e['digits']) ?>"<?= $used ? ' readonly' : '' ?>></div>
        <div class="col-4"><label class="form-label" for="s_suffix"><?= e(t('bd.suffix')) ?></label><input class="form-control" id="s_suffix" name="suffix" maxlength="20" value="<?= e((string) old('suffix', $e['suffix'])) ?>"<?= $used ? ' readonly' : '' ?>></div>
        <div class="col-6"><label class="form-label" for="s_next"><?= e(t('bd.start_number')) ?></label><input class="form-control" id="s_next" name="next_number" type="number" min="1" value="<?= (int) old('next_number', $e['next_number']) ?>"></div>
        <div class="col-6"><label class="form-label" for="s_tpl"><?= e(t('bd.default_template')) ?></label><select class="form-select" id="s_tpl" name="template_id"><option value="">—</option>
          <?php foreach ($templates as $tp): ?><option value="<?= (int) $tp['id'] ?>"<?= (int) $e['template_id'] === (int) $tp['id'] ? ' selected' : '' ?>><?= e($tp['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="s_active"<?= (int) $e['is_active'] ? ' checked' : '' ?>><label class="form-check-label" for="s_active"><?= e(t('bd.active')) ?></label></div></div>
        <div class="col-12"><div class="bd-preview-num"><span class="text-body-secondary small"><?= e(t('bd.preview')) ?></span><div id="numPreview" class="bd-num fs-5"></div></div></div>
        <?php if ($used): ?><div class="col-12 small text-warning-emphasis"><i class="bi bi-lock"></i> <?= e(t('bd.format_locked', ['n' => $used])) ?></div><?php endif; ?>
      </div>
      <div class="card-footer d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-check2"></i> <?= e(t('bd.save')) ?></button>
        <?php if ($e['id']): ?><a class="btn btn-outline-secondary" href="<?= e(url('bon-designer/series')) ?>"><?= e(t('bd.cancel')) ?></a><?php endif; ?></div>
    </form>
  </div>
</div>
</div>
<script>
(() => {
  const f = document.getElementById('seriesForm'); const out = document.getElementById('numPreview');
  const upd = () => { const d = Math.max(1, Math.min(10, +f.digits.value || 4)); const n = Math.max(1, +f.next_number.value || 1);
    out.textContent = [0, 1, 2].map(i => f.prefix.value + String(n + i).padStart(d, '0') + f.suffix.value).join('  ·  ') + '  …'; };
  f.addEventListener('input', upd); upd();
})();
</script>
