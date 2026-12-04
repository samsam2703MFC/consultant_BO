/* La reprise de Ventes, Commandes, Livraison, Caisse, barre du haut et résumé du jour (04/12/2026, audit A) : avant (le code
 * du commit 8e1d31cc) et après, sur le vrai dashboard (site assemblé servi en local), magasin 3, le compte TF Buddy du
 * magasin connecté (jeton du banc). Les routes des modules repris vont au banc (TF Buddy simulé, données FICTIVES) ; le reste
 * est lu en production, en LECTURE SEULE (toute écriture hors banc est refusée ici, avant de partir).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8311 -t <site> <site>/router.php &
 *   TMPDIR=<tmp> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8312 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/reprise-ventes/capturer.cjs apres 8311 8312
 *   (avant : la même chose depuis un worktree du commit 8e1d31cc, sur 8313 et 8314 ; node … avant 8313 8314) */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUOI = process.argv[2] || 'apres', SITE = 'http://127.0.0.1:' + (process.argv[3] || '8311'), BANC = 'http://127.0.0.1:' + (process.argv[4] || '8312');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57, sub: 57 }) + '.banc-magasin';
const APRES = QUOI === 'apres';
(async () => {
  for (const r of ['livraison-raz', 'preparation-raz', 'caisse-raz', 'barre-raz', 'reglages-raz', 'redevances-raz']) { await fetch(BANC + '/banc/' + r); }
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
    // Tout ce qui lit avec le compte du magasin va au banc : un refus de la production (jeton du banc) le ferait oublier.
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
    if (sel) { await p.evaluate(s => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -90); } }, sel); await p.waitForTimeout(300); }
    await p.screenshot({ path: path.join(OUT, QUOI + '-' + nom + '.png') }); console.log('✓', QUOI + '-' + nom);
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

  // 1. La barre du haut : la licence et les redevances, en texte (gênant 11).
  await essai('barre', async () => { await ouvrir('tournees'); await lv(); await p.waitForTimeout(1500); await photo('1-barre-du-haut'); });

  // 2. Livraison › Tournées : le tiroir d'une tournée (ses arrêts, la fiche par bureau, ajouter un site, optimiser ; gênants 4 et 6).
  await essai('tiroir', async () => {
    await p.click('.lv-module [data-act="t-ouvrir"][data-id="1"]'); await p.waitForTimeout(1200);
    await photo('2-tournee-tiroir');
    if (APRES) {
      await p.click('.lv-module [data-act="a-optimiser"]'); await p.waitForSelector('.lv-module .lv-opt', { timeout: 30000 });
      await photo('3-tournee-optimiser');
      // Appliquer l'ordre : un seul `wizard` au banc, avec les arrêts lus juste avant ; le tiroir se relit.
      await p.click('.lv-module [data-act="a-appliquer"]'); await p.waitForFunction(() => !document.querySelector('.lv-module .lv-opt'), null, { timeout: 30000 }); await p.waitForTimeout(1500);
      await photo('3b-tournee-ordre-applique');
      await p.click('.lv-module [data-act="t-fermer"]').catch(() => {});
    }
  });

  // 4. Modifier la tournée : plusieurs créneaux par jour (bloquant 3).
  await essai('modifier', async () => {
    await ouvrir('tournees'); await lv();
    await p.click('.lv-module [data-act="t-ouvrir"][data-id="1"]'); await p.waitForTimeout(800);
    await p.click('.lv-module [data-act="t-modifier"]'); await p.waitForTimeout(1000);
    await p.evaluate(() => { const e = document.querySelector('.lv-module .lv-thor'); if (e) { e.scrollIntoView({ block: 'center' }); } });
    await photo('4-tournee-creneaux');
  });

  // 5. Livraison › Sites : un site, son client et son bureau (gênant 9).
  await essai('site', async () => {
    await ouvrir('sites'); await lv();
    await p.click('.lv-module tr[data-act="s-ouvrir"] >> nth=0 >> td >> nth=0'); await p.waitForTimeout(1000);
    await photo('5-site');
  });

  // 6. Commandes : une commande, sa tournée et le site où la livrer (gênant 5).
  await essai('commande', async () => {
    await ouvrir('commandes', '.pco-table tbody tr.pco-ligne');
    const ids = await p.$$eval('.pco-ligne[data-id]', L => L.map(x => x.dataset.id));
    for (const id of ids) {
      await p.click(`.pco-ligne[data-id="${id}"]`); await p.waitForSelector('.pco-fen', { timeout: 30000 });
      if (await p.$('#pco-aff')) { break; }
      await p.keyboard.press('Escape'); await p.waitForTimeout(300);
    }
    if (await p.$('#pco-aff')) {
      const opts = await p.$$eval('#pco-aff option', L => L.map(o => o.value));
      if (opts.includes('1')) { await p.selectOption('#pco-aff', '1'); await p.waitForTimeout(400); }
    }
    await photo('6-commande-tournee-site');
    await p.keyboard.press('Escape');
  });

  // 7. Commandes › Préparation : la fiche par bureau, « liste » et « commandes » (gênant 6).
  await essai('preparation', async () => {
    await p.click('.pco-bascule [data-v="preparation"]');
    await p.waitForSelector('.prp-t tbody tr', { timeout: 60000 });
    await photo('7-preparation-bureaux', '.prp-tour');
  });

  // 8. Opérationnel : le résumé du jour sous le P&L (gênants 13 et 14).
  await essai('operationnel', async () => {
    await ouvrir('ops'); await p.waitForTimeout(6000);
    const sel = APRES ? '.db-card:has(> .ct .db-lab:text("Le résumé du jour"))' : null;
    if (sel) { await p.waitForSelector(sel, { timeout: 30000 }); await p.evaluate(() => { const d = document.querySelector('#dash details'); if (d) { d.open = true; } }); }
    await p.evaluate(s => { const e = s ? document.querySelector('.db-lab') && [...document.querySelectorAll('.db-lab')].find(x => /résumé du jour/.test(x.textContent)) : null; const c = e ? e.closest('.db-card') : [...document.querySelectorAll('.db-lab')].find(x => /P&L/.test(x.textContent)); if (c) { c.scrollIntoView({ block: 'center' }); } }, sel);
    await photo('8-operationnel-resume');
  });

  // 9. Caisse › Corrections : un n° de ticket cherché dans TF Buddy, tous mois confondus (erreur 10).
  await essai('caisse', async () => {
    await ouvrir('caisse'); await p.waitForTimeout(2500);
    await p.click('.cai [data-act="onglet"][data-v="corrections"], .cai [data-v="corrections"]').catch(() => {});
    await p.waitForTimeout(2500);
    await photo('9-caisse-corrections');
  });

  console.log('écritures envoyées au banc :', ecrit.length ? JSON.stringify(ecrit) : 'aucune');
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
