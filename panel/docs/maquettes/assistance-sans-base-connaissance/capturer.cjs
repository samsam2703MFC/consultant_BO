/* Demande de Sam du 05/12/2026, devant l'onglet « Base de connaissance » d'Assistance : « retirer cette page, n'a plus lieu
 * d'être ». L'avant et l'après, RIEN N'EST CODÉ : dans l'après, l'onglet est ôté de la vraie page (DOM), rien d'autre.
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'Assistance servie par le banc
 * (clients-panel/banc/banc.php : TF Buddy simulé, personnes et articles FICTIFS).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8098 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/assistance-sans-base-connaissance/capturer.cjs
 */
const { chromium } = require('playwright');
const path = require('path');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099), BANC = 'http://127.0.0.1:8098/api/cockpit';
const CSS = '.tu-annonce, .db-maj { display: none !important; }';

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  await fetch('http://127.0.0.1:8098/banc/assistance-raz').catch(() => {});
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route(/\/api\/cockpit\/(dashboard\/(assistance|tfb)|helpdesk\/magasin)/, async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    const pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search.replace(/shop=\d+/, 'shop=3');
    const res = await fetch(BANC + pa, { method: m, headers: { 'Content-Type': 'application/json' }, body: m === 'GET' ? undefined : r.request().postData() });
    return r.fulfill({ status: res.status, contentType: 'application/json', body: Buffer.from(await res.arrayBuffer()) });
  });
  const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
  const photo = async (nom, h) => { await p.addStyleTag({ content: CSS }); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: h || 620 } }); console.log('✓', nom, err.length ? err : ''); };
  const sansOnglet = () => p.evaluate(() => { [...document.querySelectorAll('#dash button, #dash a, #dash [role=tab]')].filter(x => x.textContent.trim() === 'Base de connaissance').forEach(x => x.remove()); });

  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistance&as=savoir`, { waitUntil: 'domcontentloaded' });
  await p.waitForFunction(() => /Base de connaissance/.test(document.body.innerText) && !/Lecture…|Chargement/.test(document.querySelector('#dash')?.innerText || ''), null, { timeout: 30000 });
  await p.waitForTimeout(800);
  await photo('avant');
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistance&as=demandes`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.ast-nom', { timeout: 30000 });
  await sansOnglet();
  await photo('apres');
  await b.close();
})();
