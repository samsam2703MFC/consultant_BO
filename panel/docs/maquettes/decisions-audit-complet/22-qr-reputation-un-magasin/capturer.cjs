/* Décision 22 de l'audit complet du 05/12/2026 (part 8, A3) : Marketing › QR codes lit la réputation de TOUT le réseau
 * (ep_reputation) pour n'en garder que la fiche Google du magasin. Proposé : la fiche d'un seul magasin. L'écran ne
 * change pas : l'avant / après est ce que la route lit (les requêtes SQL comptées par mesurer.php, le temps de calcul),
 * et la page prise deux fois pour dire « identique ».
 * Rien ne sort de 127.0.0.1 ; base de TEST, réputation FICTIVE (semer.php) ; le code du dashboard n'est pas touché : la
 * lecture réduite est le prototype de mesurer.php, sa réponse est servie à la page par Playwright pour « page-apres ».
 *
 *   php shared/bin/assembler_public.php <dossier du site>                                  (depuis la racine du dépôt)
 *   (cd <dossier du site> && COCKPIT_DB_NAME=cockpit_test_p8 COCKPIT_DB_USER=banc COCKPIT_DB_PASSWORD=banc \
 *      COCKPIT_DB_HOST=127.0.0.1 COCKPIT_ACCES=ouvert HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *      php -S 127.0.0.1:8880 -t . router.php &)
 *   php panel/docs/maquettes/decisions-audit-complet/22-qr-reputation-un-magasin/semer.php cockpit_test_p8
 *   SITE=http://127.0.0.1:8880 BASE_TEST=cockpit_test_p8 node panel/docs/maquettes/decisions-audit-complet/22-qr-reputation-un-magasin/capturer.cjs
 *
 * Images : avant.png, apres.png (ce que la route lit), page-avant.png, page-apres.png (la page), planche.png.
 *
 * ETAPE=code (05/12/2026, la décision est codée, le rail aussi) : le code du dépôt tel quel, au site assemblé, sans
 * réponse servie à la place du serveur. `code.png` : la page des QR codes, même cadrage que page-apres.png, comparée à
 * page-avant.png ; `rail-code.png` : la carte « Note Google » du rail, comparée à `rail-avant.png` (image et HTML,
 * rail.json), et les routes que la page a appelées (plus de /marketing/avis) ; `mesure-code.json` : la mesure de
 * mesurer.php sur le code servi (la route d'avant y est gardée pour la comparaison), QR codes et rail.
 * ETAPE=rail-avant : la même carte, à prendre sur le commit d'avant (4b0bcbd6e, où le rail lit /marketing/avis) ; elle
 * écrit rail-avant.png et l'HTML de la carte dans rail.json.
 *   ETAPE=code SITE=http://127.0.0.1:8740 BASE_TEST=cockpit_test_q2 node panel/docs/maquettes/decisions-audit-complet/22-qr-reputation-un-magasin/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), cp = require('child_process');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../../..'), SITE = process.env.SITE || 'http://127.0.0.1:8880';
const BASE_TEST = process.env.BASE_TEST || 'cockpit_test_p8', SHOP = '3';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const fr = n => String(n).replace('.', ',');
const s = (n, mot) => n + ' ' + mot + (n > 1 ? 's' : '');

/** La mesure : le vrai code du dépôt sur la base de TEST, un processus par version (mesurer.php). */
function mesurer() {
  const env = Object.assign({}, process.env, { COCKPIT_DB_NAME: BASE_TEST, COCKPIT_DB_USER: 'banc', COCKPIT_DB_PASSWORD: 'banc', COCKPIT_DB_HOST: '127.0.0.1',
    HTTPS_PROXY: 'http://127.0.0.1:9', HTTP_PROXY: 'http://127.0.0.1:9', https_proxy: 'http://127.0.0.1:9', http_proxy: 'http://127.0.0.1:9' });
  return JSON.parse(cp.execFileSync('php', [path.join(OUT, 'mesurer.php'), RACINE, SHOP, '200'], { env, encoding: 'utf8' }));
}
/** Les requêtes d'une version, rangées par ce qu'elles lisent ou écrivent. */
function ranger(req) {
  const R = [
    ['L', /FROM mar_avis_fiche$/, 'les fiches Google de tous les magasins (mar_avis_fiche)'],
    ['L', /FROM mar_avis_fiche WHERE shop_id/, 'la fiche Google du magasin (mar_avis_fiche, shop_id = 3)'],
    ['L', /FROM (shops|ceo_shop) WHERE .*ORDER BY/, 'les magasins ouverts (shops ; dans la base de TEST, son repli ceo_shop)'],
    ['L', /FROM (shops|ceo_shop) WHERE .*id = \?/, 'le magasin (shops ; dans la base de TEST, son repli ceo_shop)'],
    ['L', /FROM mar_avis WHERE shop_id IN/, 'la répartition des notes, tous les avis du réseau (mar_avis)'],
    ['L', /FROM mar_avis WHERE shop_id = \?/, 'les 5 derniers avis, une requête par magasin (mar_avis)'],
    ['L', /FROM ceo_app_setting/, 'la cible et l’état de la clé Google (ceo_app_setting)'],
    ['L', /FROM erp_cles/, 'les clés, dont l’adresse du webshop (erp_cles)'],
    ['L', /^SELECT \* FROM ceo_connecteur/, 'l’état des connecteurs (ceo_connecteur)'],
    ['E', /^CREATE TABLE/, 'CREATE TABLE IF NOT EXISTS ceo_connecteur'],
    ['E', /^INSERT INTO ceo_connecteur/, 'INSERT … ON DUPLICATE KEY UPDATE, un par connecteur (ceo_connecteur)'],
  ];
  const G = [];
  for (const q of req) {
    const r = R.find(x => x[1].test(q)) || [/^(SELECT|SHOW)/i.test(q) ? 'L' : 'E', null, q.slice(0, 70)];
    const g = G.find(x => x.t === r[2]); if (g) { g.n++; } else { G.push({ k: r[0], t: r[2], n: 1 }); }
  }
  return G;
}
function bloc(M, appel, m) {
  const G = ranger(m.requetes), L = G.filter(g => g.k === 'L'), E = G.filter(g => g.k === 'E');
  const nL = L.reduce((a, g) => a + g.n, 0), nE = E.reduce((a, g) => a + g.n, 0);
  const ligne = g => '    ' + String(g.n).padStart(2) + '  ' + g.t;
  return `<span class="g">GET /dashboard/marketing/qr-codes?shop=${SHOP}</span>\n${appel}\n\n<b>${s(m.requetes.length, 'requête')} SQL</b>   <span class="g">(${s(M.magasinsOuverts, 'magasin')} ouvert${M.magasinsOuverts > 1 ? 's' : ''}, ${M.avis} avis : la base de TEST)</span>\n\n`
    + `  ${s(nL, 'lecture')}\n${L.map(ligne).join('\n')}\n\n`
    + (nE ? `  <span class="ko">${s(nE, 'écriture')}, sur une route de lecture</span>\n${E.map(ligne).join('\n')}` : '  <span class="ok">0 écriture</span>')
    + `\n\nCalcul : <b>${fr(m.ms.toFixed(1))} ms</b>   <span class="g">(moyenne de ${M.tours} appels)</span>`;
}

