<?php
/** Block: links to the shop's social networks (Paramètres + Apparence → Widgets). */
$socials = \App\Services\Marketing\Widgets::socials();
if ($socials === []) {
    return;
}
$names = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'pinterest' => 'Pinterest'];
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title h3 mb-3"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-social is-<?= e($d['look']) ?>">
    <?php foreach ($socials as $n => $u): ?>
        <a href="<?= e($u) ?>" target="_blank" rel="noopener" aria-label="<?= e($names[$n] ?? $n) ?>"><i class="bi bi-<?= e($n) ?>"></i><?php if ($d['look'] === 'buttons'): ?><span><?= e($names[$n] ?? $n) ?></span><?php endif; ?></a>
    <?php endforeach; ?>
</div>
