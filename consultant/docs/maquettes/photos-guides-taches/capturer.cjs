// node capturer.cjs — rend avant.png et apres.png depuis maquette.html (serveur statique sur 8099, racine du dépôt).
const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch();
  for (const vue of ['avant', 'apres']) {
    const p = await b.newPage({ viewport: { width: 1040, height: 700 }, deviceScaleFactor: 2 });
    await p.goto('http://127.0.0.1:8099/consultant/docs/maquettes/photos-guides-taches/maquette.html?vue=' + vue);
    await p.waitForTimeout(400);
    await p.screenshot({ path: __dirname + '/' + vue + '.png', fullPage: true });
    await p.close();
  }
  await b.close();
})();
