/* La planche « avant / après » (planche.png) : les captures « avant » (code réel, ../types-visite/assistant/reel.js) et la maquette.
 * Régénérer : node apres.js && node planche.js (dans ce dossier) */
const { chromium } = require('playwright');
const fs = require('fs');
const img = f => 'data:image/png;base64,' + fs.readFileSync(__dirname + '/' + f).toString('base64');
const cases = [['Avant · Types de visite › Régulière, « Une checklist TF Buddy »', 'avant-checklist.png'], ['Après · le même geste', 'apres-type.png'],
  ['Avant · assistant, étape 3 « Les contrôles »', 'avant-assistant-3.png'], ['Après · assistant, étape 3', 'apres-assistant-3.png']];
const html = `<html><body style="margin:0;background:#EDE7DE;font-family:system-ui;padding:28px;width:2600px">
<div style="display:grid;grid-template-columns:1fr 1fr;gap:28px 28px;align-items:start">
${cases.map(([t, f]) => `<div><div style="font-size:28px;color:#1c1a17;margin:0 0 12px">${t}</div><img src="${img(f)}" style="width:100%;border-radius:10px;border:1px solid #e6e0d8"></div>`).join('')}
</div></body></html>`;
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 2656, height: 1000 } });
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: __dirname + '/planche.png', fullPage: true }); await b.close(); console.log('· planche.png');
})();
