<?php
/** Un bon : ses deux pages (original + duplicata, même numéro), valeurs, impression, annulation. */
use App\Controllers\BonDesignerController;
use App\Core\Lang;
use App\Core\View;
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-file-earmark-text', 'title' => $d['number'], 'sub' => $d['series_name'] . ' · ' . ($tpl['name'] ?? ''), 'back' => 'bon-designer/documents/' . $d['id'], 'active' => 'export']); ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3"><div class="card-body">
      <div class="d-flex flex-wrap gap-2 align-items-center mb-3"><span class="badge text-bg-<?= e(BonDesignerController::STATUS_BADGE[$d['status']]) ?> fs-6"><?= e(t('bd.status.' . $d['status'])) ?></span>
        <span class="small text-body-secondary"><?= e(t('bd.created_by')) ?> <?= e((string) $d['creator']) ?>, <?= e(date('d/m/Y H:i', strtotime((string) $d['created_at']))) ?> · <?= (int) $d['print_count'] ?> <?= e(t('bd.prints')) ?></span></div>
      <?php if ($d['status'] === 'cancelled'): ?><div class="alert alert-secondary small"><i class="bi bi-x-octagon"></i> <?= e(t('bd.cancel_reason')) ?> : <?= e((string) $d['cancel_reason']) ?></div><?php endif; ?>
      <div class="bd-pair">
        <?php foreach ($pages as $pg): ?>
          <div class="bd-pair-page<?= $pg['copy_type'] === 'duplicate' ? ' dup' : '' ?>"><span class="bd-pair-no"><?= (int) $pg['page_no'] ?></span><div class="bd-num"><?= e($d['number']) ?></div><div class="small"><?= e($pg['label']) ?></div><div class="small text-body-secondary">A5 · 148 × 210 mm</div></div>
        <?php endforeach; ?>
      </div>
    </div></div>
    <?php if ($tpl && $d['status'] !== 'cancelled' && can('bon.generate')): ?>
      <form method="post" action="<?= e(url('bon-designer/documents/' . $d['id'] . '/update')) ?>" class="card"><?= csrf_field() ?>
        <div class="card-header fw-semibold"><i class="bi bi-pencil-square"></i> <?= e($data ? t('bd.values') : t('bd.fill_this')) ?></div>
        <div class="card-body"><?php View::partial('bd_fill_fields', ['tpl' => $tpl, 'table' => $table, 'data' => $data ?? []]); ?></div>
        <div class="card-footer text-end"><button class="btn btn-primary"><i class="bi bi-check2"></i> <?= e(t('bd.save')) ?></button></div>
      </form>
    <?php endif; ?>
  </div>
  <div class="col-lg-5">
    <?php if ($d['status'] !== 'cancelled'): ?>
      <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-printer"></i> <?= e(t('bd.print_export')) ?></div><div class="card-body">
        <?php View::partial('bd_print_form', ['hidden' => ['ids' => [$d['id']]], 'defaultMode' => $defaultMode, 'docs' => 1]); ?></div></div>
    <?php endif; ?>
    <div class="card mb-3"><div class="card-header fw-semibold"><?= e(t('bd.generation')) ?></div><div class="card-body small">
      <a href="<?= e(url('bon-designer/generations/' . $d['log_id'])) ?>"><span class="bd-num"><?= e($d['first_number']) ?></span><?= $d['first_number'] !== $d['last_number'] ? ' → <span class="bd-num">' . e($d['last_number']) . '</span>' : '' ?></a>
      <?php if ($d['source_type']): ?><div class="mt-1"><?= e(t('bd.source')) ?> : <?= e(t('bd.' . $d['source_type'])) ?> #<?= (int) $d['source_id'] ?></div><?php endif; ?></div></div>
    <?php if ($prints): ?><div class="card mb-3"><div class="card-header fw-semibold"><?= e(t('bd.history')) ?></div><ul class="list-group list-group-flush small">
      <?php foreach ($prints as $h): ?><li class="list-group-item"><?= e(t('bd.mode.' . $h['mode'])) ?> · <?= e(t('bd.output.' . $h['output'])) ?> — <?= e((string) $h['full_name']) ?>, <?= e(date('d/m/Y H:i', strtotime((string) $h['created_at']))) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <?php if ($d['status'] !== 'cancelled' && can('bon.generate')): ?>
      <form method="post" action="<?= e(url('bon-designer/documents/' . $d['id'] . '/cancel')) ?>" class="card border-danger-subtle"><?= csrf_field() ?><div class="card-body">
        <label class="form-label small" for="cr"><?= e(t('bd.cancel_form')) ?></label><div class="input-group input-group-sm"><input class="form-control" id="cr" name="reason" required minlength="3" maxlength="255" placeholder="<?= e(t('bd.cancel_reason')) ?>">
        <button class="btn btn-outline-danger" onclick="return confirm(<?= e(json_encode(t('bd.confirm_cancel'))) ?>)"><i class="bi bi-x-octagon"></i> <?= e(t('bd.cancel_btn')) ?></button></div>
        <div class="form-text"><?= e(t('bd.cancel_help')) ?></div></div></form>
    <?php endif; ?>
  </div>
</div>
</div>
