/* Décision 24 de l'audit complet : la preuve des lots codés (05/12/2026). Pour chaque écran du lot, deux captures du
 * MÊME dashboard : l'avant sert à la page dashboard.css et global.css du commit donné (AVANT), l'après ceux de l'arbre ;
 * Playwright les sert à la place (`route`), rien d'autre ne change. Les deux captures sont comparées point par point.
 *   lot 1 : 0 point différent attendu partout, sauf sous les deux voiles (#db-pd, #db-pmc), passés à --veil.
 *   lot 2 : les b à ΔE ≤ 2 et l'ombre de l'étiquette d'un agent changent un peu ; la planche du lot (planche-lot2.png)
 *           montre les b agrandis et, à part, ceux à ΔE > 2 laissés pour Sam avec leur jeton proposé.
 *   lot 3 : Tâches et contrôles, Production, Revue du soir ; de même (planche-lot3.png). Sous la revue du soir, le voile
 *           passe à --veil : l'après, le voile remis à son ancienne valeur, doit égaler l'avant. Production : l'écran
 *           intégré au cockpit (?embed=1), un plan fictif servi par la route /production/plan (planProduction, plus bas).
 *           La revue : l'état de la fausse API du tournage (mocks/11_barre_soir.js), posé avant d'ouvrir.
 *   suite (05/12/2026, sur l'accord de Sam devant planche-lot2.png et planche-lot3.png) : les b à ΔE > 2 au jeton, quatre
 *           règles mortes retirées (.cqf-x, .cqf-d, .cqf-c, .cqf-fl). Les écrans des lots 2 et 3, avant (AVANT = le commit
 *           du lot 3) / après ; puis chaque valeur changée agrandie, avant à gauche, après à droite. Une valeur qu'aucun
 *           écran du banc ne montre est montrée sur un élément du banc dont on pose la classe à la main (dit dans le titre).
 *           Écrit comparaison-lot2b.json, comparaison-lot3b.json et planche-lots2-3-suite.png (coupée en -a / -b au-delà
 *           de 7 000 px de haut).
 * Données : la fausse API du tournage (panel/tools/videos/mock.js, « Magasin démo », 19/11/2026), plus, pour l'Assistant,
 * une équipe d'agents fictive (six humeurs) et un budget bas. Rien ne sort de 127.0.0.1.
 *   $SCR/outils/demarrer.sh <arbre> <nom> <port banc> <port site>
 *   AVANT=<commit> SITE=http://127.0.0.1:8780 OUT=<dossier des captures> node …/capturer-lots.cjs 1|2|3|suite
 * Écrit comparaison-lot<N>.json à côté de lui (et planche-lot<N>.png pour les lots 2 et 3) ; les captures vont dans OUT. */
'use strict';
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { RACINE } = require('./relever.cjs');
const { regles, deltaE } = require('./css.cjs');
const mock = require(path.join(RACINE, 'panel/tools/videos/mock.js'));
const LOT = process.argv[2], SITE = process.env.SITE || 'http://127.0.0.1:8780', AVANT = process.env.AVANT, OUT = process.env.OUT;
if (!/^([123]|suite)$/.test(LOT) || !AVANT || !OUT) { throw new Error('usage : AVANT=<commit> OUT=<dossier> node capturer-lots.cjs 1|2|3|suite'); }
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(SITE)) { throw new Error('le site sur 127.0.0.1'); }
fs.mkdirSync(OUT, { recursive: true });
const DASH = 'panel/public/dashboard/dashboard.css', GLOBAL = 'shared/public/assets/ds/global.css';
const git = f => execFileSync('git', ['-C', RACINE, 'show', AVANT + ':' + f], { encoding: 'utf8', maxBuffer: 64e6 });
const FEUILLES = { avant: { dash: git(DASH), global: git(GLOBAL) }, apres: { dash: fs.readFileSync(path.join(RACINE, DASH), 'utf8'), global: fs.readFileSync(path.join(RACINE, GLOBAL), 'utf8') } };

/* L'équipe fictive de l'Assistant : six agents, une humeur chacun (1 à 5, et la grise du réseau). */
const METIERS = [['assistant-direction', 'MET-21', 'Assistant de direction'], ['specialiste-marketing', 'MET-22', 'Spécialiste marketing'], ['controle-qualite', 'MET-23', 'Contrôle qualité'],
  ['recruteur', 'MET-24', 'Recruteur'], ['directeur-financier', 'MET-25', 'Directeur financier'], ['community-manager', 'MET-26', 'Community manager']];
const HUMEURS = [[5, 'H5-pas-content-du-tout', 'pas content du tout'], [4, 'H4-pas-content', 'pas content'], [3, 'H3-neutre', 'neutre'], [2, 'H2-content', 'content'], [1, 'H1-tres-content', 'très content'], [3, 'H3-neutre', 'neutre', 'reseau']];
const EQUIPE = { magasin: 'Magasin démo', troop: true, luLe: '15:40', actif: false, agents: METIERS.map(([id, code, nom], i) => ({ id, nom, fonction: nom, rapport: false, portee: HUMEURS[i][3] || 'magasin',
  humeur: HUMEURS[i][0], humeurNom: HUMEURS[i][2], phrase: 'Exemple fictif pour la capture', mesureA: '15:00', aFaire: [], questions: [],
  portrait: `/trooper/metiers/trooper_M04-direction_${code}_${id}_${HUMEURS[i][1]}.svg` })) };

/** Les écrans d'un lot : la vue, ce qu'on attend, les gestes. `fenetre` : une capture de l'écran (la fenêtre ouverte et son voile). */
const ECRANS = {
  1: [
    { nom: 'produits', vue: 'produits', attendre: '.pd-tuiles [data-pdg]' },
    { nom: 'produits-categorie', vue: 'produits', attendre: '.pd-tuiles [data-pdg]', fenetre: true, gestes: async p => { await p.click('.pd-tuiles [data-pdg]'); await p.waitForSelector('#db-pd .pd-prods [data-pdp]'); await p.click('#db-pd .pd-prods [data-pdp]'); await p.waitForSelector('#db-pd .pd-ddb'); } },
    { nom: 'concurrence', vue: 'concurrence' },
    { nom: 'concurrence-cougnou', vue: 'concurrence', gestes: async p => { await p.click('[data-bmf="cougnou"]'); } },
    { nom: 'fidelite', vue: 'fidelite' },
    { nom: 'fidelite-cartes', vue: 'fidelite', gestes: async p => { await p.click('[data-fdong="c"]'); } },
    { nom: 'fidelite-carte', vue: 'fidelite', gestes: async p => { await p.click('[data-fdong="c"]'); await p.waitForTimeout(600); const c = await p.$('[data-fdcarte]'); if (c) { await c.click(); } } },
    { nom: 'promotions', vue: 'promos' },
    { nom: 'promotions-coefficient', vue: 'promos', fenetre: true, gestes: async p => { await p.click('.pm-coefb.ko'); await p.waitForSelector('#db-pmc .fi-modale'); } },
    { nom: 'frais', vue: 'frais' },
    { nom: 'primes', vue: 'primes' },
    { nom: 'primes-annee', vue: 'primes', gestes: async p => { await p.click('[data-prvue="annee"]'); } },
    { nom: 'temps-morts', vue: 'morts' },
  ],
  2: [
    { nom: 'assistant', vue: 'assistant', attendre: '.ag-c' },
    { nom: 'assistant-survol', vue: 'assistant', attendre: '.ag-c', fenetre: true, gestes: async p => { await p.hover('.ag-c:nth-child(3)'); await p.waitForTimeout(400); } },
    { nom: 'assistant-choisi', vue: 'assistant', attendre: '.ag-c', gestes: async p => { await p.click('.ag-c:nth-child(4)'); await p.mouse.move(700, 4); } },
    { nom: 'rail-recherche', vue: 'semaine', fenetre: true, gestes: async p => { await p.fill('.db-rq input', 'pro'); await p.waitForSelector('.db-rq-res .sidebar__item.rq-1'); await p.evaluate(() => document.activeElement && document.activeElement.blur()); } },
    { nom: 'operationnel', vue: 'ops' },
    { nom: 'semaine', vue: 'semaine' },
    { nom: 'mois', vue: 'mois' },
    { nom: 'annee', vue: 'annee' },
    { nom: 'reclamations', vue: 'reclamation' },
    { nom: 'reclamations-hors', vue: 'reclamation', gestes: async p => { const b = await p.$('[data-rcong="hors"], .rc-ong [data-v="hors"]'); if (b) { await b.click(); } } },
  ],
  3: [
    { nom: 'taches', vue: 'taches', attendre: '.tj-cl' },
    { nom: 'taches-checklists', vue: 'taches', attendre: '.tj-cl', gestes: async p => { await p.click('[data-tjcl="1.1.01 · Ouverture du comptoir"]'); await p.waitForTimeout(500); await p.click('[data-tjcl="2.1.01 · Cuisson du matin"]'); await p.waitForSelector('.tj-cl.open .tj-t'); } },
    { nom: 'taches-filtre', vue: 'taches', attendre: '.tj-cl', gestes: async p => { await p.click('.tj-filtres [data-tjf="partie"]'); } },
    { nom: 'taches-mardi', vue: 'taches', attendre: '.tj-cl', gestes: async p => { await p.click('[data-tjjour="2026-11-17"]'); await p.waitForTimeout(1800); } },
    { nom: 'taches-loupe', vue: 'taches', attendre: '.tj-cl', fenetre: true, gestes: async p => { await p.click('[data-tjcl="2.1.01 · Cuisson du matin"]'); await p.waitForSelector('.tj-ph[data-cqvoir="9003"]'); await p.click('.tj-ph[data-cqvoir="9003"]'); await p.waitForSelector('.db-cql .fi'); } },
    { nom: 'operationnel', vue: 'ops', attendre: '.cqk-c' },
    { nom: 'semaine-taches', vue: 'semaine', ls: { dbQbPlus: '{"taches":true}' }, attendre: '.db-taches .db-bt' },
    { nom: 'semaine-taches-detail', vue: 'semaine', ls: { dbQbPlus: '{"taches":true}' }, attendre: '.db-taches .fil', gestes: async p => { await p.click('.db-taches .fil'); await p.waitForSelector('.db-tdrop'); } },
    { nom: 'semaine-nc', vue: 'semaine', ls: { dbQbPlus: '{"taches":true}' }, attendre: '.db-ncbar:not(.mu)', gestes: async p => { await p.click('.db-ncbar'); await p.waitForSelector('.db-ncdl'); const l = await p.$('.db-ncl'); if (l) { await l.click(); } } },
    { nom: 'mois-nc', vue: 'mois', ls: { dbQbPlus: '{"taches":true}' }, attendre: '.db-ncbar:not(.mu)', gestes: async p => { await p.click('.db-ncbar'); await p.waitForSelector('.db-ncdl'); } },
    { nom: 'production-plan', vue: 'production', q: '&embed=1', production: true, attendre: '.pp-cuis' },
    { nom: 'production-suivi', vue: 'production', q: '&embed=1&onglet=suivi', production: true, attendre: '.pp-alerte' },
    { nom: 'production-params', vue: 'production', q: '&embed=1&onglet=params', production: true, attendre: '.pp-cuis-ed' },
    // Sous 1 024 px, sans le rail : la barre du haut porte le bouton de la revue, sombre quand elle est en cours.
    { nom: 'revue-bouton', vue: 'ops', largeur: 1000, revue: { par: 'Thomas D.', statut: 'encours', reponses: {} }, attendre: '.rv-btn.vif' },
    { nom: 'revue-qui', vue: 'ops', fenetre: true, revue: null, gestes: async p => { await rvOuvrir(p); await p.click('#rv [data-rvpar="Thomas D."]'); } },
    { nom: 'revue-checklist', vue: 'ops', fenetre: true, revue: 'reprise', gestes: async p => { await rvOuvrir(p); await p.click('#rv [data-rvsuivant]'); await p.waitForSelector('#rv .rv-pf'); } },
    { nom: 'revue-point', vue: 'ops', fenetre: true, revue: 'reprise', gestes: async p => { await rvOuvrir(p); await rvJusqua(p, '.rv-ok'); } },
    { nom: 'revue-bilan', vue: 'ops', fenetre: true, revue: 'cloturee', gestes: async p => { await rvOuvrir(p); await p.waitForSelector('#rv .rv-sc4'); } },
  ],
};
/* La revue du soir : l'ouvrir, puis avancer jusqu'à l'écran voulu en redonnant la réponse déjà donnée (comme
 * panel/tools/videos/scenarios/barre.js, soirJusqua). */
