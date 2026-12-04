/* Lot 4 de la reprise de l'audit E (04/12/2026, confort 8 à 17) : Mon équipe (postes, niveaux, compétences, exigences),
 * Vendre › Concurrence (« À mettre à jour », nouveau relevé recopié, qualité et note, prix comparés), Les chiffres › Rapports
 * (Efficacité, Réseau, les liens vers Caisse › Corrections). Captures AVANT (le code de 0195dc5f) et APRÈS, au banc :
 * TF Buddy simulé (personnel_sim.php, concurrents_sim.php, rapports_sim.php, caisse_sim.php : PERSONNES, COMMERCES ET
 * MONTANTS FICTIFS), le compte du magasin connecté. Le reste du dashboard est lu en production, en GET seulement.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8552 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8551 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   QUAND=apres SITE=8552 BANC=8551 node panel/docs/maquettes/reprise-equipe/lot4.cjs
 *   (AVANT : une copie de 0195dc5f avec les trois *_sim.php de cette branche, QUAND=avant SITE=8554 BANC=8553) */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUAND = process.env.QUAND === 'avant' ? 'avant' : 'apres', SITE = 'http://127.0.0.1:' + (process.env.SITE || '8552'), BANC0 = 'http://127.0.0.1:' + (process.env.BANC || '8551');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = BANC0 + '/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_shop: 3, sub: 57, id_owner: 57 }) + '.banc-magasin';
