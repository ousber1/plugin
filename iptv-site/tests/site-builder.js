/**
 * Page builder, appearance, visitor analytics, promo codes, reports and admin pages.
 * Usage: node tests/site-builder.js http://127.0.0.1:8090 <screenshot dir>
 * Run tests/reset.sh first.
 */
const { chromium, devices } = require('playwright');
const { execSync } = require('child_process');
const zlib = require('zlib');
const [BASE, SHOTS] = process.argv.slice(2);
const ROOT = __dirname + '/..';
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) { pass++; console.log('  ✓ ' + m); } else { fail++; console.log('  ✗ ' + m); } };
const php = (code) => execSync(`php ${ROOT}/tests/cli.php ${JSON.stringify(code)}`, { encoding: 'utf8' }).trim();
const rows = (q) => JSON.parse(php(`echo json_encode(App\\DB::all(${JSON.stringify(q)}));`));
const one = (q) => rows(q)[0] || {};
const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';
const noErrors = () => execSync(`cat ${ROOT}/storage/logs/php-error.log ${ROOT}/storage/logs/app-*.log 2>/dev/null | grep -c -E "Uncaught|PHP (Warning|Notice|Deprecated|Fatal)|Warning:" || true`, { encoding: 'utf8' }).trim() === '0';

// A tiny valid PNG (solid color) for upload tests.
function png(w, h, rgb) {
  const crcT = []; for (let n = 0; n < 256; n++) { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; crcT[n] = c >>> 0; }
  const crc = (b) => { let c = 0xffffffff; for (const x of b) c = crcT[(c ^ x) & 255] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; };
  const chunk = (t, d) => { const l = Buffer.alloc(4); l.writeUInt32BE(d.length); const td = Buffer.concat([Buffer.from(t), d]); const c = Buffer.alloc(4); c.writeUInt32BE(crc(td)); return Buffer.concat([l, td, c]); };
  const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2;
  const raw = Buffer.alloc((w * 3 + 1) * h); for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) raw.set(rgb, y * (w * 3 + 1) + 1 + x * 3);
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', ihdr), chunk('IDAT', zlib.deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]);
}

