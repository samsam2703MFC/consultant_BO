const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1104, height: 400 }, deviceScaleFactor: 2 });
  for (const f of ['apres-resultat', 'ecrans']) {
    await p.goto('file://' + __dirname + '/' + f + '.html'); await p.waitForTimeout(300);
    await p.locator('.page').screenshot({ path: __dirname + '/' + f + '.png' });
  }
  await b.close();
})();
