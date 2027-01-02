// Capture « Déposer un film » tel qu'il est LIVRÉ : les quatre étapes de l'écran réel.
//   node capturer-deposer.cjs <dossier de sortie>
// Le banc : API 8000 (base marketing_banc_test), Vite 5173, la régie sur 8080 (elle
// coupe), et un FAUX TF Buddy sur 9900 — rien ne part dans la vraie médiathèque.
const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const OUT = process.argv[2] || __dirname;
const RACINE = path.resolve(__dirname, '../../..');   // marketing/app
const UP = RACINE + '/public/uploads';
const FILM = UP + '/media/202701/70b928e0bb83f7f24e06a152.mp4';  // « Lunch au bureau — campagne », 15 s
const TYPE = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.mp4': 'video/mp4' };

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1500 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  p.on('console', (m) => m.type() === 'error' && console.log('[console]', m.text().slice(0, 160)));
  await p.route('**/uploads/**', async (r) => {
    const f = path.join(UP, new URL(r.request().url()).pathname.replace(/^\/uploads\//, ''));
    if (!fs.existsSync(f)) return r.fulfill({ status: 404, body: '' });
    r.fulfill({ status: 200, contentType: TYPE[path.extname(f).toLowerCase()] || 'application/octet-stream', body: fs.readFileSync(f) });
  });
  // L'API Social n'est pas derrière le proxy de Vite : on la relaie nous-mêmes,
  // comme Apache le fait en ligne (/marketing/social → le service Social).
  await p.route('**/marketing/social/**', async (r) => {
    const u = new URL(r.request().url());
    const vers = 'http://127.0.0.1:8001' + u.pathname.replace('/marketing/social', '') + u.search;
    const rep = await r.fetch({ url: vers });
    await r.fulfill({ response: rep });
  });
  await p.goto('http://127.0.0.1:5173/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2500);

  // 0 · la barre de la médiathèque : le bouton de plus.
  const barre = p.locator('.media__bar').first();
  await barre.screenshot({ path: OUT + '/11-livre-apres-barre.png' }).catch(() => {});

  await p.getByRole('button', { name: /Déposer un film/i }).first().click();
  await p.waitForTimeout(900);
  const boite = p.locator('.imp__box').first();
  const tir = async (n) => { await p.waitForTimeout(700); await boite.screenshot({ path: OUT + '/' + n }); };

  // 1 · Le film.
  await tir('12-livre-apres-1-le-film-vide.png');
  await p.locator('.imp input[type=file]').first().setInputFiles(FILM);
  for (let i = 0; i < 60 && !(await p.locator('.dpf__depot').count()); i++) await p.waitForTimeout(700);
  await tir('12-livre-apres-1-le-film.png');

  // 2 · Les morceaux — la frise vient de la régie, une image par seconde.
  await p.getByRole('button', { name: /^Morceaux/i }).first().click();
  for (let i = 0; i < 90 && !(await p.locator('.dpf__table, .imp__table').count()); i++) await p.waitForTimeout(1000);
  // Quatre morceaux : ce qu'un lot a vraiment l'air d'être (un seul est le défaut).
  for (let i = 0; i < 3; i++) {
    await p.getByRole('button', { name: /Un morceau de plus/i }).first().click();
    await p.waitForTimeout(600);
  }
  await tir('13-livre-apres-2-les-morceaux.png');

  // 3 · Les étiquettes.
  await p.getByRole('button', { name: /^Étiquettes/i }).first().click();
  for (let i = 0; i < 40 && !(await p.locator('.imp__batch').count()); i++) await p.waitForTimeout(500);
  await tir('14-livre-apres-3-les-etiquettes.png');

  // 4 · L'envoi.
  const envoyer = p.getByRole('button', { name: /^Couper et envoyer/i }).first();
  console.log('bouton final :', (await envoyer.textContent().catch(() => '?')));
  await envoyer.click();
  for (let i = 0; i < 150 && !(await p.getByRole('button', { name: /Voir dans la médiathèque/i }).count()); i++) await p.waitForTimeout(1000);
  await p.waitForTimeout(2500);
  await tir('15-livre-apres-4-l-envoi.png');
  console.log('texte final :', (await boite.innerText()).replace(/\n+/g, ' · ').slice(0, 400));
  await b.close();
})();
