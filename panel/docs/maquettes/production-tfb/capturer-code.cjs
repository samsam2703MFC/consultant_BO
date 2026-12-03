/* « Production › Modèle de la semaine et Retours », le code (03/12/2026, module 5 du transfert de TF Buddy) : le vrai
 * dashboard (site assemblé servi en local), magasin 3, les deux onglets branchés sur le banc (TF Buddy simulé :
 * production_sim.php, noms des produits du réseau, quantités FICTIVES) avec le compte du magasin connecté ; le reste lu en
 * production, en lecture seule. Le modèle (un produit modifié avec ses six semaines, la proposition, l'enregistrement),
 * le rapprochement du jour (la saisie, la revue, la validation), un retour physique.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/production-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch('http://127.0.0.1:8099/banc/production-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [], ecrit = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    const banc = /^\/dashboard\/(production|tfb)/.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (m !== 'GET') { ecrit.push(pa.split('?')[0]); }
    try {
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
  const photo = async (nom, plein) => { await p.waitForTimeout(350); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const lu = async () => { await p.waitForSelector('.ptf-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.ptf-module .cai-fil') && !/Lecture /.test((document.querySelector('.ptf-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const clic = async s => { await p.click('.ptf-module ' + s); await lu(); };

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=production&pf=modele', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await photo('code-1-modele');

  // À compléter : un produit modifié, ses six semaines, la proposition qui remplit les cases vides, l'enregistrement.
  await clic('[data-act="mfiltre"][data-v="aCompleter"]'); await photo('code-2-a-completer');
  await p.click('.ptf-module [data-act="m-edit"] >> nth=0'); await p.waitForSelector('.ptf-module .ptf-stats', { timeout: 30000 }); await lu();
  await photo('code-3-modifier');
  await p.click('.ptf-module [data-act="m-proposer"]'); await p.waitForTimeout(150);
  await photo('code-4-proposition');
  await clic('[data-act="m-ok"]'); await p.waitForSelector('.ptf-module .cai-msg', { timeout: 30000 }); await lu();
  await photo('code-5-enregistre');
  // Un obligatoire à 0 : refusé avant TF Buddy.
  await clic('[data-act="mfiltre"][data-v="obligatoires"]');
  await p.click('.ptf-module [data-act="m-edit"] >> nth=0'); await p.waitForSelector('.ptf-module .ptf-stats', { timeout: 30000 });
  await p.fill('.ptf-module #ptf-j6', '0'); await p.click('.ptf-module [data-act="m-ok"]'); await p.waitForSelector('.ptf-module .cai-msg.cai-ko', { timeout: 30000 });
  await photo('code-6-obligatoire');
  await p.click('.ptf-module [data-act="m-annuler"]');
  await clic('[data-act="mfiltre"][data-v="tous"]');

  // Retours : le rapprochement du jour, la saisie (un recomptage), la revue, la validation ; puis un retour physique.
  await p.click('[data-pfpage="retours"]'); await lu();
  await photo('code-7-rapprochement');
  await clic('[data-act="rfiltre"][data-v="ecart"]'); await photo('code-8-ecarts');
  await clic('[data-act="rfiltre"][data-v="tous"]');
  const rec = await p.$('.ptf-module [data-champ="recompte"]');
  if (rec) { const id = await rec.getAttribute('data-ligne'); await rec.click(); await p.waitForTimeout(150); await p.fill('.ptf-module #ptf-r-' + id, 'recompté au soir, une plaque oubliée en chambre froide'); }
  for (const x of await p.$$('.ptf-module input.ptf-q.ptf-vide')) { await x.fill('22'); }
  await clic('[data-act="r-revoir"]'); await p.waitForSelector('.ptf-module .ptf-revue', { timeout: 10000 });
  await p.evaluate(() => document.querySelector('.ptf-module .ptf-revue').scrollIntoView({ block: 'center' }));
  await photo('code-9-revue');
  await clic('[data-act="r-valider"]'); await p.waitForSelector('.ptf-module .cai-msg', { timeout: 30000 }); await lu();
  await p.evaluate(() => window.scrollTo(0, 0));
  await photo('code-10-valide');
  await p.click('.ptf-module [data-act="ret"] >> nth=2'); await p.waitForTimeout(150);
  await p.fill('.ptf-module #ptf-rq', '2'); await p.click('.ptf-module [data-act="ret-sort"][data-v="revendable"]');
  await p.fill('.ptf-module #ptf-rr', 'emballage intact, le client a changé d’avis');
  await p.evaluate(() => document.querySelector('.ptf-module .ptf-ret').scrollIntoView({ block: 'center' }));
  await photo('code-11-retour');
  await clic('[data-act="ret-ok"]'); await p.waitForSelector('.ptf-module .cai-msg', { timeout: 30000 }); await lu();
  await photo('code-12-retour-fait', true);

  console.log('écrit :', ecrit.join(', '));
  if (err.length) { console.log('ERREURS :\n' + err.join('\n')); }
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
