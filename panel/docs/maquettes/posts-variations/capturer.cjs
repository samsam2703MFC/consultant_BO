/* Captures de la maquette « posts-variations » : node capturer.cjs (écrit avant.png, apres-1..4-*.png ici). */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1240, height: 1000 }, deviceScaleFactor: 2 });
  for (const f of fs.readdirSync(__dirname).filter(x => /^apres-.*\.png$/.test(x))) fs.unlinkSync(path.join(__dirname, f));
  for (const [v, f] of [['avant', 'avant'], ['apres1', 'apres-1-produits'], ['apres2', 'apres-2-variations'], ['apres3', 'apres-3-calendrier'], ['apres4', 'apres-4-reglages']]) {
    await p.goto('file://' + path.join(__dirname, 'maquette.html') + '?v=' + v);
    await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(__dirname, f + '.png'), fullPage: true });
  }
  await b.close();
})();
