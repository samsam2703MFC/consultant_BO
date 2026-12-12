// Captures lecture seule (modèle : captures_assistance_reglages_offres.js), 1600×1200, bloc entouré.
// Thème 26 : le Formateur de Trooper — la tablette du magasin (Manuel › Manuel opératoire, un article ouvert, la demande
// du PIN), le catalogue des manuels (Médiathèque, la connexion de l'ERP dans sa bulle) et le lecteur des vidéos du
// dashboard (?shop=4). SEULES les requêtes GET passent (toute autre méthode est coupée, partout) : rien n'est écrit, aucun
// PIN ni identifiant n'est saisi ; les clics n'ouvrent que la bulle du Formateur, un onglet ou le lecteur.
// node captures_formateur.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const TAB = BASE + 'formation/sop/tablette.html';
const ARTICLE = 'art-photos-qualite';   // un article publié du Manuel opératoire (accès « tous »)
const clic = s => async p => { await p.locator(s).first().click(); await p.waitForTimeout(2500); };
const suite = (...f) => async p => { for (const x of f) { await x(p); } };
const manuelOperatoire = suite(clic('[data-onglet="manuel"]'), clic('[data-mansous="ma"]'));
const PLANS = [
  { nom: 'art-formateur-tablette-liste', url: TAB, avant: manuelOperatoire, attendre: '.trf-ag', cibles: ['.tb-sousman [data-mansous="ma"]', '.trf-ag'] },
  { nom: 'art-formateur-tablette-article', url: TAB + '?sop=' + ARTICLE, attendre: '.trf-ag', cibles: ['.trf-ag'] },
  { nom: 'art-formateur-tablette-pin', url: TAB + '?sop=' + ARTICLE, attendre: '.trf-sc', avant: clic('.trf-ag .trf-por'), apres: '.trf-cx', cibles: ['.trf-sc'] },
  { nom: 'art-formateur-mediatheque', url: BASE + 'formation/catalogue/#/videos', attendre: '.trf-ag', cibles: ['.trf-ag'] },
  { nom: 'art-formateur-mediatheque-connexion', url: BASE + 'formation/catalogue/#/videos', attendre: '.trf-sc', avant: clic('.trf-ag .trf-por'), apres: '.trf-cx', cibles: ['.trf-sc'] },
  { nom: 'art-formateur-lecteur', url: BASE + 'dashboard/?shop=4&vue=semaine', attendre: '.tu-trf .trf-ag', dashboard: true,
    avant: async p => { await p.locator('.tu-carre').first().click(); await p.waitForTimeout(4000); await p.evaluate(() => { const v = document.querySelector('.tu-video'); if (v) { v.pause(); v.currentTime = 8; } }); await p.waitForTimeout(2000); },
    cibles: ['.tu-trf'] },
];
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } });
  const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE', hasTouch: true });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  // Lecture seule : seules les lectures (GET, HEAD) partent, vers l'API comme ailleurs (fallback : garde.js passe par la règle du dessus).
  await ctx.route('**/*', r => ['GET', 'HEAD'].includes(r.request().method()) ? r.fallback() : (console.log('bloqué', r.request().method(), r.request().url()), r.abort()));
  // La tablette part de zéro : français, sans jeton d'appareil (la bulle demande alors le PIN), bulle du Formateur pas fermée.
  await ctx.addInitScript(() => { try { localStorage.removeItem('foLangue'); localStorage.removeItem('foManSous'); localStorage.removeItem('foTablette'); sessionStorage.clear(); } catch (e) { } });
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    if (pl.dashboard) {
      // L'annonce d'une nouvelle vidéo : rangée pour la journée (« Plus tard »), sur l'appareil seulement.
      await p.addInitScript(() => { try { const j = new Date(); const d = j.getFullYear() + '-' + String(j.getMonth() + 1).padStart(2, '0') + '-' + String(j.getDate()).padStart(2, '0'); const o = {}; ['equipe-horaires'].forEach(k => { o[k] = d; }); localStorage.setItem('db.videos.plusTard', JSON.stringify(o)); } catch (e) { } });
    }
    await p.goto(pl.url, { waitUntil: 'networkidle', timeout: 120000 }).catch(() => { });
    await p.waitForTimeout(4000);
    // Derrière le lecteur, la page du magasin : floutée (aucun nom de personne lisible à côté de la fenêtre).
    if (pl.dashboard) { await p.addStyleTag({ content: '.tu-annonce{display:none!important} body > :not(.tu-voile){filter:blur(6px)!important}' }); }
    if (pl.avant) { await pl.avant(p).catch(e => console.log(pl.nom, 'geste impossible', e.message.slice(0, 160))); }
    await p.locator(pl.attendre).first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'attendu absent', pl.attendre));
    if (pl.apres) { await p.locator(pl.apres).first().waitFor({ state: 'visible', timeout: 30000 }).catch(() => console.log(pl.nom, 'après le geste : absent', pl.apres)); }
    await p.waitForTimeout(1500);
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    const cible = pl.cibles[pl.cibles.length - 1];
    console.log('ok', pl.nom, (await p.locator(cible).first().innerText().catch(() => '')).slice(0, 600).replace(/\s+/g, ' '));
    await p.close();
  }
  await b.close();
})();
