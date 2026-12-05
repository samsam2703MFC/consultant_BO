/* Décision 26 de l'audit complet du 05/12/2026 (part 9, D10) : l'encre crème des couvertures, #F5EFE4, écrite en dur.
 * Décidé : un jeton. Le rendu ne change pas : l'avant / après est la liste des occurrences (relevée dans le dépôt par ce
 * script) et deux pages du dashboard prises deux fois, avec le code d'aujourd'hui puis avec le jeton, comparées point par
 * point.
 * Rien ne sort de 127.0.0.1 ; le code du dashboard n'est pas touché : pour l'après, Playwright sert à la page global.css
 * avec le jeton en plus, et seformer.js / formation.js où chaque '#F5EFE4' est remplacé par 'var(<jeton>)'.
 *   php shared/bin/assembler_public.php <dossier du site>                                  (depuis la racine du dépôt)
 *   (cd <dossier du site> && COCKPIT_DB_NAME=cockpit_test_p8 COCKPIT_DB_USER=banc COCKPIT_DB_PASSWORD=banc \
 *      COCKPIT_DB_HOST=127.0.0.1 COCKPIT_ACCES=ouvert HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *      php -S 127.0.0.1:8880 -t . router.php &)
 *   SITE=http://127.0.0.1:8880 node panel/docs/maquettes/decisions-audit-complet/26-encre-couvertures-jeton/capturer.cjs
 *   ETAPE=code SITE=… node …/capturer.cjs : une fois le jeton codé (05/12/2026), les deux pages servies telles quelles,
 *   dans code-seformer.png et code-couvertures.png, comparées à l'octet aux « avant » de ce dossier (non réécrites).
 * Images : avant.png, apres.png (les occurrences), couvertures-avant.png, couvertures-apres.png (Formations et suivi ›
 * Manuels à feuilleter), seformer-avant.png, seformer-apres.png (Formations et suivi › Formation), planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../../..'), SITE = process.env.SITE || 'http://127.0.0.1:8880';
const HEX = '#F5EFE4', JETON_CSS = '--color-creme';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const esc = x => String(x).replace(/&/g, '&amp;').replace(/</g, '&lt;');

/** Les lignes d'un fichier du dépôt qui portent la couleur (hors commentaire), avec ce qui la porte. */
function occurrences(rel) {
  return fs.readFileSync(path.join(RACINE, rel), 'utf8').split('\n').map((l, i) => ({ n: i + 1, l }))
    .filter(x => x.l.toUpperCase().includes(HEX) && !/^\s*(\*|\/\/|\/\*)/.test(x.l));
}
/** Tous les fichiers du dépôt (js, css, php, svg, html) qui portent la couleur, hors maquettes et documents. */
function fichiers(dossier, acc) {
  for (const e of fs.readdirSync(path.join(RACINE, dossier), { withFileTypes: true })) {
    const rel = path.posix.join(dossier, e.name);
    if (e.isDirectory()) { if (!/^(\.git|node_modules|maquettes|docs|uploads)$/.test(e.name)) { fichiers(rel, acc); } continue; }
    if (!/\.(js|css|php|svg|html|twig)$/.test(e.name)) { continue; }
    const n = occurrences(rel).length; if (n) { acc.push([rel, n]); }
  }
  return acc;
}
/** Le texte de remplacement d'une ligne : ce qui tient la couleur ('en', 'encre', 'couleur') et pour quelle couverture. */
function detail(rel, x) {
  const cle = (x.l.match(/\b(en|encre|couleur): '#F5EFE4'/i) || [])[1] || '?';
  const nom = (x.l.match(/\b(?:nom|titre): '([^']+)'/) || [])[1] || '';
  return { cle, nom, fond: cle === 'couleur' };
}

/** Un bloc de texte sobre, rendu en image de la largeur donnée. */
async function texte(b, nom, titre, lignes, largeur, hauteurMin) {
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${largeur - 48}px;padding:20px 24px;min-height:${(hauteurMin || 40) - 40}px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13px/1.55 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178}</style><div class="b"><h2>${esc(titre)}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html);
  const h = await p.evaluate(() => document.documentElement.scrollHeight);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
  return h;
}

