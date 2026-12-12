/* Recette des deux applications du Suivi franchisé servies par le cockpit (plan 3, 12/12/2026) — l'application du
 * franchisé (/suivi-franchise/app/) et celle des formateurs (/suivi-franchise/formation/), contre la base du banc.
 *
 *   node formation/tools/suivi_franchise/captures_apps.cjs [<base>]        (défaut http://127.0.0.1:8090)
 *
 * La base du banc doit être semée (php formation/tools/suivi_franchise/banc.php) : la recette ne la sème PAS (un banc
 * éteint par --actif=0 doit le rester), elle lit le PIN de Hugo Essai et les liens #f= / #c= par `banc.php --infos`, après
 * avoir retiré les essais de PIN de cette machine (`--essais` : la limite de 5 erreurs en 15 minutes). Si rien ne répond
 * à <base> (127.0.0.1 ou localhost), le site est assemblé (php shared/bin/assembler_public.php public) et le serveur de
 * développement lancé sur son port (php -S … -t public public/router.php), arrêté à la fin quoi qu'il arrive.
 *
 * Contrôles (Playwright, Chromium, appareil « iPhone 13 », locale fr-BE) :
 *  - fichiers : les deux manifest.webmanifest (200, JSON, scope « ./ »), les deux sw.js (200, JavaScript), une adresse
 *    apps-assets/… absente (404, jamais une page HTML) ; API éteinte (sf.actif ≠ '1') ⇒ « applications éteintes (404) »,
 *    aucune capture écrite ;
 *  - franchisé : #pin=<PIN> ⇒ connecté sans taper, #pin= retiré de l'adresse, la frise ; Frise · Agenda · Documents ;
 *    une annexe s'ouvre (200, application/pdf) ; Compétences (blocs par phase) ; Examen théorique ; Paramètres puis
 *    « ‹ Retour » ; service worker enregistré ; rechargement ⇒ toujours connecté ; « Se déconnecter » ⇒ écran du PIN ;
 *    un PIN faux ⇒ le message d'erreur, l'écran du PIN reste ;
 *  - formateur : #f=<jeton> ⇒ ses candidats et ses blocs ; le premier bloc de Hugo à valider : tout Réussi (les 5 pôles
 *    notés s'il y en a), une photo JPEG, deux signatures tracées à la souris, « Valider le bloc » ⇒ « ✓ » ; la photo se
 *    relit (200, image/jpeg) ;
 *  - candidat : #c=<jeton> ⇒ sa vue ; « Mon rapport de formation (PDF) » = 200, application/pdf ;
 *  - partout : aucune erreur JavaScript ni console, aucune réponse 5xx, aucun fichier en erreur (hors le 401 attendu du
 *    PIN faux).
 * Les textes attendus de l'application du franchisé sont lus dans ses sources (src/app/textes.ts), dans la langue que
 * l'application a prise (celle du dossier). Sort à 0 quand tout passe ; sinon ≠ 0 et la liste des fautes. Les PNG
 * (apps-*.png, l'écran du téléphone — la barre d'onglets fixe resterait au milieu d'une capture de toute la page ; la vue
 * du candidat entière) vont dans formation/docs/maquettes/suivi-franchise/captures/, seulement quand tout est passé.
 *
 * La base : COCKPIT_DB_HOST / NAME / USER / PASSWORD (sinon la base locale du banc : localhost, sf_banc, sf / sf).
 * La recette ÉCRIT dans le banc (une session, un bloc de Hugo validé, une photo) : `banc.php --vider` ou un nouveau
 * semis les retire.
 */
'use strict';

const path = require('path');
const fs = require('fs');
const os = require('os');
const { spawn, spawnSync } = require('child_process');

