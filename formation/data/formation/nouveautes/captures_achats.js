// Captures lecture seule (modèle : captures_bon.js), 1600×1200, bloc entouré.
// Dashboard › Achats (Halle, ?shop=4) : Matières, Commandes fournisseurs (En cours : le compte du magasin manque ;
// Nouvelle commande), Stock et inventaires › Inventaire, Réclamations › Produits (textes des réclamations floutés).
// Seuls les GET passent : rien n'est enregistré ni envoyé à TF Buddy.
// node captures_achats.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const PLANS = [
  { nom: 'art-dash-achats-matieres', url: 'vue=matieres&ao=matieres', pret: '.ach', cibles: ['.sidebar__item[data-vue="matieres"]', '.ach'] },
  { nom: 'art-dash-achats-cours', url: 'vue=cmdfour&ao=cours', pret: '.ach', cibles: ['.ach'] },
  { nom: 'art-dash-achats-nouvelle', url: 'vue=cmdfour&ao=nouvelle', pret: '.ach', cibles: ['.ach'] },
  { nom: 'art-dash-achats-inventaire', url: 'vue=stock&ao=inventaire', pret: '.ach', cibles: ['.ach'] },
  { nom: 'art-dash-achats-reclamations', url: 'vue=reclamation', pret: '.rc-bureau', cibles: ['.rc-bureau'] },
];
// Les noms des personnes (« Par », contacts, textes des réclamations) sont floutés.
const FLOU = () => {
  const s = document.createElement('style');
  s.textContent = '.tu-annonce{display:none!important}.rc-carte .tx,.rc-carte .rep,.ach-rc-x,.ach-rc-r{filter:blur(5px)}';
  document.head.appendChild(s);
};
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } }); const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.addInitScript(() => { try { const j = new Date(); const d = j.getFullYear() + '-' + String(j.getMonth() + 1).padStart(2, '0') + '-' + String(j.getDate()).padStart(2, '0'); localStorage.setItem('db.videos.plusTard', JSON.stringify({ matieres: d, cmdfour: d, stock: d, reclamation: d })); localStorage.setItem('db.rcMode', 'saisie'); } catch (e) { } });
    await p.goto(BASE + 'dashboard/?shop=4&' + pl.url, { waitUntil: 'networkidle', timeout: 120000 }).catch(() => { });
    await p.locator(pl.pret).first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForTimeout(6000);
    await p.evaluate(FLOU);
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    console.log('ok', pl.nom); await p.close();
  }
  await b.close();
})();
