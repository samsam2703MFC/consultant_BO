/* Les assistants en tiroir de Livraison, le code (03/12/2026) : le vrai dashboard (site assemblé servi en local), magasin
 * 3, Livraison et Clients branchés sur le banc (TF Buddy simulé, données fictives, livraison_sim.php), qui reçoit les
 * écritures ; le reste lu en production, en lecture seule. Parcourt « Nouveau site » (avec une tournée, puis avec une
 * tournée créée en chemin), « Nouvelle tournée » seule, et « Créer une tournée » depuis « Ajouter un bureau ».
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/livraison-assistants/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const verif = [];
const ok = (quoi, v, detail) => { verif.push((v ? 'ok  ' : 'KO  ') + quoi + (v || detail === undefined ? '' : ' · ' + JSON.stringify(detail))); };

(async () => {
  await fetch('http://127.0.0.1:8099/banc/livraison-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [], ecrit = [];
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    const banc = /^\/dashboard\/(livraison|clients|tfb)/.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (m !== 'GET') { ecrit.push([pa.split('?')[0], JSON.parse(r.request().postData() || '{}')]); }
    try {
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: { 'Content-Type': 'application/json' }, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const photo = async nom => { await p.waitForTimeout(500); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const lu = async () => { await p.waitForSelector('.lv-module .lv-page > .ml', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.lv-module .lv-fil')); };
  const ouvrir = async vue => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=tournees', { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await lu(); await p.evaluate(() => document.fonts.ready);
    if (vue !== 'tournees') { await p.click(`#db-rail [data-vue="${vue}"]`); await lu(); }
  };
  const A = '.lv-module .lv-tir-ass';
  const remplirSite = async (nom, adr) => {
    await p.click('.lv-module [data-act="s-nouveau"]'); await p.waitForSelector(A);
    await p.fill('#lv-c-nom', nom); await p.fill('#lv-c-acces', '5'); await p.fill('#lv-c-adresse', adr); await p.fill('#lv-c-cp', '6041'); await p.fill('#lv-c-ville', 'Gosselies');
    await p.waitForTimeout(900); await p.evaluate(() => { const g = document.getElementById('lv-geo'); if (g) { g.innerHTML = ''; } });
  };
  const rail = () => p.$eval('#db-rail [data-vue="sites"]', e => e.innerText.replace(/\s+/g, ' ').trim());

  /* 1. Nouveau site, dans la tournée du midi, livré au bureau Lambot. */
  await ouvrir('sites');
  const railAvant = await rail();
  await remplirSite('Lunchroom Biopark', 'Rue Adrienne Bolland 8');
  await photo('code-1-site-etape-1');
  await p.click(A + ' [data-act="sa-suivant"]'); await p.waitForSelector(A + ' .lv-choix');
  const proposees = await p.$$eval(A + ' .lv-choix tr .nom', L => L.map(x => x.innerText.trim()));
  ok('étape 2 : seulement les tournées actives', proposees.length === 2 && !proposees.some(x => /Vendredi/.test(x)), proposees);
  await p.click(A + ' .lv-choix tr:has-text("Midi") td:nth-child(2)');
  await p.selectOption('#lv-c-bureau', { label: 'Bureau Lambot' }).catch(async () => { const o = await p.$$eval('#lv-c-bureau option', L => L.map(x => x.textContent)); ok('bureau Lambot proposé', false, o); });
  await photo('code-2-site-etape-2');
  await p.click(A + ' [data-act="sa-suivant"]'); await p.waitForSelector(A + ' .lv-recap');
  await photo('code-3-site-recapitulatif');
  await p.click(A + ' [data-act="sa-creer"]');
  await p.waitForFunction(() => !document.querySelector('.lv-module .lv-tir-ass'), null, { timeout: 20000 }); await lu();
  const msg1 = await p.$eval('.lv-module .lv-msg', e => e.innerText).catch(() => '');
  ok('créé : le message dit la tournée', /Lunchroom Biopark.*dernier arrêt de la tournée « Midi/.test(msg1), msg1);
  const w1 = ecrit.filter(x => x[0] === '/dashboard/livraison/site').pop();
  ok('un seul envoi, avec la tournée et le bureau', w1 && w1[1].tournee === 1 && w1[1].bureau === 45 && !w1[1].id, w1);
  const ligne = await p.$eval('.lv-module tr:has-text("Lunchroom Biopark")', tr => [tr.cells[2].querySelector('select').selectedOptions[0].textContent, tr.cells[3].innerText]).catch(() => null);
  ok('la liste : le site dans la tournée du midi, avec son bureau', ligne && /^Midi/.test(ligne[0]) && /Lambot/.test(ligne[1]), ligne);
  ok('le rail ne compte pas le nouveau site', (await rail()) === railAvant, [railAvant, await rail()]);
  await photo('code-4-site-cree');

  /* 2. Nouveau site, avec une tournée créée en chemin (son assistant s'ouvre par-dessus). */
  await remplirSite('Accueil Aéropole', 'Avenue Georges Lemaître 54');
  await p.click(A + ' [data-act="sa-suivant"]'); await p.waitForSelector(A + ' .lv-choix');
  await p.click(A + ' [data-act="sa-tournee-nouvelle"]'); await p.waitForSelector('.pcl-tir-t', { timeout: 20000 });
  ok('la tournée s’ouvre par-dessus, plus étroite', await p.$eval('.pcl-tir-t', e => e.classList.contains('pcl-tir-dessus') && getComputedStyle(e).zIndex === '33'));
  await p.keyboard.press('Escape'); await p.waitForTimeout(300);
  ok('Échap à l’étape 1 de la tournée : elle se ferme, le site reste ouvert', !(await p.$('.pcl-tir-t')) && !!(await p.$(A)));
  await p.click(A + ' [data-act="sa-tournee-nouvelle"]'); await p.waitForSelector('.pcl-tir-t');
  await p.fill('#pcl-c-m-name', 'Aéropole · Gosselies'); await p.fill('#pcl-c-m-start_time', '10:45');
  await p.click('.pcl-tir-t .pcl-tir-nom'); await p.waitForTimeout(600);   // le champ de l'heure, quitté
  await photo('code-5-tournee-sur-le-site');
  await p.click('.pcl-tir-t [data-act="t-suivant"]'); await p.waitForTimeout(300);
  await p.keyboard.press('Escape'); await p.waitForTimeout(300);
  ok('Échap à l’étape 2 de la tournée : rien ne se ferme', !!(await p.$('.pcl-tir-t')) && !!(await p.$(A)));
  await p.click('.pcl-tir-t [data-act="t-suivant"]'); await p.waitForTimeout(300);
  await p.click('.pcl-tir-t [data-act="t-suivant"]'); await p.waitForTimeout(300);
  await p.click('.pcl-tir-t [data-act="t-creer"]');
  await p.waitForFunction(() => !document.querySelector('.pcl-tir-t'), null, { timeout: 20000 }); await lu();
  await p.waitForSelector(A + ' .lv-choix tr.is-on:has-text("Aéropole")', { timeout: 20000 }).catch(() => {});
  const choisie = await p.$eval(A + ' .lv-choix tr.is-on', tr => tr.innerText.replace(/\s+/g, ' ')).catch(() => '');
  ok('la tournée créée revient choisie', /Aéropole/.test(choisie), choisie);
  await photo('code-6-tournee-choisie');
  await p.click(A + ' [data-act="sa-suivant"]'); await p.click(A + ' [data-act="sa-creer"]');
  await p.waitForFunction(() => !document.querySelector('.lv-module .lv-tir-ass'), null, { timeout: 20000 }); await lu();
  const ligne2 = await p.$eval('.lv-module tr:has-text("Accueil Aéropole")', tr => tr.cells[2].querySelector('select').selectedOptions[0].textContent).catch(() => null);
  ok('le site est dans la tournée créée', /Aéropole/.test(ligne2 || ''), ligne2);

  /* 3. Sans tournée : delivery-sites/save, le site en rouge dans la liste. */
  await remplirSite('Salle du conseil', 'Rue de la Station 2');
  await p.click(A + ' [data-act="sa-suivant"]'); await p.click(A + ' [data-act="sa-suivant"]'); await p.click(A + ' [data-act="sa-creer"]');
  await p.waitForFunction(() => !document.querySelector('.lv-module .lv-tir-ass'), null, { timeout: 20000 }); await lu();
  const w3 = ecrit.filter(x => x[0] === '/dashboard/livraison/site').pop();
  ok('sans tournée : tournee 0', w3 && w3[1].tournee === 0, w3);
  ok('sans tournée : en rouge dans la liste', await p.$eval('.lv-module tr:has-text("Salle du conseil") select', s => s.classList.contains('ml-ko')).catch(() => false));
  // Échap à l'étape 2 de l'assistant du site : il ne se ferme pas.
  await remplirSite('Essai', 'Rue X 1'); await p.click(A + ' [data-act="sa-suivant"]'); await p.keyboard.press('Escape'); await p.waitForTimeout(200);
  ok('Échap à l’étape 2 du site : rien ne se ferme', !!(await p.$(A)));
  await p.click(A + ' [data-act="fermer"]');
  // Le nom manquant : l'étape 1 le dit.
  await p.click('.lv-module [data-act="s-nouveau"]'); await p.click(A + ' [data-act="sa-suivant"]');
  ok('étape 1 sans nom : refusée', /nom du site/.test(await p.$eval(A + ' .error', e => e.innerText).catch(() => '')));
  await p.click(A + ' [data-act="fermer"]');

  /* 4. Nouvelle tournée, seule : le tiroir. */
  await ouvrir('tournees');
  await p.click('.lv-module [data-act="t-nouvelle"]'); await p.waitForSelector('.pcl-tir-t', { timeout: 20000 }); await p.waitForTimeout(1200);
  ok('Nouvelle tournée seule : pleine largeur de tiroir', await p.$eval('.pcl-tir-t', e => !e.classList.contains('pcl-tir-dessus')));
  await photo('code-7-nouvelle-tournee');
  await p.keyboard.press('Escape');

  /* 5. Ajouter un bureau › Sites › « Créer une tournée » : un tiroir sur le tiroir. */
  await ouvrir('bureaux');
  await p.click('.lv-module [data-act="b-ajouter"]'); await p.waitForSelector('.pcl-tir-ass', { timeout: 20000 });
  await p.waitForFunction(() => { const s = document.getElementById('pcl-c-f-id_company_client'); return s && s.options.length > 1; }, null, { timeout: 20000 });
  await p.selectOption('#pcl-c-f-id_company_client', { index: 1 });
  await p.fill('#pcl-c-f-name', 'Biopark · accueil'); await p.fill('#pcl-c-f-tax_number', 'BE0456789123');
  await p.click('.pcl-tir-ass [data-act="w-suivant"]'); await p.waitForSelector('#pcl-c-f-contact_name');
  await p.fill('#pcl-c-f-contact_name', 'Julie Martin'); await p.fill('#pcl-c-f-contact_email', 'julie.martin@biopark.be');
  await p.click('.pcl-tir-ass [data-act="w-suivant"]'); await p.waitForSelector('#pcl-c-s0-address');
  await p.fill('#pcl-c-s0-address', 'Rue Adrienne Bolland 8'); await p.waitForTimeout(900);
  await p.click('.pcl-tir-ass [data-act="t-ouvrir"][data-i="0"]'); await p.waitForSelector('.pcl-tir-t', { timeout: 20000 }); await p.waitForTimeout(1500);
  await p.evaluate(() => document.querySelectorAll('.pcl-geo').forEach(x => { x.innerHTML = ''; }));
  ok('depuis le bureau : la tournée par-dessus', await p.$eval('.pcl-tir-t', e => e.classList.contains('pcl-tir-dessus')) && !!(await p.$('.pcl-tir-ass:not(.pcl-tir-t)')));
  await photo('code-8-bureau-creer-tournee');

  /* 6. Au téléphone : l'étape 2 du site. */
  const tel = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const q = await tel.newPage();
  q.on('pageerror', e => err.push('tel : ' + e.message));
  await q.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search;
    const banc = /^\/dashboard\/(livraison|clients|tfb)/.test(pa);
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try { const res = await fetch((banc ? BANC : PROD) + pa, { signal: AbortSignal.timeout(30000) }); return r.fulfill({ status: res.status, contentType: 'application/json', body: await res.text() }); }
    catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  await q.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=sites', { waitUntil: 'domcontentloaded' });
  await q.waitForSelector('.lv-module .lv-page > .ml', { timeout: 90000 }); await q.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await q.click('.lv-module [data-act="s-nouveau"]'); await q.waitForSelector(A);
  await q.fill('#lv-c-nom', 'Lunchroom Biopark'); await q.fill('#lv-c-adresse', 'Rue Adrienne Bolland 8'); await q.waitForTimeout(900);
  await q.evaluate(() => { const g = document.getElementById('lv-geo'); if (g) { g.innerHTML = ''; } });
  await q.click(A + ' [data-act="sa-suivant"]'); await q.waitForSelector(A + ' .lv-choix'); await q.waitForTimeout(500);
  await q.screenshot({ path: path.join(OUT, 'code-9-telephone.png') }); console.log('✓ code-9-telephone');

  console.log(verif.join('\n'));
  console.log('écritures', ecrit.map(x => x[0]));
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
