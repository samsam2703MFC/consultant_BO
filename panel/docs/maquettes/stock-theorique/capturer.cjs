/* « L'acheteur : le stock théorique et les livraisons à réceptionner » (04/12/2026) : l'avant et l'après de la fiche de
 * l'acheteur dans Assistant. Le vrai dashboard (site assemblé, 127.0.0.1:8120), magasin 2 (Corbais), la production lue
 * en GET ; l'équipe vient du banc de assistant-agents (banc/banc.php). Avant : les trois questions d'hier. Après : les
 * nouvelles, et la ligne « à faire » des commandes arrivées — un EXEMPLE (les commandes fournisseurs de TF Buddy ne se
 * lisent que du serveur), dit comme tel dans la capture.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
 *   php panel/docs/maquettes/assistant-agents/banc/banc.php <banc>
 *   node panel/docs/maquettes/stock-theorique/capturer.cjs <banc> */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const BASE = 'http://127.0.0.1:8120', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const BANC = process.argv[2], METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!BANC || !fs.existsSync(path.join(BANC, 'equipe.json'))) { console.error('usage : node capturer.cjs <dossier du banc>'); process.exit(2); }
const AVANT = ['Mes pertes sont-elles trop hautes ?', 'Sur quels produits ma marge est-elle la plus faible ?', 'Que dois-je surveiller dans mes commandes ?'];
const EXEMPLE = { faire: 'Réceptionner la commande arrivée', raison: 'Fournisseur (exemple), attendue hier', vue: 'cmdfour', bouton: 'Ouvrir les commandes' };
const equipe = quand => { const E = JSON.parse(fs.readFileSync(path.join(BANC, 'equipe.json'), 'utf8'));
  const a = E.agents.find(x => x.id === 'acheteur');
  if (quand === 'avant') { a.questions = AVANT; a.aFaire = []; } else { a.aFaire = [EXEMPLE].concat(a.aFaire || []).slice(0, 3); }
  return JSON.stringify(E); };

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  for (const quand of ['avant', 'apres']) {
    const ctx = await b.newContext({ locale: 'fr-BE', viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
    await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
      return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      if (pa === '/assistant/magasin/equipe') { return r.fulfill({ status: 200, contentType: 'application/json', body: equipe(quand) }); }
      if (pa === '/assistant/magasin/questions') { return r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(path.join(BANC, 'questions.json')) }); }
      try {
        const res = await fetch(PROD + pa + u.search, { headers: { 'Content-Type': 'application/json' }, signal: AbortSignal.timeout(30000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(quand + ' : ' + e.message));
    await p.goto(BASE + '/dashboard/?shop=2&vue=assistant&date=2026-12-04', { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.waitForLoadState('networkidle', { timeout: 60000 }).catch(() => {});
    await p.click('[data-iaagent="acheteur"]'); await p.waitForSelector('.ag-d');
    await p.mouse.move(5, 5);   // la carte au survol ne couvre pas la fiche
    await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-g img, .ag-d img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 60000 });
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(500);
    await p.evaluate(() => window.scrollTo(0, 0));
    await p.screenshot({ path: path.join(OUT, quand + '.png') });
    console.log('✓', quand, '—', await p.$eval('.ag-d', e => e.innerText.replace(/\s+/g, ' ').slice(0, 420)));
    if (quand === 'apres') {
      await p.click('.ag-d [data-agaller="cmdfour"]');
      await p.waitForFunction(() => new URL(location.href).searchParams.get('vue') === 'cmdfour', null, { timeout: 20000 });
      console.log('  « Ouvrir les commandes » mène à la vue', new URL(p.url()).searchParams.get('vue'));
    }
    await ctx.close();
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
