// Test: one-click BTCPay connect (authorize redirect → callback → store → webhook), store picker, disconnect, expired link.
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const [BASE, MOCK, SHOTS] = process.argv.slice(2);
const ROOT = __dirname + '/..';
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) { pass++; console.log('  ✓ ' + m); } else { fail++; console.log('  ✗ ' + m); } };
const php = (code) => execSync(`php ${ROOT}/tests/cli.php ${JSON.stringify(code)}`, { encoding: 'utf8' }).trim();
const get = (k) => php(`echo App\\Settings::get(${JSON.stringify(k)});`);
const mock = async (path, body) => (await fetch(MOCK + path, body ? { method: 'POST', body: JSON.stringify(body) } : {})).json();
(async () => {
  php(`App\\Settings::set(["btcpay_api_key"=>"","btcpay_webhook_secret"=>"","btcpay_store"=>"","btcpay_url"=>"","pay_btcpay"=>"0"]);`);
  await mock('/_ctl', { stores: [{ id: 'Store1', name: 'Main store' }], webhook: null, revoked: false });
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } }); const p = await ctx.newPage();
  await p.goto(BASE + '/login'); await p.fill('[name=email]', 'admin@example.test'); await p.fill('[name=password]', 'AdminPass12345');
  await Promise.all([p.waitForURL(/\/admin/), p.click('form button')]);
  await p.goto(BASE + '/admin/settings?tab=payments');
  ok(await p.locator('button:has-text("Connect BTCPay")').count() === 1, 'Connect BTCPay button shown');
  await p.screenshot({ path: SHOTS + '/btcpay-connect.png' });
  await p.fill('.connect-row input[name=btcpay_url]', 'http://127.0.0.1:8091');
  await Promise.all([p.waitForURL(/api-keys\/authorize/), p.click('button:has-text("Connect BTCPay")')]);
  const q = new URL(p.url()).searchParams;
  ok(q.getAll('permissions').join(',') === 'btcpay.store.canviewstoresettings,btcpay.store.cancreateinvoice,btcpay.store.canviewinvoices,btcpay.store.webhooks.canmodifywebhooks', 'asks only the 4 needed permissions');
  ok(q.get('applicationName') === 'Apollo Group TV' && q.get('redirect').startsWith(BASE + '/btcpay-connect/'), 'app name and callback URL sent');
  const callback = q.get('redirect');
  await Promise.all([p.waitForURL(/tab=payments/), p.click('#authorize')]);
  console.log('    flash: ' + (await p.locator('.flash').allInnerTexts()).join(' | '));
  ok(await p.locator('.flash-success:has-text("BTCPay Server is connected")').count() === 1, 'success message after Authorize');
  ok(get('btcpay_api_key') === 'bt_test_key' && get('btcpay_store') === 'Store1' && get('btcpay_webhook_secret') === 'bt_wh_secret' && get('pay_btcpay') === '1', 'key, store, webhook secret saved and BTCPay enabled');
  ok(php(`echo App\\DB::val("SELECT v FROM settings WHERE k='btcpay_api_key'");`).startsWith('enc1:'), 'API key stored encrypted');
  const st = await mock('/_state');
  ok(st.webhook && st.webhook.url === BASE + '/webhook/btcpay' && st.webhook.authorizedEvents.specificEvents.includes('InvoiceSettled') && st.webhook.store === 'Store1', 'webhook created with the right URL and events');
  ok(await p.locator(".connect-card:has(h2:has-text(\"BTCPay\")) .pill:has-text(\"Connected\")").count() >= 1 && !(await p.content()).includes('bt_test_key') && !(await p.content()).includes('bt_wh_secret'), 'shows Connected without printing secrets');
  await p.screenshot({ path: SHOTS + '/btcpay-connected.png' });
  // Replay of the same callback link (single use)
  let r = await ctx.request.post(callback, { form: { apiKey: 'attackerKey' } });
  ok(r.status() === 403 && get('btcpay_api_key') === 'bt_test_key', 'callback link works only once');
  r = await ctx.request.post(BASE + '/btcpay-connect/' + 'a'.repeat(48), { form: { apiKey: 'attackerKey' } });
  ok(r.status() === 403, 'forged callback refused');
  // Several stores → picker
  await mock('/_ctl', { stores: [{ id: 'StoreA', name: 'Shop A' }, { id: 'StoreB', name: 'Shop B' }] });
  await Promise.all([p.waitForURL(/api-keys\/authorize/), p.locator('.connect-card:not(.np) button:has-text("Reconnect")').click()]);
  await Promise.all([p.waitForURL(/tab=payments/), p.click('#authorize')]);
  ok(await p.locator('select[name=store] option').count() === 2, 'store picker shown when there are several stores');
  await p.selectOption('select[name=store]', 'StoreB');
  await Promise.all([p.waitForURL(/tab=payments/), p.click('button:has-text("Use this store")')]);
  ok(get('btcpay_store') === 'StoreB' && (await mock('/_state')).webhook.store === 'StoreB' && get('btcpay_pending_key') === '', 'chosen store saved, webhook on that store, temporary key cleared');
  // Disconnect
  p.once('dialog', (d) => d.accept());
  await Promise.all([p.waitForURL(/tab=payments/), p.locator('.connect-card:not(.np) button:has-text("Disconnect")').click()]);
  ok(get('btcpay_api_key') === '' && get('pay_btcpay') === '0' && (await mock('/_state')).revoked === true, 'disconnect clears settings and revokes the key');
  // Restore for other tests
  php(`App\\Settings::set(["btcpay_url"=>"http://127.0.0.1:8091","btcpay_store"=>"Store1","btcpay_api_key"=>"bt_test_key","btcpay_webhook_secret"=>"bt_wh_secret","pay_btcpay"=>"1"]);`);
  const n = execSync(`cat ${ROOT}/storage/logs/*.log 2>/dev/null | grep -c -E "Uncaught|PHP (Warning|Notice|Fatal)" || true`, { encoding: 'utf8' }).trim();
  ok(n === '0', 'no PHP errors');
  await b.close(); console.log(`\n${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
