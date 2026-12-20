<?php
/**
 * Fiche d'une création papeterie.
 * @var array $d @var ?array $spec @var array $calc @var ?array $costing @var array $preflight @var array $versions @var ?array $reservation
 * @var array $reservations @var array $series @var array $profiles @var array $papers @var array $machines @var array $users
 * @var array $checklist @var array $jobs @var array $activity @var string $tab
 */
use App\Services\Stationery\StationeryCarnet;
use App\Services\Stationery\StationeryCatalog;
use App\Services\Stationery\StationeryDesigns;
use App\Services\Stationery\StationeryImposition;

$id = (int) $d['id'];
$editable = in_array($d['status'], StationeryDesigns::EDITABLE, true);
$isCarnet = (int) $d['type']['is_carnet'] === 1;
$numbered = (int) $d['type']['is_numbered'] === 1 || $isCarnet;
$ordered = (bool) $d['sales_order_id'];
$title = $d['title'];
$sub = $d['number'] . ' · ' . $d['customer_name'] . ' · ' . $d['type_name'];
$icon = 'bi-file-earmark-richtext';
$actions = '';
if ($editable && can('stationery.edit')) {
    $actions .= '<a class="btn btn-primary" href="' . e(url('stationery/designs/' . $id . '/studio')) . '"><i class="bi bi-vector-pen"></i> ' . e(t('st.open_studio')) . '</a>';
}
if (can('stationery.export')) {
    $actions .= '<div class="btn-group"><a class="btn btn-outline-secondary" target="_blank" href="' . e(url('stationery/designs/' . $id . '/pdf')) . '"><i class="bi bi-filetype-pdf"></i> ' . e(t('st.pdf_proof')) . '</a>'
        . '<button class="btn btn-outline-secondary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-label="' . e(t('st.export')) . '"></button><ul class="dropdown-menu dropdown-menu-end">'
        . '<li><a class="dropdown-item" href="' . e(url('stationery/designs/' . $id . '/pdf', ['dl' => 1])) . '"><i class="bi bi-download"></i> ' . e(t('st.pdf_proof')) . '</a></li>'
        . '<li><a class="dropdown-item" href="' . e(url('stationery/designs/' . $id . '/svg', ['dl' => 1])) . '"><i class="bi bi-filetype-svg"></i> SVG (' . e(t('st.recto')) . ')</a></li>'
        . ((int) $d['layout']['page']['sides'] === 2 ? '<li><a class="dropdown-item" href="' . e(url('stationery/designs/' . $id . '/svg', ['dl' => 1, 'side' => 1])) . '"><i class="bi bi-filetype-svg"></i> SVG (' . e(t('st.verso')) . ')</a></li>' : '')
        . '<li><button class="dropdown-item" data-raster="png"><i class="bi bi-filetype-png"></i> PNG 300 dpi</button></li>'
        . '<li><button class="dropdown-item" data-raster="jpeg"><i class="bi bi-filetype-jpg"></i> JPEG 300 dpi</button></li>'
        . (!in_array($d['status'], ['draft', 'design', 'waiting_info', 'waiting_approval', 'cancelled'], true)
            ? '<li><hr class="dropdown-divider"></li><li><a class="dropdown-item" href="' . e(url('stationery/designs/' . $id . '/pdf', ['mode' => 'print', 'dl' => 1])) . '"><i class="bi bi-printer"></i> ' . e(t('st.pdf_print')) . '</a></li>' : '')
        . '</ul></div>';
}
require __DIR__ . '/_head.php';
$flow = ['draft', 'design', 'waiting_approval', 'approved', 'ready', 'printing', 'finishing', 'quality_control', 'ready_delivery', 'delivered'];
$pos = array_search($d['status'], $flow, true);
$tabs = ['overview' => ['bi-card-text', t('st.tab.overview')]];
if ($isCarnet) {
    $tabs['carnet'] = ['bi-journals', t('st.tab.carnet')];
}
if (can('stationery.pricing.view')) {
    $tabs['costing'] = ['bi-calculator', t('st.tab.costing')];
}
if ($numbered) {
    $tabs['numbering'] = ['bi-123', t('st.tab.numbering')];
}
$tabs['imposition'] = ['bi-grid-3x3', t('st.tab.imposition')];
$tabs['versions'] = ['bi-clock-history', t('st.tab.versions') . ' (' . count($versions) . ')'];
$tabs['production'] = ['bi-printer', t('st.tab.production')];
$tabs['activity'] = ['bi-activity', t('st.tab.activity')];
if (!isset($tabs[$tab])) {
    $tab = 'overview';
}
$pfColor = $preflight['errors'] ? '#dc3545' : ($preflight['warnings'] ? '#fd7e14' : '#198754');
$copies = StationeryCarnet::printCopies($spec);
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>" id="stDesign" data-svg="<?= e(url('stationery/designs/' . $id . '/svg')) ?>" data-name="<?= e(substr(StationeryDesigns::fileName($d, 'proof'), 0, -4)) ?>"
  data-w="<?= e((string) ($d['layout']['page']['w'] + 2 * $d['layout']['page']['bleed'])) ?>" data-h="<?= e((string) ($d['layout']['page']['h'] + 2 * $d['layout']['page']['bleed'])) ?>">
<div class="st-card py-2 d-flex flex-wrap gap-3 align-items-center">
  <?php $s = $d['status']; require __DIR__ . '/_status.php'; ?>
  <div class="st-flow"><?php foreach ($flow as $i => $f): ?><span class="<?= $f === $d['status'] ? 'now' : ($pos !== false && $i < $pos ? 'done' : '') ?>"><?= e(t('st.status.' . $f)) ?></span><?php endforeach; ?></div>
  <?php if ($d['deadline']): ?><span class="ms-auto small"><i class="bi bi-calendar-event"></i> <?= e(format_date($d['deadline'])) ?></span><?php endif; ?>
