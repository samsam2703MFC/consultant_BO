/* « Les impayés d'un client : une lecture, une action » (03/12/2026, audit des doublons, doublon 8) : avant / après, le
 * vrai dashboard. Le site assemblé servi en local (127.0.0.1:8110) ; les routes des Clients, des Factures et du compte
 * TF Buddy du magasin sur le banc (banc.php, factures_sim.php : entreprises, factures et montants FICTIFS),
 * 127.0.0.1:8111 ; le reste lu en production, en lecture seule. Le client montré : Hainaut Assurances (800, fictif),
 * une facture échue et deux à échoir.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8110 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8111 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/impayes-une-lecture/capturer.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUOI = process.argv[2] === 'avant' ? 'avant' : 'apres';
const OUT = __dirname, BASE = 'http://127.0.0.1:8110', PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8111/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CLIENT = '800';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  await fetch('http://127.0.0.1:8111/banc/factures-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) { await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]); }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/dashboard\/(clients|factures|tfb|livraison|bureaux-dev)/.test(pa);
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      try {
        const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(60000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    return p;
  };
  const photo = async (p, nom) => { await p.waitForTimeout(600); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const ouvrir = async (p, url, sel) => {
    await p.goto(BASE + url, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector(sel, { timeout: 120000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(800);
  };
  /* Vendre › Clients › Entreprises B2B : la fiche du client, à droite. */
  const ficheClient = async p => {
    await ouvrir(p, '/dashboard/?shop=3&vue=clients', `tr[data-act="e-sel"][data-id="${CLIENT}"]`);
    await p.click(`tr[data-act="e-sel"][data-id="${CLIENT}"]`);
    await p.waitForSelector('.pcl-fiche .pcl-fnom', { timeout: 60000 }); await p.waitForTimeout(1500);
    await p.locator('.pcl-fiche .pcl-acts').scrollIntoViewIfNeeded();
  };

  let p = await contexte(true);
  await ficheClient(p);
  await photo(p, QUOI + '-1-fiche-client');
  if (QUOI === 'avant') {
    // Factures › Émises, l'année : une facture du client, « Relancer le client ».
    await ouvrir(p, '/dashboard/?shop=3&vue=factures&fa=emises', '.fac-module');
    await p.click('[data-act="ptype"][data-v="annee"]'); await p.waitForSelector('#fac-q', { timeout: 60000 });
    await p.fill('#fac-q', 'Hainaut'); await p.waitForTimeout(800);
    await photo(p, 'avant-2-factures-emises');
    await p.click('[data-act="fdet"] >> nth=0'); await p.waitForSelector('[data-act="relancer"]', { timeout: 60000 });
    await p.click('[data-act="relancer"]'); await p.waitForSelector('.fac-choix', { timeout: 60000 });
    await photo(p, 'avant-3-factures-relance');
  } else {
    // « Relancer… » depuis la fiche : la fenêtre de relance de Factures, la même route.
    await p.click('[data-act="e-relancer"]'); await p.waitForSelector('.fac-choix', { timeout: 60000 });
    await photo(p, 'apres-2-relance-depuis-la-fiche');
    await p.click('[data-act="relance-ok"]'); await p.waitForSelector('.cai-msg', { timeout: 30000 });
    await photo(p, 'apres-3-relance-envoyee');
    // « Ouvrir dans Factures » : les impayés de ce client dans Factures, la même lecture.
    await ficheClient(p);
    await p.click('[data-act="e-factures"]'); await p.waitForSelector('.fac-client', { timeout: 60000 });
    await photo(p, 'apres-4-factures-du-client');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
