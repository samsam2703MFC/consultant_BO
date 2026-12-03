/* « La barre du haut : Rechercher et Notifications », le code (03/12/2026, module 14 du transfert de TF Buddy) : le vrai
 * dashboard (site assemblé servi en local), magasin 3, les routes du module, de la Caisse, des Clients et des Redevances
 * branchées sur le banc (TF Buddy simulé : barre_sim.php, données FICTIVES), avec le compte du magasin connecté ; le reste
 * est lu en production, en lecture seule. La page ne doit montrer aucun leurre (un résultat d'un autre magasin, un type
 * inconnu, le script d'une notification) : le script le vérifie.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/barre-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch('http://127.0.0.1:8099/banc/barre-raz'); await fetch('http://127.0.0.1:8099/banc/caisse-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/dashboard\/(barre|tfb|caisse|clients|redevances)/.test(pa);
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
  const photo = async (nom, plein) => { await p.waitForTimeout(400); const t = await p.evaluate(() => document.body.innerText); if (/LEURRE|alert\(/.test(t)) { err.push('leurre visible dans ' + nom); } await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  // Stripe : la page de paiement est simulée (une page blanche nommée), rien ne part chez Stripe.
  const ouvrir = async (vue, sel) => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.waitForSelector(sel || '.bar .bar-b', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };



  const panneau = () => p.waitForSelector('.bar-pan');
  // La barre : Rechercher et Notifications à droite du titre ; le nombre à lire en bordeaux.
  await ouvrir('ops', '.bar .bar-n');
  await photo('code-1-barre');
  // Rechercher : un nom ; le client d'un autre magasin est écarté.
  await p.click('[data-bar="r"]'); await panneau();
  await p.keyboard.type('lam'); await p.waitForSelector('.bar-res');
  await photo('code-2-recherche');
  // Un numéro de ticket : l'onglet Tickets ; Entrée ouvre le ticket, à son jour, dans la Caisse.
  await p.fill('#bar-q', '3202612010'); await p.waitForSelector('.bar-res .bar-res-k >> text=Ticket');
  await p.keyboard.press('ArrowDown');
  await photo('code-2b-recherche-ticket');
  await p.keyboard.press('Enter');
  await p.waitForSelector('.cai-module tr.cai-ouv', { timeout: 60000 }).catch(() => err.push('ticket non ouvert'));
  await photo('code-3-ticket-ouvert');
  // Un client : sa fiche dans Clients › Particuliers.
  await p.click('[data-bar="r"]'); await panneau();
  await p.fill('#bar-q', 'lambert'); await p.waitForSelector('.bar-res >> text=Lambert');
  await p.click('.bar-res >> nth=0');
  await p.waitForSelector('.pcl-fiche', { timeout: 60000 }).catch(() => err.push('fiche client non ouverte'));
  await p.waitForTimeout(1200);
  await photo('code-4-client');
  // Notifications : à lire, la couleur du titre dit la priorité ; puis les notifications déjà lues.
  await p.click('[data-bar="n"]'); await p.waitForSelector('.bar-nots');
  await photo('code-5-notifications');
  await p.click('[data-bar="lues"]'); await p.waitForSelector('.bar-not--lue');
  await p.evaluate(() => { const x = document.querySelector('.bar-pan'); x.scrollTop = x.scrollHeight; });
  await photo('code-5b-lues');
  // Marquer lue (la fermeture du dépôt) ; puis « Voir la facture » : lue, et la Trésorerie › Redevances.
  await p.click('[data-bar="lues"]');
  await p.click('[data-bar="lue"][data-id="73"]'); await p.waitForFunction(() => !document.querySelector('[data-bar="lue"][data-id="73"]'));
  await photo('code-6-marquee-lue');
  await p.click('[data-bar="ouvrir"][data-id="71"]'); await p.waitForFunction(() => /vue=(tresorerie|redevances)/.test(location.search), null, { timeout: 30000 }).catch(() => err.push('redevances non ouvertes'));
  await p.waitForTimeout(1500);
  await photo('code-6b-vers-redevances');
  // Sans le compte du magasin : le panneau propose de le connecter.
  p = await contexte(false);
  await ouvrir('ops');
  await p.click('[data-bar="n"]'); await p.waitForSelector('.bar-pan [data-bar="connecter"]');
  await photo('code-7-sans-compte');
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