async function rvOuvrir(p) { await p.click('#dash [data-rvouvrir]'); await p.waitForSelector('#rv .rv-tel'); await p.waitForTimeout(600); }
async function rvJusqua(p, sel) {
  for (let i = 0; i < 14; i++) {
    if (await p.$('#rv ' + sel)) { return; }
    const suiv = await p.$('#rv [data-rvsuivant]'); if (suiv) { await suiv.click(); await p.waitForTimeout(500); continue; }
    const on = await p.$('#rv .rv-chip.on:not([data-rvpar])'); if (on) { await on.click(); await p.waitForTimeout(900); continue; }
    throw new Error('revue du soir : écran sans réponse donnée, avant ' + sel);
  }
}
/** Le plan de production d'un jeudi, fictif (forme de GET /production/plan, panel/src/production_plan.php) : six cuissons
 *  (les six couleurs d'identification), des sections à plusieurs catégories (en-tête, sous-total, total), les commandes,
 *  le suivi de l'après-midi avec ses quatre verdicts. */
function planProduction() {
  const H = (pic, k) => { const h = {}; for (let x = 5; x <= 19; x++) { h[x] = Math.max(0, Math.round(k * Math.exp(-Math.pow(x - pic, 2) / 6))); } return h; };
  const CU = [['c1', 'Ouverture', '06:30', '10:00', 40, 1], ['c2', 'Matinée', '10:00', '12:00', 20, 2], ['c3', 'Midi', '12:00', '14:00', 15, 3],
    ['c4', 'Après-midi', '14:00', '16:30', 12, 4], ['c5', 'Goûter', '16:30', '18:00', 8, 5], ['c6', 'Soir', '18:00', '19:00', 5, null]];
  const four = de => { const [h, m] = de.split(':').map(Number), t = h * 60 + m - 45; return String(Math.floor(t / 60)).padStart(2, '0') + ':' + String(t % 60).padStart(2, '0'); };
  const L = (nom, cat, groupe, pic, prevJ, part, cmd, ws, plaque, prix) => { const prevu = Math.round(prevJ * part / 100 * 1.1), sortie = prevu + cmd + ws, pl = plaque ? Math.ceil(sortie / plaque) : null;
    return { nom, cat, groupe, h: H(pic, prevJ / 4), zone: ['06:30', '10:00'], fenetre: Math.round(prevJ * part / 100), prevJ, part, prevu, cmd, ws, stock: 0, sortie, fait: null, plaques: pl, plaque, ca: prix == null ? null : sortie * prix }; };
  const lignes = [L('Croissant', 'Viennoiseries', 'Boulangerie', 8, 96, 45, 6, 2, 12, 1.3), L('Pain au chocolat', 'Viennoiseries', 'Boulangerie', 8, 84, 45, 0, 4, 12, 1.5),
    L('Baguette tradition', 'Pains', 'Boulangerie', 11, 70, 40, 4, 0, 10, 1.4), L('Pain gris', 'Pains', 'Boulangerie', 11, 22, 40, 0, 0, null, 3.2),
    L('Éclair au café', 'Pâtisseries', 'Pâtisserie', 15, 18, 30, 0, 0, null, 3.9), L('Tarte aux pommes', 'Pâtisseries', 'Pâtisserie', 15, 9, 30, 2, 0, null, null)];
  const tot = (ls, i) => ({ pieces: ls.reduce((a, l) => a + l.sortie, 0) * (i ? 0.4 : 1) | 0, plaques: ls.reduce((a, l) => a + (l.plaques || 0), 0), ca: ls.reduce((a, l) => a + (l.ca || 0), 0), categories: 4, cmd: 12, ws: 6, prevu: ls.reduce((a, l) => a + l.prevu, 0), stock: 0, sansPrix: 1 });
  const plan = CU.map(([id, nom, de, a, pct, dp], i) => ({ id, k: i + 1, nom, four: four(de), de, a, pct, panel: dp != null, lignes, total: tot(lignes, i) }));
  const S = (nom, cat, verdict, vendu, besoin, stock, couverture, plaques, aEnfourner, ecart) => ({ nom, cat, verdict, h: H(10, 20), plaque: plaques ? 12 : null, limite: verdict === 'tard' ? '14:00' : '17:00', produit: 60, vendu, jete: verdict === 'trop' ? 2 : 0, prevuMaintenant: vendu - 3, ecart, stock, besoin, jusqua: '16:30', plan: 24, couverture, plaques, aEnfourner });
  return {
    shop: 4, date: '2026-11-19', jourSemaine: 4, commandesLues: true,
    base: { lus: ['2026-10-29', '2026-11-05', '2026-11-12'], jours: ['2026-10-22', '2026-10-29', '2026-11-05', '2026-11-12'], manquants: [], semaines: 4, piecesParJour: 420, fermes: ['2026-10-22'] },
    params: { enregistre: true, cuissons: CU.map(([id, nom, de, a, pct, dp]) => ({ id, nom, pct, de, a, daypart: dp })), regles: { semaines: 4, securite: 10, minPlaques: 1, commandes: true, webshop: true, seuilRecuisson: 60, seuilTrop: 140, avance: 45 } },
    dayparts: [1, 2, 3, 4, 5].map(i => ({ id: i, nom: CU[i - 1][1], de: CU[i - 1][2], a: CU[i - 1][3] })),
    categories: [['vien', 'Viennoiseries', 'Boulangerie', 180, ['c1', 'c2']], ['pain', 'Pains', 'Boulangerie', 92, ['c1', 'c3']], ['pat', 'Pâtisseries', 'Pâtisserie', 27, ['c3', 'c4']]]
      .map(([cle, nom, groupe, parJour, cuissons]) => ({ cle, nom, groupe, parJour, cuissons, plaque: cle === 'pat' ? null : 12, limite: '16:00', catId: cle, auto: false, ventesParCuisson: { c1: 45, c2: 20, c3: 15, c4: 12, c5: 5, c6: 3 } })),
    plan, faits: { c1: true },
    commandes: [{ heure: '09:30', canal: 'cc', lignes: [{ q: 6, nom: 'Croissant' }], montant: 7.8, cuissons: ['c1'] }, { heure: '11:15', canal: 'liv', lignes: [{ q: 4, nom: 'Baguette tradition' }], montant: 5.6, cuissons: ['c2'] },
      { heure: '12:30', canal: 'pro', lignes: [{ q: 2, nom: 'Tarte aux pommes' }], montant: 31, cuissons: ['c3'] }, { heure: '15:00', canal: 'cc', sansDetail: true, montant: 18.5, cuissons: ['c4'] }],
    suivi: { maintenant: '15:40', ventesLues: true, cuisson: { id: 'c4', nom: 'Après-midi', four: '13:15' }, total: { ecart: -6, plaques: 3, aEnfourner: 36, plan: 30, planPlaques: 3, ca: 49 },
      lignes: [S('Croissant', 'Viennoiseries', 'recuire', 41, 30, 8, 27, 2, 24, -12), S('Pain au chocolat', 'Viennoiseries', 'tient', 33, 20, 18, 90, 0, 0, 3),
        S('Éclair au café', 'Pâtisseries', 'trop', 6, 5, 9, 180, 0, 0, 14), S('Tarte aux pommes', 'Pâtisseries', 'tard', 4, 3, 1, 33, 0, 0, null)] },
  };
}

