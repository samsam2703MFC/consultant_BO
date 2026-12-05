/* Captures des maquettes (serveur local : php -S 127.0.0.1:8099 -t <racine du dépôt>). */
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8099/consultant/docs/maquettes/frais-fixes/';
(async () => {
  const b = await chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost'] });
  const ctx = await b.newContext({ viewport: { width: 1600, height: 900 }, deviceScaleFactor: 2 });
  for (const f of (process.argv.slice(2).length ? process.argv.slice(2) : ['a-reseau', 'b-magasin', 'v2-a-structure', 'v2-b-franchise', 'v2-c-magasin', 'v2-d-reseau', 'v3-a-structure', 'v3-b-franchise', 'v3-c-magasin', 'v3-d-reseau'])) {
    const p = await ctx.newPage(); const err = [];
    p.on('pageerror', (e) => err.push(e.message)); p.on('console', (m) => { if (m.type() === 'error') { err.push(m.text()); } });
    await p.goto(BASE + f + '.html', { waitUntil: 'networkidle' });
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
    const h = await p.evaluate(() => Math.ceil(Math.max(...[...document.querySelector('main').children].map((c) => c.getBoundingClientRect().bottom))) + 24);
    await p.screenshot({ path: __dirname + '/' + f + '.png', fullPage: true, clip: { x: 0, y: 0, width: 1600, height: Math.max(h, 760) } });
    console.log(f, err.length ? 'ERREURS ' + err.join(' | ') : 'ok');
    await p.close();
  }
  await b.close();
})();
