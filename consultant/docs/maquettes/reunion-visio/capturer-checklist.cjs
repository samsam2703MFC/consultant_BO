/* « + Checklist TF Buddy » reprend « Visite · Réunion opérationnelle visio » dans un autre type (18/12/2026, Sam : « je ne vois pas la
 * checklist dans TF Buddy », puis « suivre le process des API : je load une checklist et les tâches qui vont avec »). Captures du code
 * réel et vérifications, TOUT EST LOCAL : l'environnement de ../types-visite/assistant/reel.js est repris tel quel (cockpit lu dans ce
 * dépôt, API simulée à la forme du contrat), avec la checklist « Visite · Réunion opérationnelle visio » (n° 520, un EXEMPLE) dont les
 * tâches de visite rendent leur module, comme GET /visites/checklists-tfb/{id}/taches.
 * Le geste : Types de visite › Régulière › « + Checklist TF Buddy » › « réunion » ; la checklist trouvée, ouverte ; chaque tâche garde
 * son module (pas de « Dans le module ») ; « Ajouter 10 tâches » ; les 4 modules dans le type ; « Enregistrer le type » : le formulaire
 * part avec les modules rv_* (aucune tâche déplacée dans TF Buddy). Puis la même checklist à l'étape 3 de l'assistant.
 * Lancer : node consultant/docs/maquettes/reunion-visio/capturer-checklist.cjs   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../types-visite/defauts.php')]).toString());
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
  { checklist: 503, nom: '1.5.01 · Labo propre', taches: [ID.plan_jour, ID.pesees], quand: '07:00:00', sc: '1.5.01 Labo propre', freq: 'chaque jour 07:00' },
  // Le formulaire d'un type, écrit le 18/12/2026 par l'action « visites-types-tfb » : ses 10 tâches de visite, dans l'ordre du type.
  { checklist: 520, nom: 'Visite · Réunion opérationnelle visio', taches: TYPES.find(t => t.code === 'reunion_visio').formulaire.map(l => l.tache), quand: '' }
];
const REFUS = { liste: false, taches: false };
const listeCl = u => { const q = u.searchParams.get('q') || '';
  return { checklists: CHECKLISTS.filter(c => !norme(q) || norme(c.nom).includes(norme(q))).map(c => ({ checklist: c.checklist, nom: c.nom, taches: c.taches.length, quand: c.quand })), q }; };
const tachesCl = (c, u) => { const code = u.searchParams.get('type') || '', t = TYPES.find(x => x.code === code) || null;
  const dans = {}; (t ? t.formulaire : []).forEach(l => { dans[l.tache] = l.module; });
  return { checklist: c.checklist, nom: c.nom, type: t ? code : null, taches: c.taches.map(id => { const m = MAG[id], v = TACHE[id];
    if (v) { return { tache: id, nom: v.nom, nomNl: v.nomNl, actif: true, photoRequise: false, sousCategorie: v.moduleNom, frequence: null, magasin: false, dejaDans: dans[id] || null, photo: v.photo, reponse: v.reponse, module: v.module, moduleNom: v.moduleNom, introuvable: false }; }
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


  const RV = TYPES.find(t => t.code === 'reunion_visio');
  const MODS = ['Ses problèmes · 3', 'Opérationnel · 3', 'Charge et moral · 3', 'Repartir avec des solutions · 1'];
  const n0 = (await formulaire()).lignes.length;

  // ——— « + Checklist TF Buddy », « réunion » tapé : la checklist du type est trouvée.
  await ouvrirChecklists();
  await p.fill('#sva-l2-clq', 'réunion');
  await p.waitForFunction(() => /Réunion opérationnelle visio/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  let V = await volet();
  verif(V.res.length === 1 && /^Visite · Réunion opérationnelle visio/.test(V.res[0].join(' ')) && /10 tâches/.test(V.res[0].join(' ')),
    '« réunion » : « Visite · Réunion opérationnelle visio · 10 tâches » est trouvée', V.res);
  await vue('apres-checklist-trouvee.png');
  await p.evaluate(() => document.querySelector('.sva-cl-res tr.clic').click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  V = await volet();
  verif(V.taches.length === 10 && V.taches.every(t => t.coche && !t.off), 'ouverte : ses 10 tâches, cochées', V.taches);
  verif(V.taches.slice(0, 3).every(t => t.tfb === 'visite seulement · Ses problèmes') && V.taches[9].tfb === 'visite seulement · Repartir avec des solutions',
    'chaque tâche dit son module : « visite seulement · Ses problèmes »…', V.taches.map(t => t.tfb));
  verif(V.dans === null && V.aide === 'Chaque tâche garde son module : TF Buddy ne les déplace pas.' && V.bouton && V.bouton.txt === 'Ajouter 10 tâches' && !V.bouton.off,
    'pas de « Dans le module » : chaque tâche garde le sien ; « Ajouter 10 tâches »', V);
  await vue('apres-checklist-ouverte.png');

  // ——— Ajouter : les 10 tâches entrent avec leurs 4 modules ; rien d'écrit.
  const e0 = ECRITS.length;
  await clic('^Ajouter 10 tâches$');
  await p.waitForFunction(() => !document.querySelector('.sva-cl-taches'), null, { timeout: 10000 });
  const F1 = await formulaire();
  verif(F1.lignes.length === n0 + 10 && MODS.every(m => F1.modules.includes(m)), 'ajoutées : les 4 modules de la réunion, avec leurs tâches', F1.modules);
  verif(ECRITS.length === e0, 'rien n’est écrit avant « Enregistrer le type »', ECRITS.slice(e0));
  await vue('apres-checklist-ajoutee.png');

  // ——— Enregistrer le type : le formulaire part, chaque tâche de la réunion avec son module rv_* (pas de déplacement dans TF Buddy).
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-d .sva-ty-btns button')].find(b2 => /Enregistrer le type/.test(b2.textContent)).click());
  await p.waitForTimeout(1500);
  const put = ECRITS.find((x, i) => i >= e0 && x.m === 'PUT' && /\/visites\/types\/reguliere\/formulaire$/.test(x.chemin));
  const attendu = {}; RV.formulaire.forEach(l => { attendu[l.tache] = l.module; });
  const vus = put ? put.corps.controles.filter(l => attendu[l.tache]) : [];
  verif(put && vus.length === 10 && vus.every(l => l.module === attendu[l.tache] && /^rv_/.test(l.module)),
    'enregistré : PUT /visites/types/reguliere/formulaire, les 10 tâches avec leur module rv_* (aucune ne change de module)', put ? vus : ECRITS.slice(e0));
  verif(!ECRITS.slice(e0).some(x => /^\/visites\/controles\//.test(x.chemin)), 'aucun réglage de contrôle touché', ECRITS.slice(e0).map(x => x.chemin));

  // ——— L'assistant (étape 3, « Les contrôles ») : la même checklist reprise dans Hygiène et qualité garde aussi ses modules.
  const bouton = (re) => p.evaluate(s => { const e = [...document.querySelectorAll('.sva-as button')].find(x => new RegExp(s).test(x.textContent.replace(/\s+/g, ' ').trim())); if (!e) { throw new Error('introuvable : ' + s); } e.click(); }, re);
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(e => /^Hygiène et qualité$/.test(e.querySelector('td').textContent.trim())).click());
  await p.waitForFunction(() => /Hygiène et qualité/.test(document.querySelector('.sva-ty-d h3').textContent), null, { timeout: 10000 });
  await clic('^Assistant du type$');
  await p.waitForSelector('.sva-as', { timeout: 10000 });
  await bouton('^Suivant$');
  await p.waitForSelector('.sva-as .sva-l2-tab', { timeout: 10000 });
  const nA = (await formulaire()).lignes.length;
  const e1 = ECRITS.length;
  await ouvrirChecklists();
  await p.fill('#sva-l2-clq', 'réunion');
  await p.waitForFunction(() => /Réunion opérationnelle visio/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  await p.evaluate(() => document.querySelector('.sva-cl-res tr.clic').click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  V = await volet();
  verif(V.dans === null && V.bouton && V.bouton.txt === 'Ajouter 10 tâches', 'assistant : pas de « Dans le module », « Ajouter 10 tâches »', V);
  await clic('^Ajouter 10 tâches$');
  await p.waitForFunction(() => !document.querySelector('.sva-cl-taches'), null, { timeout: 10000 });
  const FA = await formulaire();
  verif(FA.lignes.length === nA + 10 && MODS.every(m => FA.modules.includes(m)), 'assistant : les 10 tâches et leurs 4 modules', FA.modules);
  verif(!FA.modules.some(m => /^Réunion opérationnelle visio/.test(m)), 'assistant : pas de module vide « Réunion opérationnelle visio »', FA.modules);
  verif(ECRITS.length === e1, 'assistant : rien d’écrit avant la dernière étape', ECRITS.slice(e1));
  await vue('apres-checklist-assistant.png');

  verif(erreurs.length === 0, 'aucune erreur de page', erreurs);
  console.log('TOUT VERT');
  await b.close();
})().catch(e => { console.error(e.message || e); process.exit(1); });