async function ouvrir(b, cote, ecran, extra) {
  const { ctx } = await mock.nouveauContexte(b, { viewport: { width: ecran.largeur || 1280, height: 900 }, dsf: 2, ctx: { serviceWorkers: 'block' } });
  await ctx.addInitScript(ls => { localStorage.setItem('db.tutoVu', '1'); Object.entries(ls).forEach(([k, v]) => localStorage.setItem(k, v)); }, ecran.ls || {});
  await ctx.route('**/*', r => { const u = r.request().url(); return /^http:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => r.fulfill({ json: EQUIPE }));
  if (ecran.production) { await ctx.route('**/api/cockpit/production/plan?*', r => r.fulfill({ json: planProduction() })); }
  if (extra && extra.budgetBas) { await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ json: { lu: true, mois: '2026-11', moisNom: 'novembre', budget: 500, depense: 430, reste: 70, pct: 86, epuise: false, revient: '1ᵉʳ décembre', detail: { questions: 180, textes: 120, pub: 130 } } })); }
  const F = (extra && extra.feuilles) || FEUILLES[cote], servi = {};
  await ctx.route('**/dashboard/dashboard.css*', async r => { const rep = await r.fetch(); servi.dash = true; return r.fulfill({ response: rep, body: F.dash }); });
  await ctx.route('**/assets/ds/global.css*', async r => { const rep = await r.fetch(); servi.global = true; return r.fulfill({ response: rep, body: F.global }); });
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  if (ecran.revue !== undefined) {   // l'instance que mock.js vient de charger (son état), requise après la création du contexte
    const soir = require(path.join(RACINE, 'panel/tools/videos/mocks/11_barre_soir.js'));
    const R = ecran.revue === 'reprise' ? { par: 'Thomas D.', statut: 'encours', reponses: soir.REPONSES } : ecran.revue === 'cloturee' ? { par: 'Julie M.', statut: 'cloturee', reponses: soir.REPONSES } : ecran.revue;
    soir('POST', '/__film/soir', null, { revue: R }); await soir.prioritaires(p);
  }
  await p.goto(`${SITE}/dashboard/?shop=${mock.DEMO.shop}&vue=${ecran.vue}&date=${mock.DEMO.date}${ecran.q || ''}`, { waitUntil: 'networkidle' });
  if (ecran.attendre) { await p.waitForSelector(ecran.attendre, { timeout: 60000 }); }
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; } *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(900);
  await p.mouse.move(700, 4);
  if (ecran.gestes) { await ecran.gestes(p); await p.waitForTimeout(700); }
  if (!servi.dash || !servi.global) { throw new Error('les feuilles n’ont pas été servies : ' + ecran.nom); }
  return p;
}
async function capturer(p, fichier, ecran) {
  await p.screenshot({ path: path.join(OUT, fichier), fullPage: !ecran.fenetre });
}
/** Deux PNG comparés point par point (décodés dans une page) : les points qui diffèrent, le plus grand écart d'un canal. */
async function comparer(b, f1, f2) {
  const a = fs.readFileSync(path.join(OUT, f1)), c = fs.readFileSync(path.join(OUT, f2));
  if (a.equals(c)) { return { points: 0, octets_identiques: true }; }
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const r = await p.evaluate(async ([x, y]) => {
    const lire = async u => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return g.getImageData(0, 0, i.width, i.height); };
    const A = await lire(x), B = await lire(y); if (A.width !== B.width || A.height !== B.height) { return { points: -1, tailles: [A.width, A.height, B.width, B.height] }; }
    let d = 0, max = 0, x0 = 1e9, y0 = 1e9, x1 = -1, y1 = -1;
    for (let i = 0; i < A.data.length; i += 4) { const m = Math.max(Math.abs(A.data[i] - B.data[i]), Math.abs(A.data[i + 1] - B.data[i + 1]), Math.abs(A.data[i + 2] - B.data[i + 2]), Math.abs(A.data[i + 3] - B.data[i + 3]));
      if (m) { d++; if (m > max) { max = m; } const px = (i / 4) % A.width, py = Math.floor(i / 4 / A.width); x0 = Math.min(x0, px); y0 = Math.min(y0, py); x1 = Math.max(x1, px); y1 = Math.max(y1, py); } }
    return { points: d, total: A.width * A.height, ecart_max_canal: max, zone: d ? [x0, y0, x1, y1] : null };
  }, ['data:image/png;base64,' + a.toString('base64'), 'data:image/png;base64,' + c.toString('base64')]);
  await ctx.close();
  return Object.assign(r, { octets_identiques: false });
}
/** Les sélecteurs dont une déclaration change entre l'avant et l'après (les règles sont dans le même ordre ; une règle
 *  retirée de l'après — la suite des lots 2 et 3 en retire — compte pour chacune de ses déclarations, `apres: null`). */
