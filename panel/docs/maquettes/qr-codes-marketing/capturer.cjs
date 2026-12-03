/* Maquette « QR codes du magasin » (03/12/2026).
 * Avant : le vrai dashboard (site assemblé servi en local, lectures GET relayées vers la production, aucune écriture),
 * magasin 3, Marketing › Mon marketing. Après : le même écran, la maquette posée par-dessus (maquette.css, maquette.js).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/qr-codes-marketing/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', SHOP = 3;
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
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
  // La ligne du magasin dans /marketing/avis : sa fiche Google (placeId, url), sa note.
  const avis = await (await fetch(PROD + '/marketing/avis', { signal: AbortSignal.timeout(30000) })).json();
  const M = avis.magasins.find(x => String(x.id) === String(SHOP));

  await p.goto(`http://127.0.0.1:8098/dashboard/?shop=${SHOP}&vue=marketing`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 }); await p.waitForTimeout(9000);
  await p.evaluate(() => document.fonts.ready);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  // Le groupe Marketing est au bas du rail : le rail défile jusqu'en bas avant chaque capture.
  // Le groupe Marketing est au bas du rail, fixé à la hauteur de la fenêtre : la fenêtre grandit jusqu'à ce que le rail tienne entier.
  const ajuster = async () => { for (let i = 0; i < 4; i++) { const need = await p.evaluate(() => { let t = 0;
      document.querySelectorAll('#db-rail, #db-rail *').forEach(e => { if (e.scrollHeight > e.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(e).overflowY)) { t = Math.max(t, e.scrollHeight - e.clientHeight); } });
      return t ? Math.ceil(window.innerHeight + t + 8) : 0; }); if (!need) { break; } await p.setViewportSize({ width: 1440, height: need }); await p.waitForTimeout(400); } };
  const shot = async (nom) => { await ajuster(); await p.evaluate(() => window.scrollTo(0, 0)); const h = p.viewportSize().height;
    await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: h } }); console.log('✓', nom, h); };
  await shot('1-avant');

  await p.addScriptTag({ url: 'http://127.0.0.1:8098/assets/vendor/qrcode/qrcode.js' });
  await p.addStyleTag({ content: fs.readFileSync(path.join(__dirname, 'maquette.css'), 'utf8') });
  await p.addScriptTag({ content: fs.readFileSync(path.join(__dirname, 'maquette.js'), 'utf8') });

  // B d'abord (Mon marketing est encore à l'écran) : la bande en tête, pas d'entrée au rail.
  await p.evaluate(m => { window.MQ.bandeB(m); }, M); await p.waitForTimeout(300);
  await shot('3-apres-B-bande');
  // A : l'entrée « QR codes » au bout du groupe Marketing, sa page.
  await p.evaluate(m => { window.MQ.rail(true); window.MQ.pageA(m); }, M); await p.waitForTimeout(300);
  await shot('2-apres-A-page');

  // Les PNG exportés, tels que le franchisé les reçoit.
  const fichiers = [];
  for (const k of ['webshop', 'maps', 'avis']) {
    for (const st of ['seul', 'legende']) {
      const url = await p.evaluate(a => window.MQ.png(a[0], a[1], a[2]), [M, k, st]);
      const f = `png-${st}-${k}.png`; fs.writeFileSync(path.join(OUT, f), Buffer.from(url.split(',')[1], 'base64')); fichiers.push(f);
    }
  }
  console.log('✓ PNG', fichiers.join(', '));
  console.log('liens', JSON.stringify(await p.evaluate(m => { const L = window.MQ.liens(m); return Object.fromEntries(Object.entries(L).map(([k, v]) => [k, v.url])); }, M)));

  // Les planches : avant | après (A), puis les deux formats du PNG.
  const c = await b.newPage({ viewport: { width: 2200, height: 800 }, deviceScaleFactor: 1 });
  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, n)).toString('base64');
  const fig = (t, n, st) => `<figure style="margin:0;flex:1;${st || ''}"><figcaption style="margin-bottom:10px">${t}</figcaption><img src="${img(n)}" style="width:100%;border:1px solid #ddd;background:#fff"></figure>`;
  const corps = 'margin:0;padding:24px;background:#f3efe8;font:600 22px system-ui;display:flex;gap:24px;align-items:flex-start';
  await c.setContent(`<body style="${corps}">${fig('Avant', '1-avant.png')}${fig('Après (A) : l’entrée « QR codes » et sa page', '2-apres-A-page.png')}</body>`);
  await c.waitForTimeout(300); await c.screenshot({ path: path.join(OUT, '0-avant-apres.png'), fullPage: true }); console.log('✓ 0-avant-apres');
  await c.setContent(`<body style="${corps};flex-direction:column"><div style="display:flex;gap:24px;width:100%">${fig('PNG 1 · QR seul (1024 × 1024) — webshop', 'png-seul-webshop.png', 'flex:0 0 300px')}${fig('Maps', 'png-seul-maps.png', 'flex:0 0 300px')}${fig('Avis', 'png-seul-avis.png', 'flex:0 0 300px')}</div>
    <div style="display:flex;gap:24px;width:100%">${fig('PNG 2 · avec légende (1200 × 1500) — webshop', 'png-legende-webshop.png', 'flex:0 0 300px')}${fig('Maps', 'png-legende-maps.png', 'flex:0 0 300px')}${fig('Avis', 'png-legende-avis.png', 'flex:0 0 300px')}</div></body>`);
  await c.setViewportSize({ width: 1060, height: 800 });
  await c.waitForTimeout(300); await c.screenshot({ path: path.join(OUT, '4-png-exportes.png'), fullPage: true }); console.log('✓ 4-png-exportes');
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
