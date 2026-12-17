/* Captures de la maquette « cm-message-texte-libre » : node capturer.cjs (écrit avant.png, apres.png et planche.png ici).
   Rien n'est lu en ligne : la page est locale ; l avant est la vraie capture recadrée (img/avant-texte.png). */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1230, height: 900 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'maquette.html'));
  await p.waitForTimeout(800);
  for (const id of ['avant', 'apres']) await p.locator('#' + id).screenshot({ path: path.join(__dirname, id + '.png') });
  await p.screenshot({ path: path.join(__dirname, 'planche.png'), fullPage: true });
  await b.close();
})();
