<?php defined('APP') || exit; require_once __DIR__ . '/../partials/seo-ui.php'; require_once __DIR__ . '/../partials/charts.php';
use App\SearchEngines as SE;
$gOn = SE::googleConnected(); $gTok = (string) App\Settings::get('gsc_refresh') !== ''; $gReady = SE::googleReady();
$bOn = SE::bingConnected(); $bKey = (string) App\Settings::get('bing_api_key') !== '';
$origin = rtrim((string) preg_replace('#^(https?://[^/]+).*$#', '$1', abs_url('')), '/');
$perfTable = static function (array $rows, string $head, bool $pos = true, bool $link = false): string {
    if (!$rows) {
        return '<p class="muted">No data yet. New sites need a few days before Google shows search data.</p>';
    }
    $h = '<div class="t-wrap"><table class="a-table"><thead><tr><th>' . e($head) . '</th><th class="num">Clicks</th><th class="num">Impressions</th>' . ($pos ? '<th class="num">CTR</th><th class="num">Position</th>' : '') . '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $k = $link ? '<a href="' . e($r['key']) . '" target="_blank" rel="noopener" class="mono small">' . e(mb_strimwidth((string) preg_replace('#^https?://[^/]+#', '', $r['key']) ?: '/', 0, 60, '…')) . '</a>' : e($r['key']);
        $h .= '<tr><td>' . $k . '</td><td class="num">' . number_format($r['clicks']) . '</td><td class="num">' . number_format($r['impressions']) . '</td>' . ($pos ? '<td class="num">' . number_format(($r['ctr'] ?? ($r['impressions'] ? $r['clicks'] / $r['impressions'] : 0)) * 100, 1) . '%</td><td class="num">' . number_format((float) ($r['position'] ?? 0), 1) . '</td>' : '') . '</tr>';
    }
    return $h . '</tbody></table></div>';
}; ?>
<div class="a-title"><div><h1>Search Console</h1><p>Connect Google and Bing once — verification, sitemap submission and search reports are handled for you.</p></div></div>

<?php if ($steps) : ?>
<section class="a-card"><div class="a-card-head"><h2><?= e($steps['engine']) ?> setup</h2></div>
    <ul class="chk-list"><?php foreach ($steps['steps'] as [$ok, $msg]) : ?><li><?= chk_icon($ok ? 'ok' : 'bad') ?><span><?= e($msg) ?></span></li><?php endforeach; ?></ul></section>
<?php endif; ?>

