/* Captures des maquettes (serveur local : php -S 127.0.0.1:8099 -t <racine du dépôt>). */
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8099/consultant/docs/maquettes/franchises-master/';
const PAGES = process.argv.slice(2).length ? process.argv.slice(2) : ['a-avant', 'b-zones', 'c-redevances', 'd-zone', 'e-masterzone', 'f-reglages', 'planche'];
(async () => {
  const b = await chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost'] });
  const ctx = await b.newContext({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 2 });
  for (const f of PAGES) {
    const p = await ctx.newPage();
    const err = [];
    p.on('pageerror', (e) => err.push(e.message));
    p.on('console', (m) => { if (m.type() === 'error') { err.push(m.text()); } });
    await p.goto(BASE + f + '.html', { waitUntil: 'networkidle' });
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(400);
    // Recadrée sur le contenu : le rail du cockpit est plus long que chaque écran.
    const h = await p.evaluate(() => { const m = document.querySelector('main') || document.querySelector('.mz') || document.body; return Math.ceil(Math.max(...[...m.children].map((c) => c.getBoundingClientRect().bottom))) + 24; });
    await p.screenshot({ path: __dirname + '/' + f + '.png', fullPage: true, clip: { x: 0, y: 0, width: 1600, height: Math.max(h, f === 'planche' ? 400 : 900) } });
    console.log(f, '·', await p.evaluate(() => document.body.scrollHeight), 'px', err.length ? '· ERREURS ' + err.join(' | ') : '');
    await p.close();
  }
  await b.close();
})();
