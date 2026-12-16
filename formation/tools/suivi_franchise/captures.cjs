/* Captures des pages « Suivi franchisé » (/suivi-franchise/) et « Formation des candidats » (/formation-candidats/,
 * 12/12/2026) — le contrôle de chaque écran.
 *
 *   node formation/tools/suivi_franchise/captures.cjs
 *
 * Assemble le site (php shared/bin/assembler_public.php public), lance le serveur de développement
 * (php -S 127.0.0.1:8080 -t public public/router.php), sème la base du banc (banc.php, à côté), puis ouvre l'adresse
 * signée (Suivi franchisé) et chaque écran de ECRANS, page par page, à 1440 × 1000 — la seconde page SANS ?de= (le
 * cookie sf_qui posé par la première, chemin /). Échoue (code ≠ 0) à la première erreur JavaScript de la page, à une
 * requête d'API ≥ 400 non attendue, à un fichier de la page (feuille, noyau, écran, police…) en erreur ou servi en HTML
 * (un .css, .js ou .png absent auquel une page répond), à un écran resté sur « Chargement… » plus de 5 s, à un écran
 * de ECRANS dont le fichier n'est pas chargé sur sa page ou remplacé par l'écran par défaut de sa page (vue absente
 * de la page), à un lien d'un écran (rail compris, replis dépliés) vers un écran d'une des deux pages qui n'y mène pas
 * (chaque cible est ouverte à son tour), à une vue de l'autre page qui n'y mène pas, et à une sortie de la page avec des changements non
 * enregistrés sans question du navigateur (beforeunload). Cas à part : sans identité (ni ?de= ni cookie) ⇒ l'écran
 * « Ouvrez <la page> depuis le CRM », avec le lien « CRM — recrutement ↗ » (l'adresse que le banc pose), sur les deux
 * pages ; sf.actif = '0' ⇒ l'écran « pas encore en service ». Le serveur PHP est arrêté quoi qu'il arrive. Les PNG vont
 * dans formation/docs/maquettes/suivi-franchise/captures/.
 *
 * La base : COCKPIT_DB_HOST / NAME / USER / PASSWORD (sinon la base locale du banc : localhost, sf_banc, sf / sf).
 */
'use strict';

// Les écrans contrôlés, page par page (hash), complétés par chaque tâche d'écran. Le rail de chaque page est capturé à
// part. « {Nom} » = l'id du dossier du banc qui porte ce nom (ligne « Dossiers : » de banc.php) ; le fichier garde le nom.
// Camille : l'étape se valide (l'aperçu, &valider=1) ; Hugo : bloquée (délai, règle d'examen) ; Léa : arrêtée, à l'étape
// Formation ; Nora : tout juste passée (la carte du premier e-mail du suivi, son aperçu par &premier=1). « {cd:Nom} » = l'id
// du countdown du dossier de ce nom (ligne « Countdowns : » de banc.php).
const ECRANS = [
  { page: '/suivi-franchise/', hashes: ['#dossiers?filtre=tous', '#agenda', '#dossier?id={Camille Banc}', '#dossier?id={Camille Banc}&valider=1',
    '#dossier?id={Hugo Essai}', '#dossier?id={Léa Exemple}', '#dossier?id={Nora Nouvelle}', '#dossier?id={Nora Nouvelle}&premier=1', '#taches', '#taches?id={cd:Camille Banc}', '#taches?modele=1',
    '#application?id={Camille Banc}', '#equipes', '#reglages?onglet=etapes', '#reglages?onglet=etapes&etape=1',
    '#reglages?onglet=regles'] },
  { page: '/formation-candidats/', hashes: ['#formation', '#formateurs', '#examens', '#examens?voir={Camille Banc}', '#renouvellements'] },
];
const PAGES = ECRANS.map(e => e.page);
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
    // Une feuille, un script ou une image servi en HTML : le fichier manque et une page (index.html) a répondu à sa place.
    if (u.startsWith(BASE) && /\.(css|js|png)$/i.test(new URL(u).pathname) && /text\/html/i.test(r.headers()['content-type'] || '')) {
      fautes.push(`fichier servi en HTML (absent) : ${new URL(u).pathname}`); return;
    }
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

