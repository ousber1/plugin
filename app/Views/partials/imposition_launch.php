<?php
/**
 * Bouton « Smart imposition » d'une commande (ordre de production ou vente) :
 * nouveau projet depuis une ligne (format et quantité importés) + projets liés.
 * @var string $source production|sale  @var int $id  @var array $items lignes de la commande
 */
use App\Services\ImpositionService;

if (!can('imposition.view')) { return; }
$column = $source === 'production' ? 'production_order_id' : 'sale_id';
$linked = \App\Core\Database::instance()->fetchAll("SELECT id, number, name, status FROM imposition_projects WHERE {$column} = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 10", [$id]);
$fmt = static fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
?>
<div class="dropdown"><button class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"><i class="bi bi-grid-3x3-gap"></i> <?= e(t('imp.title')) ?><?= $linked ? ' <span class="badge text-bg-secondary">' . count($linked) . '</span>' : '' ?></button>
  <div class="dropdown-menu dropdown-menu-end p-3" style="min-width: 320px">
    <?php if (can('imposition.manage')): ?>
    <form method="post" action="<?= e(url('imposition/from-' . $source . '/' . $id)) ?>" class="vstack gap-2">
      <?= csrf_field() ?>
      <label class="form-label small mb-0" for="imp-line-<?= $id ?>"><?= e(t('imp.order_line')) ?></label>
      <select class="form-select form-select-sm" name="item_id" id="imp-line-<?= $id ?>">
        <option value=""><?= e(t('imp.all_lines')) ?></option>
        <?php foreach ($items as $it): ?>
          <option value="<?= (int) $it['id'] ?>"><?= e(mb_strimwidth(strtok((string) $it['description'], "\n"), 0, 48, '…')) ?><?= $it['width'] !== null && $it['height'] !== null ? ' — ' . $fmt($it['width']) . ' × ' . $fmt($it['height']) . ' ' . e((string) $it['dimension_unit']) : '' ?> × <?= $fmt($it['quantity']) ?></option>
        <?php endforeach; ?>
      </select>
      <label class="form-label small mb-0" for="imp-mode-<?= $id ?>"><?= e(t('imp.mode')) ?></label>
      <select class="form-select form-select-sm" name="mode" id="imp-mode-<?= $id ?>">
        <?php foreach (ImpositionService::MODES as $m => $cfg): ?><option value="<?= e($m) ?>"<?= $m === 'multi' ? ' selected' : '' ?>><?= e(t('imp.mode.' . $m)) ?></option><?php endforeach; ?>
      </select>
      <button class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> <?= e(t('imp.new_from_order')) ?></button>
    </form>
    <?php endif; ?>
    <?php if ($linked): ?>
      <hr class="my-2"><div class="small fw-semibold text-body-secondary mb-1"><?= e(t('imp.linked')) ?></div>
      <?php foreach ($linked as $lp): ?>
        <a class="d-flex justify-content-between gap-2 small text-decoration-none py-1" href="<?= e(url('imposition/' . $lp['id'])) ?>"><span><?= e($lp['number']) ?> — <?= e(mb_strimwidth($lp['name'], 0, 30, '…')) ?></span><span class="badge text-bg-<?= e(ImpositionService::STATUSES[$lp['status']]) ?>"><?= e(t('imp.status.' . $lp['status'])) ?></span></a>
      <?php endforeach; ?>
    <?php endif; ?>
  </div></div>
