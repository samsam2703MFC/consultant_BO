/* Reprise des Achats et des Réclamations, lot 4 (le confort, 04/12/2026) : les captures avant / après, au banc.
 * Même montage que capturer.cjs (site assemblé, banc de TF Buddy simulé, données fictives, compte du magasin connecté),
 * sur les ports du lot 4 :
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8541 -t <site> <site>/router.php &
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8542 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/reprise-achats/capturer-lot4.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUOI = process.argv[2] === 'apres' ? 'apres' : 'avant';
const SITE = process.env.SITE || 'http://127.0.0.1:8541', BANC0 = process.env.BANC || 'http://127.0.0.1:8542';
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = BANC0 + '/api/cockpit';
// Le jeton du compte du magasin, à la forme du vrai (employé 57 dans `sub`, magasin 3 ; valeurs fictives du banc).
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch(BANC0 + '/banc/achats-raz'); await fetch(BANC0 + '/banc/barre-raz').catch(() => null);
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [], ecrit = [], rate = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    const banc = /^\/(dashboard\/(achats|tfb|barre)|fournisseurs\/reclamation(s|-refs)?(\?|$))/.test(pa) || !!r.request().headers()['x-tfb-jeton'];
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (m !== 'GET') { ecrit.push(m + ' ' + pa.split('?')[0]); }
    try {
      const h = { 'Content-Type': 'application/json' }, rh = r.request().headers();
      if (rh['x-tfb-jeton']) { h['X-TFB-Jeton'] = rh['x-tfb-jeton']; }
      if (rh.cookie) { h.Cookie = rh.cookie; }
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
  const photo = async (nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, 'lot4-' + QUOI + '-' + nom + '.png'), fullPage: !!plein }); console.log('✓', 'lot4-' + QUOI + '-' + nom); };
  const lu = async () => { await p.waitForSelector('.ach-module .ach', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.ach-module .ach-fil') && !/Lecture /.test((document.querySelector('.ach-module .ach-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const onglet = async o => { await p.click(`.ach-module [data-act="onglet"][data-v="${o}"]`); await lu(); };
  const rail = async v => { await p.click(`#db-rail [data-vue="${v}"]`); await lu(); };
  const pas = async (nom, f) => { try { await f(); } catch (e) { rate.push(nom + ' : ' + e.message.split('\n')[0]); console.log('✗', nom, e.message.split('\n')[0]); } };
  const fermer = async () => { await p.click('.ach-fen [data-act="fermer"]').catch(() => p.keyboard.press('Escape')); await p.waitForTimeout(200); };

  await p.goto(SITE + '/dashboard/?shop=3&vue=matieres', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);

  // §24 : Matières (source, catégorie, ID, allergènes).
  await pas('matières', async () => { await photo('1-matieres');
    if (QUOI === 'apres') { await p.selectOption('.ach-module select[data-champ="src"]', 'libre'); await lu(); await photo('1b-matieres-libres'); await p.selectOption('.ach-module select[data-champ="src"]', ''); await lu(); } });
  // §25 : Tarifs (prix à l'unité, TVA).
  await pas('tarifs', async () => { await onglet('tarifs'); await photo('2-tarifs'); });
  // §19 : un changement de prix annoncé par une notification (le lot de TF Buddy), puis « J'ai pris connaissance ».
  if (QUOI === 'apres') {
    await pas('changement de prix', async () => {
      await p.click('[data-bar="n"]');
      await p.waitForSelector('[data-bar="ouvrir"]', { timeout: 20000 });
      const n = await p.$$('[data-bar="ouvrir"]');
      let ok = false;
      for (const x of n) { if (/Tarifs|Matières|prix/i.test(await x.innerText())) { await x.click(); ok = true; break; } }
      if (!ok) { await n[0].click(); }
      await p.waitForSelector('.ach-module .ach-lot', { timeout: 30000 }); await lu(); await photo('2b-changement-de-prix');
      await p.click('.ach-module [data-act="lot-lu"]'); await p.waitForSelector('.ach-fen'); await p.click('.ach-fen [data-act="confirmer"]');
      await p.waitForSelector('.ach-module .ach-msg', { timeout: 30000 }); await lu(); await photo('2c-changement-de-prix-lu');
    });
  }
  // §20 : Fournisseurs (les contacts) ; §30 : le téléphone du contact dans la fenêtre e-mail.
  await pas('fournisseurs', async () => { await onglet('fournisseurs'); await photo('3-fournisseurs');
    if (QUOI === 'apres') { await p.click('.ach-module [data-act="contacts"][data-id="14"]'); await p.waitForSelector('.ach-fen'); await photo('3b-contacts');
      await p.click('.ach-fen [data-act="ct-ajouter"]'); await p.fill('.ach-fen [data-champ="ctNom"]', 'Sophie (livraisons)'); await p.fill('.ach-fen [data-champ="ctTel"]', '+32 470 00 00 00');
      await p.fill('.ach-fen [data-champ="ctEmail"]', 'livraisons@primeurs.example'); await p.click('.ach-fen [data-act="ct-enregistrer"]');
      await p.waitForFunction(() => !document.querySelector('.ach-fen .is-busy'), null, { timeout: 30000 }); await p.waitForTimeout(600); await photo('3c-contact-ajoute'); await fermer(); } });
  await pas('e-mail', async () => { await rail('cmdfour'); await photo('4-en-cours');
    await p.click('.ach-module [data-act="email"][data-id="503"]'); await p.waitForSelector('.ach-fen'); await p.waitForTimeout(1200); await photo('4b-email'); await fermer(); });
  // §22, §28 : Nouvelle commande (plafond du fournisseur, produit qu'il ne propose plus ; 90 jours, ventes 50 à 300 %).
  await pas('nouvelle commande', async () => { await onglet('nouvelle'); await p.selectOption('.ach-module select[data-champ="nvF"]', '11'); await lu();
    await p.waitForSelector('.ach-module [data-act="nv-commander"]', { timeout: 60000 }); await photo('5-nouvelle'); });
  // §29 : l'inventaire saisi (chercher une matière, compter en colis).
  await pas('inventaire', async () => { await rail('stock'); await onglet('inventaire'); await photo('6-inventaire');
    if (QUOI === 'apres') { await p.fill('.ach-module #ach-iq', 'farine'); await p.waitForTimeout(300); await p.click('.ach-module [data-act="invColis"] >> nth=0'); await p.waitForTimeout(300); await photo('6b-inventaire-recherche'); } });
  // Le cookie du jeton et les pastilles de l'historique des réclamations.
  await pas('réclamations', async () => { await p.click('#db-rail [data-vue="reclamation"]'); await p.waitForSelector('.rc-hist .rc-carte', { timeout: 60000 }); await p.waitForTimeout(1500);
    await p.evaluate(() => document.querySelector('.rc-hist').scrollIntoView()); await photo('7-reclamations-historique'); });

  console.log('écritures', ecrit);
  console.log('ratés', rate.length ? rate : 'aucun');
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
