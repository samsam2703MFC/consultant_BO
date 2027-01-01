const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage();
  await p.goto('file://' + path.resolve(__dirname, 'audit.html'), { waitUntil: 'networkidle' });
  await p.emulateMedia({ media: 'print' });
  await p.pdf({ path: path.resolve(__dirname, 'Audit-reseaux-sociaux-et-budgets-sept-dec-2026.pdf'),
                format: 'A4', printBackground: true,
                margin: { top: 0, right: 0, bottom: 0, left: 0 } });
  // captures de contrôle
  for (let i = 0; i < 6; i++) {
    const el = (await p.$$('.page'))[i];
    if (el) await el.screenshot({ path: path.resolve(__dirname, `apercu-${i+1}.png`) });
  }
  await b.close();
  console.log('PDF + aperçus OK');
})();
