// node capturer.cjs <dossier des .html>  → avant.png, apres.png, planche.png (ici)
const { chromium } = require('playwright'); const fs = require('fs'); const s = process.argv[2];
(async () => { const b = await chromium.launch();
  for (const n of ['avant', 'apres']) { const p = await b.newPage({ viewport: { width: 1200, height: 760 }, deviceScaleFactor: 2, locale: 'fr-BE' }); await p.goto('file://' + s + '/' + n + '.html'); await p.screenshot({ path: __dirname + '/' + n + '.png' }); await p.close(); }
  const im = n => 'data:image/png;base64,' + fs.readFileSync(n).toString('base64');
  const p = await b.newPage({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 });
  await p.setContent('<body style="margin:0;padding:32px 40px;font:600 20px sans-serif;background:#fff">' + [['Avant', 'avant.png'], ['Après', 'apres.png'], ['Le fichier Excel : les huit onglets, ceux du dashboard (exemple fictif)', '../export-ventes-jour/apres-excel-onglets.png']].map(([t, n]) => `<p style="margin:16px 0 10px">${t}</p><img style="width:1200px;border:1px solid #ddd" src="${im(__dirname + '/' + n)}">`).join('') + '</body>');
  await p.screenshot({ path: __dirname + '/planche.png', fullPage: true }); await b.close(); })();
