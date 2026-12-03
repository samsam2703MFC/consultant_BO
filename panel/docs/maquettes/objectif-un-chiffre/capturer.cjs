/* « Un seul chiffre d'objectif du mois » (03/12/2026, audit des doublons, 6) : avant / après, le vrai dashboard.
 * Le site assemblé servi en local (127.0.0.1:8130) ; « avant » sert dashboard.js et rapports.js du commit 2b14d10, « après »
 * ceux du dépôt. Les objectifs du mois de TF Buddy (Rapports › Objectifs, `targets/evaluation`) et le compte du magasin
 * viennent du banc (rapports_sim.php : chiffre d'affaires du mois FICTIF, 66 000 € pour « atteint ») ; le Résultat du jour
 * et du mois (le budget du cockpit, la part de chaque jour) est lu en production, en lecture seule.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8130 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8131 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/objectif-un-chiffre/capturer.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), { execFileSync } = require('child_process');
const QUOI = process.argv[2] === 'avant' ? 'avant' : 'apres', RACINE = path.resolve(__dirname, '../../../..');
const OUT = __dirname, SITE = 'http://127.0.0.1:8130', PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8131/api/cockpit';
const AVANT = QUOI === 'avant' ? Object.fromEntries(['dashboard.js', 'rapports.js'].map(f => [f, execFileSync('git', ['show', '2b14d10:panel/public/dashboard/' + f], { cwd: RACINE, maxBuffer: 64 << 20 })])) : {};
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) { await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]); }
    for (const f of Object.keys(AVANT)) { await ctx.route('**/dashboard/' + f + '*', r => r.fulfill({ contentType: 'application/javascript', body: AVANT[f] })); }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      const banc = /^\/dashboard\/(rapports|tfb)/.test(pa);
      try {
        const h = {}; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        const res = await fetch((banc ? BANC : PROD) + pa, { headers: h, signal: AbortSignal.timeout(90000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    return p;
  };
  const ouvrir = async (p, q, sel) => {
    await p.goto(SITE + '/dashboard/?shop=3&' + q, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector(sel, { timeout: 120000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(2500);
  };
  const photo = async (p, nom) => { await p.screenshot({ path: path.join(OUT, QUOI + '-' + nom + '.png') }); console.log('✓', QUOI + '-' + nom); };
  let p = await contexte(true);
  // 1. L'Opérationnel : l'objectif du jour du rail et le duel du jour.
  await ouvrir(p, 'vue=ops', '.op-duel .dh b');
  await photo(p, '1-operationnel');
  // 2. Le mois : l'objectif du mois et ses jours.
  await ouvrir(p, 'vue=mois', '.db-rcarte .v');
  await p.waitForTimeout(6000);
  await photo(p, '2-mois');
  // 3. Rapports › Objectifs : d'où viennent les chiffres.
  await ouvrir(p, 'vue=rapports&rp=objectifs', '.rpt-note');
  await p.evaluate(() => { const n = document.querySelector('.rpt-note'); if (n) { n.scrollIntoView({ block: 'end' }); } });
  await p.waitForTimeout(400);
  await photo(p, '3-rapports-objectifs');
  if (QUOI === 'apres') {
    // 4. Sans le compte du magasin : le budget du cockpit, et la source le dit.
    p = await contexte(false);
    await ouvrir(p, 'vue=ops', '.op-duel .dh b');
    await photo(p, '4-sans-compte');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
