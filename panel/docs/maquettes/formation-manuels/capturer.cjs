/* Formations et suivi : les manuels à feuilleter (05/12/2026, Sam : « rajouter dans un onglet ou une icône qui donne les
 * manuels à feuilleter », sur ?vue=formation). Captures du vrai dashboard avec la fausse API des vidéos
 * (panel/tools/videos/mock.js, « Magasin démo », données FICTIVES) ; rien ne s'écrit. AVANT : la page telle qu'elle est.
 * APRÈS : la même page, la proposition posée dans le DOM par ce script (le code du dashboard n'est pas touché).
 *   A  une icône : un bouton « Manuels à feuilleter » dans la barre du haut, qui ouvre le catalogue des manuels ;
 *   B  un onglet : « Formation » · « Manuels à feuilleter » ; l'onglet montre les six couvertures (sept dans le code :
 *      « L'équipe IA » est entrée au catalogue après la maquette).
 * Refaire (depuis la racine du dépôt) :
 *   php shared/bin/assembler_public.php /tmp/site-maquette && php -S 127.0.0.1:8099 -t /tmp/site-maquette &
 *   node panel/docs/maquettes/formation-manuels/capturer.cjs
 * Images : avant.png, apres-a.png, apres-b-formation.png, apres-b-manuels.png, planche.png.
 * Le code (05/12/2026, « B », « oui, ouvrir en lecture ») : `node …/capturer.cjs code` ouvre le vrai onglet, vérifie les
 * gestes (l'onglet, l'adresse ?fo=manuels, les liens du catalogue, le rechargement, la case « Aller à une page… », le
 * téléphone) et fait code-formation.png, code-manuels.png, code-telephone.png. Les captures d'AVANT et d'APRÈS ne se
 * refont plus telles quelles : la page a maintenant ses onglets. */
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

/* Le septième manuel (« L'équipe IA », ajouté au catalogue le 05/12/2026, après la maquette) : pas d'illustration de la
 * marque, quatre portraits d'agents. Les maquettes d'avant gardent leurs six couvertures ; le code en dessine sept. */
const ROBOTS = ['MET-23_controle-qualite_H2-content', 'MET-24_recruteur_H1-tres-content', 'MET-25_directeur-financier_H2-content', 'MET-30_acheteur_H3-neutre'];
const DU_CODE = [...MANUELS, ['equipe-ia', '#F2C9A0', '#8D1D2C', 'L’équipe IA', 'Qui fait quoi : ce que chaque agent mesure, propose et fait', null]];

