/* Captures de la page « Suivi franchisé » (/suivi-franchise/, 12/12/2026) — le contrôle de chaque écran.
 *
 *   node formation/tools/suivi_franchise/captures.cjs
 *
 * Assemble le site (php shared/bin/assembler_public.php public), lance le serveur de développement
 * (php -S 127.0.0.1:8080 -t public public/router.php), sème la base du banc (banc.php, à côté), puis ouvre l'adresse
 * signée et chaque écran de ECRANS à 1440 × 1000. Échoue (code ≠ 0) à la première erreur JavaScript de la page, à une
 * requête d'API ≥ 400 non attendue, à un écran resté sur « Chargement… » plus de 5 s, ou à un écran de ECRANS encore
 * « Écran à venir. ». Cas à part : sans identité (ni ?de= ni cookie) ⇒ l'écran « Ouvrez le Suivi franchisé depuis le
 * CRM », avec le lien « CRM — recrutement ↗ » (l'adresse que le banc pose) ; sf.actif = '0' ⇒ l'écran « pas encore en
 * service ». Le serveur PHP est arrêté quoi qu'il arrive. Les PNG vont dans
 * formation/docs/maquettes/suivi-franchise/captures/.
 *
 * La base : COCKPIT_DB_HOST / NAME / USER / PASSWORD (sinon la base locale du banc : localhost, sf_banc, sf / sf).
 */
'use strict';

// Les écrans contrôlés (hash), complétés par chaque tâche d'écran. Le rail sur #dossiers est capturé à part (avant
// que l'écran des dossiers n'existe, il y dit « Écran à venir. »). « {Nom} » = l'id du dossier du banc qui porte ce nom
// (ligne « Dossiers : » de banc.php) ; le fichier garde le nom. Camille : l'étape se valide (l'aperçu, &valider=1) ;
// Hugo : bloquée (délai, règle d'examen) ; Léa : arrêtée, à l'étape Formation. « {cd:Nom} » = l'id du countdown du
// dossier de ce nom (ligne « Countdowns : » de banc.php).
const ECRANS = ['#dossiers?filtre=tous', '#agenda', '#dossier?id={Camille Banc}', '#dossier?id={Camille Banc}&valider=1',
  '#dossier?id={Hugo Essai}', '#dossier?id={Léa Exemple}', '#taches', '#taches?id={cd:Camille Banc}', '#taches?modele=1',
  '#formation', '#formateurs', '#application?id={Camille Banc}', '#examens', '#examens?voir={Camille Banc}', '#renouvellements', '#equipes'];
module.exports = { ECRANS };

const path = require('path');
const fs = require('fs');
const { spawn, spawnSync } = require('child_process');

const RACINE = path.resolve(__dirname, '../../..');
const SORTIE = path.join(RACINE, 'formation/docs/maquettes/suivi-franchise/captures');
const PORT = 8080;
const BASE = `http://127.0.0.1:${PORT}`;
const ENV = Object.assign({}, process.env);
if (!ENV.COCKPIT_DB_NAME) Object.assign(ENV, { COCKPIT_DB_HOST: 'localhost', COCKPIT_DB_NAME: 'sf_banc', COCKPIT_DB_USER: 'sf', COCKPIT_DB_PASSWORD: 'sf' });
ENV.COCKPIT_URL = ENV.COCKPIT_URL || `${BASE}/`;   // « Retour au cockpit » : le cockpit du serveur de développement

const nomFichier = h => h.replace(/^#/, '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'accueil';
let DOSSIERS = {};   // {nom: id} des dossiers semés par le banc
let COUNTDOWNS = {};   // {nom du dossier: id de son countdown}

function banc(...args) {
  const r = spawnSync('php', ['formation/tools/suivi_franchise/banc.php', ...args, `--adresse=${BASE}`], { cwd: RACINE, env: ENV, encoding: 'utf8' });
  if (r.status !== 0) throw new Error('banc.php ' + args.join(' ') + ' : ' + (r.stderr || r.stdout));
  const lignes = r.stdout.trim().split('\n');
  const d = lignes.find(l => l.startsWith('Dossiers : '));
  if (d) DOSSIERS = JSON.parse(d.slice('Dossiers : '.length));
  const c = lignes.find(l => l.startsWith('Countdowns : '));
  if (c) COUNTDOWNS = JSON.parse(c.slice('Countdowns : '.length));
  return lignes.pop();
}
/** « {Nom} » → l'id du dossier du banc ; « {cd:Nom} » → l'id de son countdown. */
function resoudre(h) {
  return h.replace(/\{(cd:)?([^}]+)\}/g, (x, cd, nom) => {
    const t = cd ? COUNTDOWNS : DOSSIERS;
    if (!t[nom]) throw new Error(`${h} : le banc n'a pas semé ${cd ? 'le countdown du dossier' : 'le dossier'} « ${nom} »`);
    return t[nom];
  });
}

