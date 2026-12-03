/* « Mon équipe › Nouvelle personne, désactiver, réactiver » et « Tâches › en retard », le code (03/12/2026, module 8 du
 * transfert de TF Buddy) : le vrai dashboard (site assemblé servi en local), magasin 3, Mon équipe et les routes du module
 * branchés sur le banc (TF Buddy simulé : personnel_sim.php, PERSONNES FICTIVES), avec le compte du magasin connecté. Les
 * tâches du jour (checklists) sont FICTIVES aussi, servies par ce script ; le reste est lu en production, en lecture seule.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/personnel-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const AUJ = new Date().toISOString().slice(0, 10);
/** Les tâches du jour, FICTIVES : trois checklists, des personnes inventées. */
function tachesFictives(date) {
  const cl = [['1.1.01 · Ouverture du magasin', '06:30'], ['1.2.04 · Contrôle des frigos', '11:00'], ['1.3.02 · Fermeture', '19:00']];
  const t = (i, nom, c, statut, h, qui) => ({ id: 7000 + i, taskId: 7000 + i, tache: nom, checklist: cl[c][0], heure: cl[c][1], statut, obligatoire: true, photoRequise: true,
    faitLe: h ? date + ' ' + h + ':00' : null, faitePar: qui || null });
  return { shops: [{ shopId: 3, checklists: cl.map(([nom, heure]) => ({ nom, heure })), taches: date !== AUJ ? [] : [
    t(1, 'Photo du comptoir - ouverture', 0, 'notee', '06:41', 'Emma L.'), t(2, 'Allumage des fours', 0, 'notee', '06:35', 'Lucas L.'), t(3, 'Mise en place des pains', 0, 'aControler', '06:58', 'Lucas L.'),
    t(4, 'Relevé des températures', 1, 'nonRendue'), t(5, 'Contrôle des DLC du comptoir', 1, 'nonRendue'),
    t(6, 'Nettoyage de la trancheuse', 2, 'nonRendue'), t(7, 'Photo du comptoir - fermeture', 2, 'nonRendue')] }] };
}
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch('http://127.0.0.1:8099/banc/personnel-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\/tasks\?/.test(pa)) { return r.fulfill({ json: tachesFictives(u.searchParams.get('date')) }); }
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/dashboard\/(equipe|personnel|taches\/retard|tfb)/.test(pa);
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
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
  let p = await contexte(true);
  const photo = async (nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const ouvrir = async vue => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };
  const equipe = async () => { await ouvrir('equipe'); await p.waitForSelector('.eqp .eqp-table tbody tr', { timeout: 60000 }); await p.waitForSelector('[data-eqp-des-voir]', { timeout: 30000 }); };

  await equipe();
  await photo('code-1-equipe');
  await p.click('[data-eqp-des-voir]');
  await p.evaluate(() => document.querySelector('.pst-des').scrollIntoView({ block: 'center' })); await photo('code-2-desactives');
  await p.evaluate(() => window.scrollTo(0, 0));
  await p.click('[data-eqp-nouvelle]');
  await p.waitForSelector('.pst [data-pst-poste]', { timeout: 30000 });
  await p.fill('.pst [data-pst="prenom"]', 'Zoé'); await p.fill('.pst [data-pst="nom"]', 'Martin');
  await p.fill('.pst [data-pst="telephone"]', '0470 11 22 33'); await p.fill('.pst [data-pst-pin]', '0042');
  await p.selectOption('.pst [data-pst="contrat"]', 'temporary_work');
  await p.check('.pst [data-pst-poste="21"]'); await p.check('.pst [data-pst-poste="22"]');
  await photo('code-3-nouvelle-personne');
  await p.click('.pst [data-pst-creer]');
  await p.waitForSelector('.eqp-flash.ok', { timeout: 30000 }); await p.waitForFunction(() => /Zoé Martin/.test(document.querySelector('.eqp-table').innerText), null, { timeout: 30000 });
  await photo('code-4-creee');
  await p.click('.eqp-ligne:has-text("Emma Lefèvre")'); await p.click('.eqp-fiche [data-eqp-fiche]');
  await p.waitForSelector('[data-eqp-desactiver]', { timeout: 60000 });
  await photo('code-5-fiche-desactiver');
  await p.click('[data-eqp-desactiver]'); await p.waitForSelector('.pst [data-pst-activer]');
  await photo('code-6-question');
  await p.click('.pst [data-pst-activer]');
  await p.waitForSelector('.eqp-flash.ok', { timeout: 30000 }); await p.waitForFunction(() => !/Emma Lefèvre/.test(document.querySelector('.eqp-table').innerText), null, { timeout: 30000 });
  await photo('code-7-desactivee');
  await ouvrir('taches');
  await p.waitForSelector('.pst-retard', { timeout: 60000 });
  await photo('code-8-taches-en-retard');

  // Sans le compte du magasin : la fenêtre le demande, rien ne part.
  await p.context().close();
  p = await contexte(false);
  await equipe();
  await p.click('[data-eqp-nouvelle]'); await p.waitForSelector('.pst [data-pst-poste]', { timeout: 30000 });
  await photo('code-9-sans-compte');
  await p.context().close();
  await b.close();
  if (err.length) { console.log('ERREURS :\n' + err.join('\n')); process.exitCode = 1; }
})().catch(e => { console.error(e); process.exit(1); });