/** Un bloc de texte sobre, rendu en image de la largeur donnée. */
async function texte(b, nom, titre, lignes, largeur, hauteurMin) {
  const esc = x => String(x).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${largeur - 48}px;padding:20px 24px;min-height:${(hauteurMin || 0) - 40}px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13px/1.55 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178}</style><div class="b"><h2>${esc(titre)}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html);
  const h = await p.evaluate(() => document.documentElement.scrollHeight);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
  return h;
}

/** La page des QR codes au site assemblé ; `reponse` : la réponse de la route servie à la place de celle du serveur. */
async function pageQr(b, nom, reponse) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  if (reponse) { await ctx.route('**/api/cockpit/dashboard/marketing/qr-codes**', r => r.fulfill({ status: 200, json: reponse })); }
  const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto(SITE + '/dashboard/?shop=' + SHOP + '&vue=qr', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.qrm-trois .qrm-qr svg', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForTimeout(1200);
  const c = await p.evaluate(() => { const r = document.querySelector('.qrm').getBoundingClientRect(); return { x: Math.round(r.x) - 12, y: Math.round(r.y) - 12, width: Math.round(r.width) + 24, height: Math.round(r.height) + 24 }; });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c }); console.log('✓', nom);
  await ctx.close();
  return { cadre: c, err };
}

