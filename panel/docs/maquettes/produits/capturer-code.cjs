/* « Produits », le code (03/12/2026) : le vrai dashboard (site assemblé servi en local), magasin 3, les onglets Produits
 * branchés sur le banc (TF Buddy simulé : les produits, périodes et pertes du magasin 3, le stock fictif ;
 * produits_sim.php) avec le compte du magasin connecté ; le reste (la page Développement) lu en production, en lecture
 * seule. Tarifs (un prix changé, un prix refusé, le coût), En caisse (le détail d'un produit), Périodes, Stock (un
 * comptage), Mouvements, Pertes.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/produits/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
// Le jeton du compte du magasin, tel que le banc le reconnaît (employé 57, valeurs fictives).
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch('http://127.0.0.1:8099/banc/produits-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [], ecrit = [];
  const contexte = async (vp, mobile) => {
    const ctx = await b.newContext(Object.assign({ viewport: vp, deviceScaleFactor: 2, locale: 'fr-BE' }, mobile ? { isMobile: true, hasTouch: true } : {}));
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      const banc = /^\/dashboard\/(produits|tfb)/.test(pa);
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
  const lu = async () => { await p.waitForSelector('.pdt-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.pdt-module .cai-fil') && !/Lecture /.test((document.querySelector('.pdt-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const clic = async s => { await p.click('.pdt-module ' + s); await lu(); };
  const onglet = o => clic(`[data-act="onglet"][data-v="${o}"]`);

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=produits&pr=tarifs', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await photo('code-1-tarifs');

  // Un prix changé sur place (Croissant, 1,70 → 1,90), puis un prix au-dessus du maximum du réseau, refusé.
  await p.fill('.pdt-module #pdt-tq', 'croissant'); await p.waitForTimeout(200);
  await p.click('.pdt-module [data-act="prix"][data-id="1610006"]'); await p.fill('.pdt-module #pdt-prix', '1,90');
  await photo('code-2-prix-saisi');
  await clic('[data-act="prix-ok"]'); await p.waitForSelector('.pdt-module .cai-msg', { timeout: 30000 }); await lu();
  await photo('code-3-prix-change');
  await p.click('.pdt-module [data-act="prix"][data-id="1610006"]'); await p.fill('.pdt-module #pdt-prix', '2,50');
  await clic('[data-act="prix-ok"]'); await p.waitForSelector('.pdt-module .cai-msg.cai-ko', { timeout: 30000 });
  await photo('code-4-prix-refuse');
  await p.click('.pdt-module [data-act="prix-annuler"]');
  // Le coût élément par élément.
  await p.click('.pdt-module [data-act="cout"][data-id="1610006"]'); await p.waitForSelector('.cai-fen table', { timeout: 30000 });
  await photo('code-5-cout');
  await p.click('.cai-fen [data-act="fermer"]');
  await p.fill('.pdt-module #pdt-tq', ''); await p.waitForTimeout(200);
  await clic('[data-act="tfiltre"][data-v="sousCoef"]'); await photo('code-6-sous-coefficient');

  // En caisse : ce qui ne se vend pas, pourquoi ; le détail d'un produit.
  await onglet('caisse'); await photo('code-7-en-caisse');
  await clic('[data-act="cdet"] >> nth=2'); await p.waitForSelector('.pdt-module tr.cai-det table', { timeout: 30000 }); await lu();
  await photo('code-8-en-caisse-detail');

  // Périodes : en cours, puis toutes.
  await onglet('periodes'); await photo('code-9-periodes');
  await clic('[data-act="pfiltre"][data-v="toutes"]'); await photo('code-10-periodes-toutes');

  // Stock : un comptage confirmé.
  await onglet('stock'); await photo('code-11-stock');
  await p.click('.pdt-module [data-act="compter"][data-id="1610006"]'); await p.fill('.pdt-module #pdt-compte', '24');
  await p.check('.pdt-module [data-champ="sconf"]'); await p.waitForTimeout(200);
  await photo('code-12-comptage');
  await clic('[data-act="compte-ok"]'); await p.waitForSelector('.pdt-module .cai-msg', { timeout: 30000 }); await lu();
  await photo('code-13-compte');
  await clic('[data-act="svue"][data-v="mouvements"]'); await photo('code-14-mouvements');

  // Pertes : le mois dernier, par catégorie.
  await onglet('pertes'); await clic('[data-act="wper"][data-v="avant"]'); await photo('code-15-pertes');

  // Développement : la page d'avant, sous la même rangée d'onglets.
  await p.click('.pdt-module [data-act="onglet"][data-v="developpement"]');
  await p.waitForSelector('.pd-ong', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('#dash .db-attente'), null, { timeout: 90000 });
  await photo('code-16-developpement');

  console.log('écritures', ecrit);
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
