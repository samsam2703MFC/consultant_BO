/* Reprise de l'audit E (04/12/2026) : Mon équipe (PIN, téléphone, liste, notes) et Vendre › Concurrence (gérer les
 * concurrents, corriger un prix). Captures AVANT (le code de 8e1d31cc) et APRÈS, au banc : TF Buddy simulé
 * (personnel_sim.php, concurrents_sim.php : PERSONNES ET COMMERCES FICTIFS), le compte du magasin connecté. La page
 * Concurrence reçoit ici des relevés FICTIFS (ceux du banc) ; le reste du dashboard est lu en production, en GET seulement.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8355 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8351 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   QUAND=apres SITE=8355 BANC=8351 node panel/docs/maquettes/reprise-equipe/capturer.cjs
 *   (AVANT : le même, depuis une copie de 8e1d31cc, QUAND=avant SITE=8352 BANC=8353) */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUAND = process.env.QUAND === 'avant' ? 'avant' : 'apres', SITE = 'http://127.0.0.1:' + (process.env.SITE || '8355'), BANC0 = 'http://127.0.0.1:' + (process.env.BANC || '8351');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = BANC0 + '/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const J = n => new Date(Date.now() - n * 864e5).toISOString().slice(0, 10);
/** La page Concurrence : les relevés FICTIFS du banc (concurrents_sim.php), à la forme de /benchmarks/magasin. */
const bm = () => {
  const c = { 71: ['Boulangerie du Centre (fictive)', 'bakery', 'Gosselies', 0.4, '6041'], 72: ['Supermarché Exemple', 'market', 'Gosselies', 1.2, null], 73: ['Pâtisserie Imaginaire', QUAND === 'avant' ? 'Artisan' : 'bakery', 'Jumet', 2.5, null] };
  const r = (id, obs, cid, produit, prix, promo, vu) => ({ id, observation: obs, concurrentId: cid, concurrent: c[cid][0], type: c[cid][1], cp: c[cid][4], distance: c[cid][3], produit, monProduit: 501, monProduitNom: 'Croissant au beurre',
    prix, promo, unite: 'piece', taille: null, vuLe: vu, notes: '', source: 'api' });
  return { shop: 3, lu: J(0) + ' 08:00', releves: [r(9001, 801, 71, 'Croissant au beurre', 1.25, null, J(3)), r(9004, 802, 71, 'Croissant au beurre', 1.2, null, J(40)), r(9008, 805, 72, 'Croissant au beurre x6', 4.2, null, J(8)), r(9009, 806, 73, 'Croissant pur beurre', 1.6, null, J(15))],
    referentiel: [], concurrents: Object.entries(c).map(([id, x]) => ({ id: +id, nom: x[0], type: x[1], ville: x[2], cp: x[4] })), parCp: null, familles: {}, kpi: null, produits: [], erreur: null };
};
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch(BANC0 + '/banc/personnel-raz'); if (QUAND === 'apres') { await fetch(BANC0 + '/banc/concurrents-raz'); }
  const err = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/benchmarks\/magasin\?/.test(pa)) { return r.fulfill({ json: bm() }); }
    if (/^\/exploitation\/promos-magasin\/produits\?/.test(pa)) { return r.fulfill({ json: { produits: [{ id: 501, nom: 'Croissant au beurre', cat: 'Viennoiserie', prixTtc: 1.3 }] } }); }
    if (/^\/analyse\/produits\?/.test(pa)) { return r.fulfill({ json: { produits: [] } }); }
    // Les notifications de TF Buddy : aucune au banc (en production, le jeton fictif serait « expiré » et oublié).
    if (/^\/dashboard\/barre\/notifications/.test(pa)) { return r.fulfill({ json: { ok: true, notifications: [], n: 0, page: 0, suite: false } }); }
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [], shops: [] } }); }
    const banc = /^\/dashboard\/(equipe|personnel|taches\/retard|tfb|concurrents)/.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j && banc) { h['X-TFB-Jeton'] = j; }
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
  const photo = async nom => { await p.waitForTimeout(500); await p.screenshot({ path: path.join(OUT, QUAND + '-' + nom + '.png') }); console.log('✓', QUAND + '-' + nom); };
  const ouvrir = async (vue, plus) => {
    await p.goto(SITE + '/dashboard/?shop=3&vue=' + vue + (plus || ''), { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };
  const fiche = async (nom, onglet) => {
    await p.click('[data-eqp-rv="carte"]').catch(() => {});
    await p.click(`.eqp-ligne:has-text("${nom}")`); await p.click('.eqp-fiche [data-eqp-fiche]');
    await p.waitForSelector('[data-eqp-fp-onglet]', { timeout: 60000 });
    if (onglet) { await p.click(`[data-eqp-fp-onglet="${onglet}"]`); await p.waitForSelector('.eqp-fp-ev, .eqp-err', { timeout: 60000 }); } else { await p.waitForSelector('.eqp-fp-cols', { timeout: 60000 }); }
  };
  const fermerFiche = async () => { await p.keyboard.press('Escape'); await p.evaluate(() => { const x = document.querySelector('[data-eqp-fp-fermer]'); if (x) { x.click(); } }); await p.waitForTimeout(300); };

  // 1. Responsabilités : l'alerte des téléphones et l'interrupteur Carte / Liste
  await ouvrir('equipe');
  await p.waitForSelector('.eqp .eqp-table tbody tr', { timeout: 60000 });
  if (QUAND === 'apres') { await p.waitForSelector('.eqp-tel-alerte', { timeout: 30000 }); }
  await photo('1-responsabilites');
  if (QUAND === 'apres') {
    await p.click('[data-eqp-rv="liste"]'); await p.waitForSelector('.eqp-liste tbody tr', { timeout: 30000 });
    await photo('2-liste');
    await p.click('[data-eqp-sanstel]'); await p.waitForTimeout(200);
    await photo('3-liste-telephone-a-corriger');
    await p.click('[data-eqp-rv="carte"]');
  }
  // 2. La fiche : les accès
  await fiche('Noah Peeters');
  await p.evaluate(() => { const x = [...document.querySelectorAll('.eqp-fp-cols h4')].find(h => /Accès/.test(h.textContent)); if (x) { x.scrollIntoView({ block: 'center' }); } });
  await photo('4-fiche-acces');
  if (QUAND === 'apres') {
    await p.click('[data-eqp-acces="telephone"]'); await p.waitForSelector('.pst-acces');
    await p.fill('.pst-acces [data-pst="telephone"]', '+33 6 12 34 56 78');
    await photo('5-corriger-telephone');
    await p.click('.pst-acces [data-pst-acces]');
    await p.waitForSelector('.eqp-flash', { timeout: 30000 }); await p.waitForTimeout(800);
    await photo('6-telephone-corrige');
    await p.click('[data-eqp-acces="pin"]'); await p.waitForSelector('.pst-acces');
    await p.fill('.pst-acces [data-pst-pin]', '4826');
    await photo('7-reinitialiser-pin');
    await p.click('.pst-acces [data-pst-fermer].btn');
  }
  await fermerFiche();
  // 3. Les notes d'une personne
  await fiche('Emma Lefèvre', 'evaluations');
  await photo('8-fiche-notes');
  if (QUAND === 'apres') {
    await p.click('[data-eqp-fp-modif]'); await p.waitForSelector('[data-eqp-fp-mot]');
    await photo('9-modifier-note');
    await p.click('[data-eqp-fp-passer]');
    await p.click('[data-eqp-fp-suppr]'); await p.waitForSelector('[data-eqp-fp-suppr-ok]');
    await photo('10-supprimer-note');
    await p.click('[data-eqp-fp-suppr-ok]'); await p.waitForFunction(() => !document.querySelector('[data-eqp-fp-suppr-ok]'), null, { timeout: 30000 }); await p.waitForTimeout(600);
    await photo('11-note-supprimee');
  }
  await fermerFiche();
  // 4. Le planning : un service passé
  await p.click('[data-eqp-onglet="planning"]');
  const hier = J(1);
  await p.waitForSelector(`[data-eqp-cell="${hier}"][data-emp="63"] [data-eqp-svc]`, { timeout: 90000 });
  await p.click(`[data-eqp-cell="${hier}"][data-emp="63"] [data-eqp-svc]`);
  await p.waitForSelector('.eqp-fo-tete', { timeout: 30000 });
  await photo('12-planning-service-passe');
  if (QUAND === 'apres') {
    await p.click('[data-eqp-noter-sv]'); await p.waitForSelector('[data-eqp-fp-mot]', { timeout: 60000 });
    await photo('13-noter-depuis-le-planning');
    await fermerFiche();
  }
  // 5. Vendre › Concurrence
  await ouvrir('concurrence', '&bmf=produit&bmp=501');
  await p.waitForSelector('#bm-rel', { timeout: 90000 });
  await photo('14-concurrence');
  await p.click('[data-bmform]'); await p.waitForSelector('[data-bmc="ctype"]');
  await p.evaluate(() => document.querySelector('[data-bmc="ctype"]').scrollIntoView({ block: 'center' }));
  await photo('15-releve-terrain-type');
  await p.click('[data-bmferme]');
  if (QUAND === 'apres') {
    await p.click('[data-bmgerer]'); await p.waitForSelector('.cnq-tab', { timeout: 30000 });
    await photo('16-gerer-les-concurrents');
    await p.click('[data-cnq-modifier="73"]'); await p.waitForSelector('.cnq-form');
    await photo('17-modifier-un-concurrent');
    await p.click('[data-cnq="annuler"]'); await p.click('[data-cnq-ouvrir="71"]'); await p.waitForSelector('[data-cnq-releve]');
    await photo('18-releves-d-un-concurrent');
    await p.click('[data-cnq="fermer"].cnq-x');
    await p.click('[data-bmcorr="801:9001"]'); await p.waitForSelector('.cnq-form-el', { timeout: 30000 });
    // le pain gris relevé à 32 € au lieu de 3,20 € : la faute de frappe à corriger
    await p.click('[data-cnq="annuler-el"]'); await p.click('[data-cnq-el="9002"]'); await p.waitForSelector('.cnq-form-el');
    await p.fill('[data-cnq-e="prix"]', '3,20');
    await photo('19-corriger-un-prix');
    await p.click('[data-cnq="enr-element"]'); await p.waitForFunction(() => !document.querySelector('.cnq-form-el'), null, { timeout: 30000 }); await p.waitForTimeout(600);
    await photo('20-prix-corrige');
  }
  await b.close();
  if (err.length) { console.log('ERREURS :\n' + err.join('\n')); process.exitCode = 1; }
})().catch(e => { console.error(e); process.exit(1); });
