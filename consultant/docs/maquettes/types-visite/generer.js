/* Captures « après réel » de Types de visite : l'onglet « Types de visite » de #/franchises (reel-types.png) et l'étape 2
 * de « Créer une visite » (reel-etape2-visio.png), avec les vrais fichiers de ce dépôt.
 * HORS LIGNE POUR L'API : aucune requête /api/ ne part. Le HTML et les fichiers statiques du cockpit se lisent en http sur
 * l'application en ligne ; nos suivi-vals.js, suivi-tpl.js et app.css sont servis à leur place, et la garde (garde.js : https,
 * connexion du siège) est remplacée par une doublure locale. Toute requête /api/ reçoit une réponse locale : /visites/cadre
 * est bâti par defauts.php avec les types et profils livrés par le code (un type « au choix », un « visio » ajoutés) ; le tableau
 * (/suivi/tableau) et /acces/moi sont réduits à ce que l'écran lit, avec des magasins et des consultants de remplacement
 * (« Magasin A »…) ; tout autre GET rend {} ; tout appel autre que GET rend {"ok":true}.
 * Régénérer : node consultant/docs/maquettes/types-visite/generer.js   (php requis ; l'application en ligne ne sert que du statique) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../');
const BASE = process.env.COCKPIT_URL || 'http://185.180.206.46/consulant_bo/';
const DEF = JSON.parse(execFileSync('php', [OUT + 'defauts.php']).toString());
// Un type « au choix » (la régulière) et un « visio » (le bilan : annoncé d'office), comme sur la maquette.
const TYPES = DEF.types.map(t => Object.assign({}, t, t.code === 'reguliere' ? { mode: 'au_choix' } : {}, t.code === 'bilan' ? { mode: 'visio', rapportAuto: true } : {}));
const CADRE = { mois: '2026-12', types: TYPES, cadre: [], attendu: [], profils: DEF.profils, consultants: [], magasins: [], modulesStandard: DEF.modulesStandard };
const COURTS = TYPES.map(t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil, profilNom: t.profilNom, actif: t.actif, dynamique: t.dynamique, annoncee: t.annoncee, mode: t.mode, rapportAuto: t.rapportAuto, points: t.points, nbTaches: t.nbTaches }));
const franchise = (id, court, feu, resp) => ({ id: String(id), court, feu, motifs: [], due: null, responsable: resp, responsableId: 'c1', langue: 'fr', langueNom: 'Français',
  derniere: { id: id * 10, le: '2026-11-18', typeNom: 'Régulière', checklist: { ok: 20, total: 23 } }, rapport: null,
  points: { n: id === 2 ? 2 : 0, p0: 0, attente: 0, retard: 0, escalade: 0 }, prochaine: null, cadre: { faites: 1, attendu: 1, planifiees: 0 }, scoring: null });
const TABLEAU = { lu: '2026-12-09 10:00', aujourdhui: '2026-12-09', semaine: { du: '2026-12-07', au: '2026-12-13', decalage: 0 }, consultant: '',
  consultants: [{ id: 'c1', nom: 'Consultant A', email: null }], types: COURTS, delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 },
  cartes: { preparer: [], tablette: [], adapter: [], envoye: [] },
  kpis: { visitesSemaine: 0, aPreparer: 0, surTablette: 0, aAdapter: 0, urgent: 0, urgentTxt: null, envoyesMois: 0, lusMois: 0, points: 0, p0: 0, retard: 0, corrections: 0 },
  franchises: [franchise(1, 'Magasin A', 'vert', 'Consultant A'), franchise(2, 'Magasin B', 'orange', 'Consultant A'), franchise(3, 'Magasin C', 'vert', 'Consultant A')],
  points: [], corrections: [], nonSignees: [] };
const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
const json = (r, o) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(o) });
(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  const appels = [];
  await c.route('**/*', async r => {
    const u = r.request().url(), m = r.request().method();
    if (/\/api\//.test(u)) {
      appels.push(m + ' ' + u.replace(/^.*\/api\//, '/api/'));
      if (m !== 'GET') { return json(r, { ok: true }); }
      if (/\/visites\/cadre(\?|$)/.test(u)) { return json(r, CADRE); }
      if (/\/suivi\/tableau(\?|$)/.test(u)) { return json(r, TABLEAU); }
      if (/\/auth\/status(\?|$)/.test(u)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi(\?|$)/.test(u)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      return json(r, {});
    }
    if (/\/assets\/js\/garde\.js(\?|$)/.test(u)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const x = /\/assets\/(js\/suivi-tpl\.js|js\/suivi-vals\.js|css\/app\.css)(\?|$)/.exec(u);
    if (x) { return r.fulfill({ status: 200, contentType: x[1].endsWith('.css') ? 'text/css' : 'application/javascript', body: fs.readFileSync(R + (x[1].endsWith('.css') ? 'shared/public/assets/' : 'consultant/public/assets/') + x[1]) }); }
    if (m !== 'GET') { return r.abort(); }
    return r.continue();
  });
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror:', e.message));
  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  const clic = (re) => p.evaluate(s => { const e = [...document.querySelectorAll('button,a')].find(x => new RegExp(s, 'i').test(x.textContent.replace(/\s+/g, ' ').trim())); if (!e) { throw new Error('introuvable : ' + s); } e.click(); }, re);
  await p.waitForTimeout(3000);
  await p.waitForFunction(() => [...document.querySelectorAll('button')].some(e => /Types de visite/i.test(e.textContent)), null, { timeout: 30000 });
  // 1. L'onglet « Types de visite », un type choisi (le bilan, en visio).
  await clic('^Types de visite$');
  await p.waitForSelector('.sva-ty', { timeout: 30000 }); await p.waitForTimeout(600);
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-tab tbody tr')].find(e => /Bilan trimestriel/.test(e.textContent)).click()); await p.waitForTimeout(600);
  await p.screenshot({ path: OUT + 'reel-types.png' });
  await p.setViewportSize({ width: 1440, height: 1750 });
  // 2. Créer une visite : un magasin, puis l'étape 2 avec la régulière (au choix) en visio et un lien d'exemple.
  await clic('Créer une visite'); await p.waitForTimeout(500);
  await clic('Magasin A'); await p.waitForTimeout(600);
  await clic('^Visio'); await p.waitForTimeout(400);
  const lien = await p.$('input[placeholder*="http" i], input[type="url"]');
  if (lien) { await lien.fill('https://meet.google.com/abc-defg-hij'); }
  await p.waitForTimeout(400);
  await p.screenshot({ path: OUT + 'reel-etape2-visio.png' });
  console.log('appels /api/ (tous servis en local) :', appels.length);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
