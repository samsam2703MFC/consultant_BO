/* « Les rappels de paiement du Directeur financier », le CODE (09/12/2026) : le vrai dashboard (site assemblé servi en local,
 * 127.0.0.1:8110), magasin 3 ; Factures, le compte TF Buddy du magasin et la BOÎTE sur le banc (127.0.0.1:8099 : banc.php
 * avec la vraie boîte, boite_banc.php — base de TEST, IMAP et SMTP locaux ; TF Buddy simulé, factures_sim.php ; l'histoire
 * des rappels jouée par semer_rappels.php) ; le reste lu en production, en lecture seule. Données FICTIVES : aucun e-mail
 * ne sort de la machine (le SMTP local les garde), aucun SMS (journal du banc).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8110 -t <site> <site>/router.php &
 *   COCKPIT_DB_*=… BANC_IMAP=127.0.0.1:1143:aucune BANC_SMTP=127.0.0.1:2525:aucune BANC_USER=… BANC_PASS=… BANC_ACCES=panel \
 *     PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC_PASS=… node panel/docs/maquettes/rappels-paiement-financier/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BASE = 'http://127.0.0.1:8110', PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57, sub: 57 }) + '.banc-magasin';
const ok = [], ko = [];
const verifie = (nom, c, d) => { (c ? ok : ko).push(nom + (c ? '' : ' — ' + (d || ''))); console.log(c ? '  ok ' : '  KO ', nom, c ? '' : (d || '')); };

(async () => {
  const semis = await (await fetch(BANC + '/banc/rappels-semer')).json();
  if (!semis.ok) { console.log('le semis échoue :', JSON.stringify(semis)); process.exit(1); }
  // La boîte ouverte sur l'appareil : le cookie que la boîte pose, rendu au banc à chaque appel.
  const ouv = await fetch(BANC + '/dashboard/boite/ouvrir?shop=3', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ shop: '3', motDePasse: process.env.BANC_PASS || '' }) });
  const COOKIE = (ouv.headers.get('set-cookie') || '').split(';')[0];
  if (!COOKIE) { console.log('la boîte du banc ne s’ouvre pas'); process.exit(1); }
  let boiteOuverte = true;
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [], ecrit = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
    const banc = /^\/dashboard\/(clients|factures|tfb|boite)/.test(pa);
    if (!banc && (m !== 'GET' || /\/(ouvrir|lien)(\/|\?|$)/.test(pa))) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (banc && m !== 'GET') { ecrit.push(m + ' ' + pa.split('?')[0] + ' ' + (r.request().postData() || '')); }
    try {
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
      if (banc && boiteOuverte) { h.Cookie = COOKIE; }
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(60000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
  const photo = async (nom, plein) => { await p.waitForTimeout(500); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const texte = s => p.$eval(s, e => e.innerText).catch(() => '');
  const impayes = async () => {
    await p.goto(BASE + '/dashboard/?shop=3&vue=factures&fa=emises', { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('.fac-module', { timeout: 120000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
    await p.waitForSelector('.fac-module [data-act="impayes"]', { timeout: 60000 });
    await p.click('.fac-module [data-act="impayes"]');
    await p.waitForSelector('.fac-module .fac-rp, .fac-module .of-ag', { timeout: 60000 });
    await p.waitForFunction(() => !/Lecture/.test((document.querySelector('.fac-module .of-ag') || {}).innerText || ''), null, { timeout: 60000 });
  };

  /* 1. Impayés des entreprises : la bande du Directeur financier, la colonne Suivi. */
  await impayes();
  const bande = await texte('.fac-module .of-ag');
  verifie('la bande : le poste, le mode, les chiffres', /Directeur financier/i.test(bande) && /À valider/i.test(bande) && /À appeler/i.test(bande), bande.slice(0, 300));
  const suivi = await p.$$eval('.fac-module td.c-sv', L => L.map(e => e.innerText.replace(/\s+/g, ' ')));
  verifie('la colonne Suivi : à appeler, à valider, prévu', suivi.some(s => /appeler/.test(s)) && suivi.some(s => /à valider/.test(s)) && suivi.some(s => /le \d\d\/\d\d/.test(s)), JSON.stringify(suivi));
  await photo('code-1-impayes');

  /* 2. Une entreprise : le fil, ce qui attend (le rappel ferme, l'appel). */
  await p.click('.fac-module [data-act="ic-voir"][data-id="800"]');
  await p.waitForSelector('.fac-module .fac-rp', { timeout: 60000 });
  await p.waitForSelector('.fac-module .fac-rp [data-act="rp-envoyer"]', { timeout: 60000 });
  const fil = await texte('.fac-module .fac-rp');
  verifie('le fil de 800 : les rappels envoyés, l’appel, le rappel ferme à valider', /appeler/i.test(fil) && /envoy/i.test(fil), fil.slice(0, 400));
  await photo('code-2-entreprise', true);

  /* 3. « Modifier » le rappel ferme, puis « Envoyer » : il part du SMTP local. */
  const avant = (await (await fetch(BANC + '/banc/vente-etat')).text()).length; void avant;
  if (await p.$('.fac-module .fac-rp [data-act="rp-modifier"]')) {
    await p.click('.fac-module .fac-rp [data-act="rp-modifier"] >> nth=0');
    await p.waitForSelector('.fac-module .fac-rp textarea', { timeout: 10000 });
    const ta = await p.$('.fac-module .fac-rp textarea');
    await ta.fill((await ta.inputValue()) + '\nNous restons à votre disposition au 071 00 00 00.');
    await photo('code-3-modifier', true);
  } else { verifie('« Modifier » existe', false); }
  await p.click('.fac-module .fac-rp [data-act="rp-envoyer"] >> nth=0');
  await p.waitForFunction(() => /parti|envoy/i.test((document.querySelector('.fac-module .fac-rp-msg') || {}).innerText || ''), null, { timeout: 30000 }).catch(() => {});
  const msg = await texte('.fac-module .fac-rp-msg');
  verifie('« Envoyer » : le rappel ferme part', /parti|envoy/i.test(msg) && !/pas parti/i.test(msg), msg);
  await photo('code-4-envoye', true);

  /* 4. « Appelé » : l'appel est fait. */
  if (await p.$('.fac-module .fac-rp [data-act="rp-appele"]')) {
    await p.click('.fac-module .fac-rp [data-act="rp-appele"]');
    await p.waitForTimeout(1200);
    verifie('« Appelé » retire l’appel', !(await p.$('.fac-module .fac-rp [data-act="rp-appele"]')));
  } else { verifie('« Appelé » existe', false); }

  /* 5. « Suspendre… » : paiement annoncé ou litige. */
  await p.click('.fac-module .fac-rp [data-act="rp-suspendre"]');
  await p.waitForSelector('.of-ag-fen, .confirm', { timeout: 10000 });
  await photo('code-5-suspendre');
  await p.click('[data-act="rp-susp-ok"]');
  await p.waitForTimeout(1500);
  const susp = await texte('.fac-module .fac-rp');
  verifie('suspendu : la suspension est dite, avec « Lever »', /suspendu|paiement annoncé/i.test(susp) && !!(await p.$('.fac-module .fac-rp [data-act="rp-lever"]')), susp.slice(0, 300));
  await p.click('.fac-module .fac-rp [data-act="rp-lever"]');
  await p.waitForTimeout(1500);
  verifie('« Lever » : plus de suspension', !(await p.$('.fac-module .fac-rp [data-act="rp-lever"]')));

  /* 6. Une autre entreprise : le rappel doux de 805, « Écarter ». */
  await impayes();
  await p.click('.fac-module [data-act="ic-voir"][data-id="805"]');
  await p.waitForSelector('.fac-module .fac-rp [data-act="rp-ecarter"]', { timeout: 60000 });
  await photo('code-6-rappel-doux', true);
  await p.click('.fac-module .fac-rp [data-act="rp-ecarter"]');
  await p.waitForTimeout(1500);
  verifie('« Écarter » : le rappel doux ne part pas', !(await p.$('.fac-module .fac-rp [data-act="rp-ecarter"]')));

  /* 7. Réglages : les trois modes ; les moments, lus (réglés par le réseau). */
  await impayes();
  await p.click('.fac-module [data-act="rp-reg"]');
  await p.waitForSelector('[data-act="rp-reg-ok"]', { timeout: 10000 });
  const reg = await texte('.confirm, .of-ag-fen');
  verifie('Réglages : trois modes, 7 · 14 · 7 jours, réglés par le réseau', /Relance seul/.test(reg) && /7 jours après/.test(reg) && /14 jours après/.test(reg) && /réseau/.test(reg), reg.slice(0, 400));
  verifie('Réglages : aucun champ pour les délais', !(await p.$('.confirm input[type="number"], .of-ag-fen input[type="number"]')));
  await photo('code-7-reglages');

  /* 8. La boîte pas ouverte sur l'appareil : la bande le dit, sans colonne Suivi. */
  boiteOuverte = false;
  await impayes();
  const fermee = await texte('.fac-module .of-ag');
  verifie('boîte fermée : la bande le dit, pas de colonne Suivi', /boîte/i.test(fermee) && !(await p.$('.fac-module td.c-sv')), fermee.slice(0, 200));
  await photo('code-8-boite-fermee');

  console.log('écrit au banc :\n  ' + ecrit.join('\n  '));
  console.log(err.length ? 'ERREURS DE PAGE :\n' + err.join('\n') : 'aucune erreur de page');
  console.log(ok.length + ' ok, ' + ko.length + ' KO');
  await b.close();
  process.exit(ko.length || err.length ? 1 : 0);
})();