function attendreServeur(ms) {
  const fin = Date.now() + ms;
  return new Promise((ok, ko) => {
    const essai = () => fetch(`${BASE}/suivi-franchise/`).then(() => ok(), () => (Date.now() > fin ? ko(new Error('le serveur de développement ne répond pas')) : setTimeout(essai, 200)));
    essai();
  });
}

/** Ouvre une page et relève ce qui doit faire échouer (erreurs JS, API ≥ 400 non attendue). */
async function surveiller(page, attendus, fautes) {
  page.on('pageerror', e => fautes.push('erreur JavaScript : ' + e.message));
  page.on('response', r => {
    const u = r.url();
    if (r.status() >= 400 && u.startsWith(BASE) && !u.includes('/api/cockpit/')) { fautes.push(`fichier ${r.status()} : ${new URL(u).pathname}`); return; }   // la garde, une feuille, une police…
    if (!u.includes('/api/cockpit/') || r.status() < 400) return;
    const chemin = new URL(u).pathname.replace(/^.*\/api\/cockpit/, '');
    if (!attendus.some(a => a.status === r.status() && chemin.startsWith(a.chemin))) fautes.push(`API ${r.status()} non attendue : ${chemin}`);
  });
}

/** Attend que #page ne dise plus « Chargement… » (5 s au plus). */
async function charge(page, quoi) {
  try {
    await page.waitForFunction(() => { const p = document.getElementById('page'); return p && !/Chargement…/.test(p.textContent); }, null, { timeout: 5000 });
  } catch (e) { throw new Error(`${quoi} : reste sur « Chargement… » plus de 5 s`); }
  await page.evaluate(() => document.fonts.ready);
  await page.waitForTimeout(200);
}

