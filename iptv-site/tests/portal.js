/**
 * Customer portal: dashboard, My Accounts, Apps & Guides, Plans & Billing, Transactions,
 * Referrals & Gifts (gift codes, concurrent redemption, refunds), support tickets,
 * the admin portal editor, theme and phone layouts.
 * Usage: node tests/portal.js http://127.0.0.1:8090 <screenshot dir>   (run tests/reset.sh first)
 */
const { chromium, devices } = require('playwright');
const { execSync, exec } = require('child_process');
const [BASE, SHOTS] = process.argv.slice(2);
const ROOT = __dirname + '/..';
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) { pass++; console.log('  ✓ ' + m); } else { fail++; console.log('  ✗ ' + m); } };
const php = (code) => execSync(`php ${ROOT}/tests/cli.php ${JSON.stringify(code)}`, { encoding: 'utf8' }).trim();
const rows = (q) => JSON.parse(php(`echo json_encode(App\\DB::all(${JSON.stringify(q)}));`));
const one = (q) => rows(q)[0] || {};
const noErrors = () => execSync(`cat ${ROOT}/storage/logs/php-error.log ${ROOT}/storage/logs/app-*.log 2>/dev/null | grep -c -E "Uncaught|PHP (Warning|Notice|Deprecated|Fatal)|Warning:" || true`, { encoding: 'utf8' }).trim() === '0';
const markPaid = (num) => php(`App\\Orders::markPaid(App\\Orders::byNumber('${num}'), 'test');`);

