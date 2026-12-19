/* Capture du code réel « Origine des demandes » (reel.png ; avant.png et apres.png : la maquette, gardée telle quelle).
   Serveur statique à la racine du dépôt : php -S 127.0.0.1:8097 -t .
   puis : node consultant/docs/maquettes/origine-demandes/capturer.cjs */
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8097/consultant/docs/maquettes/origine-demandes/';
(async () => {
  const b = await chromium.launch();
  const err = [];
  for (const mode of ['reel']) {
    const p = await b.newPage({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 2 });
    p.on('pageerror', e => err.push(mode + ' : ' + e.message)); p.on('requestfailed', r => err.push(mode + ' : absent ' + r.url()));
    p.on('console', m => { if (m.type() === 'error') { err.push(mode + ' : ' + m.text()); } });
    await p.goto(BASE + 'rendu.html', { waitUntil: 'networkidle' });
    await p.waitForSelector('body[data-pret="1"]', { timeout: 10000 });
    await p.evaluate(() => document.fonts.ready);
    const h = await p.evaluate(() => document.querySelector('.vr-card').getBoundingClientRect().bottom + 18);
    await p.screenshot({ path: __dirname + '/' + mode + '.png', fullPage: true, clip: { x: 0, y: 0, width: 1600, height: Math.ceil(h) } });
    await p.close();
  }
  console.log(err.length ? err.join('\n') : 'sans erreur');
  await b.close();
})();
