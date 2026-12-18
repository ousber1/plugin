<?php
/** Carte d'épreuve (listes, tableau de bord). @var array $r ligne de ProofService::search() */
use App\Services\Proof\ProofService;

$late = $r['deadline'] && strtotime((string) $r['deadline']) < time() && in_array($r['status'], ProofService::OPEN, true);
?>
<a class="cp-card" href="<?= e(url('proofs/' . $r['id'])) ?>">
  <div class="cp-thumb">
    <?php if ($r['thumb_id']): ?>
      <img loading="lazy" alt="" src="<?= e(url('proofs/' . $r['id'] . '/thumb/' . (int) $r['thumb_id'])) ?>">
    <?php else: ?><i class="bi bi-image"></i><?php endif; ?>
    <span class="badge text-bg-<?= e(ProofService::STATUS_TONE[$r['status']]) ?>"><?= e(t('cp.status.' . $r['status'])) ?></span>
    <?php if ($r['version_no']): ?><span class="cp-ver">V<?= (int) $r['version_no'] ?></span><?php endif; ?>
  </div>
  <div class="cp-card-body">
    <div class="t" title="<?= e($r['title']) ?>"><?= e($r['title']) ?></div>
    <div class="small text-truncate"><?= e($r['company_name'] ?: $r['customer_name']) ?></div>
    <div class="cp-meta">
      <span><i class="bi bi-hash"></i><?= e($r['number']) ?></span>
      <?php if ($r['production_number']): ?><span><i class="bi bi-gear"></i><?= e($r['production_number']) ?></span><?php endif; ?>
      <?php if ($r['deadline']): ?><span class="<?= $late ? 'cp-late' : '' ?>"><i class="bi bi-alarm"></i><?= e(format_date($r['deadline'], true)) ?></span><?php endif; ?>
      <?php if ((int) $r['open_comments'] > 0): ?><span class="text-warning-emphasis"><i class="bi bi-chat-dots"></i><?= (int) $r['open_comments'] ?></span><?php endif; ?>
    </div>
  </div>
</a>