/** Le code : le vrai onglet, cliqué ; chaque geste vérifié. */
async function code(b) {
  const ok = (c, m) => { if (!c) { throw new Error('KO : ' + m); } console.log('  ok', m); };
  const ouvrir = async (suite, vp) => {
    const { ctx } = await nouveauContexte(b, { viewport: vp || { width: L, height: 900 }, dsf: 1 });
    const p = await ctx.newPage(); const err = [];
    p.on('pageerror', e => err.push(e.message));
    await p.goto(BASE + '/dashboard/?shop=' + DEMO.shop + '&vue=formation' + (suite || ''), { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('.fs-tabs', { timeout: 60000 }); await p.waitForTimeout(1500);
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    return { p, err };
  };
  const onglets = p => p.$$eval('.fs-tabs .page-tabs__tab', T => T.map(t => [t.innerText.trim(), t.classList.contains('is-on')]));
  const adresse = p => new URL(p.url()).searchParams;
  const sansErreur = err => ok(!err.length, 'aucune erreur JavaScript' + (err.length ? ' : ' + err.join(' ; ') : ''));
  const tient = p => p.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);

  let { p, err } = await ouvrir('');
  await p.waitForSelector('.sf-ac table');
  ok(JSON.stringify(await onglets(p)) === JSON.stringify([['Formation', true], ['Manuels à feuilleter', false]]), 'deux onglets, « Formation » ouvert');
  ok(await p.$('.fs-acc-h') && await p.$('.sf-in'), 'l’onglet Formation est la page d’avant (le dossier, la méga-barre)');
  ok(!adresse(p).has('fo'), 'pas de ?fo= sur l’onglet Formation');
  await photo(p, 'code-formation.png', 470);
  await p.click('.fs-tabs [data-fs-onglet=manuels]'); await p.waitForTimeout(500);
  ok(JSON.stringify(await onglets(p)) === JSON.stringify([['Formation', false], ['Manuels à feuilleter', true]]), 'un clic ouvre « Manuels à feuilleter »');
  ok(adresse(p).get('fo') === 'manuels', 'l’adresse garde ?fo=manuels');
  ok(!await p.$('.fs-acc-h') && !await p.$('.sf-in'), 'l’onglet ne montre que les manuels');
  const M = await p.$$eval('.fs-man-m', X => X.map(x => {
    const c = x.querySelector('.fs-man-c'), r = c.getBoundingClientRect(), i = x.querySelector('.ill'), s = i ? getComputedStyle(i) : {};
    return { titre: x.querySelector('.t').innerText, couv: c.href, cible: c.target, h: Math.round(r.height), l: Math.round(r.width), ill: s.maskImage || s.webkitMaskImage || '',
      rob: [...x.querySelectorAll('.rob img')].map(g => { const q = g.getBoundingClientRect(); return [g.getAttribute('src'), g.complete && g.naturalWidth > 0, q.left >= r.left && q.right <= r.right && q.top >= r.top && q.bottom <= r.bottom]; }),
      liens: [...x.querySelectorAll('.fs-man-a a')].map(a => [a.innerText.trim(), a.href, a.target, a.rel]) };
  }));
  ok(M.length === 7 && M.map(m => m.titre).join(' | ') === DU_CODE.map(m => m[3]).join(' | '), 'sept couvertures, dans l’ordre du catalogue : ' + M.map(m => m.titre).join(', '));
  ok(M.every((m, i) => m.couv === BASE + '/formation/catalogue/#/m/' + DU_CODE[i][0] && m.cible === '_blank'), 'chaque couverture mène au feuilletage de son manuel, dans un autre onglet');
  ok(M.every(m => m.liens.length === 2 && m.liens[0][0] === 'Feuilleter' && m.liens[0][1] === m.couv && m.liens[1][0] === 'PDF' && m.liens[1][1] === m.couv + '/imprimer'
    && m.liens.every(l => l[2] === '_blank' && l[3] === 'noopener')), '« Feuilleter » et « PDF » sous chacune');
  ok(new Set(M.map(m => m.h)).size === 1 && new Set(M.map(m => m.l)).size === 1, 'sept couvertures de la même taille (' + M[0].l + ' × ' + M[0].h + ')');
  ok(JSON.stringify(M[6].rob.map(r => r[0])) === JSON.stringify(ROBOTS.map(r => '/trooper/metiers/trooper_M04-direction_' + r + '.svg')) && M[6].rob.every(r => r[1] && r[2]) && !M[6].ill,
    '« L’équipe IA » : quatre portraits d’agents, servis, dans la couverture');
  for (const [i, m] of MANUELS.entries()) { const r = await p.request.get(BASE + '/' + m[5]); ok(r.ok() && M[i].ill.includes(m[5]), 'l’illustration de « ' + m[3] + ' » est servie'); }
  ok((await p.request.get(BASE + '/formation/catalogue/')).ok(), 'le catalogue des manuels est servi à côté du dashboard');
  ok(await tient(p), 'rien ne déborde en largeur');
  await photo(p, 'code-manuels.png', 470);
  await p.click('.fs-tabs [data-fs-onglet=formation]'); await p.waitForTimeout(400);
  ok(await p.$('.fs-acc-h') && !adresse(p).has('fo'), 'retour à « Formation » : la page d’avant, l’adresse sans ?fo=');
  await p.click('.fs-mini'); await p.waitForTimeout(600);
  ok((await onglets(p))[0][1] && await p.$('.fs-res'), 'le dossier de formation s’ouvre sous l’onglet Formation');
  sansErreur(err); await p.context().close();

  ({ p, err } = await ouvrir('&fo=manuels'));
  ok((await onglets(p))[1][1] && (await p.$$('.fs-man-m')).length === 7, '?fo=manuels ouvre l’onglet (une page rechargée, un lien)');
  // La case « Aller à une page… » du rail trouve l'onglet, depuis une autre page.
  await p.click('#db-rail .sidebar__item[data-vue=ops]'); await p.waitForTimeout(800);
  ok(!adresse(p).has('fo'), 'une autre page : ?fo= quitte l’adresse');
  await p.fill('#db-rq', ''); await p.type('#db-rq', 'manuels', { delay: 30 }); await p.waitForTimeout(200);
  const R = await p.$$eval('#db-rail .db-rq-res .sidebar__item', X => X.map(x => x.innerText.split(/\s+/).join(' ').trim()));
  ok(R.includes('Manuels à feuilleter Formations et suivi'), 'la case « Aller à une page… » le propose : ' + R[0]);
  await p.keyboard.press('Enter'); await p.waitForSelector('.fs-man-m', { timeout: 8000 });
  ok(adresse(p).get('vue') === 'formation' && adresse(p).get('fo') === 'manuels' && (await onglets(p))[1][1], 'Entrée y mène : ?vue=formation&fo=manuels');
  sansErreur(err); await p.context().close();

  ({ p, err } = await ouvrir('&fo=manuels', { width: 390, height: 844 }));
  const T = await p.$$eval('.fs-man-c', X => X.map(x => Math.round(x.getBoundingClientRect().left)));
  ok(T.length === 7 && new Set(T).size === 2, 'au téléphone : sept couvertures sur deux colonnes');
  ok(await tient(p), 'au téléphone : rien ne déborde en largeur');
  ok(await p.$$eval('.fs-man-a .db-btn', X => X.every(x => x.getBoundingClientRect().height >= 40)), 'au téléphone : des boutons de 40 px au moins');
  sansErreur(err);
  await p.screenshot({ path: path.join(OUT, 'code-telephone.png') }); console.log('✓ code-telephone.png'); await p.context().close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--no-proxy-server'] });
  if (process.argv[2] === 'code') { await code(b); await b.close(); return; }
  const H = 470;
  let p = await page(b); await photo(p, 'avant.png', H); await p.context().close();
  p = await page(b); await poserIcone(p); await photo(p, 'apres-a.png', H); await p.context().close();
  p = await page(b); await poserOnglets(p, false); await photo(p, 'apres-b-formation.png', H); await p.context().close();
  p = await page(b); await poserOnglets(p, true); await p.waitForTimeout(600); await photo(p, 'apres-b-manuels.png', H); await p.context().close();
  await planche(b);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
