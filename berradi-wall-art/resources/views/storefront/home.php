<?php
/** Home page: sections arranged with the page builder (default sections until a layout is published). */
$this->layout('layouts/storefront', ['seo' => $seo]);
?>
<div class="theme-home" data-home-design="<?= e((string) ($layout['theme'] ?? 'custom')) ?>">
<?= $this->insert('pagebuilder/render', ['layout' => $layout ?? null, 'context' => 'home', 'preview' => $pagePreview ?? false]) ?>
</div>