const J = n => new Date(Date.now() - n * 864e5).toISOString().slice(0, 10);
const APRES = QUAND === 'apres';
/** La page Concurrence : les relevés FICTIFS du banc (concurrents_sim.php), à la forme de /benchmarks/magasin. */
const bm = () => {
  const c = { 71: ['Boulangerie du Centre (fictive)', 'bakery', 'Gosselies', 0.4, '6041'], 72: ['Supermarché Exemple', 'market', 'Gosselies', 1.2, null], 73: ['Pâtisserie Imaginaire', 'bakery', 'Jumet', 2.5, null] };
  const r = (id, obs, cid, produit, prix, promo, vu) => ({ id, observation: obs, concurrentId: cid, concurrent: c[cid][0], type: c[cid][1], cp: c[cid][4], distance: c[cid][3], produit, monProduit: 501, monProduitNom: 'Croissant au beurre',
    prix, promo, unite: 'piece', taille: null, vuLe: vu, notes: '', source: 'api' });
  return { shop: 3, lu: J(0) + ' 08:00', releves: [r(9001, 801, 71, 'Croissant au beurre', 1.25, null, J(3)), r(9004, 802, 71, 'Croissant au beurre', 1.2, null, J(40)), r(9008, 805, 72, 'Croissant au beurre x6', 4.2, null, J(8)), r(9009, 806, 73, 'Croissant pur beurre', 1.6, null, J(120))],
    referentiel: [], concurrents: Object.entries(c).map(([id, x]) => ({ id: +id, nom: x[0], type: x[1], ville: x[2], cp: x[4] })), parCp: null, familles: {}, kpi: null, produits: [], erreur: null };
};
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  for (const raz of ['personnel-raz', 'concurrents-raz', 'caisse-raz']) { await fetch(BANC0 + '/banc/' + raz).catch(() => {}); }
  const err = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/benchmarks\/magasin\?/.test(pa)) { return r.fulfill({ json: bm() }); }
    if (/^\/exploitation\/promos-magasin\/produits\?/.test(pa)) { return r.fulfill({ json: { produits: [{ id: 501, nom: 'Croissant au beurre', cat: 'Viennoiserie', prixTtc: 1.3 }] } }); }
    if (/^\/analyse\/produits\?/.test(pa)) { return r.fulfill({ json: { produits: [] } }); }
    if (/^\/dashboard\/barre\/notifications/.test(pa)) { return r.fulfill({ json: { ok: true, notifications: [], n: 0, page: 0, suite: false } }); }
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [], shops: [] } }); }
    const banc = /^\/dashboard\/(equipe|personnel|taches\/retard|tfb|concurrents|rapports|caisse)/.test(pa);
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
  const photo = async nom => { await p.waitForTimeout(600); await p.screenshot({ path: path.join(OUT, 'lot4-' + QUAND + '-' + nom + '.png') }); console.log('✓', 'lot4-' + QUAND + '-' + nom); };
  const ouvrir = async (vue, plus) => {
    await p.goto(SITE + '/dashboard/?shop=3&vue=' + vue + (plus || ''), { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };

  // 1. La fiche : Compétences et postes (confort 8 et 9)
  await ouvrir('equipe');
  await p.waitForSelector('.eqp .eqp-table tbody tr', { timeout: 60000 });
  await p.click('[data-eqp-rv="carte"]').catch(() => {});
  await p.click('.eqp-ligne:has-text("Emma Lefèvre")'); await p.click('.eqp-fiche [data-eqp-fiche]');
  await p.waitForSelector('[data-eqp-fp-onglet]', { timeout: 60000 });
  await p.click('[data-eqp-fp-onglet="competences"]');
  if (APRES) { await p.waitForSelector('[data-eqp-fp-nv-modif]', { timeout: 60000 }); } else { await p.waitForTimeout(2500); }
  await photo('1-fiche-competences');
  if (APRES) {
    await p.click('[data-eqp-fp-nv-modif]'); await p.waitForSelector('[data-eqp-fp-nv]');
    await p.selectOption('[data-eqp-fp-nv="3"]', '303');
    await photo('2-modifier-poste-niveau');
    await p.click('[data-eqp-fp-nv-enr]'); await p.waitForFunction(() => !document.querySelector('[data-eqp-fp-nv]'), null, { timeout: 30000 }); await p.waitForTimeout(800);
    await photo('3-niveau-enregistre');
  }

  // 2. Vendre › Concurrence : le relevé terrain (qualité, note), les concurrents à mettre à jour, un nouveau relevé
  await ouvrir('concurrence', '&bmf=produit&bmp=501');
  await p.waitForSelector('#bm-rel', { timeout: 90000 });
  await p.click('[data-bmform]'); await p.waitForSelector('[data-bmc="ctype"]');
  await p.evaluate(() => document.querySelector('[data-bmc="unite"]').scrollIntoView({ block: 'center' }));
  await photo('4-releve-terrain');
  await p.click('[data-bmferme]');
  await p.click('[data-bmgerer]'); await p.waitForSelector('.cnq-tab', { timeout: 30000 });
  if (APRES) { await p.click('[data-cnq-filtre="maj"]'); await p.waitForTimeout(300); }
  await photo('5-concurrents');
  if (APRES) {
    await p.click('[data-cnq-filtre="actifs"]'); await p.click('[data-cnq-ouvrir="71"]'); await p.waitForSelector('[data-cnq-nouveau="71"]');
    await p.click('[data-cnq-nouveau="71"]'); await p.waitForSelector('[data-cnq="creer-releve"]');
    await p.fill('[data-cnq-n="notes"]', 'Passage du matin').catch(() => {});
    await photo('6-nouveau-releve');
    await p.click('[data-cnq="creer-releve"]'); await p.waitForSelector('text=créé dans TF Buddy', { timeout: 60000 }); await p.waitForTimeout(800);
    await photo('7-releve-cree');
    await p.click('[data-cnq="fermer"].cnq-x').catch(() => p.keyboard.press('Escape'));
    await p.waitForTimeout(300);
  } else { await p.click('[data-cnq="fermer"].cnq-x').catch(() => p.keyboard.press('Escape')); }
  // Corriger un prix : la qualité et la note (confort 11)
  await p.click('[data-bmcorr="801:9001"]'); await p.waitForSelector('.cnq-form-el', { timeout: 30000 });
  if (APRES) { await p.fill('[data-cnq-e="qualite"]', '8'); await p.fill('[data-cnq-e="notes"]', 'Bien doré, un peu petit').catch(() => {}); }
  await photo('8-corriger-un-prix');
  await p.click('[data-cnq="fermer"].cnq-x').catch(() => p.keyboard.press('Escape'));
  await p.waitForTimeout(300);
  if (APRES) {
    // Les prix comparés par TF Buddy (confort 12)
    await p.click('[data-bmprix]'); await p.waitForSelector('[data-cnq-pouvrir]', { timeout: 60000 });
    await photo('9-prix-compares');
    await p.click('[data-cnq-pouvrir="501"]'); await p.waitForTimeout(400);
    await photo('10-prix-compares-detail');
  }

  // 3. Rapports : le jour d'avant, le lien vers ses corrections (confort 15)
  await ouvrir('rapports', '&rp=jour');
  await p.waitForSelector('.rpt .cai-res', { timeout: 60000 });
  await p.click('[data-act="pas"][data-v="-1"]'); await p.waitForTimeout(400); await p.waitForSelector('.rpt .cai-res', { timeout: 60000 });
  await photo('11-rapports-jour');
  if (APRES) {
    await p.click('[data-act="corr-jour"]'); await p.waitForSelector('[data-act="c-tout"]', { timeout: 60000 });
    await photo('12-caisse-corrections-du-jour');
  }
  await ouvrir('rapports', '&rp=mois');
  await p.waitForSelector('.rpt-sens', { timeout: 60000 });
  await p.evaluate(() => { const x = [...document.querySelectorAll('.rpt h3')].find(h => /plus tard/.test(h.textContent)); if (x) { x.scrollIntoView({ block: 'start' }); } });
  await photo('13-rapports-mois');
  if (APRES) {
    await p.click('[data-act="corr"]'); await p.waitForSelector('.cai-det', { timeout: 60000 }); await p.waitForTimeout(800);
    await photo('14-caisse-correction-ouverte');
    // Efficacité (confort 14), Réseau (confort 13)
    await ouvrir('rapports', '&rp=efficacite');
    await p.waitForSelector('table.rpt-eff', { timeout: 60000 });
    await photo('15-rapports-efficacite');
    await p.click('[data-act="eper"]:has-text("Ce trimestre")'); await p.waitForSelector('table.rpt-eff', { timeout: 60000 }); await p.waitForTimeout(500);
    await photo('16-rapports-efficacite-trimestre');
    await ouvrir('rapports', '&rp=reseau');
    await p.waitForSelector('.rpt .cai-res', { timeout: 60000 }); await p.click('[data-act="mpas"][data-v="-1"]'); await p.waitForTimeout(800);
    await photo('17-rapports-reseau');
  }
  await b.close();
  if (err.length) { console.log('ERREURS :\n' + err.join('\n')); process.exitCode = 1; }
})().catch(e => { console.error(e); process.exit(1); });
