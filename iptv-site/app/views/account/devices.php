<?php defined('APP') || exit; $devs = App\Settings::lines('devices', 3); ?>
<div class="page-title"><div><h1>Apps & guides</h1><p class="muted">Pick your device and follow the steps. Your login details are in <a href="<?= e(url('account/subscriptions')) ?>">My subscriptions</a>.</p></div></div>
<div class="tabs" data-tabs>
    <div class="tab-list" role="tablist"><?php foreach ($devs as $i => [$t, $ic]) : ?><button type="button" role="tab" aria-selected="<?= $i ? 'false' : 'true' ?>" data-tab="<?= $i ?>"><?= icon($ic ?: 'tv', 18) ?> <?= e($t) ?></button><?php endforeach; ?></div>
    <?php foreach ($devs as $i => [$t, $ic, $txt]) : ?>
        <section class="card tab-panel" role="tabpanel" data-panel="<?= $i ?>"<?= $i ? ' hidden' : '' ?>>
            <h2><?= icon($ic ?: 'tv', 22) ?> <?= e($t) ?></h2>
            <ol class="howto">
                <li><?= e($txt) ?></li>
                <li>Open <a href="<?= e(url('account/subscriptions')) ?>">My subscriptions</a> and click <strong>Show login details</strong>.</li>
                <li>Choose <strong>Xtream Codes</strong> login in your player and copy the server URL, username and password — or paste the M3U playlist link.</li>
                <li>Wait for the channel list to load. The first load can take a minute.</li>
            </ol>
        </section>
    <?php endforeach; ?>
</div>
<div class="note-box"><?= icon('shield', 20) ?><p>Only install players from official app stores. Never share your login details — each plan allows a fixed number of simultaneous connections.</p></div>
