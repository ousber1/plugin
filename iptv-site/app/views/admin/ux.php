<?php defined('APP') || exit;
$c = static fn(string $k, string $d = '0') => setting($k, $d) === '1' ? ' checked' : '';
$v = static fn(string $k, string $d = '') => e((string) setting($k, $d));
$tabs = App\Controllers\AdminGrowth::UX_TABS;
$form = static fn() => '<form class="form" method="post" action="' . e(url('admin/ux')) . '">' . App\Csrf::field() . '<input type="hidden" name="tab" value="' . e($tab) . '">'; ?>
<div class="a-title"><div><h1>User experience</h1><p>Cookie consent, popups, sticky offers, contact button, installable app and maintenance mode.</p></div></div>
<nav class="a-tabs scroll-x"><?php foreach ($tabs as $k => $l) : ?><a href="<?= e(url('admin/ux?tab=' . $k)) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'consent') : ?>
<section class="a-card"><div class="a-card-head"><h2>Cookie consent banner</h2><?= setting('cookie_on') === '1' ? '<span class="pill pill-ok">On</span>' : '<span class="pill">Off</span>' ?></div>
<?= $form() ?>
    <label class="check"><input type="checkbox" name="cookie_on" value="1"<?= $c('cookie_on') ?>> Show a cookie banner to new visitors</label>
    <label class="check"><input type="checkbox" name="cookie_block" value="1"<?= $c('cookie_block', '1') ?>> Wait for "Accept" before loading Google Analytics and your custom tracking code (needed for GDPR)</label>
    <label>Message<textarea name="cookie_text" rows="2"><?= $v('cookie_text', 'We use cookies to keep you signed in and to understand how our site is used.') ?></textarea></label>
    <div class="row2"><label>Policy link text<input name="cookie_link_text" value="<?= $v('cookie_link_text', 'Privacy policy') ?>"></label><label>Policy link<input name="cookie_policy" value="<?= $v('cookie_policy', '/privacy') ?>" class="mono"></label></div>
    <div class="row2"><label>Accept button<input name="cookie_accept" value="<?= $v('cookie_accept', 'Accept') ?>"></label><label>Reject button<input name="cookie_reject" value="<?= $v('cookie_reject', 'Only necessary') ?>"></label></div>
    <label>Position<select name="cookie_pos"><option value="bottom">Bar across the bottom</option><option value="left"<?= setting('cookie_pos') === 'left' ? ' selected' : '' ?>>Box in the bottom-left corner</option></select></label>
    <label class="check"><input type="checkbox" name="cookie_reask" value="1"> Ask everyone again (after you change your policy)</label>
    <p class="small muted">The first-party visitor statistics in this admin don't use cookies, so they keep working either way.</p>
    <button class="btn btn-primary">Save</button></form></section>

