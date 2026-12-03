/* « Se former et aide › Assistance », le code (03/12/2026, module 11 du transfert de TF Buddy) : le vrai dashboard (site
 * assemblé servi en local), magasin 3, les routes du module branchées sur le banc (TF Buddy simulé : assistance_sim.php,
 * PERSONNES FICTIVES), avec le compte du magasin connecté ; le reste est lu en production, en lecture seule. La page ne
 * doit montrer aucun leurre (LEURRE, INTERNE) : le script le vérifie.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/assistance-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch('http://127.0.0.1:8099/banc/assistance-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/dashboard\/(assistance|tfb)/.test(pa);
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
  const photo = async (nom, plein) => { await p.waitForTimeout(400); const t = await p.evaluate(() => document.body.innerText); if (/LEURRE|INTERNE/.test(t)) { err.push('leurre visible dans ' + nom); } await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const ouvrir = async (vue, sel) => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.waitForSelector(sel || '.ast-module .cai-tete', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };


  const enHaut = async () => p.evaluate(() => window.scrollTo(0, 0));
  // Mes demandes : la liste, filtrée ; la fiche d'une demande (réponse du siège, réunion, pièces).
  await ouvrir('assistance', '.ast-module table');
  await photo('code-1-mes-demandes');
  await p.click('.ast .seg button[data-v="IN_PROGRESS"]');
  await photo('code-1b-en-cours');
  await p.click('.ast .seg button[data-v="tous"]');
  await p.click('button.ast-nom[data-id="33"]'); await p.waitForSelector('.ast-fiche', { timeout: 30000 });
  await photo('code-2-fiche-reponse');
  await p.click('[data-act="liste"]'); await p.waitForSelector('.ast-module table');
  await p.click('button.ast-nom[data-id="41"]'); await p.waitForSelector('.ast-fiche', { timeout: 30000 });
  await photo('code-2b-fiche-reunion-pieces');
  // Nouvelle demande : le sujet manque ; puis le sujet (ses consultants), la réunion, un fichier.
  await p.click('[data-act="liste"]'); await p.waitForSelector('.ast-module table');
  await p.click('[data-act="nouvelle"]'); await p.waitForSelector('.ast-form', { timeout: 30000 });
  await p.click('[data-act="envoyer"]'); await p.waitForSelector('.cai-msg.cai-ko');
  await photo('code-3-nouvelle-sujet-manquant');
  await p.selectOption('[data-f="F.domaine"]', 'product');
  await p.selectOption('[data-f="F.reunion"]', '301');
  await p.fill('[data-f="F.titre"]', 'Une couque pour le goûter des écoles');
  await p.fill('[data-f="F.description"]', 'Les parents demandent une couque plus petite à 16 h. Quelle recette du réseau conviendrait ?');
  const png = Buffer.from('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360000002000154a24f5d0000000049454e44ae426082', 'hex');
  await p.setInputFiles('input[data-act="ajouter"]', { name: 'vitrine-16h.png', mimeType: 'image/png', buffer: png });
  await p.waitForSelector('.ast-pieces li');
  await photo('code-4-nouvelle-remplie');
  await p.click('[data-act="envoyer"]'); await p.waitForSelector('.ast-fiche', { timeout: 30000 }); await p.waitForSelector('.ast-pieces li', { timeout: 30000 }); await enHaut();
  await photo('code-5-demande-envoyee');
  // Demandes au réseau : la liste, la fiche (commentaires, historique), un commentaire, une nouvelle demande.
  await p.click('.cai-tabs [data-v="reseau"]'); await p.waitForSelector('.ast-module table', { timeout: 30000 });
  await photo('code-6-demandes-reseau');
  await p.click('button.ast-nom[data-id="71"]'); await p.waitForSelector('.ast-fiche', { timeout: 30000 });
  await p.fill('[data-f="com"]', 'Merci ! Le magasin ouvre la précommande le 5 décembre.');
  await p.click('[data-act="commenter"]'); await p.waitForSelector('.cai-msg.cai-ok', { timeout: 30000 }); await p.waitForTimeout(800);
  await photo('code-7-fiche-reseau-commentaire');
  await p.click('[data-act="rliste"]'); await p.waitForSelector('.ast-module table');
  await p.click('[data-act="rnouvelle"]'); await p.waitForSelector('.ast-form', { timeout: 30000 });
  await p.click('.ast .seg button[data-v="NEW_PRODUCT"]');
  await p.fill('[data-f="R.titre"]', 'Couque au chocolat noir 70 %');
  await p.selectOption('[data-f="R.categorie"]', 'food');
  await p.fill('[data-f="R.volume"]', '300 pièces par semaine');
  await p.fill('[data-f="R.prix"]', '1.90');
  await p.fill('[data-f="R.description"]', 'Une couque feuilletée au chocolat noir, moins sucrée que le pain au chocolat.');
  await photo('code-8-nouveau-produit');
  await p.click('.ast .seg button[data-v="SAAS_DEV"]');
  await p.check('[data-f="R.besoins"][value="report"]');
  await photo('code-8b-developpement');
  // Consultants : l'équipe, ses domaines ; « Soumettre une demande » ouvre le formulaire sur le domaine.
  await p.click('.cai-tabs [data-v="consultants"]'); await p.waitForSelector('.ast-equipe', { timeout: 30000 });
  await photo('code-9-consultants', true);
  await p.click('.ast-dom [data-act="demander"][data-v="social_media"]'); await p.waitForSelector('.ast-form', { timeout: 30000 });
  await photo('code-9b-demande-depuis-consultant');
  // Réunions : à venir (lien, lieu, ordre du jour du magasin) et passées.
  await p.click('.cai-tabs [data-v="reunions"]'); await p.waitForSelector('.ast-reus', { timeout: 30000 });
  await photo('code-10-reunions', true);
  // Sans le compte du magasin : les demandes demandent de le connecter ; les réunions se lisent avec le cockpit.
  p = await contexte(false);
  await ouvrir('assistance', '.ast-module .cai-refus');
  await photo('code-11-sans-compte');
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
