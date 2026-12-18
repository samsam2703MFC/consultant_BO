#!/usr/bin/env node
/*
 * L'essai d'ensemble du rail commun (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md,
 * tâche 11 du plan) : les sept portails du siège, chacun dans un vrai navigateur (Playwright, Chromium), servis en local
 * comme en ligne — le site assemblé (shared/bin/assembler_public.php, puis `php -S` et son routeur) pour le Pilotage, la
 * Formation, Ouvertures (ses deux faces : /ouvertures/ et /ouvertures/formation/), le Commercial et les Agents IA ; vite
 * pour le Marketing (marketing/app) et le Recrutement (recrutement/app/crm/web). TOUTES les API sont simulées
 * (page.route) : aucune requête ne quitte la machine, rien n'est écrit nulle part.
 *
 * Pour chaque portail :
 *   - à 1440 × 900 : le rail fait 246 px ; une seule entrée `aria-current` ; aucun élément `.count` ni `.pastille` dans
 *     le rail ;
 *   - à 1440 × 500, assez bas pour que chaque rail déborde (un rail qui ne déborde pas fait échouer l'essai) : les groupes
 *     défilent (scrollTop > 0, montant dit à la fin), et le haut (logo, portails, recherche, action) et le pied (compte) ne
 *     bougent pas (positions relevées avant et après `scrollTop`, la page défilée aussi) ;
 *   - le comptage : la requête que CE portail fait (le cockpit `POST …/ecrans/vue`, ou son relais : Marketing
 *     `POST /api/v1/marketing/usage/ecran`, CRM `POST /api/usage/ecran`, Troop `POST ../api/admin.php` op `usage_ecran`)
 *     part une fois à l'ouverture d'un écran, pas au redessin (même écran rechoisi, `hashchange` et `popstate` rejoués),
 *     et une fois de plus à l'ouverture d'un autre écran ;
 *   - à 900 × 800 : le rail est caché ; Menu l'ouvre ; Échap le ferme et le focus revient à Menu ; rouvert, le voile le
 *     ferme ; rouvert, une fenêtre élargie à 1200 px le ferme ; rouvert (900 px), le choix d'une entrée le ferme ;
 *   - le registre en panne (500 sur `/ecrans/*` ou sur le relais du portail), puis injoignable (connexion coupée) : aucune
 *     erreur de page, aucun message d'échec à l'écran, et la navigation par le rail marche.
 *   - à 390 × 844, pour le CRM (qui reste lui-même sous 760 px, sa barre d'onglets en bas) : tiroir ouvert, « Se
 *     déconnecter » est à l'écran et reçoit le doigt (elementFromPoint), et rien d'autre (la barre d'onglets) ne se touche
 *     au bas de l'écran.
 *
 *   node shared/bin/essai_rails.cjs   (0 : « OK — 7 rails » ; 1 : la liste des échecs ; 2 : l'essai n'a pas pu tourner)
 *   ESSAI_SEUL=pilotage,marketing … : ces portails seulement ; ESSAI_JOURNAL=1 … : la console des pages (mise au point).
 *
 * Il faut : php (≥ 8.1), Playwright (préinstallé ; jamais `playwright install`), et `npm ci` fait dans marketing/app et
 * recrutement/app/crm/web. Ce n'est pas un `tests_*.cjs` : la CI ne le lance pas (pas de navigateur au déploiement).
 */
'use strict';
const { spawn, execFileSync } = require('child_process');
const fs = require('fs');
const http = require('http');
const net = require('net');
const os = require('os');
const path = require('path');

const RACINE = path.join(__dirname, '..', '..');
const MARKETING = path.join(RACINE, 'marketing/app');
const CRM = path.join(RACINE, 'recrutement/app/crm/web');

let chromium;
try { ({ chromium } = require('playwright')); } catch (e) {
  console.log('ÉCHEC — Playwright introuvable (require(\'playwright\')) : ' + e.message);
  process.exit(2);
}

/* --- Les données simulées ------------------------------------------------------------------------------------------ */

const PORTAILS_LISTE = [
  ['marketing', 'Marketing', 'Campagnes, réseaux sociaux, catalogues', '/marketing/'],
  ['recrutement', 'Recrutement', 'Candidats, développement, contrats', '/crm/'],
  ['formation', 'Formation', 'Formations, manuel du réseau, examens', '/formation/'],
  ['ouvertures', 'Ouvertures', 'Suivi des ouvertures, formation du franchisé', '/ouvertures/'],
  ['pilotage', 'Pilotage', 'Le cockpit du réseau', '/'],
  ['agents', 'Agents IA', 'Le back office de Troop et des agents', '/trooper/admin/'],
  ['commercial', 'Commercial', 'Les commerciaux B2B sur le terrain', '/commercial/'],
].map(([cle, nom, role, url]) => ({ cle, nom, role, url }));

