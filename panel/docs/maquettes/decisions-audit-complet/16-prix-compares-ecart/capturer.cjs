/* Décision 16 de l'audit complet du 05/12/2026 (part 5, A5) : Vendre › Concurrence › Prix comparés, un écart
 * invraisemblable (un pain relevé au kilo, une tarte entière face à une part). Aujourd'hui l'écart et la moyenne de
 * TF Buddy sont montrés tels quels. Proposé : au-delà de ±50 %, l'écart passe en gris avec « unité à vérifier », et deux
 * moyennes sous le tableau (celle de TF Buddy, et la même sans les écarts à vérifier).
 * Captures au banc, TF Buddy simulé, données FICTIVES. Le banc a un relevé à −90,3 % (« Pain gris 800 g » relevé au
 * kilo) mais aucun à +480 % : la réponse de GET /dashboard/concurrents/prix est RÉÉCRITE par Playwright pour y ajouter
 * une « Tarte au riz » (17,40 € la tarte face à 3,00 € la part : +480,0 %) ; la moyenne de TF Buddy est recalculée comme
 * le fait le TF Buddy simulé du banc (la moyenne des écarts des produits). L'avant et l'après lisent cette même réponse.
 * L'après est le vrai écran : concurrents.js est servi à la page avec la règle proposée (cinq remplacements, ci-dessous),
 * le code du dépôt n'est pas touché.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *     ALL_PROXY=http://127.0.0.1:9 php -S 127.0.0.1:8750 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8750 node panel/docs/maquettes/decisions-audit-complet/16-prix-compares-ecart/capturer.cjs
 * (depuis la racine du dépôt). Images : avant.png, apres.png, planche.png.
 *
 * ETAPE=code (05/12/2026, la décision est codée) : le code du dépôt tel quel, sans rien réécrire. La « Tarte au riz » vient
 * du TF Buddy simulé (GET /banc/concurrents-raz?tarte=1), qui rend l'écart dans son sens réel (positif = le magasin est
 * moins cher) ; le cockpit le recalcule (ep_concurrents_prix). Images : code.png (le cadrage d'apres.png), code-detail.png
 * (la tarte ouverte, deux concurrents : ?tarte=2). L'étape des maquettes (sans ETAPE) ne se rejoue plus : ses
 * remplacements visaient concurrents.js d'avant le code.
 *   ETAPE=code BANC=http://127.0.0.1:8730 node panel/docs/maquettes/decisions-audit-complet/16-prix-compares-ecart/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../../..'), BASE = process.env.BANC || 'http://127.0.0.1:8750';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const SEUIL = 50;   // au-delà de ±50 % : « unité à vérifier »
const r1 = v => Math.round(v * 10) / 10;

/** Le relevé ajouté (fictif) et la moyenne de TF Buddy recalculée : la moyenne des écarts des produits. */
function avecTarte(R) {
  const mien = 17.4, vu = 3.0, pct = r1(100 * (mien - vu) / vu);
  R.produits.unshift({ id: 506, nom: 'Tarte au riz', monPrix: mien, min: vu, moy: vu, max: vu, concurrents: 1, comparaisons: 1, promos: 0, vuLe: R.kpi.dernier,
    ecart: r1(10 * (mien - vu)) / 10, ecartPct: pct, sansPrix: false, detail: [{ concurrent: 'Boulangerie du Centre (fictive)', prix: vu, vuLe: R.kpi.dernier, ecart: r1(10 * (mien - vu)) / 10, ecartPct: pct }] });
  R.kpi.produits += 1; R.kpi.comparaisons += 1;
  const E = R.produits.map(x => 100 * (x.monPrix - x.min) / x.min);
  R.kpi.ecartMoyen = r1(E.reduce((a, v) => a + v, 0) / E.length);
  return R;
}

