/* Captures de la maquette « posts-promos-tfb » : node capturer.cjs (écrit les PNG ici). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1140, height: 900 }, deviceScaleFactor: 2 });
  for (const [v, f] of [['avant', 'avant'], ['apres1', 'apres-1-galette-sans-promo-inventee'], ['apres2', 'apres-2-menu-tfb'], ['apres3', 'apres-3-brief-et-tiroir']]) {
    await p.goto('file://' + path.join(__dirname, 'maquette.html') + '?v=' + v);
    await p.waitForTimeout(700);
    await p.screenshot({ path: path.join(__dirname, f + '.png'), fullPage: true });
  }
  await b.close();
})();
