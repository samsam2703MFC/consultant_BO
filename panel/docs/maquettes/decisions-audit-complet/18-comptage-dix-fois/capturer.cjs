/* Décision 18 de l'audit complet du 05/12/2026 (part 5, reste d'A3) : Vendre › Produits › Stock, « compter ». Aujourd'hui
 * le nombre compté se confirme par une case « c'est le nombre compté », quel que soit le nombre. Proposé : au-delà de dix
 * fois le stock attendu, la case dit le nombre et l'écart (« 99 999 999, soit plus de dix fois le stock attendu (3) »).
 * Captures au banc, TF Buddy simulé, stock FICTIF. Rien n'est écrit : on tape le nombre, on ne coche pas, on n'enregistre pas.
 * L'après est le vrai écran : produits.js est servi à la page avec la règle proposée (trois remplacements, ci-dessous),
 * le code du dépôt n'est pas touché.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *     ALL_PROXY=http://127.0.0.1:9 php -S 127.0.0.1:8750 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8750 node panel/docs/maquettes/decisions-audit-complet/18-comptage-dix-fois/capturer.cjs
 * (depuis la racine du dépôt). Images : avant.png, apres.png (un produit en stock : 3), avant-jamais.png, apres-jamais.png
 * (un produit jamais compté : la règle proposée sans stock attendu), planche.png.
 * ETAPE=code (05/12/2026, la décision est codée) : le code du dépôt tel quel, au banc, sans remplacement ni CSS ajouté.
 * Mêmes cadrages : code.png (en stock : 3, on tape 99999999), code-jamais.png (jamais compté, on tape 250) ; les mêmes
 * vérifications (30, 31, 12,5, 30,5 ; 99, 100 ; un stock attendu de 0 ; la case qui se décoche). Les images avant / après
 * et la planche ne sont pas refaites. Toujours aucune écriture. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../../..'), BASE = process.env.BANC || 'http://127.0.0.1:8750';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const M = '.pdt-module', CODE = process.env.ETAPE === 'code';
// L'ocre de « à vérifier » (.cai-att) sur la case ; le libellé long tient sur deux lignes (un retour écrit) et la saisie
// reste sur une ligne : la ligne du tableau garde sa hauteur et ses colonnes.
const CSS_PROPOSE = '.pdt .pdt-compte .cai-case.cai-att{color:var(--prize-ink);text-align:left;line-height:1.3}.pdt .pdt-compte .cai-case input{flex:0 0 auto}.pdt .pdt-compte:has(.cai-case.cai-att){flex-wrap:nowrap}';

/** La règle proposée, écrite dans produits.js servi à la page (le dépôt n'est pas touché). */
function proposer(js) {
  const regle = `
  /* Un comptage hors d'échelle : la case dit le nombre et l'écart (décision 18 de l'audit complet du 05/12/2026).
     Avec un stock attendu (> 0) : au-delà de dix fois. Sans repère (0, négatif, jamais compté) : dès 100. */
  const COMPTE_FOIS = 10, COMPTE_SANS_REPERE = 100;
  const fN = n => Number(n).toLocaleString('fr-BE', { maximumFractionDigits: 4 }).replace(/\\s/g, '\\u00a0');   // espaces insécables
  const compteDit = (s, val) => {
    const v = String(val).trim(); if (!s || !QTE.test(v)) { return ''; }
    const n = +v.replace(',', '.');
    if (s.initialise === null || s.stock == null) { return n >= COMPTE_SANS_REPERE ? fN(n) + ', pour un produit<br>jamais compté' : ''; }
    if (+s.stock <= 0) { return n >= COMPTE_SANS_REPERE ? fN(n) + ', pour un stock<br>attendu de\\u00a0' + fN(s.stock) : ''; }
    return n > COMPTE_FOIS * s.stock ? fN(n) + ', soit plus de dix fois<br>le stock attendu\\u00a0(' + fN(s.stock) + ')' : '';
  };
`;
  const R = [
    ['  function pageStock() {', regle + '  function pageStock() {'],
    // la case : le nombre et l'écart, en ocre (« à vérifier », .cai-att) ; sinon le libellé d'aujourd'hui
    ['<label class="cai-case"><input type="checkbox" data-champ="sconf"${e.conf ? \' checked\' : \'\'}> c’est le nombre compté</label>',
      '<label class="cai-case${compteDit(s, e.val) ? \' cai-att\' : \'\'}"><input type="checkbox" data-champ="sconf"${e.conf ? \' checked\' : \'\'}> ${compteDit(s, e.val) || \'c’est le nombre compté\'}</label>'],
    // la saisie : le libellé suit le nombre ; s'il change, la case se décoche
    ["if (t.id === 'pdt-compte' && st.s.edit) { const avant = QTE.test(String(st.s.edit.val).trim()); st.s.edit.val = val; if (avant !== QTE.test(val.trim())) { rendre(); } return; }",
      "if (t.id === 'pdt-compte' && st.s.edit) { const e = st.s.edit, s = ((st.D.stock || {}).produits || []).find(x => x.id === e.id), avant = QTE.test(String(e.val).trim()), dit = compteDit(s, e.val); e.val = val;\n"
      + "      if (dit !== compteDit(s, val)) { e.conf = false; rendre(); } else if (avant !== QTE.test(val.trim())) { rendre(); } return; }"],
  ];
  for (const [a, b] of R) { if (js.split(a).length !== 2) { throw new Error('produits.js a changé, remplacement introuvable : ' + a.slice(0, 60)); } js = js.replace(a, () => b); }
  return js;
}