function changees() {
  const A = regles(FEUILLES.avant.dash), Z = regles(FEUILLES.apres.dash);
  const L = []; let j = 0;
  A.forEach(r => {
    if (!Z[j] || Z[j].sel !== r.sel) { r.decls.forEach(d => L.push({ ligne: r.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: null, regle_retiree: true })); return; }
    const z = Z[j++]; r.decls.forEach((d, k) => { const y = z.decls[k]; if (!y || y.val !== d.val) { L.push({ ligne: y ? y.ligne : z.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: y ? y.val : null }); } });
  });
  if (j !== Z.length) { throw new Error('dashboard.css : l’après a des règles que l’avant n’a pas'); }
  return L;
}
const touches = (p, sels) => p.evaluate(L => L.map(s => { if (s === ':root') { return 1; } try { return document.querySelectorAll(s.replace(/::?[a-z-]+(\([^)]*\))?/gi, m => /^:(hover|focus|focus-visible|focus-within|active|:before|:after|:placeholder|:-webkit-scrollbar[\w-]*|before|after|placeholder)/i.test(m) ? '' : m)).length; } catch (e) { return -1; } }), sels);

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  if (LOT === 'suite') { await suite(b); await b.close(); return; }
  const C = changees(), sels = [...new Set(C.map(c => c.selecteur))], vus = {}, res = [], err = [];
  const SEUL = process.env.SEUL ? process.env.SEUL.split(',') : null;   // SEUL=taches,revue-bilan : ces écrans seulement (essai)
  for (const e of ECRANS[LOT].filter(x => !SEUL || SEUL.includes(x.nom))) {
    for (const cote of ['avant', 'apres']) {
      const p = await ouvrir(b, cote, e); await capturer(p, `${e.nom}-${cote}.png`, e);
      if (cote === 'apres') { (await touches(p, sels)).forEach((n, i) => { vus[sels[i]] = Math.max(vus[sels[i]] || 0, n); }); }
      err.push(...p.err.map(x => e.nom + ' : ' + x)); await p.context().close();
    }
    const d = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres.png`);
    // Lot 1 : sous une fenêtre, le voile seul change. La preuve : l'après, le voile remis à son ancienne valeur, égale l'avant.
    if (LOT === '1' && e.fenetre) {
      const sansVoile = { dash: FEUILLES.apres.dash.replace(/(fi-voile\{[^}]*background:)var\(--veil\)/g, '$1rgba(34,30,26,.48)'), global: FEUILLES.apres.global };
      const p = await ouvrir(b, 'apres', e, { feuilles: sansVoile }); await capturer(p, `${e.nom}-apres-sans-voile.png`, e); await p.context().close();
      d.sans_le_voile = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres-sans-voile.png`);
      console.log('  (le voile remis à rgba(34,30,26,.48) :', d.sans_le_voile.octets_identiques ? 'identiques à l’octet)' : d.sans_le_voile.points + ' points diffèrent)');
    }
    // Lot 3 : sous la revue du soir, de même, le voile seul change (.rv-fond, rgba(30,25,20,.55) → --veil).
    if (LOT === '3' && e.fenetre && /^revue/.test(e.nom)) {
      const sansVoile = { dash: FEUILLES.apres.dash.replace(/(\.rv-fond\{[^}]*background:)var\(--veil\)/, '$1rgba(30,25,20,.55)'), global: FEUILLES.apres.global };
      const p = await ouvrir(b, 'apres', e, { feuilles: sansVoile }); await capturer(p, `${e.nom}-apres-sans-voile.png`, e); await p.context().close();
      d.sans_le_voile = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres-sans-voile.png`);
      console.log('  (le voile remis à rgba(30,25,20,.55) :', d.sans_le_voile.octets_identiques ? 'identiques à l’octet)' : d.sans_le_voile.points + ' points diffèrent, ' + d.sans_le_voile.ecart_max_canal + ' / 255 au plus)');
    }
    res.push(Object.assign({ ecran: e.nom, vue: e.vue }, d));
    console.log(e.nom.padEnd(24), d.octets_identiques ? 'identiques à l’octet' : `${d.points} points diffèrent sur ${d.total} (écart d’un canal : ${d.ecart_max_canal} / 255 au plus ; zone ${JSON.stringify(d.zone)})`);
  }
  const sortie = { lot: +LOT, avant: AVANT, site: 'site assemblé, fausse API du tournage (Magasin démo, ' + mock.DEMO.date + ')', captures: '1280 × 900, échelle 2',
    declarations_changees: C.length, ecrans: res,
    regles_touchees: sels.map(s => ({ selecteur: s, elements_a_l_ecran: vus[s] || 0 })), erreurs_de_page: err };
  if (LOT === '2') { sortie.planche = await planche(b); }
  if (LOT === '3' && !SEUL) { sortie.planche = await planche3(b); }
  if (SEUL) { console.log('essai (SEUL) : comparaison-lot' + LOT + '.json pas écrit ;', err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page'); await b.close(); return; }
  fs.writeFileSync(path.join(__dirname, `comparaison-lot${LOT}.json`), JSON.stringify(sortie, null, 1) + '\n');
  console.log(`règles changées à l’écran : ${sels.filter(s => vus[s] > 0).length} sur ${sels.length}`);
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });

/* ---- La planche du lot 2 ------------------------------------------------------------------------------------------ */
const hex = h => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16)).concat(1);
const esc = x => String(x).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
/** Les b à ΔE > 2 laissés pour Sam : la valeur, le jeton proposé, où, et l'écran où on peut les voir (s'il y en a un au banc). */
const LAISSES = [
  { sel: '.jb.bas .b i', prop: 'background', v: '#E39A1F', j: '--lev-xp', jv: '#f59e0b', dE: null, ou: 'Assistant IA : la jauge du budget IA, quand il en reste peu', ecran: { vue: 'assistant', attendre: '.ag-c', budgetBas: true, zone: '.jb' }, note: 'le jeton le plus proche identifie le levier XP : --prize (or, attention) serait le rôle, à ΔE 13' },
  { sel: '.ag-p.ag-h4', prop: '--ag-o', v: '#E39A1F', j: '--lev-xp', jv: '#f59e0b', ou: 'Assistant IA : l’ombre sous les pieds d’un agent « pas content »', ecran: { vue: 'assistant', attendre: '.ag-c', zone: '.ag-c:nth-child(2) .ag-p', marge: 12 }, note: 'même valeur ; même remarque de rôle' },
  { sel: '.db-valoc:hover,.db-valoc.ouv', prop: 'background', v: '#fdf6e3', j: '--prize-soft', jv: '#F6E7CE', ou: 'commun : la valeur du magasin ouverte (pas à l’écran du banc)' },
  { sel: '.db-tui.or', prop: 'background', v: '#fdf6e3', j: '--prize-soft', jv: '#F6E7CE', ou: 'Semaine, Mois : la tuile « or » (pas à l’écran du banc)' },
  { sel: '.db-bt.msg .pri i.info', prop: 'background', v: '#e8eef8', j: '--chart-goal-soft', jv: '#DEEAF3', ou: 'Opérationnel : la priorité « info » d’un message (pas à l’écran du banc)', note: 'jeton d’identification (zone d’objectif d’un graphique)' },
  { sel: '.rc-photos .ph', prop: 'background', v: '#2a2622', j: '--ink', jv: '#1c1a17', ou: 'Réclamations : le fond d’une photo prise (pas à l’écran du banc)' },
  { sel: '.rc-vign a', prop: 'background', v: '#2a2622', j: '--ink', jv: '#1c1a17', ou: 'Réclamations : le fond d’une vignette de photo (pas à l’écran du banc)' },
  { sel: '.rc-direct .pied button[data-photo]', prop: 'color', v: '#111', j: '--ink', jv: '#1c1a17', ou: 'Réclamations : le bouton photo sur l’image de la caméra' },
  { sel: '.rc-direct .pied button.on', prop: 'color', v: '#111', j: '--ink', jv: '#1c1a17', ou: 'Réclamations : le bouton allumé sur l’image de la caméra (fond jaune)' },
  { sel: '.lv-c.m', prop: 'background', v: 'rgba(192,24,43,.1)', j: 'rgba(163, 32, 20, 0.1)', jv: null, compose: [[192, 24, 43], [163, 32, 20], 0.1], ou: 'Semaine, Mois : un levier « mauvais » (pas à l’écran du banc)', note: 'une transparence presque --stop ; le texte est déjà --stop' },
];
/** Les b à ΔE ≤ 2 codés : montrés agrandis, avant / après. */
const CODES = [
  { nom: 'rail-recherche', titre: 'La recherche du rail (commun)', zone: '.db-rq', zoneBas: '.db-rq-res .sidebar__item.rq-1', lignes: [['bordure du champ', '#e3ddd5', '--line', '#e6e0d8'], ['fond de la ligne trouvée', '#f6efe9', '--total-line', '#F8F4EE']] },
  { nom: 'operationnel', titre: 'La jauge d’un message (Opérationnel) : le trait du milieu est couvert, aucun point ne change', zone: '.db-bt .jg', marge: 14, lignes: [['milieu du dégradé', '#e9e2d8', '--chip', '#EDE7DE']] },
  { nom: 'annee', titre: 'Le rythme du plan (Année)', zone: '.db-rit', marge: 10, lignes: [['un pas à venir', '#e9e2d8', '--chip', '#EDE7DE']] },
  { nom: 'assistant', titre: 'L’ombre d’un agent « neutre » (Assistant IA)', zone: '.ag-c:nth-child(3) .ag-p', marge: 12, lignes: [['ombre sous les pieds', '#B9B3A9', '--faint', '#B8B2A8']] },
];
async function decouper(b, f, sortie, boite) {
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const data = await p.evaluate(async ([u, r]) => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = r.width; k.height = r.height; k.getContext('2d').drawImage(i, r.x, r.y, r.width, r.height, 0, 0, r.width, r.height); return k.toDataURL('image/png'); }, [img(f), boite]);
  fs.writeFileSync(path.join(OUT, sortie), Buffer.from(data.split(',')[1], 'base64')); await ctx.close();
}
async function boiteDe(b, e, cote) {
  const p = await ouvrir(b, cote, ECRANS[LOT].find(x => x.nom === e.nom));
  if (e.clip) { await p.screenshot({ path: path.join(OUT, `planche-${e.nom}-${cote}.png`), clip: e.clip }); await p.context().close(); return; }
  await p.$eval(e.zone, el => el.scrollIntoView({ block: 'center' }));
  const r = await p.evaluate(([s, s2, m, lm]) => { const a = document.querySelector(s).getBoundingClientRect(), z = s2 ? document.querySelector(s2).getBoundingClientRect() : a;
    return { x: Math.max(0, Math.round(a.left + scrollX) - m), y: Math.max(0, Math.round(a.top + scrollY) - m), width: Math.min(lm, Math.round(Math.max(a.right, z.right) - a.left) + 2 * m), height: Math.round(z.bottom - a.top) + 2 * m }; }, [e.zone, e.zoneBas || null, e.marge || 6, e.largeurMax || 1e5]);
  await p.screenshot({ path: path.join(OUT, `planche-${e.nom}-${cote}.png`), clip: r, fullPage: true }); await p.context().close();
}
async function planche(b) {
  for (const e of CODES) { for (const cote of ['avant', 'apres']) { await boiteDe(b, e, cote); } }
  // Les b laissés qui se voient au banc : l'écran d'aujourd'hui et le même avec le jeton proposé (servi à la page, rien d'écrit).
  for (const l of LAISSES) {
    l.dE = l.compose ? deltaE(l.compose[0].map(v => Math.round(l.compose[2] * v + (1 - l.compose[2]) * 255)).concat(1), l.compose[1].map(v => Math.round(l.compose[2] * v + (1 - l.compose[2]) * 255)).concat(1))
      : deltaE(hex(l.v.length === 4 ? '#' + l.v.slice(1).split('').map(c => c + c).join('') : l.v), hex(l.jv));
    if (!l.ecran) { continue; }
    const regle = `${l.sel}{${l.prop}:${l.compose ? l.j : 'var(' + l.j + ')'}}`;
    l.nom = 'laisse-' + l.sel.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '');
    for (const [cote, F] of [['avant', FEUILLES.apres], ['propose', { dash: FEUILLES.apres.dash + '\n' + regle + '\n', global: FEUILLES.apres.global }]]) {
      const p = await ouvrir(b, 'apres', { vue: l.ecran.vue, attendre: l.ecran.attendre }, { feuilles: F, budgetBas: l.ecran.budgetBas });
      const r = await p.evaluate(([s, m]) => { const a = document.querySelector(s).getBoundingClientRect(); return { x: Math.max(0, Math.round(a.left) - m), y: Math.max(0, Math.round(a.top) - m), width: Math.round(a.width) + 2 * m, height: Math.round(a.height) + 2 * m }; }, [l.ecran.zone, l.ecran.marge || 6]);
      await p.screenshot({ path: path.join(OUT, `${l.nom}-${cote}.png`), clip: r }); await p.context().close();
    }
  }
  const W = 560, pt = n => String(Math.round(n * 10) / 10).replace('.', ',');
  const ligneCode = e => `<div class="r"><div class="c"><p class="t">Aujourd’hui · ${esc(e.titre)}</p><img src="${img(`planche-${e.nom}-avant.png`)}">${e.lignes.map(l => `<p class="v"><i style="background:${l[1]}"></i><code>${l[1]}</code> ${esc(l[0])}</p>`).join('')}</div>
    <div class="c"><p class="t">Codé · au jeton</p><img src="${img(`planche-${e.nom}-apres.png`)}">${e.lignes.map(l => `<p class="v"><i style="background:${l[3]}"></i><code>var(${l[2]})</code> ΔE ${pt(deltaE(hex(l[1]), hex(l[3])))}</p>`).join('')}</div></div>`;
  const ligneLaisse = l => `<tr><td><div class="a"><i style="background:${l.v}"></i><i style="background:${l.jv || 'rgba(163,32,20,.1)'}"></i></div></td><td><code>${esc(l.v)}</code> → <code>${esc(l.compose ? l.j : 'var(' + l.j + ')')}</code></td><td>ΔE ${pt(l.dE)}</td><td>${esc(l.ou)}${l.note ? `<br><span class="n">${esc(l.note)}</span>` : ''}</td></tr>
    ${l.nom ? `<tr><td colspan="4"><div class="r2"><div><p class="t">Aujourd’hui</p><img src="${img(l.nom + '-avant.png')}"></div><div><p class="t">Proposé</p><img src="${img(l.nom + '-propose.png')}"></div></div></td></tr>` : ''}`;
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:24px 26px 28px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b;width:${W * 2 + 22}px}
    h1{font-size:22px;margin:0 0 4px} h2{font-size:18px;margin:26px 0 4px} .q{color:#555;margin:0 0 16px}
    .r{display:flex;gap:22px;margin-bottom:20px;align-items:flex-start} .c{flex:0 0 auto;width:${W}px}
    .t{font-weight:650;font-size:15px;margin:0 0 6px} .v{margin:6px 0 0;font-size:14px} code{font:13px ui-monospace,Menlo,Consolas,monospace}
    .c img{display:block;width:${W}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}
    .v i{display:inline-block;width:40px;height:16px;vertical-align:-3px;margin-right:8px;border:1px solid #bbb}
    table{border-collapse:collapse;width:100%;background:#fff;border-radius:6px} td{padding:8px 10px;vertical-align:middle;border-top:1px solid #e6e0d8;font-size:14px}
    .a{width:150px;height:34px;display:flex} .a i{flex:1} .n{color:#777;font-size:13px}
    .r2{display:flex;gap:22px} .r2 img{display:block;max-width:${W - 20}px;border:1px solid #cfc8c0;border-radius:6px}</style>
    <h1>24 · Lot 2 : Assistant IA, commun, Semaine / Mois / Année, Réclamations</h1>
    <p class="q">Codé : les couleurs égales à un jeton, les teintes du design system et les presque jetons à ΔE ≤ 2 (ci-dessous, agrandis 2 fois). À trancher : ${LAISSES.length} valeurs à ΔE > 2, laissées.</p>
    ${CODES.map(ligneCode).join('')}
    <h2>À trancher : ${LAISSES.length} valeurs à ΔE > 2, laissées en dur</h2>
    <p class="q">À gauche la valeur d’aujourd’hui, à droite le jeton proposé, sans filet entre les deux.</p>
    <table>${LAISSES.map(ligneLaisse).join('')}</table>`;
  const ctx = await b.newContext({ viewport: { width: W * 2 + 74, height: 400 }, deviceScaleFactor: 2 }); const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(__dirname, 'planche-lot2.png'), fullPage: true }); await ctx.close();
  console.log('✓ planche-lot2.png');
  return { codes_agrandis: CODES.map(e => ({ ou: e.titre, valeurs: e.lignes.map(l => ({ role: l[0], avant: l[1], apres: 'var(' + l[2] + ')', deltaE: +deltaE(hex(l[1]), hex(l[3])).toFixed(1) })) })),
    laisses_pour_sam: LAISSES.map(l => ({ selecteur: l.sel, propriete: l.prop, valeur: l.v, propose: l.compose ? l.j : 'var(' + l.j + ')', deltaE: +l.dE.toFixed(1), ou: l.ou, note: l.note, capture: !!l.nom })) };
}

