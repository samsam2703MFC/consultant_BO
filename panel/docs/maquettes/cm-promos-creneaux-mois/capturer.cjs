/* Captures de la maquette « cm-promos-creneaux-mois » : node capturer.cjs (écrit apres.png ici ; l'avant est la capture de Sam). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1370, height: 760 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'maquette.html'));
  await p.waitForTimeout(500);
  await p.screenshot({ path: path.join(__dirname, 'apres.png'), fullPage: true });
  await b.close();
})();
