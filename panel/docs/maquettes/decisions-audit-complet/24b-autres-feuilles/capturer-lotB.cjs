/* Décision 24b de l'audit complet : la preuve du lot B (09/12/2026). Pour chaque écran, deux captures du MÊME dashboard :
 * l'avant sert à la page les onze feuilles du lot B (catalogue, commandes, offres, clients, bundles, marketing, bon,
 * qrcodes, boutique, analyse, rapports) et catalogue.js du commit donné (AVANT), l'après celles de l'arbre ; Playwright
 * les sert à la place (`route`), rien d'autre ne change. Les deux captures sont comparées point par point (comme
 * capturer-lotC.cjs).
 *   - catalogue.js est servi avec les feuilles : il pose `--i18`, l'encre de la page à 18 %, qui remplace le color-mix()
 *     du filet de la légende des allergènes (.cat-allegend) ; l'avant garde le color-mix (le JS d'avant ne pose rien).
 *   - Le rendu imprimé : les pages du catalogue (couverture, pages de la marque, intérieur, légende des allergènes, dos)
 *     sont aussi capturées sous `emulateMedia({ media: 'print' })` (aucune feuille du lot n'a de @media print ; le PDF du
 *     catalogue est la page d'impression du Marketing, qui ne lit pas ces feuilles).
 *   - La planche (planche-lotB.png, coupée en -a / -b / -c au-delà de 7 000 px de haut ; PLANCHE=1 la refait seule) : chaque écran avant / après,
 *     puis les b codés agrandis, puis les valeurs laissées pour Sam (aujourd'hui / proposé : le jeton servi à la page).
 * Données : la fausse API du tournage (panel/tools/videos/mock.js, « Magasin démo ») ; Rapports et Boutique en ligne au
 * banc (TF Buddy simulé, magasin 3) : tout est fictif. Rien ne sort de 127.0.0.1.
 *   $SCR/outils/demarrer.sh <arbre> <nom> <port banc> <port site>
 *   AVANT=<commit> SITE=http://127.0.0.1:8780 BANC=http://127.0.0.1:8770 OUT=<dossier des captures> node …/capturer-lotB.cjs
 *   (EXPLORER=1 : les règles changées présentes à chaque écran, sans capture ; SEUL=a,b : quelques écrans, rien d'écrit)
 * Écrit comparaison-lotB.json et planche-lotB*.png à côté de lui ; les captures vont dans OUT. */
'use strict';
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const D24 = path.join(__dirname, '../24-couleurs-ombres-en-dur');
const { RACINE } = require(path.join(D24, 'relever.cjs'));
const { regles } = require(path.join(D24, 'css.cjs'));
const mock = require(path.join(RACINE, 'panel/tools/videos/mock.js'));
const SITE = process.env.SITE || 'http://127.0.0.1:8780', BANC = process.env.BANC || 'http://127.0.0.1:8770', AVANT = process.env.AVANT, OUT = process.env.OUT;
const EXPLORER = !!process.env.EXPLORER;
if (!AVANT || !OUT) { throw new Error('usage : AVANT=<commit> OUT=<dossier> node capturer-lotB.cjs'); }
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(SITE) || !/^http:\/\/127\.0\.0\.1:\d+$/.test(BANC)) { throw new Error('le site et le banc sur 127.0.0.1'); }
fs.mkdirSync(OUT, { recursive: true });

/** Les feuilles servies depuis l'avant ou l'arbre : les onze du lot B, et catalogue.js (--i18). */
const NOMS = ['catalogue', 'commandes', 'offres', 'clients', 'bundles', 'marketing', 'bon', 'qrcodes', 'boutique', 'analyse', 'rapports'];
const git = f => execFileSync('git', ['-C', RACINE, 'show', AVANT + ':' + f], { encoding: 'utf8', maxBuffer: 64e6 });
const fichier = n => `panel/public/dashboard/${n}.css`;
const FEUILLES = { avant: {}, apres: {} };
NOMS.forEach(n => { FEUILLES.avant[n] = git(fichier(n)); FEUILLES.apres[n] = fs.readFileSync(path.join(RACINE, fichier(n)), 'utf8'); });
const JS = { avant: git('panel/public/dashboard/catalogue.js'), apres: fs.readFileSync(path.join(RACINE, 'panel/public/dashboard/catalogue.js'), 'utf8') };

/* ---- Le jeton TF Buddy du magasin 3 (le banc) : comme mise-en-commun/verifier.cjs ---------------------------------- */
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const VERS_BANC = /^\/(dashboard\/(rapports|boutique|tfb)|panel\/)/;

