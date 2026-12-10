/* Maquette « Cartes de visite : couleur, police, illustration » (10/12/2026). Sam : « rajouter comme dans les catalogues,
 * choix des couleurs et type de typo, rajouter une illustration de la médiathèque », « faire un mockup screenshot ».
 * La vraie page (cartes.js) au banc de capturer-code.cjs, puis la maquette (maquette-options.js, .css) à sa place.
 * Les illustrations sont les vraies de la médiathèque de Gosselies (Motif, Saint-Nicolas, Galette des rois), le logo le sien.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/cartes-de-visite/capturer-options.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', SHOP = 3;
const M = JSON.parse(fs.readFileSync(path.join(OUT, 'donnees.json'), 'utf8'));
const LOGO = { id: 12, url: 'http://185.180.206.46/marketing/uploads/media/202611/bdf1995d7c8e624fbb5fe616.png' };
const carte = () => ({ success: true, meta: {}, data: {
  shop: { erpShopId: SHOP, name: M.nom, address: M.adresse, hours: M.horaires, hoursNl: null, phone: M.telephone, phone2: null, email: M.email,
    openingHoursFr: null, openingHoursNl: null, logoMediaId: LOGO.id, logoUrl: LOGO.url, qrUrl: M.webshop, mapsUrl: M.maps, missing: [], error: null },
  colors: { primary: '#8D1D2C', secondary: '#F5EFE4', accent: '#B0792A', ink: '#241C1A', rule: '#F2C9A0' } } });
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  // Les images du Marketing, servies avec l'en-tête CORS qu'exige un masque CSS (en ligne, elles sont sur le même hôte).
  await ctx.route('http://185.180.206.46/marketing/uploads/**', async r => {
    const res = await fetch(r.request().url(), { signal: AbortSignal.timeout(30000) });
    return r.fulfill({ status: res.status, headers: { 'content-type': res.headers.get('content-type') || 'image/png', 'access-control-allow-origin': '*' }, body: Buffer.from(await res.arrayBuffer()) });
  });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (pa === '/dashboard/catalogues/carte-visite') { return r.fulfill({ status: 200, json: carte() }); }
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { success: false, error: { message: 'maquette : lecture seule' } } }); }
    try {
      const res = await fetch(PROD + pa + u.search, { signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'maquette : ' + e.message } }); }
  });
  await p.goto(`http://127.0.0.1:8098/dashboard/?shop=${SHOP}&vue=cartes`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.cv-bloc', { timeout: 90000 }); await p.waitForTimeout(6000);
  await p.addStyleTag({ content: fs.readFileSync(path.join(OUT, 'maquette-options.css'), 'utf8') });
  await p.addScriptTag({ content: fs.readFileSync(path.join(OUT, 'maquette-options.js'), 'utf8') });
  await p.evaluate(() => { document.querySelector('.cv').replaceWith(window.MQCartes.racine('3', { apiBase: '../api/cockpit' })); });
  await p.waitForSelector('.cv-bloc .cvc-logo', { timeout: 30000 });
  const shot = async (nom) => {
    await p.evaluate(() => window.scrollTo(0, 0)); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(900);
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, 1000));
    if (h !== p.viewportSize().height) { await p.setViewportSize({ width: 1440, height: h }); await p.waitForTimeout(400); }
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom);
  };
  const illu = async id => { await p.click('[data-cv-act="illu"]'); await p.waitForSelector(`[data-cv-illu="${id}"]`, { timeout: 60000 }); await p.click(`[data-cv-illu="${id}"]`); };

  await illu(11);
  await shot('5-apres-motif-recto');
  await p.click('[data-cv-act="illu"]'); await p.waitForSelector('[data-cv-illu]', { timeout: 60000 }); await p.waitForTimeout(1500);
  await shot('6-apres-choisir-illustration');
  await p.click('[data-cv-illu="9"]');
  for (const [k, v] of [['recto', 'papier'], ['couleur', 'accent'], ['police', 'playwrite'], ['place', 'verso']]) { await p.click(`[data-cv-o="${k}"][data-v="${v}"]`); }
  await shot('7-apres-papier-accent-manuscrite');
  await illu(10);
  for (const [k, v] of [['recto', 'couleur'], ['couleur', 'ink'], ['police', 'gotham'], ['place', 'recto']]) { await p.click(`[data-cv-o="${k}"][data-v="${v}"]`); }
  await shot('8-apres-encre-gotham-galette');

  // Les lignes de la carte (10/12/2026, Sam : « rajouter un toggle sur les lignes non obligatoires ») : téléphone et webshop éteints.
  for (const [k, v] of [['recto', 'couleur'], ['couleur', 'primary'], ['police', 'vank']]) { await p.click(`[data-cv-o="${k}"][data-v="${v}"]`); }
  await p.click('[data-cv-act="sansillu"]');
  await shot('9-avant-lignes');
  await p.click('[data-cv-t="tel"]'); await p.click('[data-cv-t="web"]');
  await shot('9-apres-lignes');
  {
    const d = await b.newPage({ viewport: { width: 2400, height: 900 }, deviceScaleFactor: 1 });
    const im = n => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, n)).toString('base64');
    const fg = (t, n) => `<figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">${t}</figcaption><img src="${im(n)}" style="width:100%;border:1px solid #ddd;background:#fff"></figure>`;
    await d.setContent(`<body style="margin:0;padding:24px;background:#f3efe8;font:600 22px system-ui;display:flex;gap:24px;align-items:flex-start">${fg('Toutes les lignes', '9-avant-lignes.png')}${fg('Téléphone et webshop éteints', '9-apres-lignes.png')}</body>`);
    await d.waitForTimeout(500); await d.screenshot({ path: path.join(OUT, '0c-avant-apres-lignes.png'), fullPage: true }); console.log('✓ 0c-avant-apres-lignes'); await d.close();
  }

  // Avant (la page codée) · après, côte à côte.
  const c = await b.newPage({ viewport: { width: 2400, height: 900 }, deviceScaleFactor: 1 });
  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, n)).toString('base64');
  const fig = (t, n) => `<figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">${t}</figcaption><img src="${img(n)}" style="width:100%;border:1px solid #ddd;background:#fff"></figure>`;
  await c.setContent(`<body style="margin:0;padding:24px;background:#f3efe8;font:600 22px system-ui;display:flex;gap:24px;align-items:flex-start">${fig('Avant : la page codée', 'code-3-couleur-webshop.png')}${fig('Après (maquette) : couleur, police du nom, illustration', '5-apres-motif-recto.png')}</body>`);
  await c.waitForTimeout(500);
  await c.screenshot({ path: path.join(OUT, '0b-avant-apres-options.png'), fullPage: true }); console.log('✓ 0b-avant-apres-options');
  console.log('erreurs de page :', err.length ? err.join(' | ') : 'aucune');
  await b.close();
})();