/** GET /acces/moi : un compte du siège, administrateur, à qui les sept portails sont ouverts (la garde le laisse passer). */
const MOI = { connecte: true, siege: true, role: 'siege', nom: 'Sam Verhaegen', prenom: 'Sam',
  compte: { nom: 'Sam Verhaegen', portails: PORTAILS_LISTE.map((p) => p.cle), admin: true }, portails: PORTAILS_LISTE, cockpit: '/' };

const REF = { competences: [], formations: [], postes: [], procedures: [], ressources: [], standards: [], famillesFormation: [], blocs: [],
  phasesFormation: [{ cle: 'pre', fr: 'Pré-ouverture', court: 'Pré' }, { cle: 'ouv', fr: 'Ouverture', court: 'Ouv.' }, { cle: 'con', fr: 'Continue', court: 'Cont.' }] };
const FORMATION = { '/formation/referentiel': REF, '/formation/ref': REF, '/formation/sop/liste': { sops: [] }, '/formation/config': {} };
const SUIVI = { 'suivi-franchise/qui': { nom: 'Sam Verhaegen', fonction: 'Siège' }, 'suivi-franchise/config': { migration: true, actif: true },
  'suivi-franchise/dossiers': { compteurs: {}, dossiers: [] } };

/** Le cockpit (shared/public/assets/js/api.js, ENDPOINTS) : les formes vides de emptyPayload(), `meta` complet ; le plus
    précis d'abord (la première clé contenue dans l'adresse l'emporte). */
const PILOTAGE = {
  '/auth/status': { setup: true, authed: true },
  '/meta': { reseau: { nom: 'L’Atelier By', sousTitre: 'Pilotage réseau' }, utilisateur: { initiales: 'SV', nom: 'Sam Verhaegen', role: 'Administrateur' },
    aujourdhui: '2026-12-17', dateLabel: '17/12/2026', periodeLabel: 'Décembre 2026', exercice: 2026,
    moisLabels: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'],
    seuils: { food: 40, labour: 17, overhead: 13.5, royalties: 3, financieres: 2.2, caEtp: 13000 }, contribOuverture: 0, notes: {},
    familles: [], reportTypes: [], canLogout: true, build: '1217' },
  '/referentiels/roles': { source: null, roles: [] },
  '/referentiels/': [],
  '/stores/perf': null,
  '/stores/': [],
  '/stores': [],
  '/projects': [],
  '/pwa/reports': { base: '', magasins: [], partages: [] },
  '/pwa/tasks': { date: '', dates: [], shops: [], consultants: [], totals: { taches: 0, valides: 0, refuses: 0, aValider: 0, noteMoy: null }, indispo: true },
  '/pwa/compte': { base: '', phone: '', motDePasseDefini: false, configure: false },
  '/erp/compte': { base: '', phone: '', motDePasseDefini: false, configure: false, jetonValide: false },
  '/production/groupes': { groupes: [] },
  '/production/categories': { categories: [] },
  '/production/periodes': { periodes: [] },
  '/production/catalogue': [],
  '/targets': [], '/consultants': [], '/fournisseurs': [], '/people': [], '/journal': [], '/products/scoring': [],
};

/** GET /api/v1/marketing/references : chaque référentiel, vide (marketing/app/src/state/references). */
const REFERENCES_MARKETING = Object.fromEntries(['trackingActions', 'levers', 'campaignStatuses', 'campaignTypes', 'leadStatuses', 'b2bSectors', 'formats', 'positions', 'channels', 'crmSegments', 'uniforms', 'offerTemplates', 'tones', 'agencyAsks', 'b2bOptions', 'retroplanningDefaults', 'clientTargets', 'costKinds', 'fundSources', 'reviewPlatforms', 'salesChannels', 'promotionMechanics', 'posAnswerTypes', 'campaignColors'].map((k) => [k, []]));

/** Le relais du Marketing et du CRM, les ops de Troop, les routes du cockpit : la requête qui compte un écran. */
const cockpitVue = (q) => q.method === 'POST' && /\/api\/cockpit\/ecrans\/vue$/.test(q.chemin);
const cockpitPanne = (q) => /\/api\/cockpit\/ecrans\//.test(q.chemin);

