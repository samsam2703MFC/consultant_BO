/* Capture du code « posts-texte-promo » : node capturer-code.cjs (écrit code-apres.png ici). Les rendus : code/rendre.php. */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1240, height: 900 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'code.html'));
  await p.waitForTimeout(600);
  await p.screenshot({ path: path.join(__dirname, 'code-apres.png'), fullPage: true });
  await b.close();
})();