async function main() {
  let chromium;
  try { ({ chromium } = require('playwright')); } catch (e) { throw new Error('playwright introuvable (npm i playwright)'); }
  console.log('Assemblage du site…');
  const a = spawnSync('php', ['shared/bin/assembler_public.php', 'public'], { cwd: RACINE, encoding: 'utf8' });
  if (a.status !== 0) throw new Error('assemblage : ' + (a.stderr || a.stdout));
  console.log('Banc…');
  const adresse = banc();
  fs.mkdirSync(SORTIE, { recursive: true });
  const serveur = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', 'public', 'public/router.php'], { cwd: RACINE, env: ENV, stdio: ['ignore', 'ignore', 'pipe'] });
  let journal = '';
  serveur.stderr.on('data', d => { journal += d; });
  let navigateur = null;
  const fautes = [];
  const verifier = quoi => { if (fautes.length) throw new Error(`${quoi} : ${fautes.join(' | ')}`); };
  try {
    // Le navigateur en français de Belgique : les champs date en jj/mm/aaaa (le format suit LANG, pas seulement `locale`).
    navigateur = await chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'],
      env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE' }) });
    await attendreServeur(10000);
    const ctx = await navigateur.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1, locale: 'fr-BE' });
    const page = await ctx.newPage();
    await surveiller(page, [], fautes);

    // 1. L'adresse signée : l'identité posée, `de` retiré de l'adresse, le rail ; #dossiers (l'écran par défaut).
    const r = await page.goto(adresse, { waitUntil: 'networkidle' });
    if (!r || r.status() >= 400) throw new Error(`/suivi-franchise/ : HTTP ${r ? r.status() : 'sans réponse'}`);
    // Sans la page, le routeur de développement rend le shell du cockpit (200) : la page se reconnaît à son rail.
    if (!(await page.locator('aside#rail').count())) throw new Error('/suivi-franchise/ : la page du Suivi franchisé n’est pas servie (une autre page répond)');
    await charge(page, 'rail');
    if (/[?&]de=/.test(page.url())) fautes.push('le jeton ?de= est resté dans l’adresse : ' + page.url());
    if (!(await page.locator('#rail .sidebar__item.is-active').count())) fautes.push('le rail n’a pas d’entrée active');
    if (!(await page.getByText('Pierre B. · Recrutement & développement').count())) fautes.push('le rail ne dit pas qui agit');
    verifier('rail');
    await page.screenshot({ path: path.join(SORTIE, 'rail-dossiers.png') });
    console.log('  ok  rail (#dossiers)');

    // 2. Chaque écran de ECRANS.
    for (const h of ECRANS) {
      await page.goto(`${BASE}/suivi-franchise/${resoudre(h)}`, { waitUntil: 'networkidle' });
      await charge(page, h);
      // L'aperçu de « Valider l'étape » s'ouvre de lui-même (&valider=1) : la fenêtre et son contenu.
      if (/[?&]valider=1/.test(h)) {
        await page.waitForSelector('.modal .sf-ap', { timeout: 5000 }).catch(() => fautes.push(`${h} : l’aperçu de « Valider l’étape » ne s’ouvre pas`));
        await page.waitForTimeout(300);
      }
      if (await page.getByText('Écran à venir.').count()) fautes.push(`${h} : « Écran à venir. »`);
      verifier(h);
      await page.screenshot({ path: path.join(SORTIE, nomFichier(h) + '.png'), fullPage: true });
      console.log('  ok  ' + h);
    }
    await ctx.close();

    // 3. Sans identité : ni ?de= ni cookie (le serveur de développement est en accès « ouvert », sans mot de passe).
    const ctx2 = await navigateur.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1, locale: 'fr-BE' });
    const p2 = await ctx2.newPage();
    await surveiller(p2, [{ status: 401, chemin: '/formation/suivi-franchise/qui' }], fautes);
    await p2.goto(`${BASE}/suivi-franchise/#dossiers`, { waitUntil: 'networkidle' });
    await charge(p2, 'sans identité');
    if (!(await p2.getByText('Ouvrez le Suivi franchisé depuis le CRM.').count())) fautes.push('sans identité : l’écran d’identité n’est pas affiché');
    if (await p2.locator('#rail .sidebar__item').count()) fautes.push('sans identité : le rail des écrans est affiché');
    // Le banc a posé une adresse du CRM : GET /config (servie sans identité) la donne, l'écran porte le lien.
    await p2.waitForSelector('.sf-etat a[href="https://crm.banc.invalid/"]', { timeout: 3000 })
      .catch(() => fautes.push('sans identité : pas de lien « CRM — recrutement ↗ » vers l’adresse du CRM du banc'));
    verifier('sans identité');
    await p2.screenshot({ path: path.join(SORTIE, 'etat-sans-identite.png') });
    console.log('  ok  sans identité');
    await ctx2.close();

    // 4. Module éteint (sf.actif = '0') : seul GET /config est appelé après qui.
    banc('--actif=0');
    const ctx3 = await navigateur.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1, locale: 'fr-BE' });
    const p3 = await ctx3.newPage();
    const appels = [];
    p3.on('request', r => { if (r.url().includes('/formation/suivi-franchise/')) appels.push(new URL(r.url()).pathname.replace(/^.*\/formation\/suivi-franchise/, '')); });
    await surveiller(p3, [], fautes);
    await p3.goto(adresse, { waitUntil: 'networkidle' });
    await charge(p3, 'éteint');
    if (!(await p3.getByText('Le Suivi franchisé n’est pas encore en service.').count())) fautes.push('éteint : l’écran « pas encore en service » n’est pas affiché');
    const autres = appels.filter(c => c !== '/qui' && c !== '/config');
    if (autres.length) fautes.push('éteint : la page appelle d’autres routes que /qui et /config : ' + autres.join(', '));
    verifier('éteint');
    await p3.screenshot({ path: path.join(SORTIE, 'etat-pas-en-service.png') });
    console.log('  ok  pas encore en service');
    await ctx3.close();
  } finally {
    try { banc('--actif=1'); } catch (e) { /* le banc a pu ne pas être semé */ }
    try { if (navigateur) await navigateur.close(); } catch (e) { /* déjà fermé */ }
    serveur.kill();   // quoi qu'il arrive
  }
  if (/PHP (Fatal|Parse) error/.test(journal)) throw new Error('le serveur PHP a écrit une erreur :\n' + journal.split('\n').filter(l => /PHP/.test(l)).slice(0, 5).join('\n'));
  console.log('Captures : ' + path.relative(RACINE, SORTIE));
}

if (require.main === module) {
  main().catch(e => { console.error('ÉCHEC : ' + e.message); process.exit(1); });
}