/*
 * Les sept portails (huit pages : Ouvertures a deux faces, un même MENU). `url` : l'adresse, relative au serveur `srv` ;
 * `stubs` : chemin (sous-chaîne) → réponse JSON, la première qui va ; `compte(q)` : la requête qui compte un écran, et
 * `cle(q)` l'écran qu'elle porte ; `panne(q)` : ce qui tombe en panne dans l'essai de panne ; `vers` : le libellé de
 * l'entrée du rail qui mène à un autre écran ; `depart` / `arrivee` : l'écran compté au départ, puis après ce choix.
 */
const PAGES = [
  { portail: 'pilotage', nom: 'Pilotage', srv: 'site', url: '/',
    stubs: PILOTAGE,
    compte: cockpitVue, cle: (q) => q.corps.ecran, panne: cockpitPanne, vers: 'Benchmark', depart: 'resultatJour', arrivee: 'benchmark' },
  { portail: 'formation', nom: 'Formation', srv: 'site', url: '/formation/', stubs: FORMATION,
    compte: cockpitVue, cle: (q) => q.corps.ecran, panne: cockpitPanne, vers: 'Données du panel', depart: 'formation-accueil', arrivee: 'formation-rfdonnees' },
  { portail: 'ouvertures', nom: 'Ouvertures (suivi)', srv: 'site', url: '/ouvertures/', stubs: SUIVI,
    compte: cockpitVue, cle: (q) => q.corps.ecran, panne: cockpitPanne, vers: 'Agenda des ouvertures', depart: 'ouvertures-dossiers', arrivee: 'ouvertures-agenda' },
  { portail: 'ouvertures', nom: 'Ouvertures (formation)', srv: 'site', url: '/ouvertures/formation/', stubs: FORMATION,
    compte: cockpitVue, cle: (q) => q.corps.ecran, panne: cockpitPanne, vers: 'Compétences', depart: 'ouvertures-rfformations', arrivee: 'ouvertures-rfcompetences' },
  { portail: 'commercial', nom: 'Commercial', srv: 'site', url: '/commercial/',
    stubs: { 'commercial/config': { magasins: [{ id: 1, nom: 'Uccle', cps: [] }], smtp: { ok: true, expediteur: 'commercial@atelierby.be' }, modeles: [], secteurs: [], reglages: {}, aBrancher: {}, cockpit: '/' } },
    compte: cockpitVue, cle: (q) => q.corps.ecran, panne: cockpitPanne, vers: 'Tableau de bord', depart: 'commercial-semaine', arrivee: 'commercial-tableau' },
  { portail: 'agents', nom: 'Agents IA', srv: 'site', url: '/trooper/admin/',
    stubs: { '/trooper/api/admin.php': { postes: [], humeurs: { bilans: {}, slugs: [] }, rapports: [], rapports_tous: [], moi: { nom: 'Sam Verhaegen', profil_nom: 'PDG' },
      acces: { fonctions: [], profils: { consultant: { fonctions: [], budget: 0 }, franchise: { fonctions: [], budget: 0 } }, pdg_telephones: [], personnes: [], noms_profils: {}, ouvert: false, budget: {} } } },
    // Troop compte par son API (op usage_ecran) ; elle relaie au cockpit.
    compte: (q) => q.method === 'POST' && /\/trooper\/api\/admin\.php$/.test(q.chemin) && q.corps.op === 'usage_ecran',
    cle: (q) => 'agents-' + q.corps.section,
    panne: (q) => q.method === 'POST' && /\/trooper\/api\/admin\.php$/.test(q.chemin) && /^usage_/.test(String(q.corps.op)),
    vers: 'Personnes', depart: 'agents-acces', arrivee: 'agents-personnes' },
  { portail: 'marketing', nom: 'Marketing', srv: 'marketing', url: '/',
    stubs: { '/marketing/session': { authenticated: true, via: 'erp', label: 'Sam Verhaegen', portails: PORTAILS_LISTE.map((p) => ({ cle: p.cle, nom: p.nom, url: p.url })) },
      '/marketing/references': REFERENCES_MARKETING, '/marketing/brands': [], '/marketing/shops': [], '/marketing/campaigns': [], '/funds/ledger': [], '/stores/perf': [] },
    // Le relais de l'API du Marketing (POST /api/v1/marketing/usage/ecran) : le préfixe « marketing- » est posé par l'API.
    compte: (q) => q.method === 'POST' && /\/api\/v1\/marketing\/usage\/ecran$/.test(q.chemin),
    cle: (q) => 'marketing-' + q.corps.ecran,
    panne: (q) => /\/api\/v1\/marketing\/usage\//.test(q.chemin),
    vers: 'Calendrier marketing', depart: 'marketing-dashboard', arrivee: 'marketing-calendar' },
  { portail: 'recrutement', nom: 'Recrutement', srv: 'crm', url: '/',
    stubs: { '/api/session': { authenticated: true, user: { name: 'Sam Verhaegen', email: 'sam@atelierby.be', role: 'admin' } }, '/api/settings': { portails: [] },
      '/api/state': { stages: [], candidates: [], zones: [] }, '/api/reminders': [], '/api/opportunities': [], '/api/campaigns': [], '/api/consultants': [],
      '/api/stage-modules': [], '/api/stage-files': [], '/api/doc-templates': [], '/api/forms/answered': [], '/api/nl/types': [],
      '/api/legal/docs': { docs: [] }, '/api/expansions/retours': { lieux: [], relanceJours: 7 }, '/api/countdown': { projets: [], modele: 0, retard: 0, lignes: {} } },
    // Le relais du CRM (POST ./api/usage/ecran) : le préfixe « recrutement- » est posé par l'API.
    compte: (q) => q.method === 'POST' && /^\/api\/usage\/ecran$/.test(q.chemin),
    cle: (q) => 'recrutement-' + q.corps.ecran,
    panne: (q) => /^\/api\/usage\//.test(q.chemin),
    vers: 'Rendez-vous', depart: 'recrutement-parcours', arrivee: 'recrutement-rendezvous',
    // Sous 760 px, le CRM pose sa barre d'onglets en bas de l'écran (styles.css) : le tiroir ouvert la cache.
    telephone: true },
];

