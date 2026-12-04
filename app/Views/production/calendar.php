<?php /** Calendrier mensuel des échéances. Variables : $month, $start, $end, $byDay, $designByDay, $noDeadline */
use App\Services\ProductionService;
$first = strtotime($start);
$offset = ((int) date('N', $first)) - 1; // lundi = 0
$days = (int) date('t', $first);
$prev = date('Y-m', strtotime($start . ' -1 month'));
$next = date('Y-m', strtotime($start . ' +1 month'));
$months = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$today = date('Y-m-d'); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-calendar3"></i> <?= e($title) ?></h1><p class="text-body-secondary mb-0">Échéances des ordres de production et des designs.</p></div>
  <div class="btn-group">
    <a class="btn btn-outline-secondary" href="<?= e(url('production/calendar', ['month' => $prev])) ?>" aria-label="Mois précédent"><i class="bi bi-chevron-left"></i></a>
    <a class="btn btn-outline-secondary" href="<?= e(url('production/calendar')) ?>">Aujourd'hui</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('production/calendar', ['month' => $next])) ?>" aria-label="Mois suivant"><i class="bi bi-chevron-right"></i></a>
  </div>
</div>
<?php \App\Core\View::partial('production_nav', ['active' => 'production/calendar']); ?>
<h2 class="h5 text-capitalize mb-3"><?= e($months[(int) date('n', $first)] . ' ' . date('Y', $first)) ?></h2>
<?php if ($noDeadline): ?><div class="alert alert-info small py-2"><?= (int) $noDeadline ?> ordre(s) en cours sans échéance — <a href="<?= e(url('production', ['status' => 'open'])) ?>">voir la liste</a>.</div><?php endif; ?>
<div class="hoc-cal">
  <?php foreach (['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'] as $d): ?><div class="hoc-cal-dow"><?= $d ?></div><?php endforeach; ?>
  <?php for ($i = 0; $i < $offset; $i++): ?><div class="hoc-cal-day is-empty" aria-hidden="true"></div><?php endfor; ?>
  <?php for ($d = 1; $d <= $days; $d++): $date = $month . '-' . str_pad((string) $d, 2, '0', STR_PAD_LEFT); $items = $byDay[$date] ?? []; $des = $designByDay[$date] ?? []; ?>
    <div class="hoc-cal-day<?= $date === $today ? ' is-today' : '' ?><?= $date < $today ? ' is-past' : '' ?>">
      <div class="hoc-cal-num"><?= $d ?></div>
      <?php foreach ($items as $o):
        $late = in_array($o['status'], ProductionService::OPEN, true) && $o['deadline'] < date('Y-m-d H:i:s');
        $color = status_map('production')[$o['status']][1]; ?>
        <a class="hoc-cal-ev border-start border-3 border-<?= $late ? 'danger' : e($color) ?>" href="<?= e(url('production/' . $o['id'])) ?>" title="<?= e($o['title'] . ' — ' . $o['customer_name'] . ' — ' . status_map('production')[$o['status']][0]) ?>">
          <span class="fw-semibold"><?= e(substr($o['deadline'], 11, 5)) ?></span> <?= e($o['number']) ?><span class="d-none d-xl-inline"> · <?= e(mb_strimwidth($o['title'], 0, 28, '…')) ?></span><?= $late ? ' <i class="bi bi-exclamation-triangle text-danger"></i>' : '' ?>
        </a>
      <?php endforeach; ?>
      <?php foreach ($des as $dd): ?>
        <a class="hoc-cal-ev border-start border-3 border-info" href="<?= e(url('design/' . $dd['id'])) ?>" title="Design : <?= e($dd['title']) ?>"><i class="bi bi-palette"></i> <?= e($dd['number']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endfor; ?>
</div>