const RACINE = path.resolve(__dirname, '../../..');
const SORTIE = path.join(RACINE, 'formation/docs/maquettes/suivi-franchise/captures');
const TEXTES = path.join(RACINE, 'formation/apps/suivi-franchise/src/app/textes.ts');
const BASE = (process.argv[2] || 'http://127.0.0.1:8090').replace(/\/+$/, '');
const ENV = Object.assign({}, process.env);
if (!ENV.COCKPIT_DB_NAME) Object.assign(ENV, { COCKPIT_DB_HOST: 'localhost', COCKPIT_DB_NAME: 'sf_banc', COCKPIT_DB_USER: 'sf', COCKPIT_DB_PASSWORD: 'sf' });
const SF = `${BASE}/suivi-franchise`;
const PIN_FAUX = '000000';   // jamais tiré (cdn_pin_libre : 100000 à 999999)

/** Les textes fixes de l'app d'ouverture : { clé: { fr, nl, en } } (src/app/textes.ts). */
function lireTextes() {
  const T = {};
  const s = fs.readFileSync(TEXTES, 'utf8');
  const q = "'((?:[^'\\\\]|\\\\.)*)'";
  const re = new RegExp(`^\\s*(\\w+): \\{ fr: ${q}, nl: ${q}, en: ${q} \\}`, 'gm');
  const net = v => v.replace(/\\(.)/g, '$1');
  for (let m; (m = re.exec(s));) T[m[1]] = { fr: net(m[2]), nl: net(m[3]), en: net(m[4]) };
  for (const k of ['frise', 'agenda', 'documents', 'retroAgenda', 'competences', 'formations', 'examenTheorique', 'parametres', 'retour', 'deconnexion', 'pinFaux']) {
    if (!T[k]) throw new Error(`textes.ts : la clé « ${k} » est introuvable`);
  }
  return T;
}

