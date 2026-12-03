// Captures lecture seule (modèle : captures_lecture_seule.js), 1600×1200, bloc entouré.
// Dashboard › Marketing › Bon de commande (Halle, ?shop=4). Seuls les GET passent : rien n'est enregistré, et l'aperçu
// (composé par le Marketing sur un POST) ne s'affiche pas — il est masqué sur les captures.
// node captures_bon.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const clic = s => async p => { await p.locator(s).first().click(); await p.waitForTimeout(1500); };
const suite = (...f) => async p => { for (const x of f) { await x(p); } };
const CAT = '.bdcp-cat:has-text("BÛCHES"), .bdcp-cat:has-text("Bûches")';
const PLANS = [
  { nom: 'art-dash-bon-page', cibles: ['.sidebar__item[data-vue="bon"]', '.bdcp-gauche .bdcp-card'], vue: ['.sidebar__item[data-vue="bon"]', 'center'] },
  { nom: 'art-dash-bon-produits', avant: suite(clic(CAT), clic('.bdcp-prod tr:not(.cat) [data-b="prod"]')), cibles: ['.bdcp-gauche .bdcp-card'], top: true },
  { nom: 'art-dash-bon-retrait', avant: suite(clic('[data-b="slotAjout"]'), clic('[data-b="dlAjout"]'), clic('[data-b="dv"]')), cibles: ['.bdcp-gauche .bdcp-card:nth-of-type(2)'], vue: ['.bdcp-gauche .bdcp-card:nth-of-type(2)', 'start'] },
  { nom: 'art-dash-bon-enregistrer', avant: suite(clic('[data-b="enregistrer"]')), cibles: ['.bdcp-gauche .cm-msg', '.bdcp-pied'], vue: ['.bdcp-pied', 'end'] },
];
const MASQUE = () => {
  const s = document.createElement('style');
  s.textContent = '.bdcp-ap{visibility:hidden!important}.tu-annonce{display:none!important}';
  document.head.appendChild(s);
};
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } }); const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.addInitScript(() => { try { const j = new Date(); const d = j.getFullYear() + '-' + String(j.getMonth() + 1).padStart(2, '0') + '-' + String(j.getDate()).padStart(2, '0'); localStorage.setItem('db.videos.plusTard', JSON.stringify({ bon: d, catalogue: d })); } catch (e) { } });
    await p.goto(BASE + 'dashboard/?shop=4&vue=bon', { waitUntil: 'networkidle', timeout: 120000 }).catch(() => { });
    await p.locator('.bdcp-gauche').first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForTimeout(2000);
    await p.evaluate(MASQUE);
    if (pl.avant) { await pl.avant(p); }
        for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    // La page défile (dans son conteneur) jusqu'au bloc ; le rail reste en place ; puis la capture de l'écran tel quel.
    if (pl.vue) { await p.locator(pl.vue[0]).first().evaluate((el, b) => { el.scrollIntoView({ block: b }); }, pl.vue[1]); await p.waitForTimeout(800); }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    console.log('ok', pl.nom); await p.close();
  }
  await b.close();
})();
