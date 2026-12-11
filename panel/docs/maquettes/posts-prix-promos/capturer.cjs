/* Captures de la maquette « posts-prix-promos » : node capturer.cjs (écrit les PNG ici). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1240, height: 1000 }, deviceScaleFactor: 2 });
  for (const [v, f] of [['avant', 'avant-posts-prets'], ['apres1', 'apres-1-prix-et-promotion'], ['apres2', 'apres-2-menu-promotion'],
    ['apres3', 'apres-3-a-la-place-de-l-arche'], ['apres4', 'apres-4-etape-des-produits']]) {
    await p.goto('file://' + path.join(__dirname, 'maquette.html') + '?v=' + v);
    await p.waitForTimeout(600);
    await p.screenshot({ path: path.join(__dirname, f + '.png'), fullPage: true });
  }
  await b.close();
})();
