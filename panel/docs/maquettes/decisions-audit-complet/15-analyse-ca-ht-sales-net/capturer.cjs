/* Décision 15 de l'audit complet du 05/12/2026 (part 5, A1) : Vendre › Analyse, le CA HT de TF Buddy (`sales_net` de
 * product-category-groups) au lieu de l'estimation par le prix du catalogue (CA TTC × prix HT ÷ prix TTC).
 * Le banc ne sert pas l'Analyse : le vrai dashboard est ouvert sur le site assemblé devant l'API fictive des vidéos
 * (panel/tools/videos, « Magasin démo », octobre 2026), données FICTIVES. La réponse de /dashboard/analyse/periode est
 * celle des faux, à laquelle ce script ajoute `caHtTfb` par produit (le champ proposé : la somme des `sales_net` de la
 * période) : le CA HT estimé, moins une remise fictive sur un produit sur cinq environ (`remise` ci-dessous), à quelques
 * centimes près pour les autres. L'avant lit cette réponse avec analyse.js tel qu'il est (le champ est ignoré). L'après
 * sert analyse.js modifié (deux remplacements, `proposer`) : `margeDe` prend `caHtTfb` quand il est là. Le dépôt n'est pas
 * touché.
 *   php shared/bin/assembler_public.php <dossier>/site && (cd <dossier>/site && php -S 127.0.0.1:8760 -t . router.php &)
 *   SITE=http://127.0.0.1:8760 node panel/docs/maquettes/decisions-audit-complet/15-analyse-ca-ht-sales-net/capturer.cjs
 * (depuis la racine du dépôt). Images : avant-resume.png, apres-resume.png (le résumé de la période), avant-tous.png,
 * apres-tous.png (Tous les produits, replié), avant.png, apres.png (les deux empilés), planche.png.
 *
 * CODÉ le 05/12/2026, variante B (Sam devant la planche : « 15 B ») : le CA HT d'une ligne = `sales_value` ÷ (1 + la TVA du
 * produit), jamais `sales_net` (lu en réel : 115 lignes sur 137 valent `sales_value` × 0,94). La planche, `avant*.png` et
 * `apres*.png` restent celles que Sam a vues (l'après y est la variante A, non retenue) ; sans ETAPE, ce script ne les
 * refait plus (`proposer` ne retrouve pas l'ancien `margeDe`). Le code :
 *   ETAPE=code SITE=http://127.0.0.1:<port> [BANC=http://127.0.0.1:<port>] node …/capturer.cjs
 * - code-resume.png, code-tous.png, code.png : les cadres de l'après, `analyse.js` du dépôt tel que le site assemblé le
 *   sert, la réponse des faux telle quelle (elle porte `tva` par produit, comme la route) ;
 * - avec BANC (panel/docs/maquettes/clients-panel/banc/banc.php, proxys morts) : code-ventes-marge.png, l'onglet Rapports ›
 *   Ventes et marge du 01/12 au 05/12/2026, TF Buddy simulé qui écrit `sales_net` « TTC × taux » comme le vrai. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, DEPOT = path.resolve(__dirname, '../../../../..'), SITE = process.env.SITE || 'http://127.0.0.1:8760';
const VIDEOS = path.join(DEPOT, 'panel/tools/videos');
const { DEMO, installer } = require(path.join(VIDEOS, 'mock.js'));
const D = require(path.join(VIDEOS, 'mocks/lib/demo.js'));
const PERIODE = 'per=mois&a=2026-10-15';   // octobre 2026, un mois clos
const ETAPE = process.env.ETAPE || '', BANC = process.env.BANC || '';
const r2 = v => Math.round(v * 100) / 100;

/** La remise fictive d'un produit sur la période, en part de son CA HT : un sur cinq environ, de 1 à 6 % ; les autres
 * à ± 0,2 % (les arrondis ligne à ligne de TF Buddy). */
function remise(pid) { const r = D.alea('sn15' + pid), a = r(), b = r(); return a < 0.2 ? 0.01 + 0.05 * b : (b - 0.5) * 0.004; }
/** `caHtTfb` de chaque produit : l'estimation d'aujourd'hui, moins sa remise. */
function avecSalesNet(R) {
  R.produits.forEach(p => {
    const v = p.v.reduce((a, x) => a + x, 0), est = p.prix && p.prixHt ? v * p.prixHt / p.prix : null;
    p.caHtTfb = est == null ? null : r2(est * (1 - remise(p.id)));
  });
  return R;
}
/** La règle proposée dans analyse.js : le CA HT de TF Buddy s'il est là, l'estimation sinon. */
function proposer(js) {
  const R = [
    ['  function margeDe(q, ca, ttc, ht, cout) {\n    const caHt = ttc && ht ? ca * ht / ttc : null;',
      '  function margeDe(q, ca, ttc, ht, cout, caHtTfb) {\n    const caHt = caHtTfb != null ? caHtTfb : (ttc && ht ? ca * ht / ttc : null);'],
    ['M = margeDe(q13, v13, p.prix, p.prixHt, cout);', 'M = margeDe(q13, v13, p.prix, p.prixHt, cout, p.caHtTfb);'],
  ];
  for (const [a, b] of R) { if (js.split(a).length !== 2) { throw new Error('analyse.js a changé, remplacement introuvable : ' + a.slice(0, 60)); } js = js.replace(a, () => b); }
  return js;
}

