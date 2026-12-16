/* Capture de la maquette « posts-texte-selection » : node capturer.cjs (écrit avant-apres.png ici). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1300, height: 1000 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'maquette.html'));
  await p.waitForTimeout(600);
  await p.screenshot({ path: path.join(__dirname, 'avant-apres.png'), fullPage: true });
  await b.close();
})();
