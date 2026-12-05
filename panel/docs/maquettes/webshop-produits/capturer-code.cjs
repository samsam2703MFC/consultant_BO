/* « Boutique en ligne › Produits », le code (05/12/2026) : le vrai dashboard (site assemblé servi en local), magasin 3,
 * les routes de la boutique branchées sur le banc (TF Buddy simulé : boutique_sim.php ; les produits sont ceux du banc,
 * leurs réglages du webshop et l'état des autres magasins sont FICTIFS), avec le compte du magasin connecté ; le reste
 * est lu en production, en lecture seule. Le script fait aussi les gestes et vérifie, dans l'état du banc, que SEUL le
 * magasin 3 change : il s'arrête à la première vérification fausse.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/webshop-produits/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
let ok = 0;
const vrai = (c, quoi) => { if (!c) { throw new Error('FAUX : ' + quoi); } ok++; console.log('  ok', quoi); };
const etat = async () => (await fetch('http://127.0.0.1:8099/banc/vente-etat')).json();
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch('http://127.0.0.1:8099/banc/vente-raz');
  const err = [], envois = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
    const banc = /^\/dashboard\/(boutique|tfb|barre)/.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (m !== 'GET') { envois.push([pa, r.request().postData()]); }
    try {
      // Le jeton du banc ne part qu'au banc : en production il serait refusé, et le dashboard fermerait la session du magasin.
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j && banc) { h['X-TFB-Jeton'] = j; }
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
  const photo = async nom => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=boutique', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.waitForSelector('.btq-module .cai-tete', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  await p.waitForTimeout(6000);   // le rail finit de lire l'objectif du jour

  // L'onglet Produits : le tableau, catégorie › produits.
  await p.click('.btq-module .page-tabs__tab:has-text("Produits")');
  await p.waitForSelector('.btq-pr table tbody tr.pdt-cat', { timeout: 60000 });
  vrai(await p.locator('.btq-pr [data-act="pr-vente"]').count() > 30, 'le tableau a ses interrupteurs « En vente ici »');
  vrai(await p.locator('.btq-pr .btq-pr-sw.is-fixe').count() === 4, 'les 4 produits obligatoires du banc ont un interrupteur grisé, sans geste');
  vrai(await p.locator('.btq-pr .btq-pr-sw.is-fixe[data-act]').count() === 0, 'un interrupteur grisé ne porte aucun geste');
  vrai(await p.locator('.btq-pr [data-act="pr-filtre"][data-v="coupes"]').count() === 0, 'pas de filtre « Retirés par vous » tant que rien n’est retiré');
  await photo('code-1-tableau');

  // Un clic sur « En vente ici » : la confirmation sur la ligne, rien n'est encore envoyé.
  const ligne = p.locator('.btq-pr tbody tr', { hasText: 'Baguette Tradition' }).first();
  await ligne.locator('[data-act="pr-vente"]').click();
  await p.waitForSelector('.btq-pr [data-act="pr-oui"]');
  vrai(envois.length === 0 && (await etat()).ecrit.length === 0, 'la confirmation n’envoie rien');
  await photo('code-2-confirmation');
  await p.click('.btq-pr [data-act="pr-non"]');
  vrai(await p.locator('.btq-pr [data-act="pr-oui"]').count() === 0 && (await etat()).ecrit.length === 0, '« Annuler » referme, rien n’est envoyé');

  // Confirmer : UN envoi, le magasin 3 seul.
  await ligne.locator('[data-act="pr-vente"]').click();
  await p.click('.btq-pr [data-act="pr-oui"]');
  await p.waitForSelector('.btq-pr .cai-msg.cai-ok', { timeout: 60000 });
  await p.waitForSelector('.btq-pr [data-act="pr-filtre"][data-v="coupes"]', { timeout: 60000 });
  let E = await etat();
  vrai(envois.length === 1 && /^\/dashboard\/boutique\/produits\/vente/.test(envois[0][0]), 'le navigateur a fait un seul envoi');
  vrai(JSON.stringify(Object.keys(JSON.parse(envois[0][1])).sort()) === '["confirme","id","shop","vendre"]', 'il ne porte que le produit, le sens, la confirmation et le magasin');
  vrai(E.ecrit.length === 1 && E.ecrit[0][0] === 'PATCH' && E.ecrit[0][1] === '/shops/3/products/1300003' && JSON.stringify(E.ecrit[0][2]) === '{"sale_enabled":0}', 'TF Buddy a reçu un seul PATCH : /shops/3/products/1300003 {"sale_enabled":0}');
  vrai(JSON.stringify(Object.keys(E.hors)) === '["3:1300003"]', 'le produit est coupé au magasin 3 et nulle part ailleurs (Corbais, Halle, Sombreffe le vendent toujours)');
  vrai(/Les 3 autres magasins n’ont pas changé/.test(await p.locator('.btq-pr .cai-msg.cai-ok').innerText()), 'le message dit que les 3 autres magasins n’ont pas changé');
  await photo('code-3-retire');

  // « Retirés par vous » : la ligne grisée, et la remise en vente.
  await p.click('.btq-pr [data-act="pr-filtre"][data-v="coupes"]');
  vrai(await p.locator('.btq-pr tbody tr.btq-pr-off').count() === 1, 'le filtre « Retirés par vous » montre la ligne retirée');
  await photo('code-4-retires-par-vous');
  await p.click('.btq-pr tbody tr.btq-pr-off [data-act="pr-vente"]');
  await p.click('.btq-pr [data-act="pr-oui"]');
  await p.waitForSelector('.btq-pr .cai-msg.cai-ok:has-text("de nouveau en vente")', { timeout: 60000 });
  E = await etat();
  vrai(E.ecrit.length === 2 && E.ecrit[1][1] === '/shops/3/products/1300003' && JSON.stringify(E.ecrit[1][2]) === '{"sale_enabled":1}', 'la remise en vente : un seul PATCH, /shops/3/products/1300003 {"sale_enabled":1}');
  vrai(Object.keys(E.hors).length === 0 && E.table.length === 0, 'tout est de nouveau en vente dans les quatre magasins, la trace du cockpit est ôtée');
  await p.waitForFunction(() => !document.querySelector('.btq-pr [data-act="pr-filtre"][data-v="coupes"]'), null, { timeout: 60000 });
  await photo('code-5-remis-en-vente');

  // « Tout replier » et la recherche.
  await p.click('.btq-pr [data-act="pr-tout"]');
  vrai(await p.locator('.btq-pr [data-act="pr-vente"]').count() === 0 && await p.locator('.btq-pr tr.pdt-cat').count() > 3, '« Tout replier » ne laisse que les catégories');
  await photo('code-6-tout-replie');
  await p.click('.btq-pr [data-act="pr-tout"]');
  await p.fill('.btq-module [data-champ="pq"]', 'croissant');
  await p.waitForTimeout(300);
  vrai(await p.locator('.btq-pr [data-act="pr-vente"], .btq-pr .btq-pr-sw.is-fixe').count() <= 6 && await p.locator('.btq-pr tbody tr', { hasText: 'Croissant' }).count() >= 1, 'la recherche réduit le tableau');
  vrai(await p.evaluate(() => document.activeElement && document.activeElement.dataset.champ === 'pq'), 'la case de recherche garde le curseur');
  await photo('code-7-recherche');

  await b.close();
  if (err.length) { console.log('ERREURS DE PAGE :\n' + err.join('\n')); process.exit(1); }
  console.log(ok + ' vérifications, 0 fausse ; aucune erreur de page');
})().catch(e => { console.error(e.message); process.exit(1); });
