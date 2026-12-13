<?php
/** Tableau de bord WhatsApp. Variables : $from, $to, $kpi, $agents, $daily */
use App\Core\Lang;

$fmtMin = static function (?float $m): string {
    if ($m === null) {
        return '—';
    }
    return $m < 60 ? number_format($m, 0, ',', ' ') . ' min' : number_format($m / 60, 1, ',', ' ') . ' h';
};
$max = max(1, ...array_map(static fn($d) => max($d['in'], $d['out']), $daily ?: [['in' => 1, 'out' => 1]]));
?>
<link rel="stylesheet" href="<?= e(asset('css/whatsapp.css')) ?>">
<div dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <div class="flex-grow-1">
    <h1 class="h4 fw-bold mb-0"><i class="bi bi-whatsapp text-success"></i> <?= e(t('wa.dashboard')) ?></h1>
    <div class="small text-body-secondary"><?= e(t('wa.dash_sub')) ?></div>
  </div>
  <form class="d-flex gap-2 align-items-center" method="get" action="<?= e(url('whatsapp/dashboard')) ?>">
    <input type="date" class="form-control form-control-sm" name="from" value="<?= e($from) ?>" aria-label="<?= e(t('wa.from')) ?>">
    <input type="date" class="form-control form-control-sm" name="to" value="<?= e($to) ?>" aria-label="<?= e(t('wa.to')) ?>">
    <button class="btn btn-sm btn-dark"><?= e(t('wa.apply')) ?></button>
  </form>
  <a class="btn btn-sm btn-success" href="<?= e(url('whatsapp')) ?>"><i class="bi bi-chat-dots"></i> <?= e(t('wa.inbox')) ?></a>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([
      ['bi-chat-square-text', t('wa.k_conversations'), number_format($kpi['conversations'], 0, ',', ' '), t('wa.k_new', ['n' => $kpi['new_conv']]), 'success'],
      ['bi-envelope-exclamation', t('wa.k_unread'), (string) $kpi['unread'], t('wa.k_awaiting', ['n' => $kpi['awaiting']]), $kpi['unread'] ? 'danger' : 'secondary'],
      ['bi-envelope-open', t('wa.k_open'), (string) $kpi['open_conv'], t('wa.k_msgs', ['in' => $kpi['msg_in'], 'out' => $kpi['msg_out']]), 'primary'],
      ['bi-stopwatch', t('wa.k_response'), $fmtMin($kpi['avg_response_min']), t('wa.k_response_help'), 'warning'],
  ] as [$icon, $label, $value, $sub, $color]): ?>
    <div class="col-6 col-xl-3"><div class="card h-100 border-0 shadow-sm"><div class="card-body">
      <div class="d-flex align-items-center gap-2 text-body-secondary small"><i class="bi <?= $icon ?> text-<?= $color ?> fs-5"></i><?= e($label) ?></div>
      <div class="fs-3 fw-bold mt-1"><?= e($value) ?></div><div class="small text-body-secondary"><?= e($sub) ?></div>
    </div></div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([
      ['bi-file-earmark-text', t('wa.k_quotes_pending'), (string) $kpi['quotations_pending'], t('wa.k_quotes_total', ['n' => $kpi['quotations']])],
      ['bi-check2-circle', t('wa.k_quotes_converted'), (string) $kpi['quotations_converted'], t('wa.k_conversion', ['p' => number_format($kpi['conversion_rate'], 1, ',', ' ')])],
      ['bi-clipboard2-check', t('wa.k_orders'), (string) $kpi['orders'], money($kpi['orders_amount'])],
      ['bi-cash-coin', t('wa.k_sales'), money($kpi['sales_amount']), t('wa.k_sales_sub', ['n' => $kpi['sales'], 'paid' => money($kpi['sales_paid'])])],
  ] as [$icon, $label, $value, $sub]): ?>
    <div class="col-6 col-xl-3"><div class="card h-100 border-0 shadow-sm"><div class="card-body">
      <div class="d-flex align-items-center gap-2 text-body-secondary small"><i class="bi <?= $icon ?> text-success fs-5"></i><?= e($label) ?></div>
      <div class="fs-4 fw-bold mt-1"><?= e($value) ?></div><div class="small text-body-secondary"><?= e($sub) ?></div>
    </div></div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-7">
    <div class="card border-0 shadow-sm h-100"><div class="card-body">
      <div class="d-flex align-items-center mb-2"><h2 class="h6 fw-bold mb-0 flex-grow-1"><?= e(t('wa.daily_messages')) ?></h2>
        <span class="small me-3"><span class="wa-legend" style="background:#25d366"></span> <?= e(t('wa.received')) ?></span>
        <span class="small"><span class="wa-legend" style="background:#128c7e"></span> <?= e(t('wa.sent')) ?></span></div>
      <div class="wa-chart" role="img" aria-label="<?= e(t('wa.daily_messages')) ?>">
        <?php foreach ($daily as $d): ?>
          <div class="wa-bar-day" title="<?= e(date('d/m', strtotime($d['d'])) . ' — ' . t('wa.received') . ' : ' . $d['in'] . ' · ' . t('wa.sent') . ' : ' . $d['out']) ?>">
            <span style="height:<?= round($d['in'] / $max * 100, 1) ?>%;background:#25d366"></span><span style="height:<?= round($d['out'] / $max * 100, 1) ?>%;background:#128c7e"></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="d-flex justify-content-between small text-body-secondary mt-1"><span><?= e(date('d/m', strtotime($from))) ?></span><span><?= e(date('d/m', strtotime($to))) ?></span></div>
      <div class="small text-body-secondary mt-2"><?= e(t('wa.k_auto', ['n' => $kpi['msg_auto']])) ?> · <?= e(t('wa.k_failed', ['n' => $kpi['msg_failed']])) ?></div>
    </div></div>
  </div>
  <div class="col-xl-5">
    <div class="card border-0 shadow-sm h-100"><div class="card-body">
      <h2 class="h6 fw-bold"><?= e(t('wa.agent_perf')) ?></h2>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0 wa-agents-table">
        <thead><tr class="small text-body-secondary"><th><?= e(t('wa.agent')) ?></th><th class="text-end"><?= e(t('wa.messages')) ?></th><th class="text-end"><?= e(t('wa.conversations')) ?></th>
          <th class="text-end"><?= e(t('wa.k_response')) ?></th><th class="text-end"><?= e(t('wa.open_now')) ?></th><th class="text-end"><?= e(t('wa.quotations')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($agents as $a): ?>
          <tr><td class="fw-semibold"><?= e($a['full_name']) ?></td><td class="text-end"><?= (int) $a['messages'] ?></td><td class="text-end"><?= (int) $a['conversations'] ?></td>
            <td class="text-end"><?= e($fmtMin($a['avg_response_min'])) ?></td><td class="text-end"><?= (int) $a['open_assigned'] ?></td><td class="text-end"><?= (int) $a['quotations'] ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$agents): ?><tr><td colspan="6" class="text-center text-body-secondary small py-3">—</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div></div>
  </div>
</div>
</div>
