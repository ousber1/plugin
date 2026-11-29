<?php
/** Block: before / after comparison slider (e.g. a photo and the finished canvas). */
if ($d['before'] === '' || $d['after'] === '') {
    if ($preview) {
        echo '<p class="pb-empty mb-0">' . e(__('pb.before_after_empty')) . '</p>';
    }
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-ba" data-pb-ba style="--pos:<?= (int) $d['start'] ?>%">
    <img src="<?= e(upload_url($d['after'])) ?>" alt="<?= e($d['after_label']) ?>" loading="lazy">
    <div class="pb-ba-before"><img src="<?= e(upload_url($d['before'])) ?>" alt="<?= e($d['before_label']) ?>" loading="lazy"></div>
    <span class="pb-ba-label is-before"><?= e($d['before_label']) ?></span>
    <span class="pb-ba-label is-after"><?= e($d['after_label']) ?></span>
    <span class="pb-ba-handle" aria-hidden="true"><i class="bi bi-arrows"></i></span>
    <input type="range" min="0" max="100" value="<?= (int) $d['start'] ?>" aria-label="<?= e(__('pb.compare')) ?>">
</div>
