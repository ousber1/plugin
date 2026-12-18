<?php
/** Données variables : aperçu, correspondance colonnes → champs du modèle. @var array $imp @var ?array $tpl @var array $templates @var array $mapping @var array $rows @var array $missing @var array $samples */
use App\Core\Lang;
use App\Core\View;
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-table', 'title' => $imp['name'], 'sub' => number_format((int) $imp['row_count'], 0, ',', ' ') . ' ' . t('sr.rows') . ' · ' . count($imp['headers']) . ' ' . t('sr.columns'), 'back' => 'serial/data', 'active' => 'data']); ?>
<div class="row g-3">
  <div class="col-xl-5">
    <form class="card" method="post" action="<?= e(url('serial/data/' . $imp['id'] . '/mapping')) ?>"><?= csrf_field() ?>
      <div class="card-header fw-semibold"><i class="bi bi-arrow-left-right"></i> <?= e(t('sr.mapping')) ?></div>
      <div class="card-body">
        <label class="form-label small"><?= e(t('sr.template')) ?></label>
        <select class="form-select mb-3" name="template_id" onchange="location.href='<?= e(url('serial/data/' . $imp['id'])) ?>'+('<?= e(url('serial/data/' . $imp['id'])) ?>'.includes('?')?'&':'?')+'template='+this.value" required>
          <option value="">—</option><?php foreach ($templates as $t): ?><option value="<?= (int) $t['id'] ?>"<?= $tpl && (int) $tpl['id'] === (int) $t['id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select>
        <?php if ($tpl): ?>
          <?php if (!$tpl['fields']): ?><div class="alert alert-light border small"><?= e(t('sr.no_fields')) ?></div><?php endif; ?>
          <?php foreach ($tpl['fields'] as $k => $f): ?>
            <div class="row g-2 align-items-center mb-2"><div class="col-5 small"><b><?= e($f['label']) ?></b><?= $f['required'] ? ' <span class="text-danger">*</span>' : '' ?><div class="text-body-secondary sr-mono">{field.<?= e($k) ?>}</div></div>
              <div class="col-7"><select class="form-select form-select-sm" name="map[<?= e($k) ?>]"><option value=""><?= e($f['default'] !== '' ? t('sr.use_default') . ' : ' . $f['default'] : t('sr.not_mapped')) ?></option>
                <?php foreach ($imp['headers'] as $ci => $h): ?><option value="<?= $ci ?>"<?= isset($mapping[$k]) && (int) $mapping[$k] === $ci ? ' selected' : '' ?>><?= e($h) ?></option><?php endforeach; ?></select></div></div>
          <?php endforeach; ?>
          <?php foreach ($missing as $m): ?><div class="alert alert-warning small py-1 px-2 mb-1"><i class="bi bi-exclamation-triangle"></i> <?= e($m) ?></div><?php endforeach; ?>
        <?php endif; ?>
      </div>
      <?php if ($tpl): ?><div class="card-footer d-flex flex-wrap gap-2"><button class="btn btn-outline-primary"><i class="bi bi-floppy"></i> <?= e(t('sr.save_mapping')) ?></button>
        <button class="btn btn-primary" name="then" value="batch"><i class="bi bi-lightning-charge"></i> <?= e(t('sr.continue_batch')) ?></button></div><?php endif; ?>
    </form>
    <form method="post" action="<?= e(url('serial/data/' . $imp['id'] . '/delete')) ?>" class="mt-2" onsubmit="return confirm('<?= e(t('sr.confirm_delete')) ?>')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> <?= e(t('sr.delete')) ?></button></form>
  </div>
  <div class="col-xl-7">
    <?php if ($samples): ?>
    <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-eye"></i> <?= e(t('sr.first_middle_last')) ?></div>
      <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th></th><?php foreach ($tpl['fields'] as $f): ?><th><?= e($f['label']) ?></th><?php endforeach; ?></tr></thead><tbody>
        <?php foreach (array_values($samples) as $si => $s): ?><tr><th class="small text-body-secondary"><?= e([t('sr.first'), t('sr.middle'), t('sr.last')][$si] ?? '') ?></th><?php foreach ($tpl['fields'] as $k => $f): ?><td dir="auto"><?= e($s[$k] ?? '') ?></td><?php endforeach; ?></tr><?php endforeach; ?>
      </tbody></table></div></div>
    <?php endif; ?>
    <div class="card"><div class="card-header fw-semibold"><i class="bi bi-table"></i> <?= e(t('sr.data_preview')) ?></div>
      <div class="table-responsive" style="max-height:32rem"><table class="table table-sm table-striped mb-0 small"><thead class="sticky-top"><tr><th>#</th><?php foreach ($imp['headers'] as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><td class="text-body-secondary"><?= (int) $r['row_no'] ?></td><?php foreach ($imp['headers'] as $ci => $h): ?><td dir="auto"><?= e((string) ($r['values'][$ci] ?? '')) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php if ((int) $imp['row_count'] > count($rows)): ?><div class="card-footer small text-body-secondary"><?= e(sprintf(t('sr.more_rows'), (int) $imp['row_count'] - count($rows))) ?></div><?php endif; ?></div>
  </div>
</div>
</div>