/** Formations et suivi au site assemblé. `jeton` : la page reçoit global.css avec le jeton et les deux scripts réécrits. */
async function page(b, jeton) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1100 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  const fait = {};
  if (jeton) {
    const recrire = (motif, f) => ctx.route(motif, async r => {
      const rep = await r.fetch(); const avant = await rep.text(), apres = f(avant);
      fait[new URL(r.request().url()).pathname.split('/').pop()] = (apres.split('var(' + JETON_CSS + ')').length - 1) || (apres.includes(JETON_CSS + ':') ? 'jeton ajouté' : 0);
      return r.fulfill({ response: rep, body: apres });
    });
    await recrire('**/assets/ds/global.css*', t => t.replace(/(\n\s*--color-popup:[^\n]*\n)/, `$1  ${JETON_CSS}: ${HEX};\n`));
    await recrire('**/dashboard/seformer.js*', t => t.split(`'${HEX}'`).join(`'var(${JETON_CSS})'`));
    await recrire('**/dashboard/formation.js*', t => t.split(`'${HEX}'`).join(`'var(${JETON_CSS})'`));
  }
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message)); p.fait = fait;
  await p.goto(SITE + '/dashboard/?shop=3&vue=formation', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.sf-ac table', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; } *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(1200);
  return p;
}
const cadre = (p, haut, bas) => p.evaluate(([h, b2]) => {
  const a = document.querySelector(h).getBoundingClientRect(), z = document.querySelector(b2).getBoundingClientRect();
  return { x: Math.round(a.left + scrollX) - 12, y: Math.round(a.top + scrollY) - 12, width: Math.round(a.width) + 24, height: Math.round(z.bottom - a.top) + 24 };
}, [haut, bas]);
/** Les deux cadres d'une page : l'accueil de Se former (la phrase et l'en-tête des colonnes), puis les couvertures. */
async function photos(p, suf, nom) {
  nom = nom || (n => n + '-' + suf);
  await p.screenshot({ path: path.join(OUT, nom('seformer') + '.png'), clip: await cadre(p, '.sf-cats', '.sf-ac thead'), fullPage: true }); console.log('✓ ' + nom('seformer'));
  const encres = { seformer: await p.$$eval('.sf-ac-ic, .sf-phrase .sf-tg', L => L.map(x => [x.getAttribute('style'), getComputedStyle(x).color])) };
  await p.click('[data-fs-onglet="manuels"]'); await p.waitForSelector('.fs-man-c'); await p.waitForTimeout(1200);
  await p.evaluate(() => { if (document.activeElement) { document.activeElement.blur(); } }); await p.mouse.move(5, 5); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, nom('couvertures') + '.png'), clip: await cadre(p, '.fs-man', '.fs-man'), fullPage: true }); console.log('✓ ' + nom('couvertures'));
  encres.couvertures = await p.$$eval('.fs-man-c', L => L.map(x => [x.getAttribute('style'), getComputedStyle(x).color, getComputedStyle(x).backgroundColor]));
  return encres;
}

/** Deux PNG comparés point par point (décodés dans une page) : le nombre de points qui diffèrent. */
async function comparer(b, f1, f2) {
  const a = fs.readFileSync(path.join(OUT, f1)), c = fs.readFileSync(path.join(OUT, f2));
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const r = await p.evaluate(async ([x, y]) => {
    const lire = async u => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return g.getImageData(0, 0, i.width, i.height); };
    const A = await lire(x), B = await lire(y); if (A.width !== B.width || A.height !== B.height) { return { points: -1, total: 0 }; }
    let d = 0; for (let i = 0; i < A.data.length; i += 4) { if (A.data[i] !== B.data[i] || A.data[i + 1] !== B.data[i + 1] || A.data[i + 2] !== B.data[i + 2] || A.data[i + 3] !== B.data[i + 3]) { d++; } }
    return { points: d, total: A.width * A.height };
  }, ['data:image/png;base64,' + a.toString('base64'), 'data:image/png;base64,' + c.toString('base64')]);
  await ctx.close();
  return Object.assign(r, { octets: a.equals(c) });
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur * 2 + 24}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto;width:${r.largeur}px}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

/** ETAPE=code : le jeton est codé. Les deux pages, servies telles quelles (rien n'est réécrit), sont prises au même
 * cadrage dans code-seformer.png et code-couvertures.png, puis comparées à l'octet aux captures « avant » de ce dossier,
 * qui ne sont pas réécrites. Échoue si le dépôt porte encore la couleur en dur, si la page ne porte pas le jeton, si une
 * couleur calculée n'est pas celle d'avant, ou si une image diffère. */