/* --- Les serveurs locaux ------------------------------------------------------------------------------------------- */

const enfants = [];
let dossierTmp = null;

function portLibre() {
  return new Promise((ok, ko) => {
    const s = net.createServer();
    s.once('error', ko);
    s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => ok(p)); });
  });
}
function lancer(cmd, args, cwd, nom) {
  const p = spawn(cmd, args, { cwd, stdio: ['ignore', 'pipe', 'pipe'], env: Object.assign({}, process.env, { BROWSER: 'none' }) });
  let journal = '';
  p.stdout.on('data', (d) => { journal = (journal + d).slice(-4000); });
  p.stderr.on('data', (d) => { journal = (journal + d).slice(-4000); });
  p.journal = () => journal;
  p.nom = nom;
  enfants.push(p);
  return p;
}
function repond(url) {
  return new Promise((ok) => {
    const r = http.get(url, (res) => { res.resume(); ok(res.statusCode > 0); });
    r.on('error', () => ok(false));
    r.setTimeout(2000, () => { r.destroy(); ok(false); });
  });
}
async function attendre(url, enfant, delai) {
  const fin = Date.now() + delai;
  while (Date.now() < fin) {
    if (enfant.exitCode != null) { throw new Error(enfant.nom + ' s’est arrêté :\n' + enfant.journal()); }
    if (await repond(url)) { return; }
    await new Promise((r) => setTimeout(r, 250));
  }
  throw new Error(enfant.nom + ' ne répond pas à ' + url + ' :\n' + enfant.journal());
}
function arreter() {
  for (const p of enfants) { try { p.kill('SIGTERM'); } catch (e) { /* déjà arrêté */ } }
  if (dossierTmp) { try { fs.rmSync(dossierTmp, { recursive: true, force: true }); } catch (e) { /* tant pis */ } }
}

async function serveurs() {
  dossierTmp = fs.mkdtempSync(path.join(os.tmpdir(), 'essai-rails-'));
  const site = path.join(dossierTmp, 'site');
  execFileSync('php', [path.join(RACINE, 'shared/bin/assembler_public.php'), site], { cwd: RACINE, stdio: 'pipe' });
  const [pSite, pMar, pCrm] = [await portLibre(), await portLibre(), await portLibre()];
  const php = lancer('php', ['-S', '127.0.0.1:' + pSite, '-t', site, path.join(site, 'router.php')], RACINE, 'php -S (site assemblé)');
  for (const [d, nom] of [[MARKETING, 'marketing/app'], [CRM, 'recrutement/app/crm/web']]) {
    if (!fs.existsSync(path.join(d, 'node_modules/vite/bin/vite.js'))) { throw new Error('vite absent de ' + nom + ' : lancer `npm ci` dans ce dossier'); }
  }
  const vite = (d, p, nom) => lancer(process.execPath, [path.join(d, 'node_modules/vite/bin/vite.js'), '--port', String(p), '--strictPort', '--host', '127.0.0.1'], d, nom);
  const mar = vite(MARKETING, pMar, 'vite (Marketing)');
  const crm = vite(CRM, pCrm, 'vite (CRM)');
  const base = { site: 'http://127.0.0.1:' + pSite, marketing: 'http://127.0.0.1:' + pMar, crm: 'http://127.0.0.1:' + pCrm };
  await attendre(base.site + '/', php, 15000);
  await attendre(base.marketing + '/', mar, 60000);
  await attendre(base.crm + '/', crm, 60000);
  return base;
}

