<?php
/** Block: quotation (owner's words, a partner's or a press quote — not presented as a customer review). */
if ($d['text'] === '') {
    return;
}
?>
<figure class="pb-quote mb-0">
    <i class="bi bi-quote pb-accent-text" aria-hidden="true"></i>
    <blockquote dir="auto"><?= nl2br(e($d['text'])) ?></blockquote>
    <?php if ($d['author'] !== '' || $d['role'] !== ''): ?>
        <figcaption>
            <?php if ($d['image'] !== ''): ?><img src="<?= e(upload_url($d['image'])) ?>" alt="" loading="lazy"><?php endif; ?>
            <span><strong><?= e($d['author']) ?></strong><?php if ($d['role'] !== ''): ?><small><?= e($d['role']) ?></small><?php endif; ?></span>
        </figcaption>
    <?php endif; ?>
</figure>
