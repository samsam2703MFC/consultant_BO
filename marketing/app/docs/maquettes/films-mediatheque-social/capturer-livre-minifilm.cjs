// « Monter un mini-film » : le panneau « En faire… » de la fiche d'une vidéo, tel qu'il est LIVRÉ
// (lot 3). On met des morceaux de côté, on voit les deux gardes, puis la régie monte pour de vrai.
//   node capturer-livre-minifilm.cjs <sortie> [port] [préfixe]
const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const OUT = process.argv[2] || __dirname, PORT = process.argv[3] || '5173', PRE = process.argv[4] || 'apres';
// Un film précis, par son nom, au lieu du plus récent : la garde du §9.4 se montre sur celui qui porte « Il montre ».
const FILM = process.argv[5] || '';
const UP = path.resolve(__dirname, '../../../public/uploads');
const TYPE = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.mp4': 'video/mp4' };
const pan = (p) => p.locator('.enfaire').first();
const shot = async (p, f) => { await pan(p).scrollIntoViewIfNeeded(); await pan(p).screenshot({ path: `${OUT}/${f}` }); };
const bornes = async (p, de, a) => {
  const c = p.locator('.enfaire__coupe').first();
  await c.locator('input[type=number]').nth(0).fill(String(de));
  await c.locator('input[type=number]').nth(1).fill(String(a));
  await p.waitForTimeout(250);
};
const cote = (p) => p.getByRole('button', { name: 'Mettre de côté pour un mini-film', exact: true }).first().click();

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1600 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  p.on('pageerror', (e) => console.log('pageerror', e.message));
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
  if (await seg.getByRole('button', { name: 'Vidéos', exact: true }).count()) {
    await seg.getByRole('button', { name: 'Vidéos', exact: true }).click();
    await p.waitForTimeout(1800);
  }
  if (FILM) {
    const t = p.locator('.media__tile, .media__card, figure').filter({ hasText: FILM }).first();
    await (await t.count() ? t : p.locator('.media__tile, .media__card, figure').first()).click();
  } else { await p.locator('.media__tile, .media__card, figure').first().click(); }
  await p.waitForTimeout(1600);
  if (!(await pan(p).count())) { console.log('pas de panneau « En faire… » (avant le lot 3)'); 
    const fiche = p.locator('.media__detail, .fiche, aside').last();
    await fiche.screenshot({ path: `${OUT}/mf-${PRE}-0-fiche.png` }).catch(() => {});
    await b.close(); return; }
  console.log('film ouvert :', (await pan(p).locator('.enfaire__head').innerText()).replace(/\n/g, ' · '));

  // 1 · « Un morceau » : les bornes, et ce que la régie coupera
  await p.getByRole('button', { name: 'Un morceau', exact: true }).first().click();
  await p.waitForTimeout(500);
  await bornes(p, 0, 1.5);
  await shot(p, `22-livre-apres-un-morceau.png`);

  // 2 · un seul morceau de côté : « Il en faut deux au moins. »
  await cote(p); await p.waitForTimeout(400);
  await shot(p, `23-livre-apres-un-seul-morceau.png`);

  // 3 · deux morceaux : « Bout à bout, dans cet ordre. », le bouton s'ouvre
  await bornes(p, 1.5, 3); await cote(p); await p.waitForTimeout(400);
  await shot(p, `24-livre-apres-deux-morceaux.png`);

  // 4 · la garde des 5 secondes : on en ajoute deux de plus, et la phrase change
  await bornes(p, 0, 3); await cote(p);
  await bornes(p, 0, 3); await cote(p); await p.waitForTimeout(400);
  await shot(p, `25-livre-apres-garde-cinq-secondes.png`);
  console.log('garde 5 s :', (await pan(p).locator('.enfaire__montage .muted').first().innerText()));

  // on retire les deux derniers pour revenir à un montage légal
  for (let k = 0; k < 2; k++) {
    const x = pan(p).locator('.enfaire__montage li button').last();
    await x.click(); await p.waitForTimeout(250);
  }
  await shot(p, `mf-${PRE}-5-revenu-a-deux.png`);

  // 5 · la régie monte pour de vrai
  await p.getByRole('button', { name: /^Monter le mini-film/ }).first().click();
  await p.waitForTimeout(1200);
  await shot(p, `27-livre-apres-la-regie-monte.png`);
  for (let k = 0; k < 90 && (await pan(p).locator('.enfaire__montage').count()) > 0; k++) await p.waitForTimeout(1000);
  await p.waitForTimeout(1200);
  await shot(p, `mf-${PRE}-7-monte.png`);
  const err = await pan(p).locator('.err, .media__err, [role=alert]').first().innerText().catch(() => '');
  console.log('après montage :', err ? 'ERREUR · ' + err.replace(/\n/g, ' ') : 'pas d’erreur, les morceaux sont repartis');

  // le mini-film neuf, dans la médiathèque
  await p.keyboard.press('Escape'); await p.waitForTimeout(500);
  if (await seg.getByRole('button', { name: 'Vidéos', exact: true }).count()) { await seg.getByRole('button', { name: 'Vidéos', exact: true }).click(); await p.waitForTimeout(2000); }
  const grille = p.locator('.media__grid, .media__tiles').first();
  if (await grille.count()) await grille.screenshot({ path: `${OUT}/mf-${PRE}-8-dans-la-mediatheque.png` });
  await b.close();
})();