/* ---- La planche du lot 3 ------------------------------------------------------------------------------------------ */
/** Les b à ΔE ≤ 2 codés (et le voile, décidé par Sam), agrandis : où, la zone de l'écran, les valeurs. */
const CODES3 = [
  { nom: 'production-plan', titre: 'Production : les lignes de section, de sous-total, de total', zone: '.pp-tab tr.sec', zoneBas: '.pp-tab tr.sts', marge: 2, largeurMax: 470,
    lignes: [['en-tête de section', '#efe7dc', '--chip', '#EDE7DE'], ['sous-total', '#faf7f3', '--paper', '#faf7f2'], ['total de section', '#f3ece3', '--chip', '#EDE7DE']] },
  { nom: 'semaine-nc', titre: 'Tâches et contrôles : le tiroir des non-conformités', zone: '.db-ncdl', marge: 4, largeurMax: 560,
    lignes: [['filet entre les lignes', 'rgba(34,34,34,.07)', '--row-line', 'rgba(34,34,34,.06)'], ['liseré d’une photo', 'rgba(0,0,0,.18)', 'l’encre à 18 %', 'rgba(28,26,23,.18)']] },
  { nom: 'revue-checklist', titre: 'Revue du soir : l’avancement, ma réponse', zone: '.rv-prog', zoneBas: '.rv-rep', marge: 10,
    lignes: [['piste de l’avancement', '#ece5da', '--chip', '#EDE7DE'], ['bulle « moi », réponse choisie', '#1f1b17', '--ink', '#1c1a17']] },
  { nom: 'revue-bouton', titre: 'Le bouton de la revue en cours (barre du haut, sans le rail)', zone: '.rv-btn.vif', marge: 8,
    lignes: [['fond et bord', '#1f1b17', '--ink', '#1c1a17']] },
  { nom: 'revue-qui', titre: 'Le voile sous la revue (décidé : le voile du design system)', clip: { x: 230, y: 120, width: 260, height: 170 },
    lignes: [['voile', 'rgba(30,25,20,.55)', '--veil', 'rgba(24,18,20,.42)']] },
];
/** Les b à ΔE > 2 laissés : la valeur, le jeton proposé (var ou valeur), l'écart, où ; `regles` : ce qui est servi à la page pour
 *  la capture « proposé » (rien n'est écrit) ; `ecran` : le nom de l'écran du lot et la zone. */
const ROUGES = ['.rv-bul b.ko', '.rv-pf .h', '.rv-mini b', '.rv-sc4 .e-ko b', '.rv-cl.e-ko .rv-ct small', '.rv-t.e-ko small'];
const LAISSES3 = [
  { v: '#C0182B', fois: 8, j: '--stop', jv: '#A32014', ou: 'Revue du soir : le rouge d’une tâche pas faite (texte, rond, bord)', note: 'le rouge des tâches pas faites est --stop ailleurs (Tâches) ; --danger (ΔE 4,8) est le rouge d’une erreur',
    regles: ROUGES.map(x => x + '{color:var(--stop)}').concat(['.rv-rd.e-ko{background:var(--stop)}', '.rv-t.e-ko{border-color:var(--stop)}', '.rv-clt li{border-top-color:rgba(163,32,20,.18)}']),
    ecran: { nom: 'revue-bilan', zone: '.rv-zc' } },
  { v: 'rgba(192,24,43,.18)', compose: [[192, 24, 43], [163, 32, 20], 0.18], j: 'rgba(163, 32, 20, 0.18)', ou: 'Revue du soir : le filet d’une tâche pas faite (dans la même capture)' },
  { v: '#fbe9eb', j: '--stop-soft', jv: '#F7E0DC', ou: 'Revue du soir : le fond d’un message d’erreur (pas à l’écran du banc)' },
  { v: '#C0182B', j: '--danger', jv: '#b3261e', ou: 'Revue du soir : le texte d’un message d’erreur (pas à l’écran du banc)' },
  { v: '#c9bfb2', j: '--faint', jv: '#B8B2A8', ou: 'Revue du soir : les trois points d’attente (pas à l’écran du banc)' },
  { v: '#F8E3E5', fois: 2, j: '--stop-soft', jv: '#F7E0DC', ou: 'Production : « Recuire », un message d’échec', regles: ['.pp-tag.ko{background:var(--stop-soft)}'], ecran: { nom: 'production-suivi', zone: 'tr:has(.pp-tag.ko) td:last-child', marge: 8 } },
  { v: '#d9d1c6', j: '--line', jv: '#e6e0d8', ou: 'Production : les barres de la prévision heure par heure', note: 'le jeton des filets pour une barre ; --chip est à ΔE 5', regles: ['.pp-spark i{background:var(--line)}'], ecran: { nom: 'production-plan', zone: '.pp-tab tr:not(.sec):not(.grp):not(.stc) .pp-spark', marge: 10 } },
  { v: 'rgba(22,18,14,.94)', compose: [[22, 18, 14], [28, 26, 23], 0.94], j: 'rgba(28, 26, 23, 0.94)', ou: 'Tâches : le fond de la loupe d’une photo', regles: ['.db-cql{background:rgba(28,26,23,.94)}'], ecran: { nom: 'taches-loupe', zone: '.db-cql .hd', marge: 16 } },
  { v: '#0d0b09', j: '--ink', jv: '#1c1a17', ou: 'Tâches : la loupe au téléphone (pas à l’écran du banc)' },
  { v: '#e8eef8', j: '--chart-goal-soft', jv: '#DEEAF3', ou: 'Tâches : l’état « contrôlé » d’un écart (pas à l’écran du banc)', note: 'la même valeur qu’au lot 2 ; jeton d’identification' },
  { v: '#FBE3E6', j: '--stop-soft', jv: '#F7E0DC', ou: 'Tâches : la gravité « majeure » (pas à l’écran du banc)' },
  { v: '#f6faf7', j: '--table-head', jv: '#FBF9F5', ou: 'Tâches : le bandeau « tout est repris » (pas à l’écran du banc)' },
  { v: '#b9ad9f', j: '--faint', jv: '#B8B2A8', ou: 'Tâches : le pointillé d’une photo facultative (pas à l’écran du banc)' },
  { v: '#ddd3c6', fois: 2, j: '--line', jv: '#e6e0d8', ou: 'Tâches : la frise des contrôles', note: 'aucun script n’écrit .cqf-x ni .cqf-d : règles sans doute mortes, à retirer plutôt' },
  { v: '#f1e4d2', j: '--prize-soft', jv: '#F6E7CE', ou: 'Production : l’étiquette de la cuisson 1', note: 'une couleur d’identification des cuissons : gardée, recommandé' },
  { v: '#fdebd8', j: '--prize-soft', jv: '#F6E7CE', ou: 'Production : l’étiquette de la cuisson 2', note: 'identification, gardée' },
  { v: '#5c5247', fois: 2, j: '--muted-2', jv: '#5c5852', ou: 'Production : le bord et le texte de la cuisson 4', note: 'identification, gardée' },
];
/** Aussi à voir : un vert sans jeton, du même rôle que --green (classe d). */
const VERTS = { v: '#2D7A3E', fois: 7, j: '--green', jv: '#3f7a52', ou: 'Revue du soir : le vert d’une tâche faite (texte, rond, bord) et son fond à 12 % (→ --green-soft, ΔE 1,4)',
  regles: ['.rv-bul b.ok,.rv-sc4 .e-ok b,.rv-ok>span,.rv-fin .rv-v{color:var(--green)}', '.rv-rd{background:var(--green)}', '.rv-t{border-color:var(--green)}', '.rv-ok>span{background:var(--green-soft)}'],
  ecran: { nom: 'revue-bilan', zone: '.rv-zc' } };
