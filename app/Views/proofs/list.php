<?php
/** Liste filtrée des BAT. @var array $rows @var \App\Core\Paginator $p @var array $f @var string $active @var array $users @var array $customers */
use App\Core\Lang;
use App\Services\Proof\ProofService;
?>
<div class="cp" dir="<?= e(Lang::dir()) ?>">
<?php \App\Core\View::partial('cp_head', ['icon' => 'bi-collection', 'title' => e(t('cp.menu.' . $active)), 'sub' => e(t('cp.list_sub', ['n' => $p->total ?? count($rows)])), 'active' => $active, 'back' => 'proofs/list',
    'actions' => can('proofs.manage') ? '<a class="btn btn-primary" href="' . e(url('proofs/create')) . '"><i class="bi bi-plus-lg"></i> ' . e(t('cp.menu.create')) . '</a>' : '']); ?>
<form class="cp-panel p-3 mb-3" method="get" action="<?= e(url('proofs/list')) ?>">
  <div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small"><?= e(t('cp.filter.search')) ?></label><input class="form-control form-control-sm" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e(t('cp.filter.search_ph')) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label small"><?= e(t('cp.f.status')) ?></label><select class="form-select form-select-sm" name="status">
      <option value=""><?= e(t('cp.filter.all')) ?></option>
      <?php foreach (['waiting', 'revisions', 'open'] as $g): ?><option value="<?= $g ?>"<?= $f['status'] === $g ? ' selected' : '' ?>><?= e(t('cp.group.' . $g)) ?></option><?php endforeach; ?>
      <optgroup label="<?= e(t('cp.f.status')) ?>"><?php foreach (ProofService::STATUSES as $s): ?><option value="<?= $s ?>"<?= $f['status'] === $s ? ' selected' : '' ?>><?= e(t('cp.status.' . $s)) ?></option><?php endforeach; ?></optgroup>
    </select></div>
    <div class="col-6 col-md-2"><label class="form-label small"><?= e(t('cp.f.category')) ?></label><select class="form-select form-select-sm" name="category"><option value=""><?= e(t('cp.filter.all')) ?></option>
      <?php foreach (ProofService::CATEGORIES as $c): ?><option value="<?= $c ?>"<?= $f['category'] === $c ? ' selected' : '' ?>><?= e(t('cp.cat.' . $c)) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small"><?= e(t('cp.f.employee')) ?></label><select class="form-select form-select-sm" name="user_id"><option value=""><?= e(t('cp.filter.all')) ?></option>
      <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) $f['user_id'] === (int) $u['id'] ? ' selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small"><?= e(t('cp.f.deadline')) ?></label><select class="form-select form-select-sm" name="deadline"><option value=""><?= e(t('cp.filter.all')) ?></option>
      <?php foreach (['overdue', 'today', 'week'] as $d): ?><option value="<?= $d ?>"<?= $f['deadline'] === $d ? ' selected' : '' ?>><?= e(t('cp.filter.dl_' . $d)) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-1"><button class="btn btn-sm btn-dark w-100"><i class="bi bi-funnel"></i></button></div>
    <div class="col-6 col-md-2"><label class="form-label small"><?= e(t('cp.filter.from')) ?></label><input type="date" class="form-control form-control-sm" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label small"><?= e(t('cp.filter.to')) ?></label><input type="date" class="form-control form-control-sm" name="to" value="<?= e($f['to']) ?>"></div>
    <?php if ($f['customer_id']): ?><input type="hidden" name="customer_id" value="<?= (int) $f['customer_id'] ?>"><div class="col-md-4 small text-body-secondary"><?= e(t('cp.f.customer')) ?> : <?= e(($customers[0]['company_name'] ?? '') ?: ($customers[0]['full_name'] ?? '')) ?> <a href="<?= e(url('proofs/list', array_diff_key($f, ['customer_id' => 1]))) ?>">×</a></div><?php endif; ?>
  </div>
</form>
<?php if ($rows): ?>
  <div class="cp-grid"><?php foreach ($rows as $r) { \App\Core\View::partial('cp_card', ['r' => $r]); } ?></div>
  <div class="mt-3"><?php \App\Core\View::partial('pagination', ['p' => $p]); ?></div>
<?php else: ?>
  <div class="cp-panel p-5 text-center text-body-secondary"><i class="bi bi-search fs-1 d-block mb-2"></i><?= e(t('cp.none')) ?></div>
<?php endif; ?>
</div>
