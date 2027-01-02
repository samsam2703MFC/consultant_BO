// Le panneau « Créer un post » › Trooper, tel qu'il est LIVRÉ (lot 3, a3c4ccde) : la carte
// du post avec sa ligne « Le fond », qui va chercher un mouvement de la médiathèque.
//   node capturer-livre-post.cjs <dossier de sortie> [port de Vite] [préfixe]
const { chromium } = require('playwright');
const OUT = process.argv[2] || __dirname;
const PORT = process.argv[3] || '5173';
const PRE = process.argv[4] || 'apres';

const carte = (p) => p.locator('.tsg__carte').first();
// La carte fait plus de 2 000 px de haut : pour la comparer, on en prend le HAUT —
// le visuel, « Le post » et « Le fond » — jusqu'au bas de la ligne donnée.
async function haut(p, jusqua, fichier) {
  const c = await carte(p).boundingBox();
  const r = await p.locator('.tsg__carte').first().locator('.tsg__rang')
    .filter({ has: p.locator('small', { hasText: new RegExp('^' + jusqua + '$') }) }).first().boundingBox().catch(() => null);
  const bas = r ? r.y + r.height + 14 : c.y + 900;
  await p.screenshot({ path: fichier, clip: { x: c.x, y: c.y, width: c.width, height: Math.min(bas - c.y, c.height) } });
}
const rang = (p, nom) => carte(p).locator('.tsg__rang').filter({ has: p.locator('small', { hasText: new RegExp('^' + nom + '$') }) }).first();

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1440, height: 2400 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  p.on('pageerror', (e) => console.log('pageerror', e.message));
  // L'API Social n'est pas derrière le proxy de Vite : on la relaie nous-mêmes vers le banc.
  await p.route('**/marketing/social/**', async (r) => {
    const u = new URL(r.request().url());
    await r.fulfill({ response: await r.fetch({ url: 'http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search }) });
  });
  await p.goto(`http://127.0.0.1:${PORT}/?ecran=social-post`, { waitUntil: 'networkidle' });
  await p.waitForSelector('.fcm__cm', { timeout: 60000 });
  await p.getByRole('button', { name: 'Tous', exact: true }).click();
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '1', exact: true }).click();
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 1; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click();
  }
  await p.getByRole('button', { name: /^Prépare mes|^Prépare mon/ }).click();
  await p.waitForSelector('.tsg__cartes', { timeout: 120000 });
  await p.waitForFunction(() => document.querySelectorAll('.tsg__visuel img').length >= 1
    && !document.querySelector('.tsg__visuel.is-calcul, .tsg__visuel.is-attente'), null, { timeout: 180000 });
  await p.waitForTimeout(900);

  // 1 · la carte telle qu'elle s'ouvre, en photo, fond = aplat de la charte
  await haut(p, 'Mise en page', `${OUT}/${PRE === 'avant' ? '12-livre-avant-carte-post' : '13-livre-apres-carte-post'}.png`);
  const ligneFond = rang(p, 'Le fond');
  const aFond = await ligneFond.count();
  console.log('ligne « Le fond » :', aFond ? 'présente' : 'absente');
  if (!aFond) { await b.close(); return; }

  // 2 · la liste déroulée : ce que la médiathèque propose pour une PHOTO (des images de film)
  const sel = ligneFond.locator('select');
  const options = await sel.locator('option').allInnerTexts();
  console.log('photo · fonds proposés :', options.join(' | '));
  await ligneFond.screenshot({ path: `${OUT}/14-livre-apres-le-fond-photo.png` });

  // 3 · un fond choisi, et le visuel redessiné avec
  const valeurs = await sel.locator('option').evaluateAll((os) => os.map((o) => o.value).filter(Boolean));
  if (valeurs.length) {
    await sel.selectOption(valeurs[0]);
    await p.waitForTimeout(1200);
    await p.waitForFunction(() => !document.querySelector('.tsg__visuel.is-calcul, .tsg__visuel.is-attente'), null, { timeout: 120000 }).catch(() => {});
    await p.waitForTimeout(700);
    await haut(p, 'Mise en page', `${OUT}/15-livre-apres-fond-pose.png`);
  }

  // 4 · en ANIMATION : le fond devient un FILM, et la phrase change
  const segPost = rang(p, 'Le post');
  if (await segPost.count()) {
    const bAnim = segPost.getByRole('button', { name: 'Animation', exact: true });
    if (await bAnim.count() && await bAnim.isEnabled()) {
      await bAnim.click();
      await p.waitForTimeout(1500);
      await p.waitForFunction(() => !document.querySelector('.tsg__visuel.is-calcul, .tsg__visuel.is-attente'), null, { timeout: 120000 }).catch(() => {});
      const f2 = rang(p, 'Le fond');
      if (await f2.count()) {
        const o2 = await f2.locator('option').allInnerTexts();
        console.log('animation · fonds proposés :', o2.slice(0, 6).join(' | '), o2.length > 6 ? `… (${o2.length})` : '');
        const v2 = await f2.locator('select').locator('option').evaluateAll((os) => os.map((o) => o.value).filter(Boolean));
        if (v2.length) { await f2.locator('select').selectOption(v2[0]); await p.waitForTimeout(1400); }
        await f2.screenshot({ path: `${OUT}/16-livre-apres-le-fond-animation.png` });
      }
      await p.waitForTimeout(600);
      await haut(p, 'Mise en page', `${OUT}/17-livre-apres-carte-animation.png`);
    } else { console.log('« Animation » indisponible (il faut un produit)'); }
  }
  console.log('texte de la carte :', (await carte(p).innerText()).replace(/\n+/g, ' · ').slice(0, 260));
  await b.close();
})();
