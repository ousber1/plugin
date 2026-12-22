<?php
/** Onglet conception d'une commande. @var array $j @var ?array $design @var array $templates @var array $designVersions @var array $approvals @var array $product */
$canDesign = can('nfc.design') && $j['status'] === 'open';
?>
<?php if (!$design): ?>
<div class="qr-card"><h2><i class="bi bi-palette"></i> <?= e(t('nfc.choose_template')) ?></h2>
  <?php if (!$canDesign): ?><p class="text-secondary"><?= e(t('nfc.no_design')) ?></p><?php else: ?>
  <form method="post" action="<?= e(url('nfc/jobs/' . $j['id'] . '/design')) ?>"><?= csrf_field() ?>
    <div class="row g-3">
    <?php foreach ($templates as $i => $tp): $lay = $tp['layout']; $bg = '#1f3a93';
        foreach ($lay['pages'][0]['elements'] ?? [] as $el) { if (($el['type'] ?? '') === 'rect' && ($el['w'] ?? 0) >= ($lay['page']['w'] ?? 85) - 1) { $bg = $el['fill'] ?? $bg; break; } } ?>
      <div class="col-sm-6 col-lg-3"><label class="nfc-tpl">
        <div class="sw" style="background:<?= e(preg_match('/^#[0-9a-f]{3,6}$/i', (string) $bg) ? $bg : '#1f3a93') ?>;<?= in_array(strtolower((string) $bg), ['#fff', '#ffffff'], true) ? 'color:#111;border:1px solid #ddd' : '' ?>"><?= e(nfc_name($tp)) ?></div>
        <span><input class="form-check-input" type="radio" name="template_id" value="<?= (int) $tp['id'] ?>"<?= $i === 0 ? ' checked' : '' ?>> <b><?= e(nfc_name($tp)) ?></b></span>
        <a class="small" href="<?= e(url('nfc/templates/' . $tp['id'] . '/preview')) ?>" target="_blank"><i class="bi bi-eye"></i> <?= e(t('nfc.preview')) ?></a>
      </label></div>
    <?php endforeach; ?>
    </div>
    <button class="btn btn-primary mt-3"><i class="bi bi-magic"></i> <?= e(t('nfc.start_design')) ?></button>
  </form>
  <?php endif; ?>
