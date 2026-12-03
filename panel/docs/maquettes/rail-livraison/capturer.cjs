/* Maquette « Livraison dans le rail » (03/12/2026) : la structure de la page Tournées de TF Buddy (Tournées · horaires,
 * Sites de livraison, Bureaux, Clients des bureaux) reprise en quatre entrées du rail.
 * Avant : le vrai dashboard (site assemblé servi en local, lectures GET relayées vers la production, aucune écriture),
 * magasin 3, le module Clients branché sur le banc (TF Buddy simulé, données fictives).
 * Après : le même écran, la proposition dessinée par-dessus (maquette.css, maquette.js ; données fictives).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/rail-livraison/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const MODE = process.argv[2] || 'tout';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(() => { try { localStorage.setItem('pcl-onglet:3', 'bur'); } catch (e) { /* */ } });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    // Clients : le banc (TF Buddy simulé, magasin 3) ; le reste : la production, en lecture seule.
    const banc = pa.startsWith('/dashboard/clients') || pa.startsWith('/dashboard/tfb');
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    try {
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: { 'Content-Type': 'application/json' }, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'maquette : ' + e.message } }); }
  });
  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=clients', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.waitForSelector('.pcl-tabs', { timeout: 60000 }); await p.waitForTimeout(6000);
  await p.evaluate(() => document.fonts.ready);
  // L'annonce d'une vidéo, rangée ; le rail défile jusqu'à l'entrée allumée (Vendre › Clients).
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => { const a = document.querySelector('#db-rail .sidebar__item.is-active'); let s = a && a.parentElement;
    while (s && s !== document.body && !(s.scrollHeight > s.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(s).overflowY))) { s = s.parentElement; }
    if (a && s && s !== document.body) { s.scrollTop += a.getBoundingClientRect().top - s.getBoundingClientRect().top - 260; } });
  await p.waitForTimeout(200);
  await p.screenshot({ path: path.join(OUT, '1-avant.png') }); console.log('✓ 1-avant');
  if (MODE === 'avant') { console.log('erreurs', err.length ? err : 'aucune'); await b.close(); return; }
  const CSS = fs.readFileSync(path.join(__dirname, 'maquette.css'), 'utf8'), JS = fs.readFileSync(path.join(__dirname, 'maquette.js'), 'utf8');
  await p.addStyleTag({ content: CSS }); await p.addScriptTag({ content: JS });
  for (const [v, nom] of [['tournees', '2-apres-tournees'], ['tournee', '3-apres-tournee-ouverte'], ['sites', '4-apres-sites'], ['bureaux', '5-apres-bureaux'], ['membres', '6-apres-clients-des-bureaux']]) {
    await p.evaluate(x => window.ML.monter(x), v); await p.waitForTimeout(300);
    await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom);
  }
  // Avant | après, côte à côte.
  const c = await b.newPage({ viewport: { width: 2200, height: 800 }, deviceScaleFactor: 1 });
  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, n + '.png')).toString('base64');
  await c.setContent(`<body style="margin:0;padding:24px;background:#f3efe8;font:600 22px system-ui;display:flex;gap:24px">
    <figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">Avant</figcaption><img src="${img('1-avant')}" style="width:100%;border:1px solid #ddd"></figure>
    <figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">Après</figcaption><img src="${img('2-apres-tournees')}" style="width:100%;border:1px solid #ddd"></figure></body>`);
  await c.waitForTimeout(300); await c.screenshot({ path: path.join(OUT, '0-avant-apres.png'), fullPage: true }); console.log('✓ 0-avant-apres');
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
