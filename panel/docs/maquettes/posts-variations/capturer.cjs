/* Captures de la maquette « posts-variations » : node capturer.cjs (écrit avant.png, apres-1..3.png ici). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1240, height: 1000 }, deviceScaleFactor: 2 });
  for (const [v, f] of [['avant', 'avant'], ['apres1', 'apres-1-variations'], ['apres2', 'apres-2-calendrier'], ['apres3', 'apres-3-modifier']]) {
    await p.goto('file://' + path.join(__dirname, 'maquette.html') + '?v=' + v);
    await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(__dirname, f + '.png'), fullPage: true });
  }
  await b.close();
})();