/* --- L'essai d'une page -------------------------------------------------------------------------------------------- */

const echecs = [];
let nEssais = 0;
function verifier(page, nom, cond, detail) {
  nEssais++;
  if (!cond) { echecs.push(page.nom + ' · ' + nom + (detail ? ' — ' + detail : '')); }
  return !!cond;
}
const API = /^\/api\/|\/api\/cockpit\/|\.php$/;
const pause = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * Un contexte neuf (stockage vide, état de module neuf) pour la page `P`, son API simulée. `panne` : null, '500' ou
 * 'coupure' (ce que `P.panne` désigne répond 500, ou la connexion est coupée). Rend { ctx, page, vues, erreurs, sorties }.
 */
async function ouvrir(nav, base, P, largeur, hauteur, panne) {
  const ctx = await nav.newContext({ viewport: { width: largeur, height: hauteur }, deviceScaleFactor: 1 });
  const page = await ctx.newPage();
  const etat = { vues: [], erreurs: [], sorties: [] };
  page.on('pageerror', (e) => {
    etat.erreurs.push(String(e && e.message || e).slice(0, 200));
    if (process.env.ESSAI_JOURNAL) { console.log('    [' + P.nom + ' · erreur] ' + String(e && e.stack || e).slice(0, 600)); }
  });
  // Le cockpit attrape l'échec d'un rendu (panneRendu) et le dit à la console : c'est une erreur de page comme une autre.
  page.on('console', (m) => { if (m.type() === 'error' && /rendu impossible/.test(m.text())) { etat.erreurs.push(m.text().slice(0, 200)); } });
  if (process.env.ESSAI_JOURNAL) { page.on('console', (m) => console.log('    [' + P.nom + ' · ' + m.type() + '] ' + m.text().slice(0, 300))); }
  await page.route('**/*', async (route) => {
    const r = route.request();
    const u = new URL(r.url());
    // Rien ne quitte la machine : toute adresse qui n'est pas un des trois serveurs locaux est coupée.
    if (u.hostname !== '127.0.0.1') { etat.sorties.push(u.host); return route.abort(); }
    if (!API.test(u.pathname)) { return route.continue(); }
    let corps = {};
    try { corps = JSON.parse(r.postData() || '{}') || {}; } catch (e) { corps = {}; }
    const q = { method: r.method(), chemin: u.pathname, recherche: u.search, corps };
    if (P.compte(q)) { etat.vues.push(P.cle(q)); }
    if (panne && P.panne(q)) {
      if (panne === 'coupure') { return route.abort('connectionrefused'); }
      return route.fulfill({ status: 500, contentType: 'application/json', body: '{"error":"panne simulée"}' });
    }
    let d = {};
    if (/\/acces\/moi$/.test(u.pathname)) { d = MOI; } else {
      const k = Object.keys(P.stubs).find((c) => (u.pathname + u.search).includes(c));
      if (k) { d = P.stubs[k]; }
    }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(d) });
  });
  await page.goto(base[P.srv] + P.url);
  await page.waitForSelector('nav.sidebar.rail .sidebar__item[aria-current="page"]', { state: 'attached', timeout: 45000 });
  await pause(900);
  return Object.assign({ ctx, page }, etat);
}

/** L'entrée du rail dont le libellé est `label` (le texte exact de `.sidebar__item-label`). */
const entree = (page, label) => page.locator('nav.sidebar.rail .sidebar__item').filter({ has: page.locator('.sidebar__item-label', { hasText: new RegExp('^' + label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '$') }) }).first();
const libelleActif = (page) => page.evaluate(() => { const a = document.querySelectorAll('nav.sidebar.rail [aria-current]'); return a.length === 1 ? a[0].querySelector('.sidebar__item-label').textContent : a.length + ' entrées'; });
const tiroirOuvert = (page) => page.evaluate(() => document.documentElement.classList.contains('rail-ouvert'));
const focusMenu = (page) => page.evaluate(() => !!(document.activeElement && document.activeElement.matches('[data-rail="menu"]')));
/** Le rail est-il à l'écran (visible et dans la fenêtre) ? */
const railVu = (page) => page.evaluate(() => {
  const r = document.querySelector('nav.sidebar.rail');
  if (!r) { return false; }
  const b = r.getBoundingClientRect();
  return getComputedStyle(r).visibility === 'visible' && getComputedStyle(r).display !== 'none' && b.right > 10 && b.left > -10 && b.width > 0;
});

