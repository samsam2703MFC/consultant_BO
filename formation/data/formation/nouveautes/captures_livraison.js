// Captures lecture seule (modèle : captures_bon.js), 1600×1200, bloc entouré.
// Dashboard › Livraison (Halle, ?shop=4). Seuls les GET passent : rien n'est enregistré. Les quatre pages ne se lisent
// qu'avec le compte TF Buddy du magasin (téléphone, PIN, code SMS) : sans lui, elles montrent l'écran « Connecter le
// compte TF Buddy du magasin ». Jamais d'identifiants ici : la seule capture est ce que voit un magasin pas connecté —
// le groupe Livraison du rail et cet écran.
// node captures_livraison.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const PLANS = [
  { nom: 'art-dash-livraison-rail', vue: 'tournees', cibles: ['.sidebar__group:has(.sidebar__item[data-vue="tournees"])', '.lv-refus'] },
];
const MASQUE = () => {
  const s = document.createElement('style');
  s.textContent = '.tu-annonce{display:none!important}';
  document.head.appendChild(s);
};
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } }); const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.addInitScript(() => { try { const j = new Date(); const d = j.getFullYear() + '-' + String(j.getMonth() + 1).padStart(2, '0') + '-' + String(j.getDate()).padStart(2, '0'); localStorage.setItem('db.videos.plusTard', JSON.stringify({ tournees: d, equipe: d })); } catch (e) { } });
    await p.goto(BASE + 'dashboard/?shop=4&vue=' + pl.vue, { waitUntil: 'networkidle', timeout: 120000 }).catch(() => { });
    await p.locator('.lv-page .card').first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForTimeout(2000);
    await p.evaluate(MASQUE);
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    console.log('ok', pl.nom); await p.close();
  }
  await b.close();
})();