async function page(b, propose) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.fallback() : r.abort(); });
  if (propose) { await ctx.route('**/dashboard/produits.js*', r => r.fulfill({ status: 200, contentType: 'application/javascript; charset=utf-8', body: proposer(fs.readFileSync(path.join(RACINE, 'panel/public/dashboard/produits.js'), 'utf8')) })); }
  const ecrit = [];
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { ecrit.push(pa); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.ecrit = ecrit; p.err = []; p.on('pageerror', e => p.err.push(e.message));
  p.lu = async () => { await p.waitForFunction(() => { const m = document.querySelector('.pdt-module'); return m && !/Lecture [^|]*dans TF Buddy…/.test(m.innerText); }, null, { timeout: 60000 }); await p.waitForTimeout(250); };
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=produits&pr=stock', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' + (propose ? CSS_PROPOSE : '') });
  await p.waitForSelector(M + ' [data-act="compter"]', { timeout: 60000 }); await p.lu();
  await p.evaluate(() => document.fonts.ready);
  return p;
}
/** Un produit cherché par son nom, « compter », le nombre tapé (la case reste décochée, rien n'est enregistré). */
async function compter(p, nom, nombre) {
  await p.fill(M + ' #pdt-sq', nom); await p.waitForTimeout(300);
  await p.click(M + ' [data-act="compter"] >> nth=0');
  await p.fill(M + ' #pdt-compte', ''); await p.type(M + ' #pdt-compte', nombre, { delay: 20 });
  await p.waitForTimeout(300);
  return p.evaluate(() => { const l = document.querySelector('.pdt-module .pdt-compte .cai-case'), t = l.closest('tr'); return { case: l.innerText.trim().replace(/\s*\n\s*/g, ' '), stock: t.children[1].innerText.trim(), bouton: t.querySelector('[data-act="compte-ok"]').disabled ? 'éteint' : 'allumé' }; });
}
/** Le cadre : du tableau à la ligne d'aide, la même hauteur pour toutes les images. */
async function photo(p, nom) {
  const c = await p.evaluate(() => { const t = document.querySelector('.pdt-module table').closest('.cai-carte, .card, section, div').getBoundingClientRect(), a = document.querySelector('.pdt-module p.cai-aide').getBoundingClientRect(); return { x: t.x, y: t.y, w: t.width, bas: a.bottom }; });
  await p.mouse.move(5, 5); await p.waitForTimeout(150);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: c.x - 10, y: c.y - 10, width: c.w + 20, height: c.bas - c.y + 22 } }); console.log('✓', nom);
}

