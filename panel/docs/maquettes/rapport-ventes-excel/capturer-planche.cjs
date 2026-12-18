/* La planche avant / après (planche.html → 0-planche-avant-apres.png) : node …/capturer-planche.cjs "$PWD/panel/docs/maquettes/rapport-ventes-excel" */
const pw = require('playwright'), path = require('path');
(async () => { const D = process.argv[2]; const b = await pw.chromium.launch(); const p = await b.newPage({ viewport: { width: 2356, height: 900 }, deviceScaleFactor: 1 });
await p.goto('file://' + path.join(D, 'planche.html')); await p.waitForTimeout(300);
await p.screenshot({ path: path.join(D, '0-planche-avant-apres.png'), fullPage: true }); await b.close(); console.log('✓ planche'); })();
