/* Maquette « Le rail et ses onglets pour reprendre TF Buddy » (03/12/2026).
 * Avant : le vrai dashboard (site assemblé servi en local, lectures GET relayées vers la production, aucune écriture),
 * magasin 3, l'Opérationnel. Après : le même écran, le rail proposé dessiné par-dessus (maquette.css, maquette.js).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/rail-transfert-tfb/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  // Assez haut pour que le rail tienne entier, avant comme après.
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1900 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    try {
      const res = await fetch(PROD + pa, { signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'maquette : ' + e.message } }); }
  });
  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=ops', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 }); await p.waitForTimeout(9000);
  await p.evaluate(() => document.fonts.ready);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  // La hauteur utile : le bas du rail (le coffre-fort), pour couper la capture juste dessous.
  const bas = () => p.evaluate(() => { const r = document.getElementById('db-rail'), g = r.querySelector('.sidebar__groups');
    return Math.ceil(Math.max(r.querySelector('.db-rail-bas').getBoundingClientRect().bottom, g.getBoundingClientRect().top + g.scrollHeight) + 16); });
  // Le rail est fixé à la hauteur de la fenêtre : la fenêtre grandit jusqu'à ce que le rail tienne entier.
  const ajuster = async () => { for (let i = 0; i < 3; i++) { const need = await p.evaluate(() => { const r = document.getElementById('db-rail'), g = r.querySelector('.sidebar__groups');
      return Math.ceil(window.innerHeight + g.scrollHeight - g.clientHeight + 8); }); if (need <= (p.viewportSize().height)) { break; } await p.setViewportSize({ width: 1440, height: need }); await p.waitForTimeout(400); } };
  const shot = async (nom) => { await ajuster(); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: await bas() } }); console.log('✓', nom, p.viewportSize().height); };
  await shot('1-avant');
  const CSS = fs.readFileSync(path.join(__dirname, 'maquette.css'), 'utf8'), JS = fs.readFileSync(path.join(__dirname, 'maquette.js'), 'utf8');
  await p.addStyleTag({ content: CSS }); await p.addScriptTag({ content: JS });
  await p.evaluate(() => { window.MR.rail('A', 'ops'); window.MR.barre(); }); await p.waitForTimeout(300);
  await shot('2-apres-A-rail');
  await p.evaluate(() => { window.MR.rail('B', 'ops'); }); await p.waitForTimeout(300);
  await shot('3-apres-B-replie');
  await p.evaluate(() => { window.MR.rail('A', ''); window.MR.plan(); }); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, '4-plan.png'), fullPage: true }); console.log('✓ 4-plan');
  // Avant | après, côte à côte.
  const c = await b.newPage({ viewport: { width: 2200, height: 800 }, deviceScaleFactor: 1 });
  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, n + '.png')).toString('base64');
  await c.setContent(`<body style="margin:0;padding:24px;background:#f3efe8;font:600 22px system-ui;display:flex;gap:24px;align-items:flex-start">
    <figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">Avant</figcaption><img src="${img('1-avant')}" style="width:100%;border:1px solid #ddd"></figure>
    <figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">Après (A)</figcaption><img src="${img('2-apres-A-rail')}" style="width:100%;border:1px solid #ddd"></figure></body>`);
  await c.waitForTimeout(300); await c.screenshot({ path: path.join(OUT, '0-avant-apres.png'), fullPage: true }); console.log('✓ 0-avant-apres');
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
