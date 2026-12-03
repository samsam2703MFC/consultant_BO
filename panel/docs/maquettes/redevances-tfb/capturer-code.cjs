/* « Trésorerie › Redevances », le code (03/12/2026, module 12 du transfert de TF Buddy) : le vrai dashboard (site assemblé
 * servi en local), magasin 3, les routes du module branchées sur le banc (TF Buddy simulé : redevances_sim.php, SOCIÉTÉS
 * FICTIVES), avec le compte du magasin connecté ; le reste est lu en production, en lecture seule. La page ne doit montrer
 * aucun leurre (LEURRE, cus_, pi_) : le script le vérifie.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/redevances-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch('http://127.0.0.1:8099/banc/redevances-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/dashboard\/(redevances|tfb)/.test(pa);
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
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
  let p = await contexte(true);
  const photo = async (nom, plein) => { await p.waitForTimeout(400); const t = await p.evaluate(() => document.body.innerText); if (/LEURRE|cus_|pi_LEURRE/.test(t)) { err.push('leurre visible dans ' + nom); } await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  // Stripe : la page de paiement est simulée (une page blanche nommée), rien ne part chez Stripe.
  const ouvrir = async (vue, sel) => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.waitForSelector(sel || '.red-module', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };


  const enHaut = async () => p.evaluate(() => window.scrollTo(0, 0));
  p.context().route('https://checkout.stripe.com/**', r => r.fulfill({ contentType: 'text/html', body: '<title>Stripe (banc)</title><p>Paiement simulé</p>' }));
  // La liste : l'état du compte (en retard), les factures ; filtrées.
  await ouvrir('redevances', '.red-module table');
  await photo('code-1-liste');
  await p.click('.red .seg button[data-v="paid"]');
  await photo('code-1b-payees');
  await p.click('.red .seg button[data-v="tous"]');
  // La fiche d'une facture payée : règlement, lignes, paiements (une carte refusée puis le paiement).
  await p.click('button.ast-nom[data-id="104"]'); await p.waitForSelector('.ast-fiche', { timeout: 30000 });
  await photo('code-2-fiche-payee');
  // La facture en retard : payer par carte (Stripe dans un nouvel onglet), puis vérifier le paiement.
  await p.click('[data-act="liste"]'); await p.waitForSelector('.red-module table');
  await p.click('button.ast-nom[data-id="108"]'); await p.waitForSelector('.ast-fiche', { timeout: 30000 });
  await photo('code-3-fiche-en-retard');
  const [onglet] = await Promise.all([p.context().waitForEvent('page'), p.click('.ast-fiche [data-act="payer"]')]);
  await p.waitForSelector('[data-act="verifier"]', { timeout: 30000 });
  await onglet.waitForLoadState().catch(() => {});
  if (!/^https:\/\/checkout\.stripe\.com\//.test(onglet.url())) { err.push('paiement : ' + onglet.url()); }
  await onglet.close();
  await photo('code-4-paiement-ouvert');
  await p.click('[data-act="verifier"]'); await p.waitForSelector('.ast-fiche .cai-ok', { timeout: 30000 });
  await photo('code-5-payee');
  await p.click('[data-act="liste"]'); await p.waitForSelector('.red-module table');
  await photo('code-6-liste-apres-paiement');
  // Le PDF dans l'aperçu commun.
  await p.click('.red-acts [data-act="pdf"][data-id="104"]'); await p.waitForTimeout(1500);
  await photo('code-7-pdf');
  // Sans le compte du magasin : l'onglet demande de le connecter.
  p = await contexte(false);
  await ouvrir('redevances', '.red-module .cai-refus');
  await photo('code-8-sans-compte');
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
