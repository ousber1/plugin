<?php
/** Block: questions & answers (own list, or the site FAQ). */
use App\Services\PageBuilder\Markup;

if ($d['source'] === 'site_faq') {
    $items = array_map(fn ($f) => ['question' => (string) $f['question'], 'answer' => nl2br(e((string) $f['answer']))], \App\Services\CatalogService::faqs((int) $d['count']));
} else {
    $items = array_map(fn ($f) => ['question' => $f['question'], 'answer' => Markup::html($f['answer'])], array_values(array_filter($d['items'], fn ($i) => $i['question'] !== '')));
}
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="faq-list pb-accordion">
    <?php foreach ($items as $it): ?>
        <details class="faq-item"><summary dir="auto"><?= e($it['question']) ?></summary><div class="faq-answer" dir="auto"><?= $it['answer'] ?></div></details>
    <?php endforeach; ?>
</div>
