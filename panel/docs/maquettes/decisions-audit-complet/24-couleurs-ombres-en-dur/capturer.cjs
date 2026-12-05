/* Décision 24 de l'audit complet du 05/12/2026 (part 9, D13) : les couleurs et les ombres en dur de dashboard.css.
 * Sam : « oui : un lot à part, page par page, captures avant / après ». La première page proposée : Vendre › Produits.
 *
 * L'avant est le dashboard d'aujourd'hui. L'après est le MÊME dashboard, où Playwright sert à la page (`route`) :
 *   - dashboard.css réécrit à la volée d'après le relevé (relever.cjs) : pour la page choisie, chaque couleur de classe a
 *     (égale à un jeton) devient `var(--jeton)`, chaque repli de variable jamais utilisé est retiré, chaque couleur dérivée
 *     du design system (classe c) devient son jeton de teinte ;
 *   - global.css avec les jetons de teinte proposés en plus (TEINTES).
 * Aucun fichier du dépôt n'est touché. Les deux captures sont comparées point par point : 0 point différent attendu.
 * Le détail « b » : la recherche du rail (bloc commun, sur le même écran), où deux couleurs très proches d'un jeton
 * (ΔE 0,7 et 1,7) passent au jeton ; avant et après agrandis 2,4 fois, et le compte des points qui changent.
 *
 * Données : la fausse API du tournage (panel/tools/videos/mock.js, « Magasin démo », date figée au 19/11/2026), toutes
 * fictives. Rien ne sort de 127.0.0.1 ; le site ne sert que les fichiers.
 *   $SCR/outils/demarrer.sh <arbre> <nom> <port banc> <port site>     (le site assemblé, proxies morts)
 *   SITE=http://127.0.0.1:8780 node panel/docs/maquettes/decisions-audit-complet/24-couleurs-ombres-en-dur/capturer.cjs
 * Le voile de la fenêtre d'une catégorie, seule valeur de la page dont le passage au système se verrait, est montré à part.
 * Images : produits-avant.png, produits-apres.png, categorie-avant.png, categorie-apres.png, voile-avant.png,
 * voile-propose.png, detail-b-avant.png, detail-b-apres.png, nuancier-b.png, planche.png ; les mesures dans comparaison.json. */
'use strict';
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const { relever, interdites, RACINE, DERIVEES } = require('./relever.cjs');
const { couleurs, deltaE, enHex } = require('./css.cjs');
const mock = require(path.join(RACINE, 'panel/tools/videos/mock.js'));
const OUT = __dirname, SITE = process.env.SITE || 'http://127.0.0.1:8780';
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(SITE)) { throw new Error('le site sur 127.0.0.1'); }
const PAGE = 'Produits';
/* Les jetons proposés, ajoutés à global.css pour l'après (après --stop-soft). Mêmes valeurs que le design system §3 et §7.6. */
let TEINTES = DERIVEES.map(d => [d.teinte, d.rgba[3] === 1 ? enHex(d.rgba).toLowerCase() : `rgba(${d.rgba.slice(0, 3).join(', ')}, ${d.rgba[3]})`, d.role])
  .concat([['--shadow-seg', '0 1px 2px rgba(0, 0, 0, 0.08)', 'l’onglet choisi d’un sélecteur segmenté']]);   // réduits, plus bas, à ceux que dashboard.css emploie
const esc = x => String(x).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const nfr = n => new Intl.NumberFormat('fr-BE').format(n).replace(/[  ]/g, ' ');