/** La hauteur de fenêtre où l'on fait défiler les groupes ; ce que chaque page a défilé (px), dit à la fin. */
const HAUTEUR_DEFILEMENT = 500;
const DEFILEMENTS = {};

/** 1440 × 900 : la mesure, l'entrée active, pas de pastille ; le comptage ; puis, à 1440 × 500, le défilement. */
async function essaiBureau(nav, base, P) {
  const o = await ouvrir(nav, base, P, 1440, 900, null);
  const { page } = o;
  try {
    const m = await page.evaluate(() => {
      const r = document.querySelector('nav.sidebar.rail');
      const g = r.querySelector('.rail__groupes'), b = r.querySelector('.rail__bas');
      return { largeur: r.getBoundingClientRect().width, overflow: getComputedStyle(g).overflowY,
        piedBas: b.getBoundingClientRect().bottom, fenetre: window.innerHeight,
        courants: r.querySelectorAll('[aria-current]').length, pastilles: r.querySelectorAll('.count, .pastille').length };
    });
    verifier(P, '246 px', Math.abs(m.largeur - 246) < 0.5, 'largeur ' + m.largeur);
    verifier(P, 'les groupes défilent (overflow-y auto)', m.overflow === 'auto', 'overflow-y ' + m.overflow);
    verifier(P, 'le pied est dans la fenêtre', m.piedBas <= m.fenetre + 1, 'bas du pied ' + m.piedBas + ' / ' + m.fenetre);
    verifier(P, 'une seule entrée aria-current', m.courants === 1, m.courants + ' entrées');
    verifier(P, 'aucune .count ni .pastille dans le rail', m.pastilles === 0, m.pastilles + ' élément(s)');

    // Le comptage : l'écran de départ, une fois.
    verifier(P, 'l’écran de départ compté une fois', JSON.stringify(o.vues) === JSON.stringify([P.depart]), JSON.stringify(o.vues));
    // Le redessin : le même écran rechoisi, hashchange et popstate rejoués (le routeur de chaque page redessine).
    await entree(page, await libelleActif(page)).click();
    await page.evaluate(() => { window.dispatchEvent(new HashChangeEvent('hashchange')); window.dispatchEvent(new PopStateEvent('popstate')); });
    await pause(700);
    verifier(P, 'un redessin ne compte pas', o.vues.length === 1, JSON.stringify(o.vues));
    // Un autre écran : compté une fois, son entrée allumée.
    await entree(page, P.vers).click();
    await pause(1200);
    verifier(P, 'un autre écran compté une fois', JSON.stringify(o.vues) === JSON.stringify([P.depart, P.arrivee]), JSON.stringify(o.vues));
    verifier(P, 'son entrée allumée', (await libelleActif(page)) === P.vers, await libelleActif(page));
    await entree(page, P.vers).click();
    await page.evaluate(() => { window.dispatchEvent(new HashChangeEvent('hashchange')); window.dispatchEvent(new PopStateEvent('popstate')); });
    await pause(700);
    verifier(P, 'son redessin ne compte pas', o.vues.length === 2, JSON.stringify(o.vues));

    // Le défilement, à 1440 × 500 : assez bas pour que les groupes de chaque rail débordent (à 900 px de haut, un rail
    // court ne déborde pas, et « le haut et le pied ne bougent pas » passerait sans que rien n'ait défilé). Un rail qui
    // ne déborde pas fait échouer l'essai.
    await page.setViewportSize({ width: 1440, height: HAUTEUR_DEFILEMENT });
    await pause(500);
    const d = await page.evaluate(() => {
      const r = document.querySelector('nav.sidebar.rail');
      const g = r.querySelector('.rail__groupes'), h = r.querySelector('.rail__haut'), b = r.querySelector('.rail__bas');
      const pos = () => [h.getBoundingClientRect(), b.getBoundingClientRect()].map((x) => [x.top, x.bottom, x.left].map((v) => Math.round(v * 10) / 10));
      g.scrollTop = 0; window.scrollTo(0, 0);
      const avant = pos();
      const deborde = g.scrollHeight > g.clientHeight + 1;
      g.scrollTop = g.scrollHeight;
      window.scrollTo(0, 5000);
      const apres = pos();
      const defile = g.scrollTop;
      g.scrollTop = 0; window.scrollTo(0, 0);
      return { avant, apres, deborde, defile, piedBas: b.getBoundingClientRect().bottom, fenetre: window.innerHeight };
    });
    DEFILEMENTS[P.nom] = d.defile;
    verifier(P, 'les groupes débordent à 1440 × ' + HAUTEUR_DEFILEMENT, d.deborde, 'aucun débordement : rien ne défilerait');
    verifier(P, 'les groupes défilent vraiment', d.defile > 0, 'scrollTop ' + d.defile);
    verifier(P, 'le haut et le pied ne bougent pas quand les groupes défilent', JSON.stringify(d.avant) === JSON.stringify(d.apres), JSON.stringify(d.avant) + ' → ' + JSON.stringify(d.apres));
    verifier(P, 'le pied est dans la fenêtre à 1440 × ' + HAUTEUR_DEFILEMENT, d.piedBas <= d.fenetre + 1, 'bas du pied ' + d.piedBas + ' / ' + d.fenetre);
    verifier(P, 'aucune erreur de page', o.erreurs.length === 0, o.erreurs.join(' | '));
  } finally { await o.ctx.close(); }
  return o.sorties;
}

