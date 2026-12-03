/* « Caisse », le code (03/12/2026) : le vrai dashboard (site assemblé servi en local), magasin 3, Caisse branchée sur le banc
 * (TF Buddy simulé, données fictives, caisse_sim.php) avec le compte du magasin connecté ; le reste lu en production, en
 * lecture seule. Les tickets, un ticket rattaché à un client, une correction, les corrections, le Contrôle et Analyser.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/caisse/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
// Le jeton du compte du magasin, tel que le banc le reconnaît (employé 57, valeurs fictives).
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch('http://127.0.0.1:8099/banc/caisse-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [], ecrit = [];
  const contexte = async (vp, mobile) => {
    const ctx = await b.newContext(Object.assign({ viewport: vp, deviceScaleFactor: 2, locale: 'fr-BE' }, mobile ? { isMobile: true, hasTouch: true } : {}));
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      const banc = /^\/dashboard\/(caisse|tfb)/.test(pa);
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      if (m !== 'GET') { ecrit.push(pa.split('?')[0]); }
      try {
        const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
    return p;
  };
  const p = await contexte({ width: 1440, height: 940 });
  const photo = async (nom, plein) => { await p.waitForTimeout(350); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const lu = async () => { await p.waitForSelector('.cai-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.cai-module .cai-fil') && !/Lecture /.test((document.querySelector('.cai-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const clic = async s => { await p.click('.cai-module ' + s); await lu(); };
  const onglet = o => clic(`[data-act="onglet"][data-v="${o}"]`);

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=caisse', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await photo('code-1-tickets');

  // Un ticket ouvert, puis rattaché à une entreprise avec « facture requise ».
  await clic('[data-act="ticket"][data-id="479270"]'); await p.waitForSelector('.cai-module tr.cai-det'); await lu();
  await photo('code-2-ticket-detail');
  await p.click('.cai-module tr.cai-det [data-act="rattacher"]'); await p.waitForSelector('.cai-fen');
  await p.fill('#cai-cl', 'Fidu'); await p.waitForSelector('.cai-fen .cai-choix button', { timeout: 30000 }); await p.waitForTimeout(600);
  await p.click('.cai-fen [data-act="choix"] >> nth=0'); await p.check('.cai-fen [data-champ="moFacture"]');
  await photo('code-3-rattacher');
  await p.click('.cai-fen [data-act="rattacher-ok"]'); await p.waitForSelector('.cai-fen', { state: 'detached', timeout: 30000 }); await lu();
  await photo('code-4-rattache');

  // Corriger un autre ticket : une unité rendue, en carte, à jeter.
  await clic('[data-act="ticket"][data-id="479286"]'); await p.waitForSelector('.cai-module [data-act="corriger"]', { timeout: 30000 });
  await clic('[data-act="corriger"]'); await p.waitForSelector('.cai-module .cai-2');
  await p.click('.cai-module [data-act="cq"][data-v="1"] >> nth=0');
  await p.fill('.cai-module [data-champ="motif"]', 'Sandwich tombé au comptoir, refait pour la cliente.');
  await photo('code-5-corriger');
  await clic('[data-act="cor-ok"]'); await p.waitForSelector('.cai-module .cai-msg', { timeout: 30000 }); await lu();
  await photo('code-6-correction-faite');

  await onglet('corrections'); await clic('[data-act="cdet"] >> nth=0'); await p.waitForSelector('.cai-module tr.cai-det'); await lu();
  await photo('code-7-corrections');

  // Contrôle : « Paiement différent » d'abord, une paire comparée, puis Analyser.
  await onglet('controle'); await photo('code-8-controle');
  await clic('[data-act="paire"] >> nth=0'); await p.waitForSelector('.cai-module tr.cai-det'); await lu();
  await photo('code-9-comparer');
  await clic('[data-act="analyser"]'); await p.waitForSelector('.cai-module .cai-msg', { timeout: 120000 }); await lu();
  await clic('[data-act="cf"][data-v="nv"]'); await p.waitForTimeout(1500);
  await photo('code-10-apres-analyser');

  console.log('écritures', ecrit);
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
