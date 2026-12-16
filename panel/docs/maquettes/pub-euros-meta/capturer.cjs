/* Captures de la maquette « pub-euros-meta » : node capturer.cjs (écrit apres-tiroir.png, avant-troop.png, apres-troop.png ici).
 * avant-tiroir.png est la capture du code en ligne (posts-variations/code-5-dark.png). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 720, height: 900 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'tiroir.html'));
  await p.waitForTimeout(400);
  await p.locator('.tiroir').screenshot({ path: path.join(__dirname, 'apres-tiroir.png') });
  await p.setViewportSize({ width: 1040, height: 900 });
  for (const v of ['avant', 'apres']) {
    await p.goto('file://' + path.join(__dirname, 'troop.html') + '?v=' + v);
    await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(__dirname, v + '-troop.png'), fullPage: true });
  }
  await b.close();
})();
