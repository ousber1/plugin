<?php
/** Smart imposition : types d'imposition + liste des projets. Variables : $rows, $p, $mode, $status, $q, $papers, $counts */
use App\Core\Lang;
use App\Services\CustomerService;
use App\Services\ImpositionService;

$byStatus = array_column($counts, 'n', 'status');
$total = array_sum(array_map('intval', $byStatus));
$canManage = can('imposition.manage');
?>
<div class="imp-index" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-grid-1x2"></i> <?= e(t('imp.title')) ?></h1>
    <p class="text-body-secondary mb-0"><?= e(t('imp.list.start_help')) ?></p></div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <form method="post" action="<?= e(url('imposition/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('imp.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="imposition">
      <?php foreach (Lang::LOCALES as $loc => $locLabel): ?>
        <button class="btn btn-outline-secondary<?= Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button>
      <?php endforeach; ?>
    </form>
    <?php if (can('imposition.settings')): ?><a class="btn btn-outline-secondary" href="<?= e(url('imposition/papers')) ?>"><i class="bi bi-file-earmark-ruled"></i> <?= e(t('imp.papers')) ?></a><?php endif; ?>
  </div>
</div>

<?php if ($canManage): ?>
<section class="card mb-4" id="new"><div class="card-body">
  <form method="post" action="<?= e(url('imposition/create')) ?>" id="impNewForm"><?= csrf_field() ?>
    <div class="row g-2 align-items-end mb-3">
      <div class="col-md-4"><label class="form-label small" for="npName"><?= e(t('imp.name')) ?></label><input class="form-control" id="npName" name="name" maxlength="190" placeholder="<?= e(t('imp.mode.business_cards')) ?> — …"></div>
      <div class="col-md-4"><label class="form-label small" for="npCustomer"><?= e(t('imp.customer')) ?></label>
        <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>"><input class="form-control" id="npCustomer" data-lookup-input autocomplete="off" placeholder="<?= e(t('imp.customer_search')) ?>"><input type="hidden" name="customer_id" data-lookup-value></div></div>
      <div class="col-md-4"><label class="form-label small" for="npPaper"><?= e(t('imp.paper')) ?></label><select class="form-select" id="npPaper" name="paper_id">
        <option value=""><?= e(t('imp.auto_short')) ?></option>
        <?php foreach ($papers as $pa): ?><option value="<?= (int) $pa['id'] ?>"><?= e($pa['name']) ?> — <?= e(number_fr((float) $pa['sheet_w_mm'], 0)) ?> × <?= e(number_fr((float) $pa['sheet_h_mm'], 0)) ?> mm</option><?php endforeach; ?>
      </select></div>
    </div>
    <div class="imp-modes">
      <?php foreach (ImpositionService::MODES as $k => [$icon, $preset, $size]): ?>
        <button class="imp-mode" name="mode" value="<?= e($k) ?>">
          <i class="bi <?= e($icon) ?>"></i>
          <span class="fw-semibold"><?= e(t('imp.mode.' . $k)) ?></span>
          <small class="text-body-secondary"><?= e(t('imp.mode_help.' . $k)) ?></small>
        </button>
      <?php endforeach; ?>
    </div>
  </form>
</div></section>
<?php endif; ?>

