const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1100 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await p.goto('http://127.0.0.1:5173/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2000);
  await p.getByRole('button', { name: 'Importer des photos' }).click();
  await p.waitForTimeout(900);
  const box = p.locator('.imp__box').first();
  await box.screenshot({ path: __dirname + '/3-avant-assistant-import.png' });
  console.log('ok');
  await b.close();
})();
