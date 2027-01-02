// D'où vient « Le fond » : la fiche d'un film de la médiathèque, et son « En faire… ».
//   node capturer-livre-enfaire.cjs <sortie> [port] [préfixe]
const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const OUT = process.argv[2] || __dirname, PORT = process.argv[3] || '5173', PRE = process.argv[4] || 'apres';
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
    await r.fulfill({ response: await r.fetch({ url: 'http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search }) });
  });
  await p.goto(`http://127.0.0.1:${PORT}/`, { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2500);
  // Une VIDÉO de la médiathèque : on ouvre sa fiche.
  const seg = p.locator('.seg').first();
  if (await seg.getByRole('button', { name: 'Vidéos', exact: true }).count()) {
    await seg.getByRole('button', { name: 'Vidéos', exact: true }).click();
    await p.waitForTimeout(1800);
  }
  await p.locator('.media__tile, .media__card, figure').first().click();
  await p.waitForTimeout(1600);
  const fiche = p.locator('.fiche, .media__fiche, aside').last();
  await fiche.screenshot({ path: `${OUT}/fiche-video.png` }).catch(() => p.screenshot({ path: `${OUT}/fiche-video.png` }));
  // « En faire… » est DANS la fiche d'une vidéo, sans bouton pour l'ouvrir.
  const pan = p.locator('.enfaire').first();
  if (await pan.count()) {
    await pan.scrollIntoViewIfNeeded();
    await p.getByRole('button', { name: 'Une image du film', exact: true }).first().click();
    await p.waitForTimeout(6000);
    await pan.screenshot({ path: `${OUT}/18-livre-apres-en-faire.png` });
    console.log('en faire :', (await pan.innerText()).replace(/\n+/g, ' · ').slice(0, 260));
  } else { console.log('pas de panneau « En faire… » : la fiche ouverte n\'est pas une vidéo'); }
  await b.close();
})();
