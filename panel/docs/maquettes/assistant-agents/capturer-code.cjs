/* « Assistant : l'équipe des agents », LE CODE (04/12/2026, Sam : « V1, 2 gris, 3 règles, 4 ok, code-le ») : les captures
 * de l'écran codé. Le vrai dashboard (site assemblé, 127.0.0.1:8120), magasin 2 (Corbais), la production lue en GET.
 * Les deux lectures nouvelles (/assistant/magasin/equipe, /assistant/magasin/questions) ne sont pas encore en ligne :
 * elles viennent du banc (banc/banc.php : un Troop local qui mesure sur la production, puis le module du dashboard).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
 *   php panel/docs/maquettes/assistant-agents/banc/banc.php <banc>
 *   node panel/docs/maquettes/assistant-agents/capturer-code.cjs <banc> */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const BASE = 'http://127.0.0.1:8120', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const BANC = process.argv[2], METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
const URL_PAGE = BASE + '/dashboard/?shop=2&vue=assistant&date=2026-12-04';
if (!BANC || !fs.existsSync(path.join(BANC, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <dossier du banc>'); process.exit(2); }

async function contexte(b, opt) {
  const ctx = await b.newContext(Object.assign({ locale: 'fr-BE' }, opt));
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/assistant/magasin/equipe') { return r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(path.join(BANC, 'equipe.json')) }); }
    if (pa === '/assistant/magasin/questions') { return r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(path.join(BANC, 'questions.json')) }); }
    try {
      const res = await fetch(PROD + pa + u.search, { headers: { 'Content-Type': 'application/json' }, signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  return ctx;
}
const pret = async p => { await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-g img, .ag-d img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 60000 });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(500); };

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  // --- au bureau
  let ctx = await contexte(b, { viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
  let p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  await p.goto(URL_PAGE, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForLoadState('networkidle', { timeout: 60000 }).catch(() => {});
  const photo = async (nom, pleine) => { await pret(p); await p.evaluate(() => window.scrollTo(0, 0)); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!pleine }); console.log('✓', nom); };
  await photo('code-arrivee');
  await p.hover('[data-iaagent="controle-qualite"]'); await p.waitForSelector('[data-iaagent="controle-qualite"] .ag-s', { state: 'visible' });
  await p.screenshot({ path: path.join(OUT, 'code-survol.png') }); console.log('✓ code-survol');
  console.log('  carte au survol :', await p.$eval('[data-iaagent="controle-qualite"] .ag-s', e => e.innerText.replace(/\s+/g, ' ')));
  await p.hover('[data-iaagent="community-manager"]'); await p.waitForSelector('[data-iaagent="community-manager"] .ag-s', { state: 'visible' });
  console.log('  la dernière carte tient dans la page :', await p.evaluate(() => { const c = document.querySelector('[data-iaagent="community-manager"] .ag-s').getBoundingClientRect(), g = document.getElementById('db-ia-page').getBoundingClientRect(); return c.right <= g.right && c.left >= g.left && c.bottom <= g.bottom; }));
  await p.mouse.move(5, 5);
  await p.click('[data-iaagent="controle-qualite"]'); await p.waitForSelector('.ag-d');
  await photo('code-clic');
  console.log('  panneau :', await p.$eval('.ag-d', e => e.innerText.replace(/\s+/g, ' ').slice(0, 400)));
  await p.click('[data-iaagent="formateur"]'); await p.waitForFunction(() => document.querySelector('.ag-d-q b').textContent === 'Formateur');
  await photo('code-clic-reseau');
  await p.click('[data-iaagent="formateur"]'); await p.waitForFunction(() => !document.querySelector('.ag-d'));
  console.log('  second clic : le panneau se referme');
  await p.click('[data-iaagent="directeur-financier"]'); await p.waitForSelector('.ag-d');
  await p.click('.ag-d [data-agaller]'); await p.waitForFunction(() => new URL(location.href).searchParams.get('vue') !== 'assistant', null, { timeout: 20000 });
  console.log('  « ' + 'Voir ma semaine' + ' » mène à la vue', new URL(p.url()).searchParams.get('vue'));
  await p.goto(URL_PAGE, { waitUntil: 'domcontentloaded' }); await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('[data-iaagent="specialiste-vente"]'); await p.click('.ag-h [data-iamode="a"]'); await p.waitForSelector('#db-ia-page .ia-corps');
  await photo('code-conversation');
  // --- Paramètres : plus de « Ton de l'assistant »
  console.log('  Paramètres, « Ton de l’assistant » :', await p.evaluate(() => /Ton de l.assistant/.test(document.body.innerHTML) ? 'ENCORE LÀ' : 'retiré'));
  await ctx.close();
  // --- au téléphone : la fenêtre
  ctx = await contexte(b, pw.devices['iPhone 13']);
  p = await ctx.newPage();
  p.on('pageerror', e => err.push('tél. : ' + e.message));
  // Au téléphone, l'assistant s'ouvre depuis le dossier de formation (« Demander au Formateur ») : la fenêtre, sur lui.
  await p.goto(BASE + '/dashboard/?shop=2&vue=formation&date=2026-12-04', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-fs-prof]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForLoadState('networkidle', { timeout: 60000 }).catch(() => {});
  await p.evaluate(() => document.querySelector('[data-fs-prof]').click());
  await p.waitForSelector('#db-ia .ag-g', { timeout: 30000 });
  await pret(p); await p.screenshot({ path: path.join(OUT, 'code-telephone-conversation.png') }); console.log('✓ code-telephone-conversation');
  await p.click('#db-ia [data-iamode="b"]'); await p.waitForSelector('#db-ia .ia-defile');
  await p.evaluate(() => document.querySelector('#db-ia [data-iaagent="controle-qualite"]').click()); await p.waitForFunction(() => { const b = document.querySelector('#db-ia .ag-d-q b'); return b && b.textContent === 'Contrôle qualité'; });
  await pret(p); await p.screenshot({ path: path.join(OUT, 'code-telephone-clic.png') }); console.log('✓ code-telephone-clic');
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
