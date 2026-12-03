/* « Commandes : un état, un calcul » (03/12/2026, audit des doublons, point 5) : avant / après, le vrai dashboard.
 * Le site assemblé (127.0.0.1:8120 : AVANT pris sur le code du commit 2b14d10, avant tout changement ; APRÈS sur le code
 * d'aujourd'hui). Les routes de Commandes (Liste : /dashboard/commandes/*, Préparation : /dashboard/preparation/*), de
 * Livraison et du compte TF Buddy du magasin vont au banc (preparation_sim.php : les MÊMES commandes FICTIVES par
 * `franchise/dashboard` et par `client-orders`) ; le reste est lu en production, en lecture seule.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8121 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/commandes-un-etat/capturer.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUOI = process.argv[2] === 'avant' ? 'avant' : 'apres', BASE = 'http://127.0.0.1:8120';
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8121/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  for (const r of ['preparation-raz', 'livraison-raz']) { await fetch('http://127.0.0.1:8121/banc/' + r); }
  const err = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => {
    localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 }));
    if (!sessionStorage.getItem('capture')) { sessionStorage.setItem('capture', '1'); localStorage.setItem('pco-vue:3', 'liste'); localStorage.setItem('pco-per:3', 'jour'); }
  }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
    const banc = /^\/dashboard\/(commandes|preparation|tfb|livraison)/.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  const photo = async (nom, sel) => {
    await p.waitForTimeout(500);
    if (sel) { await p.evaluate(s => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -90); } }, sel); await p.waitForTimeout(300); }
    await p.screenshot({ path: path.join(OUT, QUOI + '-' + nom + '.png') }); console.log('✓', QUOI + '-' + nom);
  };
  const rail = () => p.$eval('#db-rail [data-vue="commandes"] .sidebar__count', e => (e.title || '(sans infobulle)') + ' → ' + e.textContent).catch(() => 'pas de nombre');
  await p.goto(BASE + '/dashboard/?shop=3&vue=commandes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.pco-table tbody tr.pco-ligne', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  const ids = await p.$$eval('.pco-ligne[data-id]', L => L.map(x => x.dataset.id));
  const n = s => ids.find(x => x.endsWith(s));
  // 1. La Liste : l'état de chaque commande (client-orders), « à préparer » du résumé et le nombre au rail.
  await photo('1-liste');
  await photo('2-liste-etats', '.pco-tab');
  console.log('rail, Liste :', await rail());
  // 3. La même journée dans la Préparation (franchise/dashboard), toutes les commandes.
  await p.click('.pco-bascule [data-v="preparation"]');
  await p.waitForSelector('.prp-t tbody tr', { timeout: 60000 });
  await p.click('.prp [data-act="filtre"][data-v="toutes"]');
  await photo('3-preparation');
  console.log('rail, Préparation :', await rail());
  // 4. Une commande ouverte depuis la Liste (la n° …05 : encaissée, l'heure passée).
  await p.click('.pco-bascule [data-v="liste"]');
  await p.waitForSelector('.pco-table tbody tr.pco-ligne', { timeout: 60000 });
  await p.click(`.pco-ligne[data-id="${n('05')}"]`); await p.waitForSelector('.pco-fen', { timeout: 30000 });
  await photo('4-commande');
  if (QUOI === 'apres') {
    // 5. Une commande à préparer : « Changer l'état dans la Préparation » l'y ouvre, avec ses pas d'état.
    await p.keyboard.press('Escape');
    await p.click(`.pco-ligne[data-id="${n('06')}"]`); await p.waitForSelector('.pco-fen [data-act="vers-prepa"]', { timeout: 30000 });
    await photo('5-commande-a-preparer');
    await p.click('.pco-fen [data-act="vers-prepa"]');
    await p.waitForSelector('.prp .cai-ouv', { timeout: 60000 });
    await photo('6-dans-la-preparation', '.prp .cai-ouv');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