async function etapeCode() {
  const DASH = ['panel/public/dashboard/seformer.js', 'panel/public/dashboard/formation.js'];
  const reste = DASH.flatMap(f => occurrences(f).map(x => f + ':' + x.n));
  if (reste.length) { throw new Error('encore en dur : ' + reste.join(', ')); }
  if (!new RegExp('\\n\\s*' + JETON_CSS + ':\\s*' + HEX + ';').test(fs.readFileSync(path.join(RACINE, 'shared/public/assets/ds/global.css'), 'utf8'))) { throw new Error('le jeton manque à global.css'); }
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const p = await page(b, false);
  await p.waitForSelector('.sf-cats .sf-cb', { timeout: 60000 }); await p.waitForTimeout(600);   // l'index du catalogue est lu (à froid, il tarde)
  const e = await photos(p, 'code', n => 'code-' + n); const err = p.err.slice();
  const creme = await p.evaluate(j => getComputedStyle(document.documentElement).getPropertyValue(j).trim(), JETON_CSS);
  await p.context().close();
  const nV = L => L.filter(x => x[0].includes('var(' + JETON_CSS + ')')).length;
  console.log('le jeton à la page :', JETON_CSS, '=', creme, '; styles au jeton :', nV(e.seformer), '(Se former) +', nV(e.couvertures), '(couvertures)');
  if (creme.toUpperCase() !== HEX || nV(e.seformer) === 0 || nV(e.couvertures) === 0) { throw new Error('la page ne porte pas le jeton'); }
  // Le crème calculé : le texte des icônes et étiquettes de Se former, le texte de 3 couvertures et le fond d'une.
  const rgb = 'rgb(245, 239, 228)';
  const vus = { seformer: e.seformer.filter(x => x[0].includes(JETON_CSS) && x[1] === rgb).length, encre: e.couvertures.filter(x => x[1] === rgb).length, fond: e.couvertures.filter(x => x[2] === rgb).length };
  console.log('crème calculé :', JSON.stringify(vus));
  if (vus.seformer !== nV(e.seformer) || vus.encre !== 3 || vus.fond !== 1) { throw new Error('une couleur calculée n’est pas le crème attendu'); }
  let ko = 0;
  for (const n of ['seformer', 'couvertures']) {
    const d = await comparer(b, n + '-avant.png', 'code-' + n + '.png');
    console.log(n + ' : code contre avant :', d.points === 0 ? '0 point différent sur ' + d.total + (d.octets ? ', fichiers identiques à l’octet' : ', mais les fichiers diffèrent') : d.points + ' points diffèrent');
    if (d.points !== 0 || !d.octets) { ko++; }
  }
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
  if (ko || err.length) { process.exit(1); }
}

