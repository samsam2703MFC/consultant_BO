// La médiathèque, filtrée sur « Mini-films » : ce que le montage vient d'y ranger.
//   node capturer-livre-grille-minifilm.cjs <sortie>
const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const OUT = process.argv[2] || __dirname;
const UP = path.resolve(__dirname, '../../../public/uploads');
const TYPE = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.mp4': 'video/mp4' };
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1200 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await p.route('**/uploads/**', async (r) => {
    const f = path.join(UP, new URL(r.request().url()).pathname.replace(/^\/uploads\//, ''));
    if (!fs.existsSync(f)) return r.fulfill({ status: 404, body: '' });
    r.fulfill({ status: 200, contentType: TYPE[path.extname(f).toLowerCase()] || 'application/octet-stream', body: fs.readFileSync(f) });
  });
  await p.route('**/marketing/social/**', async (r) => {
    const u = new URL(r.request().url());
    await r.fulfill({ response: await r.fetch({ url: 'http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search }) });
  });
  await p.goto('http://127.0.0.1:5173/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2600);
  // Le filtre « Mouvement » de la barre : on demande les mini-films.
  const sel = p.locator('.media__bar select').filter({ hasText: /mouvement/i }).first();
  const cible = (await sel.count()) ? sel : p.locator('.media__bar select').nth(3);
  const opts = await cible.locator('option').allInnerTexts();
  console.log('mouvements proposés :', opts.join(' | '));
  const v = await cible.locator('option').evaluateAll((os) => (os.find((o) => /mini-film/i.test(o.textContent || '')) || {}).value);
  if (v) { await cible.selectOption(v); await p.waitForTimeout(2600); }
  await p.locator('.media__bar').first().screenshot({ path: `${OUT}/mf-apres-filtre.png` });
  const g = p.locator('.media__grid, .media__tiles').first();
  const bb = await g.boundingBox();
  await p.screenshot({ path: `${OUT}/28-livre-apres-dans-la-mediatheque.png`, clip: { x: bb.x, y: bb.y, width: bb.width, height: Math.min(bb.height, 560) } });
  console.log('grille :', (await g.innerText()).replace(/\n+/g, ' · ').slice(0, 200));
  await b.close();
})();
