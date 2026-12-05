// Captures lecture seule (modèle : captures_caisse.js), 1600×1200, bloc entouré.
// Dashboard › La journée › Production (Halle, ?shop=4). Seuls les GET passent : rien n'est écrit, ni au cockpit ni dans TF Buddy.
// Paramètres, Plan de production, Clôture et Fours : l'application /production dans son cadre (lue sans connexion).
// Modèle de la semaine et Retours : sans le compte TF Buddy du magasin, l'écran dit de le connecter (c'est ce qui est capturé).
// Aucun nom de personne dans le haut de ces pages (les opérateurs des Fours sont des postes : « Boulanger », « Pâtissier »).
// node captures_production.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const PLANS = [
  { nom: 'art-dash-production-plan', pf: 'plan', cibles: ['.sidebar__item[data-vue="production"]', '.db-pf-tabs', '.db-pf-cadre'] },
  { nom: 'art-dash-production-modele', pf: 'modele', cibles: ['.db-pf-tabs [data-pfpage="modele"]', '.ptf-module'] },
  { nom: 'art-dash-production-retours', pf: 'retours', cibles: ['.db-pf-tabs [data-pfpage="retours"]', '.ptf-module'] },
  { nom: 'art-dash-production-cloture', pf: 'cloture', cibles: ['.db-pf-tabs [data-pfpage="cloture"]', '.db-pf-cadre'] },
  { nom: 'art-dash-production-fours', pf: 'fours', cibles: ['.db-pf-tabs [data-pfpage="fours"]', '.db-pf-cadre'] },
];
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } }); const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.goto(BASE + 'dashboard/?shop=4&vue=production&pf=' + pl.pf, { waitUntil: 'networkidle', timeout: 120000 }).catch(() => { });
    const tfb = pl.pf === 'modele' || pl.pf === 'retours';
    if (tfb) {
      await p.locator('.ptf-module').first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'page pas lue'));
      await p.waitForFunction(() => !/Lecture .* dans TF Buddy…|Lecture du registre/.test((document.querySelector('.ptf-module') || {}).textContent || ''), null, { timeout: 60000 }).catch(() => console.log(pl.nom, 'lecture longue'));
    } else {
      await p.locator('.db-pf-cadre').first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'cadre absent'));
      await p.waitForFunction(() => { const f = document.querySelector('.db-pf-cadre'); const d = f && f.contentDocument; return !!(d && d.querySelector('.pf-intro')); }, null, { timeout: 90000 }).catch(() => console.log(pl.nom, 'application pas lue'));
    }
    await p.waitForTimeout(2500);
    // La bulle des vidéos d'instruction (elle nomme une autre page) est cachée.
    await p.evaluate(() => { const s = document.createElement('style'); s.textContent = '.tu-annonce{display:none!important}'; document.head.appendChild(s); });
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = el.tagName === 'IFRAME' ? '-4px' : '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    console.log('ok', pl.nom);
    await p.close();
  }
  await b.close();
})();
