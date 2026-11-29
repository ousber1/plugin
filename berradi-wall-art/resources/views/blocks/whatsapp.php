<?php
/** Block: order / ask on WhatsApp (hidden when no WhatsApp number is set). */
$link = whatsapp_link(null, $d['message'] !== '' ? $d['message'] : __('common.whatsapp_greeting'));
if ($link === '') {
    return;
}
?>
<div class="pb-whatsapp">
    <span class="pb-wa-icon"><i class="bi bi-whatsapp"></i></span>
    <?php if ($d['title'] !== ''): ?><h2 class="section-title h3 mb-2"><?= e($d['title']) ?></h2><?php endif; ?>
    <?php if ($d['text'] !== ''): ?><p class="pb-lead"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
    <a class="btn btn-whatsapp btn-lg mt-2" href="<?= e($link) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-2"></i><?= e($d['button'] !== '' ? $d['button'] : 'WhatsApp') ?></a>
</div>
