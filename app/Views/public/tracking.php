<?php /** Suivi public. Variables : $type (production|delivery), $row, $who, $steps, $progress, $deliveries, $items, $staffUrl */
$dnStatus = status_map('delivery');
$qty = static fn($v) => number_fr($v, (float) $v == (int) $v ? 0 : 3); ?>
<div class="hoc-track mx-auto" style="max-width:40rem">
  <?php if ($staffUrl): ?><div class="alert alert-dark d-flex justify-content-between align-items-center gap-2 py-2"><span class="small"><i class="bi bi-person-badge"></i> Vous êtes connecté au logiciel.</span><a class="btn btn-sm btn-light" href="<?= e($staffUrl) ?>">Ouvrir la fiche interne</a></div><?php endif; ?>
  <?php if ($type === 'production'):
    $cancelled = $row['status'] === 'cancelled';
    $cur = \App\Services\TrackingService::CUSTOMER_STEPS[$row['status']] ?? null; ?>
  <div class="card mb-3 shadow-sm"><div class="card-body p-4">
    <div class="small text-body-secondary text-uppercase fw-semibold" style="letter-spacing:.08em">Suivi de commande</div>
    <h1 class="h3 fw-bold mb-1"><?= e($row['number']) ?></h1>
    <div class="mb-3"><?= e($row['title']) ?><?= $who !== '' ? ' · ' . e($who) : '' ?></div>
    <?php if ($cancelled): ?><div class="alert alert-danger mb-0">Cette commande a été annulée. Contactez-nous pour plus d'informations.</div>
    <?php else: ?>
      <div class="fs-5 fw-semibold mb-2"><?= e($cur[1] ?? '') ?></div>
      <div class="progress mb-2" role="progressbar" aria-label="Avancement" aria-valuenow="<?= (int) $progress ?>" aria-valuemin="0" aria-valuemax="100" style="height:10px">
        <div class="progress-bar <?= $row['status'] === 'completed' || $row['status'] === 'ready' ? 'bg-success' : 'bg-dark' ?>" style="width:<?= (int) $progress ?>%"></div></div>
      <?php if ($row['deadline'] && !in_array($row['status'], ['ready', 'delivery', 'completed'], true)): ?><div class="small text-body-secondary">Date prévue : <strong><?= e(format_date($row['deadline'], true)) ?></strong></div><?php endif; ?>
    <?php endif; ?>
  </div></div>
  <?php if (!$cancelled): ?>
  <div class="card mb-3"><div class="card-body p-4">
    <ol class="list-unstyled mb-0 hoc-track-steps">
      <?php foreach ($steps as [$code, $label, $state, $at]): ?>
        <li class="d-flex gap-3 pb-3 position-relative">
          <span class="flex-shrink-0 rounded-circle d-inline-flex align-items-center justify-content-center <?= $state === 'done' ? 'text-bg-success' : ($state === 'current' ? 'text-bg-dark' : 'bg-body-secondary text-body-secondary') ?>" style="width:2rem;height:2rem">
            <i class="bi <?= $state === 'done' ? 'bi-check-lg' : ($state === 'current' ? 'bi-arrow-repeat' : 'bi-circle') ?>"></i></span>
          <div><div class="<?= $state === 'todo' ? 'text-body-secondary' : 'fw-semibold' ?>"><?= e($label) ?><?= $state === 'current' ? ' <span class="badge text-bg-dark">en cours</span>' : '' ?></div>
            <?php if ($at): ?><div class="small text-body-secondary"><?= e(format_date($at, true)) ?></div><?php endif; ?></div>
        </li>
      <?php endforeach; ?>
    </ol>
  </div></div>
  <?php endif; ?>
  <?php if ($deliveries): ?>
  <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-truck"></i> Livraisons</div><ul class="list-group list-group-flush">
    <?php foreach ($deliveries as $d): [$dl, $dc] = $dnStatus[$d['status']]; ?>
      <li class="list-group-item d-flex justify-content-between align-items-center gap-2"><span><a href="<?= e(url('t/' . $d['tracking_token'])) ?>"><?= e($d['number']) ?></a> · <?= e(format_date($d['delivery_date'])) ?>
        <?= $d['status'] === 'delivered' ? '<div class="small text-success">Reçu par ' . e($d['recipient_name']) . ' le ' . e(format_date($d['delivered_at'], true)) . '</div>' : '' ?></span>
        <span class="badge text-bg-<?= e($dc) ?>"><?= e($dl) ?></span></li>
    <?php endforeach; ?></ul></div>
  <?php endif; ?>
  <?php else: [$dl, $dc] = $dnStatus[$row['status']]; ?>
  <div class="card mb-3 shadow-sm"><div class="card-body p-4">
    <div class="small text-body-secondary text-uppercase fw-semibold" style="letter-spacing:.08em">Suivi de livraison</div>
    <h1 class="h3 fw-bold mb-1"><?= e($row['number']) ?> <span class="badge text-bg-<?= e($dc) ?> align-middle fs-6"><?= e($dl) ?></span></h1>
    <div class="mb-2"><?= $who !== '' ? e($who) . ' · ' : '' ?>livraison du <?= e(format_date($row['delivery_date'])) ?></div>
    <?php $msg = ['to_prepare' => 'Votre commande est en préparation.', 'ready' => 'Votre commande est prête à partir.', 'in_delivery' => 'Votre commande est en route.', 'delivered' => 'Votre commande a été livrée.', 'installation_planned' => 'L\'installation est planifiée.', 'installed' => 'Votre commande a été livrée et installée.', 'cancelled' => 'Ce bon de livraison a été annulé.'][$row['status']] ?? ''; ?>
    <div class="fs-5 fw-semibold"><?= e($msg) ?></div>
    <?php if ($row['status'] === 'delivered'): ?><div class="text-success">Réceptionnée par <?= e($row['recipient_name']) ?> le <?= e(format_date($row['delivered_at'], true)) ?></div>
    <?php elseif ($row['status'] === 'in_delivery' && $row['shipped_at']): ?><div class="small text-body-secondary">Partie le <?= e(format_date($row['shipped_at'], true)) ?><?= $row['driver_name'] ? ' · ' . e($row['driver_name']) : '' ?></div><?php endif; ?>
  </div></div>
  <div class="card mb-3"><div class="card-header fw-semibold">Articles</div><ul class="list-group list-group-flush">
    <?php foreach ($items as $it): ?><li class="list-group-item d-flex justify-content-between gap-2"><span><?= e($it['description']) ?><?= $it['dimensions'] ? ' <span class="text-body-secondary small">· ' . e($it['dimensions']) . '</span>' : '' ?></span><strong class="text-nowrap"><?= e($qty($it['quantity'])) ?> <?= e($it['unit'] ?? '') ?></strong></li><?php endforeach; ?>
  </ul></div>
  <?php endif; ?>
  <?php $contact = implode(' · ', array_filter([setting('business_phone', ''), setting('business_whatsapp', '') ? 'WhatsApp ' . setting('business_whatsapp') : '', setting('business_email', '')])); ?>
  <?php if ($contact !== ''): ?><p class="text-center small text-body-secondary">Une question ? <?= e($contact) ?></p><?php endif; ?>
</div>
