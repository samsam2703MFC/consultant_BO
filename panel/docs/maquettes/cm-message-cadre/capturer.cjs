/* Captures de la maquette « cm-message-cadre » : node capturer.cjs (écrit avant.png, apres-1-cadre.png, apres-2-post.png,
   apres-3-charte.png, apres-4-charte-marketing.png, apres-5-campagne.png et planche.png ici). Rien n'est lu en ligne : la page est locale. */
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1370, height: 900 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'maquette.html'));
  await p.waitForTimeout(800);
  for (const [id, f] of [['avant', 'avant'], ['apres1', 'apres-1-cadre'], ['apres2', 'apres-2-post'], ['charte', 'apres-3-charte'], ['reglage', 'apres-4-charte-marketing'], ['optionb', 'apres-5-campagne']])
    await p.locator('#' + id).screenshot({ path: path.join(__dirname, f + '.png') });
  await p.screenshot({ path: path.join(__dirname, 'planche.png'), fullPage: true });
  await b.close();
})();