/** 900 × 800 : le tiroir. */
async function essaiTiroir(nav, base, P) {
  const o = await ouvrir(nav, base, P, 900, 800, null);
  const { page } = o;
  const menu = page.locator('[data-rail="menu"]').first();
  const ouvrirTiroir = async () => { await menu.click(); await pause(350); };
  try {
    verifier(P, '900 px : rail caché', !(await railVu(page)) && !(await tiroirOuvert(page)));
    verifier(P, '900 px : bouton Menu visible', await menu.isVisible());
    await ouvrirTiroir();
    verifier(P, 'Menu ouvre le tiroir', (await tiroirOuvert(page)) && (await railVu(page)));
    verifier(P, 'le voile est posé', await page.locator('.rail-voile').first().isVisible());
    await page.keyboard.press('Escape');
    await pause(350);
    verifier(P, 'Échap ferme le tiroir', !(await tiroirOuvert(page)) && !(await railVu(page)));
    verifier(P, 'Échap : le focus revient à Menu', await focusMenu(page));
    await ouvrirTiroir();
    await page.mouse.click(860, 400);   // sur le voile, à droite du rail (246 px)
    await pause(350);
    verifier(P, 'le voile ferme le tiroir', !(await tiroirOuvert(page)) && !(await railVu(page)));
    verifier(P, 'le voile : le focus revient à Menu', await focusMenu(page));
    await ouvrirTiroir();
    await page.setViewportSize({ width: 1200, height: 800 });
    await pause(350);
    verifier(P, 'élargie à 1200 px, le tiroir se ferme', !(await tiroirOuvert(page)));
    verifier(P, 'à 1200 px, le rail est à sa place', await railVu(page));
    await page.setViewportSize({ width: 900, height: 800 });
    await pause(350);
    verifier(P, 'revenue à 900 px, le rail reste caché', !(await railVu(page)));
    await ouvrirTiroir();
    await entree(page, P.vers).click();
    await pause(900);
    verifier(P, 'le choix d’une entrée ferme le tiroir', !(await tiroirOuvert(page)) && !(await railVu(page)));
    verifier(P, 'le choix d’une entrée ouvre son écran', (await libelleActif(page)) === P.vers, await libelleActif(page));
    verifier(P, 'tiroir : aucune erreur de page', o.erreurs.length === 0, o.erreurs.join(' | '));
  } finally { await o.ctx.close(); }
  return o.sorties;
}

/**
 * 390 × 844 (un téléphone), pour les pages qui restent elles-mêmes sous 760 px (le CRM, sa barre d'onglets en bas) :
 * tiroir ouvert, le pied du rail est à l'écran et « Se déconnecter » reçoit le doigt (elementFromPoint), rien ne le
 * recouvre (relecture finale, I-2).
 */
