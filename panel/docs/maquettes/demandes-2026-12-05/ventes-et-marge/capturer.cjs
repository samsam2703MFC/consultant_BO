/* Demande de Sam du 05/12/2026 : Rapports › Ventes et marge, « refaire l'ux et fix les datas ». Captures au banc, TF Buddy
 * simulé, données FICTIVES (le catalogue et les ventes de bancRptMargeLignes, panel/docs/maquettes/clients-panel/banc/
 * rapports_sim.php, du prototype). Deux bancs, depuis la racine du dépôt :
 *   - AVANT (port 9020) : le code d'aujourd'hui, avec le seul TF Buddy simulé du prototype (rapports_sim.php : la route
 *     product-category-groups et l'original « Ventes et marge » RECONSTRUIT avec ses défauts ; le banc d'aujourd'hui sert
 *     une page « Banc TF Buddy : rapport marge »). Un arbre de HEAD (git archive) + ce fichier.
 *   - APRÈS (port 9010) : le prototype appliqué (git apply prototype.diff, voir NOTE.md).
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:9020 panel/docs/maquettes/clients-panel/banc/banc.php &   (arbre d'aujourd'hui)
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:9010 panel/docs/maquettes/clients-panel/banc/banc.php &   (prototype)
 *   node panel/docs/maquettes/demandes-2026-12-05/ventes-et-marge/capturer.cjs
 * (proxys morts pour les deux serveurs : HTTPS_PROXY=http://127.0.0.1:9 …). Le PDF ne s'affiche pas dans la visionneuse
 * d'un Chromium sans tête : le script lit le même PDF au banc, le rend en image (pdftoppm, page 1) et la pose à la place
 * du cadre de la visionneuse ; le reste de la fenêtre (titre, nom du fichier, boutons) est celui du vrai code.
 * Images : avant.png (l'aperçu d'aujourd'hui : l'original), apres-A.png (le document composé), ecran-avant.png et
 * apres-B.png (l'onglet), planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), { execFileSync } = require('child_process');
const OUT = __dirname, AVANT = process.env.BANC_AVANT || 'http://127.0.0.1:9020', APRES = process.env.BANC || 'http://127.0.0.1:9010';
const TMP = fs.mkdtempSync(path.join(process.env.TMPDIR || os.tmpdir(), 'vm-'));
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const DU = '2026-12-01', AU = '2026-12-05';

async function page(b, base) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  // Rien ne sort de la machine : toute adresse qui n'est pas 127.0.0.1 est coupée.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    return r.continue();
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(base + `/dashboard/index.html?shop=3&vue=rapports&rp=marge`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.rpt-module [data-act="fichier"][data-type="marge-pdf"]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  return p;
}
/** Le PDF que la page ouvre, lu au même banc, rendu en image (page 1). */
function pdfImage(base, original, nom) {
  const u = `${base}/api/cockpit/dashboard/rapports/document?shop=3&type=marge-pdf&du=${DU}&au=${AU}${original ? '&original=1' : ''}`;
  const f = path.join(TMP, nom + '.pdf');
  execFileSync('curl', ['-s', '--noproxy', '*', '-H', 'X-Tfb-Jeton: ' + JETON, '-o', f, u]);
  execFileSync('pdftoppm', ['-r', '170', '-f', '1', '-l', '1', '-png', '-singlefile', f, path.join(TMP, nom)]);
  return 'data:image/png;base64,' + fs.readFileSync(path.join(TMP, nom + '.png')).toString('base64');
}
/** « Ventes et marge (PDF) » : la visionneuse, son cadre remplacé par l'image du PDF ; la fenêtre seule, à taille réelle. */
async function apercu(p, src, nom) {
  await p.click('.rpt-module [data-act="fichier"][data-type="marge-pdf"]');
  await p.waitForSelector('#db-doc .doc-cadre', { timeout: 60000 }); await p.waitForTimeout(800);
  await p.evaluate(s => {
    const c = document.querySelector('#db-doc .doc-cadre');
    const d = document.createElement('div'); d.className = c.className; d.style.cssText = 'overflow:hidden;background:#e9e6e1;display:flex;justify-content:center;padding:18px 0';
    d.innerHTML = '<img src="' + s + '" style="width:820px;height:auto;align-self:flex-start;box-shadow:0 2px 10px rgba(0,0,0,.15);background:#fff">';
    c.replaceWith(d);
  }, src);
  await p.waitForTimeout(500);
  const r = await p.$eval('#db-doc .doc-modale', e => { const x = e.getBoundingClientRect(); return { x: x.x, y: x.y, width: x.width, height: x.height }; });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: Math.max(0, r.x - 10), y: Math.max(0, r.y - 10), width: r.width + 20, height: Math.min(r.height + 20, 900) } });
  console.log('✓', nom, Math.round(r.width) + '×' + Math.round(r.height));
}
/** L'onglet : les onglets, la période, ce qui suit ; même largeur avant et après. */
async function ecran(p, nom) {
  await p.waitForFunction(() => !document.querySelector('.rpt-module .cai-fil'), null, { timeout: 60000 }); await p.waitForTimeout(400);
  const r = await p.$eval('.rpt-module', e => { const x = e.getBoundingClientRect(); return { x: x.x, y: x.y + window.scrollY, width: x.width, height: x.height }; });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true, clip: { x: r.x - 12, y: r.y - 12, width: r.width + 24, height: r.height + 24 } });
  console.log('✓', nom, Math.round(r.width) + '×' + Math.round(r.height));
}