/** dashboard.css réécrit : les remplacements choisis, posés de la fin vers le début (les places ne bougent pas). */
function reecrire(css, L) {
  let t = css; const faits = [];
  L.slice().sort((x, y) => y.debut - x.debut).forEach(r => { if (t.slice(r.debut, r.fin) !== css.slice(r.debut, r.fin)) { throw new Error('remplacements qui se chevauchent'); } t = t.slice(0, r.debut) + r.texte + t.slice(r.fin); faits.push(r); });
  return t;
}
/** Les remplacements d'un lot : ceux des pages données, des classes données. `mix` : les autres transparences d'un jeton en color-mix. */
function lot(R, o) {
  const L = [];
  for (const c of R.C) {
    if (!o.pages.includes(c.page)) { continue; }
    if (c._remp && ((c.classe === 'a' && o.a) || (c.classe === 'b' && o.b) || (c.classe === 'c' && c.derivee && o.c))) { L.push(Object.assign({ c }, c._remp)); }
    else if (c._mix && o.mix) { L.push(Object.assign({ c }, c._mix)); }
  }
  if (o.ombres) { for (const om of R.O) { if (o.pages.includes(om.page) && om._remp) { L.push(Object.assign({ om }, om._remp)); } } }
  return L;
}

/** Le dashboard au site assemblé, la fausse API du tournage. `apres` : { css } sert dashboard.css réécrit et global.css avec les teintes. */
async function ouvrir(b, apres) {
  const { ctx } = await mock.nouveauContexte(b, { viewport: { width: 1280, height: 900 }, dsf: 2, ctx: { serviceWorkers: 'block' } });
  await ctx.addInitScript(() => { localStorage.setItem('db.tutoVu', '1'); });
  // Rien hors de 127.0.0.1 (posée après la fausse API : Playwright essaie la dernière route d'abord, puis redescend).
  await ctx.route('**/*', r => { const u = r.request().url(); return /^http:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  const servi = {};
  if (apres) {
    await ctx.route('**/dashboard/dashboard.css*', async r => { const rep = await r.fetch(), t = await rep.text(); if (t !== apres.origine) { throw new Error('dashboard.css servi ≠ dashboard.css du dépôt'); } servi.dashboard = true; return r.fulfill({ response: rep, body: apres.css }); });
    await ctx.route('**/assets/ds/global.css*', async r => {
      const rep = await r.fetch(), t = await rep.text(), ajout = TEINTES.map(([n, v, role]) => `  ${n}: ${v};   /* ${role} */\n`).join('');
      const t2 = t.replace(/(\n\s*--stop-soft:[^\n]*\n)/, '$1' + ajout); if (t2 === t) { throw new Error('--stop-soft introuvable dans global.css'); }
      servi.global = true; return r.fulfill({ response: rep, body: t2 });
    });
  }
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message)); p.servi = servi;
  await p.goto(`${SITE}/dashboard/?shop=${mock.DEMO.shop}&vue=produits&date=${mock.DEMO.date}`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.pd-tuiles [data-pdg]', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; } *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(900);
  return p;
}
const boite = (p, sel, marge = 0) => p.evaluate(([s, m]) => { const r = document.querySelector(s).getBoundingClientRect(); return { x: Math.max(0, Math.round(r.left + scrollX) - m), y: Math.max(0, Math.round(r.top + scrollY) - m), width: Math.round(r.width) + 2 * m, height: Math.round(r.height) + 2 * m }; }, [sel, marge]);
/** Combien d'éléments de l'écran reçoivent une règle (les états :hover, :focus… retirés du sélecteur). */
const touches = (p, sels) => p.evaluate(L => L.map(s => { if (s === ':root') { return 1; } try { return document.querySelectorAll(s.replace(/::?[a-z-]+(\([^)]*\))?/gi, m => /^:(hover|focus|focus-visible|focus-within|active|:before|:after|:placeholder|before|after)/i.test(m) ? '' : m)).length; } catch (e) { return -1; } }), sels);

