/* Demande de Sam du 05/12/2026 : Rapports › Efficacité, un clic sur l'en-tête d'une colonne ouvre le graphique des douze
 * derniers mois glissants du magasin, la moyenne du réseau en gris. Maquette au banc, TF Buddy simulé, données FICTIVES
 * (rapports_sim.php : le magasin 3 du banc ; la comparaison des magasins `bancRptInsights`, des magasins fictifs).
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *     ALL_PROXY=http://127.0.0.1:9 php -S 127.0.0.1:9030 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   ETAPE=avant node panel/docs/maquettes/demandes-2026-12-05/efficacite-graphique/capturer.cjs   le code d'aujourd'hui
 *   ETAPE=apres node …/capturer.cjs   avec le prototype (`graphique.diff` : rapports.js, rapports.css) appliqué
 *   ETAPE=webshop-avant / ETAPE=webshop-apres node …/capturer.cjs   l'alignement de la colonne Webshop (Sam, 05/12/2026),
 *     sans puis avec `webshop.diff` (rapports.js, `webDe`) : l'en-tête et les deux premiers mois du tableau.
 *   ETAPE=commandes node …/capturer.cjs   le webshop lu dans ses commandes : code-webshop-commandes.png.
 *   ETAPE=code node …/capturer.cjs   le code mis en ligne : code-ca.png, code-resultat.png, code-webshop.png.
 *   La planche se refait à chaque étape avec les images présentes (sauf `code`).
 * Images : avant.png ; apres-A.png (variante A, sous le tableau : `&graphe=page`) ; apres-B.png (variante B, une fenêtre) ;
 * telephone-B.png, telephone-webshop.png (la variante B sur un écran de 390 px) ; webshop-avant.png, webshop-apres.png ;
 * planche.png.
 * Le téléphone : sous 560 px, le dashboard passe à sa forme téléphone, qui n'a pas Rapports (jour et semaine, le menu
 * « Plus ») ; l'écran étroit est donc pris avec `&mobile=0` (la forme du bureau, à 390 px : une tablette, une fenêtre
 * étroite, ou Rapports au téléphone un jour). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
/** Une image allégée (256 couleurs, Pillow) si python3 l'a ; sinon telle quelle. */
const alleger = f => { try { execFileSync('python3', ['-I', '-c', 'import sys;from PIL import Image;i=Image.open(sys.argv[1]).convert("RGB");i.quantize(256,method=Image.Quantize.MEDIANCUT).save(sys.argv[1],optimize=True)', f]); } catch (e) { /* sans Pillow : l'image reste */ } };
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:9030', ETAPE = process.env.ETAPE || 'avant';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';

async function page(b, o = {}) {
  const tel = !!o.telephone;
  const ctx = await b.newContext({ viewport: tel ? { width: 390, height: 844 } : { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  // Rien ne sort du poste : seul le banc répond.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/acces/moi', r => r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }));
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=rapports&rp=efficacite' + (o.page ? '&graphe=page' : '') + (tel ? '&mobile=0' : ''), { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.rpt-module table.rpt-eff', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForTimeout(600);
  return p;
}
/** Un clic sur l'en-tête d'une colonne, puis l'attente de toutes les lectures (le magasin, le réseau mois par mois). */
async function ouvrir(p, col) {
  await p.click(`th .rpt-g-col[data-v="${col}"]`);
  await p.waitForSelector('.rpt-g .rpt-g-leg, .rpt-g .cai-aide', { timeout: 90000 });
  await p.waitForFunction(() => !/lecture/i.test((document.querySelector('.rpt-g') || {}).textContent || 'lecture'), null, { timeout: 90000 });
  await p.mouse.move(1, 1); await p.waitForTimeout(700);
}
/** Le cadre : du résumé au bas de `jusque`, la largeur du module. */
async function photo(p, nom, jusque) {
  const c = await p.evaluate(s => {
    const m = document.querySelector('.rpt-module').getBoundingClientRect(), r = document.querySelector('.rpt-module .cai-res').getBoundingClientRect();
    const n = document.querySelector(s).getBoundingClientRect();
    return { x: Math.floor(m.left - 10), y: Math.floor(r.top - 12 + window.scrollY), width: Math.ceil(m.width + 20), height: Math.ceil(n.bottom - r.top + 24) };
  }, jusque);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c, fullPage: true }); alleger(path.join(OUT, nom + '.png')); console.log('✓', nom, JSON.stringify(c));
}
/** L'en-tête du tableau et ses deux premiers mois (l'alignement d'une ligne). */
async function lignes(p, nom) {
  const c = await p.evaluate(() => {
    const t = document.querySelector('.rpt-module table.rpt-eff'), h = t.querySelector('thead').getBoundingClientRect(), r = t.querySelectorAll('tbody tr')[1].getBoundingClientRect();
    return { x: Math.floor(h.left - 1), y: Math.floor(h.top + window.scrollY - 1), width: Math.ceil(h.width + 2), height: Math.ceil(r.bottom - h.top + 2) };
  });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c, fullPage: true }); alleger(path.join(OUT, nom + '.png')); console.log('✓', nom, JSON.stringify(c));
}
/** L'écran tel qu'on le voit (la fenêtre par-dessus la page). */
async function ecran(p, nom) { await p.screenshot({ path: path.join(OUT, nom + '.png') }); alleger(path.join(OUT, nom + '.png')); console.log('✓', nom); }

