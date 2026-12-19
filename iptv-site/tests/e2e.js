/**
 * End-to-end test against a local install + tests/mock-server.php (fake gateways/MegaOTT).
 * Usage: node tests/e2e.js http://127.0.0.1:8090 http://127.0.0.1:8091 <screenshot dir>
 */
const { chromium, devices } = require('playwright');
const crypto = require('crypto');
const { execSync } = require('child_process');
const [BASE, MOCK, SHOTS] = process.argv.slice(2);
const ROOT = __dirname + '/..';
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) { pass++; console.log('  ✓ ' + m); } else { fail++; console.log('  ✗ ' + m); } };
const php = (code) => execSync(`php ${ROOT}/tests/cli.php ${JSON.stringify(code)}`, { encoding: 'utf8' }).trim();
const sql = (q) => php(`echo json_encode(App\\DB::all(${JSON.stringify(q)}));`);
const rows = (q) => JSON.parse(sql(q));
const cron = () => { php(`App\\DB::q("UPDATE jobs SET next_at = ? WHERE state = 'pending'", [now()]);`); return execSync(`php ${ROOT}/cron.php`, { encoding: 'utf8' }).trim(); };
const mock = async (path, body) => (await fetch(MOCK + path, body ? { method: 'POST', body: JSON.stringify(body) } : {})).json();
const sortDeep = (o) => Array.isArray(o) ? o.map(sortDeep) : (o && typeof o === 'object') ? Object.keys(o).sort().reduce((a, k) => (a[k] = sortDeep(o[k]), a), {}) : o;
async function nowpIpn(data, secret = 'ipn_test_secret') {
  const body = JSON.stringify(data);
  const sig = crypto.createHmac('sha512', secret).update(JSON.stringify(sortDeep(data))).digest('hex');
  const r = await fetch(BASE + '/webhook/nowpayments', { method: 'POST', headers: { 'Content-Type': 'application/json', 'x-nowpayments-sig': sig }, body });
  return r.status;
}
async function btcpayHook(evt, secret = 'bt_wh_secret') {
  const body = JSON.stringify(evt);
  const sig = 'sha256=' + crypto.createHmac('sha256', secret).update(body).digest('hex');
  return (await fetch(BASE + '/webhook/btcpay', { method: 'POST', headers: { 'Content-Type': 'application/json', 'BTCPay-Sig': sig }, body })).status;
}
async function register(page, name, email, ref) {
  await page.goto(BASE + '/register' + (ref ? '?ref=' + ref : ''));
  await page.fill('[name=name]', name); await page.fill('[name=email]', email); await page.fill('[name=password]', 'Customer123!');
  if (ref) await page.fill('[name=ref]', ref);
  await page.check('[name=terms]');
  await Promise.all([page.waitForURL(/\/account/), page.click('form button')]);
}
async function checkout(page, slug, gateway, target, nickname) {
  await page.goto(BASE + '/checkout/' + slug + (target && target !== 'new' ? '?renew=' + target : ''));
  if (target) await page.check(`input[name=target][value="${target}"]`);
  if (nickname) await page.fill('[name=nickname]', nickname);
  await page.check(`input[name=gateway][value=${gateway}]`);
  const [resp] = await Promise.all([page.waitForResponse((r) => r.url().includes('/checkout/') && r.request().method() === 'POST'), page.click('form[data-checkout] button.btn-primary')]);
  page.lastLocation = resp.headers()['location'] || '';
  await page.waitForTimeout(300);
  if (page.lastLocation.startsWith('/')) page.lastLocation = BASE + page.lastLocation;
  if (!page.lastLocation.startsWith(BASE)) await page.goto('about:blank');
  else await page.waitForLoadState();
  return rows("SELECT * FROM orders ORDER BY id DESC LIMIT 1")[0];
}
const noErrors = () => execSync(`cat ${ROOT}/storage/logs/php-error.log ${ROOT}/storage/logs/app-*.log 2>/dev/null | grep -c -E "Uncaught|PHP (Warning|Notice|Deprecated|Fatal)" || true`, { encoding: 'utf8' }).trim() === '0';

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext();
  // External gateway pages are stubbed (never reached in tests).
  await ctx.route(/nowpayments\.io|btcpay\.example/, (r) => r.fulfill({ status: 200, contentType: 'text/html', body: '<h1>Gateway stub</h1>' }));
  const page = await ctx.newPage();
  const errors = []; page.on('pageerror', (e) => { if (page.url().startsWith(BASE)) errors.push(e.message + ' @ ' + page.url()); });

  console.log('Registration & referral');
  await register(page, 'Rita Referrer', 'rita@example.test');
  const rita = rows("SELECT id, ref_code FROM users WHERE email='rita@example.test'")[0];
  ok(page.url().endsWith('/account'), 'register lands on the dashboard');
  await page.click('[data-pop]:has(.avatar)'); await Promise.all([page.waitForURL(BASE + '/'), page.click('text=Sign out')]);
  await register(page, 'Sam Customer', 'sam@example.test', rita.ref_code);
  const sam = rows("SELECT id, referred_by FROM users WHERE email='sam@example.test'")[0];
  ok(String(sam.referred_by) === String(rita.id), 'referral code links the new customer');
  await page.screenshot({ path: SHOTS + '/account-empty.png', fullPage: true });

  console.log('NOWPayments → automatic MegaOTT activation');
  let o1 = await checkout(page, 'standard', 'nowpayments', 'new', 'Living room');
  ok(o1.gateway === 'nowpayments' && o1.status === 'pending' && /^\d+$/.test(o1.gateway_ref), 'order created with NOWPayments invoice ' + o1.gateway_ref);
  ok(page.lastLocation.includes('nowpayments.io/payment/?iid=' + o1.gateway_ref), 'customer redirected to the invoice page');
  await page.goto(BASE + '/order/' + o1.number);
  ok(await page.locator('text=Waiting for your payment').count() === 1, 'order page shows waiting state');
  // The thank-you/success URL alone must not activate anything.
  ok(rows(`SELECT status FROM orders WHERE id=${o1.id}`)[0].status === 'pending', 'visiting the success URL does not mark paid');
  const payId = '5551000001';
  const pay = { payment_id: Number(payId), invoice_id: Number(o1.gateway_ref), payment_status: 'finished', order_id: o1.number, price_amount: 39, price_currency: 'usd', pay_currency: 'usdttrc20', actually_paid: 39.1 };
  await mock('/_ctl', { np_pay: { [payId]: pay } });
  ok(await nowpIpn({ ...pay, payment_status: 'finished' }, 'wrong_secret') === 401, 'IPN with a bad signature is rejected');
  ok(rows(`SELECT status FROM orders WHERE id=${o1.id}`)[0].status === 'pending', '…and the order stays unpaid');
  ok(await nowpIpn(pay) === 200, 'signed IPN accepted');
  ok(await nowpIpn(pay) === 200, 'duplicate IPN accepted (idempotent)');
  o1 = rows(`SELECT * FROM orders WHERE id=${o1.id}`)[0];
  const jobs1 = rows(`SELECT * FROM jobs WHERE order_id=${o1.id}`);
  let sub1 = rows(`SELECT * FROM subscriptions WHERE id=${o1.subscription_id}`)[0];
  ok(o1.status === 'paid', 'order marked paid');
  ok(jobs1.length === 1 && jobs1[0].state === 'succeeded', 'exactly one provisioning job, succeeded');
  ok(sub1.status === 'active' && sub1.provider === 'megaott' && /^\d+$/.test(sub1.provider_id) && sub1.expires_at, 'subscription active with MegaOTT id ' + sub1.provider_id + ', expires ' + sub1.expires_at);
  ok(!/pw[0-9a-f]{8}/.test(sub1.credentials || '') && (sub1.credentials || '').startsWith('enc1:'), 'stored credentials are encrypted');
  let st = await mock('/_state');
  ok(Object.keys(st.subs).length === 1, 'one line created in the panel');
  ok(String(rows(`SELECT reward_days FROM users WHERE id=${rita.id}`)[0].reward_days) === '30', 'referrer credited 30 days');

  await page.goto(BASE + '/order/' + o1.number);
  ok(await page.locator('text=Your account is active').count() === 1, 'order page shows activation');
  await page.goto(BASE + '/account/subscriptions');
  ok(await page.locator('code[data-field=password]').first().innerText() === '••••••••••', 'password masked by default');
  await page.click('[data-reveal]');
  await page.waitForFunction(() => document.querySelector('code[data-field=password]').textContent !== '••••••••••');
  const pw = await page.locator('code[data-field=password]').first().innerText();
  ok(pw === st.subs[sub1.provider_id].password, 'reveal shows the panel password');
  ok((await page.locator('code[data-field=m3u]').first().innerText()).includes('get.php?username='), 'M3U link built');
  await page.click('[data-reveal]');
  await page.screenshot({ path: SHOTS + '/account-subscriptions.png', fullPage: true });

  console.log('Renewal via BTCPay (same account)');
  const before = sub1.expires_at;
  let o2 = await checkout(page, 'standard', 'btcpay', String(sub1.id));
  ok(o2.purpose === 'renew' && String(o2.subscription_id) === String(sub1.id), 'renewal order targets the selected account');
  ok(page.lastLocation.includes('btcpay.example/i/' + o2.gateway_ref), 'redirected to the BTCPay checkout');
  await mock('/_ctl', { bt: { ...st.bt, [o2.gateway_ref]: { ...(await mock('/_state')).bt[o2.gateway_ref], status: 'Settled' } } });
  const evt = { deliveryId: 'D1', webhookId: 'W1', type: 'InvoiceSettled', storeId: 'Store1', invoiceId: o2.gateway_ref, metadata: { orderId: o2.number } };
  ok(await btcpayHook(evt, 'bad') === 401, 'BTCPay webhook with a bad signature rejected');
  ok(await btcpayHook(evt) === 200 && await btcpayHook({ ...evt, deliveryId: 'D2' }) === 200, 'BTCPay webhook + redelivery accepted');
  sub1 = rows(`SELECT * FROM subscriptions WHERE id=${sub1.id}`)[0];
  st = await mock('/_state');
  ok(sub1.expires_at > before, `expiry extended ${before} → ${sub1.expires_at}`);
  ok((st.extends || 0) === 1, 'extend called exactly once');
  ok(rows("SELECT COUNT(*) n FROM subscriptions WHERE user_id=" + sam.id)[0].n == 1, 'no extra account created by the renewal');
  ok(String(rows(`SELECT reward_days FROM users WHERE id=${rita.id}`)[0].reward_days) === '30', 'referral credited only once');

  console.log('Ambiguous MegaOTT responses');
  await mock('/_ctl', { megaott: 'ambiguous_create' });
  let o3 = await checkout(page, 'starter', 'nowpayments', 'new', 'Bedroom');
  const pay3 = { payment_id: 5551000003, invoice_id: Number(o3.gateway_ref), payment_status: 'finished', order_id: o3.number, price_amount: 15, price_currency: 'usd' };
  await mock('/_ctl', { np_pay: { ...(await mock('/_state')).np_pay, '5551000003': pay3 } });
  await nowpIpn(pay3);
  let j3 = rows(`SELECT * FROM jobs WHERE order_id=${o3.id}`)[0];
  ok(j3.state === 'pending' && j3.step === 'reconcile_create', 'create timeout → job waits to reconcile (no blind resend)');
  console.log('    cron: ' + cron());
  j3 = rows(`SELECT * FROM jobs WHERE order_id=${o3.id}`)[0];
  st = await mock('/_state');
  ok(j3.state === 'succeeded', 'reconciled by username and completed');
  ok(Object.keys(st.subs).length === 2, 'still only one line for that order (2 total)');

  await mock('/_ctl', { megaott: 'ambiguous_extend' });
  const ext0 = st.extends;
  const sub3 = rows(`SELECT * FROM subscriptions WHERE id=${rows(`SELECT subscription_id s FROM orders WHERE id=${o3.id}`)[0].s}`)[0];
  let o4 = await checkout(page, 'starter', 'nowpayments', String(sub3.id));
  const pay4 = { payment_id: 5551000004, invoice_id: Number(o4.gateway_ref), payment_status: 'finished', order_id: o4.number, price_amount: 15, price_currency: 'usd' };
  await mock('/_ctl', { np_pay: { ...(await mock('/_state')).np_pay, '5551000004': pay4 } });
  await nowpIpn(pay4);
  const j4 = rows(`SELECT * FROM jobs WHERE order_id=${o4.id}`)[0];
  st = await mock('/_state');
  ok(j4.state === 'succeeded' && st.extends === ext0 + 1, 'extend timeout → expiry comparison confirms it, no second extend');

  console.log('Manual wallet transfer');
  let o5 = await checkout(page, 'premium', 'manual', 'new');
  ok(page.lastLocation.endsWith('/order/' + o5.number) && await page.locator('text=TTestWalletAddressForDemoOnly0001').count() + await page.locator('input[value="TTestWalletAddressForDemoOnly0001"]').count() > 0, 'wallet addresses shown');
  await page.fill('[name=txid]', 'abc123def456abc123def456'); await Promise.all([page.waitForNavigation(), page.click('text=I have paid')]);
  ok(rows(`SELECT status FROM orders WHERE id=${o5.id}`)[0].status === 'awaiting_review', 'TXID submitted → awaiting review (not active)');
  await page.screenshot({ path: SHOTS + '/order-verifying.png', fullPage: true });

  console.log('Access isolation');
  const ctxB = await browser.newContext(); const pb = await ctxB.newPage();
  await register(pb, 'Other Person', 'other@example.test');
  let r = await pb.goto(BASE + '/order/' + o1.number); ok(r.status() === 404, "another customer's order returns 404");
  r = await pb.goto(BASE + '/order/' + o1.number + '/status'); ok(r.status() === 404, "another customer's order status returns 404");
  await pb.goto(BASE + '/account');
  const tok = await pb.locator('input[name=_csrf]').first().inputValue();
  r = await pb.request.post(BASE + '/account/subscriptions/' + sub1.id + '/reveal', { headers: { 'X-CSRF-Token': tok } });
  ok(r.status() === 404 && !(await r.text()).includes('pw'), "another customer's credentials are not revealed");
  r = await pb.request.post(BASE + '/account/subscriptions/' + sub1.id + '/reveal', { headers: { 'X-CSRF-Token': 'bad' } });
  ok(r.status() === 419, 'reveal without a valid CSRF token refused (' + r.status() + ')');
  r = await pb.goto(BASE + '/admin'); ok(!pb.url().includes('/admin') || r.status() === 403 || (await pb.content()).includes('not allowed'), 'customer cannot open admin');
  r = await pb.goto(BASE + '/checkout/standard?renew=' + sub1.id);
  ok(await pb.locator(`input[name=target][value="${sub1.id}"]`).count() === 0, "cannot pick someone else's account to renew");
  await ctxB.close();

  console.log('Admin');
  const ctxA = await browser.newContext({ viewport: { width: 1440, height: 900 } }); const pa = await ctxA.newPage();
  await pa.goto(BASE + '/login'); await pa.fill('[name=email]', 'admin@example.test'); await pa.fill('[name=password]', 'AdminPass12345');
  await Promise.all([pa.waitForURL(/\/admin/), pa.click('form button')]);
  ok(pa.url().endsWith('/admin'), 'admin login lands on /admin');
  for (const u of ['/admin', '/admin/orders', '/admin/orders/' + o5.number, '/admin/customers', '/admin/customers/' + sam.id, '/admin/subscriptions', '/admin/jobs', '/admin/jobs/' + j3.id, '/admin/plans', '/admin/posts', '/admin/posts/new', '/admin/messages', ...['general', 'home', 'seo', 'legal', 'payments', 'provisioning', 'email'].map((t) => '/admin/settings?tab=' + t)]) {
    const rr = await pa.goto(BASE + u); ok(rr.status() === 200 && !(await pa.content()).includes('Fatal error') && !(await pa.content()).includes('Stack trace'), 'admin ' + u + ' (' + rr.status() + ')');
  }
  await pa.goto(BASE + '/admin/settings?tab=payments');
  ok(!(await pa.content()).includes('np_test_key') && !(await pa.content()).includes('ipn_test_secret'), 'secrets are never printed in settings');
  await pa.goto(BASE + '/admin/orders/' + o5.number);
  await pa.fill('[name=reason]', 'TXID checked on explorer');
  pa.once('dialog', (d) => d.accept());
  await Promise.all([pa.waitForNavigation(), pa.click('button[value=mark_paid]')]);
  const j5 = rows(`SELECT * FROM jobs WHERE order_id=${o5.id}`)[0];
  ok(rows(`SELECT status FROM orders WHERE id=${o5.id}`)[0].status === 'paid' && j5.state === 'succeeded', 'admin confirmation → paid and activated');
  ok(rows("SELECT COUNT(*) n FROM audit WHERE action='order_mark_paid'")[0].n == 1, 'confirmation recorded in the audit log');
  await pa.goto(BASE + '/admin/provider'.replace('/provider', '/settings?tab=provisioning'));
  // Regression: a valid https API base URL is accepted; a bad one is refused without losing the other fields.
  const saveProv = async (base, country) => { await pa.goto(BASE + '/admin/settings?tab=provisioning'); await pa.fill('[name=megaott_base]', base); await pa.fill('[name=megaott_country]', country); await Promise.all([pa.waitForNavigation(), pa.locator('form:has([name=megaott_base]) button.btn-primary').first().click()]); return pa.content(); };
  const setting = (k) => (rows(`SELECT v AS value FROM settings WHERE k='${k}'`)[0] || {}).value;
  let sv = await saveProv('https://megaott.net/api/v1/', 'US');
  ok(sv.includes('Settings saved') && setting('megaott_base') === 'https://megaott.net/api/v1', 'MegaOTT URL https://megaott.net/api/v1 is accepted');
  sv = await saveProv('http://megaott.net/api/v1?x=1', 'CA');
  ok(sv.includes('was not saved') && setting('megaott_base') === 'https://megaott.net/api/v1' && setting('megaott_country') === 'CA', 'bad URL refused, other fields still saved');
  await pa.goto(BASE + '/admin/settings?tab=provisioning');
  await Promise.all([pa.waitForNavigation(), pa.click('button[value=test]')]);
  ok((await pa.content()).includes('Credit balance: 250'), 'Test connection shows the reseller credit');
  await pa.goto(BASE + '/admin'); await pa.screenshot({ path: SHOTS + '/admin-dashboard.png', fullPage: true });
  await pa.goto(BASE + '/admin/orders'); await pa.screenshot({ path: SHOTS + '/admin-orders.png' });
  await pa.goto(BASE + '/admin/settings?tab=payments'); await pa.screenshot({ path: SHOTS + '/admin-payments.png', fullPage: true });
  // Blog post with SEO fields
  await pa.goto(BASE + '/admin/posts/new');
  await pa.fill('[name=title]', 'Best settings for smooth streaming'); await pa.fill('[name=body]', '## Use a wired connection\n\nEthernet is more stable than Wi-Fi.\n\n- Restart your router\n- Close other apps\n\n<script>alert(1)</script>');
  await pa.fill('[name=meta_description]', 'Five quick tips for smooth streaming on any device.'); await pa.check('[name=published]');
  await Promise.all([pa.waitForNavigation(), pa.click('form button.btn-primary')]);
  await ctxA.close();

  console.log('Public pages & SEO');
  const pub = await browser.newContext(); const pp = await pub.newPage();
  await pp.goto(BASE + '/blog/best-settings-for-smooth-streaming');
  ok(await pp.locator('h2:has-text("Use a wired connection")').count() === 1 && (await pp.content()).includes('&lt;script&gt;'), 'blog markdown rendered, HTML escaped');
  ok((await pp.getAttribute('meta[name=description]', 'content')) === 'Five quick tips for smooth streaming on any device.', 'post meta description');
  ok((await pp.content()).includes('"@type":"BlogPosting"'), 'BlogPosting schema');
  const sm = await (await fetch(BASE + '/sitemap.xml')).text();
  ok(sm.includes('/blog/best-settings-for-smooth-streaming') && sm.includes('/pricing'), 'sitemap lists pages and posts');
  for (const u of ['/', '/pricing', '/features', '/devices', '/faq', '/about', '/contact', '/blog', '/terms', '/privacy', '/refund-policy']) {
    await pp.goto(BASE + u);
    const t = await pp.title(), d = await pp.getAttribute('meta[name=description]', 'content'), c = await pp.getAttribute('link[rel=canonical]', 'href'), h1 = await pp.locator('h1').count();
    ok(t && d && d.length > 40 && c && h1 === 1, `SEO ${u}: title, description, canonical, single H1`);
  }
  ok((await (await fetch(BASE + '/account')).url).includes('/login'), 'account requires login');
  await pp.goto(BASE + '/'); await pp.screenshot({ path: SHOTS + '/home.png', fullPage: true });
  await pp.goto(BASE + '/pricing'); await pp.screenshot({ path: SHOTS + '/pricing.png', fullPage: true });
  // Contact form
  await pp.goto(BASE + '/contact'); await pp.fill('[name=name]', 'Visitor'); await pp.fill('[name=email]', 'v@example.test'); await pp.fill('[name=message]', 'Do you support Apple TV devices?');
  await Promise.all([pp.waitForNavigation(), pp.click('form button')]);
  ok(await pp.locator('.flash-success').count() === 1, 'contact form sends');
  await pub.close();

  console.log('Mobile');
  const mob = await browser.newContext({ ...devices['iPhone 13'] }); const pm = await mob.newPage();
  for (const u of ['/', '/pricing', '/login']) { await pm.goto(BASE + u); ok(await pm.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'no sideways scroll on ' + u); }
  await pm.goto(BASE + '/'); await pm.screenshot({ path: SHOTS + '/mobile-home.png' });
  await pm.goto(BASE + '/login'); await pm.fill('[name=email]', 'sam@example.test'); await pm.fill('[name=password]', 'Customer123!');
  await Promise.all([pm.waitForURL(/\/account/), pm.click('form button')]);
  for (const u of ['/account', '/account/subscriptions', '/account/orders', '/account/plans', '/checkout/standard']) { await pm.goto(BASE + u); ok(await pm.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'no sideways scroll on ' + u); }
  await pm.goto(BASE + '/account'); await pm.screenshot({ path: SHOTS + '/mobile-dashboard.png' });
  await pm.click('[data-side-collapse]'); await pm.waitForTimeout(300); await pm.screenshot({ path: SHOTS + '/mobile-menu.png' });
  await mob.close();

  await page.goto(BASE + '/account'); await page.setViewportSize({ width: 1440, height: 900 }); await page.screenshot({ path: SHOTS + '/account-dashboard.png', fullPage: true });
  await page.goto(BASE + '/checkout/premium'); await page.screenshot({ path: SHOTS + '/checkout.png', fullPage: true });
  ok(errors.length === 0, 'no JavaScript errors' + (errors.length ? ': ' + errors.join('; ') : ''));
  ok(noErrors(), 'no PHP warnings, notices or uncaught errors logged');
  await browser.close();
  console.log(`\n${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