<div class="a-grid">
<section class="a-card connect-card span2">
    <div class="connect-head"><span class="k-ic violet"><?= icon('globe', 22) ?></span><div><h2>Google Search Console</h2><p class="muted small">Sign in with Google: the site is verified, added to Search Console and the sitemap is submitted automatically.</p></div>
        <?php if ($gOn) : ?><span class="pill pill-ok">Connected</span><?php elseif ($gTok) : ?><span class="pill pill-warn">Setup not finished</span><?php endif; ?></div>
    <?php if ($gOn) : ?>
        <dl class="dl"><div><dt>Property</dt><dd class="mono"><?= e(setting('gsc_site')) ?></dd></div><div><dt>Connected</dt><dd><?= e(fmt_date((string) setting('gsc_connected_at'), true)) ?></dd></div><div><dt>Sitemap</dt><dd class="mono"><?= e(abs_url('sitemap.xml')) ?></dd></div></dl>
        <div class="connect-actions">
            <form method="post" action="<?= e(url('admin/seo/google/action')) ?>" data-busy="Loading…"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="refresh"><?= icon('refresh', 16) ?> Refresh data</button></form>
            <form method="post" action="<?= e(url('admin/seo/google/action')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="sitemap">Resubmit sitemap</button></form>
            <form method="post" action="<?= e(url('admin/seo/google/action')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="disconnect" data-confirm="Disconnect Google Search Console and revoke access?">Disconnect</button></form>
        </div>
    <?php elseif ($gTok) : ?>
        <p>You signed in, but the site is not verified yet. Make sure the site is online at <code><?= e(SE::siteUrl()) ?></code>, then:</p>
        <div class="connect-actions"><form method="post" action="<?= e(url('admin/seo/google/action')) ?>" data-busy="Verifying…"><?= App\Csrf::field() ?><button class="btn btn-primary" name="do" value="setup">Finish setup</button></form>
            <form method="post" action="<?= e(url('admin/seo/google/action')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="disconnect">Start over</button></form></div>
    <?php else : ?>
        <ol class="se-steps">
            <li><strong>Create a Google Cloud project</strong> (free) at <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener">console.cloud.google.com</a>.</li>
            <li><strong>Turn on two APIs:</strong> <a href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com" target="_blank" rel="noopener">Google Search Console API</a> and <a href="https://console.cloud.google.com/apis/library/siteverification.googleapis.com" target="_blank" rel="noopener">Site Verification API</a> → Enable.</li>
            <li><strong>OAuth consent screen</strong> (<a href="https://console.cloud.google.com/auth/branding" target="_blank" rel="noopener">Google Auth Platform</a>): app name = your site, audience <em>External</em>, add your Google email, then <strong>Publish app</strong> (in "Testing" Google signs you out after 7 days).</li>
            <li><strong>Create credentials</strong> → <a href="https://console.cloud.google.com/auth/clients/create" target="_blank" rel="noopener">OAuth client ID</a> → type <em>Web application</em>, and paste:
                <div class="copy-row"><span>Authorized JavaScript origin</span><code><?= e($origin) ?></code><button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e($origin) ?>">Copy</button></div>
                <div class="copy-row"><span>Authorized redirect URI</span><code><?= e(SE::googleRedirectUri()) ?></code><button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e(SE::googleRedirectUri()) ?>">Copy</button></div></li>
            <li><strong>Paste the Client ID and secret below</strong> and click Connect. On Google's screen choose your account; if it says "Google hasn't verified this app", click <em>Advanced → Go to (your site)</em> — it is your own app.</li>
        </ol>
        <form class="form" method="post" action="<?= e(url('admin/seo/google/client')) ?>"><?= App\Csrf::field() ?>
            <div class="row2"><label>Client ID<input name="gsc_client_id" value="<?= e(setting('gsc_client_id')) ?>" required placeholder="123…apps.googleusercontent.com" class="mono"></label>
                <label>Client secret<input name="gsc_client_secret" type="password" autocomplete="off" placeholder="<?= $gReady ? e(App\Crypt::mask((string) App\Settings::get('gsc_client_secret'))) . ' (saved)' : 'GOCSPX-…' ?>" class="mono"></label></div>
            <div class="btn-row"><button class="btn btn-primary"><?= icon('globe', 16) ?> Save & connect with Google</button></div>
        </form>
        <?php if (!str_starts_with(abs_url(''), 'https://')) : ?><p class="a-alert small">Google requires HTTPS for the redirect address. Turn on SSL for your domain first (cPanel → SSL/TLS Status → Run AutoSSL).</p><?php endif; ?>
    <?php endif; ?>
</section>

