/* Captures de la maquette « modeles-lisibles » : node capturer.cjs (écrit avant.png et apres.png ici). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1060, height: 700 }, deviceScaleFactor: 2 });
  for (const v of ['avant', 'apres']) {
    await p.goto('file://' + path.join(__dirname, 'maquette.html') + '?v=' + v);
    await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(__dirname, v + '.png'), fullPage: true });
  }
  await b.close();
})();