</div>

<?php if ((int) $d['type']['is_medical']): ?>
  <div class="st-medical mb-3"><i class="bi bi-shield-exclamation"></i> <?= e(t('st.medical_rule')) ?>
    <?php if ($d['profile'] && $d['profile']['medical_verified_at']): ?><br><strong><?= e(t('st.medical_verified_on', ['d' => format_date($d['profile']['medical_verified_at'])])) ?></strong><?php endif; ?></div>
<?php endif; ?>

<ul class="nav nav-tabs st-tabs mb-3">
  <?php foreach ($tabs as $k => [$ic, $lbl]): ?><li class="nav-item"><a class="nav-link<?= $k === $tab ? ' active' : '' ?>" href="<?= e(url('stationery/designs/' . $id, ['tab' => $k])) ?>"><i class="bi <?= e($ic) ?>"></i> <?= e($lbl) ?></a></li><?php endforeach; ?>
</ul>

<?php if ($tab === 'overview'): ?>
<div class="row g-3">
  <div class="col-xl-8">
    <form class="st-card" method="post" action="<?= e(url('stationery/designs/' . $id)) ?>">
      <?= csrf_field() ?><input type="hidden" name="tab" value="overview">
      <h2><i class="bi bi-sliders"></i> <?= e(t('st.specs')) ?></h2>
      <fieldset <?= $editable && can('stationery.edit') ? '' : 'disabled' ?>>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label"><?= e(t('st.title_label')) ?></label><input class="form-control" name="title" maxlength="190" value="<?= e($d['title']) ?>"></div>
        <div class="col-md-6"><label class="form-label"><?= e(t('st.profile')) ?></label><select class="form-select" name="profile_id"><option value=""><?= e(t('st.no_profile')) ?></option>
          <?php foreach ($profiles as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $d['profile_id'] ? 'selected' : '' ?>><?= e($p['label']) ?></option><?php endforeach; ?></select>
          <div class="form-text"><a href="<?= e($d['profile_id'] ? url('stationery/profiles/' . $d['profile_id']) : url('stationery/profiles/new', ['customer_id' => $d['customer_id']])) ?>"><?= e($d['profile_id'] ? t('st.profile_edit') : t('st.profile_create')) ?></a></div></div>
        <div class="col-md-3"><label class="form-label"><?= e($isCarnet ? t('st.books') : t('st.qty')) ?></label><input class="form-control" type="number" min="1" name="quantity" value="<?= (int) $d['quantity'] ?>" <?= $isCarnet ? 'readonly title="' . e(t('st.qty_from_carnet')) . '"' : '' ?>></div>
        <div class="col-md-3"><label class="form-label"><?= e(t('st.deadline')) ?></label><input class="form-control" type="date" name="deadline" value="<?= e((string) $d['deadline']) ?>"></div>
        <div class="col-md-3"><label class="form-label"><?= e(t('st.paper')) ?></label><select class="form-select" name="paper_id"><option value=""><?= e(t('st.default')) ?></option>
          <?php foreach ($papers as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $d['paper_id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label"><?= e(t('st.machine')) ?></label><select class="form-select" name="machine_id"><option value=""><?= e(t('st.none_short')) ?></option>
          <?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $m['id'] === (int) $d['machine_id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
        <?php if ($numbered): ?>
          <div class="col-md-6"><label class="form-label"><?= e(t('st.series')) ?></label><select class="form-select" name="numbering_id" <?= $reservation ? 'disabled' : '' ?>><option value=""><?= e(t('st.none_short')) ?></option>
            <?php foreach ($series as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === (int) $d['numbering_id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
            <div class="form-text"><a href="<?= e(url('stationery/numbering', ['customer_id' => $d['customer_id']])) ?>"><?= e(t('st.series_create')) ?></a></div></div>
        <?php endif; ?>
        <div class="col-md-6"><label class="form-label"><?= e(t('st.assignee')) ?></label><select class="form-select" name="assigned_to"><option value=""><?= e(t('st.none_short')) ?></option>
          <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === (int) $d['assigned_to'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label"><?= e(t('st.finishing')) ?></label><div class="d-flex flex-wrap gap-3">
          <?php foreach (['lamination_matte', 'lamination_gloss', 'rounded_corners', 'folding', 'drilling', 'varnish', 'stamping'] as $fin): ?>
            <label class="form-check"><input class="form-check-input" type="checkbox" name="finishing[]" value="<?= e($fin) ?>" <?= in_array($fin, $d['finishing'], true) ? 'checked' : '' ?>> <?= e(t('st.fin.' . $fin)) ?></label>
          <?php endforeach; ?><input type="hidden" name="finishing[]" value=""></div></div>
        <div class="col-12"><label class="form-label"><?= e(t('st.instructions')) ?></label><textarea class="form-control" name="instructions" rows="2" maxlength="4000"><?= e((string) $d['instructions']) ?></textarea></div>
      </div>
      <button class="btn btn-primary mt-3"><i class="bi bi-floppy"></i> <?= e(t('st.save')) ?></button>
      </fieldset>
    </form>

    <div class="st-card"><h2><i class="bi bi-shield-check"></i> <?= e(t('st.preflight')) ?>
        <span class="ms-auto st-score" style="--c:<?= e($pfColor) ?>;--v:<?= (int) $preflight['score'] ?>" data-v="<?= (int) $preflight['score'] ?>"></span></h2>
      <?php if (!$preflight['issues']): ?><p class="text-success mb-0"><i class="bi bi-check2-circle"></i> <?= e(t('st.pf.all_good')) ?></p><?php endif; ?>
      <?php foreach ($preflight['issues'] as $is): ?>
        <div class="st-issue"><i class="bi <?= $is['level'] === 'error' ? 'bi-x-octagon-fill' : ($is['level'] === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill') ?> <?= e($is['level']) ?>"></i><span><?= e($is['message']) ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="st-card"><h2><i class="bi bi-lightning-charge"></i> <?= e(t('st.next_step')) ?></h2>
      <?php if (in_array($d['status'], ['draft', 'design', 'waiting_info', 'approved'], true) && can('stationery.approvals.manage')): ?>
        <form method="post" action="<?= e(url('stationery/designs/' . $id . '/proof')) ?>" class="mb-2"><?= csrf_field() ?>
          <input class="form-control form-control-sm mb-2" name="note" maxlength="255" placeholder="<?= e(t('st.proof_note')) ?>">
          <label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="notify" value="1" checked> <?= e(t('st.notify_customer')) ?></label>
          <button class="btn btn-warning w-100"><i class="bi bi-send"></i> <?= e($d['status'] === 'approved' ? t('st.proof_resend') : t('st.proof_send')) ?></button></form>
      <?php endif; ?>
      <?php if ($d['status'] === 'waiting_approval'): ?>
        <div class="alert alert-warning py-2 small"><?= e(t('st.waiting_customer', ['p' => (string) $d['proof_number']])) ?></div>
        <div class="d-flex gap-2 flex-wrap">
          <?php if ($d['proof_id']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('proofs/' . $d['proof_id'])) ?>"><i class="bi bi-images"></i> <?= e(t('st.open_proof')) ?></a><?php endif; ?>
          <form method="post" action="<?= e(url('stationery/designs/' . $id . '/proof-sync')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-repeat"></i> <?= e(t('st.proof_sync')) ?></button></form>
          <?php if (can('stationery.approvals.manage')): ?><form method="post" action="<?= e(url('stationery/designs/' . $id . '/proof')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-warning"><i class="bi bi-send"></i> <?= e(t('st.proof_resend')) ?></button></form><?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if ($d['status'] === 'approved' && !$ordered): ?>
        <div class="alert alert-success py-2 small mt-2"><i class="bi bi-patch-check"></i> <?= e(t('st.approved_ready')) ?></div>
        <?php if (can('stationery.production.manage')): ?><form method="post" action="<?= e(url('stationery/designs/' . $id . '/order')) ?>" onsubmit="return confirm(<?= e(json_encode(t('st.order_confirm'))) ?>)"><?= csrf_field() ?>
          <button class="btn btn-success w-100"><i class="bi bi-cart-check"></i> <?= e(t('st.order_create')) ?></button></form><?php endif; ?>
      <?php endif; ?>
      <?php if (!$ordered && !$d['quotation_id'] && can('stationery.pricing.view') && !in_array($d['status'], ['cancelled'], true)): ?>
        <form method="post" action="<?= e(url('stationery/designs/' . $id . '/quote')) ?>" class="mt-2"><?= csrf_field() ?><button class="btn btn-outline-primary w-100 btn-sm"><i class="bi bi-file-earmark-text"></i> <?= e(t('st.quote_create')) ?></button></form>
      <?php endif; ?>
      <dl class="row small mt-3 mb-0">
        <?php if ($d['quotation_id']): ?><dt class="col-5"><?= e(t('st.quotation')) ?></dt><dd class="col-7"><a href="<?= e(url('quotations/' . $d['quotation_id'])) ?>"><?= e($d['quotation_number']) ?></a></dd><?php endif; ?>
        <?php if ($d['sales_order_id']): ?><dt class="col-5"><?= e(t('st.sales_order')) ?></dt><dd class="col-7"><a href="<?= e(url('sales-orders/' . $d['sales_order_id'])) ?>"><?= e($d['sales_order_number']) ?></a></dd><?php endif; ?>
        <?php if ($d['production_order_id']): ?><dt class="col-5"><?= e(t('st.production_order')) ?></dt><dd class="col-7"><a href="<?= e(url('production/' . $d['production_order_id'])) ?>"><?= e($d['production_number']) ?></a> <small class="text-body-secondary"><?= e((string) $d['production_status']) ?></small></dd><?php endif; ?>
        <?php if ($d['proof_id']): ?><dt class="col-5"><?= e(t('st.proof')) ?></dt><dd class="col-7"><a href="<?= e(url('proofs/' . $d['proof_id'])) ?>"><?= e($d['proof_number']) ?></a> <small class="text-body-secondary"><?= e((string) $d['proof_status']) ?></small></dd><?php endif; ?>
        <?php if ($d['template_name']): ?><dt class="col-5"><?= e(t('st.template')) ?></dt><dd class="col-7"><?= e($d['template_name']) ?></dd><?php endif; ?>
        <dt class="col-5"><?= e(t('st.format')) ?></dt><dd class="col-7"><?= e($d['layout']['page']['w'] . ' × ' . $d['layout']['page']['h'] . ' mm') ?> · <?= (int) $d['layout']['page']['sides'] === 2 ? e(t('st.recto_verso')) : e(t('st.recto')) ?></dd>
        <?php if (can('stationery.pricing.view') && (float) $d['price_ht'] > 0): ?><dt class="col-5"><?= e(t('st.price_ht')) ?></dt><dd class="col-7 fw-semibold"><?= e(money($d['price_ht'])) ?></dd><?php endif; ?>
      </dl>
    </div>

    <?php $next = $ordered ? [] : (StationeryCatalog::TRANSITIONS[$d['status']] ?? []); ?>
    <?php if ($next && can('stationery.edit') && !$ordered): ?>
      <form class="st-card" method="post" action="<?= e(url('stationery/designs/' . $id . '/status')) ?>"><?= csrf_field() ?>
        <h2><i class="bi bi-signpost-split"></i> <?= e(t('st.change_status')) ?></h2>
        <div class="input-group input-group-sm"><select class="form-select" name="status"><?php foreach ($next as $s): ?><option value="<?= e($s) ?>"><?= e(t('st.status.' . $s)) ?></option><?php endforeach; ?></select>
          <button class="btn btn-outline-primary"><?= e(t('st.apply')) ?></button></div>
        <input class="form-control form-control-sm mt-2" name="note" maxlength="255" placeholder="<?= e(t('st.note')) ?>">
      </form>
    <?php endif; ?>

    <div class="st-card"><h2><i class="bi bi-three-dots"></i> <?= e(t('st.more')) ?></h2><div class="d-flex flex-wrap gap-2">
      <?php if (can('stationery.create')): ?>
        <form method="post" action="<?= e(url('stationery/designs/' . $id . '/duplicate')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-files"></i> <?= e(t('st.duplicate')) ?></button></form>
        <?php if ($d['approved_version_id']): ?><form method="post" action="<?= e(url('stationery/designs/' . $id . '/reorder')) ?>" class="d-flex gap-1"><?= csrf_field() ?>
          <input class="form-control form-control-sm" style="width:90px" type="number" min="1" name="quantity" value="<?= (int) $d['quantity'] ?>" aria-label="<?= e(t('st.qty')) ?>">
          <button class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-repeat"></i> <?= e(t('st.reorder')) ?></button></form><?php endif; ?>
      <?php endif; ?>
      <?php if (can('stationery.delete') && !$ordered): ?><form method="post" action="<?= e(url('stationery/designs/' . $id . '/delete')) ?>" onsubmit="return confirm(<?= e(json_encode(t('st.delete_confirm'))) ?>)"><?= csrf_field() ?>
        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> <?= e(t('st.delete')) ?></button></form><?php endif; ?>
    </div></div>
  </div>
</div>

<?php elseif ($tab === 'carnet'): ?>
<div class="row g-3">
  <div class="col-xl-7">
    <form class="st-card" method="post" action="<?= e(url('stationery/designs/' . $id . '/carnet')) ?>"><?= csrf_field() ?>
      <h2><i class="bi bi-journals"></i> <?= e(t('st.carnet_config')) ?></h2>
      <fieldset <?= $editable && can('stationery.edit') ? '' : 'disabled' ?>>
      <div class="row g-3">
        <div class="col-md-3"><label class="form-label"><?= e(t('st.books')) ?></label><input class="form-control" type="number" min="1" max="100000" name="books" value="<?= (int) $spec['books'] ?>"></div>
        <div class="col-md-3"><label class="form-label"><?= e(t('st.sets_per_book')) ?></label><input class="form-control" type="number" min="1" max="500" name="sets_per_book" value="<?= (int) $spec['sets_per_book'] ?>"></div>
        <div class="col-md-3"><label class="form-label"><?= e(t('st.copies_per_set')) ?></label><input class="form-control" type="number" min="1" max="6" name="copies_per_set" id="stCopiesN" value="<?= (int) $spec['copies_per_set'] ?>"></div>
        <div class="col-md-3 d-flex align-items-end"><label class="form-check"><input class="form-check-input" type="checkbox" name="ncr" value="1" <?= (int) $spec['ncr'] ? 'checked' : '' ?>> <?= e(t('st.ncr')) ?></label></div>
        <div class="col-md-4"><label class="form-label"><?= e(t('st.perforation')) ?></label><select class="form-select" name="perforation"><?php foreach (['none', 'line', 'stub'] as $o): ?><option value="<?= $o ?>" <?= $spec['perforation'] === $o ? 'selected' : '' ?>><?= e(t('st.perf.' . $o)) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><label class="form-label"><?= e(t('st.stub_mm')) ?></label><input class="form-control" type="number" step="0.5" min="0" max="80" name="stub_mm" value="<?= e((string) $spec['stub_mm']) ?>"></div>
        <div class="col-md-3"><label class="form-label"><?= e(t('st.binding')) ?></label><select class="form-select" name="binding"><?php foreach (StationeryCarnet::BINDINGS as $o): ?><option value="<?= $o ?>" <?= $spec['binding'] === $o ? 'selected' : '' ?>><?= e(t('st.binding.' . $o)) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label"><?= e(t('st.cover')) ?></label><select class="form-select" name="cover"><?php foreach (['none', 'cardboard', 'printed'] as $o): ?><option value="<?= $o ?>" <?= $spec['cover'] === $o ? 'selected' : '' ?>><?= e(t('st.cover.' . $o)) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label"><?= e(t('st.back_cover')) ?></label><select class="form-select" name="back_cover"><?php foreach (['none', 'cardboard'] as $o): ?><option value="<?= $o ?>" <?= $spec['back_cover'] === $o ? 'selected' : '' ?>><?= e(t('st.cover.' . $o)) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3 d-flex align-items-end"><label class="form-check"><input class="form-check-input" type="checkbox" name="cover_lamination" value="1" <?= (int) $spec['cover_lamination'] ? 'checked' : '' ?>> <?= e(t('st.cover_lamination')) ?></label></div>
      </div>
      <h3 class="h6 mt-4"><?= e(t('st.copies')) ?></h3>
      <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>#</th><th><?= e(t('st.copy_label')) ?></th><th><?= e(t('st.copy_label_ar')) ?></th><th><?= e(t('st.paper_color')) ?></th><th><?= e(t('st.paper')) ?></th><th><?= e(t('st.print_number')) ?></th></tr></thead><tbody>
      <?php for ($i = 0; $i < 6; $i++): $c = $spec['copies'][$i] ?? (StationeryCarnet::DEFAULT_COPIES[$i] ?? ['label' => 'Copie ' . $i, 'label_ar' => '', 'paper_color' => '#ffffff']) + ['paper_id' => null, 'print_number' => 1]; ?>
        <tr class="st-copy-row" data-i="<?= $i ?>" <?= $i >= (int) $spec['copies_per_set'] ? 'hidden' : '' ?>><td><?= $i + 1 ?></td>
          <td><input class="form-control form-control-sm" name="copies[<?= $i ?>][label]" maxlength="60" value="<?= e($c['label']) ?>"></td>
          <td><input class="form-control form-control-sm" dir="rtl" name="copies[<?= $i ?>][label_ar]" maxlength="60" value="<?= e((string) $c['label_ar']) ?>"></td>
          <td><input class="form-control form-control-color form-control-sm" type="color" name="copies[<?= $i ?>][paper_color]" value="<?= e($c['paper_color']) ?>"></td>
          <td><select class="form-select form-select-sm" name="copies[<?= $i ?>][paper_id]"><option value=""><?= e(t('st.default')) ?></option><?php foreach ($papers as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $c['paper_id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></td>
          <td><input type="hidden" name="copies[<?= $i ?>][print_number]" value="0"><input class="form-check-input" type="checkbox" name="copies[<?= $i ?>][print_number]" value="1" <?= (int) $c['print_number'] ? 'checked' : '' ?>></td></tr>
      <?php endfor; ?></tbody></table></div>
      <button class="btn btn-primary"><i class="bi bi-floppy"></i> <?= e(t('st.save_recalc')) ?></button>
      </fieldset>
    </form>
  </div>
  <div class="col-xl-5">
    <div class="st-card"><h2><i class="bi bi-calculator"></i> <?= e(t('st.production_calc')) ?></h2>
      <div class="mb-2"><?php foreach ($copies as $c): ?><span class="st-copy me-1"><i style="background:<?= e($c['color']) ?>"></i><?= e($c['label']) ?></span><?php endforeach; ?></div>
      <table class="table table-sm mb-0">
        <?php foreach (['books', 'sets_per_book', 'sets', 'copies_per_set', 'leaves', 'printed_sides', 'per_sheet', 'sheets', 'waste_sheets', 'total_sheets', 'ncr_leaves', 'perforated_leaves', 'covers', 'back_covers', 'bindings', 'numbers', 'press_sides'] as $kk): if (!isset($calc[$kk])) { continue; } ?>
          <tr><td><?= e(t('st.calc.' . $kk)) ?></td><td class="text-end fw-semibold"><?= number_format((float) $calc[$kk], 0, ',', ' ') ?></td></tr>
        <?php endforeach; ?>
        <?php if (isset($calc['utilization'])): ?><tr><td><?= e(t('st.calc.utilization')) ?></td><td class="text-end"><?= e(number_format((float) $calc['utilization'], 1, ',', ' ')) ?> %</td></tr><?php endif; ?>
      </table>
      <?php if (!empty($calc['by_copy'])): ?><h3 class="h6 mt-3"><?= e(t('st.calc.by_copy')) ?></h3><table class="table table-sm small"><thead><tr><th><?= e(t('st.copy_label')) ?></th><th class="text-end"><?= e(t('st.calc.sheets')) ?></th><th class="text-end"><?= e(t('st.calc.waste_sheets')) ?></th></tr></thead>
        <?php foreach ($calc['by_copy'] as $c): ?><tr><td><span class="st-copy"><i style="background:<?= e($c['color']) ?>"></i><?= e($c['label']) ?></span></td><td class="text-end"><?= (int) $c['sheets'] ?></td><td class="text-end"><?= (int) $c['waste'] ?></td></tr><?php endforeach; ?></table><?php endif; ?>
      <p class="small text-body-secondary mb-0"><?= e(t('st.carnet_same_number')) ?></p>
    </div>
  </div>
</div>

<?php elseif ($tab === 'costing'): ?>
<div class="row g-3" id="stCosting" data-url="<?= e(url('stationery/designs/' . $id . '/costing')) ?>" data-edit="<?= can('stationery.pricing.edit') ? 1 : 0 ?>">
  <div class="col-xl-4">
    <form class="st-card" id="stCostForm"><?= csrf_field() ?>
      <h2><i class="bi bi-sliders"></i> <?= e(t('st.cost_params')) ?></h2>
      <?php $in = $costing ? (json_decode((string) $costing['input'], true) ?: []) : []; ?>
      <div class="row g-2">
        <div class="col-6"><label class="form-label small"><?= e(t('st.waste_percent')) ?></label><input class="form-control" type="number" step="0.5" min="0" max="50" name="waste_percent" value="<?= e((string) ($in['waste_percent'] ?? setting('st_waste_percent', 5))) ?>"></div>
        <div class="col-6"><label class="form-label small"><?= e(t('st.margin')) ?></label><input class="form-control" type="number" step="1" min="0" max="500" name="margin" value="<?= e((string) ($in['margin'] ?? setting('st_margin_percent', 45))) ?>" <?= can('stationery.pricing.edit') ? '' : 'readonly' ?>></div>
        <div class="col-6"><label class="form-label small"><?= e(t('st.cost.finishing')) ?> (DH)</label><input class="form-control" type="number" step="0.01" min="0" name="finishing_extra" value="<?= e((string) ($in['finishing_extra'] ?? 0)) ?>"></div>
        <div class="col-6"><label class="form-label small"><?= e(t('st.cost.outsourcing')) ?> (DH)</label><input class="form-control" type="number" step="0.01" min="0" name="outsourcing" value="<?= e((string) ($in['outsourcing'] ?? 0)) ?>"></div>
        <div class="col-12"><label class="form-check small"><input class="form-check-input" type="checkbox" name="include_design" value="1" <?= !$in || !empty($in['include_design']) ? 'checked' : '' ?>> <?= e(t('st.include_design')) ?></label></div>
        <?php if (can('stationery.pricing.edit')): ?>
          <div class="col-6"><label class="form-label small"><?= e(t('st.price_override')) ?></label><input class="form-control" type="number" step="0.01" min="0" name="price_override" value="<?= e((string) ($in['price_override'] ?? '')) ?>"></div>
          <div class="col-6"><label class="form-label small"><?= e(t('st.override_reason')) ?></label><input class="form-control" name="override_reason" maxlength="255" value="<?= e((string) ($in['override_reason'] ?? '')) ?>"></div>
        <?php endif; ?>
      </div>
      <div class="d-flex gap-2 mt-3"><button type="button" class="btn btn-outline-primary" data-cost="0"><i class="bi bi-calculator"></i> <?= e(t('st.calculate')) ?></button>
        <?php if (can('stationery.pricing.edit') || can('stationery.edit')): ?><button type="button" class="btn btn-primary" data-cost="1"><i class="bi bi-floppy"></i> <?= e(t('st.save_price')) ?></button><?php endif; ?></div>
      <p class="small text-body-secondary mt-2 mb-0"><?= e(t('st.cost_rates_hint')) ?> <a href="<?= e(url('stationery/settings')) ?>"><?= e(t('st.settings')) ?></a> · <a href="<?= e(url('imposition/papers')) ?>"><?= e(t('st.papers')) ?></a></p>
    </form>
    <?php if ($costing): ?><div class="st-card small"><b><?= e(t('st.last_costing')) ?></b> — <?= e(format_date($costing['created_at'], true)) ?><br><?= e(t('st.price_ht')) ?> : <b><?= e(money($costing['final_price'])) ?></b>
      <?php if ($costing['override_reason']): ?><br><i class="bi bi-pencil"></i> <?= e($costing['override_reason']) ?><?php endif; ?></div><?php endif; ?>
  </div>
  <div class="col-xl-8"><div class="st-card" id="stCostResult"><div class="st-empty"><i class="bi bi-calculator"></i><?= e(t('st.calculating')) ?></div></div></div>
</div>

<?php elseif ($tab === 'numbering'): ?>
<div class="row g-3">
  <div class="col-xl-5">
    <div class="st-card"><h2><i class="bi bi-123"></i> <?= e(t('st.numbering')) ?></h2>
      <?php if (!$d['numbering_id']): ?>
        <div class="alert alert-warning py-2"><?= e(t('st.err.series_required')) ?></div>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(url('stationery/numbering', ['customer_id' => $d['customer_id']])) ?>"><?= e(t('st.series_create')) ?></a>
      <?php else: ?>
        <p class="mb-2"><?= e(t('st.series')) ?> : <a href="<?= e(url('stationery/numbering/' . $d['numbering_id'])) ?>"><b><?= e((string) $d['numbering_name']) ?></b></a></p>
        <?php if ($reservation): ?>
          <div class="alert alert-success py-2"><i class="bi bi-lock"></i> <?= e(t('st.reserved_range')) ?> <span class="st-num"><?= e($reservation['first_code']) ?></span> → <span class="st-num"><?= e($reservation['last_code']) ?></span> (<?= number_format((int) $reservation['quantity'], 0, ',', ' ') ?>)</div>
        <?php elseif (can('stationery.numbering.manage')): ?>
          <form method="post" action="<?= e(url('stationery/designs/' . $id . '/reserve')) ?>" class="row g-2"><?= csrf_field() ?>
            <div class="col-6"><label class="form-label small"><?= e(t('st.reserve_qty')) ?></label><input class="form-control" type="number" min="1" name="quantity" value="<?= (int) ($isCarnet ? $spec['books'] * $spec['sets_per_book'] : $d['quantity']) ?>"></div>
            <div class="col-6"><label class="form-label small"><?= e(t('st.manual_start')) ?></label><input class="form-control" type="number" min="1" name="start" placeholder="<?= e(t('st.auto')) ?>"></div>
            <div class="col-12"><input class="form-control" name="note" maxlength="255" placeholder="<?= e(t('st.note')) ?>"></div>
            <div class="col-12"><button class="btn btn-primary"><i class="bi bi-lock"></i> <?= e(t('st.reserve')) ?></button></div>
            <p class="small text-body-secondary mb-0"><?= e(t('st.reserve_help')) ?></p>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-xl-7"><div class="st-card"><h2><i class="bi bi-list-ol"></i> <?= e(t('st.reservations')) ?></h2>
    <table class="table table-sm small"><thead><tr><th><?= e(t('st.r.first')) ?></th><th><?= e(t('st.r.last')) ?></th><th class="text-end"><?= e(t('st.qty')) ?></th><th><?= e(t('st.status_label')) ?></th><th><?= e(t('st.r.date')) ?></th></tr></thead>
    <?php foreach ($reservations as $r): ?><tr><td class="st-num"><?= e($r['first_code']) ?></td><td class="st-num"><?= e($r['last_code']) ?></td><td class="text-end"><?= (int) $r['quantity'] ?></td><td><?= e(t('st.res.' . $r['status'])) ?></td><td><?= e(format_date($r['created_at'], true)) ?></td></tr><?php endforeach; ?>
    <?php if (!$reservations): ?><tr><td colspan="5" class="text-body-secondary"><?= e(t('st.none')) ?></td></tr><?php endif; ?></table></div></div>
</div>

<?php elseif ($tab === 'imposition'): ?>
<div class="row g-3" id="stImpose" data-url="<?= e(url('stationery/designs/' . $id . '/impose-preview')) ?>">
  <div class="col-xl-4">
    <form class="st-card" method="post" action="<?= e(url('stationery/designs/' . $id . '/impose')) ?>" id="stImposeForm"><?= csrf_field() ?>
      <h2><i class="bi bi-grid-3x3"></i> <?= e(t('st.imposition')) ?></h2>
      <div class="row g-2">
        <div class="col-12"><label class="form-label small"><?= e(t('st.sheet')) ?></label><select class="form-select" name="sheet">
          <?php foreach (array_keys(StationeryImposition::SHEETS) as $sh): ?><option value="<?= e($sh) ?>"><?= e($sh . ' (' . implode(' × ', StationeryImposition::SHEETS[$sh]) . ' mm)') ?></option><?php endforeach; ?>
          <option value="custom"><?= e(t('st.custom')) ?></option></select></div>
        <div class="col-6"><label class="form-label small"><?= e(t('st.sheet_w')) ?></label><input class="form-control" type="number" name="sheet_w" value="320"></div>
        <div class="col-6"><label class="form-label small"><?= e(t('st.sheet_h')) ?></label><input class="form-control" type="number" name="sheet_h" value="450"></div>
        <div class="col-12"><label class="form-label small"><?= e(t('st.or_paper')) ?></label><select class="form-select" name="paper_id"><option value=""><?= e(t('st.none_short')) ?></option>
          <?php foreach ($papers as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name'] . ' (' . (float) $p['sheet_w_mm'] . '×' . (float) $p['sheet_h_mm'] . ')') ?></option><?php endforeach; ?></select></div>
        <div class="col-4"><label class="form-label small"><?= e(t('st.margin_mm')) ?></label><input class="form-control" type="number" step="0.5" name="margin" value="5"></div>
        <div class="col-4"><label class="form-label small"><?= e(t('st.gutter')) ?></label><input class="form-control" type="number" step="0.5" name="gutter" value="0"></div>
        <div class="col-4"><label class="form-label small"><?= e(t('st.rotation')) ?></label><select class="form-select" name="rotation"><option value="auto"><?= e(t('st.auto')) ?></option><option value="none">0°</option><option value="force">90°</option></select></div>
        <div class="col-12"><label class="form-label small"><?= e(t('st.order')) ?></label><select class="form-select" name="order"><option value="cut_stack"><?= e(t('st.order.cut_stack')) ?></option><option value="rows"><?= e(t('st.order.rows')) ?></option></select></div>
      </div>
      <div id="stImposeInfo" class="small my-3"></div>
      <?php if (can('stationery.production.manage')): ?><button class="btn btn-primary w-100"><i class="bi bi-filetype-pdf"></i> <?= e(t('st.impose_generate')) ?></button><?php endif; ?>
      <p class="small text-body-secondary mt-2 mb-0"><?= e(t('st.impose_help')) ?></p>
    </form>
  </div>
  <div class="col-xl-8">
    <div class="st-card"><h2><i class="bi bi-eye"></i> <?= e(t('st.preview')) ?></h2><div id="stSheetPreview" class="text-center"></div></div>
    <div class="st-card"><h2><i class="bi bi-files"></i> <?= e(t('st.impose_jobs')) ?></h2>
      <table class="table table-sm small"><thead><tr><th>#</th><th><?= e(t('st.sheet')) ?></th><th class="text-end"><?= e(t('st.calc.per_sheet')) ?></th><th class="text-end"><?= e(t('st.calc.sheets')) ?></th><th class="text-end">%</th><th></th></tr></thead>
      <?php foreach ($jobs as $j): $pp = json_decode((string) $j['params'], true) ?: []; ?><tr><td><?= (int) $j['id'] ?></td><td><?= e((string) ($pp['sheet'] ?? '')) ?></td><td class="text-end"><?= (int) $j['per_sheet'] ?></td><td class="text-end"><?= (int) $j['sheets'] ?></td><td class="text-end"><?= e((string) $j['utilization']) ?></td>
        <td class="text-end"><?php if ($j['pdf_path'] && can('stationery.export')): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= e(url('stationery/designs/' . $id . '/imposition/' . $j['id'])) ?>"><i class="bi bi-filetype-pdf"></i></a><?php endif; ?></td></tr><?php endforeach; ?>
      <?php if (!$jobs): ?><tr><td colspan="6" class="text-body-secondary"><?= e(t('st.none')) ?></td></tr><?php endif; ?></table></div>
  </div>
</div>

<?php elseif ($tab === 'versions'): ?>
<div class="st-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('st.versions')) ?></h2>
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>V</th><th><?= e(t('st.status_label')) ?></th><th><?= e(t('st.preflight')) ?></th><th><?= e(t('st.checksum')) ?></th><th><?= e(t('st.r.date')) ?></th><th><?= e(t('st.note')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($versions as $v): $pf = json_decode((string) $v['preflight'], true) ?: []; ?>
    <tr class="<?= (int) $v['id'] === (int) $d['approved_version_id'] ? 'table-success' : '' ?>"><td class="fw-semibold">V<?= (int) $v['version_no'] ?></td><td><?= e(t('st.vstatus.' . $v['status'])) ?></td>
      <td><?= (int) ($pf['score'] ?? 0) ?>/100 <?= !empty($pf['errors']) ? '<span class="badge text-bg-danger">' . (int) $pf['errors'] . '</span>' : '' ?></td>
      <td><code class="small" title="<?= e($v['checksum']) ?>"><?= e(substr((string) $v['checksum'], 0, 12)) ?>…</code></td><td><?= e(format_date($v['created_at'], true)) ?><br><small class="text-body-secondary"><?= e((string) ($v['full_name'] ?? '')) ?></small></td>
      <td class="small"><?= e((string) $v['note']) ?></td>
      <td><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= e(url('stationery/designs/' . $id . '/versions/' . $v['id'] . '/pdf')) ?>"><i class="bi bi-filetype-pdf"></i></a></td></tr>
  <?php endforeach; ?>
  <?php if (!$versions): ?><tr><td colspan="7"><div class="st-empty"><i class="bi bi-clock-history"></i><?= e(t('st.no_versions')) ?></div></td></tr><?php endif; ?>
  </tbody></table></div>
  <p class="small text-body-secondary mb-0"><?= e(t('st.versions_help')) ?></p>
</div>

<?php elseif ($tab === 'production'): ?>
<div class="row g-3">
  <div class="col-lg-6"><div class="st-card" id="stChecklist" data-url="<?= e(url('stationery/designs/' . $id . '/checklist')) ?>"><h2><i class="bi bi-list-check"></i> <?= e(t('st.checklist')) ?></h2>
    <?php foreach (StationeryCatalog::CHECKLIST as $key): $c = $checklist[$key] ?? null; ?>
      <label class="st-check"><input type="checkbox" class="form-check-input" data-key="<?= e($key) ?>" <?= $c ? 'checked' : '' ?> <?= can('stationery.production.manage') ? '' : 'disabled' ?>>
        <span><?= e(t('st.check.' . $key)) ?><?php if ($c): ?><small class="text-body-secondary d-block"><?= e(($c['full_name'] ?? '') . ' — ' . format_date($c['checked_at'], true)) ?></small><?php endif; ?></span></label>
    <?php endforeach; ?>
    <p class="small text-body-secondary mb-0 mt-2"><?= e(t('st.checklist_help')) ?></p></div></div>
  <div class="col-lg-6"><div class="st-card"><h2><i class="bi bi-printer"></i> <?= e(t('st.production_step')) ?></h2>
    <?php if (!$d['production_order_id']): ?><p class="text-body-secondary mb-0"><?= e(t('st.err.order_first')) ?></p>
    <?php else: ?>
      <p><?= e(t('st.production_order')) ?> : <a href="<?= e(url('production/' . $d['production_order_id'])) ?>"><b><?= e($d['production_number']) ?></b></a></p>
      <?php if (can('stationery.production.manage') && (StationeryCatalog::TRANSITIONS[$d['status']] ?? [])): ?>
        <form method="post" action="<?= e(url('stationery/designs/' . $id . '/production')) ?>" class="d-flex flex-wrap gap-2"><?= csrf_field() ?>
          <input class="form-control form-control-sm" name="note" maxlength="255" placeholder="<?= e(t('st.note')) ?>">
          <?php foreach (StationeryCatalog::TRANSITIONS[$d['status']] as $to): if ($to === 'cancelled') { continue; } ?><button class="btn btn-sm btn-primary" name="to" value="<?= e($to) ?>"><i class="bi bi-arrow-right"></i> <?= e(t('st.status.' . $to)) ?></button><?php endforeach; ?>
        </form>
      <?php endif; ?>
      <?php if ($reservation || $d['approved_version_id']): ?><a class="btn btn-sm btn-outline-secondary mt-3" href="<?= e(url('stationery/designs/' . $id . '/pdf', ['mode' => 'print', 'dl' => 1])) ?>"><i class="bi bi-download"></i> <?= e(t('st.pdf_print')) ?></a><?php endif; ?>
    <?php endif; ?>
    <dl class="row small mt-3 mb-0">
      <dt class="col-5"><?= e(t('st.format')) ?></dt><dd class="col-7"><?= e($d['layout']['page']['w'] . ' × ' . $d['layout']['page']['h'] . ' mm + ' . $d['layout']['page']['bleed'] . ' mm') ?></dd>
      <dt class="col-5"><?= e($isCarnet ? t('st.books') : t('st.qty')) ?></dt><dd class="col-7"><?= number_format((int) $d['quantity'], 0, ',', ' ') ?></dd>
      <dt class="col-5"><?= e(t('st.calc.total_sheets')) ?></dt><dd class="col-7"><?= number_format((int) $calc['total_sheets'], 0, ',', ' ') ?></dd>
      <?php if ($d['finishing']): ?><dt class="col-5"><?= e(t('st.finishing')) ?></dt><dd class="col-7"><?= e(implode(', ', array_map(static fn($f) => t('st.fin.' . $f), $d['finishing']))) ?></dd><?php endif; ?>
      <?php if ($d['instructions']): ?><dt class="col-5"><?= e(t('st.instructions')) ?></dt><dd class="col-7"><?= nl2br(e($d['instructions'])) ?></dd><?php endif; ?>
    </dl></div></div>
</div>

<?php else: ?>
<div class="st-card"><h2><i class="bi bi-activity"></i> <?= e(t('st.tab.activity')) ?></h2>
  <ul class="st-timeline"><?php foreach ($activity as $a): ?><li><strong><?= e($a['action']) ?></strong> — <?= e((string) $a['details']) ?><time><?= e(format_date($a['created_at'], true)) ?> · <?= e((string) ($a['full_name'] ?? t('st.system'))) ?></time></li><?php endforeach; ?></ul>
  <?php if (!$activity): ?><p class="text-body-secondary mb-0"><?= e(t('st.none')) ?></p><?php endif; ?>
</div>
<?php endif; ?>
</div>
<script src="<?= e(asset('js/stationery.js')) ?>"></script>
