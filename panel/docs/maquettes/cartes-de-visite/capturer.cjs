/* Maquette « Cartes de visite » dans le dashboard franchisé (10/12/2026).
 * Avant : le vrai dashboard (site assemblé servi en local, lectures GET relayées vers la production, aucune écriture),
 * magasin 3 (Gosselies), Marketing › QR codes. Après : le même écran, la maquette posée par-dessus (maquette.css, .js).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/cartes-de-visite/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', SHOP = 3;
const M = JSON.parse(fs.readFileSync(path.join(OUT, 'donnees.json'), 'utf8'));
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
  await p.goto(`http://127.0.0.1:8098/dashboard/?shop=${SHOP}&vue=qr`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 }); await p.waitForTimeout(9000);
  await p.evaluate(() => document.fonts.ready);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  const ajuster = async () => { for (let i = 0; i < 4; i++) { const need = await p.evaluate(() => { let t = 0;
      document.querySelectorAll('#db-rail, #db-rail *').forEach(e => { if (e.scrollHeight > e.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(e).overflowY)) { t = Math.max(t, e.scrollHeight - e.clientHeight); } });
      return t ? Math.ceil(window.innerHeight + t + 8) : 0; }); if (!need) { break; } await p.setViewportSize({ width: 1440, height: need }); await p.waitForTimeout(400); } };
  const shot = async (nom) => { await ajuster(); await p.evaluate(() => window.scrollTo(0, 0)); const h = p.viewportSize().height;
    await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: h } }); console.log('✓', nom, h); };
  await shot('1-avant');

  await p.addScriptTag({ url: 'http://127.0.0.1:8098/assets/vendor/qrcode/qrcode.js' });
  await p.addStyleTag({ content: fs.readFileSync(path.join(OUT, 'maquette.css'), 'utf8') });
  await p.addScriptTag({ content: fs.readFileSync(path.join(OUT, 'maquette.js'), 'utf8') });
  const O = { recto: 'couleur', qr: 'webshop', horaires: true, nom: true };
  await p.evaluate(a => { window.MQ.rail(true); window.MQ.page(a[0], a[1]); }, [M, O]);
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(800);
  await shot('2-apres');
  await p.evaluate(a => { window.MQ.page(a[0], a[1]); }, [M, { ...O, recto: 'papier', qr: 'maps' }]);
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(500);
  await shot('3-apres-papier-maps');

  // La planche A4 telle qu'elle sort de l'imprimante du magasin (rectos puis versos).
  const css = fs.readFileSync(path.join(OUT, 'maquette.css'), 'utf8');
  for (const face of ['recto', 'verso']) {
    const html = await p.evaluate(a => window.MQ.planche(a[0], a[1], a[2]), [M, O, face]);
    const q = await ctx.newPage(); await q.setViewportSize({ width: 820, height: 1140 });
    await q.goto('http://127.0.0.1:8098/dashboard/', { waitUntil: 'commit' }).catch(() => {});
    await q.setContent(`<html><head><style>body{margin:0;background:#ddd;display:flex;justify-content:center;padding:10px}${css}</style></head><body>${html}</body></html>`);
    await q.addStyleTag({ content: `@font-face{font-family:'CvGotham';src:url(http://127.0.0.1:8098/assets/ds/fonts/Gotham_Book.otf)}@font-face{font-family:'CvVank';src:url(http://127.0.0.1:8098/assets/ds/fonts/GC_Vank.ttf)}` });
    await q.evaluate(() => document.fonts.ready); await q.waitForTimeout(800);
    await q.screenshot({ path: path.join(OUT, `4-planche-${face}.png`), fullPage: true }); await q.close(); console.log('✓ planche', face);
  }

  const c = await b.newPage({ viewport: { width: 2200, height: 800 }, deviceScaleFactor: 1 });
  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, n)).toString('base64');
  const fig = (t, n, st) => `<figure style="margin:0;flex:1;${st || ''}"><figcaption style="margin-bottom:10px">${t}</figcaption><img src="${img(n)}" style="width:100%;border:1px solid #ddd;background:#fff"></figure>`;
  const corps = 'margin:0;padding:24px;background:#f3efe8;font:600 22px system-ui;display:flex;gap:24px;align-items:flex-start';
  await c.setContent(`<body style="${corps}">${fig('Avant', '1-avant.png')}${fig('Après : l’entrée « Cartes de visite » et sa page', '2-apres.png')}</body>`);
  await c.waitForTimeout(300); await c.screenshot({ path: path.join(OUT, '0-avant-apres.png'), fullPage: true }); console.log('✓ 0-avant-apres');
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
