<?php use App\Services\Portal\PortalFiles; ?>
<div class="op-title"><div><h1><?= e(t('op.my_files')) ?></h1><p><?= e(t('op.files_page_sub')) ?></p></div></div>
<?php if (!$files): ?><div class="op-card op-empty"><i class="bi bi-folder2"></i><?= e(t('op.no_files')) ?></div><?php else: ?>
<div class="op-card"><div class="table-responsive"><table class="table op-table mb-0">
  <thead><tr><th><?= e(t('op.file')) ?></th><th><?= e(t('op.order')) ?></th><th><?= e(t('op.date')) ?></th><th></th></tr></thead>
  <tbody><?php foreach ($files as $f): $w = (array) json_decode((string) $f['warnings'], true); ?><tr class="<?= $f['superseded_at'] ? 'opacity-50' : '' ?>">
    <td><strong class="small"><?= e($f['original_name']) ?></strong> <span class="badge text-bg-light border">v<?= (int) $f['version_no'] ?></span>
      <div class="small op-muted"><?= e($f['item_label'] ?: '') ?> · <?= e(number_format($f['file_size'] / 1048576, 1, ',', ' ')) ?> Mo</div>
      <?php foreach ($w as $x): ?><div class="op-warn text-warning-emphasis"><i class="bi bi-exclamation-triangle"></i> <?= e(PortalFiles::warningText($x)) ?></div><?php endforeach; ?></td>
    <td><a href="<?= e(url('client/orders/' . $f['tracking_token'], ['tab' => 'files'])) ?>"><?= e($f['number']) ?></a></td>
    <td class="small text-nowrap"><?= e(format_date($f['created_at'], true)) ?></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('client/orders/' . $f['tracking_token'] . '/file/' . $f['id'], ['dl' => 1])) ?>" aria-label="<?= e(t('op.download')) ?>"><i class="bi bi-download"></i></a></td></tr><?php endforeach; ?></tbody>
</table></div></div><?php endif; ?>
