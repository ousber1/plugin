<?php
/**
 * Rapport d'inspection preflight (HTML autonome → PDF dompdf, A4).
 * Variables : $job, $r, $analysis, $profile, $issues, $thumb, $corrections
 */
use App\Services\Preflight\PreflightText;

$tone = ['pass' => '#198754', 'warning' => '#b98500', 'fail' => '#dc3545'][$r['status']];
$sevColor = ['error' => '#dc3545', 'warning' => '#b98500', 'info' => '#0aa2c0', 'pass' => '#198754'];
$sevLabel = ['error' => t('pf.errors'), 'warning' => t('pf.warnings'), 'info' => t('pf.infos'), 'pass' => t('pf.passed')];
$company = (string) setting('company_name', 'HO CREATIVE');
$mm = static fn($v) => PreflightText::mm($v !== null && $v !== '' ? (float) $v : null);
?><!doctype html>
<html lang="fr"><head><meta charset="utf-8"><title><?= e(t('pf.report_title')) ?> <?= e($job['number']) ?></title>
<style>
  @page { margin: 16mm 14mm 18mm; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #1d2329; }
  h1 { font-size: 16pt; margin: 0 0 2mm; }
  h2 { font-size: 11pt; margin: 6mm 0 2mm; padding-bottom: 1mm; border-bottom: 1px solid #dee2e6; }
  .muted { color: #6c757d; }
  .head { width: 100%; border-collapse: collapse; }
  .head td { vertical-align: top; }
  .score { width: 26mm; height: 26mm; border-radius: 13mm; border: 3mm solid <?= $tone ?>; text-align: center; font-size: 20pt; font-weight: bold; color: <?= $tone ?>; line-height: 20mm; }
  .badge { display: inline-block; padding: .6mm 2mm; border-radius: 2mm; color: #fff; font-size: 8pt; font-weight: bold; }
  table.kv { width: 100%; border-collapse: collapse; }
  table.kv td { padding: 1mm 1.5mm; border-bottom: 1px solid #eef0f2; vertical-align: top; }
  table.kv td.k { width: 38mm; color: #6c757d; }
  .counts td { text-align: center; padding: 2mm; border: 1px solid #dee2e6; width: 25%; }
  .counts b { font-size: 14pt; display: block; }
  table.issues { width: 100%; border-collapse: collapse; }
  table.issues td { padding: 1.4mm 1.5mm; border-bottom: 1px solid #eef0f2; vertical-align: top; }
  .sev { width: 4mm; }
  .dot { display: inline-block; width: 2.6mm; height: 2.6mm; border-radius: 1.3mm; }
  .hint { color: #6c757d; font-size: 8pt; }
  .thumb { text-align: center; margin: 2mm 0; }
  .thumb img { max-width: 100%; max-height: 95mm; border: 1px solid #dee2e6; }
  .foot { margin-top: 8mm; font-size: 7.5pt; color: #6c757d; border-top: 1px solid #dee2e6; padding-top: 2mm; }
</style></head><body>
<table class="head"><tr>
  <td>
    <div class="muted"><?= e($company) ?></div>
    <h1><?= e(t('pf.report_title')) ?></h1>
    <div><b><?= e($job['number']) ?></b> — <?= e($job['title']) ?></div>
    <div class="muted"><?= e(t('pf.report_generated', ['date' => format_date(date('Y-m-d H:i:s'), true), 'name' => (string) (auth_user()['full_name'] ?? '—')])) ?></div>
    <div style="margin-top:2mm">
      <span class="badge" style="background:<?= $tone ?>"><?= e(t('pf.result.' . $r['status'])) ?></span>
      <span class="badge" style="background:#495057"><?= e(t('pf.status.' . $job['status'])) ?></span>
      <span class="badge" style="background:#0d6efd"><?= e(t('pf.version', ['n' => $r['version']])) ?> · <?= e(t('pf.origin.' . $r['origin'])) ?></span>
    </div>
  </td>
  <td style="width:30mm"><div class="score"><?= (int) $r['score'] ?></div><div class="muted" style="text-align:center"><?= e(t('pf.score')) ?></div></td>
</tr></table>

<table class="counts" style="width:100%;border-collapse:collapse;margin-top:4mm"><tr>
  <td><b style="color:#dc3545"><?= (int) $r['errors_count'] ?></b><?= e(t('pf.errors')) ?></td>
  <td><b style="color:#b98500"><?= (int) $r['warnings_count'] ?></b><?= e(t('pf.warnings')) ?></td>
  <td><b style="color:#198754"><?= (int) $r['passed_count'] ?></b><?= e(t('pf.passed')) ?></td>
  <td><b><?= e($mm($r['width_mm'])) ?> × <?= e($mm($r['height_mm'])) ?></b>mm · <?= (int) $r['page_count'] ?> <?= e(t('pf.pages')) ?></td>
</tr></table>

<h2><?= e(t('pf.file_info')) ?></h2>
<table class="kv">
  <tr><td class="k"><?= e(t('pf.col_file')) ?></td><td><?= e($r['original_name']) ?> (<?= e(strtoupper($r['file_type'])) ?><?= !empty($analysis['version']) ? ' ' . e($analysis['version']) : '' ?>, <?= e(PreflightText::size((int) $r['file_size'])) ?>)</td></tr>
  <tr><td class="k"><?= e(t('pf.sha')) ?></td><td style="font-size:7.5pt"><?= e($r['sha256']) ?></td></tr>
  <tr><td class="k"><?= e(t('pf.customer')) ?></td><td><?= e($job['company_name'] ?: ($job['customer_name'] ?? '—')) ?></td></tr>
  <tr><td class="k"><?= e(t('pf.production_order')) ?> / <?= e(t('pf.quotation')) ?></td><td><?= e($job['production_number'] ?? '—') ?> / <?= e($job['quotation_number'] ?? '—') ?></td></tr>
  <tr><td class="k"><?= e(t('pf.expected')) ?></td><td><?= $job['expected_w_mm'] ? e($mm($job['expected_w_mm'])) . ' × ' . e($mm($job['expected_h_mm'])) . ' mm' : '—' ?></td></tr>
  <?php if (!empty($analysis['fonts'])): ?><tr><td class="k"><?= e(t('pf.fonts')) ?></td><td><?= e(implode(', ', array_map(static fn($f) => $f['name'] . ($f['embedded'] ? '' : ' (' . t('pf.not_embedded') . ')'), array_slice($analysis['fonts'], 0, 20)))) ?></td></tr><?php endif; ?>
  <?php if (!empty($analysis['spots'])): ?><tr><td class="k"><?= e(t('pf.spots')) ?></td><td><?= e(implode(', ', array_column($analysis['spots'], 'name'))) ?></td></tr><?php endif; ?>
  <tr><td class="k"><?= e(t('pf.col_date')) ?></td><td><?= e(format_date($r['inspected_at'], true)) ?> — <?= e($r['inspected_by_name'] ?? '—') ?></td></tr>
</table>

<h2><?= e(t('pf.report_profile')) ?> : <?= e($profile['name'] ?? $job['profile_name']) ?></h2>
<table class="kv">
  <tr><td class="k"><?= e(t('pf.resolution')) ?></td><td><?= (int) ($profile['min_dpi'] ?? 0) ?> ppp min. · <?= (int) ($profile['recommended_dpi'] ?? 0) ?> ppp</td></tr>
  <tr><td class="k"><?= e(t('pf.overlay_bleed')) ?> / <?= e(t('pf.overlay_safe')) ?></td><td><?= e($mm($profile['bleed_mm'] ?? 0)) ?> mm / <?= e($mm($profile['safe_mm'] ?? 0)) ?> mm · ± <?= e($mm($profile['tolerance_mm'] ?? 0)) ?> mm</td></tr>
  <tr><td class="k"><?= e(t('pf.color_mode')) ?></td><td><?= e(t('pf.mode.' . ($profile['color_mode'] ?? 'any'))) ?><?= !empty($profile['cut_required']) ? ' · ' . e(t('pf.p.cut_required')) . ' (' . e($profile['cut_spot_name']) . ')' : '' ?><?= !empty($profile['require_alpha']) ? ' · ' . e(t('pf.p.require_alpha')) : '' ?></td></tr>
</table>

<?php if ($thumb): ?><div class="thumb"><img src="<?= e($thumb) ?>" alt=""></div><?php endif; ?>

<h2><?= e(t('pf.report_checks')) ?></h2>
<table class="issues">
<?php foreach ($issues as $i): $hint = in_array($i['severity'], ['error', 'warning'], true) ? PreflightText::hint($i['code']) : null; ?>
  <tr><td class="sev"><span class="dot" style="background:<?= $sevColor[$i['severity']] ?>"></span></td>
    <td style="width:24mm;color:<?= $sevColor[$i['severity']] ?>;font-weight:bold"><?= e($sevLabel[$i['severity']]) ?></td>
    <td style="width:26mm" class="muted"><?= e(t('pf.cat.' . $i['category'])) ?><?= $i['page'] ? '<br>' . e(t('pf.page_n', ['n' => $i['page']])) : '' ?></td>
    <td><?= e(PreflightText::issue($i)) ?><?php if ($hint): ?><div class="hint"><?= e($hint) ?></div><?php endif; ?></td></tr>
<?php endforeach; ?>
</table>

<?php $mine = array_filter($corrections, static fn($c) => (int) $c['output_result_id'] === (int) $r['id'] || (int) $c['source_result_id'] === (int) $r['id']); if ($mine): ?>
<h2><?= e(t('pf.corrections')) ?></h2>
<table class="kv"><?php foreach ($mine as $c): ?><tr><td class="k"><?= e(t('pf.fix.' . $c['type'])) ?></td><td><?= e(t('pf.fix.status.' . $c['status'])) ?> — <?= e($c['message']) ?> <span class="muted">(<?= e($c['user_name'] ?? '—') ?>, <?= e(format_date($c['created_at'], true)) ?>)</span></td></tr><?php endforeach; ?></table>
<?php endif; ?>

<?php if ($job['approved_at'] && $job['status'] !== 'inspected'): ?>
<h2><?= e(t('pf.decision')) ?></h2>
<p><b><?= e(t('pf.status.' . $job['status'])) ?></b> — <?= e(t($job['status'] === 'approved' ? 'pf.approved_by' : 'pf.decided_by', ['name' => $job['approved_by_name'] ?? '—', 'date' => format_date($job['approved_at'], true)])) ?>
<?= $job['override_errors'] ? ' — <b>' . e(t('pf.override_badge')) . '</b>' : '' ?><?= $job['decision_note'] ? '<br>' . nl2br(e($job['decision_note'])) : '' ?></p>
<?php endif; ?>

<div class="foot"><?= e(t('pf.report_footer')) ?> — <?= e($company) ?> · <?= e($job['number']) ?></div>
</body></html>
