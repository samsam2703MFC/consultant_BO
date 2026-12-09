// node panel/docs/maquettes/saison-n-et-n1/capturer.cjs — avant.png, apres.png, avant-apres.png
const { chromium } = require('playwright'); const path = require('path');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1600, height: 900 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'maquette.html')); await p.waitForTimeout(400);
  for (const id of ['avant', 'apres']) { await (await p.$('#' + id)).screenshot({ path: path.join(__dirname, id + '.png') }); }
  await p.screenshot({ path: path.join(__dirname, 'avant-apres.png'), fullPage: true }); await b.close();
})();