async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:1500px}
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

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [];
  // Aujourd'hui : l'onglet (deux boutons), puis « Ventes et marge (PDF) » : l'original de TF Buddy, servi tel quel.
  let p = await page(b, AVANT);
  await ecran(p, 'ecran-avant');
  await apercu(p, pdfImage(AVANT, false, 'avant'), 'avant');
  erreurs.push(...p.err); await p.context().close();
  // Proposé : l'onglet avec le résumé et les catégories (B), puis le document composé, « Original TF Buddy » à côté (A et B).
  p = await page(b, APRES);
  await p.waitForSelector('.rpt-module .kpi-row', { timeout: 60000 });
  await ecran(p, 'apres-B');
  await apercu(p, pdfImage(APRES, false, 'apres'), 'apres-A');
  erreurs.push(...p.err); await p.context().close();

  await planche(b, {
    titre: 'Rapports › Ventes et marge : le document refait, et l’écran',
    question: 'Sam, 05/12/2026 : « refaire l’ux et fix les datas ». Aujourd’hui l’onglet n’a que deux boutons et le PDF est celui de TF Buddy, tel quel. Proposé : un document au gabarit du cockpit, composé depuis les ventes par produit de TF Buddy ; un produit au coût inconnu sort de la marge et se voit. Banc, données fictives, du 01/12 au 05/12/2026.',
    largeur: 860,
    lignes: [
      [{ t: 'Aujourd’hui · le PDF', s: 'l’original de TF Buddy (reconstruit au banc avec les défauts vus le 05/12 : « 262145 », « financial_summary », coût et marge vides, % à 8 décimales, produits sans coût dans la marge du groupe)', f: 'avant.png' },
        { t: 'Proposé · le PDF (A et B)', s: 'le résumé, puis groupe › catégorie › produit ; « coût inconnu » hors marge ; « Original TF Buddy » à côté', f: 'apres-A.png' }],
      [{ t: 'Aujourd’hui · l’onglet', s: 'la période et deux boutons', f: 'ecran-avant.png' },
        { t: 'Proposé · B, l’onglet (recommandé)', s: 'le même résumé et les catégories à l’écran ; les produits sont dans le PDF. A : l’onglet ne change pas', f: 'apres-B.png' }],
    ],
  }, 'planche.png');
  // Sous 500 Ko : les images qui dépassent, en 256 couleurs (Pillow, octree : l'ocre et le bordeaux restent distincts).
  for (const f of ['avant', 'apres-B', 'planche']) {
    execFileSync('python3', ['-I', '-c', 'import sys;from PIL import Image;i=Image.open(sys.argv[1]).convert("RGB");i.quantize(256,method=Image.Quantize.FASTOCTREE).save(sys.argv[1],optimize=True)', path.join(OUT, f + '.png')]);
  }
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
  fs.rmSync(TMP, { recursive: true, force: true });
})().catch(e => { console.error(e); process.exit(1); });
