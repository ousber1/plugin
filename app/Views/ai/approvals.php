<?php
/** Suivi des validations client. Variables : $rows, $events */
use App\Core\Lang;
use App\Services\Ai\AiDesign;
?>
<div class="ai-app" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php \App\Core\View::partial('ai_head', ['icon' => 'bi-person-check', 'title' => t('ai.menu.approvals'), 'sub' => t('ai.appr.sub'), 'back' => 'ai/approvals']); ?>
<div class="row g-3">
  <div class="col-xl-8"><div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th><?= e(t('ai.project')) ?></th><th><?= e(t('ai.customer')) ?></th><th><?= e(t('ai.version')) ?></th><th><?= e(t('ai.status')) ?></th><th><?= e(t('ai.appr.last')) ?></th><th></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-body-secondary py-4"><?= e(t('ai.appr.empty')) ?></td></tr><?php endif; ?>
    <?php foreach ($rows as $r): $ph = $r['whatsapp'] ?: $r['phone']; ?>
      <tr><td><a href="<?= e(url('ai/projects/' . $r['id'])) ?>"><?= e($r['number']) ?></a><div class="small"><?= e($r['title']) ?></div>
          <?php if ($r['status'] === 'changes' && $r['last_comment']): ?><div class="small text-warning-emphasis"><i class="bi bi-chat-left-quote"></i> <?= e(mb_strimwidth($r['last_comment'], 0, 120, '…')) ?></div><?php endif; ?></td>
        <td><?= e($r['company_name'] ?: ($r['full_name'] ?? '—')) ?><?= $ph ? '<div class="small text-body-secondary">' . e($ph) . '</div>' : '' ?></td>
        <td><?= $r['last_version'] ? 'V' . (int) $r['last_version'] : '—' ?></td>
        <td><span class="badge <?= e(AiDesign::statusClass($r['status'])) ?>"><?= e(t('ai.status.' . $r['status'])) ?></span><?= $r['locked_at'] ? ' <i class="bi bi-lock-fill"></i>' : '' ?></td>
        <td class="small text-nowrap"><?= $r['last_event'] ? e(format_date($r['last_event'], true)) : '—' ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-dark" href="<?= e(url('ai/projects/' . $r['id'])) ?>#versions"><?= e(t('ai.open')) ?></a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div></div>
  <div class="col-xl-4"><div class="card"><div class="card-header"><h2 class="h6 fw-bold mb-0"><i class="bi bi-clock-history"></i> <?= e(t('ai.appr.events')) ?></h2></div>
    <ul class="list-group list-group-flush small">
      <?php if (!$events): ?><li class="list-group-item text-body-secondary"><?= e(t('ai.history_empty')) ?></li><?php endif; ?>
      <?php foreach ($events as $ev): ?>
        <li class="list-group-item"><div class="d-flex justify-content-between gap-2"><a href="<?= e(url('ai/projects/' . $ev['project_id'])) ?>"><?= e($ev['number']) ?><?= $ev['version_no'] ? ' V' . (int) $ev['version_no'] : '' ?></a><span class="text-body-secondary text-nowrap"><?= e(format_date($ev['created_at'], true)) ?></span></div>
          <div><strong><?= e(t('ai.event.' . $ev['action'])) ?></strong> · <?= e(trim(($ev['actor_name'] ?? '') . ' ' . ($ev['user_name'] ?? ''))) ?></div>
          <?php if ($ev['comment']): ?><div class="text-body-secondary"><?= e(mb_strimwidth($ev['comment'], 0, 160, '…')) ?></div><?php endif; ?></li>
      <?php endforeach; ?>
    </ul></div></div>
</div>
</div>