/* ---- Les gestes de Mon catalogue (mocks/19_catalogue.js ; scénarios 19-0x du tournage) ----------------------------- */
const API_CAT = '../api/cockpit/dashboard/catalogues';
const appel = (p, m, chemin, corps) => p.evaluate(([m, u, b]) => fetch(u, { method: m, headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(b) }).then(r => r.json()), [m, API_CAT + chemin, corps]);
/** Crée « Noël + Saint-Nicolas » (8 pages, deux gammes), le rouvre à l'étape demandée (1 à 5). */
async function catalogue(p, etape, { valider = false } = {}) {
  const c = await appel(p, 'POST', '?shop=4', { title: 'Noël + Saint-Nicolas', source: { kind: 'gamme', ref: [31, 32] }, format: 'A5', pageCount: 8, langs: ['fr'] });
  await p.reload(); await p.waitForSelector('.cm-tab'); await p.waitForTimeout(1200);
  await p.addStyleTag({ content: NEUTRE });
  await p.click('.cm-tab tr[data-v="' + c.data.id + '"] [data-cm=ouvrir]'); await p.waitForTimeout(1600);
  if (valider) {
    await p.click('.cm-et5 [data-cm=etape][data-v="4"]'); await p.waitForTimeout(1800);
    await p.click('.cm-hd [data-cm=valider]'); await p.waitForTimeout(2000);
  } else if (etape > 2) { await p.click('.cm-et5 [data-cm=etape][data-v="' + etape + '"]'); await p.waitForTimeout(1800); }
  return c.data.id;
}
/** Le bon de commande : des produits FICTIFS (noms et prix inventés), deux catégories. */
const BON_PRODUITS = { categories: [{ id: 91, name: 'Bûches' }, { id: 92, name: 'Biscuits de fête' }], offers: [],
  products: [[9101, 'Bûche praliné', 91, 3200], [9102, 'Bûche framboise', 91, 3400], [9103, 'Bûche moka', 91, 3200], [9104, 'Bûche glacée vanille', 91, 3600],
    [9201, 'Sablés de Noël', 92, 850], [9202, 'Étoiles à la cannelle', 92, 790], [9203, 'Pain d’épices', 92, 650]].map(([id, name, categoryId, priceCents]) => ({ id, name, categoryId, priceCents })) };
const NEUTRE = '.tu-annonce { display: none !important; } *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }';

/** Les écrans : la vue, ce qu'on attend, les gestes. `fenetre` : l'écran visible ; `zone` : un élément (sinon la page
 *  entière) ; `banc` : magasin 3, les routes de Rapports et de la Boutique au banc ; `imprime` : media print. */
