/* « Les campagnes à un seul endroit » (03/12/2026, audit des doublons, 9) : avant / après, le vrai dashboard.
 * Le site assemblé servi en local (127.0.0.1:8130) ; « avant » sert dashboard.js, marketing.js et campagnes.js du commit
 * 2b14d10, « après » ceux du dépôt. Les campagnes de TF Buddy et le compte du magasin viennent du banc (campagnes_sim.php :
 * campagnes, sociétés et montants FICTIFS) ; Mon marketing (les campagnes du réseau et leur note, l'application Marketing)
 * est lu en production, en lecture seule.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8130 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8131 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/campagnes-un-endroit/capturer.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), { execFileSync } = require('child_process');
const QUOI = process.argv[2] === 'avant' ? 'avant' : 'apres', RACINE = path.resolve(__dirname, '../../../..');
const OUT = __dirname, SITE = 'http://127.0.0.1:8130', PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8131/api/cockpit';
const AVANT = QUOI === 'avant' ? Object.fromEntries(['dashboard.js', 'marketing.js', 'campagnes.js'].map(f => [f, execFileSync('git', ['show', '2b14d10:panel/public/dashboard/' + f], { cwd: RACINE, maxBuffer: 64 << 20 })])) : {};
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  await fetch('http://127.0.0.1:8131/banc/campagnes-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) { await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]); }
    for (const f of Object.keys(AVANT)) { await ctx.route('**/dashboard/' + f + '*', r => r.fulfill({ contentType: 'application/javascript', body: AVANT[f] })); }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      const banc = /^\/dashboard\/(campagnes|supports|tfb)/.test(pa);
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
  const photo = async (p, nom, plein) => { await p.screenshot({ path: path.join(OUT, QUOI + '-' + nom + '.png'), fullPage: !!plein }); console.log('✓', QUOI + '-' + nom); };
  // Un bloc à l'écran, en haut.
  const vers = async (p, sel) => { await p.evaluate(s => { const n = document.querySelector(s); if (n) { n.scrollIntoView({ block: 'start' }); window.scrollBy(0, -16); } }, sel); await p.waitForTimeout(500); };
  let p = await contexte(true);
  if (QUOI === 'avant') {
    await ouvrir(p, 'vue=marketing', '.mc-titre');
    await photo(p, '1-mon-marketing');
    await vers(p, '.mc-titre');
    await photo(p, '2-campagnes-du-reseau');
    await ouvrir(p, 'vue=marketing&mk=campagnes', '.cpg table');
    await photo(p, '3-campagnes-locales');
  } else {
    await ouvrir(p, 'vue=marketing', '.cpg table');
    await photo(p, '1-mon-marketing');
    await vers(p, '.mc-titre');
    await photo(p, '2-campagnes-du-reseau');
    await vers(p, '.mm-locales');
    await photo(p, '3-campagnes-locales');
    // L'ancienne adresse (?mk=campagnes) mène à la même page, sur les campagnes locales.
    await ouvrir(p, 'vue=marketing&mk=campagnes', '.cpg table');
    await photo(p, '4-ancienne-adresse');
    // Sans le compte du magasin : la liste du réseau, puis « connecter » pour les campagnes locales.
    p = await contexte(false);
    await ouvrir(p, 'vue=marketing', '.mm-locales .cai-refus');
    await vers(p, '.mm-locales');
    await photo(p, '5-sans-compte');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