/** Les trois états de la page : l'ouverture, la fenêtre d'une catégorie (un produit déplié), la recherche du rail. */
async function photos(p, suf, sels) {
  const vus = {};
  const noter = async () => { (await touches(p, sels)).forEach((n, i) => { vus[sels[i]] = Math.max(vus[sels[i]] || 0, n); }); };
  await p.mouse.move(700, 4); await noter();
  const cadre = await p.evaluate(() => { const d = document.querySelector('#dash').getBoundingClientRect(); let bas = 0; document.querySelectorAll('#dash > *').forEach(e => { bas = Math.max(bas, e.getBoundingClientRect().bottom); }); return { x: Math.round(d.left + scrollX), y: Math.round(d.top + scrollY), width: Math.round(d.width), height: Math.round(bas - d.top) + 16 }; });
  await p.screenshot({ path: path.join(OUT, 'produits-' + suf + '.png'), clip: cadre, fullPage: true }); console.log('✓ produits-' + suf);
  // La recherche du rail (bloc commun) : « pro » trouve des pages, la première est surlignée.
  await p.fill('.db-rq input', 'pro'); await p.waitForSelector('.db-rq-res .sidebar__item.rq-1'); await p.evaluate(() => document.activeElement && document.activeElement.blur()); await p.mouse.move(700, 4); await p.waitForTimeout(300);
  const rq = await p.evaluate(() => { const a = document.querySelector('.db-rq').getBoundingClientRect(), z = document.querySelector('.db-rq-res .sidebar__item.rq-1').getBoundingClientRect(); return { x: Math.round(a.left) - 6, y: Math.round(a.top) - 6, width: Math.round(a.width) + 12, height: Math.round(z.bottom - a.top) + 14 }; });
  await p.screenshot({ path: path.join(OUT, 'rail-' + suf + '.png'), clip: rq }); console.log('✓ rail-' + suf);
  const couleursRail = await p.evaluate(() => ({ bordure: getComputedStyle(document.querySelector('.db-rq input')).borderTopColor, fond: getComputedStyle(document.querySelector('.db-rq-res .sidebar__item.rq-1')).backgroundColor }));
  await p.fill('.db-rq input', ''); await p.waitForTimeout(200);
  // La fenêtre de la première catégorie, son premier produit déplié.
  await p.click('.pd-tuiles [data-pdg]'); await p.waitForSelector('#db-pd .pd-prods [data-pdp]'); await p.click('#db-pd .pd-prods [data-pdp]'); await p.waitForSelector('#db-pd .pd-ddb');
  await p.evaluate(() => document.activeElement && document.activeElement.blur()); await p.mouse.move(4, 4); await p.waitForTimeout(500); await noter();
  await p.screenshot({ path: path.join(OUT, 'categorie-' + suf + '.png'), clip: await boite(p, '#db-pd .fi-modale', 14) }); console.log('✓ categorie-' + suf);
  // Le voile : le coin haut gauche de l'écran, la page sous le voile et le bord de la fenêtre.
  await p.screenshot({ path: path.join(OUT, 'voile-' + suf + '.png'), clip: { x: 0, y: 0, width: 560, height: 300 } }); console.log('✓ voile-' + suf);
  const voile = await p.evaluate(() => getComputedStyle(document.querySelector('#db-pd .fi-voile')).backgroundColor);
  return { vus, couleursRail, voile };
}