const ECRANS = [
  // Mon catalogue
  { nom: 'catalogue-liste', titre: 'Mon catalogue : la liste (les états « prête », le message vert)', vue: 'catalogue', attendre: '.cm-tab' },
  { nom: 'catalogue-depart', titre: 'Étape 1, le point de départ : deux gammes choisies (.cm-src button.on)', vue: 'catalogue', attendre: '.cm-tab', fenetre: true,
    gestes: async p => { await p.click('.cm-hd [data-cm=nouveau]'); await p.waitForTimeout(1200); await p.click('.cm-src [data-v="31"]'); await p.waitForTimeout(400); await p.click('.cm-src [data-v="32"]'); await p.waitForTimeout(600); } },
  { nom: 'catalogue-produits', titre: 'Étape 2, les produits (.cm-prod, .cm-pl)', vue: 'catalogue', attendre: '.cm-tab', gestes: async p => { await catalogue(p, 2); } },
  { nom: 'catalogue-mise-en-page', titre: 'Étape 3, la mise en page : les vignettes, le tableau des produits, les interrupteurs, les options', vue: 'catalogue', attendre: '.cm-tab',
    gestes: async p => { await catalogue(p, 3); } },
  { nom: 'catalogue-zoom', titre: 'Une page agrandie (.cm-zoom, son voile gardé) : une page de l’intérieur', vue: 'catalogue', attendre: '.cm-tab', fenetre: true,
    gestes: async p => { await catalogue(p, 3); await p.click('.mep-aps .cm-ap'); await p.waitForSelector('.cm-zoom'); await p.waitForTimeout(1200); } },
  { nom: 'catalogue-validation', titre: 'Étape 4, la validation : les pages, les points (.cm-vg .mk.question)', vue: 'catalogue', attendre: '.cm-tab',
    gestes: async p => { await catalogue(p, 4); } },
  { nom: 'catalogue-export', titre: 'Étape 5, l’export : le livre à feuilleter (ombre, pli), « Comment je l’imprime ? »', vue: 'catalogue', attendre: '.cm-tab',
    gestes: async p => { await p.evaluate(() => { window.open = () => null; }); await catalogue(p, 5, { valider: true }); } },
  { nom: 'catalogue-plein', titre: 'Le livre en plein écran (.fb-plein, laissé)', vue: 'catalogue', attendre: '.cm-tab', fenetre: true,
    gestes: async p => { await p.evaluate(() => { window.open = () => null; }); await catalogue(p, 5, { valider: true }); await p.click('.cm-pan.fb [data-cm=fbGrand]'); await p.waitForSelector('.fb-plein'); await p.waitForTimeout(1200); } },
];
/** Les pages du catalogue une à une, en grand (le rendu imprimé), à l'écran et sous media print. */
const PAGES = [[0, 'la couverture'], [1, 'la page 2 de la marque'], [2, 'une page de l’intérieur'], [6, 'l’avant-dernière : la légende des allergènes (le filet --i18)'], [7, 'le dos']];
for (const imprime of [false, true]) {
  for (const [i, t] of PAGES) {
    ECRANS.push({ nom: `catalogue-page${i + 1}${imprime ? '-imprime' : ''}`, titre: `Le rendu imprimé, ${t}${imprime ? ' (media print)' : ''}`, vue: 'catalogue', attendre: '.cm-tab', zone: '.cm-grand .cm-feuille', imprime,
      gestes: async p => { await catalogue(p, 4); await p.click('.cm-mes-pages .cm-vg[data-v="' + i + '"]'); await p.waitForTimeout(1200); } });
  }
}
ECRANS.push(
  // Commandes, Offres, Clients, Bundles, Mon marketing, Bon, QR, Boutique, Analyse, Rapports
  { nom: 'commandes-jour', titre: 'Commandes, la journée : la bascule abricot, les tournées', vue: 'commandes', attendre: '.pco-bascule' },
  { nom: 'commandes-bascule-survol', titre: 'La bascule au survol (.pco-bascule button:hover, laissé)', vue: 'commandes', attendre: '.pco-bascule', zone: '.pco-bascule',
    gestes: async p => { await p.hover('.pco-bascule button:not(.is-on)'); await p.waitForTimeout(300); } },
  { nom: 'commandes-tournees', titre: 'Commandes, les tournées du jour : une tournée terminée (.pco-fbloc.is-terminee)', vue: 'commandes', attendre: '.pco-bascule',
    gestes: async p => { await p.click('.pco-bascule [data-v="tournees"]'); await p.waitForTimeout(1500); } },
  { nom: 'commandes-semaine', titre: 'Commandes, la semaine des tournées : le segmenté (--shadow-seg), une tournée qui ne roule pas (.pco-nr)', vue: 'commandes', attendre: '.pco-per',
    gestes: async p => { await p.click('[data-act="per"][data-v="semaine"]'); await p.waitForTimeout(1500); await p.click('.pco-bascule [data-v="tournees"]'); await p.waitForTimeout(1500); } },
  { nom: 'offres', titre: 'Offres : la liste, une offre choisie (.of-t tr.on), l’aperçu A4 (.doc-a4)', vue: 'offres', attendre: '.of-t' },
  { nom: 'clients', titre: 'Clients : la liste des particuliers', vue: 'clients', attendre: '.pcl-ligne, .pcl-table' },
  { nom: 'clients-fiche', titre: 'Clients : un client choisi (.pcl-ligne.is-sel), sa fiche en tiroir (le voile, la frise)', vue: 'clients', attendre: '.pcl-ligne', fenetre: true,
    gestes: async p => { await p.click('.pcl-ligne'); await p.waitForTimeout(2000); } },
  { nom: 'bundles', titre: 'Promotions, le Coach Vente, les couples (.bd-*) : le bilan, le gain, le segmenté', vue: 'promos', attendre: '.bd-act',
    gestes: async p => { await p.click('.bd-act [data-bdphase="2"]'); await p.waitForTimeout(1500); } },
  { nom: 'bundles-fiche', titre: 'Promotions, le Coach Vente, l’étape 4, la fiche : le segmenté des canaux (.bd-seg, --shadow-seg), le gain', vue: 'promos', attendre: '.bd-act',
    gestes: async p => { await p.click('.bd-act [data-bdphase="2"]'); await p.waitForTimeout(1500); await p.click('.bd-act [data-bdphase="3"]'); await p.waitForTimeout(1500); await p.click('.bd-act [data-bdphase="4"]'); await p.waitForTimeout(1500); } },
  { nom: 'marketing', titre: 'Mon marketing : les campagnes, le calendrier de l’année (.cal-etat.on)', vue: 'marketing', attendre: '.mm-racine' },
  { nom: 'bon', titre: 'Bon de commande : les produits, la case à cocher, l’aperçu A4', vue: 'bon', attendre: '.bdcp-card' },
  { nom: 'qrcodes', titre: 'QR codes : les trois cartes (.qrm-qr.qrm-vide)', vue: 'qr', attendre: '.qrm-carte, .qrm-attente' },
  { nom: 'boutique', titre: 'Boutique en ligne (au banc, magasin 3)', vue: 'boutique', banc: true, attendre: '.btq-module' },
  { nom: 'analyse', titre: 'Analyse : le tableau du groupe (.an-t--g tr.moi), le segmenté', vue: 'analyse', attendre: '.an-racine' },
  { nom: 'rapports', titre: 'Rapports, le jour (au banc, magasin 3)', vue: 'rapports', banc: true, attendre: '.rpt-module' },
  { nom: 'rapports-graphe', titre: 'Rapports › Efficacité, le graphique d’une colonne : le voile (--veil), la courbe du magasin (--chart-real), un mois au survol', vue: 'rapports', banc: true, attendre: '.rpt-module', fenetre: true,
    gestes: async p => { await p.click('[data-act="onglet"][data-v="efficacite"]'); await p.waitForSelector('.rpt-g-col'); await p.waitForTimeout(800);
      await p.click('.rpt-g-col[data-v="ca"]'); await p.waitForSelector('.rpt-g-voile'); await p.waitForTimeout(800);
      const h = await p.$$('.rpt-g-hit'); if (h.length) { await h[Math.floor(h.length / 2)].hover(); await p.waitForTimeout(300); } } },
);

