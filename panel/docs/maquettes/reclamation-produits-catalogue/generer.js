/* Maquette « Réclamation : les produits reliés par le catalogue du fournisseur » (03/12/2026).
 *
 *   node panel/docs/maquettes/reclamation-produits-catalogue/generer.js
 *
 * Le vrai dashboard (formulaire Réclamation du téléphone) sur la fausse API des vidéos (panel/tools/videos/mock.js),
 * avec deux réponses de GET /fournisseurs/reclamation-refs :
 *   avant  — les seules matières « connectées » au fournisseur (connected-materials), comme aujourd'hui ;
 *   après  — plus les matières reliées par le catalogue du fournisseur (catalog-mappings), comme le propose la correction.
 * La recherche « cinna » est tapée dans « Saisir » ; captures avant.png, apres.png et la planche côte à côte.
 * Le magasin est le magasin de démo des vidéos ; les produits sont ceux du catalogue SLFood. */
const path = require('path');
const fs = require('fs');
const os = require('os');
const { spawn, execFileSync } = require('child_process');
const { chromium } = require('playwright');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');

const ICI = __dirname;
const DEPOT = path.resolve(ICI, '../../../..');
const PORT = +(process.env.FILM_PORT || 8103);
const RECHERCHE = 'cinna';

const MOTIFS = [['size_or_weight_issue', 'Problème de taille ou de poids'], ['broken_packaging', 'Emballage endommagé'],
  ['incorrect_information', 'Informations incorrectes'], ['lack_of_conformity', 'Non-conformité avec la commande'],
  ['incorrect_quantity_of_products_in_package', 'Quantité incorrecte de produits dans l’emballage'],
  ['product_quality', 'Problème de qualité du produit'], ['other', 'Autre raison']].map(([code, nom]) => ({ code, nom }));
const mat = (id, nom, sku, prix) => ({ id: String(id), nom, sku, fournisseur: '1', idUnite: 5, unite: 'pcs', prix });
// Reliées au fournisseur par connected-materials : le formulaire les montre déjà.
const CONNECTEES = [mat(68, 'Briochette Chocolat', '1003351', 0.52), mat(557, 'Brioche tressée au chocolat (cru)', '2580029', 3.02),
  mat(549, 'Cougnou Sucre & Canelle 200 g. - Cru', '2580007', 1.48), mat(635, 'Coeur Brookie Individuel', '2580092', 1.1)];
// Reliées seulement par le catalogue du fournisseur (catalog-mappings) : absentes aujourd'hui.
const CATALOGUE = [mat(763, 'Cinnamon rolls', '2580156', 0.95), mat(661, 'Brownies - 28⌀', '2580094', 9.5),
  mat(662, 'Brookie - 28⌀', '2580095', 9.5), mat(764, 'Cougnou - Nature 400 g. - Cru', '2580087', 2.4)];

function refs(apres) {
  return {
    shopId: DEMO.shop, motifs: MOTIFS, fournisseurs: [{ id: '1', nom: 'SLFood' }],
    matieres: apres ? CONNECTEES.concat(CATALOGUE) : CONNECTEES,
    livraisons: [{ id: '901', cle: 'ORD-4-DEMO0000000001', fournisseur: '1', le: '2026-11-15', attendue: '2026-11-18', statut: 'IN_TRANSIT', source: 'en cours' }],
    codes: {}, note: 'Les livraisons listées sont celles en cours chez le fournisseur et celles déjà citées par une réclamation.',
  };
}

async function serveur(site) {
  const php = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 50; i++) {
    try { const r = await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html'); if (r.ok) { return php; } } catch (e) { /* pas encore */ }
    await new Promise(ok => setTimeout(ok, 200));
  }
  php.kill(); throw new Error('le serveur local ne répond pas sur 127.0.0.1:' + PORT);
}

async function capture(b, apres, sortie) {
  const { ctx, nonServis } = await nouveauContexte(b, { viewport: { width: 390, height: 844 }, dsf: 2 });
  await ctx.addInitScript(() => { try { localStorage.setItem('db.rcMode', 'saisie'); } catch (e) { /* sans stockage */ } });
  // Enregistrées après la fausse API : elles passent avant elle.
  await ctx.route('**/api/cockpit/fournisseurs/reclamation-refs**', r => r.fulfill({ json: refs(apres) }));
  await ctx.route('**/api/cockpit/fournisseurs/reclamations**', r => r.fulfill({ json: { lignes: [], ouvertes: 0, total: 0, montantOuvert: 0 } }));
  const p = await ctx.newPage();
  p.on('pageerror', e => console.log('ERREUR JS', e.message));
  await p.goto('http://127.0.0.1:' + PORT + '/dashboard/?shop=' + DEMO.shop + '&vue=reclamation');
  await p.waitForSelector('#rc-q', { timeout: 15000 });
  await p.fill('#rc-q', RECHERCHE);
  await p.waitForTimeout(800);
  await p.screenshot({ path: sortie });
  console.log('capture :', path.relative(DEPOT, sortie));
  if (nonServis.size) { console.log('non servis :', [...nonServis].join(', ')); }
  await ctx.close();
}

async function planche(b) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px;background:#f4f1ec;font:15px/1.4 system-ui,sans-serif;color:#2b2b2b}
    h1{font-size:19px;margin:0 0 4px}p{margin:0 0 20px;color:#555}
    .l{display:flex;gap:28px}.c{width:390px}.c b{display:block;margin-bottom:8px;font-size:15px}
    .c img{width:390px;border:1px solid #d8d2c8;border-radius:6px;background:#fff}.c small{display:block;margin-top:8px;color:#555}</style>
    <h1>Réclamation au téléphone : chercher « ${RECHERCHE} »</h1>
    <p>Magasin de démo · le même formulaire, seule change la liste des produits que le serveur rend.</p>
    <div class="l"><div class="c"><b>Avant</b><img src="${img('avant.png')}"><small>Seuls les produits « connectés » au fournisseur : le Cinnamon rolls (SKU 2580156), les tartes 28 Ø, les Brownies… n’y sont pas.</small></div>
    <div class="c"><b>Après</b><img src="${img('apres.png')}"><small>Plus les produits reliés par le catalogue du fournisseur : le Cinnamon rolls se trouve, avec son SKU.</small></div></div>`;
  const ctx = await b.newContext({ viewport: { width: 870, height: 600 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html);
  await p.screenshot({ path: path.join(ICI, 'planche.png'), fullPage: true });
  await ctx.close();
  console.log('planche :', path.relative(DEPOT, path.join(ICI, 'planche.png')));
}

(async () => {
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'maquette-rc-'));
  execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const php = await serveur(site);
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  try {
    await capture(b, false, path.join(ICI, 'avant.png'));
    await capture(b, true, path.join(ICI, 'apres.png'));
    await planche(b);
  } finally {
    await b.close();
    php.kill();
    fs.rmSync(site, { recursive: true, force: true });
  }
})().catch(e => { console.error(e); process.exit(1); });
