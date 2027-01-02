const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const OUT = __dirname;
const UP = '/home/user/consultant_BO/marketing/app/public/uploads';
const TYPE = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.mp4': 'video/mp4' };

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1400 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await p.route('**/uploads/**', async (r) => {
    const f = path.join(UP, new URL(r.request().url()).pathname.replace(/^\/uploads\//, ''));
    if (!fs.existsSync(f)) return r.fulfill({ status: 404, body: '' });
    r.fulfill({ status: 200, contentType: TYPE[path.extname(f).toLowerCase()] || 'application/octet-stream', body: fs.readFileSync(f) });
  });
  await p.goto('http://127.0.0.1:5173/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2200);
  await p.screenshot({ path: OUT + '/1-avant-mediatheque.png' });
  // La fiche d'une vidéo : ce qu'on peut en faire aujourd'hui.
  await p.getByText('Lunch au bureau — campagne', { exact: true }).first().click();
  await p.waitForTimeout(1800);
  const fiche = p.locator('.media__sheet').first();
  await fiche.screenshot({ path: OUT + '/2-avant-fiche-video.png' }).catch(() => p.screenshot({ path: OUT + '/2-avant-fiche-video.png' }));
  console.log('ok');
  await b.close();
})();