async function ouvrir(b, cote, ecran, extra) {
  const { ctx } = await mock.nouveauContexte(b, { viewport: { width: 1280, height: 900 }, dsf: 2, ctx: { serviceWorkers: 'block' } });
  await ctx.addInitScript(() => { localStorage.setItem('db.tutoVu', '1'); });
  if (ecran.banc) {
    await ctx.addInitScript(([j, t]) => { ['3', '4'].forEach(s => localStorage.setItem('tfb-magasin:' + s, JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 }))); }, [JETON, T]);
  }
  await ctx.route('**/*', r => { const u = r.request().url(); return /^http:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  // Rapports, Boutique en ligne : au banc (enregistré après la fausse API, donc consulté avant elle).
  if (ecran.banc) {
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), m = r.request().method();
      // Le Magasin démo (4) de la fausse API est le magasin 3 du banc.
      const pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search.replace(/([?&]shop=)4\b/, '$13');
      if (!VERS_BANC.test(pa)) { return r.fallback(); }
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
      const res = await fetch(BANC + '/api/cockpit' + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData() });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    });
  }
  if (ecran.vue === 'bon') {
    const ok = data => ({ contentType: 'application/json', body: JSON.stringify({ success: true, data, meta: {} }) });
    await ctx.route('**/api/cockpit/dashboard/catalogues/**', r => {
      const ch = new URL(r.request().url()).pathname.replace(/^.*\/catalogues/, '');
      if (ch === '/bon') { return r.fulfill(ok({ shopId: 4, configured: true, title: 'Noël 2026', langs: ['fr'], products: [9101, 9102, 9103, 9201], updatedAt: '2026-11-18T15:00:00Z' })); }
      if (ch === '/conditions') { return r.fulfill(ok({ shopId: 4, configured: true, minDelay: { value: 48, unit: 'hours' }, depositPct: 30, holidayDeadlines: [], pickup: true, delivery: { enabled: false, radiusKm: null, feeCents: null },
        note: { fr: '', nl: '' }, pickupSlots: [{ date: '2026-12-24', from: '07:00', to: '16:00' }], contact: { phone: '', email: '' }, webshopUrl: 'https://commande.exemple.be/magasin-demo', updatedAt: '2026-11-18T15:00:00Z' })); }
      if (ch === '/bon/produits') { return r.fulfill(ok(BON_PRODUITS)); }
      if (ch === '/bon/impression') { return r.fulfill(ok({ url: SITE + '/banc-apercu-vide' })); }
      if (ch === '/bon/apercu') { return r.fulfill(ok({ qr: { url: 'https://commande.exemple.be/magasin-demo', host: 'commande.exemple.be' }, warnings: [] })); }
      return r.fulfill({ status: 404, body: '{}' });
    });
    // La page d'impression du Marketing (le cadre de l'aperçu) : une page blanche, rien n'est composé au banc.
    await ctx.route('**/banc-apercu-vide*', r => r.fulfill({ contentType: 'text/html', body: '<body style="margin:0;background:#fff"></body>' }));
  }
  const F = (extra && extra.feuilles) || FEUILLES[cote], servi = {};
  for (const n of NOMS) {
    await ctx.route(`**/dashboard/${n}.css*`, async r => { const rep = await r.fetch(); servi[n] = true; return r.fulfill({ response: rep, body: F[n] }); });
  }
  await ctx.route('**/dashboard/catalogue.js*', async r => { const rep = await r.fetch(); servi.js = true; return r.fulfill({ response: rep, body: JS[cote] }); });
  const p = await ctx.newPage(); p.err = []; if (process.env.TRACE) { p.on('response', r => { if (/api\/cockpit/.test(r.url())) console.log(r.status(), r.url().replace(/^.*api\/cockpit/, '')); }); } p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${mock.DEMO.shop}&vue=${ecran.vue}&date=${ecran.date || mock.DEMO.date}${ecran.q || ''}`, { waitUntil: 'networkidle' });
  if (ecran.attendre) { await p.waitForSelector(ecran.attendre, { timeout: 60000 }); }
  await p.addStyleTag({ content: NEUTRE });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(900);
  await p.mouse.move(700, 4);
  if (ecran.gestes) { await ecran.gestes(p); await p.waitForTimeout(600); }
  if (ecran.imprime) { await p.emulateMedia({ media: 'print' }); await p.waitForTimeout(500); }
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
  const manquent = NOMS.filter(n => !servi[n]).concat(servi.js ? [] : ['catalogue.js']); if (manquent.length) { throw new Error('feuilles pas servies (' + manquent.join(', ') + ') : ' + ecran.nom); }
  return p;
}
async function capturer(p, f, e) {
  if (e.zone) { const el = await p.$(e.zone); if (!el) { throw new Error('zone absente : ' + e.zone + ' (' + e.nom + ')'); } await el.scrollIntoViewIfNeeded(); return el.screenshot({ path: path.join(OUT, f) }); }
  return p.screenshot({ path: path.join(OUT, f), fullPage: !e.fenetre });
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
/** Les déclarations qui changent entre l'avant et l'après, feuille par feuille (une règle retirée compte pour chacune de
 *  ses déclarations, `apres: null`). */
function changees() {
  const L = [];
  for (const n of NOMS) {
    const A = regles(FEUILLES.avant[n]), Z = regles(FEUILLES.apres[n]), cle = r => r.sel + '|' + (r.media || '');
    const zs = new Map(); Z.forEach(r => { const k = cle(r); if (!zs.has(k)) { zs.set(k, []); } zs.get(k).push(r); });
    const vus = new Set();
    A.forEach(r => {
      const z = (zs.get(cle(r)) || []).shift();
      if (!z) { r.decls.forEach(d => L.push({ feuille: n + '.css', ligne: r.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: null, regle_retiree: true })); return; }
      vus.add(z); r.decls.forEach((d, k) => { const y = z.decls[k]; if (!y || y.val !== d.val) { L.push({ feuille: n + '.css', ligne: y ? y.ligne : z.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: y ? y.val : null }); } });
    });
    Z.filter(z => !vus.has(z)).forEach(z => z.decls.forEach(d => L.push({ feuille: n + '.css', ligne: z.ligne, selecteur: z.sel, propriete: d.prop, avant: null, apres: d.val, regle_neuve: true })));
  }
  return L;
}
const sansEtat = s => s.replace(/::?[a-z-]+(\([^)]*\))?/gi, m => /^:(hover|focus|focus-visible|focus-within|active|:before|:after|:placeholder|:-webkit-scrollbar[\w-]*|before|after|placeholder)/i.test(m) ? '' : m);
const touches = (p, sels) => p.evaluate(L => L.map(s => { try { return document.querySelectorAll(s).length; } catch (e) { return -1; } }), sels.map(sansEtat));

/* ---- La planche ---------------------------------------------------------------------------------------------------- */
const esc = x => String(x).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
/** Marque d'un id (banc-zone) le plus petit ancêtre commun des éléments donnés : la zone à capturer. */
const ancetre = (p, sels) => p.evaluate(L => {
  const E = L.map(s => document.querySelector(s)).filter(Boolean); if (!E.length) { return false; }
  let a = E[0]; while (a && !E.every(e => a.contains(e))) { a = a.parentElement; }
  a.id = 'banc-zone'; return true;
}, sels);
/** Les b codés, agrandis : un écran, une zone, avant à gauche, après à droite. */
const ZONES = [
  { ecran: 'commandes-jour', zone: '.pco-bascule', marge: 10,
    titre: 'Le fond de la bascule (.pco-bascule, commandes.css:26) : #FFF8F1 → --total-line #F8F4EE, ΔE 1,7' },
  { ecran: 'catalogue-page3', zone: '.cm-grand .cat-offer__items', marge: 12,
    titre: 'Le contenu d’une offre (.cat-offer__items, catalogue.css) : l’encre du catalogue rgba(36,28,26,.72) → l’encre rgba(28, 26, 23, 0.72) ; sur le blanc de l’offre, ΔE 2,0' },
  { ecran: 'catalogue-page7', zone: '.cm-grand .cat-allegend', marge: 12,
    titre: 'Le filet de la légende des allergènes : color-mix(in srgb, var(--i) 18 %, transparent) → var(--i18), posé par catalogue.js (l’encre de la charte à 18 %)' },
  { ecran: 'catalogue-export', zone: '.fb-livre', marge: 16,
    titre: 'Le livre à feuilleter : l’ombre portée et le pli, du noir à l’encre (rgba(28, 26, 23, …), mêmes opacités) ; ΔE 1,9 au plus' },
];
/** Les b laissés pour Sam : aujourd'hui / proposé (la règle proposée ajoutée à la feuille servie, rien d'écrit). */
const LAISSES = [
  { ecran: 'catalogue-mise-en-page', feuille: 'catalogue', marge: 10, zone: '#banc-zone',
    prepare: p => p.evaluate(() => { const h = document.createElement('div'); h.id = 'banc-zone'; h.style.cssText = 'display:block;width:max-content;justify-self:start;padding:14px;background:#fff';
      h.innerHTML = '<div class="mep-th"><div class="mep-vide">Photo ou illustration de la gamme · ou −2 pages</div></div>'; (document.querySelector('.mep') || document.body).prepend(h); }),
    regle: '.mep-vide{border-color:var(--faint)}',
    titre: 'La place vide d’une page libre (.mep-vide, catalogue.css:831) : le pointillé #C9C1B5 → --faint #B8B2A8',
    detail: 'ΔE 2000 : 4,2. La case est posée à la main dans l’étape 3 pour la montrer : à l’écran, elle n’apparaît que pour une gamme qui laisse une page libre, ce que les données du banc ne font pas.',
    reco: 'Recommandé : --faint. Un pointillé d’attente est du « fil » du système, et l’écart se voit à peine sur le fond --table-head.' },
  { ecran: 'commandes-jour', feuille: 'commandes', marge: 10, zone: '.pco-bascule', survol: '.pco-bascule button:not(.is-on)',
    regle: '.pco-bascule button:hover{background:var(--prize-soft)}',
    titre: 'La bascule au survol (.pco-bascule button:hover, commandes.css:28) : #FBEBDB → --prize-soft #F6E7CE',
    detail: 'ΔE 2000 : 4,0. Le fond de la bascule est --total-line, son bord #F2C9A0 (gardé, le fond abricot de la bascule).',
    reco: 'Recommandé : --prize-soft, le fond chaud du système ; le survol reste lisible sur --total-line. Sinon garder #FBEBDB comme identification de la bascule, avec #F2C9A0.' },
  { ecran: 'catalogue-page3', feuille: 'catalogue', marge: 12, zone: '#banc-zone', prepare: p => ancetre(p, ['.cm-grand .cat-old', '.cm-grand .cat-avail']),
    regle: '.cat-old{color:rgba(28, 26, 23, 0.55)}.cat-avail{color:rgba(28, 26, 23, 0.72)}',
    titre: 'Le prix barré (.cat-old, catalogue.css:392) et la disponibilité (.cat-avail, :394) : l’encre de la charte rgba(36,28,26,.55 / .72) → l’encre rgba(28, 26, 23, …)',
    detail: 'ΔE 2000 : prix barré 2,5 sur blanc, 2,3 sur le fond de page de la charte (#F6EFE5) ; disponibilité 2,0 sur blanc, 3,3 sur le fond de page.',
    reco: 'Recommandé : l’encre du système, aux mêmes opacités ; ou mieux, rendre ces deux couleurs à la charte (l’encre --i de la page, comme le filet --i18), puisque c’est le rendu imprimé. À trancher avec le Marketing.' },
  { ecran: 'catalogue-page3', feuille: 'catalogue', marge: 12, zone: '.cm-grand .cat-foot',
    regle: '.cat-foot{color:rgba(28, 26, 23, 0.72)}',
    titre: 'Le pied de page des disponibilités (.cat-foot, catalogue.css:482) : rgba(36,28,26,.72) → rgba(28, 26, 23, 0.72)',
    detail: 'ΔE 2000 : 3,3 sur le fond de page de la charte (#F6EFE5), 2,0 sur blanc.',
    reco: 'Recommandé : comme la disponibilité, avec elle (même valeur, même rôle).' },
  { ecran: 'catalogue-plein', feuille: 'catalogue', marge: 0, zone: null,
    regle: '.fb-plein{background:rgba(28, 26, 23, 0.62)}',
    titre: 'Le voile du livre en plein écran (.fb-plein, catalogue.css:881) : rgba(36,28,26,.62) → l’encre à 62 %, rgba(28, 26, 23, 0.62)',
    detail: 'ΔE 2000 : 2,6 sur le blanc et sur --paper. --veil (rgba(24,18,20,.42)) est bien plus clair : il change l’écran, pas seulement la teinte.',
    reco: 'Recommandé : l’encre à 62 %. Ou --veil, comme .cm-zoom (gardé lui aussi), si Sam veut un seul voile pour tout le dashboard.' },
];
async function boite(p, sel, marge) {
  await p.$eval(sel, el => el.scrollIntoView({ block: 'center' }));
  return p.evaluate(([s, m]) => { const a = document.querySelector(s).getBoundingClientRect(); return { x: Math.max(0, Math.round(a.left + scrollX) - m), y: Math.max(0, Math.round(a.top + scrollY) - m), width: Math.round(a.width) + 2 * m, height: Math.round(a.height) + 2 * m }; }, [sel, marge]);
}
async function cliche(p, zone, marge, f) {
  if (!zone) { return p.screenshot({ path: path.join(OUT, f) }); }
  const r = await boite(p, zone, marge); return p.screenshot({ path: path.join(OUT, f), clip: r, fullPage: true });
}
async function vignettes(b) {
  for (const [i, z] of ZONES.entries()) {
    const e = ECRANS.find(x => x.nom === z.ecran);
    for (const cote of ['avant', 'apres']) { const p = await ouvrir(b, cote, e); await cliche(p, z.zone, z.marge, `zone-${i}-${cote}.png`); await p.context().close(); }
  }
  for (const [i, l] of LAISSES.entries()) {
    const e = ECRANS.find(x => x.nom === l.ecran);
    for (const [cote, F] of [['aujourdhui', FEUILLES.apres], ['propose', Object.assign({}, FEUILLES.apres, { [l.feuille]: FEUILLES.apres[l.feuille] + '\n' + l.regle + '\n' })]]) {
      const p = await ouvrir(b, 'apres', e, { feuilles: F });
      if (l.prepare) { await l.prepare(p); await p.waitForTimeout(300); }
      if (l.survol) { await p.hover(l.survol); await p.waitForTimeout(300); }
      await cliche(p, l.zone, l.marge, `laisse-${i}-${cote}.png`); await p.context().close();
    }
  }
}
async function planche(b, res) {
  await vignettes(b);
  const resultat = r => r.octets_identiques ? 'identiques à l’octet' : `${r.points} points diffèrent, ${r.ecart_max_canal} / 255 au plus`;
  const blocs = [];
  blocs.push(`<div class="bloc"><h1>24b · lot B — onze feuilles du dashboard au jeton</h1><p>Avant (${esc(AVANT)}) à gauche, après (l’arbre) à droite. Mon catalogue (ses étapes, le livre, les pages en grand à l’écran et sous media print), Commandes, Offres, Clients, Promotions (le Coach Vente), Mon marketing, Bon de commande, QR codes, Boutique en ligne, Analyse, Rapports. Données fictives : la fausse API du tournage (Magasin démo), Rapports et Boutique au banc (magasin 3).</p></div>`);
  // Trois façons de montrer un écran : en grand (il change), en petit (identique à l'octet, le haut de l'écran), et les
  // pages du catalogue côte à côte (avant en haut, après en bas), media print comparé octet à octet à l'écran.
  const page = r => /^catalogue-page\d+$/.test(r.ecran), imprime = r => /-imprime$/.test(r.ecran);
  const meme = (x, y) => fs.readFileSync(path.join(OUT, x)).equals(fs.readFileSync(path.join(OUT, y)));
  for (const r of res.filter(r => !page(r) && !imprime(r) && !r.octets_identiques)) {
    const e = ECRANS.find(x => x.nom === r.ecran);
    blocs.push(`<div class="bloc"><h2>${esc(e.titre)} <small>${esc(resultat(r))}</small></h2><div class="dd ${e.zone ? 'z' : ''}"><figure><img src="${img(r.ecran + '-avant.png')}"><figcaption>avant</figcaption></figure><figure><img src="${img(r.ecran + '-apres.png')}"><figcaption>après</figcaption></figure></div></div>`);
  }
  const P = res.filter(page);
  if (P.length) {
    const pr = P.map(r => { const i = r.ecran + '-imprime'; const q = res.find(x => x.ecran === i); return q && meme(r.ecran + '-avant.png', i + '-avant.png') && meme(r.ecran + '-apres.png', i + '-apres.png'); });
    blocs.push(`<div class="bloc"><h2>Le rendu imprimé, les pages en grand (couverture, marque, intérieur, légende des allergènes, dos) : avant en haut, après en bas</h2>`
      + `<p>${P.map(r => esc(r.ecran.replace('catalogue-', '')) + ' : ' + esc(resultat(r))).join(' · ')}.</p>`
      + `<p>Sous media print : ${pr.every(Boolean) ? 'chaque capture, avant comme après, est identique à l’octet à celle de l’écran' : 'à voir dans comparaison-lotB.json (des captures diffèrent de l’écran)'}.</p>`
      + `<div class="pg">${P.map(r => `<figure><img src="${img(r.ecran + '-avant.png')}"><figcaption>${esc(r.ecran.replace('catalogue-', ''))}, avant</figcaption></figure>`).join('')}</div>`
      + `<div class="pg">${P.map(r => `<figure><img src="${img(r.ecran + '-apres.png')}"><figcaption>${esc(r.ecran.replace('catalogue-', ''))}, après</figcaption></figure>`).join('')}</div></div>`);
  }
  const I = res.filter(r => !page(r) && !imprime(r) && r.octets_identiques);
  for (let k = 0; k < I.length; k += 2) {
    blocs.push(`<div class="bloc"><div class="qq">${I.slice(k, k + 2).map(r => { const e = ECRANS.find(x => x.nom === r.ecran);
      return `<div><h2>${esc(e.titre)} <small>identiques à l’octet</small></h2><div class="dd p"><figure><img src="${img(r.ecran + '-avant.png')}"><figcaption>avant</figcaption></figure><figure><img src="${img(r.ecran + '-apres.png')}"><figcaption>après</figcaption></figure></div></div>`; }).join('')}</div></div>`);
  }
  for (const [i, z] of ZONES.entries()) {
    blocs.push(`<div class="bloc"><h2>Agrandi, un b codé : ${esc(z.titre)}</h2><div class="dd z"><figure><img src="${img(`zone-${i}-avant.png`)}"><figcaption>avant</figcaption></figure><figure><img src="${img(`zone-${i}-apres.png`)}"><figcaption>après</figcaption></figure></div></div>`);
  }
  for (const [i, l] of LAISSES.entries()) {
    const s = l.survol ? ' (au survol)' : '';
    blocs.push(`<div class="bloc"><h2>Pour Sam, laissé en dur (ΔE &gt; 2) : ${esc(l.titre)}</h2><p>${esc(l.detail)}</p><div class="dd z"><figure><img src="${img(`laisse-${i}-aujourdhui.png`)}"><figcaption>aujourd’hui${s}</figcaption></figure><figure><img src="${img(`laisse-${i}-propose.png`)}"><figcaption>proposé${s}</figcaption></figure></div><p class="reco">${esc(l.reco)}</p></div>`);
  }
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;padding:24px 28px;font:14px/1.45 system-ui,sans-serif;color:#1c1a17;background:#fff;width:1344px}
    h1{font-size:22px;font-weight:400;margin:0 0 6px}h2{font-size:15px;font-weight:400;margin:0 0 8px}h2 small{color:#7a736a;font-size:12.5px;margin-left:8px}p{margin:0 0 8px;color:#5c5852}
    .bloc{padding:14px 0 18px;border-bottom:1px solid #e6e0d8}.dd{display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:start}
    figure{margin:0}figure img{display:block;width:100%;border:1px solid #e6e0d8}.dd.z img{width:auto;max-width:100%;max-height:900px}figcaption{font-size:12px;color:#7a736a;margin-top:4px}.reco{color:#1c1a17}
    .pg{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-top:8px}.qq{display:grid;grid-template-columns:1fr 1fr;gap:24px}.qq h2{font-size:13.5px}
    .dd.p img{max-height:520px;object-fit:cover;object-position:top}</style>${blocs.join('')}`;
  const ctx = await b.newContext({ viewport: { width: 1400, height: 900 } }); const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(500);
  const B = await p.$$eval('.bloc', L => L.map(e => { const r = e.getBoundingClientRect(); return [Math.round(r.top + scrollY), Math.round(r.bottom + scrollY)]; }));
  const haut = await p.evaluate(() => document.documentElement.scrollHeight), MAX = 7000, pages = [];
  let debut = 0, fin = 0;
  for (const [t, bas] of B) { if (bas - debut > MAX && fin > debut) { pages.push([debut, fin]); debut = t; } fin = bas; }
  pages.push([debut, Math.max(fin, haut)]);
  const noms = pages.length === 1 ? ['planche-lotB.png'] : pages.map((x, i) => `planche-lotB-${String.fromCharCode(97 + i)}.png`);
  for (const f of fs.readdirSync(__dirname).filter(f => /^planche-lotB(-[a-z])?\.png$/.test(f))) { fs.unlinkSync(path.join(__dirname, f)); }
  for (let i = 0; i < pages.length; i++) { const [a, z] = pages[i]; await p.screenshot({ path: path.join(__dirname, noms[i]), clip: { x: 0, y: a, width: 1400, height: Math.min(z - a, MAX) }, fullPage: true }); }
  await ctx.close();
  return noms.map((n, i) => ({ fichier: n, hauteur: Math.min(pages[i][1] - pages[i][0], MAX) }));
}