/** La vue d'un hash (« #dossier?id=3 » → « dossier » ; '' sans vue). */
const vueDe = h => String(h || '').replace(/^#\/?/, '').split('?')[0];

/** La page est-elle celle du Suivi franchisé / de la Formation des candidats ? (Sans elle, le routeur de développement rend
 *  le shell du cockpit, en 200 : la page se reconnaît à son rail et à sa configuration.) */
async function pageServie(page, chemin) {
  const cle = await page.evaluate(() => (document.getElementById('rail') && window.SF_PAGE ? window.SF_PAGE.cle : null));
  if (cle !== chemin.replace(/\//g, '')) throw new Error(`${chemin} : la page n’est pas servie (une autre page répond${cle ? ' : ' + cle : ''})`);
}

/** Ce que montre le rail d'une page : l'entrée active, qui agit, les liens vers les pages. */
function railDe(page) {
  return page.evaluate(() => ({
    actif: document.querySelectorAll('#rail .sidebar__item.is-active').length,
    texte: document.getElementById('rail').textContent,
    liens: [...document.querySelectorAll('#rail a[href]')].map(a => new URL(a.href).pathname),
  }));
}
/** Le rail : une entrée active, qui agit, et le lien vers l'AUTRE page. */
function verifierRail(rail, chemin, fautes) {
  if (!rail.actif) fautes.push(`${chemin} : le rail n’a pas d’entrée active`);
  if (!rail.texte.includes('Pierre B. · Recrutement & développement')) fautes.push(`${chemin} : le rail ne dit pas qui agit`);
  for (const autre of PAGES.filter(p => p !== chemin)) {
    if (!rail.liens.includes(autre)) fautes.push(`${chemin} : le rail n’a pas de lien vers ${autre}`);
  }
}

/** L'écran affiché est bien `vue` (sans vue : celui que la page choisit), et son fichier est chargé (jamais l'écran
 *  « absent de cette page » du noyau). */
async function ecranAffiche(page, quoi, vue, fautes) {
  if (await page.locator('#page [data-manque]').count()) fautes.push(`${quoi} : l’écran n’est pas chargé sur cette page`);
  const affichee = await page.evaluate(() => document.body.dataset.vue || '');
  if (!affichee) fautes.push(`${quoi} : aucun écran affiché`);
  else if (vue && affichee !== vue) fautes.push(`${quoi} : l’écran « ${affichee} » s’affiche au lieu de « ${vue} » (écran absent de cette page)`);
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
    await pageServie(page, '/suivi-franchise/');
    await charge(page, 'rail');
    if (/[?&]de=/.test(page.url())) fautes.push('le jeton ?de= est resté dans l’adresse : ' + page.url());
    verifierRail(await railDe(page), '/suivi-franchise/', fautes);
    verifier('rail');
    await page.screenshot({ path: path.join(SORTIE, 'rail-dossiers.png') });
    console.log('  ok  rail (/suivi-franchise/#dossiers)');

    // 2. Chaque écran de ECRANS, page par page ; la seconde page sans ?de= (le cookie sf_qui de la première). Les liens
    // vers un écran des deux pages sont relevés (une cible par page et par vue), puis ouverts à l'étape 3.
    const cibles = new Map();
    for (const { page: chemin, hashes } of ECRANS) {
      if (chemin !== '/suivi-franchise/') {
        const rr = await page.goto(`${BASE}${chemin}`, { waitUntil: 'networkidle' });
        if (!rr || rr.status() >= 400) throw new Error(`${chemin} : HTTP ${rr ? rr.status() : 'sans réponse'}`);
        await pageServie(page, chemin);
        await charge(page, `${chemin} (rail)`);
        verifierRail(await railDe(page), chemin, fautes);
        verifier(`${chemin} (rail)`);
        await page.screenshot({ path: path.join(SORTIE, 'rail-' + nomFichier(chemin) + '.png') });
        console.log(`  ok  rail (${chemin}, sans ?de=)`);
      }
      for (const h of hashes) {
        await page.goto(`${BASE}${chemin}${resoudre(h)}`, { waitUntil: 'networkidle' });
        await pageServie(page, chemin);
        await charge(page, chemin + h);
        // L'aperçu de « Valider l'étape » s'ouvre de lui-même (&valider=1) : la fenêtre et son contenu.
        if (/[?&]valider=1/.test(h)) {
          await page.waitForSelector('.modal .sf-ap', { timeout: 5000 }).catch(() => fautes.push(`${h} : l’aperçu de « Valider l’étape » ne s’ouvre pas`));
          await page.waitForTimeout(300);
        }
        // Le premier e-mail du suivi (Nora, à l'étape 0, rien au fil) : la carte, puis son aperçu (&premier=1).
        if (h === '#dossier?id={Nora Nouvelle}' && !(await page.locator('#sf-d-premier:not([hidden]) [data-a="premier"]').count())) {
          fautes.push(`${h} : la carte « Premier e-mail du suivi » ne s’affiche pas`);
        }
        if (h === '#dossier?id={Nora Nouvelle}' && await page.locator('#sf-d-etape [data-a="valider"].btn--primary').count()) {
          fautes.push(`${h} : « Valider l’étape » reste bordeaux à côté de la carte du premier e-mail`);
        }
        if (h === '#dossier?id={Camille Banc}' && !(await page.locator('#sf-d-etape [data-a="valider"].btn--primary').count())) {
          fautes.push(`${h} : « Valider l’étape » n’est pas bordeaux sans la carte du premier e-mail`);
        }
        if (/[?&]premier=1/.test(h)) {
          await page.waitForSelector('.modal .sf-ap', { timeout: 5000 }).catch(() => fautes.push(`${h} : l’aperçu du premier e-mail ne s’ouvre pas`));
          await page.waitForTimeout(300);
        }
        await ecranAffiche(page, chemin + h, vueDe(h), fautes);
        verifier(chemin + h);
        await page.screenshot({ path: path.join(SORTIE, nomFichier(h) + '.png'), fullPage: true });
        // Les liens, ce qui est replié déplié d'abord (le détail d'un candidat, les passages d'un examen…), après la capture.
        await page.$$eval('#page [aria-expanded="false"]', bs => bs.forEach(b => b.click()));
        await page.waitForTimeout(600);
        for (const u of await page.$$eval('a[href]', as => as.map(x => x.href))) {
          const x = new URL(u);
          if (x.origin !== BASE || !PAGES.includes(x.pathname)) continue;
          const k = x.pathname + '#' + vueDe(x.hash);
          const autre = x.pathname !== chemin;
          if (!cibles.has(k) || (autre && !cibles.get(k).autre)) cibles.set(k, { url: u, depuis: chemin + h, autre });
        }
        verifier(chemin + h + ' (déplié)');
        console.log(`  ok  ${chemin}${h}`);
      }
    }

    // 3. Chaque lien relevé mène à l'écran qu'il nomme (sans vue : l'écran par défaut de la page), jamais à l'écran par
    // défaut à la place d'un autre, jamais à un écran dont le fichier n'est pas chargé.
    for (const [k, c] of cibles) {
      await page.goto(c.url, { waitUntil: 'networkidle' });
      const x = new URL(c.url);
      await pageServie(page, x.pathname);
      await charge(page, `lien ${k} (depuis ${c.depuis})`);
      await ecranAffiche(page, `lien ${k} (depuis ${c.depuis})`, vueDe(x.hash), fautes);
      verifier(`lien ${k}`);
    }
    console.log(`  ok  ${cibles.size} liens vers un écran des deux pages`);

    // 3 ter. Une vue de l'AUTRE page ouverte ici (un ancien favori) mène à l'autre page, l'écran et ses paramètres gardés.
    for (const [de, h, vers] of [['/suivi-franchise/', '#formation', '/formation-candidats/'], ['/formation-candidats/', '#dossier?id={Camille Banc}', '/suivi-franchise/']]) {
      const quoi = `${de}${h} (vue de ${vers})`;
      await page.goto(`${BASE}${de}${resoudre(h)}`, { waitUntil: 'networkidle' });
      await page.waitForURL(u => new URL(u).pathname === vers, { timeout: 5000 }).catch(() => fautes.push(`${quoi} : ne mène pas à ${vers} (${page.url()})`));
      verifier(quoi);
      await pageServie(page, vers);
      await charge(page, quoi);
      if (new URL(page.url()).hash !== resoudre(h)) fautes.push(`${quoi} : l’écran n’est pas gardé (${page.url()})`);
      await ecranAffiche(page, quoi, vueDe(h), fautes);
      verifier(quoi);
    }
    console.log('  ok  vue de l’autre page ⇒ l’autre page');

    // 3 quater. Des changements non enregistrés (Régler l'application) : quitter la PAGE par un lien du rail demande
    // confirmation au navigateur (beforeunload) ; refusée, on reste.
    await page.goto(`${BASE}/suivi-franchise/${resoudre('#application?id={Camille Banc}')}`, { waitUntil: 'networkidle' });
    await charge(page, 'quitter la page (application)');
    await page.fill('#aa-nom', 'Nom changé par les captures');
    let question = null;
    page.once('dialog', d => { question = d.type(); d.dismiss().catch(() => {}); });
    await page.click('#rail a[href$="/formation-candidats/"]');
    await page.waitForTimeout(1000);
    if (question !== 'beforeunload') fautes.push('quitter la page avec des changements : pas de question du navigateur (beforeunload)');
    if (new URL(page.url()).pathname !== '/suivi-franchise/') fautes.push('quitter la page avec des changements : la page a été quittée sans confirmation');
    verifier('quitter la page avec des changements');
    page.on('dialog', d => { if (d.type() === 'beforeunload') d.accept().catch(() => {}); });
    console.log('  ok  quitter la page avec des changements ⇒ beforeunload');
    await ctx.close();

    // 3 bis. Sans identité : ni ?de= ni cookie (le serveur de développement est en accès « ouvert », sans mot de passe).
    for (const chemin of PAGES) {
      const ctx2 = await navigateur.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1, locale: 'fr-BE' });
      const p2 = await ctx2.newPage();
      await surveiller(p2, [{ status: 401, chemin: '/formation/suivi-franchise/qui' }], fautes);
      await p2.goto(`${BASE}${chemin}`, { waitUntil: 'networkidle' });
      await charge(p2, `${chemin} sans identité`);
      // Le texte nomme la page affichée.
      const texte = chemin === '/formation-candidats/' ? 'Ouvrez la Formation des candidats depuis le CRM.' : 'Ouvrez le Suivi franchisé depuis le CRM.';
      if (!(await p2.getByText(texte).count())) fautes.push(`${chemin} sans identité : l’écran « ${texte} » n’est pas affiché`);
      if (await p2.locator('#rail .sidebar__item').count()) fautes.push(`${chemin} sans identité : le rail des écrans est affiché`);
      // Le banc a posé une adresse du CRM : GET /config (servie sans identité) la donne, l'écran porte le lien.
      await p2.waitForSelector('.sf-etat a[href="https://crm.banc.invalid/"]', { timeout: 3000 })
        .catch(() => fautes.push(`${chemin} sans identité : pas de lien « CRM — recrutement ↗ » vers l’adresse du CRM du banc`));
      verifier(`${chemin} sans identité`);
      if (chemin === '/suivi-franchise/') await p2.screenshot({ path: path.join(SORTIE, 'etat-sans-identite.png') });
      console.log(`  ok  ${chemin} sans identité`);
      await ctx2.close();
    }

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
    // La Formation des candidats (le cookie de la première page) : l'écran dit SON nom, pas « Le Suivi franchisé ».
    await p3.goto(`${BASE}/formation-candidats/`, { waitUntil: 'networkidle' });
    await charge(p3, 'éteint (/formation-candidats/)');
    if (!(await p3.getByText('La Formation des candidats n’est pas encore en service.').count())) fautes.push('éteint : /formation-candidats/ ne dit pas « La Formation des candidats n’est pas encore en service. »');
    verifier('éteint (/formation-candidats/)');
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
