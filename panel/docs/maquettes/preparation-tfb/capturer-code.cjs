/* « Commandes › Préparation et Nouvelle commande », le code (03/12/2026, module 6 du transfert de TF Buddy) : le vrai
 * dashboard (site assemblé servi en local), magasin 3, la vue Préparation branchée sur le banc (TF Buddy simulé :
 * preparation_sim.php, noms des produits du réseau, clients et commandes FICTIFS) avec le compte du magasin connecté ;
 * le reste lu en production, en lecture seule (la liste des commandes, qui porte de vrais noms, n'est pas ouverte).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/preparation-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch('http://127.0.0.1:8099/banc/preparation-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [], ecrit = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => {
    localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 }));
    localStorage.setItem('pco-vue:3', 'preparation');
  }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    const banc = /^\/dashboard\/(preparation|tfb)/.test(pa);
    // La liste des commandes du magasin (de vrais clients) : pas lue pour la capture.
    if (/^\/dashboard\/commandes/.test(pa)) { return r.fulfill({ status: 503, json: { error: 'capture : non lue' } }); }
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
  const photo = async (nom, plein) => { await p.waitForTimeout(350); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const lu = async () => { await p.waitForSelector('.prp-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.prp-module .cai-fil') && !/Lecture /.test((document.querySelector('.prp-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const clic = async s => { await p.click('.prp-module ' + s); await lu(); };
  const fini = async () => { await p.waitForSelector('.prp-module .cai-msg', { timeout: 30000 }); await lu(); };

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=commandes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await photo('code-1-preparation');
  await clic('[data-act="filtre"][data-v="toutes"]'); await photo('code-2-toutes');

  // Le détail d'une commande du magasin, encore nouvelle : ses lignes, ses gestes.
  await clic('[data-act="ouvrir"][data-id="120311"]'); await photo('code-3-detail');
  // Commencer une commande : 1 → 5, avec l'état lu.
  await clic('[data-act="statut"][data-id="120306"]'); await fini(); await photo('code-4-commencee');
  // Changer de client : la recherche parmi les clients du magasin.
  await clic('[data-act="g-client"][data-id="120311"]');
  await p.fill('.prp-module #prp-gcq', 'lamb'); await p.waitForSelector('.prp-module .prp-res [data-act="cl-choisir"]', { timeout: 30000 });
  await p.evaluate(() => document.querySelector('.prp-module .prp-geste').scrollIntoView({ block: 'center' }));
  await photo('code-5-changer-client');
  await clic('[data-act="g-annuler"]');
  // Supprimer : la question, sur la ligne.
  await clic('[data-act="ouvrir"][data-id="120307"]'); await clic('[data-act="g-suppr"][data-id="120307"]');
  await p.evaluate(() => document.querySelector('.prp-module .prp-geste').scrollIntoView({ block: 'center' }));
  await photo('code-6-supprimer');
  await clic('[data-act="g-ok"]'); await fini(); await p.evaluate(() => window.scrollTo(0, 0)); await photo('code-7-supprimee');

  // Nouvelle commande : le client, le retrait, les produits du catalogue de ce jour, un prix changé.
  await clic('[data-act="nouvelle"]');
  await p.fill('.prp-module #prp-cq', 'gill'); await p.waitForSelector('.prp-module .prp-res [data-act="cl-choisir"]', { timeout: 30000 });
  await clic('.prp-res [data-act="cl-choisir"] >> nth=0');
  await p.fill('.prp-module #prp-rh', '21:30');
  await p.fill('.prp-module #prp-com', 'à emballer pour un anniversaire');
  for (const [q, n] of [['croissant', '12'], ['baguette', '4'], ['abricot', '1']]) {
    await p.fill('.prp-module #prp-pq', q); await p.waitForSelector('.prp-module .prp-res [data-act="l-ajouter"]', { timeout: 30000 });
    await p.click('.prp-module .prp-res [data-act="l-ajouter"] >> nth=0');
    const i = (await p.$$('.prp-module input.prp-n')).length - 1;
    await p.fill(`.prp-module input.prp-n[data-l="${i}"]`, n);
  }
  await p.fill('.prp-module input.prp-p[data-l="1"]', '2,50');
  await p.fill('.prp-module #prp-pq', 'tarte'); await p.waitForSelector('.prp-module .prp-res [data-act="l-ajouter"]', { timeout: 30000 });
  await photo('code-8-nouvelle');
  await p.fill('.prp-module #prp-pq', '');
  await clic('[data-act="s-ok"]'); await fini(); await photo('code-9-creee');

  // Modifier une commande en production : ses lignes, une quantité.
  await clic('[data-act="ouvrir"][data-id="120303"]'); await p.click('.prp-module [data-act="modifier"][data-id="120303"]');
  await p.waitForSelector('.prp-module .prp-saisie', { timeout: 30000 }); await lu();
  await p.fill('.prp-module input.prp-n[data-l="0"]', '3');
  await photo('code-10-modifier');
  await clic('[data-act="s-annuler"]');

  // L'heure limite des commandes du lendemain.
  await clic('[data-act="coup"]'); await p.fill('.prp-module #prp-coup', '15:00'); await photo('code-11-heure-limite');
  await clic('[data-act="coup-ok"]'); await fini(); await photo('code-12-heure-enregistree', true);

  console.log('écrit :', ecrit.join(', '));
  if (err.length) { console.log('ERREURS :\n' + err.join('\n')); }
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