async function page(b, propose, tous) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.clock.setFixedTime(new Date(DEMO.now));
  // Rien ne sort de 127.0.0.1.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await installer(ctx);
  // La période : la réponse des faux, et le champ proposé (ignoré par l'écran d'aujourd'hui). Le code : la réponse seule.
  if (propose !== 'code') {
    await ctx.route('**/api/cockpit/dashboard/analyse/periode**', r => {
      const f = path.join(VIDEOS, 'mocks/00_analyse.js'); delete require.cache[require.resolve(f)];
      return r.fulfill({ json: avecSalesNet(require(f)('GET', '/dashboard/analyse/periode', new URL(r.request().url()).searchParams, null)) });
    });
  }
  if (propose === true) {
    await ctx.route('**/dashboard/analyse.js*', r => r.fulfill({ status: 200, contentType: 'application/javascript; charset=utf-8', body: proposer(fs.readFileSync(path.join(DEPOT, 'panel/public/dashboard/analyse.js'), 'utf8')) }));
  }
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/index.html?shop=${DEMO.shop}&vue=analyse&${PERIODE}${tous ? '&an=tous' : ''}`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector(tous ? 'table.an-tp' : '.an-carte', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(2500);
  return p;
}
async function photo(p, nom, sel) {
  await p.mouse.move(5, 5); await p.waitForTimeout(200);
  const c = await p.evaluate(s => { const r = document.querySelector(s).getBoundingClientRect(); return { x: Math.floor(r.left) - 8 + scrollX, y: Math.floor(r.top) - 8 + scrollY, width: Math.ceil(r.width) + 16, height: Math.ceil(r.height) + 16 }; }, sel);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c, fullPage: true }); console.log('✓', nom);
  return c;
}
/** Ce que l'écran écrit : la ligne de la marge du résumé, la ligne du total de Tous les produits. */
const lire = p => p.evaluate(() => ({
  marge: ([...document.querySelectorAll('section p')].find(x => /^Marge réalisée/.test(x.innerText)) || {}).innerText?.replace(/\s+/g, ' ') || null,
  total: (document.querySelector('table.an-tp tr.tot') || {}).innerText?.replace(/\s+/g, ' ') || null,
}));

async function prises(b, prefixe, propose) {
  let p = await page(b, propose, false);
  await p.evaluate(() => { const s = [...document.querySelectorAll('section')].find(x => /Marge réalisée/.test(x.innerText) && !x.querySelector('section')); s.id = 'q15-resume'; });
  await photo(p, prefixe + '-resume', '#q15-resume'); const a = await lire(p); const e1 = p.err; await p.context().close();
  p = await page(b, propose, true);
  await p.click('[data-replie="1"]'); await p.waitForTimeout(600);
  await p.evaluate(() => { document.querySelector('table.an-tp').closest('section').id = 'q15-tous'; });
  await photo(p, prefixe + '-tous', '#q15-tous'); const t = await lire(p); const e2 = p.err; await p.context().close();
  return { lu: { marge: a.marge, total: t.total }, err: [...e1, ...e2] };
}
async function empiler(b, prefixe, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#f7f3ee;width:1180px;padding:8px} img{display:block;width:1160px;margin:0 0 10px}</style>`
    + ['resume', 'tous'].map(n => `<img src="${img(`${prefixe}-${n}.png`)}">`).join('');
  const ctx = await b.newContext({ viewport: { width: 1196, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie); await ctx.close();
}
/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur + 24}px}
    .r{display:flex;gap:24px;margin-bottom:24px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)) + 32, height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