/** Deux PNG comparés point par point (décodés dans une page) : les points qui diffèrent, le plus grand écart d'un canal. */
async function comparer(b, f1, f2) {
  const a = fs.readFileSync(path.join(OUT, f1)), c = fs.readFileSync(path.join(OUT, f2));
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const r = await p.evaluate(async ([x, y]) => {
    const lire = async u => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return g.getImageData(0, 0, i.width, i.height); };
    const A = await lire(x), B = await lire(y); if (A.width !== B.width || A.height !== B.height) { return { points: -1, total: 0, largeur: [A.width, B.width], hauteur: [A.height, B.height] }; }
    let d = 0, max = 0; for (let i = 0; i < A.data.length; i += 4) { const m = Math.max(Math.abs(A.data[i] - B.data[i]), Math.abs(A.data[i + 1] - B.data[i + 1]), Math.abs(A.data[i + 2] - B.data[i + 2]), Math.abs(A.data[i + 3] - B.data[i + 3])); if (m) { d++; if (m > max) { max = m; } } }
    return { points: d, total: A.width * A.height, ecart_max_canal: max };
  }, ['data:image/png;base64,' + a.toString('base64'), 'data:image/png;base64,' + c.toString('base64')]);
  await ctx.close();
  return Object.assign(r, { octets_identiques: a.equals(c) });
}
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
async function rendre(b, html, sortie, largeur) {
  const ctx = await b.newContext({ viewport: { width: largeur || 400, height: 300 }, deviceScaleFactor: 2 }); const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie); await ctx.close();
}
/** Le détail agrandi : la capture du rail montrée 2,4 fois plus grande, avec les deux valeurs en légende. */
async function detail(b, source, sortie, lignes) {
  await rendre(b, `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:13px/1.45 system-ui,sans-serif;color:#2b2b2b;width:560px}
    img{display:block;width:560px;border-bottom:1px solid #ddd6cc} p{margin:8px 12px} code{font:12px ui-monospace,Menlo,Consolas,monospace}
    i{display:inline-block;width:44px;height:16px;vertical-align:-3px;border:1px solid #bbb;margin-right:8px}</style>
    <img src="${img(source)}">${lignes.map(l => `<p><i style="background:${l.c}"></i>${esc(l.t)} <code>${esc(l.v)}</code></p>`).join('')}`, sortie, 560);
}
/** Le nuancier : les valeurs b les plus fréquentes face à leur jeton (ce n'est pas un écran : deux aplats côte à côte). */
async function nuancier(b, V) {
  await rendre(b, `<!doctype html><meta charset="utf-8"><style>body{margin:0;padding:18px 20px;background:#fff;font:13px/1.4 system-ui,sans-serif;color:#2b2b2b;width:680px}
    h2{font-size:15px;margin:0 0 4px;font-weight:650} .q{color:#666;margin:0 0 14px} table{border-collapse:collapse;width:100%} td{padding:5px 8px 5px 0;vertical-align:middle;white-space:nowrap}
    .a{width:200px;height:34px;display:flex} .a i{flex:1} code{font:12px ui-monospace,Menlo,Consolas,monospace} th{font-weight:400;color:#666;text-align:left;padding:0 8px 6px 0;font-size:12px}</style>
    <h2>Classe b : la valeur en dur (à gauche) face à son jeton (à droite)</h2><p class="q">Les ${V.length} valeurs les plus fréquentes, sans filet entre les deux aplats : si la jointure ne se voit pas, le remplacement ne se verra pas.</p>
    <table><tr><th></th><th>en dur</th><th>jeton</th><th>ΔE 2000</th><th>écart R / V / B</th><th>fois</th></tr>
    ${V.map(v => `<tr><td><div class="a"><i style="background:${v.valeur}"></i><i style="background:${v.hexJeton}"></i></div></td><td><code>${v.valeur}</code></td><td><code>${v.jeton}</code></td><td>${String(v.deltaE).replace('.', ',')}</td><td>${v.ecart}</td><td>${v.fois}</td></tr>`).join('')}</table>`, 'nuancier-b.png', 720);
}
/** La planche : un titre court, une phrase, puis une ligne par écran (avant à gauche, après à droite). */
async function planche(b, r) {
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:24px 26px 28px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 20px;font-size:15px;max-width:${r.largeur * 2 + 22}px}
    .r{display:flex;gap:22px;margin-bottom:24px;align-items:flex-start} .c{flex:0 0 auto;width:${r.largeur}px}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:38px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${esc(r.titre)}</h1><p class="q">${esc(r.question)}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${esc(c.t)}</p><p class="s">${esc(c.s || '')}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  await rendre(b, html, 'planche.png');
}