/** banc.php avec l'environnement du banc ; rend ses lignes. */
function banc(...args) {
  const r = spawnSync('php', ['formation/tools/suivi_franchise/banc.php', ...args, `--adresse=${BASE}`], { cwd: RACINE, env: ENV, encoding: 'utf8' });
  if (r.status !== 0) throw new Error('banc.php ' + args.join(' ') + ' : ' + (r.stderr || r.stdout).trim());
  return r.stdout.trim().split('\n');
}
function ligne(lignes, cle) {
  const l = lignes.find(x => x.startsWith(cle + ' : '));
  const v = l ? l.slice(cle.length + 3).trim() : '';
  if (!v || /[#=]$/.test(v)) throw new Error(`banc.php --infos : pas de ligne « ${cle} » utilisable (relancez banc.php)`);
  return v;
}

async function repond(url) { try { await fetch(url, { redirect: 'manual' }); return true; } catch (e) { return false; } }
async function attendreServeur(ms) {
  const fin = Date.now() + ms;
  while (Date.now() < fin) { if (await repond(`${SF}/app/`)) return; await new Promise(r => setTimeout(r, 200)); }
  throw new Error(`le serveur de développement ne répond pas à ${BASE}`);
}

/** Les fichiers des applications et l'état des API (sans navigateur). */
async function fichiers(fautes) {
  // L'API d'abord : éteinte, plus rien ne vaut la peine d'être contrôlé (et aucune capture n'est écrite).
  const app = await fetch(`${SF}/api/app/projet`);
  const form = await fetch(`${SF}/api/formation-app/vue?t=0`);
  if (app.status === 404 || form.status === 404) {
    throw new Error(`applications éteintes (404) : /suivi-franchise/api/app/projet → ${app.status}, /suivi-franchise/api/formation-app/vue → ${form.status} (sf.actif ≠ '1' ? banc.php --actif=1)`);
  }
  if (app.status !== 401) fautes.push(`/api/app/projet sans session : ${app.status} au lieu de 401`);
  if (form.status !== 403) fautes.push(`/api/formation-app/vue sans jeton valable : ${form.status} au lieu de 403`);
  for (const a of ['app', 'formation']) {
    const m = await fetch(`${SF}/${a}/manifest.webmanifest`);
    const type = m.headers.get('content-type') || '';
    if (m.status !== 200) { fautes.push(`${a}/manifest.webmanifest : HTTP ${m.status}`); continue; }
    if (!/json/i.test(type)) fautes.push(`${a}/manifest.webmanifest : type « ${type} »`);
    let j = null;
    try { j = JSON.parse(await m.text()); } catch (e) { fautes.push(`${a}/manifest.webmanifest : JSON illisible`); continue; }
    if (j.scope !== './') fautes.push(`${a}/manifest.webmanifest : scope « ${j.scope} » au lieu de « ./ »`);
    const sw = await fetch(`${SF}/${a}/sw.js`);
    if (sw.status !== 200 || !/javascript/i.test(sw.headers.get('content-type') || '')) fautes.push(`${a}/sw.js : HTTP ${sw.status}, « ${sw.headers.get('content-type')} »`);
  }
  const absent = await fetch(`${SF}/apps-assets/absent-de-la-recette.js`);
  if (absent.status !== 404) fautes.push(`apps-assets/ absent : HTTP ${absent.status} au lieu de 404`);
  if (/text\/html/i.test(absent.headers.get('content-type') || '')) fautes.push('apps-assets/ absent : une page HTML répond');
}

/**
 * Surveille une page : erreurs JavaScript, erreurs console, réponses 5xx, fichiers du site en erreur. `attendus` :
 * [{status, chemin}] — les réponses en erreur voulues par la recette (et la ligne console que Chromium écrit pour elles).
 */
function surveiller(page, quoi, attendus, fautes) {
  const attendue = r => attendus.some(a => a.status === r.status && new URL(r.url).pathname.endsWith(a.chemin));
  const vues = new Map();   // url → status (pour reconnaître la ligne console « Failed to load resource »)
  page.on('pageerror', e => fautes.push(`${quoi} : erreur JavaScript : ${e.message}`));
  page.on('response', r => {
    const x = { url: r.url(), status: r.status() };
    vues.set(x.url, x.status);
    if (!x.url.startsWith(BASE)) return;
    if (x.status >= 500) fautes.push(`${quoi} : réponse ${x.status} : ${new URL(x.url).pathname}`);
    else if (x.status >= 400 && !attendue(x)) fautes.push(`${quoi} : réponse ${x.status} non attendue : ${new URL(x.url).pathname}`);
    else if (/\.(css|js|png|otf|webmanifest)$/i.test(new URL(x.url).pathname) && /text\/html/i.test(r.headers()['content-type'] || '')) {
      fautes.push(`${quoi} : fichier servi en HTML (absent) : ${new URL(x.url).pathname}`);
    }
  });
  page.on('console', m => {
    if (m.type() !== 'error') return;
    const u = (m.location() || {}).url || '';
    if (/Failed to load resource/.test(m.text()) && vues.has(u) && attendue({ url: u, status: vues.get(u) })) return;
    fautes.push(`${quoi} : erreur console : ${m.text()}${u ? ' (' + u + ')' : ''}`);
  });
}

/** Une étape de la recette : une exception devient une faute, la recette continue à l'étape suivante. */
async function etape(nom, fautes, fn) {
  const avant = fautes.length;
  try { await fn(); } catch (e) { fautes.push(`${nom} : ${e.message.split('\n')[0]}`); }
  console.log(`  ${fautes.length === avant ? 'ok ' : 'KO '} ${nom}`);
}
const visible = (page, sel, quoi, ms = 8000) => page.waitForSelector(sel, { state: 'visible', timeout: ms }).catch(() => { throw new Error(`${quoi} : « ${sel} » n'apparaît pas`); });
async function texteEst(loc, attendu, quoi) {
  const t = (await loc.innerText()).trim();
  if (!t.includes(attendu)) throw new Error(`${quoi} : « ${t} » au lieu de « ${attendu} »`);
}
/** Un fichier lu avec la session du contexte : 200, son type, sa signature. */
async function fichierOk(ctx, url, type, signature, quoi) {
  const r = await ctx.request.get(url, { timeout: 90000 });
  const ct = r.headers()['content-type'] || '';
  const corps = await r.body();
  if (r.status() !== 200) throw new Error(`${quoi} : HTTP ${r.status()} (${String(corps).slice(0, 160)})`);
  if (!ct.startsWith(type)) throw new Error(`${quoi} : type « ${ct} » au lieu de « ${type} »`);
  if (!corps.subarray(0, signature.length).equals(signature)) throw new Error(`${quoi} : le contenu n'est pas un ${type}`);
  return corps.length;
}
const PDF = Buffer.from('%PDF-');
const JPEG = Buffer.from([0xff, 0xd8, 0xff]);

async function franchise(navigateur, appareil, lien, T, cap, fautes) {
  const ctx = await navigateur.newContext(appareil);
  const page = await ctx.newPage();
  surveiller(page, 'franchisé', [{ status: 401, chemin: '/api/app/connexion' }], fautes);
  let vue = null;
  page.on('response', async r => { if (r.url().endsWith('/api/app/projet') && r.ok()) { try { vue = await r.json(); } catch (e) { /* relu plus tard */ } } });
  let L = 'fr';
  const t = k => T[k][L];

  await etape('franchisé : #pin= ⇒ connecté sans taper, PIN retiré de l’adresse, frise', fautes, async () => {
    const r = await page.goto(lien, { waitUntil: 'networkidle' });
    if (!r || r.status() !== 200) throw new Error(`HTTP ${r ? r.status() : 'sans réponse'}`);
    await visible(page, '.ouv .cd', 'compte à rebours');
    await visible(page, 'ol.fr .fi', 'frise');
    if (/pin=/.test(page.url())) throw new Error('le PIN est resté dans l’adresse : ' + page.url());
    if (!vue) throw new Error('/api/app/projet n’a pas répondu');
    L = ['fr', 'nl', 'en'].includes(vue.lang) ? vue.lang : 'fr';
    if (!(await ctx.cookies()).some(c => c.name === 'cdn_app')) throw new Error('pas de cookie cdn_app après la connexion');
    await texteEst(page.locator('.tabs .tab').nth(0), t('retroAgenda'), 'onglet Rétro-agenda');
    await texteEst(page.locator('.tabs .tab').nth(1), t('competences'), 'onglet Compétences');
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: cap('apps-frise.png') });
  });
  console.log(`      (langue de l’application : ${L})`);

  await etape('franchisé : Frise · Agenda · Documents', fautes, async () => {
    const seg = page.locator('.app-seg .seg button');
    await texteEst(seg.nth(0), t('frise'), 'Frise'); await texteEst(seg.nth(1), t('agenda'), 'Agenda'); await texteEst(seg.nth(2), t('documents'), 'Documents');
    await seg.nth(1).click();
    await visible(page, '.ag-grid .ag-day', 'Agenda');
    await seg.nth(2).click();
    await visible(page, '.doc-g .piece', 'Documents (l’annexe du banc)');
    await seg.nth(0).click();
    await visible(page, 'ol.fr .fi', 'retour à la Frise');
  });

  await etape('franchisé : une annexe s’ouvre (200, application/pdf)', fautes, async () => {
    await page.locator('.app-seg .seg button').nth(2).click();
    const href = await page.locator('.doc-g a.piece').first().getAttribute('href');
    if (!href || !/\/app\/pieces\/\d+\?/.test(href)) throw new Error(`lien d’annexe inattendu : ${href}`);
    await fichierOk(ctx, new URL(href, page.url()).href, 'application/pdf', PDF, 'annexe');
    await page.locator('.app-seg .seg button').nth(0).click();
  });

  await etape('franchisé : Compétences (blocs par phase)', fautes, async () => {
    await page.locator('.tabs .tab').nth(1).click();
    const seg = page.locator('.app-seg .seg button');
    await texteEst(seg.nth(0), t('formations'), 'sous-onglet Formations');
    await texteEst(seg.nth(1), t('examenTheorique'), 'sous-onglet Examen théorique');
    await visible(page, '.fo-dans .fo-phase', 'les phases');
    await visible(page, '.fo-dans .fo-liste li', 'les blocs');
    await visible(page, '.fo-dans .fo-rapport a', 'le rapport');
    await page.screenshot({ path: cap('apps-competences.png') });
  });

  await etape('franchisé : Examen théorique', fautes, async () => {
    await page.locator('.app-seg .seg button').nth(1).click();
    await visible(page, '.exa .exa-final', 'l’examen final');
    await visible(page, '.exa .exa-th', 'l’entraînement par thème');
    await page.screenshot({ path: cap('apps-examen.png') });
    await page.locator('.app-seg .seg button').nth(0).click();   // le choix du sous-onglet est gardé : remis sur Formations
  });

  await etape('franchisé : Paramètres puis « ‹ Retour »', fautes, async () => {
    await page.locator('.app-top .avatar').click();
    await texteEst(page.locator('h1.pg-h'), t('parametres'), 'Paramètres');
    await visible(page, '.carte .langs', 'les réglages');
    if (await page.locator('.tabs').count()) throw new Error('la barre d’onglets reste affichée dans les Paramètres');
    await page.screenshot({ path: cap('apps-parametres.png') });
    await texteEst(page.locator('.app-retour'), t('retour'), 'Retour');
    await page.locator('.app-retour').click();
    await visible(page, 'ol.fr .fi', 'la frise après « Retour »');
  });

  await etape('franchisé : service worker enregistré', fautes, async () => {
    const ok = await page.waitForFunction(async () => !!(await navigator.serviceWorker.getRegistration()), null, { timeout: 8000 }).then(() => true, () => false);
    if (!ok) throw new Error('navigator.serviceWorker.getRegistration() reste nul');
  });

  await etape('franchisé : rechargement ⇒ toujours connecté', fautes, async () => {
    await page.reload({ waitUntil: 'networkidle' });
    await visible(page, 'ol.fr .fi', 'la frise après rechargement');
    if (await page.locator('form.pin').count()) throw new Error('l’écran du PIN après rechargement');
  });

  await etape('franchisé : « Se déconnecter » ⇒ écran du PIN', fautes, async () => {
    await page.locator('.app-top .avatar').click();
    const b = page.locator('.carte .btn-gris').last();
    await texteEst(b, t('deconnexion'), 'Se déconnecter');
    await b.click();
    await visible(page, 'form.pin .pin-cases input', 'l’écran du PIN');
  });

  await etape('franchisé : un PIN faux ⇒ message d’erreur', fautes, async () => {
    const rep = page.waitForResponse(r => r.url().endsWith('/api/app/connexion'), { timeout: 8000 });
    await page.locator('form.pin .pin-cases input').fill(PIN_FAUX);
    const r = await rep;
    if (r.status() !== 401) throw new Error(`/app/connexion avec un PIN faux : HTTP ${r.status()} au lieu de 401`);
    await page.waitForFunction(() => (document.querySelector('.pin-err') || {}).textContent, null, { timeout: 5000 }).catch(() => {});
    const err = (await page.locator('.pin-err').innerText()).trim();
    if (!Object.values(T.pinFaux).includes(err)) throw new Error(`message « ${err} » au lieu de « ${T.pinFaux[L]} »`);
    await visible(page, 'form.pin button.btn-big', 'le bouton « Ouvrir »');
    await page.screenshot({ path: cap('apps-pin.png') });
  });
  await ctx.close();
}

