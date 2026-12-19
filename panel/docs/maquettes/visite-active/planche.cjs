/* La planche « avant / après » de la vignette de visite active (18/12/2026). Régénérer : node maquette.cjs && node planche.cjs */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(__dirname, f)).toString('base64');
(async () => {
  const cases = [['Avant', 'avant.png'], ['Après · une visio en cours', 'apres-1-visio.png'], ['Après · un clic ouvre la visite', 'apres-2-visio-ouverte.png'], ['Après · une visite sur place aujourd’hui', 'apres-3-sur-place.png']];
  const larg = 2400;
  const html = `<html><body style="margin:0;background:#EDE7DE;font-family:system-ui;padding:28px;width:${larg}px">
<div style="display:grid;grid-template-columns:1fr 1fr;gap:28px;align-items:start">
${cases.map(([t, f]) => `<div><div style="font-size:26px;color:#1c1a17;margin:0 0 12px">${t}</div><img src="${img(f)}" style="width:100%;border-radius:10px;border:1px solid #e6e0d8"></div>`).join('')}
</div></body></html>`;
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: larg + 56, height: 1000 } });
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(__dirname, 'planche.png'), fullPage: true }); await b.close(); console.log('· planche.png');
})();
