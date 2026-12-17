/* Lot 2 « Formulaires dans TF Buddy » : captures RÉELLES des écrans codés (reel-types.png, reel-controles.png), à comparer aux
 * maquettes apres-types.png et apres-controles.png (generer.js).
 * TOUT EST LOCAL : aucune requête ne quitte la machine. Le cockpit est ouvert à une adresse fictive (http://cockpit.local/consulant_bo/)
 * dont chaque fichier est lu dans ce dépôt, comme le site assemblé (shared/bin/assembler_public.php : le premier dossier public des
 * domaines qui a le fichier) ; la garde (garde.js : https, connexion) est doublée ; toute autre adresse est refusée.
 * L'API est simulée, ses réponses ont la forme exacte du contrat (shared/docs/contrat-api.md, les routes du lot 2) :
 *   GET /visites/cadre        — les types livrés (../defauts.php), chacun à liste fixe avec `tfbChecklistId`, `formulaire` [{tache,
 *                               module, nom}] et sa checklist résolue (points avec `tfb` et `introuvable`), comme après le passage ;
 *   GET /visites/controles    — {controles: [{tache, ref, nom, nomNl, module, moduleNom, magasin, photo, photoRequise, reponse, choix,
 *                               min, max, unite, score, poids, types, introuvable}], lu}, triés par module puis par nom ;
 *   GET /visites/taches-tfb   — {taches: [{tache, nom, nomNl, actif, photoRequise, sousCategorie, frequence, magasin, dejaDans}], q, type},
 *                               cherchées dans le même catalogue que ci-dessus ;
 *   toute écriture rend {ok: true} (la capture n'en fait pas).
 * Sont des EXEMPLES, comme sur la maquette : les numéros TF Buddy (checklist 212, tâches 4806…, la tâche du magasin 3920), le
 * réglage « nombre · °C · 0 à 4 » du frigo, la tâche introuvable (« Dégustation de galettes », 3921), la sous-catégorie et la
 * fréquence de la tâche du magasin, les magasins (« Magasin A ») et le consultant. Les tâches du magasin nommées sont réelles
 * (checklist « 1.2.03 · Période de Fêtes », consultant/bin/checklist_periode_fetes.php).
 * Le geste capturé : Types de visite › Régulière, « comptoir » tapé dans « Ajouter un contrôle », la photo des bons de commande
 * ajoutée (elle va dans Visuel, son module), puis le frigo ouvert ; ensuite l'onglet Contrôles.
 * Régénérer : node consultant/docs/maquettes/types-visite/lot2/reel.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../defauts.php')]).toString());
const norme = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
const photoDe = p => p.photo ? (p.photoExigee ? 'obligatoire' : 'facultative') : 'aucune';

// Les tâches TF Buddy des contrôles : une par référence, numérotées dans l'ordre (le frigo de la Régulière reçoit 4812).
const FIXES = DEF.types.filter(t => !t.dynamique);
const ID = {}, TACHE = {}, MODNOM = {};
let suivant = 4806;
FIXES.forEach(t => t.checklist.forEach(m => { if (!MODNOM[m.id]) { MODNOM[m.id] = m.nom; }
  m.points.forEach(p => { if (ID[p.ref]) { return; } ID[p.ref] = suivant++;
    const frigo = p.ref === 'frigo';
    TACHE[ID[p.ref]] = { tache: ID[p.ref], ref: p.ref, nom: p.libelle, nomNl: p.libelle_nl || null, module: m.id, moduleNom: null, magasin: false,
      photo: photoDe(p), photoRequise: false, reponse: frigo ? 'nombre' : p.type, choix: p.choix || [], min: frigo ? 0 : null, max: frigo ? 4 : null,
      unite: frigo ? '°C' : null, score: frigo ? true : p.score, poids: p.poids || 1, types: [], introuvable: false }; }); }));
// Deux tâches du magasin gardées par le cockpit (con_controle) : la photo des bons de commande (dans aucun type pour l'instant),
// et une tâche introuvable chez TF Buddy.
TACHE[3920] = { tache: 3920, ref: 't3920', nom: 'Photo des bons de commande imprimés sur le comptoir', nomNl: null, module: 'visuel', moduleNom: null, magasin: true,
  photo: 'obligatoire', photoRequise: true, reponse: 'aucune', choix: [], min: null, max: null, unite: null, score: false, poids: 1, types: [], introuvable: false };
TACHE[3921] = { tache: 3921, ref: 't3921', nom: 'Dégustation de galettes', nomNl: null, module: 'visuel', moduleNom: null, magasin: true,
  photo: 'obligatoire', photoRequise: false, reponse: 'aucune', choix: [], min: null, max: null, unite: null, score: false, poids: 1, types: [], introuvable: true };
Object.values(TACHE).forEach(c => { c.moduleNom = MODNOM[c.module] || c.module; });

// Le cadre : chaque type à liste fixe a son formulaire écrit dans TF Buddy, et sa checklist résolue d'après les tâches.
const point = (c) => Object.assign({ ref: c.ref, libelle: c.nom, photo: c.photo !== 'aucune', pct: c.reponse === 'pct', type: c.reponse, score: c.reponse !== 'aucune' && c.reponse !== 'texte' && c.score, poids: c.poids },
  c.reponse === 'nombre' ? { min: c.min, max: c.max, unite: c.unite } : {}, c.nomNl ? { libelle_nl: c.nomNl } : {}, { photoExigee: c.photo === 'obligatoire', tfb: c.tache, introuvable: c.introuvable });
let cl = 212;
const TYPES = DEF.types.map(t => {
  const o = Object.assign({}, t, t.code === 'reguliere' ? { mode: 'au_choix' } : {});
  if (t.dynamique) { return Object.assign(o, { tfbChecklistId: null, formulaire: [] }); }
  o.formulaire = []; o.tfbChecklistId = cl++;
  o.checklist = t.checklist.map(m => ({ id: m.id, nom: m.nom, nom_nl: m.nom_nl, points: m.points.map(p => { const c = TACHE[ID[p.ref]];
    o.formulaire.push({ tache: c.tache, module: m.id, nom: c.nom }); if (!c.types.includes(t.nom)) { c.types.push(t.nom); } return point(c); }) }));
  return o;
});
const CADRE = { mois: '2026-12', types: TYPES, cadre: [], attendu: [], profils: DEF.profils, consultants: [], magasins: [], modulesStandard: DEF.modulesStandard };
const CONTROLES = { controles: Object.values(TACHE).sort((a, b) => norme(a.moduleNom).localeCompare(norme(b.moduleNom)) || norme(a.nom).localeCompare(norme(b.nom)) || a.tache - b.tache), lu: '2026-12-10 07:00:00' };
// Le cache des tâches TF Buddy (sans la tâche introuvable) : les tâches de visite, sous-catégorie = leur module, sans fréquence.
const CATALOGUE = Object.values(TACHE).filter(c => !c.introuvable).map(c => ({ tache: c.tache, nom: c.nom, nomNl: c.nomNl, actif: true, photoRequise: c.photoRequise,
  sousCategorie: c.magasin ? '1.2.03 Période de Fêtes' : c.moduleNom, frequence: c.magasin ? 'chaque jour 11:00' : null, magasin: c.magasin }));
const chercher = u => { const q = u.searchParams.get('q') || '', code = u.searchParams.get('type') || '', t = TYPES.find(x => x.code === code) || null;
  const dans = {}; (t ? t.formulaire : []).forEach(l => { dans[l.tache] = l.module; });
  const taches = CATALOGUE.filter(c => !norme(q) || norme(c.nom).includes(norme(q))).sort((a, b) => norme(a.nom).localeCompare(norme(b.nom)) || a.tache - b.tache).slice(0, 20)
    .map(c => Object.assign({}, c, { dejaDans: dans[c.tache] || null }));
  return { taches, q, type: t ? code : null }; };

const COURTS = TYPES.map(t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil, profilNom: t.profilNom, actif: t.actif, dynamique: t.dynamique, annoncee: t.annoncee, mode: t.mode, rapportAuto: t.rapportAuto, points: t.points, nbTaches: t.nbTaches }));
const franchise = (id, court) => ({ id: String(id), court, feu: 'vert', motifs: [], due: null, responsable: 'Consultant A', responsableId: 'c1', langue: 'fr', langueNom: 'Français',
  derniere: { id: id * 10, le: '2026-11-18', typeNom: 'Régulière', checklist: { ok: 20, total: 23 } }, rapport: null,
  points: { n: 0, p0: 0, attente: 0, retard: 0, escalade: 0 }, prochaine: null, cadre: { faites: 1, attendu: 1, planifiees: 0 }, scoring: null });
const TABLEAU = { lu: '2026-12-10 10:00', aujourdhui: '2026-12-10', semaine: { du: '2026-12-07', au: '2026-12-13', decalage: 0 }, consultant: '',
  consultants: [{ id: 'c1', nom: 'Consultant A', email: null }], types: COURTS, delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 },
  cartes: { preparer: [], tablette: [], adapter: [], envoye: [] },
  kpis: { visitesSemaine: 0, aPreparer: 0, surTablette: 0, aAdapter: 0, urgent: 0, urgentTxt: null, envoyesMois: 0, lusMois: 0, points: 0, p0: 0, retard: 0, corrections: 0 },
  franchises: [franchise(1, 'Magasin A'), franchise(2, 'Magasin B'), franchise(3, 'Magasin C')], points: [], corrections: [], nonSignees: [] };
const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
const json = (r, o) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(o) });
const TYPES_MIME = { '.html': 'text/html', '.js': 'application/javascript', '.mjs': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon', '.webmanifest': 'application/manifest+json' };
// Un fichier du site assemblé : le premier dossier public des domaines qui l'a.
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  const appels = [];
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      appels.push(m + ' ' + u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search);
      if (m !== 'GET') { return json(r, { ok: true }); }
      if (/\/visites\/cadre$/.test(u.pathname)) { return json(r, CADRE); }
      if (/\/visites\/controles$/.test(u.pathname)) { return json(r, CONTROLES); }
      if (/\/visites\/taches-tfb$/.test(u.pathname)) { return json(r, chercher(u)); }
      if (/\/suivi\/tableau$/.test(u.pathname)) { return json(r, TABLEAU); }
      if (/\/auth\/status$/.test(u.pathname)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi$/.test(u.pathname)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      return json(r, {});
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (TYPES_MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror:', e.message));
  const clic = (re) => p.evaluate(s => { const e = [...document.querySelectorAll('button,a')].find(x => new RegExp(s, 'i').test(x.textContent.replace(/\s+/g, ' ').trim())); if (!e) { throw new Error('introuvable : ' + s); } e.click(); }, re);
  const plein = async (f) => { await p.waitForTimeout(500);
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, ...[...document.querySelectorAll('*')].filter(e => /(auto|scroll)/.test(getComputedStyle(e).overflowY)).map(e => e.scrollHeight + e.getBoundingClientRect().top)));
    const v = p.viewportSize(); if (h > v.height) { await p.setViewportSize({ width: v.width, height: Math.min(Math.ceil(h) + 20, 8000) }); await p.waitForTimeout(300); }
    await p.screenshot({ path: OUT + f, fullPage: true }); await p.setViewportSize(v); console.log('·', f); };

  // ——— 1. Types de visite › Régulière : « comptoir » cherché, la photo des bons de commande ajoutée, le frigo ouvert.
  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  await p.waitForFunction(() => [...document.querySelectorAll('button')].some(e => /^\s*Types de visite\s*$/.test(e.textContent)), null, { timeout: 30000 });
  await clic('^Types de visite$');
  await p.waitForSelector('.sva-l2-tab', { timeout: 30000 });
  await p.waitForFunction(() => !!document.querySelector('.sva-l2-tab tr.clic'));
  // « + Tâche » ouvre la recherche (barre « Contrôles », 17/12/2026, maquette checklists-visuel).
  await clic('^\\+ Tâche$');
  await p.waitForSelector('#sva-l2-q', { timeout: 10000 });
  await p.fill('#sva-l2-q', 'comptoir');
  await p.waitForFunction(() => [...document.querySelectorAll('.sva-cb-p td')].some(e => /bons de commande/.test(e.textContent)), null, { timeout: 10000 });
  await p.evaluate(() => [...document.querySelectorAll('.sva-cb-p tr')].find(e => /bons de commande/.test(e.textContent)).querySelector('button').click());
  await p.waitForTimeout(300);
  await p.evaluate(() => [...document.querySelectorAll('.sva-l2-tab tr.clic')].find(e => /Frigo vitrine/.test(e.textContent)).click());
  await p.waitForSelector('.sva-l2-ed', { timeout: 10000 });
  await plein('reel-types.png');

  // ——— 2. L'onglet Contrôles : toutes les tâches utilisées en visite (le frigo refermé d'abord, sans changement : rien ne part).
  await p.evaluate(() => [...document.querySelectorAll('.sva-l2-tab tr.clic')].find(e => /Frigo vitrine/.test(e.textContent)).click());
  await p.waitForFunction(() => !document.querySelector('.sva-l2-ed'));
  await clic('^Contrôles$');
  await p.waitForSelector('.sva-l2-ct table', { timeout: 30000 });
  await plein('reel-controles.png');
  console.log('appels /api/ (tous servis en local) :', appels.length); appels.forEach(a => console.log('  ', a));
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
