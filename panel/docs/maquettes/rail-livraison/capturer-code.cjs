/* « Livraison dans le rail », le code (03/12/2026) : le vrai dashboard (site assemblé servi en local), magasin 3, Livraison
 * et Clients branchés sur le banc (TF Buddy simulé, données fictives, livraison_sim.php) ; le reste lu en production, en
 * lecture seule. Chaque page, le tiroir d'une tournée, ses fenêtres, un changement de tournée d'un site, puis Vendre › Clients.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/rail-livraison/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
(async () => {
  await fetch('http://127.0.0.1:8099/banc/livraison-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [], ecrit = [];
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    const banc = /^\/dashboard\/(livraison|clients|tfb)/.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (m !== 'GET') { ecrit.push(pa.split('?')[0]); }
    try {
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: { 'Content-Type': 'application/json' }, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const photo = async (nom, plein) => { await p.waitForTimeout(350); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const lu = async () => { await p.waitForSelector('.lv-module .lv-page > .ml', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.lv-module .lv-fil')); };
  const rail = async v => { await p.click(`#db-rail [data-vue="${v}"]`); await lu(); };

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=tournees', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await photo('code-1-tournees');

  // La tournée du midi : le tiroir, son itinéraire calculé (preview), puis « Modifier ».
  await p.click('.lv-module tr[data-act="t-ouvrir"][data-id="1"] td:first-child');   // Midi · Gosselies – Charleroi
  await p.waitForSelector('.lv-module .ml-tir'); await p.waitForSelector('.lv-module .ml-tir .ml-kv', { timeout: 20000 }).catch(() => {});
  await photo('code-2-tournee-ouverte');
  await p.click('.lv-module .ml-tir [data-act="t-modifier"]'); await p.waitForSelector('.lv-module .lv-fen');
  await photo('code-3-modifier');
  await p.keyboard.press('Escape'); await p.keyboard.press('Escape');
  await p.waitForFunction(() => !document.querySelector('.lv-module .lv-fen') && !document.querySelector('.lv-module .ml-tir'));

  // Sites de livraison : l'Atelier numérique n'a pas de tournée ; il passe dans celle du midi.
  await rail('sites');
  await photo('code-4-sites');
  const sel = p.locator('.lv-module tr:has-text("Atelier numérique") select[data-act-change="site-tournee"]');
  const midi = await sel.locator('option', { hasText: 'Midi' }).getAttribute('value');
  await sel.selectOption(midi); await p.waitForTimeout(400); await lu();
  await p.waitForFunction(() => /dans la tournée|passe|enregistr/i.test((document.querySelector('.lv-module .lv-msg') || {}).innerText || ''), null, { timeout: 15000 }).catch(() => {});
  await photo('code-5-sites-apres-changement');

  // Bureaux : la page, puis la fiche d'un bureau (le tiroir de Clients, monté dans Livraison).
  await rail('bureaux');
  await photo('code-6-bureaux');
  await p.click('.lv-module tr[data-act="b-ouvrir"][data-id="42"] td:first-child');   // Fiduciaire Delvaux
  await p.waitForSelector('.lv-module .pcl-tir, .lv-module .pcl .tiroir, .lv-module .pcl [class*="tir"]', { timeout: 20000 }).catch(() => {});
  await p.waitForTimeout(1500);
  await photo('code-7-bureau-fiche');
  await p.keyboard.press('Escape'); await p.waitForTimeout(300);

  // Clients des bureaux : la liste, puis la fiche d'une personne.
  await rail('membres');
  await photo('code-8-clients-des-bureaux');
  await p.click('.lv-module tr[data-act="m-ouvrir"][data-id="1001"] td:first-child'); await p.waitForSelector('.lv-module .lv-fen');   // Marie Dupont
  await photo('code-9-personne');
  await p.keyboard.press('Escape');

  // Nouvelle tournée : l'assistant de « Créer une tournée », ouvert seul.
  await rail('tournees');
  await p.click('.lv-module [data-act="t-nouvelle"]'); await p.waitForSelector('.pcl .confirm, .lv-module .pcl [class*="fen"]', { timeout: 20000 }).catch(() => {});
  await p.waitForTimeout(800);
  await photo('code-10-nouvelle-tournee');
  await p.keyboard.press('Escape'); await p.waitForTimeout(300);

  // Vendre › Clients : trois onglets, Bureaux est parti dans Livraison.
  await p.click('#db-rail [data-vue="clients"]'); await p.waitForSelector('.pcl-tabs', { timeout: 60000 }); await p.waitForTimeout(2500);
  await photo('code-11-clients-trois-onglets');
  console.log('onglets', await p.$$eval('.pcl-tabs button, .pcl-tabs [role="tab"]', L => L.map(x => x.innerText.trim())));

  // Au téléphone : la page Tournées.
  const tel = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const q = await tel.newPage();
  q.on('pageerror', e => err.push('tel : ' + e.message));
  await q.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    const banc = /^\/dashboard\/(livraison|clients|tfb)/.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try { const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: { 'Content-Type': 'application/json' }, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() }); }
    catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  await q.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=tournees', { waitUntil: 'domcontentloaded' });
  await q.waitForSelector('.lv-module .lv-page > .ml', { timeout: 90000 }); await q.waitForTimeout(800);
  await q.screenshot({ path: path.join(OUT, 'code-12-telephone.png') }); console.log('✓ code-12-telephone');

  console.log('écritures', ecrit);
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