(async () => {
  if (process.env.ETAPE === 'code') { return etapeCode(); }
  // 1. Le relevé, dans le dépôt tel qu'il est.
  const TOUS = fichiers('.', []).sort((a, b) => a[0].localeCompare(b[0]));
  const DASH = ['panel/public/dashboard/seformer.js', 'panel/public/dashboard/formation.js'];
  const lignes = DASH.flatMap(f => occurrences(f).map(x => Object.assign({ f: path.basename(f) }, x, detail(f, x))));
  const css = TOUS.filter(([f]) => f.startsWith('panel/public/dashboard/') && f.endsWith('.css')).length + (occurrences('shared/public/assets/ds/global.css').length ? 1 : 0);
  const groupe = re => TOUS.filter(([f]) => re.test(f) && !DASH.includes(f));
  const somme = L => L.reduce((a, x) => a + x[1], 0);
  const AUTRES = [
    [groupe(/^panel\/public\/dashboard\/catalogue\.js$/), 'une comparaison de valeur, pas un style'],
    [groupe(/^formation\/src\//), 'les couleurs des catalogues rendues par le serveur (données)'],
    [groupe(/^formation\/public\//), 'le portail Formation, sa propre feuille de jetons (ds.css)'],
    [groupe(/^trooper\//), 'des SVG et leurs tests, sans feuille de style'],
    [groupe(/^panel\/tools\//), 'les maquettes des vidéos'],
  ];
  const reste = TOUS.filter(([f]) => !DASH.includes(f) && !AUTRES.some(([L]) => L.some(x => x[0] === f)));
  if (reste.length) { throw new Error('fichiers non classés : ' + JSON.stringify(reste)); }
  const col = (s, n) => String(s).padEnd(n);
  const ligne = (x, v, cl) => `  ${col(x.f + ':' + x.n, 17)}${col(x.cle + ':', 9)}<b class="${cl}">${esc(v)}</b>   <span class="g">${esc(x.nom)}${x.fond ? ' : le crème est le FOND' : ''}</span>`;
  const commun = L => { const P = L.map(x => x[0].split('/').slice(0, -1)); let i = 0; while (P.every(q => q[i] !== undefined && q[i] === P[0][i])) { i++; } return P[0].slice(0, i).join('/'); };
  const ou = L => L.length === 1 && L[0][0].startsWith('panel/public/dashboard/') ? path.basename(L[0][0]) + ':' + occurrences(L[0][0])[0].n : commun(L) + '/…';
  const pied = `\n\n<span class="g">Inchangé, hors de portée d’un jeton du dashboard :</span>\n` + AUTRES.filter(([L]) => L.length).map(([L, pourquoi]) =>
    `<span class="g">  ${String(somme(L)).padStart(2)}  ${col(ou(L), 27)}${esc(pourquoi)}</span>`).join('\n');
  const tA = `<b>${lignes.length} fois dans ${DASH.length} scripts du dashboard</b>, ${css ? css + ' feuille(s) CSS' : 'aucune feuille CSS'} ; pas de jeton dans global.css\n\n`
    + lignes.map(x => ligne(x, `'${HEX}'`, 'ko')).join('\n') + pied;
  const tB = `<b>Un jeton dans global.css</b>, à côté de --color-popup (la couleur des couvertures Checklists)\n\n  <b class="ok">${JETON_CSS}: ${HEX};</b>   <span class="g">/* Crème — les couvertures : le texte sur couleur, le fond clair */</span>\n\n`
    + lignes.map(x => ligne(x, `'var(${JETON_CSS})'`, 'ok')).join('\n') + pied;

  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  // 2. Les deux pages, avec le code d'aujourd'hui puis avec le jeton.
  let p = await page(b, false); const eA = await photos(p, 'avant'); const err = p.err.slice(); await p.context().close();
  p = await page(b, true); const eB = await photos(p, 'apres'); err.push(...p.err); const fait = p.fait; await p.context().close();
  console.log('réécrit pour l’après :', JSON.stringify(fait));
  const nV = L => L.filter(x => x[0].includes('var(' + JETON_CSS + ')')).length;
  const memes = (A, B) => A.length === B.length && A.every((x, i) => x.slice(1).join() === B[i].slice(1).join());
  if (nV(eB.seformer) + nV(eB.couvertures) === 0 || nV(eA.seformer) + nV(eA.couvertures) !== 0) { throw new Error('le jeton n’est pas servi à la page de l’après'); }
  if (!memes(eA.seformer, eB.seformer) || !memes(eA.couvertures, eB.couvertures)) { throw new Error('les couleurs calculées diffèrent'); }
  console.log('styles au jeton dans la page de l’après :', nV(eB.seformer), '(Se former) +', nV(eB.couvertures), '(couvertures) ; couleurs calculées identiques');
  const d1 = await comparer(b, 'couvertures-avant.png', 'couvertures-apres.png'), d2 = await comparer(b, 'seformer-avant.png', 'seformer-apres.png');
  const dire = d => d.points === 0 ? `0 point différent sur ${new Intl.NumberFormat('fr-BE').format(d.total).replace(/[  ]/g, ' ')}${d.octets ? ', fichiers identiques à l’octet' : ''}` : d.points + ' points diffèrent';
  console.log('couvertures :', dire(d1), '| Se former :', dire(d2));
  fs.writeFileSync(path.join(OUT, 'releve.json'), JSON.stringify({ couleur: HEX, jeton: JETON_CSS, dashboard: lignes.map(x => ({ fichier: x.f, ligne: x.n, cle: x.cle, couverture: x.nom, fond: x.fond })),
    autres: TOUS.filter(([f]) => !DASH.includes(f)), comparaison: { couvertures: d1, seformer: d2 }, reecrit: fait }, null, 1) + '\n');

  const L = 860;
  const h = await texte(b, 'avant', 'Aujourd’hui : ' + HEX + ' écrit en dur', tA, L);
  await texte(b, 'apres', 'Proposé : le jeton ' + JETON_CSS, tB + `\n\n<span class="ok">Rendu : ${d1.points === 0 && d2.points === 0 ? 'identique au point près sur les deux pages' : 'DIFFÉRENT'}</span>`, L, h);
  await planche(b, {
    titre: '26 · L’encre crème des couvertures (' + HEX + ') : un jeton',
    question: 'Le crème des couvertures n’a pas de jeton : il est écrit en dur dans deux scripts du dashboard. Proposé : ' + JETON_CSS + ' dans global.css, utilisé aux mêmes endroits. Le rendu ne change pas.',
    largeur: L,
    lignes: [
      [{ t: 'Aujourd’hui', s: 'les occurrences relevées dans le dépôt', f: 'avant.png' }, { t: 'Proposé', s: 'les mêmes lignes, au jeton', f: 'apres.png' }],
      [{ t: 'Aujourd’hui · Manuels à feuilleter', s: 'Formations et suivi, le code d’aujourd’hui', f: 'couvertures-avant.png' }, { t: 'Proposé · Manuels à feuilleter', s: 'le jeton servi à la page : ' + dire(d1), f: 'couvertures-apres.png' }],
      [{ t: 'Aujourd’hui · Formation', s: 'l’accueil de Se former (étiquettes et icônes)', f: 'seformer-avant.png' }, { t: 'Proposé · Formation', s: dire(d2), f: 'seformer-apres.png' }],
    ],
  }, 'planche.png');
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