/** La planche : des lignes de colonnes titrées (titre, sous-titre), une image chacune, à sa largeur. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:1900px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:38px}
    img{display:block;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.filter(c => fs.existsSync(path.join(OUT, c.f))).map(c => `<div class="c" style="width:${c.l}px"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}" style="width:${c.l}px"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); alleger(path.join(OUT, sortie)); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  await fetch(BASE + '/banc/rapports-halle?on=0');   // le magasin du banc, pas le cas de Halle
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [];
  if (ETAPE === 'code') {
    // Le code (Sam, 05/12/2026 : « B, ok, a, oui ») : la fenêtre sur CA TTC (la moyenne du réseau) et sur Résultat (le
    // magasin seul, dit), la colonne Webshop alignée. Pas de planche à cette étape.
    let p = await page(b); await ouvrir(p, 'ca'); await ecran(p, 'code-ca'); err.push(...p.err); await p.context().close();
    p = await page(b); await ouvrir(p, 'net'); await ecran(p, 'code-resultat'); err.push(...p.err); await p.context().close();
    p = await page(b); await lignes(p, 'code-webshop'); err.push(...p.err); await p.context().close();
    console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }
  if (ETAPE === 'commandes') {
    // Le webshop lu dans ses commandes (Sam, 05/12/2026 : « oui ») : le tableau entier. Pas de planche.
    const p = await page(b); await photo(p, 'code-webshop-commandes', '.rpt-module .rpt-note'); err.push(...p.err); await p.context().close();
    console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }
  if (/^webshop-/.test(ETAPE)) {
    const p = await page(b); await lignes(p, ETAPE); err.push(...p.err); await p.context().close();
  } else if (ETAPE === 'avant') {
    const p = await page(b); await photo(p, 'avant', '.rpt-module .rpt-note'); err.push(...p.err); await p.context().close();
  } else {
    let p = await page(b, { page: true }); await ouvrir(p, 'net'); await photo(p, 'apres-A', '.rpt-module .rpt-g'); err.push(...p.err); await p.context().close();
    p = await page(b); await ouvrir(p, 'net'); await ecran(p, 'apres-B'); err.push(...p.err); await p.context().close();
    p = await page(b, { telephone: true }); await ouvrir(p, 'matiere'); await ecran(p, 'telephone-B'); err.push(...p.err); await p.context().close();
    p = await page(b, { telephone: true }); await ouvrir(p, 'web'); await ecran(p, 'telephone-webshop'); err.push(...p.err); await p.context().close();
  }
  await planche(b, {
    titre: 'Rapports › Efficacité : le graphique d’une colonne (maquette)',
    question: 'Sam, 05/12/2026 : « on click sur une colonne, sortir le graphique avec les douze derniers mois glissants avec les résultats du magasin (et la moyenne réseau en gris) ». '
      + 'Banc, données fictives. Les 12 mois complets (décembre 2025 → novembre 2026), le mois en cours n’est pas compté. Le magasin en bordeaux (--chart-real), le réseau en gris tireté (--muted). Février : TF Buddy ne donne pas le résultat, la courbe s’interrompt.',
    lignes: [[
      { t: 'Aujourd’hui', s: 'les en-têtes ne font rien', f: 'avant.png', l: 760 },
      { t: 'A · sous le tableau, dans la page', s: 'clic sur « Résultat » : l’en-tête passe en bordeaux, le graphique s’ouvre sous le tableau (la page y descend)', f: 'apres-A.png', l: 760 },
    ], [
      { t: 'B · dans une fenêtre (recommandée)', s: 'clic sur « Résultat » : la fenêtre s’ouvre là où l’on est, le tableau reste derrière ; Échap, × ou un clic à côté la ferment', f: 'apres-B.png', l: 1100 },
      { t: 'B, écran de 390 px · Matière', s: 'Rapports n’est pas au téléphone aujourd’hui ; sur un écran étroit, toute la largeur, l’initiale du mois', f: 'telephone-B.png', l: 300 },
      { t: 'B, écran de 390 px · Webshop', s: 'pas de moyenne du réseau : le magasin seul, dit en une ligne', f: 'telephone-webshop.png', l: 300 },
    ], [
      { t: 'Alignement Webshop · aujourd’hui', s: 'Sam, 05/12/2026 : « aligner les montants et les ref (20 retraits) sur les mêmes lignes ». Le webshop écrit le nombre, puis le montant dessous ; B2B, le montant d’abord', f: 'webshop-avant.png', l: 1100 },
    ], [
      { t: 'Alignement Webshop · proposé', s: 'le montant en première ligne, comme B2B, CA et tickets ; dessous, « 68 retraits · 15 livraisons » sur une seule ligne ; la ligne Total de même', f: 'webshop-apres.png', l: 1100 },
    ]],
  }, 'planche.png');
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
