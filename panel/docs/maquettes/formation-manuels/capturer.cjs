/* Formations et suivi : les manuels à feuilleter (05/12/2026, Sam : « rajouter dans un onglet ou une icône qui donne les
 * manuels à feuilleter », sur ?vue=formation). Captures du vrai dashboard avec la fausse API des vidéos
 * (panel/tools/videos/mock.js, « Magasin démo », données FICTIVES) ; rien ne s'écrit. AVANT : la page telle qu'elle est.
 * APRÈS : la même page, la proposition posée dans le DOM par ce script (le code du dashboard n'est pas touché).
 *   A  une icône : un bouton « Manuels à feuilleter » dans la barre du haut, qui ouvre le catalogue des manuels ;
 *   B  un onglet : « Formation » · « Manuels à feuilleter » ; l'onglet montre les six couvertures.
 * Refaire (depuis la racine du dépôt) :
 *   php shared/bin/assembler_public.php /tmp/site-maquette && php -S 127.0.0.1:8099 -t /tmp/site-maquette &
 *   node panel/docs/maquettes/formation-manuels/capturer.cjs
 * Images : avant.png, apres-a.png, apres-b-formation.png, apres-b-manuels.png, planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const L = 1440, RAIL = 246;

/* Les six manuels du catalogue (formation/public/formation/catalogue/catalogue.js, MANUELS et ILLUS) : mêmes titres,
 * mêmes couleurs de couverture, mêmes illustrations de la marque. */
const MANUELS = [
  ['operatoire', '#8D1D2C', '#F5EFE4', 'Manuel opératoire', 'Le pourquoi : les articles, partie par partie', 'tablette/img/p/croissant.png'],
  ['standards', '#222222', '#F5EFE4', 'Standards (SOP)', 'Le comment : les gestes, étape par étape', 'tablette/img/p/bread-1.png'],
  ['checklists', '#78554B', '#F5EFE4', 'Checklists', 'Le quand : ce qu’on contrôle, et à quel moment', 'tablette/img/p/sweet-tart-small.png'],
  ['reseau', '#F2C9A0', '#222222', 'Manuel du réseau', 'Le classeur : les domaines et les postes', 'assets/img/newsletter/cake.png'],
  ['preouverture', '#EAE4DC', '#222222', 'Pré-ouverture', 'Le compte à rebours : de J-90 à l’ouverture', 'tablette/img/p/rolls.png'],
  ['fiches', '#F5EFE4', '#8D1D2C', 'Fiches techniques', 'Les recettes : une fiche par produit', 'tablette/img/p/sandwiches.png'],
];
const LIVRE = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2zM22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z"/></svg>';
const CSS = `
  .fm-man{display:inline-flex;align-items:center;gap:8px;height:42px;margin-right:auto;padding:0 14px;font-size:12.5px}
  .fm-man svg{color:var(--accent,#8D1D2C)}
  .fm-tabs{margin:0 0 14px}
  .fm-tabs .page-tabs__tab{display:inline-flex;align-items:center;gap:7px}
  .fm-grille{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:16px}
  .fm-m{display:flex;flex-direction:column;gap:9px;min-width:0}
  .fm-couv{height:250px;border-radius:8px;padding:14px;display:flex;flex-direction:column;justify-content:space-between;border:1px solid rgba(0,0,0,.07);text-align:left;font:inherit;cursor:pointer}
  .fm-couv .n{font-size:10px;letter-spacing:.09em;text-transform:uppercase;opacity:.85}
  .fm-couv .ill{display:block;width:104px;height:92px;align-self:center;background-color:currentColor;-webkit-mask-size:contain;mask-size:contain;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center}
  .fm-couv .t{display:block;font-size:17px;line-height:1.2}
  .fm-couv .s{display:block;font-size:11px;opacity:.9;margin-top:5px;line-height:1.35}
  .fm-act{display:flex;gap:6px}
  .fm-act .db-btn{flex:1 1 0;height:34px;text-align:center}
  .fm-act .db-btn.p{flex-grow:1.8;background:var(--accent,#8D1D2C);border-color:var(--accent,#8D1D2C);color:#fff}`;

