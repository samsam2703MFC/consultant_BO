/* Le rendu des fichiers d'exemple (excel.html, écrit par generer.php) en image : node …/capturer-excel.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
(async () => {
  const b = await pw.chromium.launch();
  const p = await b.newPage({ viewport: { width: 1540, height: 900 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'excel.html'));
  await p.screenshot({ path: path.join(__dirname, 'excel.png'), fullPage: true });
  console.log('✓ excel.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
