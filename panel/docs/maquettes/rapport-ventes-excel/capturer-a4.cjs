/* L'A4 en grand (a4-*.html, écrits par generer-a4.php) : le PDF (Chromium) et une image des premières pages.
 *   node panel/docs/maquettes/rapport-ventes-excel/capturer-a4.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
(async () => {
  const b = await pw.chromium.launch();
  for (const nom of ['a4-atelier-jour-par-jour', 'a4-periode-avec-prix']) {
    const p = await b.newPage({ viewport: { width: 900, height: 1200 }, deviceScaleFactor: 1.5 });
    await p.goto('file://' + path.join(__dirname, nom + '.html'));
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
    await p.pdf({ path: path.join(__dirname, nom + '.pdf'), format: 'A4', printBackground: true, preferCSSPageSize: true });
    const feuilles = await p.$$('.page');
    for (let i = 0; i < Math.min(feuilles.length, 3); i++) { await feuilles[i].screenshot({ path: path.join(__dirname, nom + '-' + (i + 1) + '.png') }); }
    console.log('✓', nom, feuilles.length, 'pages');
    await p.close();
  }
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
