/* Capture de la maquette « après » (serveur local : php -S 127.0.0.1:8099 -t <racine du dépôt>). */
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8099/consultant/docs/maquettes/types-visite/';
(async () => {
  const b = await chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage();
  const err = [];
  p.on('pageerror', e => err.push(e.message));
  p.on('requestfailed', r => err.push('échec ' + r.url()));
  await p.goto(BASE + 'apres.html', { waitUntil: 'networkidle' });
  await p.screenshot({ path: __dirname + '/apres.png', fullPage: true });
  console.log('apres ·', await p.evaluate(() => document.body.scrollHeight), 'px', err.length ? '· ERREURS ' + err.join(' | ') : '');
  await b.close();
})();