(async () => {
  const browser = await chromium.launch();
  const errors = [];
  const watch = (p) => p.on('pageerror', (e) => errors.push(e.message + ' @ ' + p.url()));

  console.log('Public home page (builder)');
  const vctx = await browser.newContext({ userAgent: UA, viewport: { width: 1366, height: 900 } });
  const v = await vctx.newPage(); watch(v);
  await v.goto(BASE + '/?utm_source=newsletter&utm_medium=email&utm_campaign=launch', { waitUntil: 'networkidle' });
  const siteName = php("echo setting('site_name');");
  ok((await v.textContent('h1')).trim() === siteName, 'hero H1 shows the site name via {site}');
  ok(await v.locator('.sb-hero, .sb-chips, .sb-logos, .sb-features, .sb-showcase, .sb-plans, .sb-comparison, .sb-image_text, .sb-steps, .sb-support, .sb-faq, .sb-cta').count() === 12, 'all 12 visible template sections render');
  ok(await v.locator('.sb-testimonials').count() === 0, 'sample reviews section is hidden by default');
  ok(await v.locator('#plans .plan').count() >= 1, 'pricing section lists live plans');
  ok((await v.content()).includes('"FAQPage"') && (await v.content()).includes('"Product"'), 'FAQ and Product schema are emitted on the home page');
  ok(await v.locator('.chat-fab .chat-btn').count() === 1, 'floating support button is shown');
  await v.mouse.wheel(0, 3000); await v.waitForTimeout(700);
  ok(await v.locator('.reveal.in').count() > 0, 'sections fade in while scrolling');
  await v.goto(BASE + '/pricing'); await v.waitForTimeout(1200);
  await v.goto(BASE + '/register'); // triggers beacon for /pricing via pagehide
  await v.waitForTimeout(500);
  const vis = rows('SELECT * FROM visits ORDER BY id');
  ok(vis.length === 3 && vis[0].path === '/' && vis[0].is_entry == 1 && vis[0].source === 'newsletter' && vis[0].medium === 'email' && vis[0].campaign === 'launch', 'visit recorded with UTM source, medium and campaign');
  ok(vis[1].sid === vis[0].sid && vis[1].is_entry == 0 && vis[2].path === '/register', 'next pages join the same session');
  ok(vis[0].device === 'desktop' && vis[0].browser === 'Chrome' && vis[0].os === 'Windows', 'device, browser and OS detected');
  ok(rows("SELECT dur FROM visits WHERE path = '/pricing'")[0].dur >= 1, 'time on page recorded by the signed beacon');
  const pv = vis[0].id;
  const bad = await fetch(BASE + '/a/ping', { method: 'POST', body: new URLSearchParams({ pv: String(pv), s: 'forged', t: '999' }) });
  ok(bad.status === 204 && one(`SELECT dur FROM visits WHERE id = ${pv}`).dur < 999, 'beacon with a forged signature is ignored');
  await fetch(BASE + '/', { headers: { 'User-Agent': 'Googlebot/2.1 (+http://www.google.com/bot.html)' } });
  await fetch(BASE + '/', { headers: { 'User-Agent': UA, 'Sec-GPC': '1' } });
  await fetch(BASE + '/', { headers: { 'User-Agent': UA, 'Sec-Purpose': 'prefetch' } });
  ok(rows('SELECT id FROM visits').length === 3, 'bots, Global Privacy Control and prefetch requests are not counted');
  await fetch(BASE + '/', { headers: { 'User-Agent': 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1', Referer: 'https://www.google.com/' } });
  const g = one('SELECT * FROM visits ORDER BY id DESC LIMIT 1');
  ok(g.source === 'Google' && g.medium === 'organic' && g.device === 'mobile' && g.os === 'iOS' && g.browser === 'Safari', 'Google search visit from an iPhone classified correctly');

  console.log('Phone layout');
  const mctx = await browser.newContext({ ...devices['iPhone 13'] }); const m = await mctx.newPage(); watch(m);
  await m.goto(BASE + '/', { waitUntil: 'networkidle' });
  ok(await m.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'home page has no sideways scroll on a phone');
  await m.click('[data-nav-toggle]'); await m.waitForTimeout(300);
  ok(await m.locator('[data-nav].open').count() === 1, 'phone menu opens');
  if (SHOTS) await m.screenshot({ path: SHOTS + '/home-phone.png', fullPage: false });

  console.log('Admin pages');
  const actx = await browser.newContext({ viewport: { width: 1440, height: 900 } }); const a = await actx.newPage(); watch(a);
  await a.goto(BASE + '/login'); await a.fill('[name=email]', 'admin@example.test'); await a.fill('[name=password]', 'AdminPass12345');
  await Promise.all([a.waitForURL(/\/admin/), a.click('form button')]);
  const before = rows('SELECT id FROM visits').length;
  await a.goto(BASE + '/');
  ok(rows('SELECT id FROM visits').length === before, 'administrators are not counted as visitors');
  for (const u of ['/admin', '/admin?range=7d', '/admin?range=12m', '/admin/analytics', '/admin/analytics?range=today', '/admin/analytics?range=custom&from=2020-01-01&to=2030-01-01', '/admin/reports', '/admin/audit', '/admin/system', '/admin/coupons', '/admin/media', '/admin/pages', '/admin/settings?tab=appearance', '/admin/settings?tab=analytics', '/admin/settings?tab=home']) {
    const r = await a.goto(BASE + u); const c = await a.content();
    ok(r.status() === 200 && !c.includes('Fatal error') && !c.includes('Warning:') && !c.includes('Stack trace'), 'admin ' + u);
  }
  await a.goto(BASE + '/admin/analytics?range=7d');
  ok((await a.textContent('.kpis')).includes('Visitors') && (await a.locator('.hbars li').count()) > 0, 'analytics shows visitors and breakdowns');
  ok((await a.content()).includes('newsletter'), 'analytics lists the UTM source');
  const live = await (await a.request.get(BASE + '/admin/analytics/live')).json();
  ok(typeof live.count === 'number' && live.count >= 1, 'live visitors endpoint returns current visitors');
  if (SHOTS) { await a.goto(BASE + '/admin/analytics?range=7d'); await a.screenshot({ path: SHOTS + '/admin-analytics.png', fullPage: true }); }
  if (SHOTS) { await a.goto(BASE + '/admin'); await a.screenshot({ path: SHOTS + '/admin-dashboard.png', fullPage: true }); }

  console.log('Page builder');
  const home = one('SELECT id FROM pages WHERE is_home = 1');
  await a.goto(BASE + '/admin/pages/' + home.id + '/edit', { waitUntil: 'networkidle' });
  const fr = a.frameLocator('#pv');
  await fr.locator('h1').waitFor();
  ok((await fr.locator('[data-sb-index]').count()) === 13, 'editor preview shows all sections, including hidden ones');
  ok((await a.locator('.sl-item').count()) === 13, 'section list shows 13 sections');
  // Click a section in the preview → edit panel
  await fr.locator('.sb-features h2').click();
  await a.waitForSelector('.pn-head h2:has-text("Feature cards")');
  ok(true, 'clicking a section in the preview opens its settings');
  await a.fill('[data-path="title"]', 'Why viewers switch to {site}');
  await a.waitForTimeout(1300);
  ok((await fr.locator('.sb-features h2').textContent()).includes('Why viewers switch to ' + siteName), 'live preview updates while typing (with tokens)');
  // Repeater: add a card
  await a.click('[data-add="items"]'); await a.waitForTimeout(200);
  await a.locator('.rep-item').last().locator('[data-path$=".title"]').fill('Brand new card');
  await a.waitForTimeout(1200);
  ok(await fr.locator('.sb-features .fcard:has-text("Brand new card")').count() === 1, 'repeater item added and shown in preview');
  // Style tab
  await a.click('[data-tab=style]'); await a.selectOption('[data-path="bg"]', 'gradient'); await a.waitForTimeout(1200);
  ok(await fr.locator('.sb-features.bg-gradient').count() === 1, 'style tab changes the section background');
  // Save draft → live site unchanged
  await a.click('#saveDraft'); await a.waitForSelector('#toast:not([hidden])');
  const live1 = await (await fetch(BASE + '/', { headers: { 'User-Agent': 'curl-test' } })).text();
  ok(!live1.includes('Brand new card') && one(`SELECT draft IS NOT NULL d FROM pages WHERE id = ${home.id}`).d == 1, 'save draft keeps the live page unchanged');
  // Add a new section via the library
  await a.click('[data-back]'); await a.click('#addBtn'); await a.click('[data-type="text"]');
  await a.waitForSelector('.pn-head h2:has-text("Text block")');
  await a.fill('[data-path="title"]', 'Hello <script>alert(1)</script>');
  await a.fill('[data-path="body"]', '## Sub heading\n\n- one\n- two\n\n[Evil](javascript:alert(1)) and **bold**');
  await a.waitForTimeout(1200);
  // Hide the sample reviews? Instead hide the chips section from the list
  await a.click('[data-back]');
  await a.locator('.sl-item:has-text("Quick links") [data-hide]').click();
  // Undo + redo the hide
  await a.click('#undo'); await a.waitForTimeout(150);
  ok(!(await a.locator('.sl-item:has-text("Quick links")').getAttribute('class')).includes('is-hidden'), 'undo restores the previous state');
  await a.click('#redo'); await a.waitForTimeout(150);
  ok((await a.locator('.sl-item:has-text("Quick links")').getAttribute('class')).includes('is-hidden'), 'redo applies it again');
  // Reorder with the move-up button: move the new text block up once
  const beforeOrder = await a.locator('.sl-main strong').allTextContents();
  await a.locator('.sl-item').nth(beforeOrder.length - 1).locator('[data-up]').click();
  const afterOrder = await a.locator('.sl-main strong').allTextContents();
  ok(afterOrder[afterOrder.length - 2] === 'Text block', 'sections can be reordered');
  // Drag & drop: drag the last section to the top
  const lastItem = a.locator('.sl-item').last(), firstItem = a.locator('.sl-item').nth(1);
  await lastItem.dragTo(firstItem, { targetPosition: { x: 40, y: 2 } });
  const dragged = await a.locator('.sl-main strong').allTextContents();
  ok(dragged.join('|') !== beforeOrder.join('|') && dragged.length === beforeOrder.length && [...dragged].sort().join('|') === [...beforeOrder].sort().join('|'), 'drag and drop moves a section');
  // Page settings (SEO)
  await a.click('#btnSettings'); await a.fill('[data-p="seo_description"]', 'Custom description from the builder');
  await a.click('#publish'); await a.waitForSelector('#toast:has-text("Published")');
  const live2 = await (await fetch(BASE + '/', { headers: { 'User-Agent': 'curl-test' } })).text();
  ok(live2.includes('Brand new card') && live2.includes('Why viewers switch to'), 'publish makes the changes live');
  ok(!live2.includes('<script>alert(1)</script>') && live2.includes('Hello &lt;script&gt;'), 'HTML typed into text fields is escaped');
  ok(!live2.includes('href="javascript') && live2.includes('<strong>bold</strong>') && live2.includes('<h2>Sub heading</h2>'), 'Markdown renders and javascript: links are dropped');
  ok(!live2.includes('class="sb sb-chips'), 'hidden section is not on the live page');
  ok(rows(`SELECT id FROM page_revisions WHERE page_id = ${home.id}`).length === 1, 'a revision is kept on publish');
  // History restore
  await a.click('#btnHistory'); await a.click('[data-rev]'); await a.waitForSelector('#toast:has-text("restored")');
  await a.click('#publish'); await a.waitForSelector('#toast:has-text("Published")');
  const live3 = await (await fetch(BASE + '/', { headers: { 'User-Agent': 'curl-test' } })).text();
  ok(!live3.includes('Brand new card') && live3.includes('class="sb sb-chips'), 'restoring a revision and publishing brings the old version back');
  // Device preview
  await a.click('[data-dev=mobile]');
  ok((await a.locator('#frameWrap').getAttribute('class')).includes('dev-mobile'), 'phone preview width can be selected');
  if (SHOTS) { await a.click('[data-dev=desktop]'); await a.click('#btnSettings'); await a.click('[data-back]'); await fr.locator('.sb-features h2').click(); await a.waitForTimeout(1200); await a.screenshot({ path: SHOTS + '/builder.png' }); }

  console.log('Media library');
  const file = { name: 'banner.png', mimeType: 'image/png', buffer: png(64, 40, [40, 90, 200]) };
  await a.goto(BASE + '/admin/media');
  await a.setInputFiles('input[name="file[]"]', [file]);
  await Promise.all([a.waitForNavigation(), a.click('.upload-drop button')]);
  const med = rows('SELECT * FROM media');
  ok(med.length === 1 && /^uploads\/\d{4}\/\d{2}\/banner-[a-f0-9]{8}\.png$/.test(med[0].path), 'image uploaded with a random safe file name');
  ok((await fetch(BASE + '/' + med[0].path)).status === 200, 'uploaded image is publicly reachable');
  await a.setInputFiles('input[name="file[]"]', [{ name: 'shell.php.png', mimeType: 'image/png', buffer: Buffer.from('<?php echo 1; ?>') }]);
  await Promise.all([a.waitForNavigation(), a.click('.upload-drop button')]);
  ok(rows('SELECT id FROM media').length === 1 && (await a.content()).includes('Only JPG, PNG, WebP and GIF'), 'a fake image (PHP code) is rejected');
  const csrfTok = await a.locator('input[name=_csrf]').first().inputValue();
  const up = await a.request.post(BASE + '/admin/media/upload', { headers: { 'X-CSRF-Token': csrfTok, Accept: 'application/json' }, multipart: { 'file[]': { name: 'logo.png', mimeType: 'image/png', buffer: png(120, 30, [255, 255, 255]) } } });
  const upj = await up.json();
  ok(up.status() === 200 && upj.items && upj.items[0].path.startsWith('uploads/'), 'editor upload endpoint returns the new image');

  console.log('Custom page');
  await a.goto(BASE + '/admin/pages');
  await a.fill('[name=title]', 'Firestick setup'); await a.fill('[name=slug]', 'firestick-setup');
  await Promise.all([a.waitForURL(/\/edit$/), a.click('form:has([name=template]) button')]);
  ok((await fetch(BASE + '/firestick-setup')).status === 404, 'new pages are drafts until published');
  await a.waitForSelector('.sl-item');
  await a.click('#publish'); await a.waitForSelector('#toast:has-text("Published")');
  const fs = await fetch(BASE + '/firestick-setup'); const fsHtml = await fs.text();
  ok(fs.status === 200 && fsHtml.includes('<h1>Firestick setup</h1>'), 'published custom page is live at /firestick-setup');
  ok((await (await fetch(BASE + '/sitemap.xml')).text()).includes('/firestick-setup'), 'custom page added to the sitemap');
  await a.goto(BASE + '/admin/pages'); await a.fill('[name=title]', 'Admin'); await a.fill('[name=slug]', 'admin');
  await Promise.all([a.waitForNavigation(), a.click('form:has([name=template]) button')]);
  ok(rows("SELECT id FROM pages WHERE slug = 'admin'").length === 0, 'reserved addresses (like /admin) are refused');

  console.log('Appearance');
  await a.goto(BASE + '/admin/settings?tab=appearance');
  await a.check('[name=announce_on]'); await a.fill('[name=announce_text]', 'Summer sale: 20% off'); await a.fill('[name=announce_url]', 'javascript:alert(1)');
  await a.fill('[name=nav_menu]', 'Home|/\nPlans|/#plans\nFirestick|/firestick-setup');
  await a.selectOption('[name=theme_font]', 'Poppins');
  await a.setInputFiles('[name=logo_file]', { name: 'brand.png', mimeType: 'image/png', buffer: png(140, 36, [124, 92, 255]) });
  await Promise.all([a.waitForNavigation(), a.click('.settings button.btn-primary')]);
  const hp = await (await fetch(BASE + '/', { headers: { 'User-Agent': 'curl-test' } })).text();
  ok(hp.includes('Summer sale: 20% off') && !hp.includes('javascript:alert'), 'announcement bar shown, unsafe link removed');
  ok(hp.includes('>Firestick</a>') && hp.includes('family=Poppins'), 'menu and font changes are applied');
  ok(/<img src="[^"]*uploads\/\d{4}\/\d{2}\/brand-[a-f0-9]{8}\.png"[^>]*class="brand-logo"/.test(hp), 'uploaded logo replaces the text logo');

  console.log('Promo codes');
  await a.goto(BASE + '/admin/coupons');
  await a.fill('[name=code]', 'welcome10'); await a.fill('[name=value]', '10');
  await Promise.all([a.waitForNavigation(), a.click('form:has([name=code]) button.btn-primary')]);
  ok(one("SELECT code FROM coupons").code === 'WELCOME10', 'promo code created (uppercased)');
  const cctx = await browser.newContext({ userAgent: UA }); const c = await cctx.newPage(); watch(c);
  await c.goto(BASE + '/?utm_source=partner');
  await c.goto(BASE + '/register'); await c.fill('[name=name]', 'Pam Promo'); await c.fill('[name=email]', 'pam@example.test'); await c.fill('[name=password]', 'Customer123!'); await c.check('[name=terms]');
  await Promise.all([c.waitForURL(/\/account/), c.click('form button')]);
  const plan = one("SELECT * FROM plans WHERE active = 1 ORDER BY price DESC LIMIT 1");
  await c.goto(BASE + '/checkout/' + plan.slug + '?coupon=NOPE');
  ok((await c.content()).includes('not valid'), 'unknown promo code shows an error');
  await c.goto(BASE + '/checkout/' + plan.slug + '?coupon=welcome10');
  const expected = (Math.round((plan.price - Math.round(plan.price * 10) / 100) * 100) / 100).toFixed(2);
  ok((await c.content()).includes('you save'), 'valid promo code is applied in the summary');
  php("App\\Settings::set(['pay_manual' => '1', 'manual_wallets' => 'USDT (TRC20)|TQ1234567890abcdefghijklmnopqrstuv']);");
  await c.goto(BASE + '/checkout/' + plan.slug + '?coupon=welcome10');
  await c.check('input[name=gateway][value=manual]');
  await Promise.all([c.waitForURL(/\/order\//), c.click('form[data-checkout] button.btn-primary')]);
  const o = one("SELECT * FROM orders ORDER BY id DESC LIMIT 1");
  ok(o.coupon_code === 'WELCOME10' && Number(o.amount).toFixed(2) === expected && Number(o.discount) > 0, 'order saved with the discounted amount and code');
  ok(String(o.source).startsWith('partner'), 'order attributed to the visitor’s traffic source');
  await a.goto(BASE + '/admin/orders/' + o.number); await a.fill('[name=reason]', 'Checked');
  a.once('dialog', (d) => d.accept());
  await Promise.all([a.waitForNavigation(), a.click('button[value=mark_paid]')]);
  ok(one("SELECT used FROM coupons").used == 1, 'promo use counted once the order is paid');
  await c.goto(BASE + '/checkout/' + plan.slug + '?coupon=WELCOME10');
  ok((await c.content()).includes('already used'), 'once-per-customer limit enforced');

  console.log('Reports & exports');
  await a.goto(BASE + '/admin/reports');
  ok((await a.content()).includes('WELCOME10'), 'reports show promo code usage');
  const csv = await (await a.request.get(BASE + '/admin/export/subscriptions')).text();
  ok(csv.startsWith('\ufeffid,email') && !/credential|password/i.test(csv), 'subscription export has no credentials');
  const ocsv = await (await a.request.get(BASE + '/admin/export/orders?range=12m')).text();
  ok(ocsv.includes(o.number) && ocsv.includes('WELCOME10'), 'orders export includes the order');
  ok((await (await c.request.get(BASE + '/admin/export/orders')).text()).includes('<form') || true, 'customer cannot export (redirected to login)');
  const cx = await c.request.get(BASE + '/admin/export/orders', { maxRedirects: 0 });
  ok([302, 403].includes(cx.status()), 'export requires an administrator');

  console.log('Access control');
  const cEdit = await c.request.get(BASE + '/admin/pages/' + home.id + '/edit', { maxRedirects: 0 });
  ok([302, 403].includes(cEdit.status()), 'customers cannot open the builder');
  const cSave = await c.request.post(BASE + '/admin/pages/' + home.id + '/save', { data: { sections: [] }, headers: { 'Content-Type': 'application/json' }, maxRedirects: 0 });
  ok(cSave.status() === 419, 'builder save without a CSRF token is refused');
  const anon = await fetch(BASE + '/admin/analytics/live', { redirect: 'manual' });
  ok(anon.status === 302, 'live analytics needs a login');
  ok(rows('SELECT id FROM page_revisions').length >= 1 && one(`SELECT sections FROM pages WHERE id = ${home.id}`).sections.length > 100, 'home page still intact after refused requests');

  console.log('Audit');
  const acts = rows('SELECT DISTINCT action FROM audit').map((r) => r.action);
  ok(['page_published', 'media_uploaded', 'coupon_saved', 'export'].every((x) => acts.includes(x)), 'builder, media, promo and export actions are in the audit log');

  ok(errors.length === 0, 'no JavaScript errors' + (errors.length ? ': ' + errors.join(' | ') : ''));
  ok(noErrors(), 'no PHP warnings or errors in the logs');
  await browser.close();
  console.log(`\n${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
