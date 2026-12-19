<?php defined('APP') || exit; require_once __DIR__ . '/../partials/icon.php';
$stats = array_filter(['Live channels' => setting('stat_channels'), 'Movies & series' => setting('stat_vod'), 'Picture quality' => setting('stat_quality'), 'Supported' => setting('stat_devices')]);
$featIcons = ['bolt', 'tv', 'star', 'clock', 'lock', 'support'];
?>
<section class="hero">
    <div class="wrap hero-grid">
        <div>
            <p class="eyebrow"><?= icon('shield', 16) ?> Instant activation · Crypto payments</p>
            <h1><?= e(setting('hero_title')) ?></h1>
            <p class="lead"><?= e(setting('hero_subtitle')) ?></p>
            <div class="hero-cta">
                <a class="btn btn-primary btn-lg" href="<?= e(url('pricing')) ?>">See plans</a>
                <a class="btn btn-ghost btn-lg" href="<?= e(url('devices')) ?>">Supported devices</a>
            </div>
            <ul class="hero-points"><li><?= icon('check', 16) ?> No contract</li><li><?= icon('check', 16) ?> No auto-renewal</li><li><?= icon('check', 16) ?> Setup guides for every device</li></ul>
        </div>
        <div class="hero-art" aria-hidden="true">
            <div class="screen">
                <div class="screen-bar"><span></span><span></span><span></span></div>
                <div class="screen-grid"><?php for ($i = 0; $i < 9; $i++) : ?><i style="--d:<?= $i ?>"></i><?php endfor; ?></div>
                <div class="screen-play"><?= icon('play', 54) ?></div>
            </div>
            <div class="float-card fc1"><?= icon('bolt', 18) ?><span><strong>Activated</strong><small>in minutes</small></span></div>
            <div class="float-card fc2"><?= icon('lock', 18) ?><span><strong>Crypto</strong><small>BTC · USDT · ETH</small></span></div>
        </div>
    </div>
    <?php if ($stats) : ?>
    <div class="wrap stats">
        <?php foreach ($stats as $label => $v) : ?><div><strong><?= e($v) ?></strong><span><?= e($label) ?></span></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<section class="section">
    <div class="wrap">
        <header class="section-head"><p class="eyebrow">Why choose us</p><h2>Everything you need to start watching</h2></header>
        <div class="feature-grid">
            <?php foreach (App\Settings::lines('features') as $i => [$t, $d]) : ?>
                <div class="feature"><span class="f-ic"><?= icon($featIcons[$i % 6], 22) ?></span><h3><?= e($t) ?></h3><p><?= e($d) ?></p></div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php if ($plans) : ?>
<section class="section alt" id="plans">
    <div class="wrap">
        <header class="section-head"><p class="eyebrow">Pricing</p><h2>Simple plans, paid once</h2><p class="muted">Pick a duration. Your account is created automatically after the payment is confirmed.</p></header>
        <div class="plan-grid">
            <?php foreach ($plans as $p) { include __DIR__ . '/../partials/plan-card.php'; } ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section">
    <div class="wrap">
        <header class="section-head"><p class="eyebrow">How it works</p><h2>Start watching in 3 steps</h2></header>
        <ol class="steps">
            <li><span>1</span><h3>Choose a plan</h3><p>Create an account and pick 1, 3, 6 or 12 months.</p></li>
            <li><span>2</span><h3>Pay with crypto</h3><p>Pay with Bitcoin, USDT, Ethereum or another supported coin.</p></li>
            <li><span>3</span><h3>Watch anywhere</h3><p>Your login details appear in your dashboard with a guide for your device.</p></li>
        </ol>
    </div>
</section>

<section class="section alt">
    <div class="wrap">
        <header class="section-head"><p class="eyebrow">Devices</p><h2>Works on the screens you already own</h2></header>
        <div class="device-row">
            <?php foreach (App\Settings::lines('devices', 3) as [$t, $ic]) : ?><a class="device-chip" href="<?= e(url('devices')) ?>"><?= icon($ic ?: 'tv', 26) ?><span><?= e($t) ?></span></a><?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap narrow">
        <header class="section-head"><p class="eyebrow">FAQ</p><h2>Frequently asked questions</h2></header>
        <div class="faq">
            <?php foreach (array_slice(App\Settings::lines('faq'), 0, 6) as [$q, $a]) : ?>
                <details><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details>
            <?php endforeach; ?>
        </div>
        <p class="center"><a href="<?= e(url('faq')) ?>">See all questions →</a></p>
    </div>
</section>

<?php if ($posts) : ?>
<section class="section alt">
    <div class="wrap">
        <header class="section-head"><p class="eyebrow">Blog</p><h2>Guides & news</h2></header>
        <div class="post-grid">
            <?php foreach ($posts as $p) : ?><article class="post-card"><time><?= e(fmt_date($p['published_at'])) ?></time><h3><a href="<?= e(url('blog/' . $p['slug'])) ?>"><?= e($p['title']) ?></a></h3><p><?= e($p['excerpt']) ?></p></article><?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="cta-band">
    <div class="wrap cta-inner">
        <div><h2>Ready to start watching?</h2><p>Create your account in under a minute.</p></div>
        <a class="btn btn-gold btn-lg" href="<?= e(url('register')) ?>">Create my account</a>
    </div>
</section>