async function formateur(navigateur, appareil, lien, cap, fautes) {
  const ctx = await navigateur.newContext(appareil);
  const page = await ctx.newPage();
  surveiller(page, 'formateur', [], fautes);
  const tok = new URL(lien).hash.replace(/^#f=/, '');
  let photo = 0;

  await etape('formateur : #f= ⇒ ses candidats et ses blocs', fautes, async () => {
    await page.goto(lien, { waitUntil: 'networkidle' });
    await visible(page, '.fo-cand .fo-l-btn', 'les blocs');
    if (!(await page.locator('.fo-cand h2', { hasText: 'Hugo Essai' }).count())) throw new Error('Hugo Essai n’est pas parmi ses candidats');
  });

  await etape('formateur : un bloc de Hugo validé (Réussi, photo, deux signatures) ⇒ « ✓ »', fautes, async () => {
    const hugo = page.locator('.fo-cand', { has: page.locator('h2', { hasText: 'Hugo Essai' }) });
    const aValider = hugo.locator('li', { has: page.locator('.fo-badge.todo') }).first();
    if (!(await aValider.count())) throw new Error('aucun bloc de Hugo à valider (relancez banc.php)');
    const titre = (await aValider.locator('.fo-l-t b').innerText()).trim();
    await aValider.locator('.fo-l-btn').click();
    await visible(page, '.fo-corps .fo-rr', 'le bloc');
    for (const b of await page.locator('.fo-it .fo-rr button:first-child').all()) await b.click();
    for (const n of await page.locator('.fo-it .fo-notes').all()) await n.locator('button').nth(3).click();   // les 5 pôles, s'il y en a : 4
    await page.locator('.fo-champs input').nth(2).fill('6');
    await page.locator('.fo-champs input').nth(3).fill('Corbais');
    // Une photo JPEG (dessinée par le navigateur), envoyée comme depuis l'appareil photo.
    const data = await page.evaluate(() => {
      const c = document.createElement('canvas'); c.width = 640; c.height = 480;
      const x = c.getContext('2d'); x.fillStyle = '#E9DCC6'; x.fillRect(0, 0, 640, 480); x.fillStyle = '#8D1D2C'; x.fillRect(220, 140, 200, 200);
      return c.toDataURL('image/jpeg', 0.9).split(',')[1];
    });
    const envoi = page.waitForResponse(r => r.url().includes('/api/formation-app/photo') && r.request().method() === 'POST', { timeout: 15000 });
    await page.locator('.fo-ph input[type=file]').setInputFiles({ name: 'recette.jpg', mimeType: 'image/jpeg', buffer: Buffer.from(data, 'base64') });
    const re = await envoi;
    if (re.status() !== 200) throw new Error(`envoi de la photo : HTTP ${re.status()}`);
    photo = (await re.json()).id || 0;
    await visible(page, '.fo-ph-c img', 'la photo envoyée');
    // Les deux signatures, tracées à la souris.
    const toiles = page.locator('.fo-sig canvas');
    if ((await toiles.count()) !== 2) throw new Error(`${await toiles.count()} zones de signature au lieu de 2`);
    for (let i = 0; i < 2; i++) {
      await toiles.nth(i).scrollIntoViewIfNeeded();
      const b = await toiles.nth(i).boundingBox();
      await page.mouse.move(b.x + 20, b.y + b.height * 0.6);
      await page.mouse.down();
      for (let k = 1; k <= 12; k++) await page.mouse.move(b.x + 20 + k * (b.width - 40) / 12, b.y + b.height * (0.6 + 0.25 * Math.sin(k)), { steps: 2 });
      await page.mouse.up();
    }
    if (await page.locator('.fo-sig-vide').count()) throw new Error('une signature est restée vide');
    if (await page.locator('.fo-raison').count()) throw new Error('« Valider le bloc » attend encore : ' + (await page.locator('.fo-raison').innerText()));
    await page.evaluate(() => document.fonts.ready);
    await page.locator('.fo-bas .btn-big').scrollIntoViewIfNeeded();   // la photo, les signatures et « Valider le bloc »
    await page.screenshot({ path: cap('apps-formateur-bloc.png') });
    page.once('dialog', d => d.accept());
    const val = page.waitForResponse(r => r.url().endsWith('/api/formation-app/valider'), { timeout: 15000 });
    await page.locator('.fo-bas .btn-big').click();
    const rv = await val;
    if (rv.status() !== 200) throw new Error(`« Valider le bloc » : HTTP ${rv.status()} ${await rv.text()}`);
    const li = hugo.locator('li', { has: page.locator('.fo-l-t b', { hasText: titre }) });
    await li.locator('.fo-badge.ok').waitFor({ timeout: 8000 }).catch(() => { throw new Error(`le bloc « ${titre} » n’est pas marqué « ✓ » dans la liste`); });
    await texteEst(li.locator('.fo-badge.ok'), '✓', 'badge du bloc validé');
  });

  await etape('formateur : la photo se relit (200, image/jpeg)', fautes, async () => {
    if (!photo) throw new Error('pas de photo envoyée');
    await fichierOk(ctx, `${SF}/api/formation-app/photo?t=${tok}&id=${photo}`, 'image/jpeg', JPEG, 'photo');
  });
  await ctx.close();
}

async function candidat(navigateur, appareil, lien, cap, fautes) {
  const ctx = await navigateur.newContext(appareil);
  const page = await ctx.newPage();
  surveiller(page, 'candidat', [], fautes);
  await etape('candidat : #c= ⇒ sa vue', fautes, async () => {
    await page.goto(lien, { waitUntil: 'networkidle' });
    await visible(page, '.ouv .fo-top h1', 'le titre');
    await visible(page, '.fo-av', 'l’avancement');
    await visible(page, '.fo-liste li', 'les blocs');
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: cap('apps-candidat.png'), fullPage: true });
  });
  await etape('candidat : « Mon rapport de formation (PDF) » (200, application/pdf)', fautes, async () => {
    const href = await page.locator('.fo-rapport a[href*="/formation-app/rapport"]').getAttribute('href');
    if (!href) throw new Error('pas de lien vers le rapport');
    await fichierOk(ctx, new URL(href, page.url()).href, 'application/pdf', PDF, 'rapport');
  });
  await ctx.close();
}