async function register(page, name, email) {
  await page.goto(BASE + '/register');
  await page.fill('[name=name]', name); await page.fill('[name=email]', email); await page.fill('[name=password]', 'Customer123!');
  await page.check('[name=terms]');
  await Promise.all([page.waitForURL(/\/account/), page.click('form button')]);
}
async function login(page, email, pass) {
  await page.goto(BASE + '/login'); await page.fill('[name=email]', email); await page.fill('[name=password]', pass);
  await Promise.all([page.waitForURL(/\/(account|admin)/), page.click('form button')]);
}
async function pay(page, url, target) {
  await page.goto(url);
  if (target) await page.check(`input[name=target][value="${target}"]`);
  await page.check('input[name=gateway][value=manual]');
  await Promise.all([page.waitForURL(/\/order\//), page.click('form[data-checkout] button.btn-primary')]);
  return rows('SELECT * FROM orders ORDER BY id DESC LIMIT 1')[0];
}

(async () => {
  php("App\\Settings::set(['pay_manual' => '1']);");
  const browser = await chromium.launch();
  const errors = [];
  const watch = (p) => p.on('pageerror', (e) => errors.push(e.message + ' @ ' + p.url()));
  const plan = one('SELECT * FROM plans WHERE active = 1 ORDER BY sort, months LIMIT 1');

  console.log('New customer: empty states');
  const ac = await browser.newContext({ viewport: { width: 1440, height: 950 } });
  const a = await ac.newPage(); watch(a);
  await register(a, 'Ana Buyer', 'ana@example.test');
  ok(a.url().endsWith('/account'), 'after sign-up the customer lands on the full-page dashboard');
  const h1 = (await a.textContent('h1')).trim();
  ok(/^Good (morning|afternoon|evening), Ana!$/.test(h1), 'greeting uses the time of day and first name');
  ok(await a.locator('.p-stat').count() === 4 && (await a.textContent('.p-stats')).includes('Inactive') && (await a.textContent('.p-stats')).includes('N/A'), 'four status cards: subscription, expires, referrals, transactions');
  ok((await a.textContent('.p-account')).includes('No active subscription') && await a.locator('.p-account a:has-text("Subscribe Now")').count() === 1, 'Account Details shows “No active subscription” with Subscribe Now');
  ok(await a.locator('.p-action').count() === 4 && await a.locator('.p-soon:has-text("SOON")').count() === 1, 'Start Watching (soon), Download Apps, Open Ticket, Refer a Friend');
  ok((await a.textContent('.p-two')).includes('No transactions yet') && (await a.textContent('.p-two')).includes('No support tickets'), 'empty recent transactions and tickets');
  ok(await a.locator('.side-ref:has-text("FREE")').count() === 1 && await a.locator('.side-gift').count() === 1, 'sidebar shows the free-days and gift cards');
  await a.click('[data-notice-close]');
  await a.reload();
  ok(await a.locator('[data-notice]').isHidden(), 'dismissed notice stays hidden');
  await a.goto(BASE + '/account/subscriptions');
  ok((await a.textContent('.p-head p')).trim() === '0 streaming accounts' && (await a.textContent('.p-empty-card')).includes('No streaming accounts yet'), 'My Accounts empty state');
  if (SHOTS) await a.screenshot({ path: SHOTS + '/portal-empty-accounts.png' });

  console.log('Theme and sidebar');
  await a.goto(BASE + '/account');
  await a.click('[data-theme-toggle]');
  await a.reload();
  ok(await a.evaluate(() => document.documentElement.getAttribute('data-theme')) === 'light', 'light theme is remembered after reload');
  ok(await a.evaluate(() => getComputedStyle(document.body).backgroundColor) === 'rgb(243, 245, 250)', 'light theme colours applied');
  if (SHOTS) await a.screenshot({ path: SHOTS + '/portal-light.png' });
  await a.click('[data-theme-toggle]');
  await a.click('[data-side-collapse]');
  ok(await a.evaluate(() => document.body.classList.contains('side-mini')), 'menu button collapses the sidebar on desktop');
  await a.click('[data-side-collapse]');

  console.log('Plans & Billing');
  await a.goto(BASE + '/account/plans');
  const cards = await a.locator('.pk').count();
  ok(cards === rows('SELECT id FROM plans WHERE active = 1').length, 'one card per active plan');
  ok(await a.locator('.pk-save').count() >= 1 && (await a.textContent('.pk-save')).includes('/mo'), 'savings shown with the monthly price');
  ok(await a.locator('.pk-note:has-text("No auto-renewal")').count() === cards, 'every plan says one-time payment, no auto-renewal');
  ok(await a.locator('.inc-item').count() >= 6 && await a.locator('.secure').count() === 1 && await a.locator('.guide').count() >= 1, 'what’s included, secure payment and crypto guides');
  ok((await a.getAttribute('.pk .btn', 'href')).endsWith('/checkout/' + plan.slug), 'new account: Subscribe goes to checkout');
  await a.goto(BASE + '/account/plans?gift=1');
  ok((await a.textContent('.p-target summary')).includes('Gift a subscription') && (await a.getAttribute('.pk .btn', 'href')).endsWith('?gift=1'), 'gift mode changes the buttons to gift checkout');

  console.log('Gift purchase');
  const g1 = await pay(a, BASE + '/checkout/' + plan.slug + '?gift=1', 'gift');
  ok(g1.purpose === 'gift' && g1.status === 'pending', 'gift order created and waiting for payment');
  ok(rows(`SELECT id FROM gift_codes WHERE order_id = ${g1.id}`).length === 0, 'no code before the payment is confirmed');
  markPaid(g1.number); markPaid(g1.number);
  const codes1 = rows(`SELECT * FROM gift_codes WHERE order_id = ${g1.id}`);
  ok(codes1.length === 1 && codes1[0].status === 'issued', 'payment confirmed → exactly one gift code (duplicate event ignored)');
  ok(rows(`SELECT id FROM jobs WHERE order_id = ${g1.id}`).length === 0 && rows("SELECT id FROM subscriptions WHERE user_id = " + g1.user_id).length === 0, 'a gift purchase does not create an account for the buyer');
  await a.goto(BASE + '/account/referrals');
  const shown = await a.inputValue('.copy-sm.mini input');
  ok(shown.replace(/-/g, '') === codes1[0].code && /^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/.test(shown), 'buyer sees the code (XXXX-XXXX-XXXX) with a copy button');
  await a.goto(BASE + '/account/orders');
  ok((await a.textContent('table')).includes('Gift') && (await a.textContent('table')).includes('Code issued'), 'Transactions shows the gift and “Code issued”');

  console.log('Gift redemption');
  const bc = await browser.newContext({ viewport: { width: 1440, height: 950 } });
  const b = await bc.newPage(); watch(b);
  await register(b, 'Ben Receiver', 'ben@example.test');
  const anaRef = one("SELECT ref_code FROM users WHERE email = 'ana@example.test'").ref_code;
  await b.goto(BASE + '/account/plans');
  await b.click('summary:has-text("Were you referred")');
  await b.fill('[name=ref]', one("SELECT ref_code FROM users WHERE email = 'ben@example.test'").ref_code);
  await Promise.all([b.waitForNavigation(), b.click('form[action$="referral-code"] button')]);
  ok((await b.content()).includes('not valid') && !one("SELECT referred_by FROM users WHERE email = 'ben@example.test'").referred_by, 'own referral code is refused');
  await b.click('summary:has-text("Were you referred")');
  await b.fill('[name=ref]', anaRef);
  await Promise.all([b.waitForNavigation(), b.click('form[action$="referral-code"] button')]);
  ok(one("SELECT referred_by FROM users WHERE email = 'ben@example.test'").referred_by == g1.user_id, 'friend’s referral code is saved before the first purchase');
  await b.goto(BASE + '/account/referrals');
  await b.fill('[name=code]', 'ZZZZ-ZZZZ-ZZZZ');
  await Promise.all([b.waitForNavigation(), b.click('#redeem button')]);
  ok((await b.content()).includes('not valid'), 'unknown code is refused');
  await b.fill('[name=code]', shown.toLowerCase());
  await Promise.all([b.waitForURL(/\/order\//), b.click('#redeem button')]);
  const ro = rows("SELECT * FROM orders WHERE gateway = 'gift' ORDER BY id DESC LIMIT 1")[0];
  ok(ro && ro.user_id == one("SELECT id FROM users WHERE email = 'ben@example.test'").id && ro.status === 'paid' && Number(ro.amount) === 0, 'redeeming creates a paid zero-amount order for the receiver');
  ok(rows(`SELECT id FROM jobs WHERE order_id = ${ro.id}`).length === 1, 'the redeemed gift goes through the normal activation queue');
  ok(one(`SELECT status FROM gift_codes WHERE id = ${codes1[0].id}`).status === 'redeemed', 'code marked as redeemed');
  ok(one("SELECT reward_days FROM users WHERE email = 'ana@example.test'").reward_days == 0, 'a free gift redemption does not earn the referrer reward days');
  await b.goto(BASE + '/account/referrals');
  await b.fill('[name=code]', shown);
  await Promise.all([b.waitForNavigation(), b.click('#redeem button')]);
  ok((await b.content()).includes('already been used'), 'the same code cannot be used twice');
  ok(rows("SELECT id FROM notifications WHERE title = 'Your gift was redeemed'").length === 1, 'buyer is notified when the gift is used');

  console.log('Concurrent redemption (8 processes)');
  const g2 = await pay(a, BASE + '/checkout/' + plan.slug + '?gift=1', 'gift');
  markPaid(g2.number);
  const code2 = one(`SELECT code FROM gift_codes WHERE order_id = ${g2.id}`).code;
  const users = [];
  for (let i = 0; i < 8; i++) {
    php(`App\\DB::insert('users', ['name' => 'Racer ${i}', 'email' => 'racer${i}@example.test', 'password_hash' => 'x', 'ref_code' => 'RACE${i}X${Date.now() % 1000}', 'created_at' => now()]);`);
    users.push(one(`SELECT id FROM users WHERE email = 'racer${i}@example.test'`).id);
  }
  const results = await Promise.all(users.map((id) => new Promise((res) => exec(`php ${ROOT}/tests/cli.php ${JSON.stringify(`echo is_array(App\\Gifts::redeem('${code2}', App\\DB::one('SELECT * FROM users WHERE id = ${id}'), 'new')) ? 'WIN' : 'LOSE';`)}`, (e, out) => res((out || '').trim())))));
  ok(results.filter((r) => r === 'WIN').length === 1 && results.filter((r) => r === 'LOSE').length === 7, '8 simultaneous redemptions → exactly one wins');
  ok(rows(`SELECT id FROM orders WHERE gateway = 'gift' AND user_id IN (${users.join(',')})`).length === 1, 'only one order was created for the race');

  console.log('Refund rules');
  const g3 = await pay(a, BASE + '/checkout/' + plan.slug + '?gift=1', 'gift');
  markPaid(g3.number);
  const adm = await (await browser.newContext({ viewport: { width: 1440, height: 950 } })).newPage(); watch(adm);
  await login(adm, 'admin@example.test', 'AdminPass12345');
  await adm.goto(BASE + '/admin/orders/' + g3.number);
  await adm.fill('[name=reason]', 'Customer asked');
  adm.once('dialog', (d) => d.accept());
  await Promise.all([adm.waitForNavigation(), adm.click('button[value=refunded]')]);
  ok(one(`SELECT status FROM gift_codes WHERE order_id = ${g3.id}`).status === 'void', 'refunding an unused gift cancels its code');
  await adm.goto(BASE + '/admin/gifts');
  ok(await adm.locator('table tbody tr').count() === 3 && !(await adm.content()).includes(code2), 'admin gift list shows all codes without the full code');

  console.log('Support tickets');
  await b.goto(BASE + '/account/support?new=1');
  await b.selectOption('[name=category]', 'Setup help');
  await b.fill('[name=subject]', 'TV setup <script>alert(1)</script>');
  await b.fill('[name=message]', 'My TV shows an error when loading channels.');
  await Promise.all([b.waitForURL(/\/account\/support\/\d+$/), b.click('#new-ticket button')]);
  const tk = rows('SELECT * FROM messages ORDER BY id DESC LIMIT 1')[0];
  ok(tk.status === 'open' && tk.category === 'Setup help' && tk.user_id == ro.user_id, 'ticket created with a category');
  ok(!(await b.content()).includes('<script>alert(1)</script>'), 'ticket subject is escaped');
  const ac2 = await (await browser.newContext()).request;
  await a.goto(BASE + '/account/support/' + tk.id);
  ok((await a.content()).includes('Ticket not found'), 'another customer cannot open the ticket');
  await adm.goto(BASE + '/admin/messages');
  ok((await adm.textContent('table')).includes('TV setup'), 'ticket appears in admin Support tickets');
  await adm.goto(BASE + '/admin/messages/' + tk.id);
  await adm.fill('[name=message]', 'Internal: check the line in the panel');
  await Promise.all([adm.waitForNavigation(), adm.click('button[value=note]')]);
  await adm.fill('[name=message]', 'Please restart the app and try again.');
  await Promise.all([adm.waitForNavigation(), adm.click('button[value=reply]')]);
  ok(one(`SELECT status FROM messages WHERE id = ${tk.id}`).status === 'answered', 'staff reply marks the ticket answered');
  await b.goto(BASE + '/account');
  ok((await b.textContent('.p-two')).includes('New reply'), 'dashboard shows the ticket with “New reply”');
  await b.goto(BASE + '/account/support/' + tk.id);
  const thread = await b.textContent('.thread');
  ok(thread.includes('Please restart the app') && !thread.includes('Internal: check'), 'customer sees the reply but not the internal note');
  await b.fill('[name=message]', 'Thanks, it works now.');
  await Promise.all([b.waitForNavigation(), b.click('form[action$="/reply"] button')]);
  ok(one(`SELECT status FROM messages WHERE id = ${tk.id}`).status === 'open', 'customer reply reopens the ticket for staff');
  await Promise.all([b.waitForNavigation(), b.click('form[action$="/close"] button')]);
  ok(one(`SELECT status FROM messages WHERE id = ${tk.id}`).status === 'closed', 'customer can close the ticket');

  console.log('Admin → Customer portal');
  await adm.goto(BASE + '/admin/portal?tab=apps');
  await adm.fill('[name="p[release][version]"]', '2.1.0');
  await adm.fill('[name="p[release][qr_url]"]', 'https://example.com/get-app');
  await adm.fill('[name="p[devices][0][code]"]', '1234567');
  await adm.fill('[name="p[devices][0][url]"]', 'javascript:alert(1)');
  await adm.click('[data-rp] >> nth=0 >> [data-rp-add]');
  await adm.locator('[data-rp] >> nth=0 >> [data-rp-row]').last().locator('input').first().fill('Smart TV box');
  await Promise.all([adm.waitForNavigation(), adm.click('.sticky-save button')]);
  const cfg = JSON.parse(one("SELECT v FROM settings WHERE k = 'portal_json'").v);
  ok(cfg.release.version === '2.1.0' && cfg.devices[0].code === '1234567' && cfg.devices[0].url === '' && cfg.devices.length === 7, 'editor saves version, code and a new device; javascript: link dropped');
  await adm.goto(BASE + '/admin/portal?tab=dashboard');
  await adm.fill('[name="p[notice][title]"]', 'Maintenance tonight');
  await adm.fill('[name="p[web_player_url]"]', 'https://player.example.com/');
  await Promise.all([adm.waitForNavigation(), adm.click('.sticky-save button')]);
  await a.goto(BASE + '/account/devices');
  ok((await a.textContent('.rel-badge')).includes('v2.1.0') && await a.locator('.qr-box svg').count() === 1, 'Apps page shows the release badge and a generated QR code');
  ok(await a.inputValue('.copy-big input') === '1234567' && await a.locator('.dev-tab-list button').count() === 7, 'downloader code with copy button, and the new device tab');
  await a.click('.dev-tab-list button >> nth=1');
  ok(await a.locator('.dev-panel[data-panel="1"]').isVisible() && await a.locator('.dev-panel[data-panel="0"]').isHidden(), 'device tabs switch panels');
  await a.goto(BASE + '/account');
  ok(await a.locator('[data-notice]').isVisible() && (await a.textContent('[data-notice]')).includes('Maintenance tonight'), 'a changed notice shows again even after an earlier dismiss');
  ok(await a.locator('a.p-action[href="https://player.example.com/"]').count() === 0 && (await a.textContent('.p-actions')).includes('LOCKED'), 'Start Watching stays locked without an active account');
  await b.goto(BASE + '/account');
  const bSub = one(`SELECT status FROM subscriptions WHERE user_id = ${ro.user_id}`).status;
  ok(bSub !== 'active' || await b.locator('a.p-action[href="https://player.example.com/"]').count() === 1, 'Start Watching opens the player for an active account');

  console.log('Transactions');
  await a.goto(BASE + '/account/orders?status=paid');
  ok(await a.locator('tbody tr').count() === 2 && await a.locator('.p-filter a[aria-current]').textContent().then((t) => t.includes('Paid')), 'status filter works');
  await a.click('.p-toggle');
  ok(a.url().includes('hide_expired=1') && a.url().includes('status=paid'), 'hide-expired toggle keeps the filter');

  console.log('Phone layout');
  const mc = await browser.newContext({ ...devices['iPhone 13'] });
  const m = await mc.newPage(); watch(m);
  await login(m, 'ana@example.test', 'Customer123!');
  let overflow = [];
  for (const u of ['', '/subscriptions', '/devices', '/plans', '/orders', '/referrals', '/support']) {
    await m.goto(BASE + '/account' + u, { waitUntil: 'networkidle' });
    if (await m.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1)) overflow.push(u || '/');
  }
  ok(overflow.length === 0, 'no sideways scrolling on any portal page on a phone' + (overflow.length ? ' (' + overflow.join(', ') + ')' : ''));
  await m.goto(BASE + '/account');
  await m.click('[data-side-collapse]');
  await m.waitForTimeout(300);
  ok(await m.evaluate(() => document.body.classList.contains('side-open')) && await m.locator('.sidebar .side-link').first().isVisible(), 'menu button opens the sidebar drawer on a phone');
  if (SHOTS) { await m.click('[data-sidebar-close]', { position: { x: 350, y: 300 } }); await m.screenshot({ path: SHOTS + '/portal-phone.png', fullPage: true }); }

  ok(errors.length === 0, 'no JavaScript errors' + (errors.length ? ': ' + errors.join(' | ') : ''));
  ok(noErrors(), 'no PHP warnings or errors in the logs');
  await browser.close();
  console.log(`\n${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
