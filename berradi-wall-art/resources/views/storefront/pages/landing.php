<?php
/** Landing page built with the page builder. Vars: $page, $layout, $seo, $pagePreview (staff preview). */
$this->layout('layouts/storefront', ['seo' => $seo]);
?>
<?= $this->insert('pagebuilder/render', ['layout' => $layout, 'context' => 'landing', 'preview' => $pagePreview ?? false]) ?>
