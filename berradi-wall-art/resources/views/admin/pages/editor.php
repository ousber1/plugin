<?php
/**
 * Full-screen page builder: blocks library / structure / block settings on the side, live preview of the
 * draft in the storefront design. Everything is driven by public/assets/js/page-builder.js.
 */
$cfgJson = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<!doctype html>
<html lang="<?= e(locale()) ?>" dir="<?= e(is_rtl() ? 'rtl' : 'ltr') ?>">
<head>
    <?= $this->insert('partials/head', ['title' => $title . ' · Admin', 'noindex' => true, 'extraCss' => ['css/admin.css', 'css/page-builder.css']]) ?>
</head>
<body class="pbe">
<header class="pbe-top">
    <a class="pbe-icon-btn" href="<?= e($config['urls']['back']) ?>" title="<?= e(__('pb.back_to_pages')) ?>" data-pbe-leave><i class="bi bi-arrow-<?= is_rtl() ? 'right' : 'left' ?>"></i><span class="visually-hidden"><?= e(__('pb.back_to_pages')) ?></span></a>
    <div class="pbe-title">
        <strong class="text-truncate"><?= e($page['title']) ?></strong>
        <span class="pbe-status" data-pbe-status></span>
    </div>
    <div class="pbe-tools">
        <div class="pbe-seg" role="group" aria-label="<?= e(__('pb.device')) ?>">
            <button type="button" class="active" data-device="desktop" title="<?= e(__('pb.device_desktop')) ?>"><i class="bi bi-display"></i></button>
            <button type="button" data-device="tablet" title="<?= e(__('pb.device_tablet')) ?>"><i class="bi bi-tablet"></i></button>
            <button type="button" data-device="mobile" title="<?= e(__('pb.device_mobile')) ?>"><i class="bi bi-phone"></i></button>
        </div>
        <div class="pbe-seg" role="group" aria-label="<?= e(__('pb.language')) ?>">
            <button type="button" class="active" data-lang="fr">FR</button>
            <button type="button" data-lang="ar">ع</button>
        </div>
        <div class="pbe-seg" role="group">
            <button type="button" data-action="undo" title="<?= e(__('pb.undo')) ?> (Ctrl+Z)" disabled><i class="bi bi-arrow-counterclockwise"></i></button>
            <button type="button" data-action="redo" title="<?= e(__('pb.redo')) ?> (Ctrl+Y)" disabled><i class="bi bi-arrow-clockwise"></i></button>
        </div>
    </div>
    <div class="pbe-actions">
        <span class="pbe-save-state" data-save-state aria-live="polite"></span>
        <button type="button" class="pbe-icon-btn" data-action="revisions" title="<?= e(__('pb.revisions')) ?>"><i class="bi bi-clock-history"></i></button>
        <a class="pbe-icon-btn" href="<?= e($config['urls']['settings']) ?>" title="<?= e(__('pb.settings')) ?>" data-pbe-leave><i class="bi bi-gear"></i></a>
        <a class="pbe-icon-btn" href="<?= e($config['urls']['preview']) ?>" target="_blank" rel="noopener" title="<?= e(__('pb.preview_tab')) ?>" data-preview-tab><i class="bi bi-eye"></i></a>
        <button type="button" class="btn btn-sm btn-outline-light" data-action="save"><?= e(__('pb.save_draft')) ?></button>
        <button type="button" class="btn btn-sm btn-gold" data-action="publish"><i class="bi bi-rocket-takeoff me-1"></i><?= e(__('pb.publish')) ?></button>
    </div>
