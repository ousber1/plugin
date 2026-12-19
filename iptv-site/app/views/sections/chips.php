<?php defined('APP') || exit; ?>
<section<?= $attrs ?>><div class="wrap"><nav class="chips" aria-label="Quick links">
<?php foreach ($d['items'] ?? [] as $c) : if (($c['label'] ?? '') === '') { continue; } ?><a class="chip" href="<?= e(App\Builder::href((string) $c['url'])) ?>"><?= e($c['label']) ?></a><?php endforeach; ?>
</nav></div></section>