/** La carte « Note Google » du rail (magasin `shop`), au site assemblé : l'image, son HTML et les routes d'avis appelées. */
async function railGoogle(b, nom, shop) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t, s]) => { localStorage.setItem('tfb-magasin:' + s, JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T, shop]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  const p = await ctx.newPage(); const err = [], appels = [];
  p.on('pageerror', e => err.push(e.message));
  p.on('request', r => { const u = new URL(r.url()); const c = u.pathname.replace(/^.*\/api\/cockpit/, ''); if (/^\/marketing\/avis$|note-google/.test(c)) { appels.push(r.method() + ' ' + c + u.search.replace(/[?&]_cache=\d+/, '')); } });
  await p.goto(SITE + '/dashboard/?shop=' + shop + '&vue=qr', { waitUntil: 'domcontentloaded' });
  const carte = p.locator('#db-rail .db-rail-rep .db-rcarte', { hasText: 'Note Google' });
  await carte.waitFor({ timeout: 90000 });
  await p.waitForFunction(() => { const c = [...document.querySelectorAll('#db-rail .db-rail-rep .db-rcarte')].find(x => /Note Google/.test(x.textContent)); return c && !/lecture…/.test(c.textContent); }, null, { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForTimeout(1500);
  const html = await carte.evaluate(x => x.outerHTML.replace(/\s+/g, ' '));
  if (nom) { await carte.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); }
  await ctx.close();
  return { html, appels, err };
}
const lireRail = () => { try { return JSON.parse(fs.readFileSync(path.join(OUT, 'rail.json'), 'utf8')); } catch (e) { return {}; } };
const SHOPS_RAIL = ['3', '5', '99'];   // une fiche ; pas de fiche ; un magasin qui n'est pas ouvert

/** ETAPE=rail-avant : la carte du rail telle que le commit d'avant la rend (elle lit /marketing/avis). */
async function etapeRailAvant(b) {
  const R = { avant: {} };
  for (const s of SHOPS_RAIL) { const r = await railGoogle(b, s === SHOP ? 'rail-avant' : null, s); R.avant[s] = { html: r.html, appels: r.appels }; if (r.err.length) { throw new Error('erreurs de page : ' + r.err.join(' | ')); } }
  fs.writeFileSync(path.join(OUT, 'rail.json'), JSON.stringify(R, null, 1) + '\n');
  console.log(JSON.stringify(R, null, 1));
}
/** ETAPE=code : le code du dépôt, rien de servi à sa place. */
async function etapeCode(b) {
  // La mesure sur le code servi : la route d'avant (gardée dans mesurer.php) face à la route d'aujourd'hui, le rail aussi.
  const M = mesurer();
  fs.writeFileSync(path.join(OUT, 'mesure-code.json'), JSON.stringify(M, null, 1) + '\n');
  const ecrit = L => L.filter(q => !/^(SELECT|SHOW)\b/i.test(q)).length;
  console.log(`QR codes : ${M.avant.requetes.length} → ${M.apres.requetes.length} requêtes, ${ecrit(M.avant.requetes)} → ${ecrit(M.apres.requetes)} écritures, réponses ${M.identique && !Object.values(M.cas).includes(false) ? 'identiques à l’octet' : 'DIFFÉRENTES'}`);
  console.log(`rail : ${M.rail.avant.requetes.length} → ${M.rail.apres.requetes.length} requêtes, ${ecrit(M.rail.avant.requetes)} → ${ecrit(M.rail.apres.requetes)} écritures, note / avis / cible ${M.rail.identique && !Object.values(M.rail.cas).includes(false) ? 'identiques' : 'DIFFÉRENTS'}`);
  if (!M.identique || Object.values(M.cas).includes(false) || !M.rail.identique || Object.values(M.rail.cas).includes(false) || ecrit(M.apres.requetes) || ecrit(M.rail.apres.requetes)) { throw new Error('la mesure ne tient pas'); }
  const pc = await pageQr(b, 'code', null);
  const d = await comparer(b, 'page-avant.png', 'code.png');
  console.log('page des QR codes, code.png face à page-avant.png : ' + (d.octets ? 'identiques à l’octet' : d.points === 0 ? 'identiques au point près' : d.points + ' points diffèrent'));
  const R = lireRail(); if (!R.avant) { throw new Error('rail.json sans « avant » : lancer ETAPE=rail-avant sur le commit d’avant'); }
  R.code = {}; const err = pc.err.slice(); let memes = true;
  for (const s of SHOPS_RAIL) {
    const r = await railGoogle(b, s === SHOP ? 'rail-code' : null, s); err.push(...r.err);
    R.code[s] = { html: r.html, appels: r.appels, memeHtml: r.html === R.avant[s].html };
    memes = memes && R.code[s].memeHtml && !r.appels.some(a => / \/marketing\/avis/.test(a));
    console.log('rail, magasin ' + s + ' : ' + (R.code[s].memeHtml ? 'le même HTML qu’avant' : 'HTML DIFFÉRENT') + ' ; appels : ' + r.appels.join(', '));
  }
  const dr = await comparer(b, 'rail-avant.png', 'rail-code.png');
  R.image = dr.octets ? 'identiques à l’octet' : dr.points === 0 ? 'identiques au point près' : dr.points + ' points diffèrent';
  console.log('rail, rail-code.png face à rail-avant.png : ' + R.image);
  fs.writeFileSync(path.join(OUT, 'rail.json'), JSON.stringify(R, null, 1) + '\n');
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  if (!memes || !(d.octets || d.points === 0) || !(dr.octets || dr.points === 0) || err.length) { throw new Error('le rendu a changé'); }
}

/** Deux PNG comparés point par point (décodés dans une page) : le nombre de points qui diffèrent. */
async function comparer(b, f1, f2) {
  const a = fs.readFileSync(path.join(OUT, f1)), c = fs.readFileSync(path.join(OUT, f2));
  if (a.equals(c)) { return { octets: true, points: 0 }; }
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const n = await p.evaluate(async ([x, y]) => {
    const lire = async u => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return g.getImageData(0, 0, i.width, i.height); };
    const A = await lire(x), B = await lire(y); if (A.width !== B.width || A.height !== B.height) { return -1; }
    let d = 0; for (let i = 0; i < A.data.length; i += 4) { if (A.data[i] !== B.data[i] || A.data[i + 1] !== B.data[i + 1] || A.data[i + 2] !== B.data[i + 2] || A.data[i + 3] !== B.data[i + 3]) { d++; } }
    return d;
  }, ['data:image/png;base64,' + a.toString('base64'), 'data:image/png;base64,' + c.toString('base64')]);
  await ctx.close();
  return { octets: false, points: n };
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur * 2 + 24}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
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

