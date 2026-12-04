/* Lot 4 de la reprise de Ventes, Commandes, Livraison, Caisse, barre du haut et résumé du jour (04/12/2026, audit A, confort
 * 15 à 27 et la fin du gênant 5) : avant (le code du commit 0195dc5f8) et après, sur le vrai dashboard (site assemblé servi en
 * local), magasin 3, le compte TF Buddy du magasin connecté (jeton du banc). Comme capturer.cjs : les routes des modules
 * repris vont au banc (TF Buddy simulé, données FICTIVES) ; le reste est lu en production, en LECTURE SEULE.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8511 -t <site> <site>/router.php &
 *   TMPDIR=<tmp> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8512 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/reprise-ventes/capturer-lot4.cjs apres 8511 8512
 *   (avant : la même chose depuis un worktree du commit 0195dc5f8, sur 8513 et 8514 ; node … avant 8513 8514) */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUOI = process.argv[2] || 'apres', SITE = 'http://127.0.0.1:' + (process.argv[3] || '8511'), BANC = 'http://127.0.0.1:' + (process.argv[4] || '8512');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57, sub: 57 }) + '.banc-magasin';
const APRES = QUOI === 'apres';
const AUJ = new Date().toISOString().slice(0, 10), MD = (new Date().getMonth() + 1) * 100 + new Date().getDate();
(async () => {
  for (const r of ['livraison-raz', 'preparation-raz', 'caisse-raz', 'barre-raz', 'reglages-raz', 'redevances-raz']) { await fetch(BANC + '/banc/' + r); }
  // Un ticket du jour avec une unité offerte (caisse_sim.php, lot 4) : lu au banc, comme l'écran le lirait.
  const H = { 'X-TFB-Jeton': JETON };
  const tk = await (await fetch(BANC + '/api/cockpit/dashboard/caisse/tickets?shop=3&date=' + AUJ, { headers: H })).json().catch(() => ({}));
  let offert = null;
  for (const t of ((tk && tk.tickets) || []).filter(x => x.id % 5 === 0)) {
    const a = await (await fetch(BANC + '/api/cockpit/dashboard/caisse/a-corriger?shop=3&id=' + t.id, { headers: H })).json().catch(() => ({}));
    if (a && a.ok && a.etat && a.etat.lignes.some(l => l.repartition && l.offert > 0)) { offert = t.id; break; }
  }
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [], ecrit = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => {
    localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 }));
    if (!sessionStorage.getItem('capture')) { sessionStorage.setItem('capture', '1'); localStorage.setItem('pco-vue:3', 'liste'); localStorage.setItem('pco-per:3', 'jour'); }
  }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
    const banc = /^\/dashboard\/(commandes|preparation|tfb|livraison|caisse|barre|clients|reglages|redevances|taches\/retard|personnel)/.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (m !== 'GET') { ecrit.push([pa.split('?')[0], JSON.parse(r.request().postData() || '{}')]); }
    try {
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
      const res = await fetch((banc ? BANC + '/api/cockpit' : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
  const photo = async (nom, sel) => {
    await p.waitForTimeout(600);
    if (sel) { await p.evaluate(s => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'center' }); } }, sel); await p.waitForTimeout(300); }
    await p.screenshot({ path: path.join(OUT, 'lot4-' + QUOI + '-' + nom + '.png') }); console.log('✓', 'lot4-' + QUOI + '-' + nom);
  };
  const essai = async (quoi, f) => { try { await f(); } catch (e) { err.push(quoi + ' : ' + e.message.split('\n')[0]); } };
  const ouvrir = async (vue, sel) => {
    await p.goto(SITE + '/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    if (sel) { await p.waitForSelector(sel, { timeout: 90000 }); }
    await p.evaluate(() => document.fonts.ready);
  };
  const lv = async () => { await p.waitForSelector('.lv-module .lv-page > .ml', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.lv-module .lv-fil')); };
  const caisse = async onglet => {
    await ouvrir('caisse'); await p.waitForTimeout(2500);
    if (onglet) { await p.click(`.cai [data-act="onglet"][data-v="${onglet}"]`); await p.waitForTimeout(2500); }
  };

  // 1. La barre du haut : une notification urgente en texte, à côté de la licence et des redevances (confort 27).
  await essai('barre', async () => { await ouvrir('tournees'); await lv(); await p.waitForTimeout(2500); await photo('01-barre-du-haut'); });

  // 2. Caisse › Corriger : sur une ligne qui a des unités offertes, combien des unités rendues l'étaient (confort 15).
  await essai('corriger', async () => {
    await caisse();
    if (offert === null) { throw new Error('aucun ticket du jour avec une unité offerte au banc'); }
    await p.evaluate(id => { const r = document.querySelector('.cai'); r.insertAdjacentHTML('beforeend', `<button type="button" id="cap-cor" data-act="corriger" data-id="${id}" hidden></button>`); r.querySelector('#cap-cor').click(); }, offert);
    await p.waitForSelector('.cai [data-act="cq"]', { timeout: 30000 });
    // Rendre les deux unités de la ligne qui en a une offerte.
    await p.evaluate(() => { const i = [...document.querySelectorAll('.cai input[data-champ="cq"]')][0]; if (i) { i.value = '2'; i.dispatchEvent(new Event('change', { bubbles: true })); } });
    await p.waitForTimeout(600);
    await p.fill('.cai [data-champ="motif"]', 'Sandwich tombé au comptoir').catch(() => {});
    await photo('02-caisse-corriger-offert');
  });

  // 3. Caisse › Corrections : période libre, selon la vente, rendu en, par ; le détail d'une correction annulée (16, 17).
  await essai('corrections', async () => {
    await caisse('corrections');
    if (APRES) { await p.selectOption('.cai [data-champ="cper"]', 'libre'); await p.waitForTimeout(2000); }
    await p.click('.cai [data-act="cdet"][data-id="90"]'); await p.waitForTimeout(2000);
    await photo('03-caisse-corrections-detail');
  });

  // 4. Caisse › Contrôle : les filtres, le score, « Même paiement », Ignorer, la fenêtre jusqu'à 60 minutes (18).
  await essai('controle', async () => {
    await caisse('controle');
    await p.click('.cai [data-act="cf"][data-v="tout"]').catch(() => {}); await p.waitForTimeout(800);
    await p.click('.cai [data-act="paire"] >> nth=0').catch(() => {}); await p.waitForTimeout(800);
    await photo('04-caisse-controle');
  });

  // 5. Caisse › Tickets : Entreprises et Particuliers séparés (19).
  await essai('tickets', async () => {
    await caisse();
    await p.click(APRES ? '.cai [data-act="filtre"][data-v="pro"]' : '.cai [data-act="filtre"][data-v="clients"]').catch(() => {}); await p.waitForTimeout(800);
    await photo('05-caisse-tickets-entreprises');
  });

  // 6. Commandes › Préparation : le détail d'une commande de bureau (payeur, source, totaux, TVA des lignes) et son reçu (21, 22).
  await essai('preparation', async () => {
    await ouvrir('commandes', '.pco-bascule');
    await p.click('.pco-bascule [data-v="preparation"]');
    await p.waitForSelector('.prp-t tbody tr', { timeout: 60000 });
    await p.click(`.prp-module [data-act="ouvrir"][data-id="${MD * 100 + 3}"]`); await p.waitForTimeout(1200);
    await photo('06-preparation-detail', '.prp-det');
    // 7. L'heure limite et son fuseau (23).
    await p.click('.prp-module [data-act="coup"]'); await p.waitForTimeout(600);
    await p.evaluate(() => window.scrollTo(0, 0));
    await photo('07-preparation-heure-limite');
  });

  // 8. Commandes : une commande à placer, ses bureaux possibles et la recherche d'un site (gênant 5).
  await essai('commande', async () => {
    await ouvrir('commandes', '.pco-bascule'); await p.click('.pco-bascule [data-v="liste"]'); await p.waitForSelector('.pco-table tbody tr.pco-ligne', { timeout: 60000 });
    await p.click(`.pco-ligne[data-id="${MD * 100 + 3}"]`); await p.waitForSelector('.pco-fen', { timeout: 30000 });
    if (await p.$('#pco-sq')) { await p.fill('#pco-sq', 'bur'); await p.waitForTimeout(500); }
    await photo('08-commande-bureaux-possibles');
    await p.keyboard.press('Escape');
  });

  // 9. Livraison › Clients des bureaux : filtres et nombres (25).
  await essai('membres', async () => {
    await ouvrir('membres'); await lv();
    if (await p.$('#lv-fx')) { await p.selectOption('#lv-fx', 'sanstel').catch(() => {}); await p.waitForTimeout(500); await p.selectOption('#lv-fx', '').catch(() => {}); }
    await photo('09-livraison-clients-filtres');
    // 10. La fiche : la TVA vérifiée par VIES (25).
    await p.click('.lv-module tr[data-act="m-ouvrir"] >> nth=0 >> td >> nth=0'); await p.waitForTimeout(800);
    if (APRES) {
      await p.fill('#lv-c-tax_number', 'BE0712345678').catch(() => {});
      await p.click('.lv-module [data-act="m-vies"]').catch(() => {}); await p.waitForTimeout(1500);
      await p.evaluate(() => { const e = document.querySelector('#lv-vies'); if (e) { e.scrollIntoView({ block: 'center' }); } });
    }
    await photo('10-livraison-fiche-vies');
  });

  // 11. Livraison › Modifier une tournée : les codes postaux proposés (24).
  await essai('codes', async () => {
    await ouvrir('tournees'); await lv();
    await p.click('.lv-module [data-act="t-ouvrir"][data-id="1"]'); await p.waitForTimeout(800);
    await p.click('.lv-module [data-act="t-modifier"]'); await p.waitForTimeout(1000);
    await p.click('#lv-c-postcodes'); await p.keyboard.press('End'); await p.keyboard.type(', 604'); await p.waitForTimeout(1500);
    await p.evaluate(() => { const e = document.querySelector('#lv-c-postcodes'); if (e) { e.scrollIntoView({ block: 'center' }); } });
    await photo('11-tournee-codes-postaux');
    await p.keyboard.press('Escape');
  });

  // 12. Nouvelle tournée, étape 2 : un second créneau le lundi (la seconde fenêtre horaire de l'assistant).
  await essai('nouvelle', async () => {
    await ouvrir('tournees'); await lv();
    await p.click('.lv-module [data-act="t-nouvelle"]'); await p.waitForTimeout(1200);
    await p.fill('#pcl-c-m-name', 'Midi · Gosselies'); await p.fill('#pcl-c-m-start_time', '11:15');
    await p.click('[data-act="t-suivant"]'); await p.waitForTimeout(800);
    for (const [k, v] of [['de', '11:30'], ['a', '12:00'], ['lim', '10:00']]) { await p.fill(`#pcl-t-1-${k}`, v).catch(() => {}); }
    if (APRES) {
      await p.click('[data-act="t-creneau-plus"][data-v="1"]'); await p.waitForTimeout(500);
      for (const [k, v] of [['de', '12:30'], ['a', '13:00']]) { await p.fill(`#pcl-t-1-1-${k}`, v).catch(() => {}); }
    }
    await photo('12-nouvelle-tournee-creneaux');
  });

  // 13. Opérationnel : le résumé du jour, les vendeurs et les portions en clair (26).
  await essai('operationnel', async () => {
    await ouvrir('ops'); await p.waitForTimeout(6000);
    await p.evaluate(() => { const e = [...document.querySelectorAll('.db-lab')].find(x => /résumé du jour/.test(x.textContent)); const c = e ? e.closest('.db-card') : null; if (c) { const d = c.querySelector('details'); if (d) { d.open = true; } c.scrollIntoView({ block: 'center' }); } });
    await photo('13-operationnel-resume');
  });

  console.log('écritures envoyées au banc :', ecrit.length ? JSON.stringify(ecrit) : 'aucune');
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