</div>
<?php else: $chk = $design['last_check']; ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="qr-card"><h2><i class="bi bi-palette"></i> <?= e(t('nfc.design')) ?> <?= nfc_badge('design', $design['status']) ?></h2>
      <p class="small mb-2"><?= e(t('nfc.design_hint', ['w' => (float) $product['width_mm'], 'h' => (float) $product['height_mm']])) ?></p>
      <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="<?= e(url('stationery/designs/' . $design['stationery_design_id'])) ?>"><i class="bi bi-brush"></i> <?= e(t('nfc.open_studio')) ?></a>
        <?php if ($canDesign): ?>
          <form method="post" action="<?= e(url('nfc/designs/' . $design['id'] . '/check')) ?>"><?= csrf_field() ?><button class="btn btn-outline-primary"><i class="bi bi-shield-check"></i> <?= e(t('nfc.run_check')) ?></button></form>
        <?php endif; ?>
        <?php if ($design['proof_id']): ?><a class="btn btn-outline-secondary" href="<?= e(url('proofs/' . $design['proof_id'])) ?>"><i class="bi bi-patch-check"></i> <?= e($design['proof_number']) ?></a><?php endif; ?>
        <?php if ($design['approved_version_id']): ?><a class="btn btn-outline-success" target="_blank" href="<?= e(url('nfc/jobs/' . $j['id'] . '/print.pdf')) ?>"><i class="bi bi-file-earmark-pdf"></i> <?= e(t('nfc.print_pdf')) ?></a><?php endif; ?>
      </div>
    </div>
    <div class="qr-card"><h2><i class="bi bi-shield-check"></i> <?= e(t('nfc.check_results')) ?></h2>
      <?php if (!$chk): ?><p class="text-secondary small mb-0"><?= e(t('nfc.not_checked')) ?></p><?php else: ?>
        <p class="small mb-2"><?= e(format_date($chk['checked_at'], true)) ?> · <span class="qr-mono"><?= e($chk['url']) ?></span></p>
        <?php if (!$chk['issues']): ?><div class="text-success"><i class="bi bi-check-circle"></i> <?= e(t('nfc.check_ok')) ?></div><?php endif; ?>
        <?php foreach ($chk['issues'] as $is): ?><div class="nfc-issue"><i class="bi <?= $is['level'] === 'error' ? 'bi-x-circle text-danger' : 'bi-exclamation-triangle text-warning' ?>"></i><span><?= e($is['message']) ?></span></div><?php endforeach; ?>
        <?php if (($chk['scan']['status'] ?? '') === 'pass'): ?><div class="nfc-issue"><i class="bi bi-qr-code-scan text-success"></i><span><?= e(t('nfc.scan_ok', ['e' => $chk['scan']['engine'] ?? ''])) ?></span></div><?php endif; ?>
      <?php endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-bullseye"></i> <?= e(t('nfc.zones')) ?></h2>
      <p class="small text-secondary"><?= e(t('nfc.zones_hint')) ?></p>
      <form method="post" action="<?= e(url('nfc/designs/' . $design['id'] . '/zones')) ?>"><?= csrf_field() ?>
        <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th><?= e(t('nfc.zone_kind')) ?></th><th><?= e(t('nfc.side')) ?></th><th>X</th><th>Y</th><th>W</th><th>H</th><th></th></tr></thead>
        <tbody data-rows="zones">
        <?php $zoneRow = static function ($i, array $z) use ($product): string {
            $o = '';
            foreach (\App\Services\Nfc\NfcDesigns::ZONE_KINDS as $k) { $o .= '<option value="' . $k . '"' . (($z['kind'] ?? '') === $k ? ' selected' : '') . '>' . e(t('nfc.zone.' . $k)) . '</option>'; }
            $sides = '';
            for ($s = 0; $s < max(1, (int) $product['sides']); $s++) { $sides .= '<option value="' . $s . '"' . ((int) ($z['side'] ?? 0) === $s ? ' selected' : '') . '>' . e(t($s ? 'nfc.back' : 'nfc.front')) . '</option>'; }
            $num = static fn($k) => '<td><input class="form-control form-control-sm" style="width:5.2rem" type="number" step="0.1" name="zones[' . $i . '][' . $k . ']" value="' . e((string) ($z[$k] ?? '')) . '" required></td>';
            return '<tr class="row-item" style="display:table-row"><td><select class="form-select form-select-sm" name="zones[' . $i . '][kind]">' . $o . '</select></td><td><select class="form-select form-select-sm" name="zones[' . $i . '][side]">' . $sides . '</select></td>'
                . $num('x') . $num('y') . $num('w') . $num('h') . '<td><button type="button" class="btn btn-sm btn-outline-danger" data-del-row><i class="bi bi-x-lg"></i></button></td></tr>';
        };
        foreach ($design['zones'] as $i => $z) { echo $zoneRow($i, $z); } ?>
        </tbody></table></div>
        <template data-row-tpl="zones"><?= $zoneRow('__i__', ['x' => 10, 'y' => 10, 'w' => 30, 'h' => 20]) ?></template>
        <?php if ($canDesign): ?><div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-add-row="zones"><i class="bi bi-plus"></i> <?= e(t('nfc.add_zone')) ?></button>
          <button class="btn btn-sm btn-primary"><?= e(t('nfc.save')) ?></button></div><?php endif; ?>
      </form>
    </div>
  </div>
  <div class="col-lg-5">
    <?php if ($canDesign && in_array($design['status'], ['draft', 'changes_requested', 'rejected'], true)): ?>
    <div class="qr-card"><h2><i class="bi bi-send"></i> <?= e(t('nfc.send_proof')) ?></h2>
      <form method="post" action="<?= e(url('nfc/designs/' . $design['id'] . '/proof')) ?>"><?= csrf_field() ?>
        <textarea class="form-control form-control-sm mb-2" name="note" rows="2" maxlength="500" placeholder="<?= e(t('nfc.proof_note')) ?>"></textarea>
        <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="notify" value="1" checked> <?= e(t('nfc.notify_customer')) ?></label>
        <button class="btn btn-primary w-100"><i class="bi bi-send"></i> <?= e(t('nfc.send_proof')) ?></button>
      </form>
      <p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.proof_hint')) ?></p>
    </div>
    <?php endif; ?>
    <div class="qr-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('nfc.approvals')) ?></h2>
      <?php if (!$approvals): ?><p class="text-secondary small mb-0"><?= e(t('nfc.none')) ?></p><?php endif; ?>
      <?php foreach ($approvals as $a): ?><div class="nfc-issue"><?= nfc_badge('decision', $a['decision']) ?><div>V<?= (int) $a['version_no'] ?> · <?= e(format_date($a['created_at'], true)) ?><?php if ($a['note']): ?><br><small><?= e($a['note']) ?></small><?php endif; ?></div></div><?php endforeach; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-layers"></i> <?= e(t('nfc.versions')) ?></h2>
      <?php foreach ($designVersions as $v): ?><div class="nfc-issue"><b>V<?= (int) $v['version_no'] ?></b><span class="small"><?= e(format_date($v['created_at'], true)) ?> · <?= e($v['full_name'] ?? '') ?></span></div><?php endforeach; ?>
      <?php if (!$designVersions): ?><p class="text-secondary small mb-0"><?= e(t('nfc.none')) ?></p><?php endif; ?>
    </div>
    <?php if (can('nfc.design')): ?>
    <details class="qr-card"><summary><i class="bi bi-bookmark-plus"></i> <?= e(t('nfc.save_template')) ?></summary>
      <form method="post" action="<?= e(url('nfc/designs/' . $design['id'] . '/template')) ?>" class="mt-2"><?= csrf_field() ?>
        <input class="form-control form-control-sm mb-2" name="name" required maxlength="120" placeholder="<?= e(t('nfc.name')) ?>">
        <input class="form-control form-control-sm mb-2" name="name_ar" maxlength="120" dir="rtl" placeholder="<?= e(t('nfc.name_ar')) ?>">
        <button class="btn btn-sm btn-outline-primary"><?= e(t('nfc.save')) ?></button></form>
    </details>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