<section class="a-card connect-card">
    <div class="connect-head"><span class="k-ic teal"><?= icon('globe', 22) ?></span><div><h2>Bing Webmaster Tools</h2><p class="muted small">Also powers Yahoo, DuckDuckGo and Copilot results.</p></div><?php if ($bOn) : ?><span class="pill <?= setting('bing_verified') === '1' ? 'pill-ok' : 'pill-warn' ?>"><?= setting('bing_verified') === '1' ? 'Connected' : 'Not verified yet' ?></span><?php endif; ?></div>
    <?php if ($bOn) : ?>
        <dl class="dl"><div><dt>Site</dt><dd class="mono"><?= e(setting('bing_site')) ?></dd></div><div><dt>API key</dt><dd class="mono"><?= e(App\Crypt::mask((string) App\Settings::get('bing_api_key'))) ?></dd></div></dl>
        <div class="connect-actions">
            <?php if (setting('bing_verified') !== '1') : ?><form method="post" action="<?= e(url('admin/seo/bing/action')) ?>" data-busy="Verifying…"><?= App\Csrf::field() ?><button class="btn btn-primary btn-sm" name="do" value="verify">Verify again</button></form><?php endif; ?>
            <form method="post" action="<?= e(url('admin/seo/bing/action')) ?>" data-busy="Loading…"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="refresh"><?= icon('refresh', 16) ?> Refresh data</button></form>
            <form method="post" action="<?= e(url('admin/seo/bing/action')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="disconnect" data-confirm="Disconnect Bing Webmaster Tools?">Disconnect</button></form>
        </div>
    <?php else : ?>
        <ol class="se-steps">
            <li>Sign in at <a href="https://www.bing.com/webmasters/" target="_blank" rel="noopener">bing.com/webmasters</a> (Microsoft, Google or Facebook account).</li>
            <li>Click <strong>Settings</strong> (gear, top right) → <strong>API access</strong> → accept the terms → <strong>API key</strong> → <strong>Generate API key</strong>.</li>
            <li>Paste it here. Your site is added, verified and its sitemap submitted for you.</li>
        </ol>
        <form class="form" method="post" action="<?= e(url('admin/seo/bing/action')) ?>" data-busy="Connecting…"><?= App\Csrf::field() ?><input type="hidden" name="do" value="connect">
            <label>Bing API key<input name="bing_api_key" type="password" autocomplete="off" required class="mono" placeholder="<?= $bKey ? 'saved — paste again to reconnect' : '32 characters' ?>"></label>
            <div class="btn-row"><button class="btn btn-primary">Connect Bing</button></div></form>
        <p class="hint small">Tip: if Google is already connected, Bing can also import your site from Google Search Console in its own dashboard.</p>
    <?php endif; ?>
</section>
</div>

<?php if ($gOn || $bOn) : ?>
<nav class="a-tabs"><a href="<?= e(url('admin/seo/search')) ?>"<?= $engine === 'google' ? ' aria-current="page"' : '' ?>>Google performance</a><a href="<?= e(url('admin/seo/search?engine=bing')) ?>"<?= $engine === 'bing' ? ' aria-current="page"' : '' ?>>Bing performance</a></nav>
<?php endif; ?>