/** La règle proposée, écrite dans concurrents.js servi à la page (le dépôt n'est pas touché). */
function proposer(js) {
  const R = [
    // 1. au-delà de ±50 % : gris, plus de bordeaux
    ["const ecartCl = v => v == null ? 'cnq-mu' : v > 10 ? 'cnq-ko' : '';",
      "const douteux = v => v != null && Math.abs(v) > " + SEUIL + ";\n  const ecartCl = v => v == null || douteux(v) ? 'cnq-mu' : v > 10 ? 'cnq-ko' : '';"],
    // 2. la cellule Écart : « unité à vérifier » sous le pourcentage
    ['<td class="num ${ecartCl(x.ecartPct)}">${signe(x.ecartPct)}</td></tr>`;',
      '<td class="num ${ecartCl(x.ecartPct)}">${signe(x.ecartPct)}${douteux(x.ecartPct) ? \'<span class="sub">unité à vérifier</span>\' : \'\'}</td></tr>`;'],
    // 3. la moyenne quitte la ligne du haut
    ["${K.ecartMoyen != null ? ` · en moyenne ${signe(K.ecartMoyen)} face au moins cher` : ''}.</p>`;", '.</p>`;'],
    // 4. les deux moyennes, sous le tableau
    ["</tbody></table>`\n      : `<p class=\"cnq-mu\">${P.produits.length ?",
      "</tbody></table>${moyennes(P)}`\n      : `<p class=\"cnq-mu\">${P.produits.length ?"],
    // 5. la légende
    ['en bordeaux, plus de 10 % au-dessus.</p>`;', 'en bordeaux, plus de 10 % au-dessus ; en gris, plus de ' + SEUIL + ' % d’écart.</p>`;'],
  ];
  for (const [a, b] of R) { if (js.split(a).length !== 2) { throw new Error('concurrents.js a changé, remplacement introuvable : ' + a.slice(0, 60)); } js = js.replace(a, () => b); }
  const moyennes = `
  /* Les deux moyennes : celle de TF Buddy (kpi.ecartMoyen), et la moyenne des écarts des produits hors « à vérifier ». */
  const moyennes = P => {
    if (P.kpi.ecartMoyen == null) { return ''; }
    const E = P.produits.filter(x => x.ecartPct != null), D = E.filter(x => douteux(x.ecartPct)), S = E.filter(x => !douteux(x.ecartPct));
    if (!D.length) { return \`<p class="cnq-mu cnq-moy">En moyenne face au moins cher : <span class="v">\${signe(P.kpi.ecartMoyen)}</span>.</p>\`; }
    const sure = S.length ? Math.round(10 * S.reduce((a, x) => a + x.ecartPct, 0) / S.length) / 10 : null;
    return \`<p class="cnq-mu cnq-moy">En moyenne face au moins cher : <span class="v">\${signe(P.kpi.ecartMoyen)}</span> selon TF Buddy · <span class="v">\${signe(sure)}</span> sans \${D.length > 1 ? 'les ' + D.length + ' écarts' : 'l’écart'} à vérifier.</p>\`;
  };
`;
  const ancre = '  function rendPrix() {';
  if (js.split(ancre).length !== 2) { throw new Error('concurrents.js a changé : rendPrix introuvable'); }
  return js.replace(ancre, () => moyennes + ancre);
}
const CSS_PROPOSE = '.cnq-moy .v{color:var(--ink)}';   // la valeur à l'encre, le reste en gris : aucune couleur neuve

async function page(b, propose, code) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.fallback() : r.abort(); });
  if (propose) { await ctx.route('**/dashboard/concurrents.js*', r => r.fulfill({ status: 200, contentType: 'application/javascript; charset=utf-8', body: proposer(fs.readFileSync(path.join(RACINE, 'panel/public/dashboard/concurrents.js'), 'utf8')) })); }
  const lu = {};
  await ctx.route('**/api/cockpit/**', async r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (pa === '/dashboard/concurrents/prix' && code) { const rep = await r.fetch(); lu.R = await rep.json(); return r.fulfill({ response: rep }); }   // lu, pas réécrit
    if (pa === '/dashboard/concurrents/prix') { const rep = await r.fetch(); const R = avecTarte(await rep.json()); lu.R = R; return r.fulfill({ status: 200, json: R }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.lu = lu; p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=concurrence', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' + (propose ? CSS_PROPOSE : '') });
  await p.click('[data-bmgerer]', { timeout: 60000 });
  await p.click('.cnq-tir [data-cnq-vue="prix"]');
  await p.waitForSelector('.cnq-tir table.cnq-tab', { timeout: 60000 });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400);
  return p;
}
/** Le tiroir, du titre à la légende : le même cadre pour l'avant et l'après (la hauteur du plus haut). */
async function photo(p, nom, haut) {
  const c = await p.evaluate(() => { const t = document.querySelector('.cnq-tir').getBoundingClientRect(), f = document.querySelector('.cnq-tir .cnq-pied').getBoundingClientRect(); return { x: t.x, w: t.width, bas: f.bottom }; });
  if (c.bas + 18 > haut) { throw new Error(nom + ' : le cadre est trop court (' + Math.ceil(c.bas + 18) + ')'); }
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: c.x, y: 0, width: c.w, height: haut } }); console.log('✓', nom);
}

