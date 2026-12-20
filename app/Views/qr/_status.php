<?php
/** Pastilles d'état d'un QR. @var array $r (status, ready, mode, is_active, expires_at) */
$expired = $r['mode'] === 'dynamic' && !empty($r['expires_at']) && strtotime((string) $r['expires_at']) <= time();
?>
<?php if ($r['status'] === 'archived'): ?><span class="badge text-bg-secondary"><?= e(t('qr.st.archived')) ?></span>
<?php elseif ($r['ready']): ?><span class="badge text-bg-success" title="<?= e(t('qr.ready_hint')) ?>"><i class="bi bi-patch-check"></i> <?= e(t('qr.st.ready')) ?></span>
<?php else: ?><span class="badge text-bg-warning" title="<?= e(t('qr.not_ready_hint')) ?>"><i class="bi bi-exclamation-triangle"></i> <?= e(t('qr.st.draft')) ?></span><?php endif; ?>
<span class="badge <?= $r['mode'] === 'dynamic' ? 'text-bg-primary' : 'text-bg-light border' ?>"><?= e(t('qr.mode.' . $r['mode'])) ?></span>
<?php if ($r['mode'] === 'dynamic' && !(int) $r['is_active']): ?><span class="badge text-bg-danger"><?= e(t('qr.st.inactive')) ?></span><?php endif; ?>
<?php if ($expired): ?><span class="badge text-bg-dark"><?= e(t('qr.st.expired')) ?></span><?php endif; ?>
