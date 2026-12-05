#!/usr/bin/env node
/* Le test d'écran de la frappe (audit complet du 05/12/2026, part 7, A2 ; décision 21) : un script lancé À LA MAIN au banc,
 * hors des tests du déploiement (le déploiement ne lance que les <domaine>/bin/tests_*.php). Il tape et clique comme une personne dans
 * les écrans d'Achats, là où une saisie s'est déjà perdue (B4 : un chiffre tapé puis un clic sur le champ suivant ; B5 : une
 * TVA tapée lettre à lettre), et dit pour chaque geste ce qui est resté dans les champs.
 *
 *   le banc (depuis la racine du dépôt) :
 *     TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8770 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   puis :
 *     node panel/bin/frappe_banc.cjs [http://127.0.0.1:8770]
 *   Sortie : une ligne par geste (✓ ou ✗, attendu, lu) ; code de sortie 1 si un geste perd une saisie, 2 si le script
 *   ne peut pas se lancer (une adresse hors de 127.0.0.1, Playwright absent).
 *   ACHATS_JS=<fichier> sert ce fichier à la place de panel/public/dashboard/achats.js (pour vérifier que le script attrape
 *   bien une ancienne faute, par exemple la version d'avant les correctifs du 05/12/2026).
 * Données FICTIVES du banc ; rien ne sort de 127.0.0.1 ; le banc des achats est remis à zéro avant chaque geste. */
const fs = require('fs');
const BASE = (process.argv[2] || process.env.BANC || 'http://127.0.0.1:8770').replace(/\/$/, '');
// L'adresse d'abord, avant de charger le navigateur : le script ne tape que dans un banc local.
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) { console.error('le banc est sur 127.0.0.1'); process.exit(2); }
let pw; try { pw = require('playwright'); } catch (e) { try { pw = require('/opt/node22/lib/node_modules/playwright'); } catch (e2) { console.error('Playwright est absent de cette machine : le script se lance au banc.'); process.exit(2); } }
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_shop: 3, id_owner: 57 }) + '.banc-magasin';
const M = s => '.ach-module ' + s;

