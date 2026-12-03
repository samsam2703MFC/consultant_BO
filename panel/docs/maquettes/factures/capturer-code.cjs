/* « Factures », le code (03/12/2026) : le vrai dashboard (site assemblé servi en local), magasin 3, Factures branchées sur
 * le banc (TF Buddy simulé, données fictives, factures_sim.php) avec le compte du magasin connecté ; le reste lu en
 * production, en lecture seule. À facturer (un ticket d'un autre mois confirmé), Paiements différés, Émises (détail,
 * payée, note de crédit, relance), Documents et Peppol.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/factures/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
// Le jeton du compte du magasin, tel que le banc le reconnaît (employé 57, valeurs fictives).
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch('http://127.0.0.1:8099/banc/factures-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [], ecrit = [];
  const contexte = async (vp, mobile) => {
    const ctx = await b.newContext(Object.assign({ viewport: vp, deviceScaleFactor: 2, locale: 'fr-BE' }, mobile ? { isMobile: true, hasTouch: true } : {}));
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      const banc = /^\/dashboard\/(factures|tfb)/.test(pa);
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
  const lu = async () => { await p.waitForSelector('.fac-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.fac-module .cai-fil') && !/Lecture /.test((document.querySelector('.fac-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const clic = async s => { await p.click('.fac-module ' + s); await lu(); };
  const onglet = o => clic(`[data-act="onglet"][data-v="${o}"]`);

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=factures', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await photo('code-1-a-facturer');

  // Un client choisi : ses tickets cochés, dont un du mois d'avant à confirmer.
  await clic('[data-act="client"][data-id="802"]'); await p.waitForSelector('.fac-module [data-act="etablir"]');
  await photo('code-2-client');
  await p.check('.fac-module [data-champ="conf"]'); await p.waitForTimeout(200);
  await clic('[data-act="etablir"]'); await p.waitForSelector('.fac-module .cai-msg', { timeout: 30000 }); await lu();
  await photo('code-3-facture-etablie');

  // Paiements différés : le délai, la remise personnelle, le bon de commande.
  await onglet('differes'); await clic('[data-act="client"][data-id="800"]'); await p.waitForSelector('.fac-module [data-act="etablir"]');
  await photo('code-4-differes');

  // Émises : la liste du mois, un détail, « Marquer payée », la note de crédit, la relance.
  await onglet('emises'); await clic('[data-act="ptype"][data-v="annee"]'); await photo('code-5-emises');
  await clic('[data-act="fdet"][data-id="6002"]'); await p.waitForSelector('.fac-module tr.cai-det'); await lu();
  await photo('code-6-detail');
  await clic('[data-act="fdet"][data-id="6011"]'); await p.waitForSelector('.fac-module [data-act="fpayer"]', { timeout: 30000 });
  await p.click('.fac-module [data-act="fpayer"]'); await p.waitForSelector('.cai-fen');
  await photo('code-7-payee');
  await p.click('.cai-fen [data-act="fermer"]');
  await clic('[data-act="favoir"][data-id="6011"]'); await p.waitForSelector('.fac-module [data-act="aq"]');
  await p.click('.fac-module [data-act="aq"][data-v="-1"] >> nth=0'); await p.click('.fac-module [data-act="aq"][data-v="-1"] >> nth=0');
  await p.fill('.fac-module [data-champ="motif"]', 'Deux sandwichs non livrés à la réunion du mardi.');
  await photo('code-8-note-de-credit');
  await clic('[data-act="avoir-ok"]'); await p.waitForSelector('.fac-module .cai-msg', { timeout: 30000 }); await lu();
  await photo('code-9-note-faite');
  await clic('[data-act="filtre"][data-v="retard"]');
  await clic('[data-act="fdet"][data-id="6008"]'); await p.waitForSelector('.fac-module [data-act="relancer"]', { timeout: 30000 });
  await p.click('.fac-module [data-act="relancer"]'); await p.waitForSelector('.cai-fen'); await p.waitForTimeout(1500);
  await photo('code-10-relance');
  await p.click('.cai-fen [data-act="fermer"]');

  await onglet('documents'); await photo('code-11-documents');
  await onglet('peppol'); await photo('code-12-peppol');
  await clic('[data-act="pfiltre"][data-v="erreur"]'); await photo('code-13-peppol-refus');

  console.log('écritures', ecrit);
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
