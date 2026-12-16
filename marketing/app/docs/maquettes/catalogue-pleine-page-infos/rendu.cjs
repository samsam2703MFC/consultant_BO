const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const [, , html, out, scale] = process.argv;
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1520, height: 900 }, deviceScaleFactor: Number(scale || 1) });
  await p.route('https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/**', (r) => {
    const id = r.request().url().split('/products/')[1].split('/')[0];
    r.fulfill({ path: path.join(process.env.PHOTOS || __dirname, id + '.webp'), contentType: 'image/webp' });
  });
  await p.goto('file://' + html);
  await p.evaluate(() => document.fonts.ready);
  await p.waitForTimeout(400);
  await p.screenshot({ path: out, fullPage: true });
  await b.close();
})();
