/* Captures de la maquette « posts-gabarits » : node capturer.cjs (écrit les PNG ici). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1240, height: 1000 }, deviceScaleFactor: 2 });
  for (const [v, f] of [['planche', 'apres-0-six-mises-en-page'], ['apres1', 'apres-1-posts-prets'], ['apres2', 'apres-2-produits-et-mises-en-page']]) {
    await p.goto('file://' + path.join(__dirname, 'maquette.html') + '?v=' + v);
    await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(__dirname, f + '.png'), fullPage: true });
  }
  await b.close();
})();