/** Les b à ΔE ≤ 2 non codés : le jeton le plus proche n'a pas le rôle. */
const ROLES = [['#ead3d7', '--chart-prev', 0.6, 'Tâches : le bord de la pastille « non faite »', 'jeton réservé aux graphiques', '#EBD3D8'],
  ['#e2eef7', '--chart-goal-soft', 0.9, 'Production : l’étiquette de la cuisson 3', 'identification d’une cuisson', '#DEEAF3'],
  ['#e7e3de', '--line', 1.6, 'Production : l’étiquette de la cuisson 4', 'identification d’une cuisson ; le jeton des filets pour un fond', '#e6e0d8']];
const rgbaDe = t => { const n = t.match(/[\d.]+/g).map(Number); return n; };
const surBlanc = t => { if (t[0] === '#') { return hex(t); } const [r, g, bb, a] = rgbaDe(t); return [r, g, bb].map(v => Math.round(a * v + (1 - a) * 255)).concat(1); };
async function capturerLaisse(b, l, cote) {
  const e = ECRANS[3].find(x => x.nom === l.ecran.nom);
  const F = cote === 'avant' ? FEUILLES.apres : { dash: FEUILLES.apres.dash + '\n' + l.regles.join('\n') + '\n', global: FEUILLES.apres.global };
  const p = await ouvrir(b, 'apres', e, { feuilles: F });
  await p.$eval(l.ecran.zone, el => el.scrollIntoView({ block: 'center' }));
  const r = await p.evaluate(([s, m]) => { const a = document.querySelector(s).getBoundingClientRect(); return { x: Math.max(0, Math.round(a.left) - m), y: Math.max(0, Math.round(a.top) - m), width: Math.round(a.width) + 2 * m, height: Math.round(a.height) + 2 * m }; }, [l.ecran.zone, l.ecran.marge || 6]);
  await p.screenshot({ path: path.join(OUT, `${l.nom}-${cote}.png`), clip: r }); await p.context().close();
}
async function planche3(b) {
  for (const e of CODES3) { for (const cote of ['avant', 'apres']) { await boiteDe(b, e, cote); } }
  for (const l of LAISSES3.concat([VERTS])) {
    l.dE = l.compose ? deltaE(l.compose[0].map(v => Math.round(l.compose[2] * v + (1 - l.compose[2]) * 255)).concat(1), l.compose[1].map(v => Math.round(l.compose[2] * v + (1 - l.compose[2]) * 255)).concat(1)) : deltaE(hex(l.v), hex(l.jv));
    if (!l.ecran) { continue; }
    l.nom = 'laisse3-' + l.ecran.nom + '-' + l.v.replace(/[^a-z0-9]+/gi, '');
    for (const cote of ['avant', 'propose']) { await capturerLaisse(b, l, cote); }
  }
  const W = 560, pt = n => String(Math.round(n * 10) / 10).replace('.', ',');
  const dEcode = l => deltaE(surBlanc(l[1]), surBlanc(l[3]));
  const ligneCode = e => `<div class="r"><div class="c"><p class="t">Avant · ${esc(e.titre)}</p><img src="${img(`planche-${e.nom}-avant.png`)}">${e.lignes.map(l => `<p class="v"><i style="background:${l[1]}"></i><code>${esc(l[1])}</code> ${esc(l[0])}</p>`).join('')}</div>
    <div class="c"><p class="t">Après · au jeton</p><img src="${img(`planche-${e.nom}-apres.png`)}">${e.lignes.map(l => `<p class="v"><i style="background:${l[3]}"></i><code>${esc(/^--/.test(l[2]) ? 'var(' + l[2] + ')' : l[2])}</code> ΔE ${pt(dEcode(l))}</p>`).join('')}</div></div>`;
  const nomJ = l => /^--/.test(l.j) ? 'var(' + l.j + ')' : l.j;
  const ligneLaisse = l => `<tr><td><div class="a"><i style="background:${l.v}"></i><i style="background:${l.jv || l.j}"></i></div></td><td><code>${esc(l.v)}</code>${l.fois ? ' ×' + l.fois : ''} → <code>${esc(nomJ(l))}</code></td><td>ΔE ${pt(l.dE)}</td><td>${esc(l.ou)}${l.note ? `<br><span class="n">${esc(l.note)}</span>` : ''}</td></tr>
    ${l.nom ? `<tr><td colspan="4"><div class="r2"><div><p class="t">Aujourd’hui</p><img src="${img(l.nom + '-avant.png')}"></div><div><p class="t">Proposé</p><img src="${img(l.nom + '-propose.png')}"></div></div></td></tr>` : ''}`;
  const n = LAISSES3.reduce((a, l) => a + (l.fois || 1), 0);
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:24px 26px 28px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b;width:${W * 2 + 22}px}
    h1{font-size:22px;margin:0 0 4px} h2{font-size:18px;margin:26px 0 4px} .q{color:#555;margin:0 0 16px}
    .r{display:flex;gap:22px;margin-bottom:20px;align-items:flex-start} .c{flex:0 0 auto;width:${W}px}
    .t{font-weight:650;font-size:15px;margin:0 0 6px} .v{margin:6px 0 0;font-size:14px} code{font:13px ui-monospace,Menlo,Consolas,monospace}
    .c img{display:block;width:${W}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}
    .v i{display:inline-block;width:40px;height:16px;vertical-align:-3px;margin-right:8px;border:1px solid #bbb}
    table{border-collapse:collapse;width:100%;background:#fff;border-radius:6px} td{padding:8px 10px;vertical-align:middle;border-top:1px solid #e6e0d8;font-size:14px}
    .a{width:150px;height:34px;display:flex} .a i{flex:1} .n{color:#777;font-size:13px}
    .r2{display:flex;gap:22px} .r2>div{flex:1;min-width:0} .r2 img{display:block;max-width:100%;border:1px solid #cfc8c0;border-radius:6px}</style>
    <h1>24 · Lot 3 : Tâches et contrôles, Production, Revue du soir</h1>
    <p class="q">Codé : les couleurs égales à un jeton, les teintes du design system, les presque jetons à ΔE ≤ 2 (agrandis 2 fois, avant à gauche, après à droite) et le voile de la revue. À trancher : ${n} valeurs à ΔE > 2, laissées.</p>
    ${CODES3.map(ligneCode).join('')}
    <h2>À trancher : ${n} valeurs à ΔE > 2, laissées en dur</h2>
    <p class="q">À gauche la valeur d’aujourd’hui, à droite le jeton proposé, sans filet entre les deux.</p>
    <table>${LAISSES3.map(ligneLaisse).join('')}</table>
    <h2>Aussi à voir : un vert sans jeton, du même rôle</h2>
    <table>${ligneLaisse(VERTS)}</table>
    <h2>Presque un jeton (ΔE ≤ 2), gardés : le jeton n’a pas le rôle</h2>
    <table>${ROLES.map(([v, j, d, ou, pq, jv]) => `<tr><td><div class="a"><i style="background:${v}"></i><i style="background:${jv}"></i></div></td><td><code>${v}</code> ≈ <code>${j}</code></td><td>ΔE ${pt(d)}</td><td>${esc(ou)}<br><span class="n">${esc(pq)}</span></td></tr>`).join('')}</table>`;
  const ctx = await b.newContext({ viewport: { width: W * 2 + 74, height: 400 }, deviceScaleFactor: 2 }); const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(__dirname, 'planche-lot3.png'), fullPage: true }); await ctx.close();
  console.log('✓ planche-lot3.png');
  return { codes_agrandis: CODES3.map(e => ({ ou: e.titre, valeurs: e.lignes.map(l => ({ role: l[0], avant: l[1], apres: /^--/.test(l[2]) ? 'var(' + l[2] + ')' : l[3], deltaE: +dEcode(l).toFixed(1) })) })),
    laisses_pour_sam: LAISSES3.map(l => ({ valeur: l.v, fois: l.fois || 1, propose: nomJ(l), deltaE: +l.dE.toFixed(1), ou: l.ou, note: l.note, capture: !!l.nom })),
    aussi_a_voir: { valeur: VERTS.v, fois: VERTS.fois, propose: nomJ(VERTS), deltaE: +VERTS.dE.toFixed(1), ou: VERTS.ou },
    presque_jetons_gardes_pour_le_role: ROLES.map(([v, j, d, ou, pq]) => ({ valeur: v, jeton: j, deltaE: d, ou, pourquoi: pq })) };
}

/* ---- La suite des lots 2 et 3 (05/12/2026, Sam : « ok, make it like that ») -------------------------------------- */
/** Les sélecteurs du lot 2 parmi ceux qui changent (les autres sont du lot 3). */
const SUITE_LOT2 = ['.db-bt.msg .pri i.info', '.db-valoc:hover,.db-valoc.ouv', '.db-tui.or', '.lv-c.m'];
/** Poser une classe à la main sur un élément du banc (la valeur n'est montrée par aucun écran du banc) ou y glisser un élément. */
const poser = (sel, ajout, retrait) => p => p.$eval(sel, (el, [a, r]) => { (r || []).forEach(c => el.classList.remove(c)); a.forEach(c => el.classList.add(c)); }, [ajout, retrait || []]);
const glisser = (dans, html, ou) => p => p.$eval(dans, (el, [h, o]) => el.insertAdjacentHTML(o || 'beforeend', h), [html, ou]);
/** Chaque valeur changée, agrandie : l'écran du lot, le geste qui la montre, la zone ; valeurs : [rôle, avant, jeton, valeur du jeton]. */
const ZOOMS = [
  { lot: 2, titre: 'La valeur du magasin ouverte (commun ; glissée à la main, le banc ne la lit pas)', ecran: 'semaine',
    force: glisser('.db-tui', '<p style="margin:8px 0 0"><button type="button" class="db-valoc ouv"><span class="k">Valeur</span><span class="v">412 000 €</span><span class="dr">▴</span></button></p>'), zone: '.db-valoc', marge: 8,
    valeurs: [['fond', '#fdf6e3', '--prize-soft', '#F6E7CE']] },
  { lot: 2, titre: 'La tuile « or » (Semaine ; classe posée à la main sur une tuile du banc)', ecran: 'semaine', force: poser('.db-tui', ['or']), zone: '.db-tui.or', marge: 6,
    valeurs: [['fond', '#fdf6e3', '--prize-soft', '#F6E7CE']] },
  { lot: 2, titre: 'La priorité « info » d’un message (Opérationnel ; glissée à la main dans un message du banc)', ecran: 'operationnel',
    force: glisser('.db-bt:not(.tit)', '<div class="db-bt msg z-msg"><div class="k">Un message · exemple fictif</div><div class="pri"><i class="info">info</i><i class="warn">à surveiller</i></div></div>', 'afterend'), zone: '.z-msg', marge: 8,
    valeurs: [['fond', '#e8eef8', '--chart-goal-soft', '#DEEAF3']] },
  { lot: 2, titre: 'Un levier « mauvais » (Semaine ; glissé à la main dans une carte du banc)', ecran: 'semaine',
    force: glisser('.db-tui', '<p class="z-lv" style="margin:6px 0 0"><span class="lv-c m">−4 % · exemple</span> <span class="lv-c b">+2 %</span></p>'), zone: '.z-lv', marge: 8,
    valeurs: [['fond, le même rouge à 10 %', 'rgba(192,24,43,.1)', 'rgba(163,32,20,.1)', 'rgba(163,32,20,.1)']] },
  { lot: 3, titre: 'Revue du soir, le bilan : les tâches pas faites', ecran: 'revue-bilan', zone: '.rv-zc', marge: 6,
    valeurs: [['texte, rond, bord (×8 dans la feuille)', '#C0182B', '--stop', '#A32014'], ['filet d’une tâche pas faite', 'rgba(192,24,43,.18)', 'rgba(163,32,20,.18)', 'rgba(163,32,20,.18)']] },
  { lot: 3, titre: 'Revue du soir : un message d’erreur (glissé à la main)', ecran: 'revue-checklist', force: glisser('#rv .rv-pf', '<div class="rv-err">Pas enregistrée : exemple fictif</div>', 'beforebegin'), zone: '#rv .rv-err', marge: 8,
    valeurs: [['fond', '#fbe9eb', '--stop-soft', '#F7E0DC'], ['texte', '#C0182B', '--danger', '#b3261e']] },
  { lot: 3, titre: 'Revue du soir : les trois points d’attente (glissés à la main, sans animation)', ecran: 'revue-checklist', force: glisser('#rv .rv-pf', '<div class="rv-att"><i></i><i></i><i></i></div>', 'beforebegin'), zone: '#rv .rv-att', marge: 2,
    valeurs: [['points', '#c9bfb2', '--faint', '#B8B2A8']] },
  { lot: 3, titre: 'Production, le suivi : « Recuire »', ecran: 'production-suivi', zone: 'tr:has(.pp-tag.ko) td:last-child', marge: 8,
    valeurs: [['fond (et celui d’un message d’échec, .pp-msg.ko)', '#F8E3E5', '--stop-soft', '#F7E0DC']] },
  { lot: 3, titre: 'Production, le plan : la prévision heure par heure', ecran: 'production-plan', zone: '.pp-tab tr:not(.sec):not(.grp):not(.stc) .pp-spark', marge: 10,
    valeurs: [['barres', '#d9d1c6', '--line', '#e6e0d8']] },
  { lot: 3, titre: 'Tâches : la loupe d’une photo (le haut)', ecran: 'taches-loupe', zone: '.db-cql .hd', marge: 30, largeurMax: 640,
    valeurs: [['fond', 'rgba(22,18,14,.94)', 'l’encre à 94 %', 'rgba(28,26,23,.94)']] },
  { lot: 3, titre: 'Tâches et contrôles : le bandeau « tout est repris » (classe posée à la main)', ecran: 'semaine-nc', force: poser('.db-ncbar', ['fini']), zone: '.db-ncbar', marge: 6, largeurMax: 560,
    valeurs: [['fond', '#f6faf7', '--table-head', '#FBF9F5']] },
  { lot: 3, titre: 'Tâches et contrôles : la gravité « majeure » (classe et mot posés à la main sur la première ligne du tiroir)', ecran: 'semaine-nc',
    force: async p => { await poser('.db-ncdl .db-ncg', ['g2'], ['g1', 'g3'])(p); await p.$eval('.db-ncdl .db-ncg', el => { el.innerHTML = 'majeure <small>4/5</small>'; }); }, zone: '.db-ncdl .db-ncg.g2', marge: 10,
    valeurs: [['fond', '#FBE3E6', '--stop-soft', '#F7E0DC']] },
  { lot: 3, titre: 'Tâches et contrôles : l’état « contrôlé » d’un écart (classe posée à la main)', ecran: 'semaine-nc',
    force: poser('.db-ncdl .db-ncst', ['ctl'], ['ok', 'ko', 'rec']), zone: '.db-ncdl .db-ncst.ctl', marge: 10,
    valeurs: [['fond', '#e8eef8', '--chart-goal-soft', '#DEEAF3']] },
  { lot: 3, titre: 'Contrôles en photo (Opérationnel) : une photo facultative (classe posée à la main)', ecran: 'operationnel', force: poser('.db-cqc', ['fac'], ['obl']), zone: '.db-cqc.fac', marge: 8,
    valeurs: [['pointillé', '#b9ad9f', '--faint', '#B8B2A8']] },
];
/** Changées, sans capture : aucun écran du banc ne les montre et les y poser déplacerait la page. */
const SANS_CAPTURE = [{ lot: 3, ou: 'Tâches : la loupe au téléphone (.db-cql.mob ; le téléphone est au lot 5)', avant: '#0d0b09', jeton: '--ink', jv: '#1c1a17' }];
/** Gardées, sur la décision de Sam (et pourquoi). */
const GARDEES = [
  ['#E39A1F ×2', 'la jauge du budget IA presque vide, l’ombre d’un agent « pas content »', 'Sam : garder (--lev-xp identifie le levier XP)'],
  ['#2a2622 ×2', 'le fond posé sous une photo, sous une vignette (Réclamations)', 'Sam : garder les noirs de la photo'],
  ['#111 ×2', 'le texte des boutons sur l’image de la caméra (Réclamations)', 'Sam : garder ceux de l’appareil photo'],
  ['#f1e4d2, #fdebd8, #5c5247 ×2', 'les étiquettes et le bord des cuissons 1, 2 et 4 (Production)', 'couleurs d’identification, classe d'],
  ['#2D7A3E ×7', 'le vert d’une tâche faite (Revue du soir)', 'sans jeton, classe d'],
];
async function zoomer(b, z, cote) {
  const e = ECRANS[z.lot].find(x => x.nom === z.ecran);
  const ecran = Object.assign({}, e, { gestes: async p => { if (e.gestes) { await e.gestes(p); } if (z.force) { await z.force(p); await p.waitForTimeout(300); } } });
  const p = await ouvrir(b, cote, ecran);
  await p.$eval(z.zone, el => el.scrollIntoView({ block: 'center' }));
  const r = await p.evaluate(([s, m, lm]) => { const a = document.querySelector(s).getBoundingClientRect();
    const x = Math.max(0, Math.round(a.left) - m), y = Math.max(0, Math.round(a.top) - m);
    return { x, y, width: Math.min(lm, innerWidth - x, Math.round(a.width) + 2 * m), height: Math.min(innerHeight - y, Math.round(a.height) + 2 * m) }; }, [z.zone, z.marge || 6, z.largeurMax || 1e5]);
  const f = `suite-${ZOOMS.indexOf(z)}-${cote}.png`;
  await p.screenshot({ path: path.join(OUT, f), clip: r }); err2.push(...p.err.map(x => z.ecran + ' : ' + x)); await p.context().close();
  return f;
}
const err2 = [];
async function suite(b) {
  const C = changees(), sels = [...new Set(C.map(c => c.selecteur))];
  if (process.env.PLANCHE_SEULE) { await plancheSuite(b, C); return; }   // essai : la planche seule, rien d'autre d'écrit
  for (const k of ['2', '3']) {
    const vus = {}, res = [], err = [];
    for (const e of ECRANS[k]) {
      for (const cote of ['avant', 'apres']) {
        const p = await ouvrir(b, cote, e); await capturer(p, `suite${k}-${e.nom}-${cote}.png`, e);
        if (cote === 'apres') { (await touches(p, sels)).forEach((n, i) => { vus[sels[i]] = Math.max(vus[sels[i]] || 0, n); }); }
        err.push(...p.err.map(x => e.nom + ' : ' + x)); await p.context().close();
      }
      const d = await comparer(b, `suite${k}-${e.nom}-avant.png`, `suite${k}-${e.nom}-apres.png`);
      res.push(Object.assign({ ecran: e.nom, vue: e.vue }, d));
      console.log(`lot ${k}b`, e.nom.padEnd(24), d.octets_identiques ? 'identiques à l’octet' : `${d.points} points diffèrent sur ${d.total} (écart d’un canal : ${d.ecart_max_canal} / 255 au plus ; zone ${JSON.stringify(d.zone)})`);
    }
    const duLot = c => (k === '2') === SUITE_LOT2.includes(c.selecteur);
    const Ck = C.filter(duLot), sk = [...new Set(Ck.map(c => c.selecteur))];
    const zk = ZOOMS.filter(z => String(z.lot) === k).map(z => ({ ou: z.titre, valeurs: z.valeurs.map(v => ({ role: v[0], avant: v[1], apres: /^--/.test(v[2]) ? 'var(' + v[2] + ')' : v[3], deltaE: +deltaE(surBlanc(v[1]), surBlanc(v[3])).toFixed(1) })) }));
    const sortie = { lot: k + 'b', quoi: 'suite du lot ' + k + ' : les b à ΔE > 2 au jeton, sur l’accord de Sam du 05/12/2026' + (k === '3' ? ' ; les règles .cqf-x, .cqf-d, .cqf-c, .cqf-fl retirées (aucun script ne les écrit)' : ''),
      avant: AVANT, site: 'site assemblé, fausse API du tournage (Magasin démo, ' + mock.DEMO.date + ')', captures: '1280 × 900, échelle 2',
      declarations_changees: Ck.length, changements: Ck, ecrans: res, valeurs_agrandies: zk,
      sans_capture: SANS_CAPTURE.filter(x => String(x.lot) === k), regles_touchees: sk.map(s => ({ selecteur: s, elements_a_l_ecran: vus[s] || 0 })), erreurs_de_page: err };
    fs.writeFileSync(path.join(__dirname, `comparaison-lot${k}b.json`), JSON.stringify(sortie, null, 1) + '\n');
    console.log(`comparaison-lot${k}b.json : ${Ck.length} déclarations ; ` + (err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page'));
  }
  await plancheSuite(b, C);
}
async function plancheSuite(b, C) {
  const lignes = [];
  for (const z of ZOOMS) { z.f = {}; for (const cote of ['avant', 'apres']) { z.f[cote] = await zoomer(b, z, cote); } }
  const W = 560, pt = n => String(Math.round(n * 10) / 10).replace('.', ',');
  const dim = f => { const t = fs.readFileSync(path.join(OUT, f)); return [t.readUInt32BE(16), t.readUInt32BE(20)]; };
  const im = f => { const [w] = dim(f); return `<img src="${img(f)}" style="width:${Math.min(W, w)}px">`; };
  const ligne = z => `<p class="t">${esc(z.titre)}</p><div class="r"><div class="c"><p class="s">Avant</p>${im(z.f.avant)}${z.valeurs.map(v => `<p class="v"><i style="background:${v[1]}"></i><code>${esc(v[1])}</code> ${esc(v[0])}</p>`).join('')}</div>
    <div class="c"><p class="s">Après · au jeton</p>${im(z.f.apres)}${z.valeurs.map(v => `<p class="v"><i style="background:${v[3]}"></i><code>${esc(/^--/.test(v[2]) ? 'var(' + v[2] + ')' : v[3])}</code> ΔE ${pt(deltaE(surBlanc(v[1]), surBlanc(v[3])))}</p>`).join('')}</div></div>`;
  const retirees = [...new Set(C.filter(c => c.regle_retiree).map(c => c.selecteur))];
  const fin = `<h2>Changées sans capture</h2><table>${SANS_CAPTURE.map(x => `<tr><td><div class="a"><i style="background:${x.avant}"></i><i style="background:${x.jv}"></i></div></td><td><code>${x.avant}</code> → <code>var(${x.jeton})</code></td><td>ΔE ${pt(deltaE(hex(x.avant), hex(x.jv)))}</td><td>${esc(x.ou)}</td></tr>`).join('')}</table>
    <h2>Gardées</h2><table>${GARDEES.map(g => `<tr><td><code>${esc(g[0])}</code></td><td>${esc(g[1])}</td><td class="n">${esc(g[2])}</td></tr>`).join('')}</table>
    <h2>Retirées : ${retirees.length} règles mortes</h2><p class="q"><code>${retirees.map(esc).join('</code> · <code>')}</code> — aucun JS, PHP ni HTML du dépôt n’écrit <code>cqf-x</code>, <code>cqf-d</code>, <code>cqf-c</code>, <code>cqf-fl</code> (la frise des contrôles, remplacée par le carrousel le 08/11/2026). Les deux <code>#ddd3c6</code> partent avec elles.</p>`;
  const page = (rows, titre, avecFin) => `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:24px 26px 28px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b;width:${W * 2 + 22}px}
    h1{font-size:22px;margin:0 0 4px} h2{font-size:18px;margin:26px 0 6px} .q{color:#555;margin:0 0 16px}
    .r{display:flex;gap:22px;margin-bottom:20px;align-items:flex-start} .c{flex:0 0 auto;width:${W}px}
    .t{font-weight:650;font-size:15px;margin:0 0 6px} .s{font-size:13px;color:#666;margin:0 0 4px} .v{margin:6px 0 0;font-size:14px} code{font:13px ui-monospace,Menlo,Consolas,monospace}
    .c img{display:block;max-width:${W}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}
    .v i{display:inline-block;width:40px;height:16px;vertical-align:-3px;margin-right:8px;border:1px solid #bbb}
    table{border-collapse:collapse;width:100%;background:#fff;border-radius:6px} td{padding:8px 10px;vertical-align:middle;border-top:1px solid #e6e0d8;font-size:14px}
    .a{width:150px;height:34px;display:flex} .a i{flex:1} .n{color:#777;font-size:13px}</style>
    <h1>${esc(titre)}</h1>
    <p class="q">Sur l’accord de Sam du 05/12/2026 (« ok, make it like that ») : les presque jetons à ΔE > 2 des lots 2 et 3 passent au jeton. Agrandis 2 fois, avant à gauche, après à droite. « À la main » : la valeur n’est à aucun écran du banc, la classe est posée sur un élément du banc pour la capture.</p>
    ${rows.map(ligne).join('')}${avecFin ? fin : ''}`;
  const rendre = async (html, f) => { const ctx = await b.newContext({ viewport: { width: W * 2 + 74, height: 400 }, deviceScaleFactor: 2 }); const p = await ctx.newPage();
    await p.setContent(html); await p.waitForTimeout(300); const h = await p.evaluate(() => document.documentElement.scrollHeight);
    if (f) { await p.screenshot({ path: path.join(__dirname, f), fullPage: true }); } await ctx.close(); return h * 2; };
  const T = '24 · Suite des lots 2 et 3 : les presque jetons à ΔE > 2 au jeton';
  for (const f of ['planche-lots2-3-suite.png', 'planche-lots2-3-suite-a.png', 'planche-lots2-3-suite-b.png']) { fs.rmSync(path.join(__dirname, f), { force: true }); }
  if (await rendre(page(ZOOMS, T, true)) <= 7000) { await rendre(page(ZOOMS, T, true), 'planche-lots2-3-suite.png'); console.log('✓ planche-lots2-3-suite.png'); }
  else {
    let n = Math.ceil(ZOOMS.length / 2); while (n > 1 && await rendre(page(ZOOMS.slice(0, n), T + ' (a)', false)) > 7000) { n--; }
    const ha = await rendre(page(ZOOMS.slice(0, n), T + ' (a)', false), 'planche-lots2-3-suite-a.png'), hb = await rendre(page(ZOOMS.slice(n), T + ' (b)', true), 'planche-lots2-3-suite-b.png');
    console.log(`✓ planche-lots2-3-suite-a.png (${ha} px), -b.png (${hb} px)`); if (hb > 7000) { console.log('⚠ la partie b dépasse 7 000 px'); }
  }
  if (err2.length) { console.log('erreurs de page (planche) : ' + err2.join(' | ')); }
}
