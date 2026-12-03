/* « Mon marketing · Campagnes locales » et « Mon catalogue · Supports marketing », le code (03/12/2026, module 10 du
 * transfert de TF Buddy) : le vrai dashboard (site assemblé servi en local), magasin 3, les routes du module branchées sur
 * le banc (TF Buddy simulé : campagnes_sim.php, SOCIÉTÉS FICTIVES), avec le compte du magasin connecté ; le reste est lu en
 * production, en lecture seule.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/campagnes-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch('http://127.0.0.1:8099/banc/campagnes-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/dashboard\/(campagnes|supports|tfb)/.test(pa);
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
  const photo = async (nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const ouvrir = async (vue, sel) => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.waitForSelector(sel || '.cpg-module .cai-tete', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };


  const etape = async n => { await p.click('.cpg-etapes li:nth-child(' + n + ') button'); await p.waitForTimeout(500); };
  const enHaut = async () => p.evaluate(() => window.scrollTo(0, 0));

  // La liste : les campagnes du réseau (en lecture) et celles du magasin.
  await ouvrir('marketing&mk=campagnes', '.cpg-module table');
  await photo('code-1-liste');
  await p.click('.cpg .seg button[data-v="draft"]');
  await photo('code-1b-brouillons');
  await p.click('.cpg .seg button[data-v="tous"]');
  // La fiche d'une campagne du magasin : cadrage, suivi, leads, brief.
  await p.click('button.cpg-nom[data-id="14"]');
  await p.waitForSelector('.cpg-fiche', { timeout: 30000 });
  await photo('code-2-fiche');
  await photo('code-2b-fiche-page-entiere', true);
  // L'assistant : l'étape 1, puis l'offre, l'analyse des ventes, les prix (la remise au-dessus de la marge est refusée).
  await p.click('.cpg-titre [data-act="modifier"]');
  await p.waitForSelector('.cpg-ed', { timeout: 30000 });
  await etape(1); await enHaut();
  await photo('code-3-assistant-cadrage');
  await etape(3); await enHaut();
  await p.click('[data-act="analyser"]'); await p.waitForSelector('[data-act="appliquer"]', { timeout: 30000 });
  await photo('code-4-analyse');
  await etape(4); await enHaut();
  await p.fill('[data-f="r.offer_items.0.discount_pct"]', '70');
  await p.click('[data-act="suite"]'); await p.waitForSelector('.cpg-pied .cai-ko', { timeout: 30000 });
  await photo('code-5-remise-sur-marge');
  await p.fill('[data-f="r.offer_items.0.discount_pct"]', '12');
  await p.click('[data-act="suite"]'); await p.waitForSelector('.cpg-etapes li:nth-child(5) button.is-on', { timeout: 30000 });
  await etape(10); await enHaut();
  await photo('code-6-recapitulatif');
  await photo('code-6b-recapitulatif-page-entiere', true);
  await p.click('[data-act="final"]'); await p.waitForSelector('.cpg-fiche', { timeout: 30000 }); await enHaut();
  await photo('code-7-enregistree');
  // Une nouvelle campagne : le nom manque ; puis l'offre, un produit choisi (son nom, sa famille, son prix).
  await p.click('[data-act="liste"]'); await p.waitForSelector('.cpg-module table');
  await p.click('[data-act="nouvelle"]'); await p.waitForSelector('.cpg-ed', { timeout: 30000 });
  await p.click('[data-act="suite"]'); await p.waitForSelector('.cpg-pied .cai-ko', { timeout: 30000 });
  await photo('code-8-nouvelle-nom-manquant');
  await p.fill('[data-f="h.name"]', 'Goûter des écoles de Gosselies');
  await p.selectOption('[data-f="h.client_target"]', 'mixte');
  await p.selectOption('[data-f="b.type_code"]', 'acquisition');
  await p.click('[data-act="suite"]'); await p.waitForSelector('.cpg-etapes li:nth-child(2) button.is-on', { timeout: 30000 });
  await p.fill('[data-f="b.offer_title"]', 'Le goûter de 16 h');
  await p.click('[data-act="ligne-ajout"][data-cle="offer_items"]');
  await p.selectOption('[data-f="r.offer_items.0.product_id"]', '702');
  await p.waitForTimeout(300);
  await photo('code-9-nouvelle-offre');
  await p.click('[data-act="quitter"]'); await p.waitForSelector('.cpg-fiche', { timeout: 30000 }); await enHaut();
  await photo('code-10-brouillon-enregistre');
  // Une campagne du réseau : en lecture seule, les résultats des boutiques.
  await p.click('[data-act="liste"]'); await p.waitForSelector('.cpg-module table');
  await p.click('button.cpg-nom[data-id="11"]'); await p.waitForSelector('.cpg-fiche', { timeout: 30000 });
  await photo('code-11-reseau-lecture');
  // Mon catalogue · Supports marketing.
  await ouvrir('catalogue&ct=supports', '.cpg-module table');
  await photo('code-12-supports');
  // Sans le compte du magasin : les campagnes demandent de le connecter.
  p = await contexte(false);
  await ouvrir('marketing&mk=campagnes', '.cpg-module .cai-refus');
  await photo('code-13-sans-compte');
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  const html = await p.content();
  await b.close();
})();
