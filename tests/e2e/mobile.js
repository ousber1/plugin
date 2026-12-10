/**
 * Contrôle de l'affichage mobile / tablette (Playwright, Chromium).
 *   node tests/e2e/mobile.js http://127.0.0.1:8000 identifiant motdepasse
 * Lancé automatiquement par tests/run.php (suite http) si Node.js et Playwright sont disponibles.
 * Sortie : JSON { pages: [...], errors: [...] } ; code de sortie 1 en cas de problème.
 */
const { chromium, devices } = require('playwright');

const [base, user, pass] = process.argv.slice(2);
const PAGES = ['', 'pos', 'invoices', 'quotations', 'customers', 'products', 'stock', 'production', 'production/kanban', 'expenses',
  'reports', 'reports/sales', 'analytics', 'debts/customers', 'cash', 'backups', 'settings', 'notifications', 'profile'];
const VIEWPORTS = { 'mobile (iPhone 13)': devices['iPhone 13'], 'tablette (iPad Mini)': devices['iPad Mini'] };

(async () => {
  const errors = [];
  const pages = [];
  const browser = await chromium.launch();
  for (const [label, device] of Object.entries(VIEWPORTS)) {
    const ctx = await browser.newContext({ ...device });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => errors.push(`${label} ${page.url()} : erreur JavaScript ${e.message}`));
    await page.goto(base + '/login');
    await page.fill('#identifier', user);
    await page.fill('#password', pass);
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
    for (const p of PAGES) {
      const res = await page.goto(base + '/' + p, { waitUntil: 'networkidle' });
      const status = res ? res.status() : 0;
      const overflow = await page.evaluate(() => {
        const w = document.documentElement.clientWidth;
        const wide = [...document.querySelectorAll('body *')].filter((el) => {
          const r = el.getBoundingClientRect();
          if (r.width === 0 || r.right <= w + 1) return false;
          // éléments volontairement défilants (tableaux, onglets) ou masqués hors écran (menu latéral fermé)
          for (let a = el; a; a = a.parentElement) {
            const s = getComputedStyle(a);
            if (['auto', 'scroll', 'hidden'].includes(s.overflowX) && a !== document.body && a !== document.documentElement) return false;
            if (s.position === 'fixed' && s.visibility !== 'visible') return false;
          }
          return true;
        });
        return { scroll: document.documentElement.scrollWidth - w, sample: wide.slice(0, 3).map((e) => e.tagName.toLowerCase() + (e.className ? '.' + String(e.className).split(' ')[0] : '')) };
      });
      pages.push({ viewport: label, page: p || 'dashboard', status, overflow: overflow.scroll });
      if (status >= 400) errors.push(`${label} /${p} : statut ${status}`);
      if (overflow.scroll > 1) errors.push(`${label} /${p} : défilement horizontal de ${overflow.scroll}px (${overflow.sample.join(', ')})`);
    }
    // Menu mobile : le bouton ouvre le menu latéral
    if (label.startsWith('mobile')) {
      await page.goto(base + '/', { waitUntil: 'networkidle' });
      const left = () => page.evaluate(() => document.getElementById('hocSidebar').getBoundingClientRect().left);
      if (await page.locator('#hocToggle').count()) {
        const closed = await left();
        await page.click('#hocToggle');
        await page.waitForTimeout(450);
        const opened = await left();
        if (!(closed < 0 && opened >= 0)) errors.push(`mobile : le menu ne s'ouvre pas (position ${closed} → ${opened})`);
      } else {
        errors.push('mobile : bouton de menu introuvable');
      }
      // Point de vente : barre panier et panier plein écran
      await page.goto(base + '/pos', { waitUntil: 'networkidle' });
      if (!(await page.locator('#posMobileBar').isVisible())) errors.push('mobile : barre panier du POS absente');
    }
    await ctx.close();
  }
  await browser.close();
  process.stdout.write(JSON.stringify({ pages, errors }));
  process.exit(errors.length ? 1 : 0);
})().catch((e) => { process.stdout.write(JSON.stringify({ pages: [], errors: ['Playwright : ' + e.message] })); process.exit(1); });
