/* « Trooper dans l'assistant IA » — le CODE (09/12/2026), au banc : la vraie page du dashboard (le site assemblé), la fausse
 * API des vidéos (« Magasin démo », chiffres fictifs) et l'équipe que le vrai code calcule sur une fausse réponse de Troop
 * (equipe.json et rapport-*.json du banc, comme capturer.cjs). Rien en ligne.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/assistant-trooper/capturer-code.cjs <banc>
 *
 * code-1-arrivee.png : un agent choisi dans la frise, l'onglet « À faire » ouvert ;
 * code-2-reponse.png : après une question (« Sa réponse », la conversation à gauche, « Écouter ») ;
 * code-3-budget-epuise.png : le budget du mois épuisé (ni micro, ni « Écouter », la question fermée). */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, BANC = process.argv[2];
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!BANC || !fs.existsSync(path.join(BANC, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <banc>'); process.exit(2); }
const EQUIPE = JSON.parse(fs.readFileSync(path.join(BANC, 'equipe.json'), 'utf8'));
const BUDGET = { lu: true, mois: '2026-11', moisNom: 'novembre', budget: 500, depense: 88, reste: 412, pct: 18, epuise: false, revient: '1ᵉʳ décembre', detail: { questions: 31, textes: 22, pub: 35, voix: 0.4 } };

async function dashboard(b, { epuise } = {}) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(JSON.stringify(EQUIPE)); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; }); return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/rapport*', r => { const a = new URL(r.request().url()).searchParams.get('agent'), f = path.join(BANC, 'rapport-' + a + '.json');
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(f) }) : r.fulfill({ json: {} }); });
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ json: epuise ? Object.assign({}, BUDGET, { depense: 500, reste: 0, pct: 100, epuise: true }) : BUDGET }));
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`http://127.0.0.1:8099/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-g img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 30000 });
  await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880);
  return p;
}
const photo = async (p, nom) => { await p.mouse.move(5, 880); await p.waitForTimeout(500); await p.evaluate(() => window.scrollTo(0, 0)); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom, p.err.length ? p.err : ''); };

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  // 1. L'arrivée sur un agent : « À faire » ouvert, son constat d'ouverture à gauche.
  let p = await dashboard(b);
  await p.click('[data-iaagent="specialiste-vente"]');
  await p.waitForSelector('.tq .ag-d-k[data-part="faire"] table', { timeout: 30000 });
  await p.waitForFunction(() => !/Je lis/.test(document.querySelector('.ag-d-k').textContent));
  const etat1 = await p.evaluate(() => ({ onglet: document.querySelector('.tq-o .on').textContent, ouv: document.querySelector('.tq-ouv').textContent, mic: !!document.querySelector('[data-iamic]') }));
  console.log('  arrivée :', JSON.stringify(etat1));
  await photo(p, 'code-1-arrivee');
  // 2. Une question toute prête : « Sa réponse » s'ouvre, la conversation à gauche, « Écouter » sous la réponse.
  await p.click('.tq-sug .tq-q');
  await p.waitForSelector('.tq-r .ia-rep h3', { timeout: 30000 });
  const etat2 = await p.evaluate(() => ({ onglet: document.querySelector('.tq-o .on').textContent, bulles: document.querySelectorAll('.tq-b').length, ecouter: !!document.querySelector('[data-iaecoute]') }));
  console.log('  réponse :', JSON.stringify(etat2));
  await photo(p, 'code-2-reponse');
  await p.context().close();
  // 3. Le budget épuisé : la question fermée, ni micro ni questions toutes prêtes ; À faire et le rapport restent.
  p = await dashboard(b, { epuise: true });
  await p.click('[data-iaagent="specialiste-vente"]');
  await p.waitForSelector('.tq .ag-d-k table', { timeout: 30000 });
  const etat3 = await p.evaluate(() => ({ ferme: document.querySelector('#db-ia-page').classList.contains('ia-ferme'), mic: !!document.querySelector('[data-iamic]'), sug: !!document.querySelector('.tq-sug'), ph: document.querySelector('.tq-s input').placeholder }));
  console.log('  épuisé :', JSON.stringify(etat3));
  await photo(p, 'code-3-budget-epuise');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
