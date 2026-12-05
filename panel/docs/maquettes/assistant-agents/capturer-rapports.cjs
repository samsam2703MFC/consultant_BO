/* « Spécialiste vente : les offres, rajouter ; Spécialiste marketing : informe sur les promotions en cours et fait un
 * rapport ; Contrôle qualité : suit les notes des contrôles ; Formateur : les produits en attente de validation de
 * formation » (05/12/2026, Sam) : l'agent cliqué, avant (l'équipe d'aujourd'hui, sans rapport) et après (les nouvelles
 * fonctions, et le rapport calculé par rapports-banc.php sur les réponses réelles du magasin). Le vrai dashboard (site
 * assemblé, 127.0.0.1:8120), magasin 2.
 *   php panel/docs/maquettes/assistant-agents/rapports-banc.php <dossier>
 *   node panel/docs/maquettes/assistant-agents/capturer-rapports.cjs <dossier> avant|apres
 * « rajoute dans le spécialiste des ventes tout ce qui a trait au développement bureau, livraison… » (05/12/2026) : un
 * seul agent, et le nom de la capture, se donnent après — le rapport d'avant (les offres seules, rapport-<agent>.json
 * du banc d'avant) puis celui d'après :
 *   node … <dossier> apres specialiste-vente bureaux-avant      puis, le banc relancé :   … apres specialiste-vente bureaux-apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const BASE = 'http://127.0.0.1:8120', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const DOS = process.argv[2], QUAND = process.argv[3] === 'avant' ? 'avant' : 'apres', METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
const SEUL = process.argv[4] || '', NOM = process.argv[5] || QUAND;
const AGENTS = SEUL ? [SEUL] : ['specialiste-vente', 'specialiste-marketing', 'controle-qualite', 'formateur'];
if (!DOS || !fs.existsSync(path.join(DOS, QUAND + '.json'))) { console.error('usage : node capturer-rapports.cjs <dossier> avant|apres'); process.exit(2); }
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [], demandes = [];
  const ctx = await b.newContext({ locale: 'fr-BE', viewport: { width: 1440, height: SEUL ? 1500 : 1000 }, deviceScaleFactor: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/assistant/magasin/equipe') { return r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(path.join(DOS, QUAND + '.json')) }); }
    if (pa === '/assistant/magasin/rapport') {
      demandes.push(u.search);
      const f = path.join(DOS, 'rapport-' + path.basename(u.searchParams.get('agent') || '') + '.json');
      await new Promise(ok => setTimeout(ok, 250));   // le temps d'une lecture : l'écran montre d'abord « Je lis… »
      return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, json: { error: 'route inconnue' } });
    }
    try {
      const res = await fetch(PROD + pa + u.search, { headers: { 'Content-Type': 'application/json' }, signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE + '/dashboard/?shop=2&vue=assistant', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForLoadState('networkidle', { timeout: 60000 }).catch(() => {});
  await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-g img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 60000 });
  await p.evaluate(() => document.fonts.ready);
  for (const id of AGENTS) {
    await p.click(`.ag-g [data-iaagent="${id}"]`);
    await p.waitForSelector('.ag-d .ag-d-k', { timeout: 10000 });
    if (QUAND === 'apres') {
      // la question en cours de frappe reste quand le rapport arrive
      const saisie = await p.$('.ag-d input');
      if (saisie) { await saisie.fill('ma question en cours'); }
      await p.waitForSelector('.ag-d .ag-rap', { timeout: 10000 });
      if (saisie) { const v = await p.$eval('.ag-d input', e => e.value); if (v !== 'ma question en cours') { err.push(id + ' : la saisie a été effacée à l’arrivée du rapport'); } await p.$eval('.ag-d input', e => { e.value = ''; }); }
    }
    await p.mouse.move(720, SEUL ? 1490 : 990); await p.waitForTimeout(400);
    const zone = await p.evaluate(() => { const g = document.querySelector('#db-ia-page').getBoundingClientRect(), d = document.querySelector('.ag-d').getBoundingClientRect();
      return { x: Math.max(0, g.x - 8), y: Math.max(0, g.y - 8), width: g.width + 16, height: Math.min(innerHeight - 20, d.bottom - g.y + 24) }; });
    await p.screenshot({ path: path.join(OUT, 'rapport-' + id + '-' + NOM + '.png'), clip: zone }); console.log('✓ rapport-' + id + '-' + NOM);
    if (QUAND === 'apres') {
      console.log('   ', (await p.$$eval('.ag-d .ag-d-k tr', T => T.map(t => [...t.children].map(c => c.textContent.trim()).filter(Boolean).join(' | ')))).join('\n    '));
    }
    await p.click(`.ag-g [data-iaagent="${id}"]`);   // refermer
  }
  if (QUAND === 'apres' && SEUL) {
    // chaque bouton du rapport ouvre sa page
    await p.click(`.ag-g [data-iaagent="${SEUL}"]`); await p.waitForSelector('.ag-d .ag-rap');
    const vues = await p.$$eval('.ag-d .ag-d-k [data-agaller]', B => [...new Set(B.map(x => x.dataset.agaller))]);
    for (const [i, vue] of vues.entries()) {
      if (i) { await p.click(`.ag-g [data-iaagent="${SEUL}"]`); await p.waitForSelector('.ag-d .ag-rap'); }
      const nom = await p.$eval(`.ag-d .ag-d-k [data-agaller="${vue}"]`, e => e.textContent.trim());
      await p.click(`.ag-d .ag-d-k [data-agaller="${vue}"]`); await p.waitForTimeout(900);
      console.log('«', nom, '» mène à :', new URL(p.url()).search);
      await p.goto(BASE + '/dashboard/?shop=2&vue=assistant', { waitUntil: 'domcontentloaded' }); await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
    }
  }
  if (QUAND === 'apres' && !SEUL) {
    // un agent sans rapport n'en demande pas ; un bouton du rapport ouvre sa page
    await p.click('.ag-g [data-iaagent="acheteur"]'); await p.waitForSelector('.ag-d .ag-d-k');
    console.log('acheteur, sans rapport :', (await p.$('.ag-d .ag-rap')) ? 'UN RAPPORT (anormal)' : 'pas de rapport', '| demandes de rapport :', demandes.length, demandes.join(' '));
    await p.click('.ag-g [data-iaagent="specialiste-vente"]'); await p.waitForSelector('.ag-d .ag-rap');
    await p.click('.ag-d .ag-rap [data-agaller="offres"]'); await p.waitForTimeout(1200);
    console.log('« Ouvrir les offres » mène à :', new URL(p.url()).search);
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
