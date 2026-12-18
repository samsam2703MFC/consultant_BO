/* Assistant des types de visite : captures RÉELLES des écrans codés et VÉRIFICATIONS du geste, à comparer aux maquettes validées
 * (generer.js : apres-type.png, apres-checklist.png, apres-assistant-1..4.png). Une vérification ratée arrête le script (code 1).
 * TOUT EST LOCAL, comme ../lot2/reel.js dont l'environnement est repris : aucune requête ne quitte la machine. Le cockpit est ouvert à
 * une adresse fictive (http://cockpit.local/consulant_bo/) dont chaque fichier est lu dans ce dépôt, comme le site assemblé
 * (shared/bin/assembler_public.php : le premier dossier public des domaines qui a le fichier) ; la garde (garde.js) est doublée ;
 * toute autre adresse est refusée. L'API est simulée, ses réponses ont la forme exacte du contrat (shared/docs/contrat-api.md) :
 *   GET /visites/cadre, /visites/controles, /visites/taches-tfb — comme ../lot2/reel.js ; /visites/controles rend en plus
 *                                                `ecrituresOuvertes` (la porte, PORTE.ouverte) ;
 *   GET /visites/checklists-tfb?q=            — {checklists: [{checklist, nom, taches, quand}], q} ; 424 {error} quand TF Buddy refuse ;
 *   GET /visites/checklists-tfb/{id}/taches   — {checklist, nom, taches: [{tache, nom, nomNl, actif, photoRequise, sousCategorie,
 *                                                frequence, magasin, dejaDans, photo, reponse, introuvable}], type} ; 424, 404 ;
 *   PUT /visites/cadre                        — les types envoyés remplacent ceux de la simulation (un type nouveau `copieDe` y prend
 *                                                la checklist de sa source) ; 422 « Type absent de l’envoi » ; rend la lecture ;
 *   PUT /visites/types/{code}/formulaire      — {ok, checklist, operations, relu, type}, le formulaire gardé ; ou le refus réglé
 *                                                (409 de la porte, 424 avec `operations`) ;
 *   PUT /visites/controles/{tache}            — {ok, controle, operations} ; ou le refus réglé pour cette tâche.
 *   Chaque écriture est notée avec son corps (ECRITS) et vérifiée ; jusqu'à l'étape 4, le geste n'en fait aucune (vérifié).
 * Sont des EXEMPLES : les numéros TF Buddy (checklists 501 et 502, tâches 3919…, 4806…), la checklist « 1.4.01 · Fermeture du
 * magasin » et ses tâches (une en pause, une introuvable), l'heure « quand », les magasins et le consultant. Réelle : la checklist
 * « 1.2.03 · Période de Fêtes » et ses trois tâches (consultant/bin/checklist_periode_fetes.php).
 * Le geste : Types de visite › Régulière ; « Ajouter » › « Une checklist TF Buddy » ; « fêtes » tapé ; la checklist ouverte ;
 * « Ajouter 3 tâches au type » ; la même checklist reprise une 2e fois ; « fermeture » (en pause, introuvable, déjà dans le type) ;
 * TF Buddy qui refuse (424) la liste, puis les tâches. Puis l'assistant : « + Nouveau type » → « Hygiène renforcée », sur place,
 * 60 min, inopinée → « D'un type » Hygiène et qualité + la checklist « fêtes » (et « fermeture », qui partage une tâche avec le type,
 * cochée puis décochée ; « labo » refusée puis relue) → étape 3 (une ligne décochée, une tâche du magasin ouverte) → étape 4, affichée
 * seulement ; « Annuler » ; « Assistant du type » sur Hygiène et qualité, et son absence sur un type dynamique. Aucune écriture jusque-là.
 * Puis la page relue porte fermée (Task 5) : l'étape 4 montre l'encadré, « Écrire dans TF Buddy » grisé, un clic forcé n'écrit rien.
 * Puis la page relue porte ouverte, l'étape 4 « Vérifier et écrire » (Task 4) : le résumé de la maquette ; deux réglages changés à l'étape 3 ;
 * « Écrire dans TF Buddy » refusé par la porte (409), puis par TF Buddy (424 et ses opérations) — le même code, un seul type ; un
 * réglage refusé après le formulaire, puis relancé seul ; « Assistant du type » sur un type existant (sans `copieDe`) ; enfin ce
 * type modifié sans l'enregistrer (3 tâches d'une checklist, 50 min) : l'assistant reprend ces modifications et les écrit.
 * Lancer : node consultant/docs/maquettes/types-visite/assistant/reel.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../defauts.php')]).toString());
const norme = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
const photoDe = p => p.photo ? (p.photoExigee ? 'obligatoire' : 'facultative') : 'aucune';

// Les tâches TF Buddy des contrôles : une par référence, numérotées dans l'ordre (comme ../lot2/reel.js).
const FIXES = DEF.types.filter(t => !t.dynamique);
const ID = {}, TACHE = {}, MODNOM = {};
let suivant = 4806;
FIXES.forEach(t => t.checklist.forEach(m => { if (!MODNOM[m.id]) { MODNOM[m.id] = m.nom; }
  m.points.forEach(p => { if (ID[p.ref]) { return; } ID[p.ref] = suivant++;
    TACHE[ID[p.ref]] = { tache: ID[p.ref], ref: p.ref, nom: p.libelle, nomNl: p.libelle_nl || null, module: m.id, moduleNom: null, magasin: false,
      photo: photoDe(p), photoRequise: false, reponse: p.type, choix: p.choix || [], min: null, max: null, unite: null, score: p.score, poids: p.poids || 1,
      types: [], introuvable: false }; }); }));
Object.values(TACHE).forEach(c => { c.moduleNom = MODNOM[c.module] || c.module; });
const point = (c) => Object.assign({ ref: c.ref, libelle: c.nom, photo: c.photo !== 'aucune', pct: c.reponse === 'pct', type: c.reponse, score: c.reponse !== 'aucune' && c.reponse !== 'texte' && c.score, poids: c.poids },
  c.nomNl ? { libelle_nl: c.nomNl } : {}, { photoExigee: c.photo === 'obligatoire', tfb: c.tache, introuvable: c.introuvable });
let cl = 212;
const TYPES = DEF.types.map(t => {
  const o = Object.assign({}, t, t.code === 'reguliere' ? { mode: 'au_choix' } : {});
  if (t.dynamique) { return Object.assign(o, { tfbChecklistId: null, formulaire: [] }); }
  o.formulaire = []; o.tfbChecklistId = cl++;
  o.checklist = t.checklist.map(m => ({ id: m.id, nom: m.nom, nom_nl: m.nom_nl, points: m.points.map(p => { const c = TACHE[ID[p.ref]];
    o.formulaire.push({ tache: c.tache, module: m.id, nom: c.nom }); if (!c.types.includes(t.nom)) { c.types.push(t.nom); } return point(c); }) }));
  return o;
});
const REG = TYPES.find(t => t.code === 'reguliere');
const CADRE = { mois: '2026-12', types: TYPES, cadre: [], attendu: [], profils: DEF.profils, consultants: [], magasins: [], modulesStandard: DEF.modulesStandard };
// Les contrôles gardés par le cockpit : les tâches de visite seulement (les tâches du magasin ci-dessous n'ont jamais servi en visite).
const CONTROLES = { controles: Object.values(TACHE), lu: '2026-12-10 07:00:00' };
// L'état de la porte que rend GET /visites/controles (`ecrituresOuvertes`, Task 5) : ouverte, sauf le temps du scénario « porte fermée ».
const PORTE = { ouverte: true };
const CATALOGUE = Object.values(TACHE).map(c => ({ tache: c.tache, nom: c.nom, nomNl: c.nomNl, actif: true, photoRequise: false, sousCategorie: c.moduleNom, frequence: null, magasin: false }));
const chercher = u => { const q = u.searchParams.get('q') || '', code = u.searchParams.get('type') || '', t = TYPES.find(x => x.code === code) || null;
  const dans = {}; (t ? t.formulaire : []).forEach(l => { dans[l.tache] = l.module; });
  const taches = CATALOGUE.filter(c => !norme(q) || norme(c.nom).includes(norme(q))).slice(0, 20).map(c => Object.assign({}, c, { dejaDans: dans[c.tache] || null }));
  return { taches, q, type: t ? code : null }; };

// Les tâches du magasin dans TF Buddy, et les checklists qui les portent. 3931 est en pause, 3932 n'est plus chez TF Buddy ; la
// checklist « Fermeture » porte aussi une tâche que la Régulière a déjà (la même tâche par deux sources).
const MAG = {
  3919: { nom: 'Dégustation de bûches', actif: true }, 3921: { nom: 'Dégustation de galettes', actif: true },
  3920: { nom: 'Photo des bons de commande imprimés sur le comptoir', actif: true },
  3930: { nom: 'Caisse comptée et fermée', actif: true }, 3931: { nom: 'Alarme enclenchée', actif: false }, 3932: { nom: 'Vitrine éteinte', introuvable: true }
};
// DEJA : « Sol zone production propre », dans la Régulière ET dans Hygiène et qualité (la même tâche par deux sources, à l'assistant).
// La « Fermeture » liste aussi deux fois la même tâche (3930) : elle ne compte qu'une fois. « Labo propre » n'a pas de tâche du magasin.
const DEJA = REG.formulaire.find(l => TACHE[l.tache].ref === 'sol');
const HYG = TYPES.find(t => t.code === 'hygiene');
const CHECKLISTS = [
  { checklist: 501, nom: '1.2.03 · Période de Fêtes', taches: [3919, 3921, 3920], quand: '11:00:00', sc: '1.2.03 Période de Fêtes', freq: 'chaque jour 11:00' },
  { checklist: 502, nom: '1.4.01 · Fermeture du magasin', taches: [3930, 3930, 3931, 3932, DEJA.tache], quand: '21:30:00', sc: '1.4.01 Fermeture du magasin', freq: 'chaque jour 21:30' },
  { checklist: 503, nom: '1.5.01 · Labo propre', taches: [ID.plan_jour, ID.pesees], quand: '07:00:00', sc: '1.5.01 Labo propre', freq: 'chaque jour 07:00' }
];
const REFUS = { liste: false, taches: false };
const listeCl = u => { const q = u.searchParams.get('q') || '';
  return { checklists: CHECKLISTS.filter(c => !norme(q) || norme(c.nom).includes(norme(q))).map(c => ({ checklist: c.checklist, nom: c.nom, taches: c.taches.length, quand: c.quand })), q }; };
const tachesCl = (c, u) => { const code = u.searchParams.get('type') || '', t = TYPES.find(x => x.code === code) || null;
  const dans = {}; (t ? t.formulaire : []).forEach(l => { dans[l.tache] = l.module; });
  return { checklist: c.checklist, nom: c.nom, type: t ? code : null, taches: c.taches.map(id => { const m = MAG[id], v = TACHE[id];
    if (v) { return { tache: id, nom: v.nom, nomNl: v.nomNl, actif: true, photoRequise: false, sousCategorie: v.moduleNom, frequence: null, magasin: false, dejaDans: dans[id] || null, photo: v.photo, reponse: v.reponse, introuvable: false }; }
    if (m.introuvable) { return { tache: id, nom: m.nom, nomNl: null, actif: false, photoRequise: false, sousCategorie: '', frequence: null, magasin: true, dejaDans: null, photo: 'aucune', reponse: 'etat', introuvable: true }; }
    return { tache: id, nom: m.nom, nomNl: null, actif: m.actif, photoRequise: true, sousCategorie: c.sc, frequence: c.freq, magasin: true, dejaDans: dans[id] || null, photo: 'obligatoire', reponse: 'etat', introuvable: false }; }) }; };

// Les écritures simulées (Task 4), notées avec leur corps. REFUS_E règle la réponse : un refus du formulaire, d'un contrôle, un délai.
const ECRITS = [];
const REFUS_E = { formulaire: null, controles: {}, delai: 0 };
const CHAMPS_TYPE = ['nom', 'duree', 'profil', 'actif', 'annoncee', 'mode', 'rapportAuto', 'formulaireHelpdesk'];
const nomTache = id => (TACHE[id] || {}).nom || (MAG[id] || {}).nom || '';
async function ecrire(r, m, u){
  const chemin = u.pathname.replace(/^.*\/api\/cockpit/, '');
  if (m === 'POST' && (chemin === '/ecrans/vue' || chemin === '/ecrans/rail')) { return json(r, { ok: true }); }
  let corps = null; try { corps = JSON.parse(r.request().postData() || 'null'); } catch (e) { corps = null; }
  ECRITS.push({ m, chemin, corps });
  if (REFUS_E.delai) { await new Promise(res => setTimeout(res, REFUS_E.delai)); }
  if (m === 'PUT' && chemin === '/visites/cadre') {
    const envoyes = (corps && corps.types) || [];
    const absent = TYPES.find(t => !envoyes.some(x => x.code === t.code));
    if (absent) { return json(r, { error: 'Type absent de l’envoi : ' + absent.code }, 422); }
    envoyes.forEach(x => { const t = TYPES.find(y => y.code === x.code);
      if (t) { CHAMPS_TYPE.forEach(k => { if (k in x) { t[k] = x[k]; } }); return; }
      const src = x.copieDe ? TYPES.find(y => y.code === x.copieDe) : null;
      const n = { code: x.code, dynamique: null, formulaire: [], tfbChecklistId: null, checklist: src ? src.checklist : [], points: src ? src.points : 0, taches: [], nbTaches: 0 };
      CHAMPS_TYPE.forEach(k => { if (k in x) { n[k] = x[k]; } });
      TYPES.push(n); });
    return json(r, CADRE);
  }
  const f = chemin.match(/^\/visites\/types\/([a-z0-9_]+)\/formulaire$/);
  if (m === 'PUT' && f) {
    if (REFUS_E.formulaire) { return json(r, REFUS_E.formulaire.corps, REFUS_E.formulaire.statut); }
    const t = TYPES.find(x => x.code === f[1]);
    if (!t) { return json(r, { error: 'Type de visite inconnu : ' + f[1] }, 404); }
    t.formulaire = corps.controles.map(l => ({ tache: l.tache, module: l.module, nom: nomTache(l.tache) }));
    t.points = t.formulaire.length;
    if (!t.tfbChecklistId) { t.tfbChecklistId = cl++; }
    return json(r, { ok: true, checklist: t.tfbChecklistId, operations: [], relu: t.formulaire.map(l => l.tache), type: t });
  }
  const c = chemin.match(/^\/visites\/controles\/(\d+)$/);
  if (m === 'PUT' && c) {
    const refus = REFUS_E.controles[c[1]];
    if (refus) { return json(r, refus.corps, refus.statut); }
    return json(r, { ok: true, controle: Object.assign({ tache: Number(c[1]), nom: nomTache(Number(c[1])) }, corps), operations: [] });
  }
  return json(r, { ok: true });
}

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
const json = (r, o, status) => r.fulfill({ status: status || 200, contentType: 'application/json', body: JSON.stringify(o) });
const TYPES_MIME = { '.html': 'text/html', '.js': 'application/javascript', '.mjs': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon', '.webmanifest': 'application/manifest+json' };
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };

// Une vérification : ratée, le script s'arrête (code 1).
const verif = (ok, quoi, vu) => { if (!ok) { throw new Error('VÉRIFICATION RATÉE : ' + quoi + (vu !== undefined ? ' — vu : ' + JSON.stringify(vu) : '')); } console.log('✓', quoi); };

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  const appels = [], erreurs = [];
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      appels.push(m + ' ' + u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search);
      if (m !== 'GET') { return ecrire(r, m, u); }
      if (/\/visites\/cadre$/.test(u.pathname)) { return json(r, CADRE); }
      if (/\/visites\/controles$/.test(u.pathname)) { return json(r, Object.assign({}, CONTROLES, { ecrituresOuvertes: PORTE.ouverte })); }
      if (/\/visites\/taches-tfb$/.test(u.pathname)) { return json(r, chercher(u)); }
      if (/\/visites\/checklists-tfb$/.test(u.pathname)) { return REFUS.liste ? json(r, { error: 'TF Buddy ne rend pas ses checklists.' }, 424) : json(r, listeCl(u)); }
      const t = u.pathname.match(/\/visites\/checklists-tfb\/(\d+)\/taches$/);
      if (t) { const cl0 = CHECKLISTS.find(x => x.checklist === Number(t[1]));
        if (REFUS.taches) { return json(r, { error: 'TF Buddy ne rend pas les tâches de cette checklist.' }, 424); }
        return cl0 ? json(r, tachesCl(cl0, u)) : json(r, { error: 'Checklist n° ' + t[1] + ' inconnue de TF Buddy.' }, 404); }
      if (/\/suivi\/tableau$/.test(u.pathname)) { return json(r, TABLEAU); }
      if (/\/auth\/status$/.test(u.pathname)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi$/.test(u.pathname)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      // Le chargement du cockpit (shared/public/assets/js/api.js, ENDPOINTS) : la structure vide d'emptyPayload(), sans aucune donnée.
      // Le cockpit est ainsi en mode API (sinon write() ne fait rien, et aucune écriture ne partirait ni ne serait vérifiable).
      const vide = CHARGEMENT[u.pathname.replace(/^.*\/api\/cockpit/, '')];
      if (vide !== undefined) { return json(r, vide); }
      return json(r, {});
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (TYPES_MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  p.on('pageerror', e => { erreurs.push(e.message); console.log('pageerror:', e.message); });
  const clic = (re) => p.evaluate(s => { const e = [...document.querySelectorAll('button,a')].find(x => new RegExp(s, 'i').test(x.textContent.replace(/\s+/g, ' ').trim())); if (!e) { throw new Error('introuvable : ' + s); } e.click(); }, re);
  // Une capture du panneau de l'onglet (la liste des types et le type ouvert), à sa hauteur entière, comme generer.js.
  // La saisie a pu faire défiler la page (ou son conteneur) : remise en haut, sans focus, avant la mesure (sinon l'en-tête collant couvre le panneau).
  const vue = async (f) => { await p.waitForTimeout(300);
    await p.evaluate(() => { if (document.activeElement) { document.activeElement.blur(); } window.scrollTo(0, 0);
      document.querySelectorAll('*').forEach(e => { if (e.scrollTop) { e.scrollTop = 0; } }); });
    const h = await p.evaluate(() => document.querySelector('.sva-panneau').getBoundingClientRect().bottom + window.scrollY);
    await p.setViewportSize({ width: 1440, height: Math.min(Math.ceil(h) + 40, 8000) }); await p.waitForTimeout(200);
    await p.evaluate(() => window.scrollTo(0, 0));
    await (await p.$('.sva-panneau')).screenshot({ path: OUT + f }); await p.setViewportSize({ width: 1440, height: 1000 }); console.log('·', f); };
  // Le formulaire à l'écran (maquette checklists-visuel) : ses modules (« nom · n », sans la flèche ni la source) et ses lignes
  // (contrôle, ce qui est écrit sous le nom, photo, réponse, score).
  const formulaire = () => p.evaluate(() => {
    const t = document.querySelector('.sva-l2-tab'); let mod = '';
    const txt = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : '';
    const lignes = []; const modules = [];
    [...t.querySelectorAll('tbody tr')].forEach(tr => { if (tr.classList.contains('mod')) { const c2 = tr.querySelector('.sva-cm-t').cloneNode(true); c2.querySelectorAll('i,.sva-cm-src').forEach(e => e.remove()); mod = txt(c2); modules.push(mod); return; }
      if (!tr.classList.contains('clic')) { return; } const td = tr.querySelectorAll('td'); const c1 = td[1].cloneNode(true), s = c1.querySelector('small'); const sous = txt(s); if (s) { s.remove(); }
      lignes.push({ mod, nom: txt(c1), tfb: sous, photo: txt(td[2]), reponse: txt(td[3]), score: txt(td[4]), photoMu: td[2].classList.contains('mu'), scoreMu: td[4].classList.contains('mu') }); });
    return { modules, lignes };
  });
  // Le panneau « Ajouter une checklist TF Buddy » : le message, les checklists trouvées, les tâches de la checklist ouverte, le module, le bouton.
  const volet = () => p.evaluate(() => {
    const v = document.querySelector('.sva-cl');
    if (!v) { return null; }
    const txt = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : '';
    const res = [...v.querySelectorAll('.sva-cl-res tr')].map(tr => [...tr.querySelectorAll('td')].map(txt));
    const taches = [...v.querySelectorAll('.sva-cl-taches tbody tr')].map(tr => { const td = tr.querySelectorAll('td'), cb = tr.querySelector('input[type=checkbox]');
      return { coche: !!(cb && cb.checked), off: !cb || cb.disabled, nom: txt(td[1]), tfb: txt(td[2]), photo: txt(td[3]), reponse: txt(td[4]), gris: tr.classList.contains('off') }; });
    const s = v.querySelector('.sva-cl-dans select');
    const bt = [...v.querySelectorAll('button')].find(x => /^Ajouter|^Rien à ajouter/.test(x.textContent.trim()));
    return { texte: txt(v), etat: txt(v.querySelector('.sva-cl-et')), res, taches, aide: txt(v.querySelector('.sva-ty-aide')),
      dans: s ? txt(s.options[s.selectedIndex]) : null, dansOpts: s ? [...s.options].map(txt) : [], bouton: bt ? { txt: txt(bt), off: bt.disabled } : null };
  });
  // La barre « Contrôles » : ses trois ajouts (et celui qui est ouvert), son sous-titre, le titre du panneau ouvert.
  const barre = () => p.evaluate(() => { const txt = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : '';
    return { boutons: [...document.querySelectorAll('.sva-cbar button.sva-cb-b')].map(b2 => [txt(b2), b2.classList.contains('is-on')]), sous: txt(document.querySelector('.sva-cbar h4 small')),
      panneau: txt(document.querySelector('.sva-cb-pt span')) || null }; });
  const fermerPanneau = async () => { await p.evaluate(() => document.querySelector('.sva-cb-pt button').click()); await p.waitForFunction(() => !document.querySelector('.sva-cb-p'), null, { timeout: 10000 }); };
  const ouvrirChecklists = async () => { await clic('^\\+ Checklist TF Buddy$'); await p.waitForSelector('#sva-l2-clq', { timeout: 10000 }); };
  // Le rail déclare ses entrées (POST /ecrans/rail, une fois par jour) : pas une écriture du geste.
  const ecritures = () => appels.filter(a => !/^GET /.test(a) && !/^POST \/ecrans\/(vue|rail)/.test(a));

  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  await p.waitForFunction(() => [...document.querySelectorAll('button')].some(e => /^\s*Types de visite\s*$/.test(e.textContent)), null, { timeout: 30000 });
  await clic('^Types de visite$');
  await p.waitForSelector('.sva-l2-tab', { timeout: 30000 });
  await p.waitForFunction(() => /Régulière/.test(document.querySelector('.sva-ty-d h3').textContent) && !!document.querySelector('.sva-l2-tab tr.clic'));

  // ——— Les calculs purs du module (sans import : chargé tel quel par le navigateur).
  const purs = await p.evaluate(async () => {
    const m = await import('./assets/js/suivi-assistant.js');
    const vus = [];
    const md = m.moduleDeChecklist('1.2.03 · Période de Fêtes', n => { vus.push(n); return 'code(' + n + ')'; });
    const fu = m.fusionnerSources([
      { de: 'Régulière', lignes: [{ k: 't1', tache: 1, module: 'a', nom: 'Un' }, { k: 'n1', tache: null, module: 'a', nom: '', nouvelle: { nom: 'Neuve' } }] },
      { de: '501', lignes: [{ tache: 1, module: 'b', nom: 'Un' }, { tache: 2, module: 'b', nom: 'Deux' }, { tache: 2, module: 'c', nom: 'Deux' }] }]);
    return { md, vus, fu: fu.map(l => [l.k, l.tache, l.module, l.de, l.garde, !!l.nouvelle]) };
  });
  verif(purs.md.nom === 'Période de Fêtes' && purs.md.code === 'code(Période de Fêtes)' && purs.vus.join() === 'Période de Fêtes',
    'moduleDeChecklist : le nom sans son numéro, le code par moduleCode', purs);
  verif(JSON.stringify(purs.fu) === JSON.stringify([['t1', 1, 'a', 'Régulière', true, false], ['n1', null, 'a', 'Régulière', true, true], ['t2', 2, 'b', '501', true, false]]),
    'fusionnerSources : l\'ordre des sources, une tâche vue deux fois garde sa première source (module compris)', purs.fu);

  // ——— Le type ouvert (maquette checklists-visuel) : la barre « Contrôles » et ses trois ajouts, rien d'ouvert ; la liste par module.
  const avant = await formulaire();
  let B = await barre();
  verif(JSON.stringify(B.boutons) === JSON.stringify([['+ Tâche', false], ['+ Checklist TF Buddy', false], ['+ Module', false]]) && B.panneau === null,
    'la barre « Contrôles » : + Tâche, + Checklist TF Buddy, + Module ; aucun panneau ouvert', B);
  verif(avant.modules.length > 0 && avant.modules.every(m => /^.+ · \d+$/.test(m)), 'les modules : « nom · n »', avant.modules);
  verif(avant.lignes.every(l => l.tfb === '' || l.tfb === 'aussi au magasin'), 'sous le nom : rien pour une tâche de visite, « aussi au magasin » pour une tâche du magasin', avant.lignes.map(l => l.tfb));
  verif(avant.lignes.every(l => (l.photo === '—') === l.photoMu), 'photo : « — » en gris, le reste en noir', avant.lignes.map(l => [l.photo, l.photoMu]));
  const btnAs = await p.evaluate(() => [...document.querySelectorAll('.sva-ty-d h3 button')].map(b2 => b2.textContent.trim()));
  verif(btnAs.join() === 'Assistant du type', 'le type ouvert : « Assistant du type » dans son en-tête', btnAs);
  await vue('reel-type.png');

  // ——— Tout retirer (18/12/2026, maquette ../retirer-helpdesk) : × d'une ligne, « Retirer le module », « Tout retirer », « Tout remettre ».
  // Rien n'est écrit ; un type vide ne s'enregistre pas. Puis le réglage « Formulaire du helpdesk » (Oui / Non, grisé sur place).
  const nEcrits0 = ECRITS.length;
  const etatRetrait = () => p.evaluate(() => { const txt = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : '';
    const sv = [...document.querySelectorAll('.sva-ty-d .sva-ty-btns button')].find(b2 => /Enregistrer le type/.test(b2.textContent));
    return { lignes: document.querySelectorAll('.sva-l2-tab tbody tr.clic').length, croix: document.querySelectorAll('.sva-l2-tab tbody tr.clic .sva-l2-ret').length,
      modules: [...document.querySelectorAll('.sva-l2-tab tr.mod .sva-cm-ret')].length, tout: !!document.querySelector('.sva-cbar .sva-cb-ret'),
      note: txt(document.querySelector('.sva-ty-ret')), vide: txt(document.querySelector('.sva-ty-vide')), pied: [...document.querySelectorAll('.sva-ty-pied')].map(txt),
      off: sv ? sv.disabled : null, th: document.querySelectorAll('.sva-l2-tab thead th').length }; });
  let R0 = await etatRetrait();
  verif(R0.lignes === 23 && R0.croix === 23 && R0.modules === 6 && R0.tout && R0.note === '' && R0.off === false && R0.th === 6,
    'tout retirer : un × par ligne, « Retirer le module » par module, « Tout retirer » dans la barre, une colonne de plus ; rien de retiré', R0);
  const premiere = await p.evaluate(() => { const tr = document.querySelector('.sva-l2-tab tbody tr.clic'); const c1 = tr.querySelectorAll('td')[1].cloneNode(true);
    c1.querySelectorAll('small').forEach(e => e.remove()); const n = c1.textContent.trim(); tr.querySelector('.sva-l2-ret').click(); return n; });
  await p.waitForTimeout(200);
  R0 = await etatRetrait();
  verif(R0.lignes === 22 && R0.note.startsWith('1 retiré (' + premiere + ') : ils sortent de la checklist « Visite · Régulière »') && /restent dans TF Buddy\. Tout remettre$/.test(R0.note),
    'le × retire la ligne sans l’ouvrir ; la note dit ce qui sort de la checklist et que la tâche reste dans TF Buddy', R0);
  const mod1 = await p.evaluate(() => { const b2 = document.querySelectorAll('.sva-l2-tab tr.mod .sva-cm-ret')[1]; const t = b2.closest('tr').querySelector('.sva-cm-t').cloneNode(true);
    t.querySelectorAll('i,.sva-cm-src').forEach(e => e.remove()); b2.click(); return t.textContent.replace(/\s+/g, ' ').trim(); });
  await p.waitForTimeout(200);
  R0 = await etatRetrait();
  const nMod1 = Number(mod1.replace(/^.* · /, ''));
  verif(R0.modules === 5 && R0.lignes === 22 - nMod1 && R0.note.includes('module ' + mod1.replace(/ · \d+$/, '')) && R0.note.startsWith((1 + nMod1) + ' retirés'),
    '« Retirer le module » : le module et ses lignes sortent ; la note le nomme « module … »', { mod1, R0 });
  await clic('^Tout retirer$'); await p.waitForTimeout(200);
  R0 = await etatRetrait();
  verif(R0.lignes === 0 && R0.modules === 0 && !R0.tout && R0.vide === 'Aucun contrôle+ Tâche, + Checklist TF Buddy ou + Module pour reconstruire le type.' && R0.off === true
    && R0.note.startsWith('23 retirés') && R0.note.includes('rien n’est écrit tant que le type n’a pas au moins un contrôle') && R0.pied.length === 1,
    '« Tout retirer » : la liste vide, « Enregistrer le type » grisé, la note dit pourquoi ; le pied de la checklist s’efface', R0);
  await vue('../retirer-helpdesk/reel-vide.png');
  await p.evaluate(() => { const sv = [...document.querySelectorAll('.sva-ty-d .sva-ty-btns button')].find(b2 => /Enregistrer le type/.test(b2.textContent)); sv.disabled = false; sv.click(); });
  await p.waitForTimeout(400);
  verif(ECRITS.length === nEcrits0, 'un type vide : « Enregistrer le type » forcé n’écrit rien', ECRITS.slice(nEcrits0));
  await clic('^Tout remettre$'); await p.waitForTimeout(200);
  R0 = await etatRetrait();
  const apresRem = await formulaire();
  verif(R0.lignes === 23 && R0.note === '' && R0.off === false && JSON.stringify(apresRem) === JSON.stringify(avant), '« Tout remettre » : la liste enregistrée, telle qu’avant', R0);
  // Le formulaire du helpdesk : Oui par défaut, la Régulière est « au choix » ; grisé sur place ; rien n'est écrit avant « Enregistrer le type ».
  const helpdesk = () => p.evaluate(() => { const f = [...document.querySelectorAll('.sva-ty-reg .f')].find(x => /Formulaire du helpdesk/.test(x.textContent)); if (!f) { return null; }
    return { on: [...f.querySelectorAll('.seg button')].map(b2 => [b2.textContent.trim(), b2.classList.contains('is-on'), b2.disabled]), aide: f.querySelector('small').textContent.trim() }; });
  let H = await helpdesk();
  verif(H && JSON.stringify(H.on) === JSON.stringify([['Oui', true, false], ['Non', false, false]]) && H.aide === 'sur la page du lien de la visio', 'Formulaire du helpdesk : Oui par défaut, sur la page du lien', H);
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-reg .f')].find(x => /Formulaire du helpdesk/.test(x.textContent)).querySelectorAll('.seg button')[1].click());
  await p.waitForTimeout(150);
  H = await helpdesk();
  verif(H.on[1][1] === true && H.on[0][1] === false, 'Formulaire du helpdesk : Non se choisit', H);
  await vue('../retirer-helpdesk/reel-type.png');
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-reg .f')].find(x => /^Mode/.test(x.textContent.trim())).querySelectorAll('.seg button')[0].click());
  await p.waitForTimeout(150);
  H = await helpdesk();
  verif(H.on.every(b2 => b2[2] === true) && H.aide === 'visio seulement', 'Formulaire du helpdesk : grisé sur place (« visio seulement »)', H);
  await p.evaluate(() => { [...document.querySelectorAll('.sva-ty-reg .f')].find(x => /^Mode/.test(x.textContent.trim())).querySelectorAll('.seg button')[2].click(); });
  await p.waitForTimeout(150);
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-reg .f')].find(x => /Formulaire du helpdesk/.test(x.textContent)).querySelectorAll('.seg button')[0].click());
  await p.waitForTimeout(150);
  H = await helpdesk();
  verif(H.on[0][1] === true && ECRITS.length === nEcrits0, 'Formulaire du helpdesk : remis à Oui, rien n’a été écrit', { H, e: ECRITS.slice(nEcrits0) });

  // « + Tâche » : la recherche du lot 2, dans le panneau ; « + Tâche » allumé ; « Fermer » le referme.
  await clic('^\\+ Tâche$');
  await p.waitForSelector('#sva-l2-q', { timeout: 10000 });
  B = await barre();
  verif(B.boutons[0][1] && !B.boutons[1][1] && B.panneau === 'Ajouter une tâche', '« + Tâche » : allumé, panneau « Ajouter une tâche » et sa recherche', B);
  await fermerPanneau();
  // « + ici » d'un module : la même recherche, pour ce module.
  const mod0 = avant.modules[0].replace(/ · \d+$/, '');
  await p.evaluate(() => document.querySelector('.sva-l2-tab tr.mod .sva-cm-ici').click());
  await p.waitForSelector('#sva-l2-q', { timeout: 10000 });
  B = await barre();
  verif(B.panneau === 'Ajouter une tâche dans « ' + mod0 + ' »', '« + ici » : « Ajouter une tâche dans « ' + mod0 + ' » »', B.panneau);
  await fermerPanneau();
  // Un module se replie d'un clic, et se déplie.
  await p.evaluate(() => document.querySelector('.sva-l2-tab tr.mod .sva-cm-t').click());
  await p.waitForFunction(() => document.querySelector('.sva-l2-tab tr.mod').classList.contains('plie'), null, { timeout: 10000 });
  const plie = await formulaire();
  verif(plie.lignes.length === avant.lignes.length - avant.lignes.filter(l => l.mod === avant.modules[0]).length && plie.modules.join() === avant.modules.join(), 'replié : ses lignes cachées, le module reste avec son nombre', [plie.lignes.length, plie.modules]);
  await p.evaluate(() => document.querySelector('.sva-l2-tab tr.mod .sva-cm-t').click());
  await p.waitForFunction(n => document.querySelectorAll('.sva-l2-tab tr.clic').length === n, avant.lignes.length, { timeout: 10000 });
  // « + Module » : le nom, puis « Ajouter le module ».
  await clic('^\\+ Module$');
  await p.waitForSelector('#sva-l2-mod', { timeout: 10000 });
  verif((await barre()).panneau === 'Nouveau module', '« + Module » : panneau « Nouveau module »');
  await fermerPanneau();
  verif(ecritures().length === 0, 'la barre : aucune requête autre que GET', ecritures());

  // ——— « + Checklist TF Buddy », « fêtes » tapé, la checklist ouverte.
  await ouvrirChecklists();
  B = await barre();
  verif(B.boutons[1][1] && B.panneau === 'Ajouter une checklist TF Buddy', '« + Checklist TF Buddy » : allumé, panneau « Ajouter une checklist TF Buddy »', B);
  await p.fill('#sva-l2-clq', 'fêtes');
  await p.waitForFunction(() => /Période de Fêtes/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  let v = await volet();
  verif(v.res.length === 1 && v.res[0][0] === '1.2.03 · Période de Fêtes' && /^3 tâches · .*11:00/.test(v.res[0][1]), 'la checklist trouvée : son nom, « 3 tâches · » son heure', v.res);
  await p.evaluate(() => document.querySelector('.sva-cl-res tr.clic').click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  v = await volet();
  verif(v.taches.length === 3 && v.taches.every(t => t.coche && !t.off), 'ses 3 tâches, cochées', v.taches);
  verif(v.taches.map(t => t.nom).join(' | ') === 'Dégustation de bûches | Dégustation de galettes | Photo des bons de commande imprimés sur le comptoir', 'dans l\'ordre de la checklist', v.taches.map(t => t.nom));
  verif(v.taches.every(t => t.tfb === 'aussi au magasin' && t.photo === 'photo obligatoire' && t.reponse === 'OK / écart / N/A'), '« aussi au magasin », « photo obligatoire », OK / écart / N/A', v.taches);
  verif(v.dans === 'Période de Fêtes · nouveau module' && v.dansOpts.length === avant.modules.length + 1, 'un seul module pour la checklist : « Période de Fêtes · nouveau module » proposé', [v.dans, v.dansOpts]);
  verif(v.bouton && v.bouton.txt === 'Ajouter 3 tâches' && !v.bouton.off, '« Ajouter 3 tâches »', v.bouton);
  verif(/^La visite contrôle les tâches du magasin telles quelles ; leur module ne vaut que dans le cockpit\.$/.test(v.aide), 'le texte d\'aide de la maquette', v.aide);
  await vue('reel-checklist.png');

  // ——— « Ajouter 3 tâches » : 3 lignes de plus dans « Période de Fêtes », le panneau se ferme, rien n'est écrit.
  await clic('^Ajouter 3 tâches$');
  await p.waitForFunction(n => document.querySelectorAll('.sva-l2-tab tr.clic').length > n, avant.lignes.length, { timeout: 10000 });
  const apres = await formulaire();
  verif(apres.lignes.length === avant.lignes.length + 3, '3 lignes de plus dans le formulaire', [avant.lignes.length, apres.lignes.length]);
  const fetes = apres.lignes.filter(l => /^Période de Fêtes · 3$/.test(l.mod));
  verif(apres.modules.includes('Période de Fêtes · 3') && fetes.length === 3, 'dans un module « Période de Fêtes »', apres.modules);
  verif(fetes.every(l => l.tfb === 'aussi au magasin' && l.photo === 'obligatoire'), 'les lignes ajoutées : aussi au magasin, photo obligatoire', fetes);
  verif(fetes.every(l => l.score === '×1' && l.scoreMu), 'les lignes ajoutées : score ×1 (en gris, la valeur habituelle), comme l\'assistant et le type enregistré', fetes.map(l => l.score));
  verif(!(await p.$('.sva-cb-p')), 'ajoutées : le panneau se ferme');
  verif(ecritures().length === 0, 'aucune requête autre que GET', ecritures());

  // ——— La même checklist reprise une 2e fois : rien n'est ajouté.
  await ouvrirChecklists();
  await p.fill('#sva-l2-clq', 'fêtes');
  await p.waitForFunction(() => /Période de Fêtes/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  await p.evaluate(() => document.querySelector('.sva-cl-res tr.clic').click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  v = await volet();
  verif(v.taches.length === 3 && v.taches.every(t => t.off && !t.coche && t.tfb === 'déjà dans « Période de Fêtes »' && t.gris), '2e reprise : chaque tâche « déjà dans « Période de Fêtes » », grisée, non cochable', v.taches);
  verif(v.bouton && v.bouton.off && v.bouton.txt === 'Rien à ajouter', '2e reprise : « Rien à ajouter »', v.bouton);
  verif((await formulaire()).lignes.length === apres.lignes.length, '2e reprise : le formulaire ne change pas', (await formulaire()).lignes.length);
  await fermerPanneau();

  // ——— Une tâche en pause, une introuvable, une déjà dans le type (même tâche par deux sources) : grisées, non cochables.
  await ouvrirChecklists();
  await p.fill('#sva-l2-clq', 'fermeture');
  await p.waitForFunction(() => /Fermeture du magasin/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  await p.evaluate(() => [...document.querySelectorAll('.sva-cl-res tr.clic')].find(e => /Fermeture/.test(e.textContent)).click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  v = await volet();
  const par = n => v.taches.find(t => t.nom === n) || {};
  verif(par('Caisse comptée et fermée').coche && !par('Caisse comptée et fermée').off, 'une tâche active : cochée');
  verif(v.taches.filter(t => t.nom === 'Caisse comptée et fermée').length === 1, 'une tâche listée deux fois par la checklist : une seule ligne', v.taches.map(t => t.nom));
  verif(par('Alarme enclenchée').off && !par('Alarme enclenchée').coche && par('Alarme enclenchée').gris && par('Alarme enclenchée').tfb === 'en pause dans TF Buddy', 'une tâche en pause : grisée, non cochable', par('Alarme enclenchée'));
  verif(par('Vitrine éteinte').off && !par('Vitrine éteinte').coche && par('Vitrine éteinte').gris && par('Vitrine éteinte').tfb === 'introuvable chez TF Buddy', 'une tâche introuvable : grisée, non cochable', par('Vitrine éteinte'));
  verif(par(DEJA.nom).off && /^déjà dans « .+ »$/.test(par(DEJA.nom).tfb), 'une tâche que le type a déjà : une seule ligne, « déjà dans « module » »', par(DEJA.nom));
  verif(v.bouton && v.bouton.txt === 'Ajouter 1 tâche', '« Ajouter 1 tâche »', v.bouton);
  // « Dans le module » : un seul choix pour toute la checklist.
  verif(v.dans === 'Fermeture du magasin · nouveau module', 'le module proposé : celui de la checklist, nouveau', v.dans);
  await fermerPanneau();

  // ——— Une checklist sans tâche du magasin : le texte d'aide se lit seul.
  await ouvrirChecklists();
  await p.fill('#sva-l2-clq', 'labo');
  await p.waitForFunction(() => /Labo propre/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  await p.evaluate(() => [...document.querySelectorAll('.sva-cl-res tr.clic')].find(e => /Labo/.test(e.textContent)).click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  v = await volet();
  verif(/^Elles entrent dans « Visite · Régulière » à l.enregistrement\.$/.test(v.aide), 'sans tâche du magasin : « Elles entrent dans « Visite · Régulière »… »', v.aide);
  await fermerPanneau();

  // ——— TF Buddy refuse (424) : la liste, puis les tâches. Le message s'affiche, rien n'est ajouté.
  const n0 = (await formulaire()).lignes.length;
  REFUS.liste = true;
  await ouvrirChecklists();
  await p.fill('#sva-l2-clq', 'noël');
  await p.waitForFunction(() => /TF Buddy ne rend pas ses checklists\./.test((document.querySelector('.sva-cl') || {}).textContent || ''), null, { timeout: 10000 });
  v = await volet();
  verif(/TF Buddy ne rend pas ses checklists\./.test(v.etat) && !v.res.length && !v.bouton, 'liste refusée (424) : « TF Buddy ne rend pas ses checklists. », rien à ajouter', v);
  // Le même texte retapé après un refus relit la liste (le refus ne reste pas collé à son chemin).
  REFUS.liste = false;
  await p.fill('#sva-l2-clq', 'noë'); await p.fill('#sva-l2-clq', 'noël');
  await p.waitForFunction(() => /Aucune checklist TF Buddy ne contient « noël »/.test((document.querySelector('.sva-cl') || {}).textContent || ''), null, { timeout: 5000 }).catch(() => {});
  v = await volet();
  verif(/Aucune checklist TF Buddy ne contient « noël »/.test(v.etat), 'le même texte retapé après un refus : la liste est relue', v.etat);
  REFUS.taches = true;
  await p.fill('#sva-l2-clq', 'fêtes');
  await p.waitForFunction(() => /Période de Fêtes/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  await p.evaluate(() => document.querySelector('.sva-cl-res tr.clic').click());
  await p.waitForFunction(() => /TF Buddy ne rend pas les tâches de cette checklist\./.test((document.querySelector('.sva-cl') || {}).textContent || ''), null, { timeout: 10000 });
  v = await volet();
  verif(!v.taches.length && !v.bouton, 'tâches refusées (424) : le message, rien à ajouter', v);
  verif((await formulaire()).lignes.length === n0, 'refus : le formulaire ne change pas');
  REFUS.taches = false;
  await fermerPanneau();

  /* ——— L'ASSISTANT (Task 3) : « + Nouveau type » → « Hygiène renforcée », sur place, 60 min, inopinée → « D'un type » Hygiène et qualité
   * + la checklist « fêtes » → étape 3 → une ligne décochée → étape 4 (affichée seulement : l'écriture est la tâche suivante). */
  // L'assistant à l'écran : titre, étapes, refus, boutons, sources (étape 2), lignes (étape 3), pied.
  const assistant = () => p.evaluate(() => {
    const a = document.querySelector('.sva-as');
    if (!a) { return null; }
    const txt = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : '';
    const etapes = [...a.querySelectorAll('.sva-setapes > li')].map(li => ({ nom: txt(li.querySelector('b')), etat: li.classList.contains('cur') ? 'cur' : li.classList.contains('fait') ? 'fait' : '', sous: txt(li.querySelector('small')) }));
    const sources = [...a.querySelectorAll('.sva-as-src')].map(s => { const cb = s.querySelector('label input[type=checkbox]'), sel = s.querySelector('select');
      return { titre: txt(s.querySelector('label')), coche: !!(cb && cb.checked), on: s.classList.contains('on'), type: sel ? txt(sel.options[sel.selectedIndex]) : null,
        cls: [...s.querySelectorAll('.sva-as-cls tr')].map(tr => { const c2 = tr.querySelector('input[type=checkbox]'); return { coche: !!(c2 && c2.checked), td: [...tr.querySelectorAll('td')].slice(1).map(txt) }; }),
        etat: txt(s.querySelector('.sva-l2-et')) }; });
    let mod = ''; const groupes = [], lignes = [];
    [...a.querySelectorAll('.sva-as-tab tbody tr')].forEach(tr => {
      // Un module : « nom · n », puis sa source et « nouveau module » (sans la flèche ni « + ici »).
      if (tr.classList.contains('mod')) { const c2 = tr.querySelector('.sva-cm-t').cloneNode(true); c2.querySelectorAll('i').forEach(e => e.remove()); const src = c2.querySelector('.sva-cm-src'), s2 = txt(src); if (src) { src.remove(); } mod = txt(c2) + (s2 ? ' ' + s2 : ''); groupes.push(mod); return; }
      if (!tr.classList.contains('clic')) { return; }
      const td = tr.querySelectorAll('td'), cb = tr.querySelector('input[type=checkbox]'), c1 = td[2].cloneNode(true), sm = c1.querySelector('small'), sous = txt(sm);
      if (sm) { sm.remove(); }
      lignes.push({ mod, garde: !!(cb && cb.checked), off: tr.classList.contains('off'), nom: txt(c1), tfb: sous, photo: txt(td[3]), reponse: txt(td[4]), score: txt(td[5]) });
    });
    return { titre: txt(a.querySelector('h3')), etapes, err: txt(a.querySelector('.sva-as-err')), boutons: [...a.querySelectorAll(':scope > .sva-ty-btns button')].map(txt),
      pied: txt(a.querySelector('.sva-as-pied')), sources, groupes, lignes, nom: (a.querySelector('#sva-as-nom') || {}).value };
  });
  const listeTypes = () => p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].map(tr => ({ td: [...tr.querySelectorAll('td')].map(td => td.textContent.trim()), on: tr.classList.contains('on'), brouillon: tr.classList.contains('brouillon') })));
  const bouton = (re) => p.evaluate(s => { const e = [...document.querySelectorAll('.sva-as button')].find(x => new RegExp(s).test(x.textContent.replace(/\s+/g, ' ').trim())); if (!e) { throw new Error('introuvable : ' + s); } e.click(); }, re);
  const source = (re) => p.evaluate(s => { const e = [...document.querySelectorAll('.sva-as-src')].find(x => new RegExp(s).test(x.querySelector('label').textContent)); e.querySelector('label input[type=checkbox]').click(); }, re);
  const cocheCl = (re) => p.evaluate(s => { const tr = [...document.querySelectorAll('.sva-as-cls tr')].find(x => new RegExp(s).test(x.textContent)); tr.querySelector('input[type=checkbox]').click(); }, re);
  const attendre = (fn, arg) => p.waitForFunction(fn, arg, { timeout: 10000 });
  const piedEst = re => attendre(s => new RegExp(s).test(((document.querySelector('.sva-as-pied') || {}).textContent || '').replace(/\s+/g, ' ')), re);
  const ecr0 = ecritures().length;

  // Étape 1 « Le type » : « + Nouveau type » ouvre l'assistant ; une ligne « brouillon » dans la liste, rien d'enregistré.
  await clic('^\\+ Nouveau type$');
  await p.waitForSelector('.sva-as', { timeout: 10000 });
  let A = await assistant();
  verif(A.etapes.map(e => e.nom).join(' | ') === 'Le type | Partir de | Les contrôles | Vérifier et écrire' && A.etapes[0].etat === 'cur', 'l\'assistant : 4 étapes, « Le type » en cours', A.etapes);
  verif(/^Nouveau type/.test(A.titre) && /rien n.est écrit dans TF Buddy avant la dernière étape/.test(A.titre), 'en-tête « Nouveau type · assistant… »', A.titre);
  verif(A.boutons.join(' | ') === 'Suivant | Annuler', 'étape 1 : Suivant, Annuler', A.boutons);
  let L = await listeTypes();
  const nbTitre = await p.$eval('.sva-ty-g h3 small', e => e.textContent.trim());
  verif(nbTitre === TYPES.length + ' · siège seulement', 'le brouillon ne compte pas parmi les types', nbTitre);
  verif(L.length === TYPES.length + 1 && L[L.length - 1].brouillon && L[L.length - 1].on && L[L.length - 1].td[3] === 'brouillon' && L.filter(l => l.on).length === 1, 'la liste : une ligne « brouillon » choisie', L);
  await bouton('^Suivant$');
  await attendre(() => !!(document.querySelector('.sva-as-err') || {}).textContent);
  A = await assistant();
  verif(A.err === 'Le type a besoin d’un nom' || A.err === 'Le type a besoin d\'un nom', 'nom vide : « Suivant » refusé, « Le type a besoin d\'un nom »', A.err);
  verif(A.etapes[0].etat === 'cur', 'refusé : l\'assistant reste à l\'étape 1');
  await p.fill('#sva-as-nom', 'hygiène ET qualité');
  await bouton('^Suivant$');
  await attendre(() => /porte déjà ce nom/.test((document.querySelector('.sva-as-err') || {}).textContent || ''));
  A = await assistant();
  verif(A.err === 'Un type porte déjà ce nom' && A.etapes[0].etat === 'cur', 'nom d\'un type existant : « Un type porte déjà ce nom »', A.err);
  await p.fill('#sva-as-nom', 'Hygiène renforcée');
  await attendre(() => /Hygiène renforcée/.test([...document.querySelectorAll('.sva-ty-liste tr.brouillon')].map(e => e.textContent).join('')));
  // Les règles de l'éditeur : visio ⇒ annoncée (Inopinée grisée) ; durée hors de 15 à 480 refusée.
  await bouton('^Visio$');
  const visio = await p.evaluate(() => { const b2 = [...document.querySelectorAll('.sva-as button')].find(x => x.textContent.trim() === 'Inopinée'); return { off: b2.disabled, annoncee: [...document.querySelectorAll('.sva-as button')].find(x => x.textContent.trim() === 'Annoncée').classList.contains('is-on') }; });
  verif(visio.off && visio.annoncee, 'visio : annoncée, « Inopinée » grisée', visio);
  await bouton('^Sur place$');
  await p.fill('.sva-as .sva-ty-reg input[type=number]', '5'); await p.dispatchEvent('.sva-as .sva-ty-reg input[type=number]', 'change');
  await p.waitForTimeout(150);
  const d5 = await p.$eval('.sva-as .sva-ty-reg input[type=number]', e => e.value);
  verif(d5 === '90', 'durée hors de 15 à 480 : refusée, le champ reprend sa valeur', d5);
  await p.fill('.sva-as .sva-ty-reg input[type=number]', '60'); await p.dispatchEvent('.sva-as .sva-ty-reg input[type=number]', 'change');
  await bouton('^Inopinée$');
  await p.selectOption('.sva-as .sva-ty-reg select', 'operations');
  await p.waitForTimeout(150);
  L = await listeTypes();
  verif(L[L.length - 1].td.slice(0, 4).join(' | ') === 'Hygiène renforcée | sur place | 60 | brouillon', 'le brouillon suit : nom, mode, durée', L[L.length - 1]);
  verif(ecritures().length === ecr0, 'étape 1 : rien n\'est écrit', ecritures());
  await vue('reel-assistant-1.png');

  // Étape 2 « Partir de » : de rien, d'un type, de checklists (plusieurs) ; le pied compte les contrôles proposés, sans doublon.
  await bouton('^Suivant$');
  await attendre(() => /Partir de/.test((document.querySelector('.sva-as .sva-se.cur') || {}).textContent || ''));
  A = await assistant();
  verif(A.etapes[0].etat === 'fait' && A.etapes[0].sous === 'Hygiène renforcée · sur place · 60 min', 'étape 1 faite : « Hygiène renforcée · sur place · 60 min »', A.etapes[0]);
  // Quatre sources depuis le 17/12/2026 : « De questions écrites » (vérifiée par ../questions/reel.js).
  verif(A.sources.map(s => s.titre).join(' | ') === 'De rien | D’un type de visite | De checklists TF Buddy | De questions écrites', 'quatre sources : de rien, d\'un type, de checklists, de questions écrites', A.sources.map(s => s.titre));
  verif(A.boutons.join(' | ') === 'Suivant | Précédent | Annuler', 'étape 2 : Suivant, Précédent, Annuler', A.boutons);
  verif(/^0 contrôle proposé à l.étape suivante\.$/.test(A.pied), 'de rien : « 0 contrôle proposé à l\'étape suivante. »', A.pied);
  await source('un type de visite');
  await attendre(() => !!document.querySelector('.sva-as-src select'));
  const opts = await p.$$eval('.sva-as-src select option', os => os.map(o => o.textContent.trim()));
  verif(opts.length === FIXES.length && opts.includes('Hygiène et qualité · 12 contrôles') && !opts.some(o => /Suivi plan|Revisite/.test(o)), 'la liste des types : les types non dynamiques, et leurs contrôles', opts);
  await p.selectOption('.sva-as-src select', 'hygiene');
  await piedEst('^12 contrôles proposés');
  A = await assistant();
  verif(!A.sources[0].coche && A.sources[1].coche && A.sources[1].type === 'Hygiène et qualité · 12 contrôles', '« De rien » décochée, « D\'un type » Hygiène et qualité', A.sources);
  await source('De checklists');
  await p.waitForSelector('#sva-as-clq', { timeout: 10000 });
  await p.fill('#sva-as-clq', 'fêtes');
  await attendre(() => /Période de Fêtes/.test((document.querySelector('.sva-as-cls') || {}).textContent || ''));
  await cocheCl('Période de Fêtes');
  await piedEst('^15 contrôles proposés à l.étape suivante\\.$');
  // Une 2e checklist, dont une tâche est aussi dans Hygiène et qualité (et une autre listée deux fois) : chacune compte une fois.
  await p.fill('#sva-as-clq', 'fermeture');
  await attendre(() => /Fermeture/.test((document.querySelector('.sva-as-cls') || {}).textContent || ''));
  A = await assistant();
  verif(A.sources[2].cls.length === 2 && A.sources[2].cls[0].coche && /Période de Fêtes/.test(A.sources[2].cls[0].td[0]), 'la checklist cochée reste listée quand la recherche change', A.sources[2].cls);
  await cocheCl('Fermeture');
  await piedEst('^16 contrôles proposés').catch(() => {});
  A = await assistant();
  verif(/^16 contrôles proposés à l.étape suivante\.$/.test(A.pied), 'deux checklists : 12 + 3 + 1 = 16 — la tâche du type et de la checklist une fois, la tâche listée deux fois une fois, la pause et l\'introuvable écartées', A.pied);
  await cocheCl('Fermeture'); await piedEst('^15 contrôles');
  // TF Buddy refuse les tâches d'une checklist : le message, « Suivant » refusé ; décochée puis recochée, elle est relue.
  REFUS.taches = true;
  await p.fill('#sva-as-clq', 'labo');
  await attendre(() => /Labo propre/.test((document.querySelector('.sva-as-cls') || {}).textContent || ''));
  await cocheCl('Labo propre');
  await attendre(() => /TF Buddy ne rend pas les tâches de cette checklist/.test((document.querySelector('.sva-as') || {}).textContent || ''));
  await bouton('^Suivant$');
  await p.waitForTimeout(150);
  A = await assistant();
  verif(/TF Buddy ne rend pas les tâches de cette checklist/.test(A.err) && A.etapes[1].etat === 'cur', 'tâches refusées (424) : « Suivant » refusé avec le message', A.err);
  REFUS.taches = false;
  await cocheCl('Labo propre'); await cocheCl('Labo propre');
  await piedEst('^17 contrôles').catch(() => {});
  A = await assistant();
  verif(/^17 contrôles proposés/.test(A.pied), 'décochée puis recochée : relue (15 + 2 = 17)', A.pied);
  await cocheCl('Labo propre'); await piedEst('^15 contrôles');
  await p.fill('#sva-as-clq', 'fêtes');
  await attendre(() => (document.querySelectorAll('.sva-as-cls tr') || []).length === 1);
  verif(ecritures().length === ecr0, 'étape 2 : rien n\'est écrit', ecritures());
  await vue('reel-assistant-2.png');

  // Étape 3 « Les contrôles » : par module, « Vient de », à garder ou non ; une tâche du magasin ne descend pas sous « obligatoire ».
  await bouton('^Suivant$');
  await p.waitForSelector('.sva-as-tab', { timeout: 10000 });
  A = await assistant();
  verif(A.etapes[1].sous === 'Hygiène et qualité, 1 checklist TF Buddy', 'étape 2 faite : « Hygiène et qualité, 1 checklist TF Buddy »', A.etapes[1]);
  verif(A.groupes.join(' | ') === 'Hygiène · 5 d’Hygiène et qualité | Qualité · 4 d’Hygiène et qualité | Nettoyage · 3 d’Hygiène et qualité | Période de Fêtes · 3 de la checklist 1.2.03 · nouveau module', 'groupées par module, leur source dans l\'en-tête ; « Période de Fêtes », nouveau module', A.groupes);
  verif(A.lignes.length === 15 && A.lignes.every(l => l.garde && !l.off), '15 lignes, toutes gardées', A.lignes.length);
  verif(A.lignes.slice(0, 12).every(l => /d’Hygiène et qualité$/.test(l.mod) && l.tfb === '') && A.lignes.slice(12).every(l => /de la checklist 1\.2\.03/.test(l.mod) && l.tfb === 'aussi au magasin' && l.photo === 'obligatoire' && l.score === '×1'),
    'la source au module (le type, ou le numéro de la checklist) ; sous le nom : « aussi au magasin » ; photo obligatoire, ×1', A.lignes.map(l => [l.mod, l.tfb, l.photo, l.score]));
  const B3 = await barre();
  verif(JSON.stringify(B3.boutons.map(x => x[0])) === JSON.stringify(['+ Tâche', '+ Checklist TF Buddy', '+ Module']) && /^15 gardés sur 15 · 4 modules$/.test(B3.sous), 'étape 3 : la barre « Contrôles », « 15 gardés sur 15 · 4 modules »', B3);
  verif(A.lignes.map(l => l.nom).join('|') === HYG.formulaire.map(l => TACHE[l.tache].nom).concat(['Dégustation de bûches', 'Dégustation de galettes', 'Photo des bons de commande imprimés sur le comptoir']).join('|'), 'dans l\'ordre : le type, puis la checklist', A.lignes.map(l => l.nom));
  verif(A.boutons.join(' | ') === 'Suivant | Précédent | Annuler', 'étape 3 : Suivant, Précédent, Annuler', A.boutons);
  const caseDe = nom => p.evaluate(n => [...document.querySelectorAll('.sva-as-tab tr.clic')].find(tr => tr.querySelectorAll('td')[2].firstChild.textContent.trim() === n).querySelector('input[type=checkbox]').click(), nom);
  const ligneDe = nom => p.evaluate(n => [...document.querySelectorAll('.sva-as-tab tr.clic')].find(tr => tr.querySelectorAll('td')[2].firstChild.textContent.trim() === n).click(), nom);
  await caseDe('Allergènes affichés et à jour');
  await attendre(() => [...document.querySelectorAll('.sva-as-tab tr.clic.off')].length === 1);
  A = await assistant();
  const allerg = A.lignes.find(l => l.nom === 'Allergènes affichés et à jour');
  verif(allerg && !allerg.garde && allerg.off, 'une ligne décochée : grisée, toujours visible', allerg);
  verif(A.groupes[1] === 'Qualité · 3 sur 4 d’Hygiène et qualité', 'le module compte les lignes gardées : « 3 sur 4 »', A.groupes);
  verif(/^14 contrôles gardés sur 15 · 4 modules\. Une ligne s.ouvre d.un clic pour régler sa photo, sa réponse et son score\.$/.test(A.pied), 'pied : « 14 contrôles gardés sur 15 · 4 modules… »', A.pied);
  // Une tâche du magasin qui demande la photo : « Aucune » et « Facultative » grisées ; nom et néerlandais grisés.
  await ligneDe('Dégustation de bûches');
  await p.waitForSelector('.sva-as .sva-l2-ed', { timeout: 10000 });
  const ed = await p.evaluate(() => { const e = document.querySelector('.sva-as .sva-l2-ed');
    const photo = [...e.querySelectorAll('.seg button')].filter(b2 => /^(Aucune|Facultative|Obligatoire)$/.test(b2.textContent.trim())).map(b2 => [b2.textContent.trim(), b2.disabled, b2.classList.contains('is-on'), b2.title]);
    const ins = [...e.querySelectorAll('input.mko-inp')].slice(0, 2).map(i => i.disabled);
    return { photo, ins, texte: e.textContent.replace(/\s+/g, ' ') }; });
  verif(JSON.stringify(ed.photo.map(x => x.slice(0, 3))) === JSON.stringify([['Aucune', true, false], ['Facultative', true, false], ['Obligatoire', false, true]]) && ed.photo[0][3] === 'La tâche TF Buddy demande la photo',
    'tâche du magasin qui demande la photo : rien sous « obligatoire »', ed.photo);
  verif(ed.ins.every(Boolean) && /Se change dans Contrôles\./.test(ed.texte), 'nom et néerlandais grisés, « Se change dans Contrôles. »', ed);
  await bouton('^Fermer$');
  await attendre(() => !document.querySelector('.sva-as .sva-l2-ed'));
  // Une tâche de visite : sa photo se change, gardée à l'écran (rien n'est envoyé).
  await ligneDe('Sol zone production propre');
  await p.waitForSelector('.sva-as .sva-l2-ed', { timeout: 10000 });
  await bouton('^Obligatoire$');
  await attendre(() => [...document.querySelectorAll('.sva-as-tab tr.clic')].find(tr => /Sol zone/.test(tr.textContent)).querySelectorAll('td')[3].textContent.trim() === 'obligatoire');
  await bouton('^Aucune$'); await bouton('^Fermer$');
  await attendre(() => !document.querySelector('.sva-as .sva-l2-ed'));
  // ↓ puis ↑ : l'ordre change, puis revient.
  await p.evaluate(() => [...document.querySelectorAll('.sva-as-tab tr.clic')][0].querySelector('button[title="Descendre"]').click());
  await p.waitForTimeout(150);
  const bas = (await assistant()).lignes.slice(0, 2).map(l => l.nom);
  verif(bas[1] === 'Sol zone production propre', '↓ : la ligne descend d\'un cran', bas);
  await p.evaluate(() => [...document.querySelectorAll('.sva-as-tab tr.clic')][1].querySelector('button[title="Monter"]').click());
  await p.waitForTimeout(150);
  verif((await assistant()).lignes[0].nom === 'Sol zone production propre', '↑ : elle remonte');
  verif(ecritures().length === ecr0, 'étape 3 : rien n\'est écrit', ecritures());
  await vue('reel-assistant-3.png');
  // Tout décocher : « Suivant » refusé.
  for (let i = 0; i < 20; i++) { const n = await p.evaluate(() => { const c2 = document.querySelector('.sva-as-tab tr.clic input[type=checkbox]:checked'); if (c2) { c2.click(); } return !!c2; }); if (!n) { break; } await p.waitForTimeout(40); }
  await bouton('^Suivant$');
  await p.waitForTimeout(150);
  A = await assistant();
  verif(A.err === 'Un formulaire a au moins un contrôle' && A.etapes[2].etat === 'cur' && A.lignes.length === 15, 'tout décoché : « Suivant » refusé, « Un formulaire a au moins un contrôle » ; les lignes restent', A.err);
  for (let i = 0; i < 20; i++) { const n = await p.evaluate(() => { const c2 = [...document.querySelectorAll('.sva-as-tab tr.clic input[type=checkbox]')].find(x => !x.checked && !/Allergènes/.test(x.closest('tr').textContent)); if (c2) { c2.click(); } return !!c2; }); if (!n) { break; } await p.waitForTimeout(40); }
  // Étape 4 : affichée (l'écriture est la tâche suivante).
  await bouton('^Suivant$');
  await attendre(() => /Vérifier et écrire/.test((document.querySelector('.sva-as .sva-se.cur') || {}).textContent || ''));
  A = await assistant();
  verif(A.etapes[2].sous === '14 contrôles · 4 modules', 'étape 3 faite : « 14 contrôles · 4 modules »', A.etapes[2]);
  verif(ecritures().length === ecr0, 'étape 4 : rien n\'est écrit avant « Écrire dans TF Buddy »', ecritures());
  // Annuler ne laisse rien : ni type dans la liste, ni écriture.
  await bouton('^Précédent$'); await p.waitForSelector('.sva-as-tab');
  await bouton('^Précédent$'); await p.waitForSelector('.sva-as-src');
  await bouton('^Annuler$');
  await attendre(() => !document.querySelector('.sva-as'));
  L = await listeTypes();
  verif(L.length === TYPES.length && !L.some(l => l.brouillon || /Hygiène renforcée/.test(l.td[0])), 'Annuler : aucun type de plus dans la liste', L.map(l => l.td[0]));
  verif(ecritures().length === ecr0, 'Annuler : aucune requête d\'écriture', ecritures());

  // « Assistant du type » sur Hygiène et qualité : l'étape 2, ses contrôles déjà dedans ; un type dynamique n'a pas d'assistant.
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tr')].find(e => /Hygiène et/.test(e.textContent)).click());
  await attendre(() => /Hygiène et qualité/.test(document.querySelector('.sva-ty-d h3').textContent));
  await clic('^Assistant du type$');
  await p.waitForSelector('.sva-as', { timeout: 10000 });
  A = await assistant();
  verif(/^Hygiène et qualité/.test(A.titre) && A.etapes[0].etat === 'fait' && A.etapes[1].etat === 'cur', '« Assistant du type » : le type, à l\'étape 2', A);
  verif(A.sources[1].coche && A.sources[1].type === 'Hygiène et qualité · 12 contrôles' && /^12 contrôles proposés/.test(A.pied), 'ses contrôles déjà dedans : « D\'un type » Hygiène et qualité, 12 contrôles', A.sources[1]);
  L = await listeTypes();
  verif(L.length === TYPES.length && L.find(l => l.on).td[0] === 'Hygiène et qualité', 'la liste : le type choisi, pas de brouillon', L.filter(l => l.on));
  await bouton('^Suivant$');
  await p.waitForSelector('.sva-as-tab', { timeout: 10000 });
  A = await assistant();
  verif(A.lignes.length === 12 && A.lignes.every(l => /d’Hygiène et qualité$/.test(l.mod)), 'à l\'étape 3 : ses 12 contrôles', A.lignes.map(l => l.mod));
  await bouton('^Précédent$'); await p.waitForSelector('.sva-as-src');
  await bouton('^Annuler$');
  await attendre(() => !document.querySelector('.sva-as'));
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tr')].find(e => /Suivi plan/.test(e.textContent)).click());
  await attendre(() => /Suivi plan/.test(document.querySelector('.sva-ty-d h3').textContent));
  const dyn = await p.evaluate(() => [...document.querySelectorAll('.sva-ty-d button')].some(b2 => /Assistant du type/.test(b2.textContent)));
  verif(!dyn, 'un type dynamique : pas de bouton « Assistant du type »');

  // « Dupliquer » pendant l'assistant : l'assistant se ferme, une seule copie, la choisie ; rien d'autre (ni brouillon, ni écriture).
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tr')].find(e => /Hygiène et/.test(e.textContent)).click());
  await attendre(() => /Hygiène et qualité/.test(document.querySelector('.sva-ty-d h3').textContent));
  await clic('^\\+ Nouveau type$');
  await p.waitForSelector('.sva-as', { timeout: 10000 });
  await p.fill('#sva-as-nom', 'Hygiène renforcée');
  await clic('^Dupliquer « Hygiène et qualité »$');
  await attendre(() => !document.querySelector('.sva-as')).catch(() => {});
  verif(!(await p.$('.sva-as')), 'Dupliquer pendant l\'assistant : l\'assistant se ferme');
  L = await listeTypes();
  const copies = L.filter(l => / \(copie\)$/.test(l.td[0]));
  verif(L.length === TYPES.length + 1 && copies.length === 1 && copies[0].td[0] === 'Hygiène et qualité (copie)' && copies[0].on && L.filter(l => l.on).length === 1
    && !L.some(l => l.brouillon || /Hygiène renforcée/.test(l.td[0])), 'Dupliquer : une seule copie, choisie, pas de brouillon', L.map(l => [l.td[0], l.on]));
  verif(/Hygiène et qualité \(copie\)/.test(await p.$eval('.sva-ty-d h3', e => e.textContent)), 'la copie est le type ouvert');

  // Un contrôle ouvert dans le type se ferme quand l'assistant s'ouvre (rien de changé : rien n'est envoyé).
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(e => /^Hygiène et qualité$/.test(e.querySelector('td').textContent.trim())).click());
  await attendre(() => /^Hygiène et qualitéAssistant du type$/.test(document.querySelector('.sva-ty-d h3').textContent.trim()));
  await p.evaluate(() => [...document.querySelectorAll('.sva-l2-tab tr.clic')][0].click());
  await p.waitForSelector('.sva-l2-tab .sva-l2-ed', { timeout: 10000 });
  await clic('^Assistant du type$');
  await p.waitForSelector('.sva-as', { timeout: 10000 });
  await bouton('^Annuler$');
  await attendre(() => !document.querySelector('.sva-as'));
  await p.waitForSelector('.sva-l2-tab', { timeout: 10000 });
  verif(!(await p.$('.sva-l2-tab .sva-l2-ed')), 'ouvrir l\'assistant ferme le contrôle ouvert du type');
  verif(ecritures().length === 0, 'tout le geste jusqu\'ici : aucune requête autre que GET', ecritures());

  // ——— Étape 4 « Vérifier et écrire » (Task 4). La page relue (rien de l'écran d'avant), le chemin de la maquette : « Hygiène
  // renforcée », sur place, 60 min, inopinée ; d'Hygiène et qualité et de « 1.2.03 · Période de Fêtes » ; « Allergènes » décochée.
  const GATE = 'Écritures dans TF Buddy fermées : l\'essai sur l\'environnement de test n\'a pas encore conclu.';
  const memeTexte = (a, b2) => String(a || '').replace(/’/g, '\'') === String(b2 || '').replace(/’/g, '\'');
  const resume = () => p.evaluate(() => {
    const a = document.querySelector('.sva-as'); if (!a) { return null; }
    const txt = e => e ? e.textContent.replace(/\s+/g, ' ').trim() : '';
    const bt = [...a.querySelectorAll(':scope > .sva-ty-btns button')].find(x => /^Écri/.test(txt(x)));
    return { lignes: [...a.querySelectorAll('.sva-as-res tr')].map(tr => [...tr.querySelectorAll('td')].map(txt)), titre: txt(a.querySelector('.sva-as-part-h')),
      part: [...a.querySelectorAll('.sva-as-part li')].map(txt), note: txt(a.querySelector('.sva-as-note')), ops: [...a.querySelectorAll('.sva-as-err .sva-l2-ops li')].map(txt),
      bouton: bt ? { txt: txt(bt), off: bt.disabled } : null };
  });
  const ecritsDepuis = n => ECRITS.slice(n).map(e => e.m + ' ' + e.chemin);
  const TYPES0 = TYPES.length;
  // Le chemin de la maquette jusqu'à l'étape 4, la page relue (la porte est lue avec les contrôles, à l'ouverture de l'onglet).
  const jusquA4 = async () => {
  await p.reload({ waitUntil: 'load' });
  await p.waitForFunction(() => [...document.querySelectorAll('button')].some(e => /^\s*Types de visite\s*$/.test(e.textContent)), null, { timeout: 30000 });
  await clic('^Types de visite$');
  await p.waitForSelector('.sva-l2-tab', { timeout: 30000 });
  // Hygiène et qualité choisie d'abord, comme dans la maquette (« Dupliquer « Hygiène et qualité » » sous la liste).
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(e => /^Hygiène et qualité$/.test(e.querySelector('td').textContent.trim())).click());
  await attendre(() => /^Hygiène et qualitéAssistant du type$/.test(document.querySelector('.sva-ty-d h3').textContent.trim()));
  await clic('^\\+ Nouveau type$');
  await p.waitForSelector('.sva-as', { timeout: 10000 });
  await p.fill('#sva-as-nom', 'Hygiène renforcée');
  await p.fill('.sva-as .sva-ty-reg input[type=number]', '60'); await p.dispatchEvent('.sva-as .sva-ty-reg input[type=number]', 'change');
  await bouton('^Inopinée$');
  await bouton('^Suivant$');
  await attendre(() => /Partir de/.test((document.querySelector('.sva-as .sva-se.cur') || {}).textContent || ''));
  await source('un type de visite');
  await attendre(() => !!document.querySelector('.sva-as-src select'));
  await p.selectOption('.sva-as-src select', 'hygiene');
  await piedEst('^12 contrôles proposés');
  await source('De checklists');
  await p.waitForSelector('#sva-as-clq', { timeout: 10000 });
  await p.fill('#sva-as-clq', 'fêtes');
  await attendre(() => /Période de Fêtes/.test((document.querySelector('.sva-as-cls') || {}).textContent || ''));
  await cocheCl('Période de Fêtes');
  await piedEst('^15 contrôles proposés');
  await bouton('^Suivant$');
  await p.waitForSelector('.sva-as-tab', { timeout: 10000 });
  await caseDe('Allergènes affichés et à jour');
  await attendre(() => [...document.querySelectorAll('.sva-as-tab tr.clic.off')].length === 1);
  await bouton('^Suivant$');
  await attendre(() => /Vérifier et écrire/.test((document.querySelector('.sva-as .sva-se.cur') || {}).textContent || ''));
  };
  const RESUME = [['Type', 'Hygiène renforcée · sur place · 60 min · inopinée · rapport automatique : non'],
    ['Checklist TF Buddy', '« Visite · Hygiène renforcée » — nouvelle'],
    ['Contrôles', '14, dans 4 modules : Hygiène 5, Qualité 3, Nettoyage 3, Période de Fêtes 3'],
    ['Tâches de visite reprises', '11, de « Hygiène et qualité » — aucune recréée'],
    ['Tâches du magasin', '3, de « 1.2.03 · Période de Fêtes » — jamais modifiées'],
    ['Tâches créées', '0']];
  const PART = ['Créer la checklist « Visite · Hygiène renforcée », sans poste ni heure.', 'Y ajouter les 14 tâches.', 'Les ranger dans l\'ordre des contrôles.',
    'Relire la checklist : le type n\'est enregistré que si l\'ordre relu est le bon.'];

  // ——— Porte fermée (Task 5) : GET /visites/controles rend ecrituresOuvertes faux. L'étape 4 montre le même résumé, puis l'encadré
  // sous « Ce qui part dans TF Buddy » ; « Écrire dans TF Buddy » est grisé, et même forcé (disabled ôté), le clic n'envoie rien.
  const FERME = ['Écritures dans TF Buddy fermées : l’essai sur l’environnement de test n’a pas encore conclu.',
    'Rien n’est écrit, le type non plus : il s’écrira en une fois, avec son formulaire, quand l’essai aura conclu.'];
  const ferme = () => p.evaluate(() => { const e = document.querySelector('.sva-as .sva-as-ferme'); if (!e) { return null; }
    const cs = getComputedStyle(e), suivant = e.nextElementSibling, avant = e.previousElementSibling;
    return { lignes: [...e.querySelectorAll('p')].map(x => x.textContent), texte: e.textContent.replace(/\s+/g, ' ').trim(), fond: cs.backgroundColor,
      bords: [cs.borderTopWidth, cs.borderRightWidth, cs.borderBottomWidth, cs.borderLeftWidth], couleurs: [cs.borderTopColor, cs.borderRightColor, cs.borderBottomColor, cs.borderLeftColor],
      rayon: cs.borderTopLeftRadius, apres: avant ? avant.className : '', puis: suivant ? suivant.className : '' }; });
  PORTE.ouverte = false;
  const nFerme = appels.length;
  await jusquA4();
  let Z = await resume();
  let F = await ferme();
  verif(JSON.stringify(Z.lignes) === JSON.stringify(RESUME) && Z.part.length === PART.length, 'porte fermée : l\'étape 4 garde son résumé et « Ce qui part dans TF Buddy »', Z.lignes);
  verif(F && JSON.stringify(F.lignes) === JSON.stringify(FERME), 'porte fermée : l\'encadré, ses deux lignes au texte exact', F);
  verif(F.fond === 'rgb(251, 248, 244)' && F.bords.every(w => w === F.bords[0] && parseFloat(w) > 0 && parseFloat(w) <= 1) && F.couleurs.every(c2 => c2 === F.couleurs[0])
    && parseFloat(F.rayon) > 0, 'porte fermée : l\'encadré a un fond #FBF8F4, un bord fin et le même sur les quatre côtés (pas de bande), des coins arrondis', F);
  verif(F.apres === 'sva-as-part' && F.puis === 'sva-ty-btns', 'porte fermée : l\'encadré est sous la liste, au-dessus des boutons', F);
  verif(Z.bouton && Z.bouton.txt === 'Écrire dans TF Buddy' && Z.bouton.off === true, 'porte fermée : « Écrire dans TF Buddy » grisé (disabled)', Z.bouton);
  verif(await p.evaluate(() => { const bt = [...document.querySelectorAll('.sva-as > .sva-ty-btns button')].find(x => /^Écri/.test(x.textContent.trim())); return bt.className === 'cx-btn prim'; }),
    'porte fermée : le même bouton, la même classe (cx-btn prim)');
  A = await assistant();
  verif(A.boutons.join(' | ') === 'Écrire dans TF Buddy | Précédent', 'porte fermée : « Précédent » reste', A.boutons);
  await vue('reel-assistant-ferme.png');
  // Le clic forcé : le bouton réactivé à la main, cliqué deux fois ; la garde de assistantEcrire ne fait aucun appel.
  await p.evaluate(() => { const bt = [...document.querySelectorAll('.sva-as > .sva-ty-btns button')].find(x => /^Écri/.test(x.textContent.trim())); bt.disabled = false; bt.click(); bt.click(); });
  await p.waitForTimeout(600);
  const ecritsFerme = appels.slice(nFerme).filter(a => !/^GET /.test(a) && !/^POST \/ecrans\/(vue|rail)/.test(a));
  verif(ECRITS.length === 0 && ecritsFerme.length === 0, 'porte fermée : un clic forcé n\'envoie aucune écriture (aucun PUT ni POST)', ecritsFerme);
  A = await assistant();
  verif(A.etapes[3].etat === 'cur' && !A.err, 'porte fermée : l\'assistant reste à l\'étape 4, sans message d\'erreur', A);
  PORTE.ouverte = true;

  // ——— Porte ouverte : rien ne change (bouton actif, pas d'encadré).
  await jusquA4();
  Z = await resume();
  verif(!(await ferme()), 'porte ouverte : pas d\'encadré', await ferme());
  verif(JSON.stringify(Z.lignes) === JSON.stringify(RESUME), 'étape 4 : le résumé de la maquette — type, checklist nouvelle, 14 contrôles dans 4 modules, 11 tâches de visite, 3 du magasin, 0 créée', Z.lignes);
  verif(Z.note === '', 'rien d\'autre en attente : pas de mention des autres types', Z.note);
  verif(Z.titre === 'Ce qui part dans TF Buddy' && Z.part.length === PART.length && Z.part.every((t, i) => memeTexte(t, PART[i])), '« Ce qui part dans TF Buddy » : les 4 opérations de la maquette', Z.part);
  A = await assistant();
  verif(A.boutons.join(' | ') === 'Écrire dans TF Buddy | Précédent' && Z.bouton && !Z.bouton.off, 'étape 4 : « Écrire dans TF Buddy », « Précédent »', A.boutons);
  verif(ECRITS.length === 0, 'étape 4 affichée : rien n\'est écrit', ecritsDepuis(0));
  await vue('reel-assistant-4.png');

  // Deux réglages changés à l'étape 3 : la photo d'une tâche de visite, le score d'une tâche du magasin.
  await bouton('^Précédent$'); await p.waitForSelector('.sva-as-tab', { timeout: 10000 });
  await ligneDe('Sol zone production propre');
  await p.waitForSelector('.sva-as .sva-l2-ed', { timeout: 10000 });
  await bouton('^Obligatoire$');
  await attendre(() => [...document.querySelectorAll('.sva-as-tab tr.clic')].find(tr => /Sol zone/.test(tr.textContent)).querySelectorAll('td')[3].textContent.trim() === 'obligatoire');
  await bouton('^Fermer$'); await attendre(() => !document.querySelector('.sva-as .sva-l2-ed'));
  await ligneDe('Dégustation de bûches');
  await p.waitForSelector('.sva-as .sva-l2-ed', { timeout: 10000 });
  await p.evaluate(() => { const s2 = [...document.querySelectorAll('.sva-as .sva-l2-ed select')].find(x => [...x.options].some(o => o.textContent.trim() === '×2'));
    s2.value = '2'; s2.dispatchEvent(new Event('change', { bubbles: true })); });
  await attendre(() => [...document.querySelectorAll('.sva-as-tab tr.clic')].find(tr => /bûches/.test(tr.textContent)).querySelectorAll('td')[5].textContent.trim() === '×2');
  await bouton('^Fermer$'); await attendre(() => !document.querySelector('.sva-as .sva-l2-ed'));
  await bouton('^Suivant$');
  await attendre(() => /Vérifier et écrire/.test((document.querySelector('.sva-as .sva-se.cur') || {}).textContent || ''));
  Z = await resume();
  verif(Z.part.length === 5 && /2 contrôles/.test(Z.part[4]), '« Ce qui part » : les réglages de 2 contrôles en plus', Z.part);
  verif(ECRITS.length === 0, 'réglages changés : rien n\'est écrit avant « Écrire dans TF Buddy »', ecritsDepuis(0));

  // La porte fermée (409) au formulaire : le message tel quel, l'assistant reste à l'étape 4 avec tout son état ; le type existe.
  const SOL = DEJA.tache, BUCHES = 3919;
  const attendus = HYG.formulaire.filter(l => TACHE[l.tache].ref !== 'allergenes').map(l => l.tache).concat([3919, 3921, 3920]);
  REFUS_E.formulaire = { statut: 409, corps: { error: GATE, statut: 409 } };
  await bouton('^Écrire dans TF Buddy$');
  await attendre(() => /fermées/.test((document.querySelector('.sva-as-err') || {}).textContent || ''));
  await attendre(() => !!document.querySelector('.sva-as > .sva-ty-btns button:not([disabled])'));
  A = await assistant(); Z = await resume();
  verif(memeTexte(A.err, GATE), '409 : le message de la porte, tel quel', A.err);
  verif(A.etapes[3].etat === 'cur' && JSON.stringify(Z.lignes) === JSON.stringify(RESUME) && Z.part.length === 5, '409 : l\'assistant reste à l\'étape 4, avec son état', { etapes: A.etapes, lignes: Z.lignes });
  let E1 = ecritsDepuis(0);
  const cadre1 = ECRITS[0] && ECRITS[0].corps, nouveau = cadre1 && cadre1.types.find(t => t.nom === 'Hygiène renforcée');
  const CODE = nouveau ? nouveau.code : '';
  verif(E1.join(' | ') === 'PUT /visites/cadre | PUT /visites/types/' + CODE + '/formulaire', '« Écrire » : PUT /visites/cadre, puis PUT /visites/types/<code>/formulaire', E1);
  verif(cadre1.types.length === TYPES0 + 1 && nouveau.copieDe === 'hygiene' && nouveau.mode === 'sur_place' && nouveau.duree === 60 && nouveau.annoncee === false && nouveau.rapportAuto === false
    && cadre1.types.filter(t => t.copieDe).length === 1 && cadre1.types.every(t => !('checklist' in t) && !('taches' in t) && !('formulaire' in t)),
    'PUT /visites/cadre : tous les types, le nouveau avec copieDe « hygiene », sans checklist, tâches ni formulaire', cadre1.types.map(t => [t.code, t.nom, t.copieDe]));
  const form1 = ECRITS[1].corps.controles;
  verif(JSON.stringify(form1.map(l => l.tache)) === JSON.stringify(attendus) && form1.every(l => l.nouvelle === null)
    && form1.slice(11).every(l => l.moduleNom === 'Période de Fêtes') && form1.slice(0, 11).every(l => !('moduleNom' in l)),
    'le formulaire : les 14 lignes gardées seules, dans l\'ordre ; le module nouveau avec son nom', form1);
  await attendre(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].some(tr => !tr.classList.contains('brouillon') && /Hygiène renforcée/.test(tr.textContent)));
  L = await listeTypes();
  verif(L.length === TYPES0 + 1 && !L.some(l => l.brouillon) && L.filter(l => /Hygiène renforcée/.test(l.td[0])).length === 1 && L.find(l => l.on).td[0] === 'Hygiène renforcée',
    '409 : le type est dans la liste (relue), une fois, choisi ; plus de brouillon', L.map(l => [l.td[0], l.on, l.brouillon]));

  // TF Buddy refuse (424, avec les opérations) : le message et les opérations refusées ; relancer garde le même code, sans copieDe.
  REFUS_E.formulaire = { statut: 424, corps: { error: 'TF Buddy n’a pas l’ordre demandé : le formulaire du type n’est pas changé', statut: 424,
    operations: [{ quoi: 'Ajouter « Dégustation de bûches »', ok: true, code: 201 }, { quoi: 'Ordre de la checklist', ok: false, code: 500, erreur: 'HTTP 500' }], checklist: 299, relu: [] } };
  let e0 = ECRITS.length;
  await bouton('^Écrire dans TF Buddy$');
  await attendre(() => /ordre demandé/.test((document.querySelector('.sva-as-err') || {}).textContent || ''));
  await attendre(() => !!document.querySelector('.sva-as > .sva-ty-btns button:not([disabled])'));
  A = await assistant(); Z = await resume();
  verif(/^TF Buddy n.a pas l.ordre demandé : le formulaire du type n.est pas changé/.test(A.err) && JSON.stringify(Z.ops) === JSON.stringify(['Ordre de la checklist : HTTP 500']),
    '424 : le message et la liste des opérations refusées', { err: A.err, ops: Z.ops });
  verif(A.etapes[3].etat === 'cur' && JSON.stringify(Z.lignes) === JSON.stringify(RESUME), '424 : l\'assistant reste à l\'étape 4, avec son état');
  E1 = ecritsDepuis(e0);
  const cadre2 = ECRITS[e0].corps;
  verif(E1.join(' | ') === 'PUT /visites/cadre | PUT /visites/types/' + CODE + '/formulaire' && cadre2.types.length === TYPES0 + 1
    && cadre2.types.filter(t => t.nom === 'Hygiène renforcée').map(t => t.code).join() === CODE && !cadre2.types.some(t => t.copieDe),
    'relancer : PUT /visites/cadre avec le même code, sans copieDe — pas de second type', cadre2.types.map(t => [t.code, t.nom, t.copieDe]));
  verif(TYPES.length === TYPES0 + 1 && TYPES.filter(t => t.nom === 'Hygiène renforcée').length === 1, 'un seul type « Hygiène renforcée » enregistré', TYPES.map(t => t.nom));

  // Le formulaire écrit, un réglage refusé : la tâche refusée est dite, l'assistant reste ; relancer n'envoie que ce qui reste.
  REFUS_E.formulaire = null;
  REFUS_E.controles[BUCHES] = { statut: 422, corps: { error: 'Module attendu : la tâche n° 3919 n’est dans aucun formulaire et sa sous-catégorie n’en donne pas', statut: 422 } };
  e0 = ECRITS.length;
  await bouton('^Écrire dans TF Buddy$');
  await attendre(() => /Module attendu/.test((document.querySelector('.sva-as-err') || {}).textContent || ''));
  await attendre(() => !!document.querySelector('.sva-as > .sva-ty-btns button:not([disabled])'));
  A = await assistant();
  E1 = ecritsDepuis(e0);
  verif(E1.join(' | ') === ['PUT /visites/cadre', 'PUT /visites/types/' + CODE + '/formulaire', 'PUT /visites/controles/' + SOL, 'PUT /visites/controles/' + BUCHES].join(' | '),
    'puis un PUT /visites/controles/{tache} par tâche dont les réglages ont changé, après le formulaire', E1);
  const regSol = ECRITS[e0 + 2].corps, regBu = ECRITS[e0 + 3].corps;
  verif(regSol.photo === 'obligatoire' && regBu.score === true && regBu.poids === 2 && regBu.photo === 'obligatoire'
    && [regSol, regBu].every(o => !('nom' in o) && !('nomNl' in o) && !('module' in o)), 'les réglages du cockpit seuls (ni nom, ni néerlandais)', [regSol, regBu]);
  verif(/^Dégustation de bûches : Module attendu/.test(A.err) && A.etapes[3].etat === 'cur', 'un réglage refusé : la tâche refusée et le message, l\'assistant reste à l\'étape 4', A.err);
  delete REFUS_E.controles[BUCHES];
  REFUS_E.delai = 400;
  e0 = ECRITS.length;
  await bouton('^Écrire dans TF Buddy$');
  Z = await resume();
  verif(Z.bouton && Z.bouton.off, 'pendant l\'envoi : le bouton est désactivé', Z.bouton);
  // Pendant l'envoi, la liste ne quitte pas l'assistant : ni « choisir » un type, ni « Dupliquer ».
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(e => /^Régulière$/.test(e.querySelector('td').textContent.trim())).click());
  await clic('^Dupliquer');
  verif(!!(await p.$('.sva-as')), 'pendant l\'envoi : choisir un type ou « Dupliquer » ne ferme pas l\'assistant');
  await attendre(() => !document.querySelector('.sva-as'));
  REFUS_E.delai = 0;
  E1 = ecritsDepuis(e0);
  verif(E1.join(' | ') === 'PUT /visites/controles/' + BUCHES, 'relancer : seul le réglage resté en attente repart', E1);
  await attendre(m2 => ((document.querySelector('.gc-msg') || {}).textContent || '').trim().replace(/’/g, '\'') === m2, 'Type créé, formulaire écrit dans TF Buddy');
  await attendre(() => /^Hygiène renforcée/.test(document.querySelector('.sva-ty-d h3').textContent.trim()) && document.querySelectorAll('.sva-l2-tab tr.clic').length === 14);
  L = await listeTypes();
  verif(L.find(l => l.on).td[0] === 'Hygiène renforcée' && L.find(l => l.on).td[3] === '14' && L.length === TYPES0 + 1 && !L.some(l => / \(copie\)$/.test(l.td[0])), 'écrit : l\'assistant se ferme, le type est choisi, « Type créé, formulaire écrit dans TF Buddy », ses 14 contrôles', L.filter(l => l.on));

  // « Assistant du type » sur un type existant : pas de copieDe, le même code, la même place ; la checklist dite existante. Avant, une
  // durée changée dans « Client mystère », non enregistrée : elle part avec le cadre, et l'étape 4 le dit.
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(e => /^Client mystère$/.test(e.querySelector('td').textContent.trim())).click());
  await attendre(() => /^Client mystère/.test(document.querySelector('.sva-ty-d h3').textContent.trim()));
  await p.fill('.sva-ty-d .sva-ty-reg input[type=number]', '50'); await p.dispatchEvent('.sva-ty-d .sva-ty-reg input[type=number]', 'change');
  await attendre(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].some(e => /^Client mystère$/.test(e.querySelector('td').textContent.trim()) && e.querySelectorAll('td')[2].textContent.trim() === '50'));
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(e => /^Hygiène et qualité$/.test(e.querySelector('td').textContent.trim())).click());
  await attendre(() => /^Hygiène et qualitéAssistant du type$/.test(document.querySelector('.sva-ty-d h3').textContent.trim()));
  await clic('^Assistant du type$');
  await p.waitForSelector('.sva-as', { timeout: 10000 });
  await bouton('^Suivant$'); await p.waitForSelector('.sva-as-tab', { timeout: 10000 });
  await bouton('^Suivant$');
  await attendre(() => /Vérifier et écrire/.test((document.querySelector('.sva-as .sva-se.cur') || {}).textContent || ''));
  Z = await resume();
  verif(JSON.stringify(Z.lignes[1]) === JSON.stringify(['Checklist TF Buddy', '« Visite · Hygiène et qualité » — existante']) && !/^Créer/.test(Z.part[0]),
    'type existant : « Visite · Hygiène et qualité » existante, rien à créer', { l: Z.lignes, part: Z.part });
  verif(Z.note === 'Les modifications non enregistrées des autres types partent aussi : Client mystère.', 'l\'étape 4 dit que les modifications non enregistrées des autres types partent aussi', Z.note);
  const ordre = TYPES.map(t => t.code);
  e0 = ECRITS.length;
  await bouton('^Écrire dans TF Buddy$');
  await attendre(() => !document.querySelector('.sva-as'));
  E1 = ecritsDepuis(e0);
  const cadre3 = ECRITS[e0].corps;
  verif(E1.join(' | ') === 'PUT /visites/cadre | PUT /visites/types/hygiene/formulaire' && cadre3.types.length === TYPES0 + 1 && !cadre3.types.some(t => t.copieDe)
    && cadre3.types.some(t => t.code === 'hygiene' && t.nom === 'Hygiène et qualité'), 'type existant : PUT /visites/cadre sans copieDe, le même code ; son formulaire', E1);
  verif(JSON.stringify(cadre3.types.map(t => t.code)) === JSON.stringify(ordre), 'type existant : il garde sa place dans le cadre (l\'ordre des types inchangé)', cadre3.types.map(t => t.code));
  verif((cadre3.types.find(t => t.nom === 'Client mystère') || {}).duree === 50, 'la modification non enregistrée de « Client mystère » part avec le cadre', cadre3.types.find(t => t.nom === 'Client mystère'));
  await attendre(() => !!(document.querySelector('.gc-msg') || {}).textContent);
  const msg3 = (await p.$eval('.gc-msg', e => e.textContent.trim())).replace(/’/g, '\'');
  verif(msg3 === 'Type enregistré, formulaire écrit dans TF Buddy', 'type existant : « Type enregistré, formulaire écrit dans TF Buddy »', msg3);

  // « Assistant du type » reprend le type tel qu'il est à l'écran : 3 tâches ajoutées par « Une checklist TF Buddy » et une durée de 50,
  // non enregistrées, entrent dans l'assistant et partent avec son écriture. Renommé, la checklist est dite « renommée », même relancé.
  await attendre(() => /^Hygiène et qualitéAssistant du type$/.test(document.querySelector('.sva-ty-d h3').textContent.trim()) && document.querySelectorAll('.sva-l2-tab tr.clic').length === 12);
  await ouvrirChecklists();
  await p.fill('#sva-l2-clq', 'fêtes');
  await attendre(() => /Période de Fêtes/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''));
  await p.evaluate(() => document.querySelector('.sva-cl-res tr.clic').click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  await clic('^Ajouter 3 tâches$');
  await attendre(() => document.querySelectorAll('.sva-l2-tab tr.clic').length === 15);
  await p.fill('.sva-ty-d .sva-ty-reg input[type=number]', '50'); await p.dispatchEvent('.sva-ty-d .sva-ty-reg input[type=number]', 'change');
  await attendre(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].some(e => /^Hygiène et qualité$/.test(e.querySelector('td').textContent.trim()) && e.querySelectorAll('td')[2].textContent.trim() === '50'));
  e0 = ECRITS.length;
  await clic('^Assistant du type$');
  await p.waitForSelector('.sva-as', { timeout: 10000 });
  A = await assistant();
  verif(/^Hygiène et qualité · .* · 50 min$/.test(A.etapes[0].sous), 'modifications non enregistrées : l\'étape 1 a la durée changée (50 min)', A.etapes[0]);
  verif(/^15 contrôles proposés/.test(A.pied) && A.sources[1].type === 'Hygiène et qualité · 15 contrôles', 'modifications non enregistrées : l\'étape 2 propose les 15 contrôles du type à l\'écran', { pied: A.pied, type: A.sources[1].type });
  await bouton('^Précédent$'); await p.waitForSelector('#sva-as-nom', { timeout: 10000 });
  const d50 = await p.$eval('.sva-as .sva-ty-reg input[type=number]', e => e.value);
  verif(d50 === '50', 'l\'étape 1 : le champ durée à 50', d50);
  await p.fill('#sva-as-nom', 'Hygiène et qualité plus');
  await bouton('^Suivant$'); await p.waitForSelector('.sva-as-src', { timeout: 10000 });
  await bouton('^Suivant$'); await p.waitForSelector('.sva-as-tab', { timeout: 10000 });
  A = await assistant();
  verif(A.lignes.length === 15 && A.lignes.slice(12).map(l => l.nom).join(' | ') === 'Dégustation de bûches | Dégustation de galettes | Photo des bons de commande imprimés sur le comptoir'
    && A.lignes.slice(12).every(l => l.tfb === 'aussi au magasin' && l.score === '×1'), 'l\'étape 3 : les 15 lignes, dont les 3 ajoutées', A.lignes.map(l => [l.nom, l.score]));
  await bouton('^Suivant$');
  await attendre(() => /Vérifier et écrire/.test((document.querySelector('.sva-as .sva-se.cur') || {}).textContent || ''));
  const RENOMMEE = 'Reprendre la checklist « Visite · Hygiène et qualité », renommée « Visite · Hygiène et qualité plus ».';
  Z = await resume();
  verif(Z.part[0] === RENOMMEE && Z.part.includes('Y ajouter 3 tâches.'), 'l\'étape 4 : la checklist reprise, renommée ; 3 tâches à y ajouter', Z.part);
  verif(ECRITS.length === e0, 'modifications non enregistrées : rien n\'est écrit avant « Écrire dans TF Buddy »', ecritsDepuis(e0));
  REFUS_E.formulaire = { statut: 409, corps: { error: GATE, statut: 409 } };
  await bouton('^Écrire dans TF Buddy$');
  await attendre(() => /fermées/.test((document.querySelector('.sva-as-err') || {}).textContent || ''));
  await attendre(() => !!document.querySelector('.sva-as > .sva-ty-btns button:not([disabled])'));
  E1 = ecritsDepuis(e0);
  const cadre4 = ECRITS[e0].corps, form4 = ECRITS[e0 + 1].corps.controles, hyg4 = cadre4.types.find(t => t.code === 'hygiene') || {};
  verif(E1.join(' | ') === 'PUT /visites/cadre | PUT /visites/types/hygiene/formulaire' && hyg4.duree === 50 && hyg4.nom === 'Hygiène et qualité plus',
    'le cadre porte la durée changée (50) et le nom', { E1, hyg4 });
  verif(form4.length === 15 && JSON.stringify(form4.slice(12).map(l => l.tache)) === JSON.stringify([3919, 3921, 3920]) && form4.slice(12).every(l => l.moduleNom === 'Période de Fêtes'),
    'le formulaire porte les 3 tâches ajoutées sans enregistrer (15 lignes)', form4.map(l => l.tache));
  Z = await resume();
  verif(Z.part[0] === RENOMMEE, 'refusé puis relancé : la checklist est toujours dite renommée (TF Buddy a encore l\'ancien nom)', Z.part);
  REFUS_E.formulaire = null;
  e0 = ECRITS.length;
  await bouton('^Écrire dans TF Buddy$');
  await attendre(() => !document.querySelector('.sva-as'));
  await attendre(() => /^Hygiène et qualité plus/.test(document.querySelector('.sva-ty-d h3').textContent.trim()) && document.querySelectorAll('.sva-l2-tab tr.clic').length === 15);
  verif(ecritsDepuis(e0).join(' | ') === 'PUT /visites/cadre | PUT /visites/types/hygiene/formulaire' && ECRITS[e0 + 1].corps.controles.length === 15,
    'relancé : écrit, le type ouvert a ses 15 contrôles', ecritsDepuis(e0));
  verif(erreurs.length === 0, 'aucune erreur de page', erreurs);

  console.log('appels /api/ (tous servis en local) :', appels.length);
  await b.close();
  console.log('TOUT VERT');
})().catch(e => { console.error(e.message || e); process.exit(1); });
