/* Captures de la maquette « posts-autres-produits » : node capturer.cjs (écrit apres-1..4-*.png ici ; avant.png est la capture de Sam). */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1620, height: 1000 }, deviceScaleFactor: 2 });
  for (const f of fs.readdirSync(__dirname).filter(x => /^(apres-.*|avant-5-.*)\.png$/.test(x))) fs.unlinkSync(path.join(__dirname, f));
  for (const [v, f] of [['apres1', 'apres-1-un-autre-produit'], ['apres2', 'apres-2-une-categorie'], ['apres3', 'apres-3-par-le-chat'], ['apres4', 'apres-4-l-agent-demande'], ['brief0', 'avant-5-brief-produits'], ['brief1', 'apres-5-brief-produits']]) {
    await p.goto('file://' + path.join(__dirname, 'maquette.html') + '?v=' + v);
    await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(__dirname, f + '.png'), fullPage: true });
  }
  await b.close();
})();
