/* Captures de la maquette « assistant-cm-brief » : node capturer.cjs (écrit apres-0..3-*.png ici). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1270, height: 900 }, deviceScaleFactor: 2 });
  for (const [v, f] of [['apres0', 'apres-0-modeles'], ['apres1', 'apres-1-questions'], ['apres2', 'apres-2-brief-calcule'], ['apres3', 'apres-3-posts-sans-prix']]) {
    await p.goto('file://' + path.join(__dirname, 'maquette.html') + '?v=' + v);
    await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(__dirname, f + '.png'), fullPage: true });
  }
  await b.close();
})();
