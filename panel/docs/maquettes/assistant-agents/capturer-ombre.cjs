/* « Mettre une ombre floue en dessous de leurs petits pieds avec la couleur de l'humeur, que ça se voie dès le premier
 * coup ; au survol il grandit de 30 % et l'étiquette de détail devient visible » (05/12/2026, Sam) : la rangée des
 * agents au repos et au survol. Le vrai dashboard (site assemblé, 127.0.0.1:8120), magasin 2 ; l'équipe est la réponse
 * en ligne (GET /assistant/magasin/equipe?shop=2) rangée dans <dossier>/avant.json.
 *   node panel/docs/maquettes/assistant-agents/capturer-ombre.cjs <dossier> avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const BASE = 'http://127.0.0.1:8120', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const DOS = process.argv[2], QUAND = process.argv[3] === 'avant' ? 'avant' : 'apres', METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !fs.existsSync(path.join(DOS, 'avant.json'))) { console.error('usage : node capturer-ombre.cjs <dossier> avant|apres'); process.exit(2); }
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const ctx = await b.newContext({ locale: 'fr-BE', viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/assistant/magasin/equipe') { return r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(path.join(DOS, 'avant.json')) }); }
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
  await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 5); await p.waitForTimeout(500);
  const zone = await p.evaluate(() => { const g = document.querySelector('#db-ia-page').getBoundingClientRect(); return { x: Math.max(0, g.x - 8), y: Math.max(0, g.y - 8), width: g.width + 16, height: 330 }; });
  await p.screenshot({ path: path.join(OUT, 'ombre-' + QUAND + '.png'), clip: zone }); console.log('✓ ombre-' + QUAND);
  const cible = (await p.$$eval('.ag-g [data-iaagent]', B => B.map(x => x.dataset.iaagent)))[2];
  await p.hover(`[data-iaagent="${cible}"] img`); await p.waitForSelector(`[data-iaagent="${cible}"] .ag-s`, { state: 'visible' }); await p.waitForTimeout(500);
  await p.screenshot({ path: path.join(OUT, 'ombre-' + QUAND + '-survol.png'), clip: zone }); console.log('✓ ombre-' + QUAND + '-survol (' + cible + ')');
  console.log('  portrait survolé :', await p.$eval(`[data-iaagent="${cible}"] img`, e => { const r = e.getBoundingClientRect(); return Math.round(r.width) + ' × ' + Math.round(r.height) + ' px'; }),
    '| un voisin :', await p.$eval('.ag-g [data-iaagent]:nth-child(6) img', e => { const r = e.getBoundingClientRect(); return Math.round(r.width) + ' × ' + Math.round(r.height) + ' px'; }));
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
