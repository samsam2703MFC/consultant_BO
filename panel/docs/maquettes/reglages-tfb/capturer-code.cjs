/* « La roue › Réglages TF Buddy », le code (03/12/2026, module 13 du transfert de TF Buddy) : le vrai dashboard (site
 * assemblé servi en local), magasin 3, les routes du module branchées sur le banc (TF Buddy simulé : reglages_sim.php,
 * données FICTIVES), avec le compte du magasin connecté ; le reste est lu en production, en lecture seule. La page ne doit
 * montrer aucun leurre (clés et PIN d'appareil, PIN et taux de la personne, factures d'un autre magasin) : le script le vérifie.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/reglages-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch('http://127.0.0.1:8099/banc/reglages-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/dashboard\/(reglages|tfb)/.test(pa);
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
  const photo = async (nom, plein) => { await p.waitForTimeout(400); const t = await p.evaluate(() => document.body.innerText); if (/LEURRE|4321|2580/.test(t) || /value="\d{4}"/.test(await p.evaluate(() => (document.querySelector('[data-form="pin"]') || {}).outerHTML || ''))) { err.push('leurre visible dans ' + nom); } await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  // Stripe : la page de paiement est simulée (une page blanche nommée), rien ne part chez Stripe.
  const ouvrir = async (vue, sel) => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.waitForSelector(sel || '.rgl-module', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };


  const enHaut = async () => p.evaluate(() => window.scrollTo(0, 0));
  const ctxStripe = p.context();
  ctxStripe.route('https://billing.stripe.com/**', r => r.fulfill({ contentType: 'text/html', body: '<title>Stripe (banc)</title><p>Portail simulé</p>' }));
  ctxStripe.route('https://checkout.stripe.com/**', r => r.fulfill({ contentType: 'text/html', body: '<title>Stripe (banc)</title><p>Paiement simulé</p>' }));
  // La roue ouverte : les réglages de TF Buddy rangés en trois groupes.
  await ouvrir('reglages&rg=appareils', '.rgl-module .rgl-t');
  await p.click('[data-par]'); await p.waitForSelector('#db-par .par-lst');
  await p.evaluate(() => { const l = document.querySelector('#db-par .par-lst'); const g = [...l.querySelectorAll('.par-g')].find(x => x.textContent === 'Magasin'); if (g) { l.scrollTop = g.offsetTop - 8; } });
  await photo('code-0-roue');
  await p.keyboard.press('Escape');
  // Appareils : la caisse des commandes en ligne, changée.
  await photo('code-1-appareils');
  await p.selectOption('[data-f="imprimante"]', '14'); await p.click('[data-act="appareils-ok"]'); await p.waitForSelector('.cai-msg.cai-ok');
  await photo('code-1b-appareils-enregistre');
  // Imprimante d'étiquettes : en pause, puis une caisse et la réception de la cuisine.
  await p.click('[data-act="onglet"][data-v="etiquettes"]'); await p.waitForSelector('[data-f="etq-appareil"]');
  await photo('code-2-etiquettes');
  await p.selectOption('[data-f="etq-appareil"]', '12'); await p.check('[data-f="etq-reception"]'); await p.click('[data-act="etiquettes-ok"]'); await p.waitForSelector('.cai-msg.cai-ok');
  await photo('code-2b-etiquettes-enregistre');
  // Paramètres de vente : les jours des menus (samedi ajouté), les prix des produits composés.
  await p.click('[data-act="onglet"][data-v="vente"]'); await p.waitForSelector('.rgl-jours');
  await p.check('[data-f="jour"][data-v="6"]'); await p.click('[data-act="menus-ok"]'); await p.waitForSelector('.cai-msg.cai-ok');
  await p.fill('[data-f="prix"][data-v="XL"]', '13,50'); await p.click('[data-act="composes-ok"]'); await p.waitForSelector('.cai-msg.cai-ok');
  await photo('code-3-vente');
  // Modèles de messages : la facture en français, le complément avec une variable, enregistré ; la relance ferme.
  await p.click('[data-act="onglet"][data-v="modeles"]'); await p.waitForSelector('.rgl-apercu');
  await photo('code-4-modele-facture');
  await p.fill('[data-f="modele-cci"]', 'gerant@exemple.be');
  await p.click('[data-f="modele-complement"]'); await p.keyboard.press('End'); await p.keyboard.type(' Échéance : ');
  await p.click('[data-act="variable"][data-v="due_date"]');
  await p.click('[data-act="modele-ok"]'); await p.waitForSelector('.cai-msg.cai-ok');
  await photo('code-4b-modele-enregistre');
  await p.click('[data-act="modele-type"][data-v="hard_payment_reminder"]'); await p.waitForSelector('.rgl-apercu');
  await p.selectOption('[data-f="modele-langue"]', 'nl'); await p.waitForSelector('.rgl-apercu');
  await photo('code-4c-relance-ferme-nl');
  // Mon profil : la personne connectée ; le PIN changé (4321 → 2580), la session continue.
  await p.click('[data-act="onglet"][data-v="profil"]'); await p.waitForSelector('[data-form="pin"]');
  await photo('code-5-profil', true);
  await p.fill('[data-v="actuel"]', '4321'); await p.fill('[data-v="nouveau"]', '2580'); await p.fill('[data-v="confirmation"]', '2580');
  await p.click('[data-form="pin"] [type="submit"]'); await p.waitForSelector('.cai-msg.cai-ok');
  await enHaut(); await photo('code-5b-pin-change');
  // Abonnement : paiement en retard ; le portail de Stripe (nouvel onglet), puis « Vérifier le paiement ».
  await p.click('[data-act="onglet"][data-v="abonnement"]'); await p.waitForSelector('[data-act="abo-stripe"]');
  await photo('code-6-abonnement');
  const [onglet] = await Promise.all([p.context().waitForEvent('page'), p.click('[data-act="abo-stripe"]')]);
  await p.waitForSelector('[data-act="abo-verifier"]', { timeout: 30000 });
  await onglet.waitForLoadState().catch(() => {});
  if (!/^https:\/\/billing\.stripe\.com\//.test(onglet.url())) { err.push('portail : ' + onglet.url()); }
  await onglet.close();
  await p.click('[data-act="abo-verifier"]'); await p.waitForSelector('.rgl-licence .cai-ok', { timeout: 30000 });
  await photo('code-6b-abonnement-actif');
  // Sans le compte du magasin : l'onglet demande de le connecter.
  p = await contexte(false);
  await ouvrir('reglages&rg=profil', '.rgl-module .cai-refus');
  await photo('code-7-sans-compte');
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
