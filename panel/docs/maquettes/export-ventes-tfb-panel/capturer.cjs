// node capturer.cjs <dossier des .html>  → avant.png, apres.png, apres-liste.png, planche.png (ici)
const { chromium } = require('playwright'); const fs = require('fs'); const s = process.argv[2];
(async () => { const b = await chromium.launch();
  for (const n of ['avant', 'apres', 'apres-liste']) { const p = await b.newPage({ viewport: { width: 1200, height: n === 'apres-liste' ? 640 : 440 }, deviceScaleFactor: 2 }); await p.goto('file://' + s + '/' + n + '.html'); await p.screenshot({ path: __dirname + '/' + n + '.png' }); await p.close(); }
  const im = n => 'data:image/png;base64,' + fs.readFileSync(__dirname + '/' + n + '.png').toString('base64');
  const p = await b.newPage({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 });
  await p.setContent('<body style="margin:0;padding:32px 40px;font:600 20px sans-serif;background:#fff">' + [['Avant', 'avant'], ['Après', 'apres'], ['Après, la liste Secteurs ouverte', 'apres-liste']].map(([t, n]) => `<p style="margin:16px 0 10px">${t}</p><img style="width:1200px;border:1px solid #ddd" src="${im(n)}">`).join('') + '</body>');
  await p.screenshot({ path: __dirname + '/planche.png', fullPage: true }); await b.close(); })();