</header>
<div class="pbe-body">
    <aside class="pbe-panel" aria-label="<?= e(__('pb.panel')) ?>">
        <div class="pbe-tabs" role="tablist" data-main-tabs>
            <button type="button" class="active" data-tab="library" role="tab"><i class="bi bi-plus-square me-1"></i><?= e(__('pb.tab_add')) ?></button>
            <button type="button" data-tab="structure" role="tab"><i class="bi bi-list-nested me-1"></i><?= e(__('pb.tab_structure')) ?> <span class="pbe-count" data-count></span></button>
        </div>
        <div class="pbe-pane" data-pane="library">
            <input type="search" class="form-control form-control-sm mb-3" placeholder="<?= e(__('pb.search_blocks')) ?>" data-block-search>
            <div data-library></div>
            <p class="pbe-hint"><i class="bi bi-lightbulb me-1"></i><?= e(__('pb.hint_library')) ?></p>
        </div>
        <div class="pbe-pane" data-pane="structure" hidden>
            <ol class="pbe-tree" data-structure></ol>
            <p class="pbe-hint"><i class="bi bi-arrows-move me-1"></i><?= e(__('pb.hint_structure')) ?></p>
        </div>
        <div class="pbe-pane pbe-settings" data-pane="settings" hidden>
            <div class="pbe-settings-head">
                <button type="button" class="pbe-icon-btn sm" data-action="deselect" title="<?= e(__('pb.close')) ?>"><i class="bi bi-arrow-<?= is_rtl() ? 'right' : 'left' ?>"></i></button>
                <strong data-settings-title></strong>
                <div class="ms-auto d-flex gap-1">
                    <button type="button" class="pbe-icon-btn sm" data-action="copy" title="<?= e(__('pb.copy_block')) ?>"><i class="bi bi-clipboard"></i></button>
                    <button type="button" class="pbe-icon-btn sm" data-action="duplicate" title="<?= e(__('pb.duplicate')) ?>"><i class="bi bi-copy"></i></button>
                    <button type="button" class="pbe-icon-btn sm" data-action="toggle" title="<?= e(__('pb.hide_show')) ?>"><i class="bi bi-eye"></i></button>
                    <button type="button" class="pbe-icon-btn sm danger" data-action="delete" title="<?= e(__('pb.delete')) ?>"><i class="bi bi-trash"></i></button>
                </div>
            </div>
            <div class="pbe-tabs sub" role="tablist" data-settings-tabs>
                <button type="button" class="active" data-stab="content"><i class="bi bi-pencil me-1"></i><?= e(__('pb.tab_content')) ?></button>
                <button type="button" data-stab="style"><i class="bi bi-palette me-1"></i><?= e(__('pb.tab_style')) ?></button>
                <button type="button" data-stab="advanced"><i class="bi bi-sliders me-1"></i><?= e(__('pb.tab_advanced')) ?></button>
            </div>
            <div class="pbe-lang-note" data-lang-note></div>
            <form class="pbe-form" data-settings-form autocomplete="off"></form>
        </div>
    </aside>
    <main class="pbe-canvas">
        <div class="pbe-frame" data-frame-wrap data-device="desktop">
            <iframe title="<?= e(__('pb.preview')) ?>" data-frame src="<?= e($config['urls']['preview']) ?>"></iframe>
            <div class="pbe-loading" data-loading><span class="spinner-border spinner-border-sm"></span></div>
        </div>
    </main>
</div>

<div class="modal fade" id="pbeRevisions" tabindex="-1" aria-labelledby="pbeRevTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header"><h2 class="modal-title h6" id="pbeRevTitle"><i class="bi bi-clock-history me-1"></i><?= e(__('pb.revisions')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('pb.close')) ?>"></button></div>
            <div class="modal-body"><p class="small text-muted-bwa"><?= e(__('pb.revisions_help')) ?></p><div class="list-group" data-revisions></div></div>
        </div>
    </div>
</div>
<div class="modal fade" id="pbePublish" tabindex="-1" aria-labelledby="pbePubTitle" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h2 class="modal-title h6" id="pbePubTitle"><?= e(__('pb.publish')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('pb.close')) ?>"></button></div>
            <div class="modal-body">
                <p class="small"><?= e(__('pb.publish_help_' . $page['kind'])) ?></p>
                <label class="form-label small" for="pbePubLabel"><?= e(__('pb.revision_label')) ?></label>
                <input class="form-control form-control-sm" id="pbePubLabel" maxlength="120" placeholder="<?= e(__('pb.revision_label_ph')) ?>" data-publish-label>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-link" data-bs-dismiss="modal"><?= e(__('common.cancel')) ?></button><button type="button" class="btn btn-gold" data-action="publish-confirm"><i class="bi bi-rocket-takeoff me-1"></i><?= e(__('pb.publish_now')) ?></button></div>
        </div>
    </div>
</div>
<div class="pbe-toast" data-toast role="status" aria-live="polite"></div>
<input type="file" accept="image/jpeg,image/png,image/webp" hidden data-upload-input>
<script type="application/json" id="pb-config"><?= $cfgJson ?></script>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/page-builder.js')) ?>"></script>
</body>
</html>