/** Le code, Rapports › Ventes et marge au banc : l'onglet (le résumé et les catégories), du 01/12 au 05/12/2026. */
async function ventesMarge(b) {
  const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.clock.setFixedTime(new Date('2026-12-05T15:00:00+01:00'));
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    return r.continue();
  });
  const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto(`${BANC}/dashboard/index.html?shop=3&vue=rapports&rp=marge`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.rpt-module .kpi-row', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  await p.waitForFunction(() => !document.querySelector('.rpt-module .cai-fil'), null, { timeout: 60000 }); await p.waitForTimeout(600);
  const r = await p.$eval('.rpt-module', e => { const x = e.getBoundingClientRect(); return { x: x.x, y: x.y + window.scrollY, width: x.width, height: x.height }; });
  await p.screenshot({ path: path.join(OUT, 'code-ventes-marge.png'), fullPage: true, clip: { x: r.x - 12, y: r.y - 12, width: r.width + 24, height: r.height + 24 } });
  console.log('✓ code-ventes-marge');
  const lu = await p.$eval('.rpt-module .kpi-row', e => e.innerText.replace(/\s+/g, ' '));
  await ctx.close();
  return { lu, err };
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  if (ETAPE === 'code') {
    const C = await prises(b, 'code', 'code'); await empiler(b, 'code', 'code.png');
    // Ce que la réponse donne avec la règle codée : Σ TTC ÷ (1 + tva) sur les produits au taux connu.
    const f = path.join(VIDEOS, 'mocks/00_analyse.js'); delete require.cache[require.resolve(f)];
    const R = require(f)('GET', '/dashboard/analyse/periode', new URLSearchParams({ shop: DEMO.shop, du: '2026-10-01', au: '2026-10-31' }), null);
    const caHt = R.produits.reduce((a, p) => a + (p.tva != null ? p.v.reduce((s, x) => s + x, 0) / (1 + p.tva / 100) : 0), 0);
    console.log(JSON.stringify({ caHtCode: r2(caHt), produits: R.produits.length, sansTaux: R.produits.filter(p => p.tva == null).length, ecran: C.lu }, null, 1));
    const err = [...C.err];
    if (BANC) { const V = await ventesMarge(b); console.log(JSON.stringify({ ventesMarge: V.lu })); err.push(...V.err); }
    console.log(err.length ? 'erreurs de page : ' + [...new Set(err)].join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }
  const A = await prises(b, 'avant', false), B = await prises(b, 'apres', true);
  await empiler(b, 'avant', 'avant.png'); await empiler(b, 'apres', 'apres.png');
  // Les chiffres de la planche : la réponse elle-même (CA HT estimé et `caHtTfb`, sur les produits au prix connu).
  const f = path.join(VIDEOS, 'mocks/00_analyse.js'); delete require.cache[require.resolve(f)];
  const ctxQ = new URLSearchParams({ shop: DEMO.shop, du: '2026-10-01', au: '2026-10-31' });
  const R = avecSalesNet(require(f)('GET', '/dashboard/analyse/periode', ctxQ, null));
  const est = R.produits.reduce((a, p) => a + (p.prix && p.prixHt ? p.v.reduce((s, x) => s + x, 0) * p.prixHt / p.prix : 0), 0), tfb = R.produits.reduce((a, p) => a + (p.caHtTfb || 0), 0);
  const nRem = R.produits.filter(p => remise(p.id) >= 0.01).length;
  const e0 = v => Math.round(v).toLocaleString('fr-BE').replace(/ | /g, ' ') + ' €';
  console.log(JSON.stringify({ estime: r2(est), salesNet: r2(tfb), ecartPct: Math.round(10000 * (tfb / est - 1)) / 100, produitsRemise: nRem + ' sur ' + R.produits.length }));
  await planche(b, {
    titre: '15 · Vendre › Analyse : le CA HT de TF Buddy (sales_net)',
    question: `Magasin de démo (fictif), octobre 2026. Aujourd’hui le CA HT de l’Analyse est estimé : CA TTC × prix HT ÷ prix TTC du catalogue. Proposé : le CA HT que TF Buddy rend pour chaque produit (sales_net, net des remises), le même que Rapports › Ventes et marge ; l’estimation seulement s’il manque. `
      + `Ici ${nRem} produits sur ${R.produits.length} ont une remise fictive : le CA HT passe de ${e0(est)} à ${e0(tfb)} ; la marge et le food cost suivent. Aucun mot ne change.`,
    largeur: 900,
    lignes: [
      [{ t: 'Aujourd’hui', s: 'le résumé : marge réalisée, en % du CA HT estimé', f: 'avant-resume.png' }, { t: 'Proposé', s: 'le résumé : la même marge sur le CA HT de TF Buddy', f: 'apres-resume.png' }],
      [{ t: '', s: 'Tous les produits (replié) : CA HT, coût matière, food cost, marge brute', f: 'avant-tous.png' }, { t: '', s: 'Tous les produits : CA HT de TF Buddy ; le coût matière ne change pas', f: 'apres-tous.png' }],
    ],
  }, 'planche.png');
  console.log(JSON.stringify({ avant: A.lu, apres: B.lu }, null, 1));
  const err = [...A.err, ...B.err];
  console.log(err.length ? 'erreurs de page : ' + [...new Set(err)].join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
