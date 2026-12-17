// Captures lecture seule (modèle : captures_reseaux.js), 1600×1200, bloc entouré en bordeaux.
// Thème 28 (Marketing › Cartes de visite) et thème 29 (Paramètres › Mails et automatisations), dashboard de Halle (?shop=4).
// Seuls les GET passent : rien n'est écrit (ni logo, ni choix de carte, ni réglage d'envoi). Les clics ne changent que
// l'écran (Recto, QR, Langue : des choix d'impression ; aucune impression lancée).
// Mails et automatisations se règle boîte ouverte sur l'appareil, avec son mot de passe : seule la porte se capture.
// node captures_cartes_mails.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/dashboard/?shop=4&vue=';
const clic = async (p, sel, texte) => { const l = texte ? p.locator(sel, { hasText: texte }).first() : p.locator(sel).first(); await l.click(); await p.waitForTimeout(1500); };
const PLANS = [
  { nom: 'art-dash-cartes-page', vue: 'cartes', attendre: '.cv-bloc', cibles: ['.sidebar__item[data-vue="cartes"]', '.cv-bloc'] },
  { nom: 'art-dash-cartes-faces', vue: 'cartes', attendre: '.cv-bloc', cibles: ['.cv-gauche'] },
  { nom: 'art-dash-cartes-choix', vue: 'cartes', attendre: '.cv-bloc', defiler: '.cv-opts', cibles: ['.cv-opts'] },
  { nom: 'art-dash-cartes-papier', vue: 'cartes', attendre: '.cv-bloc', gestes: async p => { await clic(p, '[data-cv-o="recto"][data-v="papier"]'); await clic(p, '[data-cv-o="qr"][data-v="maps"]'); await clic(p, '[data-cv-o="lang"][data-v="nl"]'); }, cibles: ['.cv-faces', '.cv-opts .cv-opt >> nth=0', '.cv-opts .cv-opt >> nth=1', '.cv-opts .cv-opt >> nth=2'] },
  { nom: 'art-dash-cartes-lignes', vue: 'cartes', attendre: '.cv-bloc', defiler: '.cv-lg', cibles: ['.cv-opt:has(.cv-lg)', '.cv-acts'] },
  { nom: 'art-dash-cartes-pied', vue: 'cartes', attendre: '.cv-bloc', defiler: '.cv-pied', cibles: ['.cv-pied', '.cv-etat'] },
  { nom: 'art-dash-mails-porte', vue: 'mails', attendre: '.au-racine > *', cibles: ['.sidebar__item[data-vue="mails"]', '.au-racine'] },
];
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'] });
  const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.goto(BASE + pl.vue, { waitUntil: 'domcontentloaded', timeout: 120000 }).catch(() => { });
    await p.locator(pl.attendre).first().waitFor({ state: 'visible', timeout: 90000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForTimeout(5000);
    await p.addStyleTag({ content: '.tu-annonce{display:none!important}' });
    if (pl.gestes) { try { await pl.gestes(p); } catch (e) { console.log(pl.nom, 'geste impossible', e.message.slice(0, 160)); } }
    if (pl.defiler) { await p.locator(pl.defiler).first().evaluate(el => el.scrollIntoView({ block: 'center' })).catch(() => console.log(pl.nom, 'rien à défiler')); await p.waitForTimeout(600); }
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    const cible = pl.cibles[pl.cibles.length - 1];
    console.log('ok', pl.nom, (await p.locator(cible).first().innerText().catch(() => '')).slice(0, 1500).replace(/\s+/g, ' '));
    await p.close();
  }
  await b.close();
})();