<?php if ($engine === 'google' && $gOn) : ?>
    <?php if (is_string($gPerf)) : ?><p class="a-alert"><?= e($gPerf) ?></p><?php elseif (is_array($gPerf)) : $t = $gPerf['totals']; $days = (int) (query('days') ?: 28) === 90 ? 90 : 28; ?>
    <div class="a-title"><div><p class="muted">Google Search, <?= e(fmt_date($gPerf['start'])) ?> – <?= e(fmt_date($gPerf['end'])) ?> (Google reports with a ~2 day delay) · updated <?= e(ago(gmdate('Y-m-d H:i:s', (int) $gPerf['ts']))) ?></p></div>
        <div class="seg"><a href="<?= e(url('admin/seo/search?days=28')) ?>"<?= $days === 28 ? ' aria-current="true"' : '' ?>>28 days</a><a href="<?= e(url('admin/seo/search?days=90')) ?>"<?= $days === 90 ? ' aria-current="true"' : '' ?>>3 months</a></div></div>
    <div class="kpis">
        <div class="kpi"><span class="k-ic violet"><?= icon('play', 22) ?></span><div><small>Total clicks</small><strong><?= number_format($t['clicks']) ?></strong></div></div>
        <div class="kpi"><span class="k-ic teal"><?= icon('eye', 22) ?></span><div><small>Impressions</small><strong><?= number_format($t['impressions']) ?></strong></div></div>
        <div class="kpi"><span class="k-ic amber"><?= icon('chart', 22) ?></span><div><small>Average CTR</small><strong><?= number_format($t['ctr'] * 100, 1) ?>%</strong></div></div>
        <div class="kpi"><span class="k-ic pink"><?= icon('star', 22) ?></span><div><small>Average position</small><strong><?= number_format($t['position'], 1) ?></strong></div></div>
    </div>
    <div class="a-grid">
        <section class="a-card"><div class="a-card-head"><h2>Clicks</h2></div><?= chart_lines(array_map(static fn($d) => date('M j', strtotime($d['key'])), $gPerf['date']), ['Clicks' => ['#7c5cff', array_column($gPerf['date'], 'clicks')]], 200) ?></section>
        <section class="a-card"><div class="a-card-head"><h2>Impressions</h2></div><?= chart_lines(array_map(static fn($d) => date('M j', strtotime($d['key'])), $gPerf['date']), ['Impressions' => ['#22c3a6', array_column($gPerf['date'], 'impressions')]], 200) ?></section>
    </div>
    <div class="a-grid">
        <section class="a-card span2"><div class="a-card-head"><h2>Top search queries</h2></div><?= $perfTable(array_slice($gPerf['query'], 0, 30), 'Query') ?></section>
        <section class="a-card"><div class="a-card-head"><h2>Devices</h2></div><?= chart_bars(array_map(static fn($r) => [ucfirst(strtolower($r['key'])), $r['clicks'], number_format($r['impressions']) . ' impr.'], $gPerf['device']), 'int', 'No data yet.') ?>
            <h3 class="mt">Countries</h3><?= chart_bars(array_map(static fn($r) => [strtoupper($r['key']), $r['clicks'], number_format($r['impressions']) . ' impr.'], array_slice($gPerf['country'], 0, 10)), 'int', 'No data yet.') ?></section>
    </div>
    <section class="a-card"><div class="a-card-head"><h2>Top pages in Google</h2></div><?= $perfTable(array_slice($gPerf['page'], 0, 25), 'Page', true, true) ?></section>
    <?php endif; ?>
    <section class="a-card" id="inspect"><div class="a-card-head"><h2>URL inspection</h2><span class="muted small">Is a page in Google's index?</span></div>
        <form class="a-filters" method="post" action="<?= e(url('admin/seo/google/action')) ?>" data-busy="Asking Google…"><?= App\Csrf::field() ?><input type="hidden" name="do" value="inspect"><input type="url" name="url" required value="<?= e($inspect['url'] ?? abs_url('')) ?>" class="mono grow"><button class="btn btn-primary btn-sm">Inspect</button></form>
        <?php if ($inspect) : $is = $inspect['r']['indexStatusResult'] ?? []; $verdict = (string) ($is['verdict'] ?? ''); ?>
        <dl class="dl">
            <div><dt>Result</dt><dd><span class="pill <?= $verdict === 'PASS' ? 'pill-ok' : ($verdict === 'FAIL' ? 'pill-bad' : 'pill-warn') ?>"><?= e($verdict === 'PASS' ? 'On Google' : ($verdict === 'FAIL' ? 'Not on Google' : ($verdict ?: 'Unknown'))) ?></span> <?= e((string) ($is['coverageState'] ?? '')) ?></dd></div>
            <div><dt>Last crawl</dt><dd><?= !empty($is['lastCrawlTime']) ? e(date('M j, Y H:i', strtotime((string) $is['lastCrawlTime']))) . ' UTC (' . e(strtolower((string) ($is['crawledAs'] ?? ''))) . ')' : 'Not crawled yet' ?></dd></div>
            <div><dt>Fetch / robots / indexing</dt><dd><?= e(implode(' · ', array_filter([(string) ($is['pageFetchState'] ?? ''), (string) ($is['robotsTxtState'] ?? ''), (string) ($is['indexingState'] ?? '')]))) ?></dd></div>
            <div><dt>Google canonical</dt><dd class="mono small"><?= e((string) ($is['googleCanonical'] ?? '—')) ?></dd></div>
            <?php if (!empty($inspect['r']['richResultsResult'])) : ?><div><dt>Rich results</dt><dd><?= e((string) ($inspect['r']['richResultsResult']['verdict'] ?? '')) ?> — <?= e(implode(', ', array_map(static fn($d) => (string) ($d['richResultType'] ?? ''), (array) ($inspect['r']['richResultsResult']['detectedItems'] ?? [])))) ?></dd></div><?php endif; ?>
        </dl>
        <?php if (!empty($inspect['r']['inspectionResultLink'])) : ?><p class="small"><a href="<?= e((string) $inspect['r']['inspectionResultLink']) ?>" target="_blank" rel="noopener">Open in Search Console → Request indexing</a></p><?php endif; ?>
        <?php endif; ?>
    </section>
