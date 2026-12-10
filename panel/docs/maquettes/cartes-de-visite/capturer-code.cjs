/* Cartes de visite, le code (10/12/2026) : la vraie page (cartes.js) sur le vrai dashboard, site assemblé servi en local.
 * Les lectures GET partent vers le cockpit en ligne (lecture seule), sauf la carte elle-même : le Marketing en ligne n'a
 * pas encore la route …/business-card (v1.33). Le banc la rend comme le Marketing la composera, avec les vraies
 * coordonnées de Gosselies (donnees.json) et les couleurs par défaut de la charte (CatalogueService::normalizeCharter) ;
 * le logo choisi est une vraie image de la médiathèque du magasin, lue en ligne. Rien n'est écrit : le PUT du logo reste
 * dans le banc. Les deux impressions sont capturées dans la fenêtre que la page ouvre.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/cartes-de-visite/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', SHOP = 3;
const M = JSON.parse(fs.readFileSync(path.join(OUT, 'donnees.json'), 'utf8'));
const banc = { logo: null, ecrits: [] };
function carte() {
  return { success: true, meta: {}, data: {
    shop: { erpShopId: SHOP, name: M.nom, address: M.adresse, hours: M.horaires, hoursNl: null, phone: M.telephone, phone2: null, email: M.email,
      openingHoursFr: null, openingHoursNl: null, logoMediaId: banc.logo ? banc.logo.id : null, logoUrl: banc.logo ? banc.logo.url : null,
      qrUrl: M.webshop, mapsUrl: M.maps, missing: [], error: null },
    colors: { primary: '#8D1D2C', secondary: '#F5EFE4', accent: '#B0792A', ink: '#241C1A', rule: '#F2C9A0' } } };
}
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  let medias = [];
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (pa === '/dashboard/catalogues/carte-visite') {
      if (m === 'PUT') {
        const corps = JSON.parse(r.request().postData() || '{}'); banc.ecrits.push(corps);
        banc.logo = corps.logoMediaId == null ? null : medias.find(x => x.id === corps.logoMediaId) || null;
      }
      return r.fulfill({ status: 200, json: carte() });
    }
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { success: false, error: { message: 'banc : lecture seule' } } }); }
    try {
      const res = await fetch(PROD + pa + u.search, { signal: AbortSignal.timeout(30000) });
      const t = await res.text();
      if (pa === '/dashboard/catalogues/medias') { try { medias = medias.concat(JSON.parse(t).data || []); } catch (e) { /* illisible */ } }
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: t });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'banc : ' + e.message } }); }
  });
  await p.goto(`http://127.0.0.1:8098/dashboard/?shop=${SHOP}&vue=cartes`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.waitForSelector('.cv-bloc', { timeout: 60000 }); await p.waitForTimeout(6000);
  await p.evaluate(() => document.fonts.ready);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  const ajuster = async () => { for (let i = 0; i < 4; i++) { const need = await p.evaluate(() => { let t = 0;
      document.querySelectorAll('#db-rail, #db-rail *').forEach(e => { if (e.scrollHeight > e.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(e).overflowY)) { t = Math.max(t, e.scrollHeight - e.clientHeight); } });
      return Math.max(t ? Math.ceil(window.innerHeight + t + 8) : 0, document.documentElement.scrollHeight > window.innerHeight ? document.documentElement.scrollHeight : 0); });
    if (!need || need <= p.viewportSize().height) { break; } await p.setViewportSize({ width: 1440, height: need }); await p.waitForTimeout(400); } };
  const shot = async (nom) => { await ajuster(); await p.evaluate(() => window.scrollTo(0, 0)); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); };

  await shot('code-1-sans-logo');
  await p.click('[data-cv-act="logo"]');
  await p.waitForSelector('.cv-media', { timeout: 60000 }); await p.waitForTimeout(1500);
  await shot('code-2-choisir-logo');
  await p.click('[data-cv-media="12"]');
  await p.waitForSelector('.cvc-logo', { timeout: 20000 }); await p.waitForTimeout(1500);
  await shot('code-3-couleur-webshop');
  await p.click('[data-cv-o="recto"][data-v="papier"]'); await p.click('[data-cv-o="qr"][data-v="maps"]'); await p.click('[data-cv-o="lang"][data-v="nl"]');
  await p.waitForTimeout(800);
  await shot('code-4-papier-maps-nl');
  await p.click('[data-cv-o="recto"][data-v="couleur"]'); await p.click('[data-cv-o="qr"][data-v="webshop"]'); await p.click('[data-cv-o="lang"][data-v="fr"]');

  // Les deux impressions, dans la fenêtre que la page ouvre (print() neutralisé : rien ne sort).
  await p.evaluate(() => { const o = window.open; window.open = function (...a) { const w = o.apply(window, a); if (w) { w.print = () => {}; } return w; }; });
  for (const [sorte, nom] of [['planche', 'code-5-planche-a4'], ['imprimeur', 'code-6-pdf-imprimeur']]) {
    const [w] = await Promise.all([ctx.waitForEvent('page'), p.click(`[data-cv-print="${sorte}"]`)]);
    await w.setViewportSize({ width: 900, height: 1200 });
    await w.waitForTimeout(1000); await w.evaluate(() => document.fonts.ready); await w.waitForTimeout(1500);
    await w.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom);
    await w.pdf({ path: path.join(require('os').tmpdir(), nom + '.pdf'), preferCSSPageSize: true, printBackground: true }).catch(() => {});
    await w.close();
  }
  await shot('code-7-note-impression');
  console.log('écrit au banc :', JSON.stringify(banc.ecrits), '· erreurs de page :', err.length ? err.join(' | ') : 'aucune');
  await b.close();
})();