async function page(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: L, height: 900 }, dsf: 1 });
  const p = await ctx.newPage();
  await p.goto(BASE + '/dashboard/?shop=' + DEMO.shop + '&vue=formation', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.fs-acc-h', { timeout: 60000 }); await p.waitForSelector('.sf-ac table', { timeout: 60000 }); await p.waitForTimeout(1500);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' + CSS });
  return p;
}
const photo = (p, nom, h) => p.screenshot({ path: path.join(OUT, nom), clip: { x: RAIL, y: 0, width: L - RAIL, height: h } }).then(() => console.log('✓', nom));

/** A : le bouton, à gauche de la barre du haut de la page. */
const poserIcone = p => p.evaluate(ico => {
  const h = document.querySelector('.fs-acc-h'), b = document.createElement('button');
  b.type = 'button'; b.className = 'db-btn fs-abr fm-man'; b.innerHTML = ico + 'Manuels à feuilleter';
  h.insertBefore(b, h.firstChild);
}, LIVRE);

/** B : les deux onglets de page (DESIGN_SYSTEM §7.7) ; `manuels` : l'onglet ouvert, les six couvertures. */
const poserOnglets = (p, manuels) => p.evaluate(([M, ico, manuels]) => {
  const r = document.querySelector('.fs-racine'), nav = document.createElement('nav');
  nav.className = 'page-tabs fm-tabs'; nav.setAttribute('aria-label', 'Formations et suivi');
  nav.innerHTML = `<button type="button" class="page-tabs__tab${manuels ? '' : ' is-on'}">Formation</button><button type="button" class="page-tabs__tab${manuels ? ' is-on' : ''}">${ico}Manuels à feuilleter</button>`;
  if (!manuels) { r.insertBefore(nav, r.firstChild); return; }
  r.innerHTML = '';
  r.appendChild(nav);
  const g = document.createElement('div'); g.className = 'fm-grille';
  g.innerHTML = M.map(([, fond, encre, titre, sous, ill]) => `<div class="fm-m"><button type="button" class="fm-couv" style="background:${fond};color:${encre}">
      <span class="n">Manuel</span><span class="ill" style="-webkit-mask-image:url(../${ill});mask-image:url(../${ill})"></span>
      <span><span class="t">${titre}</span><span class="s">${sous}</span></span></button>
    <div class="fm-act"><button type="button" class="db-btn p">Feuilleter</button><button type="button" class="db-btn">PDF</button></div></div>`).join('');
  r.appendChild(g);
}, [MANUELS, LIVRE, manuels]);

async function planche(b) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const C = [['avant.png', 'Avant', 'la page telle qu’elle est : aucune entrée directe vers les manuels'],
    ['apres-a.png', 'Après · A, une icône', 'un bouton « Manuels à feuilleter » en haut à gauche ; un clic ouvre le catalogue des manuels'],
    ['apres-b-formation.png', 'Après · B, un onglet (au repos)', 'deux onglets en tête de page ; « Formation » est la page d’aujourd’hui'],
    ['apres-b-manuels.png', 'Après · B, l’onglet ouvert', 'les six manuels, leur couverture ; « Feuilleter » ouvre le manuel page par page, « PDF » l’enregistre']];
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px}
    .r{display:grid;grid-template-columns:1fr 1fr;gap:26px} .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13px;margin:0 0 8px}
    img{display:block;width:100%;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>Formations et suivi : les manuels à feuilleter</h1><p class="q">Deux façons d’y mener : une icône (A) ou un onglet (B). Données fictives (« Magasin démo »).</p>
    <div class="r">${C.map(c => `<div><p class="t">${c[1]}</p><p class="s">${c[2]}</p><img src="${img(c[0])}"></div>`).join('')}</div>`;
  const ctx = await b.newContext({ viewport: { width: 2000, height: 400 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche.png'); await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--no-proxy-server'] });
  const H = 470;
  let p = await page(b); await photo(p, 'avant.png', H); await p.context().close();
  p = await page(b); await poserIcone(p); await photo(p, 'apres-a.png', H); await p.context().close();
  p = await page(b); await poserOnglets(p, false); await photo(p, 'apres-b-formation.png', H); await p.context().close();
  p = await page(b); await poserOnglets(p, true); await p.waitForTimeout(600); await photo(p, 'apres-b-manuels.png', H); await p.context().close();
  await planche(b);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