<?php elseif ($engine === 'bing' && $bOn) : ?>
    <?php if (is_string($bPerf)) : ?><p class="a-alert"><?= e($bPerf) ?></p><?php elseif (is_array($bPerf)) : ?>
    <div class="kpis"><div class="kpi"><span class="k-ic teal"><?= icon('play', 22) ?></span><div><small>Bing clicks</small><strong><?= number_format($bPerf['totals']['clicks']) ?></strong></div></div>
        <div class="kpi"><span class="k-ic violet"><?= icon('eye', 22) ?></span><div><small>Impressions</small><strong><?= number_format($bPerf['totals']['impressions']) ?></strong></div></div></div>
    <section class="a-card"><div class="a-card-head"><h2>Bing traffic</h2></div><?= $bPerf['date'] ? chart_lines(array_map(static fn($d) => date('M j', strtotime($d['key'])), $bPerf['date']), ['Clicks' => ['#22c3a6', array_column($bPerf['date'], 'clicks')], 'Impressions' => ['#7c5cff', array_column($bPerf['date'], 'impressions')]], 220) : '<p class="muted">No traffic data yet.</p>' ?></section>
    <section class="a-card"><div class="a-card-head"><h2>Top Bing queries</h2></div><?= $perfTable(array_slice($bPerf['query'], 0, 30), 'Query') ?></section>
    <?php endif; ?>
<?php endif; ?>

<section class="a-card" id="instant">
    <div class="a-card-head"><h2>Instant indexing</h2><span class="muted small">IndexNow<?= $bOn ? ' + Bing URL submission' : '' ?></span></div>
    <form class="form" method="post" action="<?= e(url('admin/seo/indexnow')) ?>" data-busy="Sending…"><?= App\Csrf::field() ?>
        <label>Addresses to submit (one per line)<textarea name="urls" rows="4" class="mono" placeholder="<?= e(abs_url('pricing')) ?>"></textarea></label>
        <?php if ($bOn) : ?><label class="check"><input type="checkbox" name="bing" value="1" checked> Also send to the Bing URL Submission API</label><?php endif; ?>
        <div class="btn-row"><button class="btn btn-primary">Submit URLs</button><button class="btn btn-ghost" name="all" value="1">Submit all <?= count($urls) ?> pages</button></div>
    </form>
    <?php if ($log) : ?><details class="adv"><summary>Activity log</summary><ul class="a-list"><?php foreach ($log as $l) : ?><li><span class="dot-s <?= $l['ok'] ? 'ok' : 'bad' ?>"></span><span><strong><?= e(ucfirst($l['engine'])) ?> · <?= e($l['action']) ?></strong><small class="muted"><?= e(ago($l['ts'])) ?><?= $l['urls'] ? ' · ' . (int) $l['urls'] . ' URL(s)' : '' ?><?= $l['message'] ? ' · ' . e($l['message']) : '' ?></small></span></li><?php endforeach; ?></ul></details><?php endif; ?>
</section>
