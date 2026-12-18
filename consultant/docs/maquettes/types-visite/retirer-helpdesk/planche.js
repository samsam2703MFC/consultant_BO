/* La planche « avant / après » (planche.png) : avant (code réel, ../assistant/reel-type.png copié en avant-type.png) et la maquette.
 * Régénérer : node apres.js && node planche.js (dans ce dossier) */
const { chromium } = require('playwright');
const fs = require('fs');
const img = f => 'data:image/png;base64,' + fs.readFileSync(__dirname + '/' + f).toString('base64');
const cases = [['Avant · Types de visite › Régulière', 'avant-type.png'], ['Après · « ×» par ligne, « Retirer le module », « Tout retirer », formulaire du helpdesk', 'apres-type.png'],
  ['', null], ['Après · « Tout retirer » cliqué (rien n’est écrit)', 'apres-vide.png']];
const html = `<html><body style="margin:0;background:#EDE7DE;font-family:system-ui;padding:28px;width:2600px">
<div style="display:grid;grid-template-columns:1fr 1fr;gap:28px 28px;align-items:start">
${cases.map(([t, f]) => f ? `<div><div style="font-size:28px;color:#1c1a17;margin:0 0 12px">${t}</div><img src="${img(f)}" style="width:100%;border-radius:10px;border:1px solid #e6e0d8"></div>` : '<div></div>').join('')}
</div></body></html>`;
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 2656, height: 1000 } });
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: __dirname + '/planche.png', fullPage: true }); await b.close(); console.log('· planche.png');
})();
