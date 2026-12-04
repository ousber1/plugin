<?php /** Onglets du module production. Variable : $active */
$tabs = [['production', 'bi-list-task', 'Liste', 'production.view'], ['production/kanban', 'bi-kanban', 'Kanban', 'production.view'],
    ['production/calendar', 'bi-calendar3', 'Calendrier', 'production.view'], ['design', 'bi-palette', 'Design', 'design.view'],
    ['production/consumption', 'bi-layers', 'Consommations', 'production.view']]; ?>
<ul class="nav nav-pills gap-1 mb-3 flex-nowrap overflow-auto">
  <?php foreach ($tabs as [$r, $i, $l, $perm]): if (!can($perm)) { continue; } ?>
    <li class="nav-item"><a class="nav-link text-nowrap <?= $active === $r ? 'active' : '' ?>" href="<?= e(url($r)) ?>"><i class="bi <?= $i ?>"></i> <?= e($l) ?></a></li>
  <?php endforeach; ?>
</ul>
