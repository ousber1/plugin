<?php defined('APP') || exit;
$gone = (int) ($gone ?? 0);
$links = App\Settings::lines('p404_links');
if (!$links) {
    $links = [['See plans & prices', 'pricing'], ['Supported devices', 'devices'], ['Questions & answers', 'faq'], ['Contact support', 'contact']];
}
?>
<section class="section"><div class="wrap narrow center">
    <p class="big404"><?= $gone ?: 404 ?></p>
    <h1><?= e($gone === 410 ? 'This page was removed' : ($gone ? 'This page is unavailable' : (setting('p404_title') ?: 'Page not found'))) ?></h1>
    <p class="muted"><?= e(setting('p404_text') ?: 'The page you are looking for does not exist or was moved. These pages might help:') ?></p>
    <nav class="p404-links" aria-label="Helpful pages">
        <?php foreach (array_slice($links, 0, 8) as [$label, $href]) : ?><a href="<?= e(App\Builder::href(App\Builder::safeUrl((string) $href))) ?>"><?= e($label) ?> <span aria-hidden="true">→</span></a><?php endforeach; ?>
    </nav>
    <p><a class="btn btn-primary" href="<?= e(url('')) ?>">Go home</a></p>
</div></section>