(async () => {
  if (process.env.ETAPE === 'rail-avant' || process.env.ETAPE === 'code') {
    const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
    try { await (process.env.ETAPE === 'code' ? etapeCode(b) : etapeRailAvant(b)); } finally { await b.close(); }
    return;
  }
  const M = mesurer();
  if (!M.identique || Object.values(M.cas).includes(false)) { throw new Error('les deux réponses diffèrent : ' + JSON.stringify(M.cas)); }
  fs.writeFileSync(path.join(OUT, 'mesure.json'), JSON.stringify(M, null, 1) + '\n');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });

  const L = 760;
  const tA = bloc(M, 'ep_dashboard_qr_codes() → ep_reputation() : tout le réseau, pour une fiche', M.avant);
  const tB = bloc(M, 'ep_dashboard_qr_codes() → reputationFiche(\'3\') : le magasin et sa fiche', M.apres)
    + '\n\n<span class="ok">La réponse : la même, à l’octet</span> <span class="g">(magasins 2, 3, 4 ; 5, sans fiche ; 99, inconnu)</span>';
  const h = await texte(b, 'avant', 'Aujourd’hui : la réputation du réseau', tA, L);
  await texte(b, 'apres', 'Proposé : la fiche du magasin', tB, L, h);

  const pa = await pageQr(b, 'page-avant', null);
  const pb = await pageQr(b, 'page-apres', M.apres.reponse);
  const d = await comparer(b, 'page-avant.png', 'page-apres.png');
  const meme = d.octets ? 'les deux captures sont identiques à l’octet' : (d.points === 0 ? 'les deux captures sont identiques au point près' : d.points + ' points diffèrent');
  console.log('page : ' + meme);

  await planche(b, {
    titre: '22 · Marketing › QR codes : la réputation d’un seul magasin',
    question: 'La page n’a besoin que de la fiche Google du magasin (ses deux liens, sa note). Aujourd’hui la route calcule la réputation de tout le réseau et écrit dans la table des connecteurs à chaque lecture. L’écran ne change pas.',
    largeur: L,
    lignes: [
      [{ t: 'Aujourd’hui', s: 'ce que la route lit pour le magasin 3', f: 'avant.png' }, { t: 'Proposé', s: 'la même réponse, lue pour un magasin', f: 'apres.png' }],
      [{ t: 'Aujourd’hui · la page', s: 'Marketing › QR codes, magasin 3 (données fictives)', f: 'page-avant.png' }, { t: 'Proposé · la page', s: 'identique : ' + meme, f: 'page-apres.png' }],
    ],
  }, 'planche.png');
  const err = pa.err.concat(pb.err);
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
