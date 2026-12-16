/* Rapports › Mois : avant / après (16/12/2026). Le vrai dashboard (site assemblé servi en local) et le banc (TF Buddy
 * simulé : rapports_sim.php, montants FICTIFS) pour /dashboard/rapports et /dashboard/tfb ; toute autre lecture rend une
 * réponse vide (rien n'est lu ni écrit en ligne).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/rapport-mois-csv/capturer.cjs avant|apres|code */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BANC = 'http://127.0.0.1:8099/api/cockpit', QUOI = process.argv[2] || 'avant';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search;
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (!/^\/dashboard\/(rapports|tfb)/.test(pa)) { return r.fulfill({ status: 200, json: /^\/acces\/moi/.test(pa) ? { mode: 'ouvert', connecte: true, role: 'siege', nom: 'Banc', shops: null, source: 'ouvert', cockpit: '/', fermeture: false, siege: true, compte: null } : {} }); }
    const h = {}; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
    const res = await fetch(BANC + pa, { headers: h, signal: AbortSignal.timeout(30000) });
    return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
  });
  const p = await ctx.newPage();
  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=rapports&rp=mois&rm=2026-11', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.rpt-module .cai', { timeout: 90000 });
  await p.waitForFunction(() => !document.querySelector('.rpt-module .cai-fil') && !/Lecture /.test((document.querySelector('.rpt-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400);
  if (QUOI === 'apres') {   // la maquette : ce que le code changera, posé sur la page d'aujourd'hui
    await p.evaluate(() => {
      const a = document.querySelector('.rpt-module [data-type="mois-pdf-ancien"]'); if (a) { a.remove(); }
      const t = document.querySelector('.rpt-module .rpt-fichiers .cai-aide');
      if (t) { t.textContent = 'Les rapports de TF Buddy. Le flux de caisse du mois s’ajoute à ceux du panel.'; }
    });
    await p.waitForTimeout(200);
  }
  const zone = await p.$('.rpt-module');
  await zone.screenshot({ path: path.join(OUT, QUOI + '-mois.png') });
  console.log('✓', QUOI + '-mois.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