module.exports = { ECRANS, ouvrir, capturer, comparer, changees, touches, FEUILLES, NOMS, OUT, catalogue, NEUTRE, vignettes, planche, ZONES, LAISSES };

if (require.main === module) {
  (async () => {
    const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
    // PLANCHE=1 : la planche seule, refaite des captures déjà dans OUT et de comparaison-lotB.json.
    if (process.env.PLANCHE) {
      const J = path.join(__dirname, 'comparaison-lotB.json'), sortie = JSON.parse(fs.readFileSync(J, 'utf8'));
      sortie.planche = await planche(b, sortie.ecrans); fs.writeFileSync(J, JSON.stringify(sortie, null, 1) + '\n');
      console.log('planche :', JSON.stringify(sortie.planche)); await b.close(); return;
    }
    const C = changees(), sels = [...new Set(C.map(c => c.selecteur))], vus = {}, res = [], err = [];
    const SEUL = process.env.SEUL ? process.env.SEUL.split(',') : null;
    for (const e of ECRANS.filter(x => !SEUL || SEUL.includes(x.nom))) {
      if (EXPLORER) {
        try {
          const p = await ouvrir(b, 'apres', e); const n = await touches(p, sels);
          console.log(e.nom.padEnd(28), sels.filter((s, i) => n[i] > 0).join(' ¦ ') || '—', p.err.length ? ' ERREURS ' + p.err.join(' | ') : '');
          await p.screenshot({ path: path.join(OUT, 'x-' + e.nom + '.png'), fullPage: !e.fenetre }); await p.context().close();
        } catch (x) { console.log(e.nom.padEnd(28), 'ÉCHEC', x.message.split('\n')[0]); }
        continue;
      }
      for (const cote of ['avant', 'apres']) {
        const p = await ouvrir(b, cote, e); await capturer(p, `${e.nom}-${cote}.png`, e);
        if (cote === 'apres') { (await touches(p, sels)).forEach((n, i) => { vus[sels[i]] = Math.max(vus[sels[i]] || 0, n); }); }
        err.push(...p.err.map(x => e.nom + ' : ' + x)); await p.context().close();
      }
      const d = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres.png`);
      res.push(Object.assign({ ecran: e.nom, vue: e.vue }, d));
      console.log(e.nom.padEnd(28), d.octets_identiques ? 'identiques à l’octet' : `${d.points} points diffèrent sur ${d.total} (écart d’un canal : ${d.ecart_max_canal} / 255 au plus ; zone ${JSON.stringify(d.zone)})`);
    }
    if (EXPLORER || SEUL) { console.log(EXPLORER ? 'exploration' : 'essai (SEUL)', ': rien d’écrit ;', err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page'); await b.close(); return; }
    const sortie = { lot: 'B', decision: '24b', avant: AVANT, site: 'site assemblé, fausse API du tournage (Magasin démo, ' + mock.DEMO.date + ') ; Rapports et Boutique au banc (magasin 3)',
      captures: '1280 × 900, échelle 2', feuilles: NOMS.map(n => n + '.css').concat(['catalogue.js (--i18)']),
      declarations_changees: C.length, changements: C, ecrans: res,
      regles_touchees: sels.map(s => ({ selecteur: s, elements_a_l_ecran: vus[s] || 0 })), erreurs_de_page: err };
    sortie.planche = await planche(b, res);
    fs.writeFileSync(path.join(__dirname, 'comparaison-lotB.json'), JSON.stringify(sortie, null, 1) + '\n');
    console.log(`règles changées à l’écran : ${sels.filter(s => vus[s] > 0).length} sur ${sels.length}`);
    console.log('planche :', JSON.stringify(sortie.planche));
    console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
    await b.close();
  })().catch(e => { console.error(e); process.exit(1); });
}
