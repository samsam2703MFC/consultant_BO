// La fiche d'une vidéo, en entier : avant le lot 3 elle s'arrête à ses étiquettes ; après, « En faire… » la termine.
//   node capturer-livre-fiche.cjs <sortie> <port> <préfixe> <nom du film>
const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const [OUT, PORT, PRE, FILM] = [process.argv[2] || __dirname, process.argv[3] || '5173', process.argv[4] || 'apres', process.argv[5] || ''];
const UP = path.resolve(__dirname, '../../../public/uploads');
const TYPE = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.mp4': 'video/mp4' };
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1600 }, deviceScaleFactor: 2, locale: 'fr-BE' });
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
  await p.waitForTimeout(2600);
  const seg = p.locator('.seg').first();
  if (await seg.getByRole('button', { name: 'Vidéos', exact: true }).count()) { await seg.getByRole('button', { name: 'Vidéos', exact: true }).click(); await p.waitForTimeout(1800); }
  const t = p.locator('.media__tile, .media__card, figure').filter({ hasText: FILM }).first();
  await (await t.count() ? t : p.locator('.media__tile, .media__card, figure').first()).click();
  await p.waitForTimeout(2200);
  // La fiche entière : on prend le conteneur qui tient « Fiche » et « Fermer ».
  const f = p.locator('.media__detail, .media__fiche, .fiche, aside').last();
  await f.screenshot({ path: `${OUT}/mf-${PRE}-fiche.png` });
  console.log(PRE, '·', (await f.innerText()).replace(/\n+/g, ' · ').slice(0, 150));
  await b.close();
})();
