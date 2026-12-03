/* « Une seule voie vers le bureau » (03/12/2026, audit des doublons, doublon 1) : avant / après, le vrai dashboard.
 * AVANT : le site assemblé depuis le commit précédent (127.0.0.1:8097) ; APRÈS : le site d'aujourd'hui (127.0.0.1:8098).
 * Les routes de l'Assistance, du helpdesk et du compte TF Buddy du magasin sur le banc (assistance_sim.php, banc.php :
 * personnes FICTIVES) ; le reste lu en production, en lecture seule. Aucun leurre (LEURRE) ne doit paraître.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/assistance-une-voie/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  await fetch('http://127.0.0.1:8099/banc/assistance-raz');
  const err = [];
  const contexte = async (connecte, tel) => {
    const ctx = await b.newContext(tel ? Object.assign({}, pw.devices['iPhone 13'], { locale: 'fr-BE' }) : { viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) { await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]); }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/(dashboard\/(assistance|tfb)|helpdesk\/magasin)/.test(pa);
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      try {
        const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    return p;
  };
  const photo = async (p, nom, plein) => { await p.waitForTimeout(500); const t = await p.evaluate(() => document.body.innerText); if (/LEURRE/.test(t)) { err.push('leurre visible dans ' + nom); } await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const ouvrir = async (p, base, vue, sel) => {
    await p.goto(base + '/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector(sel, { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };

  // AVANT : deux formulaires vers le bureau — la fenêtre de l'assistant et l'Assistance.
  let p = await contexte(true);
  await ouvrir(p, 'http://127.0.0.1:8097', 'ops', '[data-iaouvrir="d"]');
  await p.click('[data-iaouvrir="d"]'); await p.waitForSelector('.hd-form');
  await photo(p, 'avant-1-demande-au-bureau');
  await ouvrir(p, 'http://127.0.0.1:8097', 'assistance', '.ast');
  await p.click('[data-act="nouvelle"]'); await p.waitForSelector('.ast-form .ast-grille');
  await photo(p, 'avant-2-assistance-nouvelle');
  await p.context().close();

  // APRÈS : « ✉ Demande au bureau » mène à l'Assistance ; sans compte du magasin, le compte du cockpit.
  p = await contexte(false);
  await ouvrir(p, 'http://127.0.0.1:8098', 'ops', '[data-iaouvrir="d"]');
  await p.waitForFunction(() => /\d/.test((document.querySelector('[data-iaouvrir="d"]') || {}).textContent || ''), null, { timeout: 30000 }).catch(() => {});
  await p.click('[data-iaouvrir="d"]'); await p.waitForSelector('.ast table');
  await photo(p, 'apres-1-mes-demandes-cockpit');
  await p.click('[data-act="nouvelle"]'); await p.waitForSelector('.ast-form .ast-choix');
  await p.selectOption('[data-f="F.domaine"]', 'operational_activities');
  await p.fill('[data-f="F.titre"]', 'Vitrine réfrigérée en panne');
  await p.fill('[data-f="F.description"]', 'La vitrine ne descend plus sous 8 °C depuis ce matin ; les entremets sont rentrés en chambre froide.');
  await p.check('[data-f="F.passage"]'); await p.check('[data-f="F.urgent"]');
  await photo(p, 'apres-2-nouvelle-demande');
  await p.click('[data-act="envoyer"]'); await p.waitForSelector('.ast .cai-msg'); await p.waitForSelector('.ast-urg');
  await photo(p, 'apres-3-envoyee-urgente');
  await p.context().close();

  // APRÈS, avec le compte du magasin : la fiche dit le suivi (la visite qui reprend la demande).
  p = await contexte(true);
  await ouvrir(p, 'http://127.0.0.1:8098', 'assistance', '.ast table');
  await p.click('text=Organisation de la cuisson du dimanche'); await p.waitForSelector('.ast-fiche');
  await photo(p, 'apres-4-fiche-suivi');
  await p.context().close();

  // APRÈS, au téléphone : le bouton du Contrôle mène à la même Assistance.
  p = await contexte(false, true);
  await ouvrir(p, 'http://127.0.0.1:8098', 'jour&mo=ctrl', '[data-iaouvrir="d"]');
  await p.click('[data-iaouvrir="d"]'); await p.waitForSelector('.ast');
  await p.waitForTimeout(800);
  await photo(p, 'apres-5-telephone');
  await p.context().close();

  await b.close();
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
})();
