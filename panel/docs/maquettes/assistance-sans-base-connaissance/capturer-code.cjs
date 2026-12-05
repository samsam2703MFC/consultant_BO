/* Les gestes du CODE (05/12/2026) : l'onglet « Base de connaissance » d'Assistance est retiré. Rien n'est dessiné ni ôté
 * ici : la vraie page, le vrai script, l'Assistance servie par le banc (TF Buddy simulé, personnes FICTIVES).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8098 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/assistance-sans-base-connaissance/capturer-code.cjs
 */
const { chromium, devices } = require('playwright');
const path = require('path'), assert = require('assert');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099), BANC = 'http://127.0.0.1:8098/api/cockpit';
const CSS = '.tu-annonce, .db-maj { display: none !important; }';

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  await fetch('http://127.0.0.1:8098/banc/assistance-raz').catch(() => {});
  const erreurs = [], appels = [];
  async function ouvrir(opts) {
    const { ctx } = await nouveauContexte(b, opts);
    await ctx.route(/\/api\/cockpit\/(dashboard\/(assistance|tfb)|helpdesk\/magasin)/, async r => {
      const u = new URL(r.request().url()), m = r.request().method();
      appels.push(u.pathname.replace(/^.*\/api\/cockpit/, ''));
      const pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search.replace(/shop=\d+/, 'shop=3');
      const res = await fetch(BANC + pa, { method: m, headers: { 'Content-Type': 'application/json' }, body: m === 'GET' ? undefined : r.request().postData() });
      return r.fulfill({ status: res.status, contentType: 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    });
    const p = await ctx.newPage(); p.on('pageerror', e => erreurs.push(e.message));
    return p;
  }
  const pret = async p => { await p.addStyleTag({ content: CSS }); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400); };

  // 1. À l'ordinateur : quatre onglets, plus de Base de connaissance.
  let p = await ouvrir({ viewport: { width: 1440, height: 900 }, dsf: 2 });
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistance&as=demandes`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.ast-nom', { timeout: 30000 });
  const onglets = await p.evaluate(() => [...document.querySelectorAll('#dash nav[aria-label="Assistance"] button')].map(x => x.textContent.trim()).filter(Boolean));
  assert.deepStrictEqual([...new Set(onglets)], ['Mes demandes', 'Demandes au réseau', 'Consultants', 'Réunions'], 'les quatre onglets, dans l’ordre');
  assert.ok(!/Base de connaissance/.test(await p.locator('body').innerText()), 'plus aucune mention à l’écran');
  await pret(p); await p.mouse.move(5, 880);
  await p.screenshot({ path: path.join(OUT, 'code-1-quatre-onglets.png'), clip: { x: 0, y: 0, width: 1440, height: 620 } }); console.log('✓ code-1-quatre-onglets');

  // 2. Un lien gardé (?as=savoir) ouvre Mes demandes, et l'adresse se corrige.
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistance&as=savoir`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.ast-nom', { timeout: 30000 });
  assert.ok(!/as=savoir/.test(p.url()), 'l’adresse ne garde pas as=savoir : ' + p.url());
  assert.ok(!appels.some(a => /assistance\/savoir/.test(a)), 'la route de la base de connaissance n’est plus appelée');
  await pret(p); await p.mouse.move(5, 880);
  await p.screenshot({ path: path.join(OUT, 'code-2-ancien-lien.png'), clip: { x: 0, y: 0, width: 1440, height: 620 } }); console.log('✓ code-2-ancien-lien', p.url().replace(/^.*\?/, '?'));

  // 3. « Aller à une page… » ne la propose plus ; les autres onglets d'Assistance, si.
  const rq = p.locator('#db-rq'); await rq.fill('connaissance'); await p.waitForTimeout(300);
  assert.ok(!/Base de connaissance/.test(await p.locator('#rail, .db-rail, body').first().innerText()), 'la recherche des pages ne la trouve plus');
  await rq.fill('consultants'); await p.waitForTimeout(300);
  assert.match(await p.locator('body').innerText(), /Consultants/);
  await p.screenshot({ path: path.join(OUT, 'code-3-recherche.png'), clip: { x: 0, y: 0, width: 720, height: 620 } }); console.log('✓ code-3-recherche');
  await p.context().close();

  // 4. Au téléphone : le rond « Plus » garde « Demande au bureau », sans la Base de connaissance.
  p = await ouvrir({ ctx: { ...devices['iPhone 13'] } });
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-mbplus]', { timeout: 30000 }); await pret(p);
  await p.locator('[data-mbplus]').first().click(); await p.waitForSelector('#db-mbplus [data-mbpv]');
  const plus = await p.locator('#db-mbplus').innerText();
  assert.ok(!/Base de connaissance/.test(plus), 'le rond « Plus » ne la propose plus'); assert.match(plus, /Demande au bureau/);
  await p.screenshot({ path: path.join(OUT, 'code-4-telephone-plus.png') }); console.log('✓ code-4-telephone-plus');
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistance&as=savoir`, { waitUntil: 'domcontentloaded' });
  await p.waitForTimeout(2500);
  assert.ok(!/Base de connaissance/.test(await p.locator('body').innerText()), 'au téléphone, l’ancien lien ne montre plus la base');
  await p.context().close();

  // 5. Un onglet du navigateur pas rechargé appelle encore la route : elle répond vide, pas une erreur.
  const r = await fetch(BANC + '/dashboard/assistance/savoir?shop=3'), j = await r.json();
  assert.strictEqual(r.status, 200); assert.deepStrictEqual(j.ressources, []); assert.strictEqual(j.retire, true);
  console.log('✓ route de transition : 200,', JSON.stringify(j));

  console.log(erreurs.length ? 'ERREURS DE PAGE : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
  if (erreurs.length) { process.exit(1); }
})().catch(e => { console.error('ÉCHEC', e.message); process.exit(1); });
