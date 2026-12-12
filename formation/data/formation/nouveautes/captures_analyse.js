// Captures lecture seule (modèle : captures_assistance_reglages_offres.js), 1600×1200, bloc entouré.
// Thème 25 (Vendre › Analyse : le Jour, Tous les produits, l'export PDF), dashboard de Halle (?shop=4).
// Seuls les GET passent : rien n'est écrit dans TF Buddy ni au cockpit. Les clics ne font qu'ouvrir une page de
// l'Analyse (un produit, une famille) ou l'aperçu du PDF (« Exporter en PDF » : GET /dashboard/analyse/document).
// L'aperçu du PDF : le Chromium sans écran ne dessine pas un PDF dans un cadre ; la photo montre dans la même fenêtre la
// page HTML du même document (&format=html, la même route GET, composée par daDocumentHtml).
// La page ne montre ni client ni employé (des produits, des familles, des chiffres) : rien à flouter.
// node captures_analyse.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const JOUR = '2026-12-11', MOIS = '2026-11-01';
const PLANS = [
  { nom: 'art-dash-analyse-entree', q: 'vue=analyse&per=sem13&a=' + JOUR, attendre: '.an-res', cibles: ['.sidebar__item[data-vue="analyse"]', '.an-barre'] },
  { nom: 'art-dash-analyse-classements', q: 'vue=analyse&per=sem13&a=' + JOUR, attendre: '.an-res', defiler: '.an-g2--top', cibles: ['.an-g2--top'] },
  { nom: 'art-dash-analyse-jour', q: 'vue=analyse&per=jour&a=' + JOUR + '&an=tous', attendre: '.an-frise', defiler: '.an-frise', cibles: ['.an-frise'] },
  { nom: 'art-dash-analyse-tous', q: 'vue=analyse&per=mois&a=' + MOIS + '&an=tous', attendre: '.an-tp', defiler: '.an-tp-h', bloc: 'start', cibles: ['.an-tp-h', '.an-defile'] },
  { nom: 'art-dash-analyse-produit', q: 'vue=analyse&per=sem13&a=' + JOUR, attendre: '.an-res', clic: '.an-t--top tr[data-pid]', apresClic: '.an-qs', cibles: ['.an-titre', '.an-qs'] },
  { nom: 'art-dash-analyse-famille', q: 'vue=analyse&per=sem13&a=' + JOUR, attendre: '.an-res', clic: '.an-fam', apresClic: '.an-qs', cibles: ['.an-titre', '.an-res'] },
  { nom: 'art-dash-analyse-pdf', q: 'vue=analyse&per=mois&a=' + MOIS + '&an=tous', attendre: '.an-tp', clic: '[data-pdf="1"]', apresClic: '.doc-modale', attendreDoc: true, html: true, cibles: ['.doc-modale'] },
];
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } });
  const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.goto(BASE + 'dashboard/?shop=4&' + pl.q, { waitUntil: 'domcontentloaded', timeout: 120000 }).catch(() => { });
    await p.locator(pl.attendre).first().waitFor({ state: 'visible', timeout: 120000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForFunction(() => !/Lecture de la période…|lecture…/.test(document.querySelector('.an-racine')?.textContent || ''), null, { timeout: 120000 }).catch(() => console.log(pl.nom, 'lecture longue'));
    await p.waitForTimeout(4000);
    await p.addStyleTag({ content: '.tu-annonce{display:none!important}' });
    if (pl.clic) {
      for (const c of [].concat(pl.clic)) { await p.locator(c).first().click().catch(e => console.log(pl.nom, 'clic impossible', e.message.slice(0, 120))); await p.waitForTimeout(1500); }
      if (pl.apresClic) { await p.locator(pl.apresClic).first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'après clic absent')); }
      if (pl.attendreDoc) { await p.waitForFunction(() => !/Le document se compose…/.test(document.querySelector('.doc-modale')?.textContent || ''), null, { timeout: 120000 }).catch(() => console.log(pl.nom, 'document long')); }
      await p.waitForFunction(() => !/lecture…/.test(document.querySelector('.an-racine')?.textContent || ''), null, { timeout: 90000 }).catch(() => console.log(pl.nom, 'lecture longue après clic'));
      if (pl.html) {
        await p.evaluate(() => { const f = document.querySelector('.doc-cadre'); const u = new URL('../api/cockpit/dashboard/analyse/document', location.href); u.search = 'shop=4&du=2026-11-01&au=2026-11-30&prec=2026-10-01&format=html'; f.src = u.toString(); });
        await p.waitForTimeout(15000);
      }
      await p.waitForTimeout(3000);
      await p.evaluate(() => window.scrollTo(0, 0));
    }
    if (pl.defiler) { await p.locator(pl.defiler).first().evaluate((el, bl) => { el.scrollIntoView({ block: bl }); if (bl === 'start') { window.scrollBy(0, -40); } }, pl.bloc || 'center').catch(() => console.log(pl.nom, 'rien à défiler')); }
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    const cible = pl.cibles[pl.cibles.length - 1];
    console.log('ok', pl.nom, (await p.locator(cible).first().innerText().catch(() => '')).slice(0, 1500).replace(/\s+/g, ' '));
    await p.close();
  }
  await b.close();
})();
