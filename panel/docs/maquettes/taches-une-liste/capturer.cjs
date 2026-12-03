/* « Tâches : une seule liste » (03/12/2026, audit des doublons, point 7) : avant / après, le vrai dashboard.
 * Le site assemblé (127.0.0.1:8120 : AVANT pris sur le code du commit 2b14d10, avant tout changement ; APRÈS sur le code
 * d'aujourd'hui), magasin 3, le compte TF Buddy du magasin connecté. Le rappel des tâches en retard vient du banc
 * (personnel_sim.php : trois tâches FICTIVES, n° 901 à 903) ; les checklists du jour sont FICTIVES aussi, servies par ce
 * script : deux des trois tâches en retard y sont (mêmes numéros), la troisième non. Le reste est lu en production, en
 * lecture seule.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8121 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/taches-une-liste/capturer.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUOI = process.argv[2] === 'avant' ? 'avant' : 'apres', BASE = 'http://127.0.0.1:8120';
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8121/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const AUJ = new Date().toISOString().slice(0, 10);
/** Les tâches du jour, FICTIVES : trois checklists, des personnes inventées ; 901 et 902 sont aussi au rappel du banc. */
function tachesFictives(date) {
  const cl = [['1.1.01 · Ouverture du magasin', '06:30'], ['1.2.04 · Contrôle des frigos', '11:00'], ['1.3.02 · Fermeture', '19:00']];
  const t = (id, nom, c, statut, h, qui) => ({ id, taskId: id, tache: nom, checklist: cl[c][0], heure: cl[c][1], statut, obligatoire: true, photoRequise: true,
    faitLe: h ? date + ' ' + h + ':00' : null, faitePar: qui || null });
  return { shops: [{ shopId: 3, checklists: cl.map(([nom, heure]) => ({ nom, heure })), taches: date !== AUJ ? [] : [
    t(7001, 'Photo du comptoir - ouverture', 0, 'notee', '06:41', 'Emma L.'), t(7002, 'Allumage des fours', 0, 'notee', '06:35', 'Lucas L.'), t(7003, 'Mise en place des pains', 0, 'aControler', '06:58', 'Lucas L.'),
    t(901, 'Relevé des températures des frigos', 1, 'nonRendue'), t(7005, 'Contrôle du joint de la chambre froide', 1, 'nonRendue'),
    t(902, 'Nettoyage de la trancheuse', 2, 'nonRendue'), t(7007, 'Photo du comptoir - fermeture', 2, 'nonRendue')] }] };
}
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  await fetch('http://127.0.0.1:8121/banc/personnel-raz');
  const err = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); localStorage.setItem('db.tjGuide', '0'); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/pwa\/tasks\?/.test(pa)) { return r.fulfill({ json: tachesFictives(u.searchParams.get('date')) }); }
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
    const banc = /^\/dashboard\/(personnel|taches\/retard|tfb)/.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  const photo = async (nom, sel) => {
    await p.waitForTimeout(500);
    if (sel) { await p.evaluate(s => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -90); } }, sel); await p.waitForTimeout(300); }
    await p.screenshot({ path: path.join(OUT, QUOI + '-' + nom + '.png') }); console.log('✓', QUOI + '-' + nom);
  };
  await p.goto(BASE + '/dashboard/?shop=3&vue=taches', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  await p.waitForSelector('.tj-cl', { timeout: 60000 });
  await p.waitForFunction(() => /Tâches[\s\S]*\d/.test((document.querySelector('#db-rail [data-vue="taches"]') || {}).innerText || ''), null, { timeout: 60000 });
  // 1. Le haut de la page : le bloc du rappel de TF Buddy, « À corriger », le nombre au rail.
  await photo('1-page');
  // 2. Les checklists ouvertes : les tâches « pas encore faite » (et, après, celles en retard sur leur ligne).
  for (const c of ['1.2.04 · Contrôle des frigos', '1.3.02 · Fermeture']) { await p.click(`.tj-h[data-tjcl="${c}"]`); await p.waitForTimeout(300); }
  await photo('2-checklists', '.tj-cl.open');
  const t = await p.$eval('#db-rail [data-vue="taches"] .sidebar__count', e => (e.title || '(sans infobulle)') + ' → ' + e.textContent).catch(() => 'pas de nombre');
  console.log('rail :', t);
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
