/* Maquette « L'analyse par jour et tous les produits » (04/12/2026) : captures avant / après de Vendre › Analyse, et l'export PDF.
 * Le vrai dashboard (site assemblé, servi en local) avec la fausse API des vidéos (panel/tools/videos/mock.js : données
 * FICTIVES du « Magasin démo », horloge figée au jeudi 19/11/2026 15 h 40). Rien n'est lu ni écrit au-dehors.
 * Avant : l'écran tel qu'il est. Après : maquette.js posé par-dessus le même écran.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   node panel/docs/maquettes/analyse-par-jour/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), { execFileSync } = require('child_process');
const { nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, PORT = process.env.FILM_PORT || 8099, BASE = `http://127.0.0.1:${PORT}/dashboard/?shop=4&vue=analyse`;
const JS = fs.readFileSync(path.join(OUT, 'maquette.js'), 'utf8');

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
    await p.waitForTimeout(600);
    return p;
  };
  const photo = async (p, nom) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await p.context().close(); };
  const poser = async (p, f) => { await p.addScriptTag({ content: JS }); await p.evaluate(f); await p.waitForTimeout(500); };

  // Avant.
  await photo(await ouvrir(''), 'avant-1-13-semaines');
  await photo(await ouvrir('&per=semaine&a=2026-11-10'), 'avant-2-semaine');
  await photo(await ouvrir('&per=plage&du=2026-11-17&au=2026-11-17'), 'avant-3-un-jour-par-du-au');
  await photo(await ouvrir('&per=plage&du=2026-09-07&au=2026-11-19'), 'avant-4-du-7-sept');
  // Après.
  let p = await ouvrir('&per=plage&du=2026-11-17&au=2026-11-17'); await poser(p, () => window.Maquette.A('2026-11-17')); await photo(p, 'apres-A-jour');
  p = await ouvrir('&per=plage&du=2026-09-07&au=2026-11-19'); await poser(p, () => window.Maquette.C('2026-09-07', '2026-11-19')); await photo(p, 'apres-C-tous-les-produits');
  p = await ouvrir('&per=semaine&a=2026-11-10'); await poser(p, () => window.Maquette.B('2026-11-09', '2026-11-15')); await photo(p, 'apres-B-semaine-jour-par-jour');

  // L'export PDF : la réponse de la période (fausse API), composée par pdf.php (les fonctions réelles des documents),
  // imprimée par Chromium (A4 paysage, pied « Page n / N » des marges de @page), puis chaque page en PNG.
  p = await ouvrir('&per=plage&du=2026-09-07&au=2026-11-19');
  const per = await p.evaluate(() => fetch('../api/cockpit/dashboard/analyse/periode?shop=4&du=2026-09-07&au=2026-11-19&_cache=900').then(r => r.json()));
  await p.context().close();
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'mq-analyse-')), fj = path.join(tmp, 'periode.json');
  fs.writeFileSync(fj, JSON.stringify(per));
  const html = execFileSync('php', [path.join(OUT, 'pdf.php'), fj, 'Magasin démo']).toString();
  const cpdf = await b.newContext(); const pp = await cpdf.newPage();
  await pp.setContent(html, { waitUntil: 'load' }); await pp.evaluate(() => document.fonts.ready);
  const fpdf = path.join(OUT, 'apres-D-export.pdf');
  fs.writeFileSync(fpdf, await pp.pdf({ preferCSSPageSize: true, printBackground: true })); await cpdf.close();
  execFileSync('pdftoppm', ['-r', '110', '-png', fpdf, path.join(OUT, 'apres-D-export-page')]);
  console.log('✓ apres-D-export.pdf (' + fs.readdirSync(OUT).filter(f => f.startsWith('apres-D-export-page')).length + ' pages en PNG)');

  // Les planches côte à côte : avant | après.
  const planche = async (nom, gauche, droite, tg, td) => {
    const ctx = await b.newContext({ viewport: { width: 2000, height: 1000 }, deviceScaleFactor: 1 });
    const pg = await ctx.newPage();
    const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f + '.png')).toString('base64');
    await pg.setContent(`<html><body style="margin:0;background:#EDE7E0;font:15px system-ui;color:#3B2A2A"><div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;padding:20px">
      <div><div style="margin:0 0 8px;letter-spacing:.12em;text-transform:uppercase;font-size:12px">Avant · ${tg}</div><img src="${img(gauche)}" style="width:100%;border:1px solid #d8cfc6"></div>
      <div><div style="margin:0 0 8px;letter-spacing:.12em;text-transform:uppercase;font-size:12px;color:#8D1D2C">Après · ${td}</div><img src="${img(droite)}" style="width:100%;border:1px solid #d8cfc6"></div></div></body></html>`);
    await pg.waitForTimeout(300);
    await pg.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
  };
  await planche('0-planche-A', 'avant-3-un-jour-par-du-au', 'apres-A-jour', 'un jour, par « Du … au »', 'A · « Jour »');
  await planche('0-planche-C', 'avant-4-du-7-sept', 'apres-C-tous-les-produits', 'du 7 sept. au 19 nov.', 'C · « Tous les produits »');
  await planche('0-planche-B', 'avant-2-semaine', 'apres-B-semaine-jour-par-jour', 'Semaine', 'B (option) · « Jour par jour » dans la semaine');
  if (err.length) { console.log('ERREURS\n  ' + err.join('\n  ')); }
  await b.close();
})();
