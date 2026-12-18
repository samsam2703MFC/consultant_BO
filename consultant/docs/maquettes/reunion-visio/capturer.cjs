/* Réunion opérationnelle visio (18/12/2026, Sam : la checklist « Point consultant / franchisé en visio », 10 questions, comme
 * checklist principale de la réunion hebdomadaire en visio de 45 min). Captures du VRAI écran Franchisés › Types de visite :
 *   avant-types.png  — les types livrés d'avant (defauts.php de types-visite, sans `reunion_visio`), la Régulière ouverte ;
 *   apres-types.png  — les types livrés par le code (vcTypesDefaut, la réunion comprise), la réunion ouverte.
 * Les types sont lus du code (defauts.php) ; l'écran est le code du dépôt tel quel. Comme ../types-visite/assistant/reel.js, tout est local (adresse
 * fictive, API simulée, rien ne quitte la machine) ; les numéros TF Buddy des tâches sont des EXEMPLES (l'état d'après le passage
 * dans TF Buddy, consultant/bin/visites_types_tfb.php).
 * Lancer : node consultant/docs/maquettes/reunion-visio/capturer.cjs   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../types-visite/defauts.php')]).toString());
const NOUVEAU = DEF.types.find(t => t.code === 'reunion_visio');
if (!NOUVEAU) { throw new Error('le type reunion_visio manque dans vcTypesDefaut'); }
const photoDe = p => p.photo ? (p.photoExigee ? 'obligatoire' : 'facultative') : 'aucune';
const typeDe = p => p.type || (p.pct ? 'pct' : 'etat');

// Les types tels que le cockpit les rend après le passage dans TF Buddy : chaque point est une tâche de visite.
function types(avecNouveau) {
  let suivant = 4806, cl = 212; const ID = {}, TACHE = {};
  const liste = DEF.types.filter(t => avecNouveau || t.code !== 'reunion_visio');
  return liste.map(t => {
    const o = Object.assign({}, t, t.code === 'reguliere' ? { mode: 'au_choix' } : {});
    if (t.dynamique) { return Object.assign(o, { tfbChecklistId: null, formulaire: [] }); }
    o.formulaire = []; o.tfbChecklistId = cl++;
    o.checklist = t.checklist.map(m => ({ id: m.id, nom: m.nom, nom_nl: m.nom_nl, points: m.points.map(p => {
      if (!ID[p.ref]) { ID[p.ref] = suivant++; TACHE[ID[p.ref]] = p; }
      o.formulaire.push({ tache: ID[p.ref], module: m.id, nom: p.libelle });
      const ty = typeDe(p);
      return Object.assign({ ref: p.ref, libelle: p.libelle, photo: !!p.photo, pct: ty === 'pct', type: ty, score: ty !== 'aucune' && ty !== 'texte', poids: 1 },
        p.libelle_nl ? { libelle_nl: p.libelle_nl } : {}, { photoExigee: false, tfb: ID[p.ref], introuvable: false }); }) }));
    o.points = o.formulaire.length; o.nbTaches = (t.taches || []).length;
    o.controles = Object.keys(TACHE);
    return o;
  });
}
function controles(TYPES) {
  const out = {};
  TYPES.forEach(t => (t.checklist || []).forEach(m => m.points.forEach(p => {
    const c = out[p.tfb] || (out[p.tfb] = { tache: p.tfb, ref: p.ref, nom: p.libelle, nomNl: p.libelle_nl || null, module: m.id, moduleNom: m.nom, magasin: false,
      photo: photoDe(p), photoRequise: false, reponse: p.type, choix: [], min: null, max: null, unite: null, score: p.score, poids: 1, types: [], introuvable: false });
    if (!c.types.includes(t.nom)) { c.types.push(t.nom); } })));
  return { controles: Object.values(out), lu: '2026-12-18 07:00:00', ecrituresOuvertes: true };
}

const MOIS = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];
const CHARGEMENT = {
  '/meta': { reseau: { nom: '', sousTitre: '' }, utilisateur: { initiales: '', nom: '', role: '' }, aujourdhui: null, dateLabel: '', periodeLabel: '', exercice: 2026,
    moisLabels: MOIS, seuils: { food: 40, labour: 17, overhead: 13.5, royalties: 3, financieres: 2.2, caEtp: 13000 }, contribOuverture: 0, notes: {}, familles: [], reportTypes: [] },
  '/referentiels/leviers': [], '/referentiels/kpis': [], '/referentiels/roles': { source: null, roles: [] }, '/referentiels/email-templates': [],
  '/referentiels/project-templates': [], '/stores': [], '/stores/perf': [], '/stores/budgets': [], '/stores/etp': [], '/targets': [], '/consultants': [],
  '/fournisseurs': [], '/projects': [], '/projects/crm': [], '/people': [], '/journal': [], '/products/scoring': [],
  '/pwa/reports': { base: '', magasins: [], partages: [] },
  '/pwa/tasks': { date: '', dates: [], shops: [], consultants: [], totals: { taches: 0, valides: 0, refuses: 0, aValider: 0, noteMoy: null }, indispo: true },
  '/pwa/compte': { base: '', phone: '', motDePasseDefini: false, configure: false },
  '/erp/compte': { base: '', phone: '', motDePasseDefini: false, configure: false, jetonValide: false },
  '/production/catalogue': [], '/production/groupes': { groupes: [] }, '/production/categories': { categories: [] }, '/production/periodes': { periodes: [] }
};
const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
const json = (r, o, status) => r.fulfill({ status: status || 200, contentType: 'application/json', body: JSON.stringify(o) });
const MIME = { '.html': 'text/html', '.js': 'application/javascript', '.mjs': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon', '.webmanifest': 'application/manifest+json' };
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };

async function capture(b, avecNouveau, nomFichier, ouvrir) {
  const TYPES = types(avecNouveau);
  const CADRE = { mois: '2026-12', types: TYPES, cadre: [], attendu: [], profils: DEF.profils, consultants: [], magasins: [], modulesStandard: DEF.modulesStandard };
  const COURTS = TYPES.map(t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil, profilNom: t.profilNom, actif: t.actif, dynamique: t.dynamique,
    annoncee: t.annoncee, mode: t.mode, rapportAuto: t.rapportAuto, formulaireHelpdesk: t.formulaireHelpdesk !== false, points: t.points, nbTaches: t.nbTaches }));
  const TABLEAU = { lu: '2026-12-18 10:00', aujourdhui: '2026-12-18', semaine: { du: '2026-12-14', au: '2026-12-20', decalage: 0 }, consultant: '',
    consultants: [{ id: 'c1', nom: 'Consultant A', email: null }], types: COURTS, delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 },
    cartes: { preparer: [], tablette: [], adapter: [], envoye: [] },
    kpis: { visitesSemaine: 0, aPreparer: 0, surTablette: 0, aAdapter: 0, urgent: 0, urgentTxt: null, envoyesMois: 0, lusMois: 0, points: 0, p0: 0, retard: 0, corrections: 0 },
    franchises: [], points: [], corrections: [], nonSignees: [] };
  const c = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      const chemin = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (m !== 'GET') { return json(r, { ok: true }); }
      if (chemin === '/visites/cadre') { return json(r, CADRE); }
      if (chemin === '/visites/controles') { return json(r, controles(TYPES)); }
      if (chemin === '/visites/taches-tfb') { return json(r, { taches: [], q: '', type: null }); }
      if (chemin === '/suivi/tableau') { return json(r, TABLEAU); }
      if (chemin === '/auth/status') { return json(r, { authed: true, setup: true }); }
      if (chemin === '/acces/moi') { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      return json(r, CHARGEMENT[chemin] !== undefined ? CHARGEMENT[chemin] : {});
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror:', e.message));
  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  await p.waitForFunction(() => [...document.querySelectorAll('button')].some(e => /^\s*Types de visite\s*$/.test(e.textContent)), null, { timeout: 30000 });
  await p.evaluate(() => [...document.querySelectorAll('button')].find(e => /^\s*Types de visite\s*$/.test(e.textContent)).click());
  await p.waitForSelector('.sva-ty-liste', { timeout: 30000 });
  if (ouvrir) {
    await p.evaluate(n => [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(e => e.querySelector('td').textContent.trim() === n).click(), ouvrir);
    await p.waitForFunction(n => document.querySelector('.sva-ty-d h3').textContent.includes(n), ouvrir);
  }
  await p.waitForTimeout(400);
  await p.evaluate(() => window.scrollTo(0, 0));
  const h = await p.evaluate(() => document.querySelector('.sva-panneau').getBoundingClientRect().bottom + window.scrollY);
  await p.setViewportSize({ width: 1440, height: Math.min(Math.ceil(h) + 40, 8000) }); await p.waitForTimeout(200);
  await (await p.$('.sva-panneau')).screenshot({ path: OUT + nomFichier });
  console.log('·', nomFichier);
  await c.close();
}

(async () => {
  const b = await chromium.launch();
  await capture(b, false, 'avant-types.png', null);
  await capture(b, true, 'apres-types.png', NOUVEAU.nom);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
