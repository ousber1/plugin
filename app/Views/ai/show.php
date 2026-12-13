<?php
/**
 * Fiche d'un projet de design IA : fichiers et contrôle d'impression, réglages, versions,
 * validation client (WhatsApp / lien), verrouillage, transfert en production, coûts IA.
 * Variables : $p, $assets, $checks, $versions, $approvals, $costs, $customer, $po, $sale, $designOrder, $jobs, $shareUrl, $boot
 */
use App\Core\Lang;
use App\Services\Ai\AiDesign;

$id = (int) $p['id'];
$gen = can('ai.generate');
$appr = can('ai.approve');
$locked = (bool) $p['locked_at'];
$sentVersion = null;
foreach ($versions as $v) { if ($v['status'] === 'sent') { $sentVersion = $v; break; } }
$levelClass = ['ready' => 'success', 'warning' => 'warning', 'error' => 'danger'];
$phone = $customer ? ($customer['whatsapp'] ?: $customer['phone']) : '';
$fmtN = static fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
$vStatus = ['draft' => 'secondary', 'sent' => 'primary', 'approved' => 'success', 'changes_requested' => 'warning', 'superseded' => 'light'];
?>
<div class="ai-app" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<script type="application/json" id="aiBoot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($p['title']) ?></h1>
    <div class="d-flex flex-wrap gap-2 align-items-center small text-body-secondary">
      <span class="fw-semibold"><?= e($p['number']) ?></span>
      <span class="badge <?= e(AiDesign::statusClass($p['status'])) ?>"><?= e(t('ai.status.' . $p['status'])) ?></span>
      <?php if ($locked): ?><span class="badge text-bg-success"><i class="bi bi-lock-fill"></i> <?= e(t('ai.locked')) ?></span><?php endif; ?>
      <span><?= e(t('ai.kind.' . $p['kind'])) ?></span>
      <span><?= e($fmtN($p['width'])) ?> × <?= e($fmtN($p['height'])) ?> <?= e($p['unit']) ?><?= $p['unit'] === 'mm' ? ' · ' . (int) $p['dpi'] . ' dpi · ' . e(t('ai.bleed')) . ' ' . e($fmtN($p['bleed_mm'])) . ' mm' : '' ?></span>
      <?php if ($customer): ?><a href="<?= e(url('customers/' . $customer['id'])) ?>"><i class="bi bi-person"></i> <?= e($customer['company_name'] ?: $customer['full_name']) ?></a><?php endif; ?>
      <?php if ($po): ?><a href="<?= e(url('production/' . $po['id'])) ?>"><i class="bi bi-gear-wide-connected"></i> <?= e($po['number']) ?></a><?php endif; ?>
      <?php if ($sale): ?><a href="<?= e(url('sales/' . $sale['id'])) ?>"><i class="bi bi-receipt"></i> <?= e($sale['number']) ?></a><?php endif; ?>
      <?php if ($designOrder): ?><a href="<?= e(url('design/' . $designOrder['id'])) ?>"><i class="bi bi-palette"></i> <?= e($designOrder['number']) ?></a><?php endif; ?>
    </div></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-dark" href="<?= e(url('ai/projects/' . $id . '/editor')) ?>"><i class="bi bi-vector-pen"></i> <?= e(t('ai.menu.editor')) ?></a>
    <?php if ($gen): ?>
    <div class="dropdown"><button class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-stars"></i> <?= e(t('ai.tools')) ?></button>
      <ul class="dropdown-menu dropdown-menu-end">
        <?php foreach (['generator' => 'bi-magic', 'image-editor' => 'bi-brush', 'social' => 'bi-instagram', 'product' => 'bi-camera', 'branding' => 'bi-gem', 'copywriter' => 'bi-chat-quote'] as $tk => $ti): ?>
          <li><a class="dropdown-item" href="<?= e(url('ai/' . $tk, ['project' => $id])) ?>"><i class="bi <?= e($ti) ?>"></i> <?= e(t('ai.menu.' . $tk)) ?></a></li>
        <?php endforeach; ?>
      </ul></div>
    <form method="post" action="<?= e(url('ai/projects/' . $id . '/duplicate')) ?>"><?= csrf_field() ?><button class="btn btn-outline-secondary"><i class="bi bi-copy"></i> <?= e(t('ai.duplicate')) ?></button></form>
    <?php if ($p['status'] !== 'production'): ?>
    <form method="post" action="<?= e(url('ai/projects/' . $id . '/delete')) ?>" data-confirm="<?= e(t('ai.confirm_delete_project')) ?>"><?= csrf_field() ?><button class="btn btn-outline-danger"><i class="bi bi-trash"></i></button></form>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3">
  <div class="col-xl-8 vstack gap-3">
    <!-- Fichiers -->
    <section class="card"><div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h2 class="h6 fw-bold mb-0"><i class="bi bi-images"></i> <?= e(t('ai.files')) ?> <span class="badge text-bg-light border"><?= count($assets) ?></span></h2>
      <?php if ($gen): ?>
      <form class="d-flex gap-2" data-ai-upload="<?= e(url('ai/projects/' . $id . '/upload')) ?>"><input type="hidden" name="kind" value="upload">
        <input class="form-control form-control-sm" type="file" name="file" accept="image/png,image/jpeg,image/webp,image/svg+xml" required aria-label="<?= e(t('ai.upload')) ?>">
        <button class="btn btn-sm btn-outline-dark text-nowrap"><i class="bi bi-upload"></i> <?= e(t('ai.upload')) ?></button></form>
      <?php endif; ?>
    </div>
    <div class="card-body">
      <?php if (!$assets): ?><p class="text-body-secondary mb-0"><?= e(t('ai.files_empty')) ?></p><?php endif; ?>
      <div class="ai-grid">
      <?php foreach ($assets as $a): $chk = $checks[$a['id']] ?? null; ?>
        <div class="ai-card<?= $p['main_asset_id'] == $a['id'] ? ' is-main' : '' ?>">
          <a class="ai-card-img" href="<?= e($a['url']) ?>" target="_blank" rel="noopener"><img src="<?= e($a['url']) ?>" alt="<?= e($a['label'] ?: $a['name'] ?: '') ?>" loading="lazy"></a>
          <div class="ai-card-body">
            <div class="d-flex justify-content-between gap-1"><span class="small fw-semibold text-truncate" title="<?= e($a['label'] ?: $a['name']) ?>"><?= e($a['label'] ?: ($a['name'] ?: t('ai.asset_kind.' . $a['kind']))) ?></span>
              <span class="badge text-bg-light border"><?= e(t('ai.asset_kind.' . $a['kind'])) ?></span></div>
            <div class="small text-body-secondary"><?= $a['w'] ? (int) $a['w'] . ' × ' . (int) $a['h'] . ' px' : 'SVG' ?><?= $a['alpha'] ? ' · ' . e(t('ai.transparent')) : '' ?><?= $p['main_asset_id'] == $a['id'] ? ' · <strong>' . e(t('ai.main_file')) . '</strong>' : '' ?></div>
            <?php if ($chk): ?>
              <details class="small mt-1"><summary><span class="badge text-bg-<?= $levelClass[$chk['level']] ?>"><?= e(t('ai.level.' . $chk['level'])) ?></span><?= $chk['effective_dpi'] ? ' ' . (int) $chk['effective_dpi'] . ' dpi' : '' ?></summary>
                <ul class="ps-3 mb-0 mt-1"><?php foreach ($chk['checks'] as $c): ?><li class="text-<?= $c['level'] === 'ok' ? 'body-secondary' : ($c['level'] === 'error' ? 'danger' : 'warning-emphasis') ?>"><?= e($c['message']) ?></li><?php endforeach; ?></ul></details>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-1 mt-2">
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('ai/assets/' . $a['id'] . '/file', ['download' => 1])) ?>" title="<?= e(t('ai.download')) ?>" aria-label="<?= e(t('ai.download')) ?>"><i class="bi bi-download"></i></a>
              <?php if ($gen): ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('ai/image-editor', ['project' => $id, 'asset' => $a['id']])) ?>" title="<?= e(t('ai.menu.image-editor')) ?>" aria-label="<?= e(t('ai.menu.image-editor')) ?>"><i class="bi bi-brush"></i></a>
                <button class="btn btn-sm btn-outline-secondary" data-ai-fav="<?= e(url('ai/assets/' . $a['id'] . '/favorite')) ?>" aria-label="<?= e(t('ai.favorite')) ?>" title="<?= e(t('ai.favorite')) ?>"><i class="bi <?= $a['favorite'] ? 'bi-star-fill text-warning' : 'bi-star' ?>"></i></button>
                <?php if ($p['main_asset_id'] != $a['id']): ?><button class="btn btn-sm btn-outline-secondary" data-ai-main="<?= (int) $a['id'] ?>" data-url="<?= e(url('ai/projects/' . $id . '/main')) ?>" title="<?= e(t('ai.set_main')) ?>"><i class="bi bi-pin-angle"></i></button><?php endif; ?>
                <button class="btn btn-sm btn-outline-danger" data-ai-del="<?= e(url('ai/assets/' . $a['id'] . '/delete')) ?>" aria-label="<?= e(t('ai.delete')) ?>" title="<?= e(t('ai.delete')) ?>"><i class="bi bi-trash"></i></button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      </div>
    </div></section>

    <!-- Versions et validation -->
    <section class="card" id="versions"><div class="card-header"><h2 class="h6 fw-bold mb-0"><i class="bi bi-layers"></i> <?= e(t('ai.versions_title')) ?></h2></div>
    <div class="card-body">
      <?php if (!$versions): ?><p class="text-body-secondary"><?= e(t('ai.versions_empty')) ?></p><?php endif; ?>
      <div class="vstack gap-2 mb-3">
      <?php foreach ($versions as $v): ?>
        <div class="d-flex gap-3 align-items-start border rounded p-2<?= (int) $p['approved_version_id'] === (int) $v['id'] ? ' border-success' : '' ?>">
          <?php if ($v['preview_asset_id']): ?><a href="<?= e(url('ai/assets/' . $v['preview_asset_id'] . '/file')) ?>" target="_blank" rel="noopener"><img class="ai-vthumb" src="<?= e(url('ai/assets/' . $v['preview_asset_id'] . '/file')) ?>" alt="V<?= (int) $v['version_no'] ?>" loading="lazy"></a><?php endif; ?>
          <div class="flex-grow-1 small">
            <div class="d-flex flex-wrap gap-2 align-items-center"><strong>V<?= (int) $v['version_no'] ?></strong><span class="badge text-bg-<?= $vStatus[$v['status']] ?? 'secondary' ?>"><?= e(t('ai.vstatus.' . $v['status'])) ?></span>
              <span class="text-body-secondary"><?= e(format_date($v['created_at'], true)) ?> · <?= e($v['author'] ?? '—') ?></span></div>
            <?php if ($v['note']): ?><div><?= e($v['note']) ?></div><?php endif; ?>
            <?php if ($v['decided_at']): ?><div class="text-body-secondary"><?= e(t('ai.decided_by', ['name' => $v['decided_by_name'], 'date' => format_date($v['decided_at'], true)])) ?></div><?php endif; ?>
            <?php if ($v['customer_comment']): ?><div class="alert alert-warning py-1 px-2 mb-0 mt-1"><i class="bi bi-chat-left-quote"></i> <?= e($v['customer_comment']) ?></div><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
      </div>

      <?php if ($appr && !$locked && $versions): ?>
      <div class="row g-3">
        <div class="col-md-6"><form class="border rounded p-3 h-100" method="post" action="<?= e(url('ai/projects/' . $id . '/send')) ?>" target="_blank" rel="noopener"><?= csrf_field() ?>
          <h3 class="h6 fw-bold"><i class="bi bi-whatsapp text-success"></i> <?= e(t('ai.send_title')) ?></h3>
          <label class="form-label small" for="sv"><?= e(t('ai.version')) ?></label>
          <select class="form-select form-select-sm mb-2" id="sv" name="version_id"><?php foreach ($versions as $v): if (in_array($v['status'], ['approved', 'superseded', 'changes_requested'], true)) { continue; } ?><option value="<?= (int) $v['id'] ?>">V<?= (int) $v['version_no'] ?> — <?= e(t('ai.vstatus.' . $v['status'])) ?></option><?php endforeach; ?></select>
          <label class="form-label small" for="sp"><?= e(t('ai.whatsapp_number')) ?></label>
          <input class="form-control form-control-sm mb-2" id="sp" name="phone" value="<?= e((string) $phone) ?>" maxlength="20">
          <label class="form-label small" for="sm"><?= e(t('ai.message')) ?></label>
          <textarea class="form-control form-control-sm mb-2" id="sm" name="message" rows="3" maxlength="1500"><?= e(t('ai.send_default_msg', ['company' => setting('business_name', 'HO CREATIVE'), 'project' => $p['title']])) ?></textarea>
          <div class="form-text mb-2"><?= e(t('ai.send_help')) ?></div>
          <div class="d-flex gap-2"><button class="btn btn-success btn-sm" name="channel" value="whatsapp"><i class="bi bi-whatsapp"></i> <?= e(t('ai.send_whatsapp')) ?></button>
            <button class="btn btn-outline-secondary btn-sm" name="channel" value="link" formtarget="_self"><i class="bi bi-link-45deg"></i> <?= e(t('ai.send_link')) ?></button></div>
        </form></div>
        <div class="col-md-6"><form class="border rounded p-3 h-100" method="post" action="<?= e(url('ai/projects/' . $id . '/decision')) ?>"><?= csrf_field() ?>
          <h3 class="h6 fw-bold"><i class="bi bi-telephone"></i> <?= e(t('ai.decision_title')) ?></h3>
          <?php if ($sentVersion): ?>
            <input type="hidden" name="version_id" value="<?= (int) $sentVersion['id'] ?>">
            <p class="small text-body-secondary"><?= e(t('ai.decision_help', ['v' => 'V' . $sentVersion['version_no']])) ?></p>
            <input class="form-control form-control-sm mb-2" name="name" required minlength="2" maxlength="120" placeholder="<?= e(t('ai.decision_name')) ?>" value="<?= e($customer ? ($customer['company_name'] ?: $customer['full_name']) : '') ?>">
            <textarea class="form-control form-control-sm mb-2" name="comment" rows="2" maxlength="5000" placeholder="<?= e(t('ai.decision_comment')) ?>"></textarea>
            <div class="d-flex gap-2"><button class="btn btn-success btn-sm" name="decision" value="approved"><i class="bi bi-check2-circle"></i> <?= e(t('ai.approved')) ?></button>
              <button class="btn btn-warning btn-sm" name="decision" value="changes_requested"><i class="bi bi-pencil"></i> <?= e(t('ai.changes')) ?></button></div>
          <?php else: ?><p class="small text-body-secondary mb-0"><?= e(t('ai.decision_none')) ?></p><?php endif; ?>
        </form></div>
      </div>
      <?php if ($shareUrl): ?><div class="small mt-2"><i class="bi bi-link-45deg"></i> <?= e(t('ai.share_link')) ?> <code class="user-select-all"><?= e($shareUrl) ?></code></div><?php endif; ?>
      <?php elseif ($locked && $appr): ?>
        <div class="alert alert-success small mb-2"><i class="bi bi-lock-fill"></i> <?= e(t('ai.locked_help', ['date' => format_date($p['approved_at'] ?? $p['locked_at'], true)])) ?></div>
        <?php if ($p['status'] !== 'production'): ?>
        <form class="d-flex gap-2" method="post" action="<?= e(url('ai/projects/' . $id . '/unlock')) ?>"><?= csrf_field() ?>
          <input class="form-control form-control-sm" name="reason" required minlength="5" maxlength="2000" placeholder="<?= e(t('ai.unlock_reason')) ?>">
          <button class="btn btn-sm btn-outline-danger text-nowrap"><i class="bi bi-unlock"></i> <?= e(t('ai.unlock')) ?></button></form>
        <?php endif; ?>
      <?php endif; ?>
      <p class="small text-body-secondary mt-2 mb-0"><i class="bi bi-info-circle"></i> <?= e(t('ai.versions_help')) ?></p>
    </div></section>

    <!-- Production -->
    <section class="card" id="production"><div class="card-header"><h2 class="h6 fw-bold mb-0"><i class="bi bi-printer"></i> <?= e(t('ai.production_title')) ?></h2></div>
    <div class="card-body">
      <?php if ($p['production_file_id']): ?>
        <div class="alert alert-success small"><i class="bi bi-check-circle"></i> <?= e(t('ai.production_done', ['date' => format_date($p['production_at'], true)])) ?>
          <?php if ($po): ?> <a class="alert-link" href="<?= e(url('production/' . $po['id'])) ?>"><?= e($po['number']) ?></a><?php endif; ?></div>
      <?php endif; ?>
      <?php if (!$po && !$designOrder): ?>
        <p class="small text-body-secondary"><?= e(t('ai.production_link_first')) ?></p>
      <?php elseif ($appr): ?>
        <p class="small"><?= e($locked ? t('ai.production_ready') : t('ai.production_not_approved')) ?></p>
        <form class="vstack gap-2" data-ai-production="<?= e(url('ai/projects/' . $id . '/production')) ?>">
          <div class="d-flex gap-2"><input class="form-control form-control-sm" type="file" name="file" accept="application/pdf,image/png,image/tiff,image/jpeg,image/svg+xml" required aria-label="<?= e(t('ai.production_file')) ?>">
            <button class="btn btn-sm btn-dark text-nowrap"><i class="bi bi-send"></i> <?= e(t('ai.production_send')) ?></button></div>
          <div class="form-text mt-0"><?= e(t('ai.production_help')) ?></div>
          <?php if (!$locked && can('ai.override')): ?>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="override" value="1" id="ovr"><label class="form-check-label small text-danger" for="ovr"><?= e(t('ai.override')) ?></label></div>
            <input class="form-control form-control-sm" name="reason" maxlength="500" placeholder="<?= e(t('ai.override_reason')) ?>">
          <?php endif; ?>
        </form>
      <?php endif; ?>
    </div></section>
  </div>

  <div class="col-xl-4 vstack gap-3">
    <!-- Réglages -->
    <section class="card"><div class="card-header"><h2 class="h6 fw-bold mb-0"><i class="bi bi-sliders"></i> <?= e(t('ai.settings')) ?></h2></div>
    <form class="card-body row g-2" method="post" action="<?= e(url('ai/projects/' . $id . '/settings')) ?>"><?= csrf_field() ?>
      <div class="col-12"><label class="form-label small" for="stTitle"><?= e(t('ai.project_title')) ?></label><input class="form-control form-control-sm" id="stTitle" name="title" value="<?= e($p['title']) ?>" required maxlength="190"<?= $gen ? '' : ' disabled' ?>></div>
      <div class="col-12"><label class="form-label small" for="stCust"><?= e(t('ai.customer')) ?></label>
        <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>"><input class="form-control form-control-sm" id="stCust" data-lookup-input autocomplete="off" value="<?= e($customer ? ($customer['company_name'] ?: $customer['full_name']) : '') ?>" placeholder="<?= e(t('ai.customer_search')) ?>"><input type="hidden" name="customer_id" data-lookup-value value="<?= (int) ($customer['id'] ?? 0) ?: '' ?>"></div></div>
      <div class="col-6"><label class="form-label small" for="stCat"><?= e(t('ai.category')) ?></label><select class="form-select form-select-sm" id="stCat" name="category"><option value="">—</option>
        <?php foreach (AiDesign::CATEGORIES as $c): ?><option value="<?= e($c) ?>"<?= $p['category'] === $c ? ' selected' : '' ?>><?= e(t('ai.cat.' . $c)) ?></option><?php endforeach; ?></select></div>
      <div class="col-6"><label class="form-label small" for="stPo"><?= e(t('ai.production_order')) ?></label><input class="form-control form-control-sm" id="stPo" name="production_order_id" type="number" min="0" value="<?= (int) $p['production_order_id'] ?: '' ?>" placeholder="ID"></div>
      <?php if (!$locked): ?>
      <div class="col-6"><label class="form-label small" for="stW"><?= e(t('ai.width')) ?> (<?= e($p['unit']) ?>)</label><input class="form-control form-control-sm" id="stW" name="width" type="number" step="0.1" min="10" value="<?= e((string) (float) $p['width']) ?>"></div>
      <div class="col-6"><label class="form-label small" for="stH"><?= e(t('ai.height')) ?> (<?= e($p['unit']) ?>)</label><input class="form-control form-control-sm" id="stH" name="height" type="number" step="0.1" min="10" value="<?= e((string) (float) $p['height']) ?>"></div>
      <?php if ($p['unit'] === 'mm'): ?>
      <div class="col-4"><label class="form-label small" for="stDpi">DPI</label><input class="form-control form-control-sm" id="stDpi" name="dpi" type="number" min="72" max="1200" value="<?= (int) $p['dpi'] ?>"></div>
      <div class="col-4"><label class="form-label small" for="stB"><?= e(t('ai.bleed')) ?></label><input class="form-control form-control-sm" id="stB" name="bleed_mm" type="number" step="0.5" min="0" max="20" value="<?= e((string) (float) $p['bleed_mm']) ?>"></div>
      <div class="col-4"><label class="form-label small" for="stS"><?= e(t('ai.safe')) ?></label><input class="form-control form-control-sm" id="stS" name="safe_mm" type="number" step="0.5" min="0" max="50" value="<?= e((string) (float) $p['safe_mm']) ?>"></div>
      <div class="col-12"><label class="form-label small" for="stCm"><?= e(t('ai.color_mode')) ?></label><select class="form-select form-select-sm" id="stCm" name="color_mode">
        <option value="cmyk"<?= $p['color_mode'] === 'cmyk' ? ' selected' : '' ?>><?= e(t('ai.color.cmyk')) ?></option><option value="rgb"<?= $p['color_mode'] === 'rgb' ? ' selected' : '' ?>><?= e(t('ai.color.rgb')) ?></option></select></div>
      <?php endif; ?>
      <?php endif; ?>
      <?php if ($gen): ?><div class="col-12 d-grid"><button class="btn btn-sm btn-outline-dark"><?= e(t('ai.save')) ?></button></div><?php endif; ?>
    </form></section>

    <!-- Coûts -->
    <section class="card card-body"><h2 class="h6 fw-bold"><i class="bi bi-cash-coin"></i> <?= e(t('ai.costs')) ?></h2>
      <dl class="row small mb-0">
        <dt class="col-7 fw-normal text-body-secondary"><?= e(t('ai.usage.calls')) ?></dt><dd class="col-5 text-end mb-1"><?= (int) $costs['calls'] ?> (<?= (int) $costs['succeeded'] ?> <?= e(t('ai.ok')) ?>)</dd>
        <dt class="col-7 fw-normal text-body-secondary"><?= e(t('ai.usage.images')) ?></dt><dd class="col-5 text-end mb-1"><?= (int) $costs['images'] ?></dd>
        <dt class="col-7 fw-normal text-body-secondary"><?= e(t('ai.cost_provider')) ?></dt><dd class="col-5 text-end mb-1"><?= e(money($costs['cost_mad'])) ?></dd>
        <dt class="col-7 fw-semibold"><?= e(t('ai.price_customer')) ?></dt><dd class="col-5 text-end mb-0 fw-semibold"><?= e(money($costs['price_mad'])) ?></dd>
      </dl>
      <div class="form-text"><?= e(t('ai.costs_help')) ?></div>
    </section>

    <!-- Historique -->
    <section class="card"><div class="card-header"><h2 class="h6 fw-bold mb-0"><i class="bi bi-clock-history"></i> <?= e(t('ai.history')) ?></h2></div>
      <ul class="list-group list-group-flush small">
        <?php if (!$approvals): ?><li class="list-group-item text-body-secondary"><?= e(t('ai.history_empty')) ?></li><?php endif; ?>
        <?php foreach (array_slice($approvals, 0, 20) as $ev): ?>
          <li class="list-group-item"><div class="d-flex justify-content-between gap-2"><strong><?= e(t('ai.event.' . $ev['action'])) ?><?= $ev['version_no'] ? ' V' . (int) $ev['version_no'] : '' ?></strong><span class="text-body-secondary text-nowrap"><?= e(format_date($ev['created_at'], true)) ?></span></div>
            <div class="text-body-secondary"><?= e(trim(($ev['actor_name'] ?? '') . ' ' . ($ev['user_name'] ?? ''))) ?><?= $ev['channel'] ? ' · ' . e($ev['channel']) : '' ?></div>
            <?php if ($ev['comment']): ?><div><?= e($ev['comment']) ?></div><?php endif; ?></li>
        <?php endforeach; ?>
      </ul></section>

    <section class="card"><div class="card-header"><h2 class="h6 fw-bold mb-0"><i class="bi bi-cpu"></i> <?= e(t('ai.jobs')) ?></h2></div>
      <ul class="list-group list-group-flush small">
        <?php if (!$jobs): ?><li class="list-group-item text-body-secondary"><?= e(t('ai.jobs_empty')) ?></li><?php endif; ?>
        <?php foreach ($jobs as $j): ?>
          <li class="list-group-item"><div class="d-flex justify-content-between gap-2"><span><?= e(t('ai.op.' . $j['operation'])) ?> · <span class="text-body-secondary"><?= e($j['model']) ?></span></span>
            <span class="badge text-bg-<?= ['succeeded' => 'success', 'failed' => 'danger', 'running' => 'info', 'queued' => 'secondary', 'cancelled' => 'light'][$j['status']] ?? 'secondary' ?>"><?= e(t('ai.job.' . $j['status'])) ?></span></div>
            <div class="text-body-secondary"><?= e(format_date($j['created_at'], true)) ?> · <?= e($j['full_name'] ?? '') ?></div>
            <?php if ($j['error']): ?><div class="text-danger"><?= e($j['error']) ?></div><?php endif; ?></li>
        <?php endforeach; ?>
      </ul></section>
  </div>
</div>
</div>