async function main() {
  let playwright;
  try { playwright = require('playwright'); } catch (e) { throw new Error('playwright introuvable (npm i playwright)'); }
  const T = lireTextes();
  const fautes = [];
  let serveur = null;
  let journal = '';
  let navigateur = null;
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'sf-apps-'));
  const cap = n => path.join(tmp, n);
  let fini = false;
  try {
    if (!(await repond(`${SF}/app/`))) {
      const u = new URL(BASE);
      if (!['127.0.0.1', 'localhost'].includes(u.hostname)) throw new Error(`${BASE} ne répond pas`);
      console.log('Assemblage du site…');
      const a = spawnSync('php', ['shared/bin/assembler_public.php', 'public'], { cwd: RACINE, encoding: 'utf8' });
      if (a.status !== 0) throw new Error('assemblage : ' + (a.stderr || a.stdout));
      serveur = spawn('php', ['-S', `${u.hostname}:${u.port || 80}`, '-t', 'public', 'public/router.php'], { cwd: RACINE, env: ENV, stdio: ['ignore', 'ignore', 'pipe'] });
      serveur.stderr.on('data', d => { journal += d; });
      await attendreServeur(10000);
    }
    console.log('Banc…');
    banc('--essais');
    const infos = banc('--infos');
    const pin = ligne(infos, 'PIN');
    const liens = { app: ligne(infos, 'App'), f: ligne(infos, 'Formateur'), c: ligne(infos, 'Candidat') };
    console.log(`  PIN de Hugo Essai : ${pin}`);

    await fichiers(fautes);
    console.log(`  ${fautes.length ? 'KO ' : 'ok '} fichiers et API`);

    navigateur = await playwright.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'],
      env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE' }) });
    const appareil = Object.assign({}, playwright.devices['iPhone 13'], { locale: 'fr-BE' });
    await franchise(navigateur, appareil, liens.app, T, cap, fautes);
    await formateur(navigateur, appareil, liens.f, cap, fautes);
    await candidat(navigateur, appareil, liens.c, cap, fautes);
    if (/PHP (Fatal|Parse|Warning)/.test(journal)) fautes.push('le serveur PHP a écrit : ' + journal.split('\n').filter(l => /PHP/.test(l)).slice(0, 5).join(' | '));
    if (fautes.length) throw new Error(`${fautes.length} faute(s) :\n  - ${fautes.join('\n  - ')}`);
    // Tout est passé : les captures rejoignent le dépôt (jamais celles d'une recette en échec).
    fs.mkdirSync(SORTIE, { recursive: true });
    for (const f of fs.readdirSync(tmp)) fs.copyFileSync(path.join(tmp, f), path.join(SORTIE, f));
    fini = true;
  } finally {
    try { if (navigateur) await navigateur.close(); } catch (e) { /* déjà fermé */ }
    if (serveur) serveur.kill();   // quoi qu'il arrive
    fs.rmSync(tmp, { recursive: true, force: true });
  }
  if (fini) console.log('Tout passe. Captures : ' + path.relative(RACINE, SORTIE) + '/apps-*.png');
}

if (require.main === module) {
  main().catch(e => { console.error('ÉCHEC : ' + e.message); process.exit(1); });
}
