/* Demande de Sam du 05/12/2026 (« fix all the missing datas ») : Rapports › Efficacité, cette année, au cas de Halle.
 * Captures au banc, TF Buddy simulé, données FICTIVES (rapports_sim.php, « le cas de Halle » : 2025 sans vente, janvier
 * 2026 sans vente et ses frais fixes en résultat, puis ni matière, ni pertes, ni résultat dans le résumé mensuel).
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *     ALL_PROXY=http://127.0.0.1:9 php -S 127.0.0.1:9030 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   (le banc doit porter le cas de Halle : le prototype `prototype-v2.diff` l'ajoute à rapports_sim.php, produits_sim.php, banc.php)
 *   ETAPE=avant node panel/docs/maquettes/demandes-2026-12-05/efficacite/capturer.cjs   le code d'aujourd'hui (serveur et écran)
 *   ETAPE=apres node …/capturer.cjs   le même banc, avec rapports_tfb.php et rapports.js du prototype appliqués
 *   La planche se refait à chaque étape avec les images présentes. Le script met le cas de Halle (GET /banc/rapports-halle?on=1).
 * Images : avant.png, apres.png (même cadre, mêmes données), planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
/** Une image allégée (256 couleurs, Pillow) si python3 l'a ; sinon telle quelle. */
const alleger = f => { try { execFileSync('python3', ['-I', '-c', 'import sys;from PIL import Image;i=Image.open(sys.argv[1]).convert("RGB");i.quantize(256,method=Image.Quantize.MEDIANCUT).save(sys.argv[1],optimize=True)', f]); } catch (e) { /* sans Pillow : l'image reste */ } };
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:9030', ETAPE = process.env.ETAPE || 'avant';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  // Rien ne sort du poste : seul le banc répond.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/acces/moi', r => r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }));
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=rapports&rp=efficacite', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.rpt-module table.rpt-eff', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForTimeout(600);
  return p;
}
/** Le cadre : du résumé à la note sous le tableau, la largeur du module. */
async function photo(p, nom) {
  const c = await p.evaluate(() => {
    const m = document.querySelector('.rpt-module').getBoundingClientRect(), r = document.querySelector('.rpt-module .cai-res').getBoundingClientRect();
    const n = document.querySelector('.rpt-module .rpt-note').getBoundingClientRect();
    return { x: Math.floor(m.left - 10), y: Math.floor(r.top - 12 + window.scrollY), width: Math.ceil(m.width + 20), height: Math.ceil(n.bottom - r.top + 24) };
  });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c, fullPage: true }); alleger(path.join(OUT, nom + '.png')); console.log('✓', nom, JSON.stringify(c));
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:2200px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.filter(c => fs.existsSync(path.join(OUT, c.f))).map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); alleger(path.join(OUT, sortie)); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  await fetch(BASE + '/banc/rapports-halle?on=1');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const p = await page(b);
  await photo(p, ETAPE === 'apres' ? 'apres' : 'avant');
  const err = p.err; await p.context().close();
  await planche(b, {
    titre: 'Rapports › Efficacité : les données manquantes (cette année, au cas de Halle)',
    question: 'Sam, 05/12/2026 : « fix all the missing datas ». L’an dernier, Matière, Pertes et Résultat vides ; Webshop « 16 · 0 » ; janvier sans vente à « −20 000 € ». Banc, données fictives qui reproduisent la situation de Halle.',
    largeur: 1166,
    lignes: [[
      { t: 'Aujourd’hui', s: 'le résumé mensuel de TF Buddy tel quel : matière, pertes et résultat à null ; 2025 sans vente ; janvier = frais fixes', f: 'avant.png' },
      { t: 'Proposé (choix de Sam du 05/12)', s: 'matière et pertes calculées mois par mois (ventes par produit, pertes déclarées) ; le résultat reste celui de TF Buddy ; « L’an dernier » masqué', f: 'apres.png' },
    ]],
  }, 'planche.png');
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
