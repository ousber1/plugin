<?php defined('APP') || exit; ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Edit “<?= e($page['title']) ?>” · <?= e(setting('site_name')) ?></title>
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/builder.css')) ?>">
</head>
<body>
<div class="bd" id="bd">
    <header class="bd-top">
        <a class="bd-back" href="<?= e(url('admin/pages')) ?>" title="Back to pages" aria-label="Back to pages"><?= icon('menu', 20) ?></a>
        <div class="bd-name"><input id="pTitle" aria-label="Page title" maxlength="190"><span id="pStatus" class="bd-pill"></span></div>
        <div class="bd-dev" role="group" aria-label="Preview size">
            <button type="button" data-dev="desktop" aria-pressed="true" title="Computer"><?= icon('monitor', 18) ?></button>
            <button type="button" data-dev="tablet" aria-pressed="false" title="Tablet"><?= icon('grid', 18) ?></button>
            <button type="button" data-dev="mobile" aria-pressed="false" title="Phone"><?= icon('phone', 18) ?></button>
        </div>
        <div class="bd-actions">
            <button type="button" class="ib" id="undo" title="Undo (Ctrl+Z)" aria-label="Undo" disabled>↶</button>
            <button type="button" class="ib" id="redo" title="Redo (Ctrl+Shift+Z)" aria-label="Redo" disabled>↷</button>
            <button type="button" class="bb" id="btnSettings"><?= icon('cog', 16) ?><span>Page settings</span></button>
            <button type="button" class="bb" id="btnHistory"><?= icon('clock', 16) ?><span>History</span></button>
            <a class="bb" id="btnView" target="_blank" rel="noopener"><?= icon('external', 16) ?><span>View</span></a>
            <button type="button" class="bb" id="saveDraft">Save draft</button>
            <button type="button" class="bb primary" id="publish">Publish</button>
        </div>
    </header>
    <aside class="bd-panel" id="panel" aria-label="Editor panel"></aside>
    <main class="bd-stage" id="stage">
        <div class="bd-frame" id="frameWrap"><iframe name="pv" id="pv" title="Page preview"></iframe><div class="bd-loading" id="loading">Updating preview…</div></div>
    </main>
    <button type="button" class="bd-mswitch" id="mSwitch">Show preview</button>
</div>
<form id="pvForm" method="post" target="pv" hidden><input type="hidden" name="_csrf"><input type="hidden" name="sections"></form>

<div class="bd-modal" id="mediaModal" hidden role="dialog" aria-modal="true" aria-labelledby="mmTitle">
    <div class="bd-modal-box">
        <header><h2 id="mmTitle">Choose an image</h2><button type="button" class="ib" data-close aria-label="Close">×</button></header>
        <div class="mm-tools">
            <label class="bb primary mm-up"><?= icon('plus', 16) ?> Upload images<input type="file" id="mmFile" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden></label>
            <form id="mmUrlForm" class="mm-url"><input id="mmUrl" placeholder="…or paste an image address (https:// or assets/…)" aria-label="Image address"><button class="bb">Use</button></form>
        </div>
        <p class="mm-msg" id="mmMsg" hidden></p>
        <div class="mm-grid" id="mmGrid"></div>
    </div>
</div>
<div class="bd-toast" id="toast" role="status" aria-live="polite" hidden></div>
<script type="application/json" id="boot"><?= json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script>window.BD_ICONS = <?= json_encode(array_combine(App\Builder::ICONS, array_map(static fn($i) => icon($i, 18), App\Builder::ICONS)), JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= e(asset('js/builder.js')) ?>"></script>
</body>
</html>