<?php elseif ($tab === 'popups') : ?>
<?php if ($edit !== null) : $p = $edit; ?>
<section class="a-card"><div class="a-card-head"><h2><?= $p['id'] ? 'Edit popup' : 'New popup' ?></h2><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/ux?tab=popups')) ?>">Back to list</a></div>
<?= $form() ?><input type="hidden" name="id" value="<?= e($p['id']) ?>">
    <label class="check"><input type="checkbox" name="on" value="1"<?= $p['on'] ? ' checked' : '' ?>> Active</label>
    <label>Internal name<input name="name" value="<?= e($p['name']) ?>" placeholder="Weekend offer" required></label>
    <label>Title<input name="title" value="<?= e($p['title']) ?>" placeholder="Get 10% off your first month"></label>
    <label>Text<textarea name="text" rows="3"><?= e($p['text']) ?></textarea></label>
    <div class="row2"><label>Button text<input name="btn" value="<?= e($p['btn']) ?>" placeholder="See plans"></label><label>Button link<input name="url" value="<?= e($p['url']) ?>" class="mono" placeholder="/pricing"></label></div>
    <div class="row2"><label>Promo code to copy <small class="muted">(optional)</small><input name="code" value="<?= e($p['code']) ?>" class="mono" placeholder="WELCOME10"></label><label>Image <small class="muted">(uploads/…)</small><input name="image" value="<?= e($p['image']) ?>" class="mono"></label></div>
    <div class="row2"><label>Show when<select name="trigger"><?php foreach (['delay' => 'After a number of seconds', 'scroll' => 'After scrolling (%)', 'exit' => 'Visitor is about to leave'] as $k => $l) : ?><option value="<?= $k ?>"<?= $p['trigger'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label><label>Seconds / percent<input type="number" name="value" min="0" max="600" value="<?= (int) $p['value'] ?>"></label></div>
    <div class="row2"><label>On which pages<select name="pages"><?php foreach (['all' => 'All public pages', 'home' => 'Home page only', 'list' => 'Only the paths below'] as $k => $l) : ?><option value="<?= $k ?>"<?= $p['pages'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label><label>Devices<select name="device"><?php foreach (['all' => 'All', 'mobile' => 'Phones only', 'desktop' => 'Computers only'] as $k => $l) : ?><option value="<?= $k ?>"<?= $p['device'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label></div>
    <label>Paths <small class="muted">(one per line, * at the end for "starts with")</small><textarea name="paths" rows="2" class="mono"><?= e($p['paths']) ?></textarea></label>
    <div class="row2"><label>Show again after (days, 0 = every visit)<input type="number" name="days" min="0" max="365" value="<?= (int) $p['days'] ?>"></label><label>Style<select name="style"><option value="center">Centered window</option><option value="bottom"<?= $p['style'] === 'bottom' ? ' selected' : '' ?>>Slide-in at the bottom</option></select></label></div>
    <button class="btn btn-primary">Save popup</button></form></section>
<?php else : ?>
<section class="a-card"><div class="a-card-head"><h2>Popups</h2><a class="btn btn-primary btn-sm" href="<?= e(url('admin/ux?tab=popups&edit=new')) ?>">+ New popup</a></div>
<?php if (!$popups) : ?><p class="muted">No popups yet. Use them for offers, a free-trial invite or a promo code. Popups never show in the customer area, checkout or admin.</p><?php else : ?>
<div class="t-wrap"><table class="a-table"><thead><tr><th>Name</th><th>Shows</th><th class="num">Views (30d)</th><th class="num">Clicks</th><th class="num">Click rate</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($popups as $p) : $sv = $pstats[$p['id']]['pv_pop'] ?? 0; $sc = $pstats[$p['id']]['pc_pop'] ?? 0; ?>
<tr><td><strong><?= e($p['name']) ?></strong><small class="muted d-block"><?= e($p['title']) ?></small></td>
<td class="small"><?= e(['delay' => 'after ' . (int) $p['value'] . 's', 'scroll' => 'at ' . (int) $p['value'] . '% scroll', 'exit' => 'on exit'][$p['trigger']] ?? '') ?> · <?= e(['all' => 'all pages', 'home' => 'home', 'list' => 'chosen pages'][$p['pages']] ?? '') ?></td>
<td class="num"><?= number_format($sv) ?></td><td class="num"><?= number_format($sc) ?></td><td class="num"><?= $sv ? round($sc / $sv * 100, 1) . '%' : '—' ?></td>
<td><?= $p['on'] ? '<span class="pill pill-ok">Active</span>' : '<span class="pill">Paused</span>' ?></td>
<td class="t-actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/ux?tab=popups&edit=' . $p['id'])) ?>">Edit</a>
<?php foreach (['toggle' => $p['on'] ? 'Pause' : 'Activate', 'delete' => 'Delete'] as $do => $l) : ?><form method="post" action="<?= e(url('admin/ux')) ?>" class="inline"><?= App\Csrf::field() ?><input type="hidden" name="tab" value="popups"><input type="hidden" name="id" value="<?= e($p['id']) ?>"><button class="btn btn-ghost btn-sm" name="do" value="<?= $do ?>"<?= $do === 'delete' ? ' data-confirm="Delete this popup?"' : '' ?>><?= e($l) ?></button></form><?php endforeach; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php endif; ?>

<?php elseif ($tab === 'engage') : ?>
<?= $form() ?>
<div class="a-grid">
<section class="a-card"><div class="a-card-head"><h2>Sticky offer bar</h2></div>
    <label class="check"><input type="checkbox" name="ux_sticky_on" value="1"<?= $c('ux_sticky_on') ?>> Show a bar at the bottom after visitors scroll</label>
    <label>Text<input name="ux_sticky_text" value="<?= $v('ux_sticky_text', 'Watch in HD on every device — plans from one month.') ?>"></label>
    <div class="row2"><label>Button<input name="ux_sticky_btn" value="<?= $v('ux_sticky_btn', 'See plans') ?>"></label><label>Link<input name="ux_sticky_url" value="<?= $v('ux_sticky_url', '/pricing') ?>" class="mono"></label></div>
    <label class="check"><input type="checkbox" name="ux_sticky_mobile" value="1"<?= $c('ux_sticky_mobile') ?>> Phones only</label></section>
<section class="a-card"><div class="a-card-head"><h2>Contact button</h2></div>
    <label class="check"><input type="checkbox" name="ux_contact_on" value="1"<?= $c('ux_contact_on') ?>> Show a floating contact button (WhatsApp, Telegram, email)</label>
    <label>Label<input name="ux_contact_label" value="<?= $v('ux_contact_label', 'Need help?') ?>"></label>
    <label>WhatsApp pre-filled message<input name="ux_wa_text" value="<?= $v('ux_wa_text', 'Hello, I have a question about your plans.') ?>"></label>
    <p class="small muted">Numbers and links come from Settings → Support (WhatsApp number, Telegram link, support email).</p></section>
<section class="a-card"><div class="a-card-head"><h2>Recent sales notice</h2></div>
    <label class="check"><input type="checkbox" name="ux_sales_on" value="1"<?= $c('ux_sales_on') ?>> Show small "someone just bought" notices from real paid orders</label>
    <label>Text <small class="muted">({plan} is filled in)</small><input name="ux_sales_text" value="<?= $v('ux_sales_text', 'Someone just bought the {plan} plan') ?>"></label>
    <label>Seconds between notices<input type="number" name="ux_sales_every" min="10" max="600" value="<?= $v('ux_sales_every', '25') ?>"></label>
    <p class="small muted">Only real orders from the last 7 days are shown — never names, emails or countries. Nothing shows when there are none.</p></section>
<section class="a-card"><div class="a-card-head"><h2>Reading helpers</h2></div>
    <label class="check"><input type="checkbox" name="ux_backtop" value="1"<?= $c('ux_backtop', '1') ?>> "Back to top" button</label>
    <label class="check"><input type="checkbox" name="ux_progress" value="1"<?= $c('ux_progress', '1') ?>> Reading progress bar on blog posts</label></section>
</div><button class="btn btn-primary">Save</button></form>

<?php elseif ($tab === 'app') : ?>
<section class="a-card"><div class="a-card-head"><h2>Installable app (PWA)</h2><?= setting('pwa_on') === '1' ? '<span class="pill pill-ok">On</span>' : '<span class="pill">Off</span>' ?></div>
<p class="small muted">Lets visitors add your site to their phone's home screen like an app, opens faster on repeat visits, and shows a friendly page when they're offline. Needs HTTPS.</p>
<?= $form() ?>
    <label class="check"><input type="checkbox" name="pwa_on" value="1"<?= $c('pwa_on') ?>> Turn on the installable app</label>
    <div class="row2"><label>App name<input name="pwa_name" value="<?= $v('pwa_name', (string) setting('site_name')) ?>" maxlength="60"></label><label>Short name (home screen)<input name="pwa_short" value="<?= $v('pwa_short') ?>" maxlength="12"></label></div>
    <div class="row2"><label>Theme color<input type="color" name="pwa_color" value="<?= $v('pwa_color', '#0a0e17') ?>"></label><label>Background color<input type="color" name="pwa_bg" value="<?= $v('pwa_bg', '#0a0e17') ?>"></label></div>
    <label>Icon <small class="muted">(square PNG, 512×512 recommended — upload it in Media first)</small><select name="pwa_icon"><option value="">— Use the site logo —</option><?php foreach ($icons as $i) : ?><option value="<?= e($i['path']) ?>"<?= setting('pwa_icon') === $i['path'] ? ' selected' : '' ?><?= $i['width'] !== $i['height'] ? ' disabled' : '' ?>><?= e($i['name']) ?> (<?= (int) $i['width'] ?>×<?= (int) $i['height'] ?>)</option><?php endforeach; ?></select></label>
    <button class="btn btn-primary">Save</button></form></section>

<?php elseif ($tab === 'maint') : ?>
<section class="a-card"><div class="a-card-head"><h2>Maintenance mode</h2><?= setting('maint_on') === '1' ? '<span class="pill pill-bad">On — visitors see the maintenance page</span>' : '<span class="pill">Off</span>' ?></div>
<?= $form() ?>
    <label class="check"><input type="checkbox" name="maint_on" value="1"<?= $c('maint_on') ?>> Show the maintenance page to visitors and customers</label>
    <label>Title<input name="maint_title" value="<?= $v('maint_title', 'We will be back soon') ?>"></label>
    <label>Message<textarea name="maint_text" rows="3"><?= $v('maint_text', 'We are making some improvements. Please check back in a few minutes.') ?></textarea></label>
    <label>Let these IP addresses in <small class="muted">(yours now: <span class="mono"><?= e(client_ip()) ?></span>)</small><input name="maint_ips" value="<?= $v('maint_ips') ?>" class="mono"></label>
    <p class="small muted">Signed-in admins always see the real site. Search engines get a "503 — try again later" so your rankings are kept. Payment webhooks and the cron keep working.</p>
    <button class="btn btn-primary">Save</button></form></section>

<?php else : ?>
<section class="a-card"><div class="a-card-head"><h2>404 "page not found"</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('this-page-does-not-exist')) ?>" target="_blank" rel="noopener">Preview</a></div>
<?= $form() ?>
    <label>Title<input name="p404_title" value="<?= $v('p404_title', 'Page not found') ?>"></label>
    <label>Text<textarea name="p404_text" rows="2"><?= $v('p404_text', "The page you're looking for has moved or doesn't exist.") ?></textarea></label>
    <label>Helpful links <small class="muted">(one per line: Label|/link)</small><textarea name="p404_links" rows="4" class="mono" placeholder="See plans|/pricing&#10;Setup guides|/blog&#10;Contact us|/contact"><?= $v('p404_links') ?></textarea></label>
    <p class="small muted">Missing pages are logged in SEO → Redirects so you can redirect them.</p>
    <button class="btn btn-primary">Save</button></form></section>
<?php endif; ?>
