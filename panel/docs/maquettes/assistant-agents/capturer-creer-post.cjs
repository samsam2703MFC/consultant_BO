/* « Le community manager qui demande les posts doit relier directement vers l'onglet Créer un post » (04/12/2026, Sam) :
 * l'avant et l'après du panneau du community manager, et la preuve que le bouton ouvre l'onglet.
 * Le vrai dashboard (site assemblé, 127.0.0.1:8120), magasin 2 (Corbais). L'équipe : la réponse en ligne
 * (GET /assistant/magasin/equipe?shop=2) rangée dans <dossier>/avant.json ; <dossier>/apres.json est la même, avec la
 * règle nouvelle sur la ligne des posts (vue « social:publier », bouton « Créer un post »). L'espace boutique du
 * Marketing n'est pas joignable d'ici : son ouverture est retenue (la page demandée est notée), son cadre reste vide.
 *   node panel/docs/maquettes/assistant-agents/capturer-creer-post.cjs <dossier> */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const BASE = 'http://127.0.0.1:8120', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const DOS = process.argv[2], METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
const URL_PAGE = BASE + '/dashboard/?shop=2&vue=assistant';
if (!DOS || !fs.existsSync(path.join(DOS, 'apres.json'))) { console.error('usage : node capturer-creer-post.cjs <dossier>'); process.exit(2); }

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  for (const quand of ['avant', 'apres']) {
    const ouvertures = [];
    const ctx = await b.newContext({ locale: 'fr-BE', viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
    await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
      return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      if (pa === '/assistant/magasin/equipe') { return r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(path.join(DOS, quand + '.json')) }); }
      if (pa === '/dashboard/social/ouvrir') { ouvertures.push(u.searchParams.get('page')); return r.fulfill({ status: 200, json: { url: 'about:blank' } }); }
      try {
        const res = await fetch(PROD + pa + u.search, { headers: { 'Content-Type': 'application/json' }, signal: AbortSignal.timeout(30000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(quand + ' : ' + e.message));
    await p.goto(URL_PAGE, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.waitForLoadState('networkidle', { timeout: 60000 }).catch(() => {});
    await p.click('[data-iaagent="community-manager"]'); await p.waitForSelector('.ag-d'); await p.mouse.move(700, 880);
    await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-g img, .ag-d img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 60000 });
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400); await p.evaluate(() => window.scrollTo(0, 0));
    await p.screenshot({ path: path.join(OUT, 'creer-post-' + quand + '.png') });
    const boutons = await p.$$eval('.ag-d [data-agaller]', B => B.map(x => x.textContent.trim() + ' → ' + x.dataset.agaller));
    console.log('✓ creer-post-' + quand, '| boutons :', boutons.join(' ; '));
    await p.click('.ag-d [data-agaller]');
    await p.waitForFunction(() => new URL(location.href).searchParams.get('vue') === 'social', null, { timeout: 20000 });
    await p.waitForSelector('.rx-barre', { timeout: 20000 }); await p.waitForTimeout(600);
    const actif = await p.evaluate(() => { const a = document.querySelector('.rx-barre .on, .rx-barre [aria-selected="true"], .rx-barre .actif'); return a ? a.textContent.trim() : '(aucun onglet marqué) ' + document.querySelector('.rx-barre').innerHTML.slice(0, 300); });
    console.log('  le premier bouton mène à la vue', new URL(p.url()).searchParams.get('vue'), '| page demandée à l’espace boutique :', ouvertures.join(', ') || '—', '| onglet actif :', actif);
    if (quand === 'apres') {
      await p.screenshot({ path: path.join(OUT, 'creer-post-arrivee.png'), clip: { x: 0, y: 0, width: 1440, height: 300 } }); console.log('✓ creer-post-arrivee');
      // l'onglet n'est dit qu'une fois : le franchisé choisit ensuite, un rendu du dashboard ne le ramène pas
      const autre = await p.$('.rx-barre button:first-child, .rx-barre a:first-child');
      if (autre) { await autre.click(); await p.waitForTimeout(500); await p.evaluate(() => window.dispatchEvent(new Event('focus'))); await p.waitForTimeout(800);
        console.log('  après un clic sur le premier onglet, pages demandées :', ouvertures.join(', ')); }
      // la case « Aller à une page… » du rail connaît aussi l'onglet
      await p.goto(URL_PAGE, { waitUntil: 'domcontentloaded' }); await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
      const champ = await p.waitForSelector('input[placeholder^="Aller à une page"]', { timeout: 30000 });
      ouvertures.length = 0; await champ.fill('créer un post'); await p.waitForTimeout(400); await champ.press('Enter');
      await p.waitForFunction(() => new URL(location.href).searchParams.get('vue') === 'social', null, { timeout: 20000 }); await p.waitForTimeout(800);
      console.log('  « créer un post » dans la case du rail, Entrée → vue', new URL(p.url()).searchParams.get('vue'), '| page demandée :', ouvertures.join(', ') || '—');
    }
    await ctx.close();
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
