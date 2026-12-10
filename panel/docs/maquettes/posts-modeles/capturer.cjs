/* Captures de la maquette « posts-modeles » : node capturer.cjs (écrit apres-1-modeles.png, apres-2-vues.png ici). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
  for (const [v, f] of [['modeles', 'apres-1-modeles'], ['vues', 'apres-2-vues']]) {
    await p.goto('file://' + path.join(__dirname, 'maquette.html') + '?v=' + v);
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(600);
    await p.screenshot({ path: path.join(__dirname, f + '.png'), fullPage: true });
  }
  await b.close();
})();
