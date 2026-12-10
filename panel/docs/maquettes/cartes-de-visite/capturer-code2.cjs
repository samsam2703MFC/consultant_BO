/* Cartes de visite, maquette 2 codée (10/12/2026, « Coder la maquette 2 ») : la vraie page (cartes.js) sur le vrai
 * dashboard, site assemblé servi en local. Les lectures GET partent vers le cockpit en ligne (lecture seule), sauf la carte :
 * le Marketing en ligne n'a pas encore …/business-card (v1.33, choix v1.34). Le banc la rend et GARDE les choix comme le
 * Marketing (un choix absent garde sa valeur), avec les vraies coordonnées de Gosselies (donnees.json), le vrai logo du
 * magasin (médiathèque, n° 12) et les vraies illustrations de la médiathèque. Rien n'est écrit en ligne.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/cartes-de-visite/capturer-code2.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', SHOP = 3;
const M = JSON.parse(fs.readFileSync(path.join(OUT, 'donnees.json'), 'utf8'));
const LOGO = { id: 12, url: 'http://185.180.206.46/marketing/uploads/media/202611/bdf1995d7c8e624fbb5fe616.png' };
const banc = { ancien: false, ecrits: [], illu: null,
  options: { color: 'primary', font: 'vank', illustrationMediaId: null, illustrationPlace: 'recto', lines: { name: true, phone: true, phone2: true, email: true, hours: true, web: true } } };
let medias = [];
function carte() {
  const data = {
    shop: { erpShopId: SHOP, name: M.nom, address: M.adresse, hours: M.horaires, hoursNl: null, phone: M.telephone, phone2: null, email: M.email,
      openingHoursFr: null, openingHoursNl: null, logoMediaId: LOGO.id, logoUrl: LOGO.url, qrUrl: M.webshop, mapsUrl: M.maps, missing: [], error: null },
    colors: { primary: '#8D1D2C', secondary: '#F5EFE4', accent: '#B0792A', ink: '#241C1A', rule: '#F2C9A0' } };
  if (!banc.ancien) { data.options = JSON.parse(JSON.stringify(banc.options)); data.illustration = banc.illu; }
  return { success: true, meta: {}, data };
}
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  // Les images du Marketing, avec l'en-tête CORS qu'exige un masque CSS (en ligne, elles sont sur le même hôte que le cockpit).
  await ctx.route('http://185.180.206.46/marketing/uploads/**', async r => {
    const res = await fetch(r.request().url(), { signal: AbortSignal.timeout(30000) });
    return r.fulfill({ status: res.status, headers: { 'content-type': res.headers.get('content-type') || 'image/png', 'access-control-allow-origin': '*' }, body: Buffer.from(await res.arrayBuffer()) });
  });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (pa === '/dashboard/catalogues/carte-visite') {
      if (m === 'PUT') {
        const corps = JSON.parse(r.request().postData() || '{}'); banc.ecrits.push(corps);
        if (corps.options) {
          const o = corps.options;
          banc.options = Object.assign({}, banc.options, o, { lines: Object.assign({}, banc.options.lines, o.lines || {}) });
          const x = medias.find(i => i.id === banc.options.illustrationMediaId);
          banc.illu = x ? { id: x.id, name: x.name, url: x.url } : null;
        }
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
  const ouvrir = async () => {
    await p.goto(`http://127.0.0.1:8098/dashboard/?shop=${SHOP}&vue=cartes`, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.waitForSelector('.cv-bloc', { timeout: 60000 }); await p.waitForTimeout(5000);
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  };
  const ajuster = async () => { for (let i = 0; i < 4; i++) { const need = await p.evaluate(() => { let t = 0;
      document.querySelectorAll('#db-rail, #db-rail *').forEach(e => { if (e.scrollHeight > e.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(e).overflowY)) { t = Math.max(t, e.scrollHeight - e.clientHeight); } });
      return Math.max(t ? Math.ceil(window.innerHeight + t + 8) : 0, document.documentElement.scrollHeight > window.innerHeight ? document.documentElement.scrollHeight : 0); });
    if (!need || need <= p.viewportSize().height) { break; } await p.setViewportSize({ width: 1440, height: need }); await p.waitForTimeout(400); } };
  const shot = async (nom) => { await ajuster(); await p.evaluate(() => window.scrollTo(0, 0)); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(700);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); };
  const enregistre = async () => { await p.waitForFunction(() => /Choix enregistrés/.test(document.querySelector('.cv-opts')?.textContent || ''), null, { timeout: 15000 }); await p.waitForTimeout(800); };

  await ouvrir();
  await shot('code2-1-par-defaut');
  await p.click('[data-cv-act="illu"]');
  await p.waitForSelector('[data-cv-illu]', { timeout: 60000 }); await p.waitForTimeout(1500);
  await shot('code2-2-choisir-illustration');
  await p.click('[data-cv-illu="11"]'); await enregistre();
  await shot('code2-3-motif-recto');
  await p.click('[data-cv-o="recto"][data-v="papier"]'); await p.click('[data-cv-g="couleur"][data-v="accent"]'); await p.click('[data-cv-g="police"][data-v="playwrite"]');
  await p.click('[data-cv-g="place"][data-v="verso"]'); await enregistre();
  await shot('code2-4-papier-accent-manuscrite-verso');
  await p.click('[data-cv-o="recto"][data-v="couleur"]'); await p.click('[data-cv-g="couleur"][data-v="ink"]'); await p.click('[data-cv-g="police"][data-v="gotham"]');
  await p.click('[data-cv-t="horaires"]'); await p.click('[data-cv-t="web"]'); await enregistre();
  await shot('code2-5-encre-gotham-lignes');
  await ouvrir();
  await shot('code2-6-relu-choix-gardes');
  banc.ancien = true;
  await ouvrir();
  await p.click('[data-cv-g="police"][data-v="playwrite"]'); await p.waitForTimeout(600);
  await shot('code2-7-marketing-ancien');
  console.log('écrit au banc :', JSON.stringify(banc.ecrits), '· erreurs de page :', err.length ? err.join(' | ') : 'aucune');
  await b.close();
})();
