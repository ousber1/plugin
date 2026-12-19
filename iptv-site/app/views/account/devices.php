<?php defined('APP') || exit;
$P   = App\Portal::all();
$R   = $P['release'];
$ver = trim((string) $R['version']);
$devs = $P['devices'];
$logo = (string) setting('logo_path');
?>
<?php if ($R['on'] === '1') : ?>
<section class="rel-hero">
    <div class="rel-main">
        <?php if ($ver !== '' || $R['badge'] !== '') : ?><span class="rel-badge"><i></i><?= e(trim(($ver !== '' ? 'v' . $ver : '') . ($ver !== '' && $R['badge'] !== '' ? ' · ' : '') . $R['badge'])) ?></span><?php endif; ?>
        <div class="rel-brand">
            <?php if ($logo !== '') : ?><img src="<?= e(url($logo)) ?>" alt="" class="rel-logo"><?php else : ?><svg class="rel-logo" viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="9" fill="var(--accent)"/><path d="M12.5 10.5v11l9-5.5z" fill="#fff"/></svg><?php endif; ?>
            <div><strong><?= e(App\Portal::tokens($R['title'])) ?></strong><span><?= e($R['tagline']) ?></span></div>
        </div>
        <p class="rel-text"><?= e($R['text']) ?></p>
        <?php if ($R['stats']) : ?><div class="rel-stats"><?php foreach ($R['stats'] as $st) : ?><div><small><?= e($st['label']) ?></small><strong><?= e($st['value']) ?></strong></div><?php endforeach; ?></div><?php endif; ?>
    </div>
    <?php if ($R['qr_url'] !== '') : ?>
    <div class="rel-qr"><div class="qr-box" data-qr="<?= e($R['qr_url']) ?>" role="img" aria-label="QR code for the install page"></div><small><?= e($R['qr_caption']) ?></small></div>
    <?php endif; ?>
</section>
<?php else : ?>
<div class="p-head"><h1>Apps & Guides</h1><p>Pick your device and follow the steps.</p></div>
<?php endif; ?>

<?php if ($P['login_note']['title'] !== '' || $P['login_note']['text'] !== '') : ?>
<div class="p-notice"><span class="p-i">i</span><div><strong><?= e($P['login_note']['title']) ?></strong><p><?= e($P['login_note']['text']) ?></p></div></div>
<?php endif; ?>

