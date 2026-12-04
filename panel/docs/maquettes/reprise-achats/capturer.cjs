/* Reprise des Achats et des Réclamations (04/12/2026, audit D-matieres-achats) : les captures avant / après, au banc.
 * Le vrai dashboard (site assemblé servi en local), magasin 3, Achats et Réclamations branchés sur le banc (TF Buddy simulé,
 * données fictives, achats_sim.php) avec le compte du magasin connecté ; le reste lu en production, en lecture seule (toute
 * écriture hors du banc est refusée par la capture).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8341 -t <site> <site>/router.php &
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8342 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/reprise-achats/capturer.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUOI = process.argv[2] === 'apres' ? 'apres' : 'avant';
const SITE = process.env.SITE || 'http://127.0.0.1:8341', BANC0 = process.env.BANC || 'http://127.0.0.1:8342';
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = BANC0 + '/api/cockpit';
// Le jeton du compte du magasin, tel que le banc le reconnaît (employé 57, valeurs fictives).
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch(BANC0 + '/banc/achats-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [], ecrit = [], rate = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    // Au banc : Achats, Réclamations, le compte du magasin, et tout appel qui porte son jeton (la production ne le connaît pas :
    // elle le dirait expiré et l'écran l'oublierait).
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
  const photo = async (nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, QUOI + '-' + nom + '.png'), fullPage: !!plein }); console.log('✓', QUOI + '-' + nom); };
  const lu = async () => { await p.waitForSelector('.ach-module .ach', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.ach-module .ach-fil') && !/Lecture /.test((document.querySelector('.ach-module .ach-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const onglet = async o => { await p.click(`.ach-module [data-act="onglet"][data-v="${o}"]`); await lu(); };
  const rail = async v => { await p.click(`#db-rail [data-vue="${v}"]`); await lu(); };
  const pas = async (nom, f) => { try { await f(); } catch (e) { rate.push(nom + ' : ' + e.message.split('\n')[0]); console.log('✗', nom, e.message.split('\n')[0]); } };

  await p.goto(SITE + '/dashboard/?shop=3&vue=matieres', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);

  // E1 : les frais de port des fournisseurs.
  await pas('fournisseurs', async () => { await onglet('fournisseurs'); await photo('1-fournisseurs-frais'); });
  // §4, §5, §6, E6 : En cours (archiver, le suivi chez le fournisseur, les commandes complémentaires).
  await pas('en cours', async () => { await rail('cmdfour'); await photo('2-en-cours', true); });
  if (QUOI === 'apres') { await pas('suivi', async () => { await p.click('.ach-module [data-act="suivi"][data-id="501"]'); await p.waitForSelector('.ach-module .ach-suivi', { timeout: 30000 }); await photo('2b-suivi-fournisseur'); await p.click('.ach-module [data-act="suivi"][data-id="501"]'); }); }
  // E5, §9, §10 : la livraison libre.
  await pas('livraison libre', async () => { await p.click('.ach-module [data-act="libre"]'); await p.waitForSelector('.ach-fen'); await p.waitForTimeout(800); await photo('3-livraison-libre');
    if (QUOI === 'apres') { await p.selectOption('.ach-fen select[data-champ="liMat"]', { index: 1 }); await p.waitForTimeout(300); await p.click('.ach-fen [data-act="liNouveauF"]'); await p.fill('.ach-fen input[data-champ="nfTva"]', 'BE0477123456');
      await p.click('.ach-fen [data-act="nfChercher"]'); await p.waitForFunction(() => !document.querySelector('.ach-fen .is-busy'), null, { timeout: 30000 }); await photo('3b-nouveau-fournisseur'); }
    await p.click('.ach-fen [data-act="fermer"]').catch(() => p.keyboard.press('Escape')); });
  // §7, §8 : la réception (prix du colis, puis ce que TF Buddy répond).
  await pas('réception', async () => { await p.click(`.ach-module [data-act="receptionner"][data-id="${QUOI === 'apres' ? 503 : 501}"]`); await lu(); await p.waitForSelector('.ach-module [data-act="rec-valider"]');
    await photo('4-reception');
    await p.click('.ach-module [data-act="rec-valider"]'); await p.waitForSelector('.ach-module .ach-msg', { timeout: 30000 }); await lu(); await photo('5-reception-faite'); });
  // E1, §15 : Nouvelle commande sous le minimum.
  await pas('nouvelle commande', async () => { await onglet('nouvelle'); await p.selectOption('.ach-module select[data-champ="nvF"]', '12'); await lu();
    await p.waitForSelector('.ach-module [data-act="nv-commander"]', { timeout: 60000 });
    // Une seule ligne, un colis : sous le minimum de 150 €.
    for (let i = 0; i < 40; i++) { const L = await p.$$('.ach-module input[data-champ="colis"]'); if (L.length <= 1) { break; } await L[L.length - 1].fill('0'); await L[L.length - 1].press('Tab'); await p.waitForTimeout(80); }
    await p.fill('.ach-module input[data-champ="colis"] >> nth=0', '1'); await p.press('.ach-module input[data-champ="colis"] >> nth=0', 'Tab'); await photo('6-nouvelle-sous-minimum'); });
  // §11 : Reçues (filtre par matière).
  await pas('reçues', async () => { await onglet('recues'); await photo('7-recues');
    if (QUOI === 'apres') { await p.selectOption('.ach-module select[data-champ="matF"]', { index: 1 }); await lu(); await photo('7b-recues-par-matiere'); await p.selectOption('.ach-module select[data-champ="matF"]', ''); await lu(); } });
  // Bloquant 1, E2 : réclamer une ligne d'une livraison reçue.
  await pas('réclamer', async () => { await p.click('.ach-module [data-act="detail"][data-id="486"]'); await p.waitForSelector('.ach-module tr.ach-det table');
    await p.click('.ach-module [data-act="reclamer"][data-v="486"] >> nth=0'); await p.waitForSelector('#rc-liv, .rc-form, .rc-ong', { timeout: 60000 }); await p.waitForTimeout(2500); await photo('8-reclamer-livraison', true); });
  // §16 : l'historique des réclamations.
  await pas('historique réclamations', async () => { await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await photo('9-reclamations-historique', true); });
  // §18 : Hors produit.
  await pas('hors produit', async () => { await p.click('.rc-ong [data-rcong="hors"]'); await lu(); await p.selectOption('.ach-module select[data-champ="hpF"]', '11'); await p.waitForTimeout(800); await photo('10-hors-produit', true); });
  // E4, §12 : l'inventaire et son résumé (les matières non comptées).
  await pas('inventaire', async () => { await rail('stock'); await onglet('inventaire');
    for (const [i, v] of [[0, '4'], [1, '0'], [2, '5.5']]) { await p.fill(`.ach-module input[data-champ="compte"] >> nth=${i}`, v); await p.press(`.ach-module input[data-champ="compte"] >> nth=${i}`, 'Tab'); }
    await p.click('.ach-module [data-act="invResume"]'); await p.waitForSelector('.ach-fen'); await photo('11-inventaire-resume');
    await p.click('.ach-fen [data-act="fermer"]').catch(() => p.keyboard.press('Escape')); await p.click('.ach-module [data-act="invToutRaz"]'); await p.click('.ach-fen [data-act="confirmer"]'); });
  // E3, §14 : le scanner (deux colis du même code, un autre, un inconnu).
  await pas('scanner', async () => { await p.click('.ach-module [data-act="invMode"][data-v="scanner"]'); await p.waitForSelector('#ach-code');
    for (const c of ['5410000000211', '5410000000211', '5410000000201', '999000111']) { await p.fill('#ach-code', c); await p.press('#ach-code', 'Enter'); }
    await p.click('.ach-module [data-act="codes"]'); await p.waitForFunction(() => !document.querySelector('.ach-module .is-busy'), null, { timeout: 30000 }); await photo('12-scanner');
    if (QUOI === 'apres') { await p.click('.ach-module [data-act="invResume"]'); await p.waitForSelector('.ach-fen'); await photo('12b-scanner-resume'); await p.click('.ach-fen [data-act="fermer"]'); } });
  // §13 : l'historique des inventaires et le détail du dernier.
  await pas('historique', async () => { await onglet('historique'); await p.click('.ach-module [data-act="hist"] >> nth=0'); await p.waitForSelector('.ach-module tr.ach-det'); await lu(); await photo('13-historique'); });

  console.log('écritures', ecrit);
  console.log('ratés', rate.length ? rate : 'aucun');
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
