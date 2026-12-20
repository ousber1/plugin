<?php
/** Détail d'une demande B2B. @var array $r @var ?array $template @var ?array $type @var ?array $design */
$title = $r['number'];
$sub = $r['customer_name'] . ' · ' . t('st.kind.' . $r['kind']);
$icon = 'bi-buildings';
require __DIR__ . '/_head.php';
$open = in_array($r['status'], ['submitted', 'in_design'], true);
?>
<div class="st row g-3" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="col-lg-8"><div class="st-card">
  <h2><i class="bi bi-info-circle"></i> <?= e(t('st.request')) ?> <span class="badge text-bg-light border ms-2"><?= e(t('st.req.' . $r['status'])) ?></span></h2>
  <dl class="row mb-0">
    <dt class="col-sm-4"><?= e(t('st.customer')) ?></dt><dd class="col-sm-8"><?= e($r['customer_name']) ?></dd>
    <dt class="col-sm-4"><?= e(t('st.request_kind')) ?></dt><dd class="col-sm-8"><?= e(t('st.kind.' . $r['kind'])) ?></dd>
    <?php if ($template): ?><dt class="col-sm-4"><?= e(t('st.template')) ?></dt><dd class="col-sm-8"><?= e($template['name']) ?></dd><?php endif; ?>
    <?php if ($type): ?><dt class="col-sm-4"><?= e(t('st.document')) ?></dt><dd class="col-sm-8"><?= e($type['name']) ?></dd><?php endif; ?>
    <?php if ($design): ?><dt class="col-sm-4"><?= e(t('st.design')) ?></dt><dd class="col-sm-8"><a href="<?= e(url('stationery/designs/' . $design['id'])) ?>"><?= e($design['number']) ?></a> — <?= e($design['title']) ?></dd><?php endif; ?>
    <dt class="col-sm-4"><?= e(t('st.qty')) ?></dt><dd class="col-sm-8"><?= number_format((int) $r['quantity'], 0, ',', ' ') ?></dd>
    <dt class="col-sm-4"><?= e(t('st.date')) ?></dt><dd class="col-sm-8"><?= e(format_date($r['created_at'], true)) ?></dd>
    <?php if ($r['notes']): ?><dt class="col-sm-4"><?= e(t('st.notes')) ?></dt><dd class="col-sm-8" style="white-space:pre-wrap"><?= e($r['notes']) ?></dd><?php endif; ?>
  </dl>
  <?php if ($r['fields']): ?><h2 class="mt-3"><i class="bi bi-input-cursor-text"></i> <?= e(t('st.fields_filled')) ?></h2>
    <table class="table table-sm"><?php foreach ($r['fields'] as $k => $val): ?><tr><th class="w-50 small"><?= e((string) $k) ?></th><td dir="auto"><?= e((string) $val) ?></td></tr><?php endforeach; ?></table><?php endif; ?>
  <?php if ($r['logo']): ?><h2 class="mt-3"><i class="bi bi-image"></i> <?= e(t('st.logo')) ?></h2><img class="border rounded p-2" style="max-height:120px;max-width:100%" src="<?= e(url('stationery/portal/requests/' . $r['id'] . '/logo')) ?>" alt=""><?php endif; ?>
</div></div>
<div class="col-lg-4"><div class="st-card"><h2><i class="bi bi-lightning"></i> <?= e(t('st.actions')) ?></h2>
  <?php if ($open): ?>
    <form method="post" action="<?= e(url('stationery/portal/requests/' . $r['id'] . '/convert')) ?>"><?= csrf_field() ?><button class="btn btn-primary w-100 mb-2"><i class="bi bi-vector-pen"></i> <?= e(t('st.convert_request')) ?></button></form>
    <p class="small text-body-secondary"><?= e(t('st.convert_request_help')) ?></p>
    <form method="post" action="<?= e(url('stationery/portal/requests/' . $r['id'] . '/cancel')) ?>" onsubmit="return confirm(<?= e(json_encode(t('st.cancel_confirm'))) ?>)"><?= csrf_field() ?><button class="btn btn-outline-danger w-100"><i class="bi bi-x-circle"></i> <?= e(t('st.cancel_request')) ?></button></form>
  <?php elseif ($r['design_id']): ?><a class="btn btn-outline-primary w-100" href="<?= e(url('stationery/designs/' . $r['design_id'])) ?>"><i class="bi bi-box-arrow-up-right"></i> <?= e(t('st.open_design')) ?></a>
  <?php else: ?><div class="small text-body-secondary"><?= e(t('st.request_closed')) ?></div><?php endif; ?>
</div></div>
</div>
