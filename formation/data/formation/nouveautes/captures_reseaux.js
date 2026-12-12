// Captures lecture seule (modèle : captures_assistance_reglages_offres.js), 1600×1200, bloc entouré.
// Thème 27 (Réseaux sociaux et le community manager), dashboard de Halle (?shop=4). Seuls les GET passent : rien n'est
// écrit au cockpit, au Marketing ni chez Troop. Les clics n'ouvrent qu'un onglet, les posts prêts (écran des produits,
// GET …/posts/produits) ou le brief (GET …/posts, …/posts/produits, …/posts/briefs) ; aucun « Créer les posts »,
// « Proposer », « Programmer », « Enregistrer » ni question à l'agent (des POST).
// Pas capturés, parce qu'ils demandent un POST pour s'afficher : l'espace Réseaux sociaux (le cadre du Marketing s'ouvre
// par POST /dashboard/social/ouvrir), les posts prêts (POST …/posts/prets), le calendrier et le tiroir (après eux), les
// affiches et « En faire un post » (une question à l'agent, puis POST …/affiche).
// Aucun nom de client ni d'employé à l'écran sur ces pages.
// node captures_reseaux.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const clic = async (p, sel, texte) => { const l = texte ? p.locator(sel, { hasText: texte }).first() : p.locator(sel).first(); await l.click(); await p.waitForTimeout(1200); };
const attendreSans = (p, re) => p.waitForFunction(r => !new RegExp(r).test(document.body.textContent || ''), re, { timeout: 120000 }).catch(() => console.log('lecture longue', re));
const aFaire = async p => { await clic(p, '[data-iaong="af"]'); };
const prets = async p => { await aFaire(p); await clic(p, 'button', 'Préparer mes posts'); await attendreSans(p, 'Je lis la gamme en cours'); await p.waitForTimeout(2500); };
const brief = async p => { await prets(p); await clic(p, '[data-iabouvrir]'); await attendreSans(p, 'Je lis le calendrier du magasin'); await p.waitForTimeout(1500); };
const PLANS = [
  { nom: 'art-dash-reseaux-agent', gestes: aFaire, cibles: ['.ag-m', '.tq-r'] },
  { nom: 'art-dash-reseaux-produits', gestes: prets, cibles: ['.ipv'] },
  { nom: 'art-dash-reseaux-mises', gestes: prets, defiler: '.ipv-src:has(.ipv-mps)', debut: true, cibles: ['.ipv-src:has(.ipv-mps)', '.ipv-var'] },
  { nom: 'art-dash-reseaux-modeles', gestes: brief, cibles: ['.iab'] },
  { nom: 'art-dash-reseaux-promo', gestes: async p => {
    await brief(p); await clic(p, '[data-iabquestions]');
    await clic(p, '[data-iabrep="but"][data-v="vendre"]');
    await clic(p, '[data-iabsrc]', 'Noël'); await clic(p, '[data-iabprodok]');
    await clic(p, '[data-iabrep="prix"][data-v="1"]');
  }, cibles: ['.iab-q'] },
  { nom: 'art-dash-reseaux-brief', gestes: async p => { await brief(p); await clic(p, '[data-iabchoix]', 'La gamme du moment'); await clic(p, '[data-iabdepuis]'); }, cibles: ['.iab'] },
  { nom: 'art-dash-reseaux-budget', gestes: async p => { await aFaire(p); await p.locator('.ag-m .jb').first().hover(); await p.waitForTimeout(900); }, cibles: ['.ag-m .jb'] },
];
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } });
  const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    // ?vue=social mène à Assistant IA › Community manager › Réseaux sociaux (iaRxPlacer)
    await p.goto(BASE + 'dashboard/?shop=4&vue=social', { waitUntil: 'domcontentloaded', timeout: 120000 }).catch(() => { });
    await p.locator('[data-iaong="af"]').first().waitFor({ state: 'visible', timeout: 90000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForTimeout(4000);
    await p.addStyleTag({ content: '.tu-annonce{display:none!important}' });
    try { await pl.gestes(p); } catch (e) { console.log(pl.nom, 'geste impossible', e.message.slice(0, 160)); }
    if (pl.defiler) { await p.locator(pl.defiler).first().evaluate((el, d) => { el.scrollIntoView({ block: d ? 'start' : 'center' }); if (d) { window.scrollBy(0, -12); } }, !!pl.debut).catch(() => console.log(pl.nom, 'rien à défiler')); }
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    const cible = pl.cibles[pl.cibles.length - 1];
    console.log('ok', pl.nom, (await p.locator(cible).first().innerText().catch(() => '')).slice(0, 1200).replace(/\s+/g, ' '));
    await p.close();
  }
  await b.close();
})();