/** La planche : des colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur}px}
    .r{display:flex;flex-direction:column;gap:14px;margin-bottom:30px} .c{flex:0 0 auto}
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

(async () => {
  await fetch(BASE + '/banc/produits-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [], ecrit = [], dit = {};
  const IMAGES = CODE ? [['code', false, 'Bleuet', '99999999'], ['code-jamais', false, 'Abricot & Cerise', '250']]
    : [['avant', false, 'Bleuet', '99999999'], ['apres', true, 'Bleuet', '99999999'], ['avant-jamais', false, 'Abricot & Cerise', '250'], ['apres-jamais', true, 'Abricot & Cerise', '250']];
  for (const [nom, propose, produit, nombre] of IMAGES) {
    const p = await page(b, propose);
    dit[nom] = await compter(p, produit, nombre);
    await photo(p, nom);
    erreurs.push(...p.err); ecrit.push(...p.ecrit); await p.context().close();
  }
  console.log(JSON.stringify(dit, null, 1));
  // Sous le seuil, le libellé d'aujourd'hui (vérifié sur l'écran proposé).
  const p = await page(b, !CODE); const sous = [];
  for (const n of ['30', '31', '12,5', '30,5']) { sous.push(n + ' → ' + (await compter(p, 'Bleuet', n)).case); await p.click(M + ' [data-act="compte-annuler"]'); }
  for (const n of ['99', '100']) { sous.push('jamais compté, ' + n + ' → ' + (await compter(p, 'Abricot & Cerise', n)).case); await p.click(M + ' [data-act="compte-annuler"]'); }
  if (CODE) {
    // Un stock attendu de 0 (un produit compté, à 0 au banc) : la règle sans repère, « pour un stock attendu de 0 ».
    const L = await p.evaluate(async () => (await fetch('/api/cockpit/dashboard/produits/stock?shop=3', { headers: { 'X-TFB-Jeton': JSON.parse(localStorage.getItem('tfb-magasin:3')).acces } })).json());
    const z = (L.produits || []).find(x => x.suivi && x.piece && x.initialise !== null && x.stock === 0);
    if (z) { for (const n of ['99', '100']) { sous.push(z.nom + ' (en stock : 0), ' + n + ' → ' + (await compter(p, '#' + z.id, n)).case); await p.click(M + ' [data-act="compte-annuler"]'); } }
    else { sous.push('stock attendu de 0 : aucun produit compté à 0 au banc (cas couvert par tests_produits.php)'); }
    const c = await compter(p, 'Bleuet', '99999999');
    sous.push('couleur du libellé : ' + await p.evaluate(() => getComputedStyle(document.querySelector('.pdt-module .pdt-compte .cai-case')).color) + ' · « jamais compté » : ' + await p.evaluate(() => { const d = document.createElement('span'); d.className = 'cai-att'; document.querySelector('.pdt-module .cai').appendChild(d); const k = getComputedStyle(d).color; d.remove(); return k; }));
    await p.click(M + ' [data-act="compte-annuler"]');
  }
  // La case cochée confirme le nombre écrit : s'il change, elle se décoche et « Enregistrer » s'éteint.
  await compter(p, 'Bleuet', '99999999'); await p.check(M + ' [data-champ="sconf"]'); await p.waitForTimeout(200);
  const etat = () => p.evaluate(() => { const t = document.querySelector('.pdt-module .pdt-compte'); return (t.querySelector('[data-champ="sconf"]').checked ? 'cochée' : 'décochée') + ', bouton ' + (t.querySelector('[data-act="compte-ok"]').disabled ? 'éteint' : 'allumé'); });
  sous.push('99999999 puis la case : ' + await etat());
  await p.press(M + ' #pdt-compte', 'End'); await p.press(M + ' #pdt-compte', 'Backspace'); await p.waitForTimeout(200);
  sous.push('un chiffre effacé (9999999) : ' + await etat());
  await p.click(M + ' [data-act="compte-annuler"]');
  console.log(sous.join('\n')); erreurs.push(...p.err); ecrit.push(...p.ecrit); await p.context().close();

  if (!CODE) { await planche(b, {
    titre: '18 · Produits › Stock : un comptage dix fois plus grand que le stock attendu',
    question: 'La case « c’est le nombre compté » confirme déjà le nombre. Au-delà de dix fois le stock attendu, elle dit le nombre et l’écart ; en dessous, rien ne change. Stock fictif du banc ; rien n’est enregistré.',
    largeur: 1166,
    lignes: [
      [{ t: 'Aujourd’hui', s: 'en stock : 3 ; on tape 99999999 : la case dit « c’est le nombre compté »', f: 'avant.png' },
        { t: 'Proposé', s: 'la case dit le nombre et l’écart, en ocre (« à vérifier ») ; « Enregistrer » reste éteint tant qu’elle n’est pas cochée', f: 'apres.png' }],
      [{ t: 'Sans stock attendu (jamais compté, ou 0) · aujourd’hui', s: 'on tape 250', f: 'avant-jamais.png' },
        { t: 'Sans stock attendu · proposé', s: 'pas de « dix fois » possible : la case dit le nombre dès 100 pièces (règle proposée, à confirmer)', f: 'apres-jamais.png' }],
    ],
  }, 'planche.png'); }
  console.log(ecrit.length ? 'ÉCRITURES : ' + ecrit.join(' ') : 'aucune écriture');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
