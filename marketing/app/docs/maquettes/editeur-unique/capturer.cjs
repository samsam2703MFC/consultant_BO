// Planche de la maquette « editeur-unique » : node capturer.cjs (depuis ce dossier ou d'ailleurs).
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1480, height: 1000 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'maquette.html'));
  await p.waitForTimeout(400);
  await p.screenshot({ path: path.join(__dirname, 'planche.png'), fullPage: true });
  await b.close();
})();
