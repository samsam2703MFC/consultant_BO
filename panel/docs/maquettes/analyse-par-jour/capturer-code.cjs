/* Vendre › Analyse codée (04/12/2026) : les captures du vrai écran, sans maquette posée dessus (code-*.png).
 * Même banc que capturer.cjs : le site assemblé, servi en local, avec la fausse API des vidéos (données FICTIVES du
 * « Magasin démo », horloge au jeudi 19/11/2026 15 h 40). Rien n'est lu ni écrit au-dehors.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   node panel/docs/maquettes/analyse-par-jour/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const { nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, PORT = process.env.FILM_PORT || 8099, BASE = `http://127.0.0.1:${PORT}/dashboard/?shop=4&vue=analyse`;

(async () => {
  const b = await pw.chromium.launch({ args: ['--no-proxy-server'] });
  const err = [];
  const ouvrir = async q => {
    const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    await p.goto(BASE + q);
    await p.waitForSelector('.an-racine .an-res', { timeout: 30000 });
    await p.addStyleTag({ content: '.tu-annonce{display:none!important}' });
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(1500);
    return p;
  };
  const photo = async (p, nom) => { await p.waitForTimeout(500); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); };

  // A : « Jour » choisi depuis l'entrée de l'Analyse (la veille, Tous les produits).
  let p = await ouvrir('');
  await p.click('[data-per="jour"]'); await p.waitForTimeout(2500);
  await photo(p, 'code-A-jour');
  await p.click('[data-mode="essentiel"]'); await p.waitForTimeout(1200);
  await photo(p, 'code-A-jour-essentiel');
  await p.context().close();
  // C : la période de la demande, Tous les produits ; puis repliée.
  p = await ouvrir('&per=plage&du=2026-09-07&au=2026-11-19&an=tous');
  await photo(p, 'code-C-tous-les-produits');
  await p.click('[data-replie]'); await p.waitForTimeout(500);
  await photo(p, 'code-C-replie');
  await p.context().close();
  if (err.length) console.log('ERREURS\n  ' + err.join('\n  '));
  await b.close();
})();
