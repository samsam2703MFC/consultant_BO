/* « Les chiffres › Rapports », le code (03/12/2026, module 7 du transfert de TF Buddy) : le vrai dashboard (site assemblé
 * servi en local), magasin 3, le module Rapports branché sur le banc (TF Buddy simulé : rapports_sim.php, montants et
 * entreprises FICTIFS) avec le compte du magasin connecté ; le reste lu en production, en lecture seule.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/rapports-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [], fichiers = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', acceptDownloads: true });
    if (connecte) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      const banc = /^\/dashboard\/(rapports|tfb)/.test(pa);
      if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      if (/^\/dashboard\/rapports\/document/.test(pa)) { fichiers.push(u.searchParams.get('type')); }
      try {
        const h = {}; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        const res = await fetch((banc ? BANC : PROD) + pa, { headers: h, signal: AbortSignal.timeout(30000) });
        const hd = {}; ['content-disposition'].forEach(k => { if (res.headers.get(k)) { hd[k] = res.headers.get(k); } });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', headers: hd, body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
    return p;
  };
  let p = await contexte(true);
  const photo = async (nom, plein) => { await p.waitForTimeout(350); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const lu = async () => { await p.waitForSelector('.rpt-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.rpt-module .cai-fil') && !/Lecture /.test((document.querySelector('.rpt-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const clic = async s => { await p.click('.rpt-module ' + s); await lu(); };
  const ouvrir = async q => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=rapports' + (q || ''), { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await lu(); await p.evaluate(() => document.fonts.ready);
  };

  await ouvrir();
  await photo('code-1-jour');
  // Un CSV : téléchargé sous son nom.
  const [dl] = await Promise.all([p.waitForEvent('download', { timeout: 30000 }), p.click('.rpt-module [data-type="jour-caisse"]')]);
  await p.waitForSelector('.rpt-module .cai-msg', { timeout: 30000 }); await photo('code-2-csv-telecharge');
  console.log('  téléchargé :', dl.suggestedFilename());
  await clic('[data-act="onglet"][data-v="mois"]');
  await clic('[data-act="mpas"][data-v="-1"]'); await photo('code-3-mois');
  await p.evaluate(() => document.querySelector('.rpt-module .rpt-sens').scrollIntoView({ block: 'end' })); await photo('code-4-mois-reports');
  await p.evaluate(() => window.scrollTo(0, 0));
  await clic('[data-act="onglet"][data-v="periode"]'); await photo('code-5-periode');
  await p.fill('.rpt-module [data-champ="du"]', '2026-12-02'); await p.fill('.rpt-module [data-champ="au"]', '2026-11-20');
  await p.dispatchEvent('.rpt-module [data-champ="au"]', 'change'); await lu(); await photo('code-6-periode-refusee');
  await clic('[data-act="onglet"][data-v="marge"]'); await clic('[data-act="racc"] >> nth=1'); await photo('code-7-marge');
  await clic('[data-act="onglet"][data-v="objectifs"]'); await photo('code-8-objectifs', true);
  await clic('[data-act="mpas"][data-v="-1"]'); await photo('code-9-objectifs-mois-davant', true);

  // Sans le compte du magasin : les rapports s'ouvrent, les objectifs le demandent.
  await p.context().close();
  p = await contexte(false);
  await ouvrir('&rp=objectifs'); await photo('code-10-objectifs-sans-compte');
  await p.context().close();
  await b.close();
  console.log('fichiers demandés :', fichiers.join(', '));
  if (err.length) { console.log('ERREURS :\n' + err.join('\n')); process.exitCode = 1; }
})().catch(e => { console.error(e); process.exit(1); });
