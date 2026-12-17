/* Le banc des captures de Franchisés › Visites (17/12/2026) : avant.js (l'état actuel) et apres.js (la maquette).
 * Même banc que ../types-visite/lot2/reel.js : tout est local (site lu dans le dépôt, API simulée), aucune requête ne sort.
 * Données fictives : magasins A à F, consultants A et B.
 * ouvrir({ api, attendre }) rend { b, p } (api(url) : une réponse de plus, ou undefined) : le navigateur et la page ouverte sur #/franchises, la barre des onglets affichée. */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../types-visite/defauts.php')]).toString());
const COURTS = DEF.types.map(t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil, profilNom: t.profilNom, actif: t.actif, dynamique: t.dynamique, annoncee: t.annoncee, mode: t.mode, rapportAuto: t.rapportAuto }));
const franchise = (id, court, feu, motifs, prochaine) => ({ id: String(id), court, feu, motifs: motifs || [], due: null, responsable: 'Consultant A', responsableId: 'c1', langue: 'fr', langueNom: 'Français',
  derniere: { id: id * 10, le: '2026-11-18', typeNom: 'Régulière', checklist: { ok: 20, total: 23 } }, rapport: null,
  points: { n: 2, p0: 0, attente: 0, retard: feu === 'rouge' ? 1 : 0, escalade: 0 }, prochaine: prochaine || null, cadre: { faites: 1, attendu: 1, planifiees: 0 }, scoring: null });
const carte = (id, shop, court, o) => Object.assign({ id, shop, court, feu: FEU[shop] || 'vert', type: 'reguliere', typeNom: 'Régulière', annoncee: true, le: '2026-12-18', h: '09:30',
  consultant: 'c1', consultantNom: 'Consultant A', statut: 'planifiee', dossier: { points: 3, blocs: 1 }, prepDu: '2026-12-11', prepRetard: false,
  prepEnvoyeeLe: null, odjEnvoyeLe: null, nonFaite: false, proposes: 0, ouverts: 2, termineLe: null, delai: null, envoyeLe: null, luLe: null, relanceLe: null }, o);
const FEU = { 1: 'vert', 2: 'orange', 3: 'vert', 4: 'rouge', 5: 'vert', 6: 'orange' };
const TABLEAU = { lu: '2026-12-17 10:00', aujourdhui: '2026-12-17', semaine: { du: '2026-12-14', au: '2026-12-20', decalage: 0 }, consultant: '',
  consultants: [{ id: 'c1', nom: 'Consultant A', email: null }, { id: 'c2', nom: 'Consultant B', email: null }], types: COURTS, delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 },
  cartes: {
    preparer: [carte(41, '4', 'Magasin D', { prepRetard: true, le: '2026-12-18' }), carte(42, '5', 'Magasin E', { le: '2026-12-22', h: '14:00', typeNom: 'Hygiène et qualité', type: 'hygiene' })],
    tablette: [carte(31, '3', 'Magasin C', { statut: 'en_cours', le: '2026-12-17' }), carte(32, '6', 'Magasin F', { nonFaite: true, le: '2026-12-15' })],
    adapter: [carte(21, '1', 'Magasin A', { statut: 'terminee', le: '2026-12-16', termineLe: '2026-12-16 11:20', delai: { limite: '2026-12-18 11:20', resteH: 25, depasse: false } }),
      carte(22, '2', 'Magasin B', { statut: 'terminee', le: '2026-12-15', termineLe: '2026-12-15 16:00', delai: { limite: '2026-12-17 16:00', resteH: 6, depasse: false } })],
    envoye: [carte(11, '1', 'Magasin A', { statut: 'terminee', le: '2026-12-08', envoyeLe: '2026-12-09 10:00', luLe: '2026-12-09 18:00' })] },
  kpis: { visitesSemaine: 5, aPreparer: 2, surTablette: 2, aAdapter: 2, urgent: 1, urgentTxt: 'Magasin B avant 16:00', envoyesMois: 6, lusMois: 5, points: 9, p0: 1, retard: 2, corrections: 1 },
  franchises: [franchise(1, 'Magasin A', 'vert'), franchise(2, 'Magasin B', 'orange', ['CA −8 %']), franchise(3, 'Magasin C', 'vert'), franchise(4, 'Magasin D', 'rouge', ['visite due depuis 14 j', 'P0 ouvert']),
    franchise(5, 'Magasin E', 'vert'), franchise(6, 'Magasin F', 'orange', ['Google 3,9'])],
  points: [], corrections: [], nonSignees: [] };
const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
const json = (r, o) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(o) });
const MIME = { '.html': 'text/html', '.js': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg', '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff' };
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };
async function ouvrir(o) {
  o = o || {};
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      if (m !== 'GET') { return json(r, { ok: true }); }
      const autre = o.api ? o.api(u) : undefined; if (autre !== undefined) { return json(r, autre); }
      if (/\/suivi\/tableau$/.test(u.pathname)) { return json(r, TABLEAU); }
      if (/\/visites\/cadre$/.test(u.pathname)) { return json(r, { mois: '2026-12', types: DEF.types, cadre: [], attendu: [], profils: DEF.profils, consultants: [], magasins: [], modulesStandard: DEF.modulesStandard }); }
      if (/\/auth\/status$/.test(u.pathname)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi$/.test(u.pathname)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      return json(r, {});
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, body: 'absent : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror:', e.message));
  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  await p.waitForSelector(o.attendre || '.sva-onglets', { timeout: 30000 });
  await p.waitForTimeout(800);
  return { b, p };
}
module.exports = { ouvrir, OUT };
