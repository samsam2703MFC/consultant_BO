// Capture les maquettes du viseur (ecrans.html, reglages.html, planche.html) en JPG.
// Lancer depuis la racine du dépôt : node consultant/docs/maquettes/viseur-photo-qualite/generer.js
// Les polices viennent de l'app Cuisine (KITCHEN=chemin du dépôt TFB-Kitchen, /home/user/TFB-Kitchen par défaut).
const {chromium} = require('playwright'), fs = require('fs'), path = require('path');
const ICI = __dirname, MAQ = path.join(ICI, '..'), POLICES = path.join(process.env.KITCHEN || '/home/user/TFB-Kitchen', 'public/assets/fonts');
const TYPES = {'.html': 'text/html', '.jpg': 'image/jpeg', '.png': 'image/png', '.otf': 'font/otf', '.json': 'application/json'};
(async () => {
  const browser = await chromium.launch();
  async function page(vw, vh, dsf) {
    const ctx = await browser.newContext({viewport: {width: vw, height: vh}, deviceScaleFactor: dsf});
    const p = await ctx.newPage();
    await p.route('https://maquette.test/**', r => {
      const u = new URL(r.request().url()).pathname.slice(1);
      const f = u.startsWith('viseur-photo-qualite/fonts/') ? path.join(POLICES, path.basename(u)) : path.join(MAQ, u);
      return fs.existsSync(f) ? r.fulfill({contentType: TYPES[path.extname(f)] || 'application/octet-stream', body: fs.readFileSync(f)}) : r.fulfill({status: 404, body: ''});
    });
    return p;
  }
  const p = await page(768, 1024, 2);
  for (const e of ['a-loin', 'b-presque', 'c-aligne', 'd-plat', 'e-refus']) {
    await p.goto('https://maquette.test/viseur-photo-qualite/ecrans.html?e=' + e);
    await p.waitForSelector('body[data-pret]');
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(200);
    await p.screenshot({path: path.join(ICI, e + '.jpg'), type: 'jpeg', quality: 86});
  }
  const r = await page(1280, 700, 2);
  await r.goto('https://maquette.test/viseur-photo-qualite/reglages.html');
  await r.evaluate(() => document.fonts.ready);
  await r.screenshot({path: path.join(ICI, 'f-reglages.jpg'), type: 'jpeg', quality: 88, fullPage: true});
  const pl = await page(1680, 1200, 1.5);
  await pl.goto('https://maquette.test/viseur-photo-qualite/planche.html');
  await pl.evaluate(() => document.fonts.ready);
  await pl.waitForTimeout(200);
  await pl.screenshot({path: path.join(ICI, 'planche.jpg'), type: 'jpeg', quality: 86, fullPage: true});
  await browser.close();
  console.log('maquettes capturées dans', ICI);
})().catch(e => { console.error(e); process.exit(1); });
