/* Capture de la maquette « posts-phrase-produits » : node capturer.cjs (écrit avant-apres.png ici ; l'avant est la capture de Sam). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1230, height: 800 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'maquette.html'));
  await p.waitForTimeout(500);
  await p.screenshot({ path: path.join(__dirname, 'avant-apres.png'), fullPage: true });
  await b.close();
})();