async function page(b, mobile) {
  const ctx = await b.newContext(Object.assign({ viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 940 }, locale: 'fr-BE', timezoneId: 'Europe/Brussels' },
    mobile ? { isMobile: true, hasTouch: true } : {}));
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); localStorage.setItem('db.tutoVu', '1'); localStorage.removeItem('ach.inv.3'); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(BASE + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  if (process.env.ACHATS_JS) { await ctx.route(/\/dashboard\/achats\.js(\?|$)/, r => r.fulfill({ status: 200, contentType: 'application/javascript', body: fs.readFileSync(process.env.ACHATS_JS) })); }
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { mode: 'ouvert', connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (!/^\/(dashboard\/(achats|tfb)|fournisseurs\/reclamation)/.test(pa)) { return r.fulfill({ status: 200, json: {} }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  return p;
}
async function ouvrir(p, vue) {
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' }).catch(() => {});
  await attendre(p);
}
async function attendre(p) {
  await p.waitForSelector('.ach-module .ach >> visible=true', { timeout: 90000 });
  await p.waitForFunction(() => !document.querySelector('.ach-module .ach-fil') && !/Lecture|lecture en cours|Chargement/.test((document.querySelector('.ach-module .ach-vide') || {}).innerText || ''), null, { timeout: 60000 }).catch(() => {});
  await p.waitForTimeout(300);
}
/** Taper chaque valeur dans un champ, puis cliquer (ou toucher) le champ suivant, comme une personne. */
async function suite(p, champ, valeurs, ailleurs, mobile) {
  const ch = i => p.locator(M(`[data-champ="${champ}"]`)).nth(i);
  for (let i = 0; i < valeurs.length; i++) {
    await (mobile ? ch(i).tap() : ch(i).click());
    await p.keyboard.press('Control+A'); await p.keyboard.type(String(valeurs[i]), { delay: 30 }); await p.waitForTimeout(150);
  }
  await (mobile ? p.locator(ailleurs).first().tap() : p.locator(ailleurs).first().click()); await p.waitForTimeout(400);
  return p.locator(M(`[data-champ="${champ}"]`)).evaluateAll((x, n) => x.slice(0, n).map(e => e.value || '—'), valeurs.length);
}

const GESTES = [
  ['Stock › Inventaire › Saisir : « compté », trois lignes à la suite (bureau)', ['2', '3', '4'], async b => {
    const p = await page(b); await ouvrir(p, 'stock');
    await p.click(M('[data-act="onglet"][data-v="inventaire"]')); await attendre(p);
    return [p, await suite(p, 'compte', [2, 3, 4], M('.ach-fin .ach-aide'))]; }],
  ['Stock › Inventaire : « compté », trois lignes à la suite (téléphone, 390 px)', ['2', '3', '4'], async b => {
    const p = await page(b, true); await ouvrir(p, 'stock');
    return [p, await suite(p, 'compte', [2, 3, 4], M('.ach-fin .ach-aide'), true)]; }],
  ['Commandes fournisseurs › Réception de la 501 : « livré », trois lignes', ['1', '2', '3'], async b => {
    const p = await page(b); await ouvrir(p, 'cmdfour');
    await p.click(M('[data-act="receptionner"][data-id="501"]')); await p.waitForTimeout(1500); await attendre(p);
    return [p, await suite(p, 'livre', [1, 2, 3], M('.ach-fin .ach-aide'))]; }],
  ['Commandes fournisseurs › Nouvelle commande : « colis », trois lignes', ['5', '1', '7'], async b => {
    const p = await page(b); await ouvrir(p, 'cmdfour');
    await p.click(M('[data-act="onglet"][data-v="nouvelle"]')); await attendre(p); await p.waitForTimeout(1200); await attendre(p);
    return [p, await suite(p, 'colis', [5, 1, 7], M('.ach-res'))]; }],
  ['Livraison libre › + nouveau fournisseur : la TVA puis le nom, lettre à lettre', ['BE0999999999', 'Techni'], async b => {
    const p = await page(b); await ouvrir(p, 'cmdfour');
    await p.click(M('[data-act="libre"]')); await p.waitForTimeout(1500);
    await p.click('.ach-fen [data-act="liNouveauF"]'); await p.waitForTimeout(200);
    const tv = p.locator('.ach-fen [data-champ="nfTva"]'); await tv.click(); await p.keyboard.type('BE0999999999', { delay: 40 });
    const n = p.locator('.ach-fen [data-champ="nfNom"]'); await n.click(); await p.keyboard.type('Techni', { delay: 40 }); await p.waitForTimeout(200);
    return [p, [await tv.inputValue(), await n.inputValue()]]; }],
];

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'] });
  const R = []; let ko = 0;
  for (const [quoi, attendu, geste] of GESTES) {
    await fetch(BASE + '/banc/achats-raz');
    let lu, err = [];
    try { const [p, v] = await geste(b); lu = v; err = p.err; await p.context().close(); } catch (e) { lu = ['(geste impossible : ' + e.message.split('\n')[0].slice(0, 120) + ')']; }
    const ok = JSON.stringify(lu) === JSON.stringify(attendu) && !err.length;
    if (!ok) { ko++; }
    R.push({ quoi, attendu, lu, ok, erreurs: err });
    console.log((ok ? '✓ ' : '✗ ') + quoi + ' : ' + (ok ? lu.join(', ') : 'attendu ' + attendu.join(', ') + ' ; lu ' + lu.join(', ')) + (err.length ? ' ; erreur de page : ' + err[0] : ''));
  }
  await fetch(BASE + '/banc/achats-raz');
  await b.close();
  console.log(ko ? ko + ' geste(s) sur ' + GESTES.length + ' perdent une saisie.' : 'Les ' + GESTES.length + ' gestes gardent ce qui est tapé.');
  if (process.env.FRAPPE_JSON) { fs.writeFileSync(process.env.FRAPPE_JSON, JSON.stringify(R, null, 1) + '\n'); }
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
