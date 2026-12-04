<?php /** Kanban. Variables : $cols, $f, $users, $machines */
use App\Services\ProductionService;
$pri = ProductionService::PRIORITIES;
$canMove = can('production.status'); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-kanban"></i> <?= e($title) ?></h1><p class="text-body-secondary mb-0"><?= $canMove ? 'Glissez une carte vers une autre colonne pour changer son statut.' : 'Vue d\'ensemble des travaux en cours.' ?></p></div>
  <?php if (can('production.create')): ?><a class="btn btn-dark" href="<?= e(url('production/create')) ?>"><i class="bi bi-plus-lg"></i> Nouvel ordre</a><?php endif; ?>
</div>
<?php \App\Core\View::partial('production_nav', ['active' => 'production/kanban']); ?>
<form class="d-flex flex-wrap gap-2 mb-3" method="get" action="<?= e(url('production/kanban')) ?>"><?= route_field('production/kanban') ?>
  <input class="form-control form-control-sm w-auto" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Rechercher…" aria-label="Rechercher">
  <select class="form-select form-select-sm w-auto" name="assigned" aria-label="Opérateur"><option value="">Tous les opérateurs</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= $f['assigned'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select>
  <select class="form-select form-select-sm w-auto" name="machine" aria-label="Machine"><option value="">Toutes machines</option><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $f['machine'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-sm btn-outline-secondary">Filtrer</button>
</form>
<div class="hoc-kanban" id="kanban" data-can-move="<?= $canMove ? '1' : '0' ?>" data-status-url="<?= e(url('production/0/status')) ?>">
  <?php foreach ($cols as $status => $cards): [$label, $color] = status_map('production')[$status]; ?>
    <section class="hoc-kanban-col" data-status="<?= e($status) ?>" aria-label="<?= e($label) ?>">
      <header class="hoc-kanban-head"><span class="hoc-status-dot bg-<?= e($color) ?>"></span><?= e($label) ?> <span class="badge text-bg-light border ms-auto" data-count><?= count($cards) ?></span></header>
      <div class="hoc-kanban-body" data-drop>
        <?php foreach ($cards as $o):
          $late = $o['deadline'] && in_array($o['status'], ProductionService::OPEN, true) && $o['deadline'] < date('Y-m-d H:i:s'); ?>
          <article class="hoc-kanban-card<?= $late ? ' is-late' : '' ?> pri-<?= e($o['priority']) ?>" draggable="<?= $canMove ? 'true' : 'false' ?>" data-id="<?= (int) $o['id'] ?>">
            <div class="d-flex justify-content-between gap-2"><a class="fw-semibold small" href="<?= e(url('production/' . $o['id'])) ?>"><?= e($o['number']) ?></a>
              <?php if ($o['priority'] !== 'normal'): ?><span class="badge text-bg-<?= e($pri[$o['priority']][1]) ?><?= $o['priority'] === 'high' ? ' text-dark' : '' ?>"><?= e($pri[$o['priority']][0]) ?></span><?php endif; ?></div>
            <div class="small fw-medium mt-1"><?= e($o['title']) ?></div>
            <div class="small text-body-secondary"><?= e($o['customer_name']) ?></div>
            <div class="d-flex justify-content-between align-items-center small mt-2 text-body-secondary">
              <span class="<?= $late ? 'text-danger fw-semibold' : '' ?>"><i class="bi bi-clock"></i> <?= $o['deadline'] ? e(format_date($o['deadline'], true)) : '—' ?></span>
              <span><?= $o['assignee'] ? '<i class="bi bi-person"></i> ' . e(explode(' ', $o['assignee'])[0]) : '' ?> <?= (int) $o['items_done'] ?>/<?= (int) $o['items_count'] ?></span>
            </div>
            <?php if ($canMove): ?><select class="form-select form-select-sm mt-2" data-move aria-label="Déplacer <?= e($o['number']) ?> vers">
              <?php foreach (\App\Services\ProductionService::FLOW as $s2): ?><option value="<?= $s2 ?>" data-label="<?= e(status_map('production')[$s2][0]) ?>" <?= $s2 === $o['status'] ? 'selected' : '' ?>><?= $s2 === $o['status'] ? 'Déplacer vers…' : e(status_map('production')[$s2][0]) ?></option><?php endforeach; ?>
            </select><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>
</div>
