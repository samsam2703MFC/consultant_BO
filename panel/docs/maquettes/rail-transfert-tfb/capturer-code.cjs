/* Étape 1 codée (03/12/2026) : le rail repliable (B), Production dans La journée, Achats › Réclamations, « Se former et
 * aide ». Le vrai dashboard (site assemblé servi en local, lectures GET relayées vers la production, aucune écriture),
 * magasin 3.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/rail-transfert-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BASE = 'http://127.0.0.1:8098/dashboard/?shop=3';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  // Le dashboard et le cadre de la production : les mêmes lectures relayées (page.route couvre aussi les cadres).
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const res = await fetch(PROD + pa, { signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const css = '.tu-annonce { display: none !important; }';
  const ouvrir = async (vue, attente) => {
    await p.goto(BASE + '&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 }); await p.waitForTimeout(attente || 9000);
    await p.evaluate(() => document.fonts.ready); await p.addStyleTag({ content: css });
  };
  const shot = async (nom, plein) => { await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  // Le rail tel qu'un magasin le trouve la première fois : rien en mémoire sur l'appareil.
  await p.goto(BASE + '&vue=ops', { waitUntil: 'domcontentloaded' }); await p.evaluate(() => localStorage.removeItem('db.railOuv'));
  await ouvrir('ops');
  await shot('code-1-ops');
  await ouvrir('production', 14000);
  await shot('code-2-production');
  await ouvrir('reclamation', 10000);
  await shot('code-3-reclamations');
  // Un groupe ouvert à la main (Livraison) reste ouvert ; Achats se referme quand on quitte Réclamations.
  await p.click('#db-rail [data-vue="ops"]'); await p.waitForTimeout(2500);
  await p.evaluate(() => { const g = [...document.querySelectorAll('#db-rail [data-rg]')].find(x => /Livraison/.test(x.textContent)); if (g) { g.click(); } });
  await p.waitForTimeout(800);
  await shot('code-4-livraison-ouverte');
  await p.evaluate(() => localStorage.removeItem('db.railOuv'));
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
