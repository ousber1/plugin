<?php
/** Block (v2.9): team members entered by the owner (hidden until at least one name is filled in). */
$items = array_values(array_filter($d['items'], fn ($i) => $i['name'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-team pb-g pb-g-<?= e($d['columns']) ?>">
    <?php foreach ($items as $it): ?>
        <figure class="pb-member">
            <?php if ($it['image'] !== ''): ?><img src="<?= e(upload_url($it['image'])) ?>" alt="<?= e($it['name']) ?>" loading="lazy">
            <?php else: ?><span class="pb-member-initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($it['name'], 0, 1))) ?></span><?php endif; ?>
            <figcaption>
                <strong><?= e($it['name']) ?></strong>
                <?php if ($it['role'] !== ''): ?><span class="pb-accent-text"><?= e($it['role']) ?></span><?php endif; ?>
                <?php if ($it['text'] !== ''): ?><p class="small mb-0"><?= nl2br(e($it['text'])) ?></p><?php endif; ?>
            </figcaption>
        </figure>
    <?php endforeach; ?>
</div>
