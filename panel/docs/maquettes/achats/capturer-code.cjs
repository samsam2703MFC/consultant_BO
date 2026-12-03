/* « Achats », le code (03/12/2026) : le vrai dashboard (site assemblé servi en local), magasin 3, Achats branché sur le banc
 * (TF Buddy simulé, données fictives, achats_sim.php) avec le compte du magasin connecté ; le reste lu en production, en
 * lecture seule. Chaque onglet, une réception, une commande passée, l'inventaire et son résumé, Hors produit, le téléphone.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/achats/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
// Le jeton du compte du magasin, tel que le banc le reconnaît (employé 57, valeurs fictives).
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch('http://127.0.0.1:8099/banc/achats-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [], ecrit = [];
  const contexte = async (vp, mobile) => {
    const ctx = await b.newContext(Object.assign({ viewport: vp, deviceScaleFactor: 2, locale: 'fr-BE' }, mobile ? { isMobile: true, hasTouch: true } : {}));
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      const banc = /^\/(dashboard\/(achats|tfb)|fournisseurs\/reclamations\?)/.test(pa);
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
  const photo = async (q, nom, plein) => { await q.waitForTimeout(350); await q.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const lu = async q => { await (q || p).waitForSelector('.ach-module .ach', { timeout: 60000 }); await (q || p).waitForFunction(() => !document.querySelector('.ach-module .ach-fil') && !/Lecture /.test((document.querySelector('.ach-module .ach-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const onglet = async o => { await p.click(`.ach-module [data-act="onglet"][data-v="${o}"]`); await lu(); };
  const rail = async v => { await p.click(`#db-rail [data-vue="${v}"]`); await lu(); };

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=matieres', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await photo(p, 'code-1-matieres');
  await onglet('tarifs'); await p.click('.ach-module [data-act="evo"] >> nth=0'); await photo(p, 'code-2-tarifs');
  await onglet('fournisseurs'); await photo(p, 'code-3-fournisseurs');

  // Commandes fournisseurs : en cours, la réception de la commande SLFood (une brique de crème en moins), Nouvelle commande.
  await rail('cmdfour'); await photo(p, 'code-4-en-cours');
  await p.click('.ach-module [data-act="receptionner"][data-id="501"]'); await lu(); await p.waitForSelector('.ach-module [data-act="rec-valider"]');
  await p.click('.ach-module [data-act="livre"][data-id="L212"][data-v="-1"]');
  await photo(p, 'code-5-reception');
  await p.click('.ach-module [data-act="rec-valider"]'); await p.waitForSelector('.ach-module .ach-msg.ach-ok'); await lu();
  await photo(p, 'code-6-reception-faite');
  await onglet('nouvelle'); await p.waitForSelector('.ach-module [data-act="nv-commander"]', { timeout: 60000 });
  await photo(p, 'code-7-nouvelle-commande');
  await p.click('.ach-module [data-act="colis"][data-v="1"] >> nth=0');
  await p.click('.ach-module [data-act="nv-commander"]'); await p.waitForSelector('.ach-module .ach-msg.ach-ok', { timeout: 30000 }); await lu();
  await photo(p, 'code-8-commande-passee');
  await onglet('recues'); await p.click('.ach-module [data-act="detail"][data-id="486"]'); await p.waitForSelector('.ach-module tr.ach-det table'); await photo(p, 'code-9-recues');
  await onglet('demandes'); await photo(p, 'code-10-demandes');
  await p.click('.ach-module [data-act="cloturer-vieilles"]'); await p.waitForSelector('.ach-fen'); await photo(p, 'code-11-demandes-cloturer');
  await p.click('.ach-fen [data-act="confirmer"]'); await p.waitForSelector('.ach-module .ach-msg.ach-ok'); await lu();

  // Stock et inventaires.
  await rail('stock'); await photo(p, 'code-12-stock');
  await p.click('.ach-module [data-act="stF"][data-v="faux"]'); await photo(p, 'code-13-stock-a-corriger');
  await onglet('inventaire');
  for (const [i, v] of [[0, '4'], [1, '0'], [2, '5.5']]) { await p.fill(`.ach-module input[data-champ="compte"] >> nth=${i}`, v); await p.press(`.ach-module input[data-champ="compte"] >> nth=${i}`, 'Tab'); }
  await photo(p, 'code-14-inventaire');
  await p.click('.ach-module [data-act="invResume"]'); await p.waitForSelector('.ach-fen'); await photo(p, 'code-15-inventaire-resume');
  await p.click('.ach-fen [data-act="invValider"]'); await p.waitForSelector('.ach-module .ach-msg.ach-ok'); await lu();
  await onglet('historique'); await p.click('.ach-module [data-act="hist"] >> nth=0'); await p.waitForSelector('.ach-module tr.ach-det'); await lu(); await photo(p, 'code-16-historique');

  // Réclamations : Produits (la page d'avant, sous ses deux onglets) et Hors produit.
  await p.click('#db-rail [data-vue="reclamation"]'); await p.waitForSelector('.rc-ong'); await p.waitForTimeout(1500); await photo(p, 'code-17-reclamations-produits');
  await p.click('.rc-ong [data-rcong="hors"]'); await lu();
  await p.selectOption('.ach-module select[data-champ="hpF"]', '11'); await p.click('.ach-module [data-act="hpMotif"][data-v="late_delivery"]');
  await p.fill('.ach-module textarea[data-champ="hpTexte"]', 'Livrée à 11 h 20 au lieu de 7 h : la vitrine du matin était vide.');
  await photo(p, 'code-18-reclamations-hors-produit');

  // Le téléphone : Contrôle › Inventaire.
  const t = await contexte({ width: 390, height: 844 }, true);
  await t.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=stock', { waitUntil: 'domcontentloaded' }); await lu(t); await t.waitForTimeout(500);
  await photo(t, 'code-19-telephone-inventaire');

  console.log('écritures', ecrit);
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