<?php if ($devs) : ?>
<div class="sec-row"><h2>Pick your device</h2><?php if ($ver !== '') : ?><small>Updates arrive inside the app · v<?= e($ver) ?></small><?php endif; ?></div>
<div class="dev-tabs" data-tabs>
    <div class="dev-tab-list" role="tablist" aria-label="Devices">
        <?php foreach ($devs as $i => $d) : ?><button type="button" role="tab" aria-selected="<?= $i ? 'false' : 'true' ?>" data-tab="<?= $i ?>"><?= icon($d['icon'], 17) ?> <?= e($d['name']) ?></button><?php endforeach; ?>
    </div>
    <?php foreach ($devs as $i => $d) :
        $steps = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $d['steps']))));
        $codeShown = false; ?>
    <div class="dev-panel" role="tabpanel" data-panel="<?= $i ?>"<?= $i ? ' hidden' : '' ?>>
        <section class="p-card dev-info">
            <div class="dev-title"><span class="p-ic ic-blue"><?= icon($d['icon'], 20) ?></span><div><strong><?= e($d['name']) ?></strong><small><?= e($d['subtitle']) ?><?= $ver !== '' ? ' · v' . e($ver) : '' ?></small></div></div>
            <?php if ($d['code'] !== '') : ?>
                <label class="dev-lbl">Downloader code</label>
                <div class="copy-big"><input readonly value="<?= e($d['code']) ?>" aria-label="Downloader code"><button type="button" class="icon-btn sm" data-copy aria-label="Copy code"><?= icon('copy', 16) ?></button></div>
            <?php endif; ?>
            <?php if ($d['url'] !== '') : ?>
                <label class="dev-lbl"><?= $d['code'] !== '' ? 'Or full URL' : 'Download link' ?></label>
                <div class="copy-sm"><input readonly value="<?= e($d['url']) ?>" aria-label="Download link"><button type="button" class="icon-btn sm" data-copy aria-label="Copy link"><?= icon('copy', 16) ?></button></div>
                <a class="btn btn-primary btn-sm btn-block" href="<?= e($d['url']) ?>" target="_blank" rel="noopener"><?= icon('download', 16) ?> Download</a>
            <?php endif; ?>
            <?php if ($d['store_url'] !== '') : ?><a class="btn btn-ghost btn-sm btn-block" href="<?= e($d['store_url']) ?>" target="_blank" rel="noopener"><?= icon('shop', 16) ?> Open app store</a><?php endif; ?>
            <?php if ($d['code'] === '' && $d['url'] === '' && $d['store_url'] === '') : ?><p class="muted small">Follow the steps to install a compatible player on this device.</p><?php endif; ?>
            <?php if ($d['prev_url'] !== '' || $d['prev_label'] !== '') : ?>
                <div class="dev-prev"><span>Need the previous version?</span><?php if ($d['prev_url'] !== '') : ?><a href="<?= e($d['prev_url']) ?>" target="_blank" rel="noopener"><?= e($d['prev_label'] ?: 'Download') ?></a><?php else : ?><small><?= e($d['prev_label']) ?></small><?php endif; ?></div>
            <?php endif; ?>
        </section>
        <section class="p-card dev-steps">
            <ol>
                <?php foreach ($steps as $n => $step) : ?>
                <li><span class="n"><?= $n + 1 ?></span><div><?= App\Portal::inline($step) ?>
                    <?php if (!$codeShown && $d['code'] !== '' && stripos($step, 'code') !== false) : $codeShown = true; ?>
                        <label class="dev-lbl">Downloader code</label>
                        <div class="copy-sm"><input readonly value="<?= e($d['code']) ?>" aria-label="Downloader code"><button type="button" class="icon-btn sm" data-copy aria-label="Copy code"><?= icon('copy', 16) ?></button></div>
                    <?php endif; ?>
                </div></li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>
    <?php endforeach; ?>
</div>
<?php if ($P['available'] !== '') : ?><p class="p-small"><?= e($P['available']) ?></p><?php endif; ?>
<?php endif; ?>

<?php if ($P['whats_new']) : ?>
<h2 class="sec-h">What's new<?= $ver !== '' ? ' <span>in v' . e($ver) . '</span>' : '' ?></h2>
<div class="new-grid">
    <?php foreach ($P['whats_new'] as $w) : ?><div class="p-card new-card"><span class="p-ic ic-blue"><?= icon($w['icon'], 19) ?></span><div><strong><?= e($w['title']) ?></strong><p><?= e($w['text']) ?></p></div></div><?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($P['players']) : ?>
<h2 class="sec-h">Use a different player</h2>
<?php if ($P['players_note'] !== '') : ?><div class="p-warn"><?= e($P['players_note']) ?> <a href="<?= e(url('account/subscriptions')) ?>">My Accounts →</a></div><?php endif; ?>
<div class="player-grid">
    <?php foreach ($P['players'] as $pl) : ?>
        <?php if ($pl['url'] !== '') : ?><a class="p-card player" href="<?= e($pl['url']) ?>" target="_blank" rel="noopener"><?php else : ?><div class="p-card player"><?php endif; ?>
            <span class="abbr"><?= e($pl['abbr'] ?: mb_strtoupper(mb_substr($pl['name'], 0, 2))) ?></span><strong><?= e($pl['name']) ?></strong><small><?= e($pl['status'] ?: ($pl['url'] !== '' ? 'Open guide' : '')) ?></small>
        <?= $pl['url'] !== '' ? '</a>' : '</div>' ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>
