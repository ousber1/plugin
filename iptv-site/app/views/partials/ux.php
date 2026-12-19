<?php defined('APP') || exit;
// Visitor experience features (cookie consent, popups, sticky CTA, back-to-top, contact buttons,
// recent purchases, installable app). Rendered by assets/js/ux.js from this config.
if (!empty($editor) || isset($_GET['_hm']) || isset($_GET['builder_preview'])) {
    return;
}
$cfg = App\Ux::config();
if (!$cfg) {
    return;
}
?>
<link rel="stylesheet" href="<?= e(asset('css/ux.css')) ?>">
<script type="application/json" id="ux-config"><?= json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('js/ux.js')) ?>" defer></script>