(async () => {
  const R = relever(), css = R.css;
  TEINTES = TEINTES.filter(([n]) => n === '--shadow-seg' || R.C.some(c => c.teinte === n));
  // 1. Le lot de la page : a (jetons égaux, replis retirés) + c dérivées du design system (jetons de teinte). Rien d'autre.
  const L = lot(R, { pages: [PAGE], a: true, c: true, ombres: true }), apres = reecrire(css, L);
  const dePage = R.C.filter(c => c.page === PAGE && c.classe !== 'blanc'), laisses = dePage.filter(c => !L.some(x => x.c === c));
  const sels = [...new Set(L.map(x => (x.c || x.om).selecteur))];
  console.log(`${PAGE} : ${dePage.length} couleurs en dur ; ${L.length} réécrites (${L.filter(x => x.c.classe === 'a').length} a, ${L.filter(x => x.c.classe === 'c').length} c dérivées), ${laisses.length} laissées (c : ${laisses.filter(c => !c.baseProche).length} autres transparences d'un jeton, ${laisses.filter(c => c.baseProche).length} voile à trancher)`);
  // Le garde-fou des pages faites, essayé sur la feuille de l'après : plus aucune couleur en dur de trop dans la page.
  const reste = interdites(relever(apres), [PAGE]), avantGarde = interdites(R, [PAGE]).length;
  if (reste.length) { throw new Error('la feuille de l’après garde des couleurs en dur de trop : ' + reste.map(c => c.ligne + ' ' + c.valeur).join(', ')); }
  console.log(`garde-fou (relever.cjs --faites ${PAGE}) : ${avantGarde} couleurs de trop aujourd'hui, 0 sur la feuille de l'après`);
  // 2. Le détail b : les deux couleurs de la recherche du rail (bloc commun) à ΔE ≤ 2 d'un jeton.
  //    Avec lui, la valeur de la page qui reste à trancher : le voile de la fenêtre, presque celui du design system.
  const B = R.C.filter(c => c.classe === 'b' && /^\.db-rq/.test(c.selecteur) && c._remp), V = R.C.filter(c => c.page === PAGE && /\.fi-voile/.test(c.selecteur));
  if (V.length !== 1 || B.length !== 2) { throw new Error('le voile ou les deux couleurs du rail ne sont plus là'); }
  const apresB = reecrire(css, B.map(c => Object.assign({ c }, c._remp)).concat(V.map(c => Object.assign({ c }, c._pos, { texte: 'var(--veil)' }))));
  // 3. L'essai color-mix : les transparences laissées, écrites en color-mix du jeton (pour mesure seulement).
  const M = lot(R, { pages: [PAGE], a: true, c: true, mix: true, ombres: true }), apresMix = reecrire(css, M);

  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [];
  let p = await ouvrir(b, null); const A = await photos(p, 'avant', sels); err.push(...p.err); await p.context().close();
  p = await ouvrir(b, { css: apres, origine: css }); const Z = await photos(p, 'apres', sels);
  const jetonsServis = await p.evaluate(L2 => L2.map(n => [n, getComputedStyle(document.documentElement).getPropertyValue(n).trim()]), TEINTES.map(t => t[0]));
  if (!p.servi.dashboard || !p.servi.global || jetonsServis.some(x => !x[1])) { throw new Error('la page de l’après n’a pas reçu les feuilles réécrites'); }
  err.push(...p.err); await p.context().close();
  const d1 = await comparer(b, 'produits-avant.png', 'produits-apres.png'), d2 = await comparer(b, 'categorie-avant.png', 'categorie-apres.png'), d0 = await comparer(b, 'rail-avant.png', 'rail-apres.png');
  // Le détail b : une troisième page, où seules les deux couleurs du rail changent.
  fs.renameSync(path.join(OUT, 'rail-apres.png'), path.join(OUT, 'rail-apres-lot.png'));
  p = await ouvrir(b, { css: apresB, origine: css }); const ZB = await photos(p, 'b', []); err.push(...p.err); await p.context().close();
  fs.renameSync(path.join(OUT, 'rail-b.png'), path.join(OUT, 'rail-apres.png'));
  fs.renameSync(path.join(OUT, 'voile-b.png'), path.join(OUT, 'voile-propose.png'));
  const d3 = await comparer(b, 'rail-avant.png', 'rail-apres.png'), d4 = await comparer(b, 'voile-avant.png', 'voile-propose.png'), d5 = await comparer(b, 'voile-avant.png', 'voile-apres.png');
  // L'essai color-mix.
  p = await ouvrir(b, { css: apresMix, origine: css }); await photos(p, 'mix', []); err.push(...p.err); await p.context().close();
  const m1 = await comparer(b, 'produits-avant.png', 'produits-mix.png'), m2 = await comparer(b, 'categorie-avant.png', 'categorie-mix.png');
  ['produits-b.png', 'categorie-b.png', 'produits-mix.png', 'categorie-mix.png', 'rail-mix.png', 'rail-apres-lot.png', 'voile-mix.png', 'voile-apres.png'].forEach(f => fs.rmSync(path.join(OUT, f), { force: true }));

  const dire = d => d.points === 0 ? `0 point différent sur ${nfr(d.total)}${d.octets_identiques ? ' (fichiers identiques à l’octet)' : ''}` : d.points < 0 ? 'tailles différentes' : `${nfr(d.points)} points diffèrent sur ${nfr(d.total)} (écart d’un canal : ${d.ecart_max_canal} / 255 au plus)`;
  console.log('Produits :', dire(d1), '| fenêtre d’une catégorie :', dire(d2), '| rail, lot de la page :', dire(d0));
  console.log('détail b (rail) :', dire(d3), JSON.stringify(A.couleursRail), '→', JSON.stringify(ZB.couleursRail));
  console.log('voile de la fenêtre :', dire(d4), A.voile, '→', ZB.voile, '| dans le lot a / c :', dire(d5));
  console.log('essai color-mix :', dire(m1), '|', dire(m2));
  const appliquees = sels.filter(s => (Z.vus[s] || 0) > 0), absentes = sels.filter(s => !(Z.vus[s] > 0));
  console.log(`règles réécrites qui touchent un élément de l'écran : ${appliquees.length} sur ${sels.length} ; sans élément : ${absentes.join(' | ') || 'aucune'}`);
  if (d1.points !== 0 || d2.points !== 0 || d0.points !== 0 || d5.points !== 0) { throw new Error('le lot a / c de ' + PAGE + ' change le rendu'); }

  // Le détail agrandi et le nuancier.
  const bB = B.find(c => c.propriete === 'border'), bF = B.find(c => c.propriete === 'background');
  await detail(b, 'rail-avant.png', 'detail-b-avant.png', [{ c: enHex(bB.rgba), t: 'bordure du champ', v: bB.valeur }, { c: enHex(bF.rgba), t: 'fond de la ligne trouvée', v: bF.valeur }]);
  const hexJ = n => enHex(R.JT.J.find(j => j.nom === n).rgba);
  await detail(b, 'rail-apres.png', 'detail-b-apres.png', [{ c: hexJ(bB.jeton), t: 'bordure du champ', v: `var(${bB.jeton}) = ${hexJ(bB.jeton)} · ΔE ${String(bB.deltaE).replace('.', ',')}` }, { c: hexJ(bF.jeton), t: 'fond de la ligne trouvée', v: `var(${bF.jeton}) = ${hexJ(bF.jeton)} · ΔE ${String(bF.deltaE).replace('.', ',')}` }]);
  const parV = {}; R.C.filter(c => c.classe === 'b').forEach(c => { const k = enHex(c.rgba); (parV[k] = parV[k] || { valeur: k, jeton: c.jeton, hexJeton: hexJ(c.jeton), deltaE: c.deltaE, ecart: c.ecart, fois: 0 }).fois++; });
  const tri = Object.values(parV).sort((x, y) => y.fois - x.fois);
  await nuancier(b, tri.slice(0, 8).sort((x, y) => x.deltaE - y.deltaE));
  ['rail-avant.png', 'rail-apres.png'].forEach(f => fs.rmSync(path.join(OUT, f), { force: true }));   // gardées dans detail-b-*.png

  const mesures = { page: PAGE, site: 'site assemblé, fausse API du tournage (Magasin démo, ' + mock.DEMO.date + ')', couleurs_de_la_page: dePage.length,
    reecrites: L.map(x => ({ ligne: x.c.ligne, selecteur: x.c.selecteur, propriete: x.c.propriete, avant: x.c.valeur, apres: x.c.repli_de ? `var(${x.c.repli_de}) sans repli` : x.c.propose, classe: x.c.classe, elements_a_l_ecran: Z.vus[x.c.selecteur] || 0 })),
    laissees: laisses.map(c => ({ ligne: c.ligne, selecteur: c.selecteur, propriete: c.propriete, valeur: c.valeur, classe: c.classe, base: c.base, color_mix_possible: c.mix })),
    jetons_ajoutes_a_global_css: jetonsServis.map(([n, v]) => ({ nom: n, valeur: v })),
    comparaison: { produits: d1, fenetre_categorie: d2, rail_lot_de_la_page: d0 },
    voile_a_trancher: { ligne: V[0].ligne, selecteur: V[0].selecteur, avant: V[0].valeur, propose: 'var(--veil) = rgba(24, 18, 20, 0.42), le voile du design system (§3)', calcule_avant: A.voile, calcule_apres: ZB.voile, comparaison: d4 },
    detail_b: { ou: 'la recherche du rail (bloc commun)', reecrites: B.map(c => ({ ligne: c.ligne, selecteur: c.selecteur, propriete: c.propriete, avant: c.valeur, apres: c.propose, deltaE: c.deltaE, ecart: c.ecart })), calcule_avant: A.couleursRail, calcule_apres: ZB.couleursRail, comparaison: d3 },
    garde_fou: { aujourd_hui: avantGarde, sur_la_feuille_de_l_apres: reste.length },
    essai_color_mix: { reecrites_en_plus: M.length - L.length, produits: m1, fenetre_categorie: m2 },
    regles_sans_element_a_l_ecran: absentes, erreurs_de_page: err };
  fs.writeFileSync(path.join(OUT, 'comparaison.json'), JSON.stringify(mesures, null, 1) + '\n');

  const W = 600;
  await planche(b, {
    titre: '24 · Couleurs en dur de dashboard.css : Produits d’abord',
    question: `Vendre › Produits : ${dePage.length} couleurs en dur. ${L.length} passent au jeton sans rien changer à l’écran (${L.filter(x => x.c.classe === 'a').length} égales à un jeton, ${L.filter(x => x.c.classe === 'c').length} teintes du design system). ${laisses.length - 1} transparences d’un jeton restent écrites. Une reste à trancher : le voile.`,
    largeur: W,
    lignes: [
      [{ t: 'Aujourd’hui · Produits', s: 'le code d’aujourd’hui', f: 'produits-avant.png' }, { t: 'Proposé · Produits', s: 'les jetons servis à la page : ' + dire(d1), f: 'produits-apres.png' }],
      [{ t: 'Aujourd’hui · une catégorie', s: 'la fenêtre, un produit déplié', f: 'categorie-avant.png' }, { t: 'Proposé · une catégorie', s: dire(d2), f: 'categorie-apres.png' }],
      [{ t: 'Aujourd’hui · le voile', s: 'derrière la fenêtre : ' + V[0].valeur, f: 'voile-avant.png' }, { t: 'À trancher · le voile du design system', s: 'rgba(24,18,20,.42) : un peu plus clair, ' + dire(d4), f: 'voile-propose.png' }],
      [{ t: 'Aujourd’hui · un « presque jeton »', s: 'la recherche du rail (bloc commun), agrandie 2,4 fois', f: 'detail-b-avant.png' }, { t: 'Proposé · au jeton', s: dire(d3), f: 'detail-b-apres.png' }],
    ],
  });
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
