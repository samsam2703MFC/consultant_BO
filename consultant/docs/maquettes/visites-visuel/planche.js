/* La planche « avant / après » (planche.png) à partir des captures d'avant.js et apres.js.
 * Régénérer : node avant.js && node apres.js && node planche.js (dans ce dossier) */
const { chromium } = require('playwright');
const fs = require('fs');
const img = f => 'data:image/png;base64,' + fs.readFileSync(__dirname + '/' + f).toString('base64');
const html = `<html><body style="margin:0;background:#EDE7DE;font-family:system-ui;padding:28px;width:2960px">
<div style="display:grid;grid-template-columns:1fr 1fr;gap:28px">
${[['Avant · ce qui s’ouvre aujourd’hui', 'avant.png'], ['Après · « À traiter » s’ouvre d’abord', 'apres-a-traiter.png'], ['', ''], ['Après · « + Créer une visite »', 'apres-creer.png']]
  .map(([t, f]) => f ? `<div><div style="font-size:30px;color:#1c1a17;margin:0 0 12px">${t}</div><img src="${img(f)}" style="width:100%;border-radius:10px;border:1px solid #e6e0d8"></div>` : '<div></div>').join('')}
</div></body></html>`;
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 3016, height: 1000 } });
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: __dirname + '/planche.png', fullPage: true }); await b.close(); console.log('· planche.png');
})();
