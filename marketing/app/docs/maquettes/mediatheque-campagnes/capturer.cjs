/* Capture de la maquette « mediatheque-campagnes » : node capturer.cjs (écrit apres.png ici). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'maquette.html'));
  await p.waitForTimeout(500);
  await p.screenshot({ path: path.join(__dirname, 'apres.png'), fullPage: true });
  await b.close();
})();
