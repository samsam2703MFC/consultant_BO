/* Demande de Sam du 05/12/2026, devant dashboard › Assistant IA : « mettre la jauge de token disponible (500 euros) par
 * magasins ». L'avant et l'après, RIEN N'EST CODÉ : l'après est dessiné dans la vraie page (HTML et CSS injectés).
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (panel/tools/videos/mock.js : « Magasin démo », chiffres
 * fictifs) ; l'équipe des agents : la réponse que le vrai code du serveur calcule sur une fausse réponse de Troop
 * (demandes-2026-12-05/assistant-boutons/fabriquer.php). Les montants de la jauge sont fictifs.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/assistant-jauge-budget/capturer.cjs <banc>
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, BANC = process.argv[2], PORT = process.env.FILM_PORT || 8099;
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!BANC || !fs.existsSync(path.join(BANC, 'equipe.json'))) { console.error('usage : node capturer.cjs <dossier du banc>'); process.exit(2); }

const CSS = `
.ag-h > b{white-space:nowrap}.ag-h span.t{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.jb{display:inline-flex;align-items:center;gap:9px;margin-left:auto;flex:none;font-size:12px;color:var(--color-text-muted);cursor:help;position:relative;white-space:nowrap}
.jb + .ia-modes{margin-left:14px}
.jb b{font-weight:400;font-size:12px;color:var(--color-text);font-variant-numeric:tabular-nums}
.jb .b{width:96px;height:6px;border-radius:999px;background:var(--color-background-secondary);overflow:hidden}
.jb .b i{display:block;height:100%;border-radius:999px;background:#3f7a52}
.jb.bas b{color:#7A5207}.jb.bas .b i{background:#E39A1F}
.jb.vide b{color:#A32014}.jb.vide .b i{background:#D93A2B}
.jb .bulle{position:absolute;right:0;top:calc(100% + 8px);width:310px;white-space:normal;background:var(--color-surface,#fff);border:1px solid var(--color-border,#e4ddd2);border-radius:8px;padding:10px 12px;font-size:12px;line-height:1.5;color:var(--color-text);z-index:5}
.jb .bulle table{width:100%;border-collapse:collapse;margin-top:6px}.jb .bulle td{padding:2px 0;font-variant-numeric:tabular-nums}.jb .bulle td:last-child{text-align:right}
.jb .bulle .m{color:var(--color-text-muted)}
.jb-fin{margin:0 22px 10px;font-size:12.5px;color:#A32014}
`;
/** La jauge : ce qui reste du budget du mois (montré), sa barre, et la bulle du survol. */
function jauge(reste, budget, bulle) {
  const pct = Math.round(reste / budget * 100), etat = reste <= 0 ? ' vide' : (pct <= 20 ? ' bas' : '');
  const t = reste <= 0 ? '<b>Budget IA de décembre épuisé</b>' : `Budget IA <span class="b"><i style="width:${pct}%"></i></span> <b>reste ${reste}&nbsp;€</b> sur ${budget}&nbsp;€`;
  const b = !bulle ? '' : `<span class="bulle">Le budget IA de votre magasin pour décembre. Il repart à ${budget}&nbsp;€ le 1<sup>er</sup> janvier.
    <table><tr><td>Questions aux agents</td><td>${bulle[0]}&nbsp;€</td></tr><tr><td>Posts écrits avec Trooper</td><td>${bulle[1]}&nbsp;€</td></tr><tr><td>Publicité des posts</td><td>${bulle[2]}&nbsp;€</td></tr>
    <tr class="m"><td>Utilisé en décembre</td><td>${budget - reste}&nbsp;€</td></tr></table></span>`;
  return `<span class="jb${etat}">${t}${b}</span>`;
}

async function page(b, vp) {
  const { ctx } = await nouveauContexte(b, { viewport: vp || { width: 1440, height: 760 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(BANC, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  const p = await ctx.newPage(); p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`http://127.0.0.1:${PORT}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' + CSS });
  await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-g img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 30000 });
  await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 700); await p.waitForTimeout(400);
  return p;
}
const photo = async (p, nom, h) => { await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: p.viewportSize().width, height: h || 470 } }); console.log('✓', nom, p.err.length ? p.err : ''); };
const poser = (p, html) => p.evaluate(h => { document.querySelectorAll('.jb').forEach(x => x.remove()); document.querySelector('.ag-h .ia-modes').insertAdjacentHTML('beforebegin', h); }, html);

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  let p = await page(b);
  await photo(p, 'avant');
  await poser(p, jauge(412, 500)); await photo(p, 'apres-1-arrivee');
  await poser(p, jauge(412, 500, [31, 12, 45])); await photo(p, 'apres-2-survol');
  await poser(p, jauge(60, 500)); await photo(p, 'apres-3-bientot-epuise');
  // Épuisé : la question est fermée, les « à faire » (des règles, sans modèle) restent.
  await poser(p, jauge(0, 500));
  await p.evaluate(() => { const z = document.querySelector('#db-ia-page input[type=text], #db-ia-page textarea, #db-ia-page .ia-q input'); const bt = [...document.querySelectorAll('#db-ia-page button')].find(x => /Demander/.test(x.textContent));
    if (z) { z.placeholder = 'Le budget IA de décembre est épuisé : vos agents répondent de nouveau le 1ᵉʳ janvier'; z.disabled = true; z.style.background = 'var(--color-background-secondary)'; }
    if (bt) { bt.disabled = true; bt.style.opacity = '.45'; }
    document.querySelectorAll('#db-ia-page .ia-tuiles button, #db-ia-page [data-iaq]').forEach(x => { x.style.opacity = '.45'; x.style.pointerEvents = 'none'; }); });
  await photo(p, 'apres-4-epuise');
  await b.close();
})();