<form class="card card-body mb-3" method="get" action="<?= e(url('imposition')) ?>"><?= route_field('imposition') ?>
  <div class="d-flex flex-wrap gap-1 mb-2">
    <a class="btn btn-sm <?= $status === '' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('imposition')) ?>"><?= e(t('imp.list.all_status')) ?> <span class="badge text-bg-light"><?= $total ?></span></a>
    <?php foreach (ImpositionService::STATUSES as $k => $c): if (empty($byStatus[$k])) { continue; } ?>
      <a class="btn btn-sm <?= $status === $k ? 'btn-' . $c : 'btn-outline-' . $c ?>" href="<?= e(url('imposition') . (str_contains(url('imposition'), '?') ? '&' : '?') . 'status=' . $k) ?>"><?= e(t('imp.status.' . $k)) ?> <span class="badge text-bg-light"><?= (int) $byStatus[$k] ?></span></a>
    <?php endforeach; ?>
  </div>
  <div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small" for="fMode"><?= e(t('imp.mode')) ?></label><select class="form-select" id="fMode" name="mode"><option value=""><?= e(t('imp.list.all_modes')) ?></option>
      <?php foreach (ImpositionService::MODES as $k => $_): ?><option value="<?= e($k) ?>" <?= $mode === $k ? 'selected' : '' ?>><?= e(t('imp.mode.' . $k)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small" for="fStatus"><?= e(t('imp.workflow')) ?></label><select class="form-select" id="fStatus" name="status"><option value=""><?= e(t('imp.list.all_status')) ?></option>
      <?php foreach (ImpositionService::STATUSES as $k => $_): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e(t('imp.status.' . $k)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label small" for="fQ"><?= e(t('imp.list.filter')) ?></label><input type="search" class="form-control" id="fQ" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('imp.list.search')) ?>"></div>
    <div class="col-md-2"><button class="btn btn-dark w-100"><i class="bi bi-funnel"></i> <?= e(t('imp.list.filter')) ?></button></div>
  </div>
</form>

<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th><?= e(t('imp.list.number')) ?></th><th><?= e(t('imp.mode')) ?></th><th><?= e(t('imp.customer')) ?></th><th><?= e(t('imp.list.sheet')) ?></th>
    <th class="text-end"><?= e(t('imp.designs')) ?></th><th class="text-end"><?= e(t('imp.st.copies')) ?></th><th class="text-end"><?= e(t('imp.sheets')) ?></th>
    <th class="text-end"><?= e(t('imp.st.utilization')) ?></th><th class="text-end"><?= e(t('imp.st.cost')) ?></th><th><?= e(t('imp.workflow')) ?></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="10"><div class="hoc-empty"><i class="bi bi-grid-1x2"></i><?= e(t('imp.list.empty')) ?></div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a class="fw-semibold" href="<?= e(url('imposition/' . $r['id'])) ?>"><?= e($r['name']) ?></a>
        <div class="small text-body-secondary"><?= e($r['number']) ?> · <?= e(format_date($r['updated_at'] ?? $r['created_at'], true)) ?><?= $r['po_number'] ? ' · ' . e($r['po_number']) : '' ?></div></td>
      <td class="text-nowrap"><i class="bi <?= e(ImpositionService::MODES[$r['mode']][0] ?? 'bi-grid') ?>"></i> <?= e(t('imp.mode.' . $r['mode'])) ?><?= (int) $r['duplex'] ? ' <span class="badge text-bg-info">' . e(t('imp.rv')) . '</span>' : '' ?></td>
      <td><?= $r['customer_id'] ? e(CustomerService::displayName($r)) : '<span class="text-body-secondary">—</span>' ?></td>
      <td class="text-nowrap small"><?= e($r['paper_name'] ?? '') ?><div class="text-body-secondary"><?= e(number_fr((float) $r['sheet_w_mm'], 0)) ?> × <?= e(number_fr((float) $r['sheet_h_mm'], 0)) ?> mm</div></td>
      <td class="text-end"><?= (int) $r['designs'] ?></td>
      <td class="text-end text-nowrap"><?= e(number_fr((float) $r['placed_copies'], 0)) ?> / <?= e(number_fr((float) $r['total_copies'], 0)) ?></td>
      <td class="text-end"><?= e(number_fr((float) $r['sheets_net'] + (float) $r['sheets_waste'], 0)) ?></td>
      <td class="text-end"><?= e(number_fr((float) $r['utilization'], 1)) ?> %</td>
      <td class="text-end text-nowrap"><?= e(money((float) $r['total_cost'])) ?></td>
      <td><span class="badge text-bg-<?= e(ImpositionService::STATUSES[$r['status']] ?? 'secondary') ?>"><?= e(t('imp.status.' . $r['status'])) ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
</div>