async function essaiTelephone(nav, base, P) {
  const o = await ouvrir(nav, base, P, 390, 844, null);
  const { page } = o;
  try {
    await page.locator('[data-rail="menu"]').first().click();
    await pause(400);
    verifier(P, '390 px : Menu ouvre le tiroir', (await tiroirOuvert(page)) && (await railVu(page)));
    const q = await page.evaluate(() => {
      const b = document.querySelector('nav.sidebar.rail [data-rail="quitter"]');
      if (!b) { return { absent: true }; }
      const r = b.getBoundingClientRect();
      const x = r.left + r.width / 2, y = r.top + r.height / 2;
      const t = document.elementFromPoint(x, y);
      return { bas: r.bottom, fenetre: window.innerHeight, atteint: !!(t && (t === b || b.contains(t))),
        dessus: t ? (t.className && t.className.baseVal !== undefined ? t.className.baseVal : String(t.className || t.tagName)) : 'rien' };
    });
    verifier(P, '390 px : « Se déconnecter » dans la fenêtre', !q.absent && q.bas <= q.fenetre + 1, JSON.stringify(q));
    verifier(P, '390 px : « Se déconnecter » reçoit le doigt', !!q.atteint, 'recouvert par ' + q.dessus);
    // Ce qui vit sous le tiroir (la barre d'onglets du CRM) ne se touche pas tant qu'il est ouvert : au bas de l'écran,
    // le doigt tombe sur le rail ou le voile.
    const dessous = await page.evaluate(() => [30, 195, 360].map((x) => {
      const t = document.elementFromPoint(x, window.innerHeight - 20);
      return t && t.closest('nav.sidebar.rail, .rail-voile') ? '' : (t ? ((t.closest('[class]') || t).getAttribute('class') || t.tagName).split(' ')[0] : 'rien');
    }).filter(Boolean));
    verifier(P, '390 px : tiroir ouvert, rien d’autre ne se touche au bas de l’écran', dessous.length === 0, 'touché : ' + dessous.join(', '));
    verifier(P, '390 px : aucune erreur de page', o.erreurs.length === 0, o.erreurs.join(' | '));
  } finally { await o.ctx.close(); }
  return o.sorties;
}

/** Le registre en panne, puis injoignable : la page s'affiche et navigue, aucune erreur, rien à l'écran. */
async function essaiPanne(nav, base, P, panne) {
  const o = await ouvrir(nav, base, P, 1440, 900, panne);
  const { page } = o;
  try {
    await entree(page, P.vers).click();
    await pause(1500);
    const texte = await page.evaluate(() => document.body.innerText);
    verifier(P, panne + ' : la navigation marche', (await libelleActif(page)) === P.vers, await libelleActif(page));
    verifier(P, panne + ' : le comptage a bien été tenté', o.vues.length >= 2, JSON.stringify(o.vues));
    verifier(P, panne + ' : aucune erreur de page', o.erreurs.length === 0, o.erreurs.join(' | '));
    const vu = (texte.match(/HTTP 500|panne simulée|Échec de l’enregistrement|serveur injoignable/) || [])[0];
    verifier(P, panne + ' : aucun message d’échec à l’écran', !vu, vu);
  } finally { await o.ctx.close(); }
  return o.sorties;
}

/* --- Le tout ------------------------------------------------------------------------------------------------------- */

(async () => {
  let base;
  try { base = await serveurs(); } catch (e) {
    arreter();
    console.log('ÉCHEC — l’essai n’a pas pu démarrer : ' + e.message);
    process.exit(2);
  }
  // ESSAI_SEUL=pilotage,marketing : quelques portails seulement (mise au point).
  const seul = (process.env.ESSAI_SEUL || '').split(',').filter(Boolean);
  const vues = PAGES.filter((x) => !seul.length || seul.includes(x.portail));
  const nav = await chromium.launch();
  const sorties = new Set();
  try {
    for (const P of vues) {
      const essais = [() => essaiBureau(nav, base, P), () => essaiTiroir(nav, base, P), () => essaiPanne(nav, base, P, '500'), () => essaiPanne(nav, base, P, 'coupure')];
      if (P.telephone) { essais.push(() => essaiTelephone(nav, base, P)); }
      for (const f of essais) {
        try { (await f()).forEach((h) => sorties.add(h)); } catch (e) { verifier(P, 'l’essai se déroule', false, String(e && e.message || e).split('\n')[0]); }
      }
      process.stdout.write('  ' + P.nom + ' : vu\n');
    }
  } finally {
    await nav.close();
    arreter();
  }
  if (sorties.size) { console.log('  (requêtes coupées vers : ' + [...sorties].join(', ') + ')'); }
  const def = Object.entries(DEFILEMENTS);
  if (def.length) { console.log('  défilement des groupes à 1440 × ' + HAUTEUR_DEFILEMENT + ' : ' + def.map(([n, px]) => n + ' ' + px + ' px').join(', ')); }
  const portails = new Set(vues.map((p) => p.portail)).size;
  if (echecs.length) {
    console.log('ÉCHEC — ' + echecs.length + ' sur ' + nEssais + ' vérifications\n' + echecs.map((e) => '  - ' + e).join('\n'));
    process.exit(1);
  }
  console.log('OK — ' + portails + ' rails (' + vues.length + ' pages, ' + nEssais + ' vérifications)');
})().catch((e) => { arreter(); console.log('ÉCHEC — ' + (e && e.stack || e)); process.exit(2); });