/** La planche : des colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur + 24}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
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

/** ETAPE=code : le code du dépôt au banc, rien de réécrit. */
async function etapeCode(b, HAUT) {
  const erreurs = [], dire = R => R.produits.map(x => x.nom + ' ' + x.ecartPct + (x.aVerifier ? ' (à vérifier)' : '')).join(' · ');
  await fetch(BASE + '/banc/concurrents-raz?tarte=1');
  let p = await page(b, false, true);
  await photo(p, 'code', HAUT);
  let R = p.lu.R;
  console.log('écarts (serveur) :', dire(R));
  console.log('kpi :', JSON.stringify(R.kpi), '· seuil', R.seuil);
  console.log('à l’écran :', await p.innerText('.cnq-tir .cnq-moy'));
  console.log('« unité à vérifier » :', await p.locator('.cnq-tir .cnq-tab .sub', { hasText: 'unité à vérifier' }).count(), 'ligne(s) · en bordeaux :', await p.locator('.cnq-tir .cnq-tab td.cnq-ko').count());
  for (const k of ['plus', 'moins', 'egal', 'tous']) { await p.click(`.cnq-tir [data-cnq-signe="${k}"]`); console.log('filtre', k, ':', (await p.locator('.cnq-tir .cnq-nom').allInnerTexts()).join(', ') || '(aucun)'); }
  erreurs.push(...p.err); await p.context().close();

  // Le détail d'un produit : la tarte, face à deux concurrents (la part à 3,00 €, la tarte entière à 16,50 €).
  await fetch(BASE + '/banc/concurrents-raz?tarte=2');
  p = await page(b, false, true);
  await p.click('.cnq-tir .cnq-nom:has-text("Tarte au riz")');
  await p.waitForSelector('.cnq-tir .cnq-obs'); await p.waitForTimeout(300);
  await photo(p, 'code-detail', HAUT + 80);
  R = p.lu.R;
  console.log('le détail de la tarte :', JSON.stringify(R.produits.find(x => x.nom === 'Tarte au riz').detail));
  erreurs.push(...p.err); await p.context().close();
  await fetch(BASE + '/banc/concurrents-raz');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [], HAUT = 772;
  if (process.env.ETAPE === 'code') { await etapeCode(b, HAUT); await b.close(); return; }
  await fetch(BASE + '/banc/concurrents-raz');

  let p = await page(b, false);
  await photo(p, 'avant', HAUT);
  const R = p.lu.R; erreurs.push(...p.err); await p.context().close();

  p = await page(b, true);
  await photo(p, 'apres', HAUT);
  const dit = await p.innerText('.cnq-tir .cnq-moy'); erreurs.push(...p.err); await p.context().close();

  // Les chiffres de la règle, refaits ici à partir de la réponse lue (pour la note).
  const E = R.produits.map(x => [x.nom, x.ecartPct]), D = E.filter(x => Math.abs(x[1]) > SEUIL), S = E.filter(x => Math.abs(x[1]) <= SEUIL);
  console.log('écarts :', E.map(x => x[0] + ' ' + x[1]).join(' · '));
  console.log('moyenne de TF Buddy :', R.kpi.ecartMoyen, '· à vérifier :', D.map(x => x[0]).join(', '), '· sans eux :', r1(S.reduce((a, x) => a + x[1], 0) / S.length));
  console.log('à l’écran :', dit);

  await planche(b, {
    titre: '16 · Concurrence › Prix comparés : un écart invraisemblable',
    question: 'Un relevé pris dans une autre unité (le pain au kilo, la tarte entière face à la part) donne un écart absurde et fausse la moyenne. Les mêmes six relevés fictifs des deux côtés ; la « Tarte au riz » à +480 % est ajoutée par le script.',
    largeur: 680,
    lignes: [[{ t: 'Aujourd’hui', s: 'l’écart tel que TF Buddy le rend ; une seule moyenne, dans la ligne du haut', f: 'avant.png' },
      { t: 'Proposé', s: 'au-delà de ±50 % : en gris, « unité à vérifier » ; deux moyennes sous le tableau', f: 'apres.png' }]],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
