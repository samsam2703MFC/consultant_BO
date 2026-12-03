/* Maquette « Caisse » (module 2 du transfert de TF Buddy, 03/12/2026).
 * Avant : le vrai dashboard (site assemblé servi en local, lectures GET relayées vers la production, aucune écriture),
 * magasin 3, Les chiffres › Semaine. Après : le même dashboard, les pages proposées dessinées par-dessus (maquette.css,
 * maquette.js), avec les vrais tickets du magasin (tickets-gosselies.json, lus le 03/12/2026).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/caisse/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BASE = 'http://127.0.0.1:8098/dashboard/?shop=3';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    try {
      const res = await fetch(PROD + pa, { signal: AbortSignal.timeout(60000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'maquette : ' + e.message } }); }
  });
  const CSS = fs.readFileSync(path.join(OUT, 'maquette.css'), 'utf8'), JS = fs.readFileSync(path.join(OUT, 'maquette.js'), 'utf8');
  const TK = fs.readFileSync(path.join(OUT, 'tickets-gosselies.json'), 'utf8');
  await p.goto(BASE + '&vue=semaine', { waitUntil: 'domcontentloaded' });
  await p.evaluate(() => localStorage.removeItem('db.railOuv'));
  await p.waitForSelector('#db-rail', { timeout: 90000 }); await p.waitForTimeout(12000);
  await p.evaluate(() => document.fonts.ready);
  const shot = async (nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await shot('1-avant');
  await p.addStyleTag({ content: CSS }); await p.addScriptTag({ content: 'window.__MA_TICKETS = ' + TK + ';' }); await p.addScriptTag({ content: JS });
  console.log('données', await p.evaluate(() => window.MA.donnees()));
  const pages = [['tickets', '2-apres-tickets'], ['ticketOuvert', '3-apres-ticket-detail'], ['rattacher', '4-apres-rattacher-client'], ['corriger', '5-apres-corriger-un-ticket'],
    ['corrections', '6-apres-corrections'], ['controle', '7-apres-controle'], ['controleOuvert', '8-apres-controle-comparer']];
  for (const [f, nom] of pages) { await p.evaluate(f2 => window.MA[f2](), f); await shot(nom); }
  // Avant | après, côte à côte.
  const c = await b.newPage({ viewport: { width: 2200, height: 800 }, deviceScaleFactor: 1 });
  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, n + '.png')).toString('base64');
  await c.setContent(`<body style="margin:0;padding:24px;background:#f3efe8;font:600 22px system-ui;display:flex;gap:24px;align-items:flex-start">
    <figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">Avant : Les chiffres, sans Caisse</figcaption><img src="${img('1-avant')}" style="width:100%;border:1px solid #ddd"></figure>
    <figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">Après : Les chiffres › Caisse › Tickets</figcaption><img src="${img('3-apres-ticket-detail')}" style="width:100%;border:1px solid #ddd"></figure></body>`);
  await c.waitForTimeout(300); await c.screenshot({ path: path.join(OUT, '0-avant-apres.png'), fullPage: true }); console.log('✓ 0-avant-apres');
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
