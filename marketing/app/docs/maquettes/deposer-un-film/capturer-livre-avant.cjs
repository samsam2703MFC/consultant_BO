// L'AVANT de « Déposer un film » : la médiathèque et l'assistant d'import tels
// qu'ils étaient au commit 9da6b85c, juste avant que l'écran soit codé.
//   node capturer-avant-deposer.cjs <dossier de sortie>
const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const OUT = process.argv[2] || __dirname;
const UP = path.resolve(__dirname, '../../../public/uploads');
const TYPE = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.mp4': 'video/mp4' };

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1500 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await p.route('**/uploads/**', async (r) => {
    const f = path.join(UP, new URL(r.request().url()).pathname.replace(/^\/uploads\//, ''));
    if (!fs.existsSync(f)) return r.fulfill({ status: 404, body: '' });
    r.fulfill({ status: 200, contentType: TYPE[path.extname(f).toLowerCase()] || 'application/octet-stream', body: fs.readFileSync(f) });
  });
  await p.route('**/marketing/social/**', async (r) => {
    const u = new URL(r.request().url());
    await r.fulfill({ response: await r.fetch({ url: 'http://127.0.0.1:8001' + u.pathname.replace('/marketing/social', '') + u.search }) });
  });
  await p.goto('http://127.0.0.1:5174/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2800);
  await p.locator('.media__bar').first().screenshot({ path: OUT + '/9-livre-avant-barre.png' });

  // L'assistant d'import des photos : trois étapes, et il refuse les vidéos.
  await p.getByRole('button', { name: /Importer des photos/i }).first().click();
  await p.waitForTimeout(1200);
  await p.locator('.imp__box').first().screenshot({ path: OUT + '/10-livre-avant-assistant-photos.png' });
  console.log('ok ·', (await p.locator('.imp__box').first().innerText()).replace(/\n+/g, ' · ').slice(0, 200));
  await b.close();
})();
